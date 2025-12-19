<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Tools\ToolCall;
use Generator;

/**
 * Represents a streaming response from an LLM provider.
 *
 * StreamResponse implements StreamInterface and provides iteration over
 * response chunks as they arrive. It supports callbacks for chunk processing
 * and can accumulate chunks into a complete Response.
 *
 * @package AgentPHP\Core
 */
class StreamResponse implements StreamInterface
{
    /**
     * @var Generator|iterable The source of stream chunks
     */
    private $source;

    /**
     * @var array Registered chunk callbacks
     */
    private array $chunkCallbacks = [];

    /**
     * @var array Registered complete callbacks
     */
    private array $completeCallbacks = [];

    /**
     * @var array Registered error callbacks
     */
    private array $errorCallbacks = [];

    /**
     * @var StreamChunk|null The current chunk during iteration
     */
    private ?StreamChunk $currentChunk = null;

    /**
     * @var int The current iteration position
     */
    private int $position = 0;

    /**
     * @var bool Whether the stream has been consumed
     */
    private bool $consumed = false;

    /**
     * @var Response|null The accumulated full response
     */
    private ?Response $fullResponse = null;

    /**
     * @var string Accumulated content from all chunks
     */
    private string $accumulatedContent = '';

    /**
     * @var array Accumulated tool calls
     */
    private array $accumulatedToolCalls = [];

    /**
     * @var array Accumulated tool call deltas (keyed by index)
     */
    private array $toolCallDeltas = [];

    /**
     * @var string|null The finish reason from the final chunk
     */
    private ?string $finishReason = null;

    /**
     * @var string|null The model name
     */
    private ?string $model = null;

    /**
     * @var Usage|null Usage statistics
     */
    private ?Usage $usage = null;

    /**
     * @var Generator|null Internal generator for iteration
     */
    private ?Generator $generator = null;

    /**
     * Creates a new StreamResponse instance.
     *
     * @param Generator|iterable $source The source of stream chunks
     */
    public function __construct($source)
    {
        $this->source = $source;
    }

    /**
     * Creates a StreamResponse from a generator.
     *
     * @param Generator $generator The chunk generator
     *
     * @return self
     */
    public static function fromGenerator(Generator $generator): self
    {
        return new self($generator);
    }

    /**
     * Creates a StreamResponse from an array of chunks.
     *
     * @param array $chunks Array of StreamChunk objects
     *
     * @return self
     */
    public static function fromArray(array $chunks): self
    {
        $generator = (function () use ($chunks) {
            foreach ($chunks as $chunk) {
                yield $chunk;
            }
        })();

        return new self($generator);
    }

    /**
     * Creates an empty StreamResponse.
     *
     * @return self
     */
    public static function empty(): self
    {
        return self::fromArray([]);
    }

    /**
     * {@inheritdoc}
     */
    public function getChunks(): Generator
    {
        if ($this->consumed) {
            throw new ProviderException(
                'Stream has already been consumed',
                ProviderException::CODE_PROVIDER
            );
        }

        $this->consumed = true;

        foreach ($this->source as $chunk) {
            $this->processChunk($chunk);

            // Fire chunk callbacks
            foreach ($this->chunkCallbacks as $callback) {
                $callback($chunk);
            }

            yield $chunk;

            // Stop iteration on done/final chunks
            if ($chunk->isDone()) {
                break;
            }
        }

        // Build final response after consuming all chunks
        $this->buildFullResponse();

        // Fire complete callbacks
        foreach ($this->completeCallbacks as $callback) {
            $callback($this->fullResponse);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function onChunk(callable $callback): StreamInterface
    {
        $this->chunkCallbacks[] = $callback;
        return $this;
    }

    /**
     * Registers a callback to be called when streaming completes.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onComplete(callable $callback): self
    {
        $this->completeCallbacks[] = $callback;
        return $this;
    }

    /**
     * Registers a callback to be called on error.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onError(callable $callback): self
    {
        $this->errorCallbacks[] = $callback;
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getFullResponse()
    {
        if ($this->fullResponse !== null) {
            return $this->fullResponse;
        }

        // Consume all chunks if not already done
        if (!$this->consumed) {
            foreach ($this->getChunks() as $chunk) {
                // Chunks are processed in getChunks()
            }
        }

        return $this->fullResponse ?? $this->buildFullResponse();
    }

    /**
     * Gets the accumulated content so far.
     *
     * @return string
     */
    public function getAccumulatedContent(): string
    {
        return $this->accumulatedContent;
    }

    /**
     * Gets the accumulated tool calls.
     *
     * @return ToolCall[]
     */
    public function getAccumulatedToolCalls(): array
    {
        return $this->accumulatedToolCalls;
    }

    /**
     * Checks if the stream has been consumed.
     *
     * @return bool
     */
    public function isConsumed(): bool
    {
        return $this->consumed;
    }

    /**
     * Gets the model name.
     *
     * @return string|null
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the finish reason.
     *
     * @return string|null
     */
    public function getFinishReason(): ?string
    {
        return $this->finishReason;
    }

    /**
     * Gets the usage statistics.
     *
     * @return Usage|null
     */
    public function getUsage(): ?Usage
    {
        return $this->usage;
    }

    // Iterator interface implementation

    /**
     * {@inheritdoc}
     */
    public function current(): ?StreamChunk
    {
        return $this->currentChunk;
    }

    /**
     * {@inheritdoc}
     */
    public function key(): int
    {
        return $this->position;
    }

    /**
     * {@inheritdoc}
     */
    public function next(): void
    {
        if ($this->generator !== null && $this->generator->valid()) {
            $this->generator->next();
            if ($this->generator->valid()) {
                $this->currentChunk = $this->generator->current();
                $this->position++;
            } else {
                $this->currentChunk = null;
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function rewind(): void
    {
        if ($this->consumed) {
            throw new ProviderException(
                'Cannot rewind a consumed stream',
                ProviderException::CODE_PROVIDER
            );
        }

        $this->position = 0;
        $this->generator = $this->getChunks();

        if ($this->generator->valid()) {
            $this->currentChunk = $this->generator->current();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function valid(): bool
    {
        return $this->currentChunk !== null;
    }

    /**
     * Processes a chunk and accumulates data.
     *
     * @param StreamChunk $chunk The chunk to process
     */
    private function processChunk(StreamChunk $chunk): void
    {
        // Handle errors
        if ($chunk->isError()) {
            foreach ($this->errorCallbacks as $callback) {
                $callback($chunk);
            }
            return;
        }

        // Accumulate content
        if ($chunk->hasContent()) {
            $this->accumulatedContent .= $chunk->getContent();
        }

        // Handle message start
        if ($chunk->isMessageStart() && $chunk->getModel() !== null) {
            $this->model = $chunk->getModel();
        }

        // Handle complete tool calls
        if ($chunk->hasToolCall()) {
            $this->accumulatedToolCalls[] = $chunk->getToolCall();
        }

        // Handle tool call deltas
        if ($chunk->hasToolCallDelta()) {
            $this->mergeToolCallDelta($chunk->getToolCallDelta());
        }

        // Handle finish reason
        if ($chunk->getFinishReason() !== null) {
            $this->finishReason = $chunk->getFinishReason();
        }

        // Handle usage
        if ($chunk->getUsage() !== null) {
            $this->usage = $chunk->getUsage();
        }

        // Get model from chunk metadata or direct property
        if ($chunk->getModel() !== null) {
            $this->model = $chunk->getModel();
        }
    }

    /**
     * Merges a tool call delta into accumulated deltas.
     *
     * @param array $delta The tool call delta
     */
    private function mergeToolCallDelta(array $delta): void
    {
        $index = $delta['index'] ?? 0;

        if (!isset($this->toolCallDeltas[$index])) {
            $this->toolCallDeltas[$index] = [
                'id' => '',
                'name' => '',
                'arguments' => '',
            ];
        }

        // Merge ID
        if (isset($delta['id'])) {
            $this->toolCallDeltas[$index]['id'] .= $delta['id'];
        }

        // Merge function name
        if (isset($delta['function']['name'])) {
            $this->toolCallDeltas[$index]['name'] .= $delta['function']['name'];
        }

        // Merge function arguments
        if (isset($delta['function']['arguments'])) {
            $this->toolCallDeltas[$index]['arguments'] .= $delta['function']['arguments'];
        }

        // Anthropic format
        if (isset($delta['name'])) {
            $this->toolCallDeltas[$index]['name'] .= $delta['name'];
        }

        if (isset($delta['input'])) {
            if (is_array($delta['input'])) {
                $this->toolCallDeltas[$index]['arguments'] .= json_encode($delta['input']);
            } else {
                $this->toolCallDeltas[$index]['arguments'] .= $delta['input'];
            }
        }
    }

    /**
     * Builds the full response from accumulated data.
     *
     * @return Response
     */
    private function buildFullResponse(): Response
    {
        // Convert accumulated tool call deltas to ToolCall objects
        $toolCalls = $this->accumulatedToolCalls;

        foreach ($this->toolCallDeltas as $delta) {
            if (!empty($delta['id']) && !empty($delta['name'])) {
                $arguments = [];
                if (!empty($delta['arguments'])) {
                    $decoded = json_decode($delta['arguments'], true);
                    $arguments = is_array($decoded) ? $decoded : [];
                }

                $toolCalls[] = new ToolCall(
                    $delta['id'],
                    $delta['name'],
                    $arguments
                );
            }
        }

        // Determine finish reason
        $finishReason = $this->finishReason ?? Response::FINISH_STOP;
        if (!empty($toolCalls)) {
            $finishReason = Response::FINISH_TOOL_CALLS;
        }

        $this->fullResponse = new Response(
            Message::assistant($this->accumulatedContent),
            $this->usage,
            $toolCalls,
            $finishReason,
            $this->model
        );

        return $this->fullResponse;
    }

    /**
     * Collects all chunks into an array.
     *
     * Note: This consumes the stream.
     *
     * @return StreamChunk[]
     */
    public function collect(): array
    {
        $chunks = [];
        foreach ($this->getChunks() as $chunk) {
            $chunks[] = $chunk;
        }
        return $chunks;
    }

    /**
     * Converts the stream to a string (accumulated content).
     *
     * Note: This consumes the stream.
     *
     * @return string
     */
    public function __toString(): string
    {
        if (!$this->consumed) {
            foreach ($this->getChunks() as $chunk) {
                // Process all chunks
            }
        }
        return $this->accumulatedContent;
    }
}
