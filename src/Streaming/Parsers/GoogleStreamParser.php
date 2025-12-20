<?php

declare(strict_types=1);

namespace AgentPHP\Streaming\Parsers;

use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\Usage;

/**
 * Stream parser for Google Gemini API.
 *
 * Handles the parsing of Google Gemini SSE streaming responses.
 */
class GoogleStreamParser extends AbstractStreamParser
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'google';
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

        // Google may send array responses
        $parsed = $this->parseGoogleData($data);

        if ($parsed === null) {
            return null;
        }

        // Handle error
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
        $data = $event['data'] ?? '';

        if ($data === '' || $data === $this->getDoneSignal()) {
            return false;
        }

        $parsed = $this->parseGoogleData($data);

        if ($parsed === null) {
            return false;
        }

        // Check if the candidate has a finish reason
        $candidate = $parsed['candidates'][0] ?? [];

        return isset($candidate['finishReason']);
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
            'index' => $index,
            'id' => $data['id'] ?? ('call_' . uniqid()),
            'name' => $data['name'] ?? '',
            'input' => $data['args'] ?? [],
        ], $index);
    }

    /**
     * Parses Google's data format (may be array or object).
     *
     * @param string $data The raw data string
     *
     * @return array|null The parsed data
     */
    private function parseGoogleData(string $data): ?array
    {
        // Google may send array responses
        if (str_starts_with($data, '[')) {
            $parsed = json_decode($data, true);

            if (is_array($parsed) && !empty($parsed)) {
                return $parsed[0];
            }

            return null;
        }

        return $this->parseJson($data);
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
                $toolCalls[] = $part['functionCall'];
            }
        }

        // Handle tool calls first
        if (!empty($toolCalls)) {
            foreach ($toolCalls as $fcall) {
                return $this->parseToolCallDelta([
                    'name' => $fcall['name'] ?? '',
                    'args' => $fcall['args'] ?? [],
                ], $index);
            }
        }

        // Handle finish
        if ($finishReason !== null) {
            $mappedReason = $this->mapFinishReason($finishReason);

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
     * @return string The standard finish reason
     */
    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'STOP' => Response::FINISH_STOP,
            'TOOL_CALL', 'FUNCTION_CALL' => Response::FINISH_TOOL_CALLS,
            'MAX_TOKENS' => Response::FINISH_LENGTH,
            'SAFETY', 'RECITATION' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }
}
