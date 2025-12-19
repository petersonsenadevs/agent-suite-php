<?php

declare(strict_types=1);

namespace AgentPHP\Streaming;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\StreamResponse;
use AgentPHP\Core\Usage;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Tools\ToolCall;
use Generator;
use Psr\Http\Message\StreamInterface as PsrStreamInterface;

/**
 * Handles streaming responses from LLM providers.
 *
 * StreamHandler is responsible for processing raw streaming data from
 * provider APIs, parsing SSE events, and converting them into StreamChunk
 * objects. It supports OpenAI, Anthropic, and Google streaming formats.
 *
 * @package AgentPHP\Streaming
 */
class StreamHandler
{
    /**
     * Provider type constants.
     */
    public const PROVIDER_OPENAI = 'openai';
    public const PROVIDER_ANTHROPIC = 'anthropic';
    public const PROVIDER_GOOGLE = 'google';

    /**
     * @var string The provider type
     */
    private string $provider;

    /**
     * @var SSEParser The SSE parser instance
     */
    private SSEParser $sseParser;

    /**
     * @var StreamBuffer The stream buffer
     */
    private StreamBuffer $buffer;

    /**
     * @var array Registered chunk callbacks
     */
    private array $onChunkCallbacks = [];

    /**
     * @var array Registered complete callbacks
     */
    private array $onCompleteCallbacks = [];

    /**
     * @var array Registered error callbacks
     */
    private array $onErrorCallbacks = [];

    /**
     * Creates a new StreamHandler instance.
     *
     * @param string           $provider  The provider type
     * @param SSEParser|null   $sseParser Optional SSE parser
     * @param StreamBuffer|null $buffer   Optional stream buffer
     */
    public function __construct(
        string $provider = self::PROVIDER_OPENAI,
        ?SSEParser $sseParser = null,
        ?StreamBuffer $buffer = null
    ) {
        $this->provider = $provider;
        $this->sseParser = $sseParser ?? new SSEParser();
        $this->buffer = $buffer ?? new StreamBuffer();
    }

    /**
     * Creates a StreamHandler for a specific provider.
     *
     * @param string $provider The provider name
     *
     * @return self
     */
    public static function forProvider(string $provider): self
    {
        return new self($provider);
    }

    /**
     * Registers a callback for chunk events.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onChunk(callable $callback): self
    {
        $this->onChunkCallbacks[] = $callback;
        return $this;
    }

    /**
     * Registers a callback for stream completion.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onComplete(callable $callback): self
    {
        $this->onCompleteCallbacks[] = $callback;
        return $this;
    }

    /**
     * Registers a callback for error events.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onError(callable $callback): self
    {
        $this->onErrorCallbacks[] = $callback;
        return $this;
    }

    /**
     * Processes a PSR-7 stream and returns a StreamResponse.
     *
     * @param PsrStreamInterface $stream The HTTP response stream
     *
     * @return StreamResponse
     */
    public function handle(PsrStreamInterface $stream): StreamResponse
    {
        $generator = $this->processStream($stream);
        $response = new StreamResponse($generator);

        // Register callbacks on the response
        foreach ($this->onChunkCallbacks as $callback) {
            $response->onChunk($callback);
        }

        foreach ($this->onCompleteCallbacks as $callback) {
            $response->onComplete($callback);
        }

        foreach ($this->onErrorCallbacks as $callback) {
            $response->onError($callback);
        }

        return $response;
    }

    /**
     * Processes a raw string stream.
     *
     * @param string $data The raw stream data
     *
     * @return StreamResponse
     */
    public function handleString(string $data): StreamResponse
    {
        $generator = $this->processStringData($data);
        $response = new StreamResponse($generator);

        // Register callbacks on the response
        foreach ($this->onChunkCallbacks as $callback) {
            $response->onChunk($callback);
        }

        foreach ($this->onCompleteCallbacks as $callback) {
            $response->onComplete($callback);
        }

        foreach ($this->onErrorCallbacks as $callback) {
            $response->onError($callback);
        }

        return $response;
    }

    /**
     * Processes an iterable of raw data lines.
     *
     * @param iterable $lines The raw data lines
     *
     * @return StreamResponse
     */
    public function handleLines(iterable $lines): StreamResponse
    {
        $generator = $this->processLines($lines);
        $response = new StreamResponse($generator);

        // Register callbacks on the response
        foreach ($this->onChunkCallbacks as $callback) {
            $response->onChunk($callback);
        }

        foreach ($this->onCompleteCallbacks as $callback) {
            $response->onComplete($callback);
        }

        foreach ($this->onErrorCallbacks as $callback) {
            $response->onError($callback);
        }

        return $response;
    }

    /**
     * Processes a PSR-7 stream and yields chunks.
     *
     * @param PsrStreamInterface $stream The HTTP response stream
     *
     * @return Generator
     */
    private function processStream(PsrStreamInterface $stream): Generator
    {
        $this->buffer->clear();

        while (!$stream->eof()) {
            $data = $stream->read(8192);

            if ($data === '') {
                continue;
            }

            $this->buffer->append($data);

            foreach ($this->buffer->getCompleteLines() as $line) {
                $events = $this->sseParser->parseLine($line);

                foreach ($events as $event) {
                    $chunk = $this->parseEvent($event);

                    if ($chunk !== null) {
                        yield $chunk;

                        if ($chunk->isDone()) {
                            return;
                        }
                    }
                }
            }
        }

        // Process any remaining data in buffer
        $remaining = $this->buffer->flush();
        if ($remaining !== '') {
            $events = $this->sseParser->parseLine($remaining);

            foreach ($events as $event) {
                $chunk = $this->parseEvent($event);

                if ($chunk !== null) {
                    yield $chunk;
                }
            }
        }
    }

    /**
     * Processes raw string data.
     *
     * @param string $data The raw data
     *
     * @return Generator
     */
    private function processStringData(string $data): Generator
    {
        $lines = explode("\n", $data);
        yield from $this->processLines($lines);
    }

    /**
     * Processes lines of SSE data.
     *
     * @param iterable $lines The lines to process
     *
     * @return Generator
     */
    private function processLines(iterable $lines): Generator
    {
        foreach ($lines as $line) {
            $events = $this->sseParser->parseLine($line);

            foreach ($events as $event) {
                $chunk = $this->parseEvent($event);

                if ($chunk !== null) {
                    yield $chunk;

                    if ($chunk->isDone()) {
                        return;
                    }
                }
            }
        }
    }

    /**
     * Parses an SSE event into a StreamChunk.
     *
     * @param array $event The parsed SSE event
     *
     * @return StreamChunk|null
     */
    private function parseEvent(array $event): ?StreamChunk
    {
        switch ($this->provider) {
            case self::PROVIDER_OPENAI:
                return $this->parseOpenAIEvent($event);

            case self::PROVIDER_ANTHROPIC:
                return $this->parseAnthropicEvent($event);

            case self::PROVIDER_GOOGLE:
                return $this->parseGoogleEvent($event);

            default:
                return $this->parseOpenAIEvent($event);
        }
    }

    /**
     * Parses an OpenAI streaming event.
     *
     * @param array $event The event data
     *
     * @return StreamChunk|null
     */
    private function parseOpenAIEvent(array $event): ?StreamChunk
    {
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        // Check for done signal
        if ($data === '[DONE]') {
            return StreamChunk::done();
        }

        // Parse JSON data
        $parsed = json_decode($data, true);

        if ($parsed === null) {
            return null;
        }

        // Handle error
        if (isset($parsed['error'])) {
            return StreamChunk::error(
                $parsed['error']['message'] ?? 'Unknown error',
                ['error' => $parsed['error']]
            );
        }

        $choices = $parsed['choices'] ?? [];

        if (empty($choices)) {
            // Message with model info but no choices
            if (isset($parsed['model'])) {
                return StreamChunk::messageStart($parsed['model']);
            }
            return null;
        }

        $choice = $choices[0];
        $delta = $choice['delta'] ?? [];
        $index = $choice['index'] ?? 0;
        $finishReason = $choice['finish_reason'] ?? null;

        // Handle tool calls
        if (isset($delta['tool_calls'])) {
            foreach ($delta['tool_calls'] as $toolCallDelta) {
                $tcDelta = [
                    'index' => $toolCallDelta['index'] ?? 0,
                    'id' => $toolCallDelta['id'] ?? '',
                    'function' => $toolCallDelta['function'] ?? [],
                ];

                return StreamChunk::toolCallDelta($tcDelta, $index);
            }
        }

        // Handle content
        $content = $delta['content'] ?? '';

        // Get usage if available
        $usage = null;
        if (isset($parsed['usage'])) {
            $usage = new Usage(
                $parsed['usage']['prompt_tokens'] ?? 0,
                $parsed['usage']['completion_tokens'] ?? 0
            );
        }

        if ($finishReason !== null) {
            return new StreamChunk(
                StreamChunk::TYPE_MESSAGE_STOP,
                $content,
                $index,
                $finishReason,
                null,
                [],
                $parsed['model'] ?? null,
                $usage
            );
        }

        if ($content !== '') {
            return StreamChunk::content($content, $index);
        }

        // Role-only delta (start of message)
        if (isset($delta['role'])) {
            return StreamChunk::messageStart($parsed['model'] ?? null);
        }

        return null;
    }

    /**
     * Parses an Anthropic streaming event.
     *
     * @param array $event The event data
     *
     * @return StreamChunk|null
     */
    private function parseAnthropicEvent(array $event): ?StreamChunk
    {
        $eventType = $event['event'] ?? null;
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        $parsed = json_decode($data, true);

        if ($parsed === null) {
            return null;
        }

        // Handle error
        if (isset($parsed['error'])) {
            return StreamChunk::error(
                $parsed['error']['message'] ?? 'Unknown error',
                ['error' => $parsed['error']]
            );
        }

        switch ($eventType) {
            case 'message_start':
                $model = $parsed['message']['model'] ?? null;
                return StreamChunk::messageStart($model, [
                    'id' => $parsed['message']['id'] ?? null,
                ]);

            case 'content_block_start':
                $blockType = $parsed['content_block']['type'] ?? 'text';
                $index = $parsed['index'] ?? 0;

                if ($blockType === 'tool_use') {
                    $toolDelta = [
                        'index' => $index,
                        'id' => $parsed['content_block']['id'] ?? '',
                        'name' => $parsed['content_block']['name'] ?? '',
                    ];
                    return StreamChunk::toolCallDelta($toolDelta, $index);
                }

                return new StreamChunk(
                    StreamChunk::TYPE_CONTENT_BLOCK_START,
                    '',
                    $index
                );

            case 'content_block_delta':
                $deltaType = $parsed['delta']['type'] ?? '';
                $index = $parsed['index'] ?? 0;

                if ($deltaType === 'text_delta') {
                    $text = $parsed['delta']['text'] ?? '';
                    return StreamChunk::content($text, $index);
                }

                if ($deltaType === 'input_json_delta') {
                    $toolDelta = [
                        'index' => $index,
                        'input' => $parsed['delta']['partial_json'] ?? '',
                    ];
                    return StreamChunk::toolCallDelta($toolDelta, $index);
                }

                return null;

            case 'content_block_stop':
                return new StreamChunk(
                    StreamChunk::TYPE_CONTENT_BLOCK_STOP,
                    '',
                    $parsed['index'] ?? 0
                );

            case 'message_delta':
                $finishReason = $parsed['delta']['stop_reason'] ?? null;
                $usage = null;

                if (isset($parsed['usage'])) {
                    $usage = new Usage(
                        $parsed['usage']['input_tokens'] ?? 0,
                        $parsed['usage']['output_tokens'] ?? 0
                    );
                }

                return StreamChunk::messageStop($finishReason, $usage);

            case 'message_stop':
                return StreamChunk::done();

            case 'ping':
                return null;

            case 'error':
                return StreamChunk::error(
                    $parsed['error']['message'] ?? 'Unknown error',
                    ['error' => $parsed]
                );

            default:
                return null;
        }
    }

    /**
     * Parses a Google streaming event.
     *
     * @param array $event The event data
     *
     * @return StreamChunk|null
     */
    private function parseGoogleEvent(array $event): ?StreamChunk
    {
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        // Google may send array responses
        if (strpos($data, '[') === 0) {
            // Array format - get first item
            $parsed = json_decode($data, true);
            if (is_array($parsed) && !empty($parsed)) {
                $parsed = $parsed[0];
            }
        } else {
            $parsed = json_decode($data, true);
        }

        if ($parsed === null) {
            return null;
        }

        // Handle error
        if (isset($parsed['error'])) {
            return StreamChunk::error(
                $parsed['error']['message'] ?? 'Unknown error',
                ['error' => $parsed['error']]
            );
        }

        $candidates = $parsed['candidates'] ?? [];

        if (empty($candidates)) {
            return null;
        }

        $candidate = $candidates[0];
        $content = $candidate['content'] ?? [];
        $parts = $content['parts'] ?? [];
        $finishReason = $candidate['finishReason'] ?? null;
        $index = $candidate['index'] ?? 0;

        // Get usage metadata
        $usage = null;
        if (isset($parsed['usageMetadata'])) {
            $usage = new Usage(
                $parsed['usageMetadata']['promptTokenCount'] ?? 0,
                $parsed['usageMetadata']['candidatesTokenCount'] ?? 0
            );
        }

        // Process parts
        $textContent = '';
        $toolCalls = [];

        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $textContent .= $part['text'];
            }

            if (isset($part['functionCall'])) {
                $fcall = $part['functionCall'];
                $toolCalls[] = [
                    'index' => count($toolCalls),
                    'id' => 'call_' . uniqid(),
                    'name' => $fcall['name'] ?? '',
                    'input' => $fcall['args'] ?? [],
                ];
            }
        }

        // Handle tool calls
        if (!empty($toolCalls)) {
            foreach ($toolCalls as $tcDelta) {
                return StreamChunk::toolCallDelta($tcDelta, $index);
            }
        }

        // Handle finish
        if ($finishReason !== null) {
            $mappedReason = $this->mapGoogleFinishReason($finishReason);
            return new StreamChunk(
                StreamChunk::TYPE_MESSAGE_STOP,
                $textContent,
                $index,
                $mappedReason,
                null,
                [],
                null,
                $usage
            );
        }

        if ($textContent !== '') {
            return StreamChunk::content($textContent, $index);
        }

        return null;
    }

    /**
     * Maps Google finish reason to standard format.
     *
     * @param string $reason The Google finish reason
     *
     * @return string
     */
    private function mapGoogleFinishReason(string $reason): string
    {
        $mapping = [
            'STOP' => Response::FINISH_STOP,
            'MAX_TOKENS' => Response::FINISH_LENGTH,
            'SAFETY' => Response::FINISH_CONTENT_FILTER,
            'RECITATION' => Response::FINISH_CONTENT_FILTER,
            'OTHER' => Response::FINISH_STOP,
        ];

        return $mapping[$reason] ?? Response::FINISH_STOP;
    }

    /**
     * Gets the provider type.
     *
     * @return string
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * Sets the provider type.
     *
     * @param string $provider The provider type
     *
     * @return self
     */
    public function setProvider(string $provider): self
    {
        $this->provider = $provider;
        return $this;
    }

    /**
     * Gets the SSE parser.
     *
     * @return SSEParser
     */
    public function getSSEParser(): SSEParser
    {
        return $this->sseParser;
    }

    /**
     * Gets the stream buffer.
     *
     * @return StreamBuffer
     */
    public function getBuffer(): StreamBuffer
    {
        return $this->buffer;
    }
}
