<?php

declare(strict_types=1);

namespace AgentPHP\Streaming\Parsers;

use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\Usage;

/**
 * Stream parser for Anthropic API.
 *
 * Handles the parsing of Anthropic SSE streaming responses with event types.
 */
class AnthropicStreamParser extends AbstractStreamParser
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'anthropic';
    }

    /**
     * {@inheritdoc}
     */
    public function parseEvent(array $event): ?StreamChunk
    {
        $eventType = $event['event'] ?? null;
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        $parsed = $this->parseJson($data);

        if ($parsed === null) {
            return null;
        }

        // Handle error
        if (isset($parsed['error'])) {
            return $this->createErrorChunk($parsed['error']);
        }

        return $this->parseEventByType($eventType, $parsed);
    }

    /**
     * {@inheritdoc}
     */
    public function isEndOfStream(array $event): bool
    {
        return ($event['event'] ?? '') === 'message_stop';
    }

    /**
     * {@inheritdoc}
     */
    public function getDoneSignal(): string
    {
        return 'message_stop';
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCallDelta(array $data, int $index = 0): ?StreamChunk
    {
        return StreamChunk::toolCallDelta([
            'index' => $index,
            'id' => $data['id'] ?? '',
            'name' => $data['name'] ?? '',
            'input' => $data['input'] ?? ($data['partial_json'] ?? ''),
        ], $index);
    }

    /**
     * Parses an event based on its type.
     *
     * @param string|null $eventType The event type
     * @param array $parsed The parsed JSON data
     *
     * @return StreamChunk|null The parsed chunk or null
     */
    private function parseEventByType(?string $eventType, array $parsed): ?StreamChunk
    {
        switch ($eventType) {
            case 'message_start':
                return $this->parseMessageStart($parsed);

            case 'content_block_start':
                return $this->parseContentBlockStart($parsed);

            case 'content_block_delta':
                return $this->parseContentBlockDelta($parsed);

            case 'content_block_stop':
                return new StreamChunk(
                    StreamChunk::TYPE_CONTENT_BLOCK_STOP,
                    '',
                    $parsed['index'] ?? 0
                );

            case 'message_delta':
                return $this->parseMessageDelta($parsed);

            case 'message_stop':
                return StreamChunk::done();

            case 'ping':
                return null;

            case 'error':
                return $this->createErrorChunk($parsed);

            default:
                return null;
        }
    }

    /**
     * Parses a message_start event.
     *
     * @param array $parsed The parsed event data
     *
     * @return StreamChunk The message start chunk
     */
    private function parseMessageStart(array $parsed): StreamChunk
    {
        $model = $parsed['message']['model'] ?? null;

        return StreamChunk::messageStart($model, [
            'id' => $parsed['message']['id'] ?? null,
        ]);
    }

    /**
     * Parses a content_block_start event.
     *
     * @param array $parsed The parsed event data
     *
     * @return StreamChunk The content block start chunk
     */
    private function parseContentBlockStart(array $parsed): StreamChunk
    {
        $blockType = $parsed['content_block']['type'] ?? 'text';
        $index = $parsed['index'] ?? 0;

        if ($blockType === 'tool_use') {
            return $this->parseToolCallDelta([
                'id' => $parsed['content_block']['id'] ?? '',
                'name' => $parsed['content_block']['name'] ?? '',
            ], $index);
        }

        return new StreamChunk(
            StreamChunk::TYPE_CONTENT_BLOCK_START,
            '',
            $index
        );
    }

    /**
     * Parses a content_block_delta event.
     *
     * @param array $parsed The parsed event data
     *
     * @return StreamChunk|null The content delta chunk or null
     */
    private function parseContentBlockDelta(array $parsed): ?StreamChunk
    {
        $deltaType = $parsed['delta']['type'] ?? '';
        $index = $parsed['index'] ?? 0;

        if ($deltaType === 'text_delta') {
            $text = $parsed['delta']['text'] ?? '';

            return StreamChunk::content($text, $index);
        }

        if ($deltaType === 'input_json_delta') {
            return $this->parseToolCallDelta([
                'partial_json' => $parsed['delta']['partial_json'] ?? '',
            ], $index);
        }

        return null;
    }

    /**
     * Parses a message_delta event.
     *
     * @param array $parsed The parsed event data
     *
     * @return StreamChunk The message stop chunk
     */
    private function parseMessageDelta(array $parsed): StreamChunk
    {
        $finishReason = $parsed['delta']['stop_reason'] ?? null;
        $usage = null;

        if (isset($parsed['usage'])) {
            $usage = new Usage(
                $parsed['usage']['input_tokens'] ?? 0,
                $parsed['usage']['output_tokens'] ?? 0
            );
        }

        $mappedReason = $finishReason ? $this->mapFinishReason($finishReason) : null;

        return StreamChunk::messageStop($mappedReason, $usage);
    }

    /**
     * Maps Anthropic finish reason to standard format.
     *
     * @param string $reason The Anthropic stop reason
     *
     * @return string The standard finish reason
     */
    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'end_turn', 'stop_sequence' => Response::FINISH_STOP,
            'tool_use' => Response::FINISH_TOOL_CALLS,
            'max_tokens' => Response::FINISH_LENGTH,
            default => Response::FINISH_STOP,
        };
    }
}
