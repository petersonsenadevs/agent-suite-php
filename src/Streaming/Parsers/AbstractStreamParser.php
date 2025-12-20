<?php

declare(strict_types=1);

namespace AgentPHP\Streaming\Parsers;

use AgentPHP\Contracts\Streaming\StreamParserInterface;
use AgentPHP\Core\StreamChunk;

/**
 * Abstract base class for stream parsers.
 *
 * Provides common functionality for parsing streaming responses from LLM providers.
 */
abstract class AbstractStreamParser implements StreamParserInterface
{
    /**
     * Parses JSON data from a string.
     *
     * @param string $data The JSON string
     *
     * @return array|null Parsed array or null on failure
     */
    protected function parseJson(string $data): ?array
    {
        if ($data === '' || $data === $this->getDoneSignal()) {
            return null;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Creates an error chunk from parsed error data.
     *
     * @param array $error The error data
     *
     * @return StreamChunk The error chunk
     */
    protected function createErrorChunk(array $error): StreamChunk
    {
        return StreamChunk::error(
            $error['message'] ?? 'Unknown error',
            ['error' => $error]
        );
    }
}
