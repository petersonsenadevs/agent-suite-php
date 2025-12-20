<?php

declare(strict_types=1);

namespace AgentPHP\Streaming\Parsers;

use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\Usage;

/**
 * Stream parser for OpenAI API.
 *
 * Handles the parsing of OpenAI SSE streaming responses.
 */
class OpenAIStreamParser extends AbstractStreamParser
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'openai';
    }

    /**
     * {@inheritdoc}
     */
    public function parseEvent(array $event): ?StreamChunk
    {
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        if ($this->isEndOfStream($event)) {
            return StreamChunk::done();
        }

        $parsed = $this->parseJson($data);

        if ($parsed === null) {
            return null;
        }

        if (isset($parsed['error'])) {
            return $this->createErrorChunk($parsed['error']);
        }

        return $this->parseStreamData($parsed);
    }

    /**
     * {@inheritdoc}
     */
    public function isEndOfStream(array $event): bool
    {
        return ($event['data'] ?? '') === $this->getDoneSignal();
    }

    /**
     * {@inheritdoc}
     */
    public function getDoneSignal(): string
    {
        return '[DONE]';
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCallDelta(array $data, int $index = 0): ?StreamChunk
    {
        return StreamChunk::toolCallDelta([
            'index' => $data['index'] ?? 0,
            'id' => $data['id'] ?? '',
            'function' => $data['function'] ?? [],
        ], $index);
    }

    /**
     * Parses the stream data from a decoded JSON response.
     *
     * @param array $parsed The parsed JSON data
     *
     * @return StreamChunk|null The parsed chunk or null
     */
    private function parseStreamData(array $parsed): ?StreamChunk
    {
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
                return $this->parseToolCallDelta($toolCallDelta, $index);
            }
        }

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
                $this->mapFinishReason($finishReason),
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
     * Maps OpenAI finish reason to standard format.
     *
     * @param string $reason The OpenAI finish reason
     *
     * @return string The standard finish reason
     */
    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'tool_calls', 'function_call' => Response::FINISH_TOOL_CALLS,
            'length' => Response::FINISH_LENGTH,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }
}
