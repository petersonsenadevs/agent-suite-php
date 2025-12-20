<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Streaming;

use AgentPHP\Core\StreamChunk;

/**
 * Interface for provider-specific stream parsing.
 *
 * Implementations handle the conversion of SSE events from
 * provider streaming APIs to StreamChunk objects.
 */
interface StreamParserInterface
{
    /**
     * Gets the provider name this parser is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Parses an SSE event into a StreamChunk.
     *
     * @param array $event Parsed SSE event with 'event' and 'data' keys
     *
     * @return StreamChunk|null Parsed chunk or null if event should be ignored
     */
    public function parseEvent(array $event): ?StreamChunk;

    /**
     * Checks if the event indicates end of stream.
     *
     * @param array $event Parsed SSE event
     *
     * @return bool True if this is the final event
     */
    public function isEndOfStream(array $event): bool;

    /**
     * Gets the data field name used in done signals.
     *
     * @return string The done signal (e.g., '[DONE]' for OpenAI)
     */
    public function getDoneSignal(): string;

    /**
     * Parses tool call delta from streaming data.
     *
     * @param array $data Tool call delta data
     * @param int $index Content block index
     *
     * @return StreamChunk|null Tool call chunk or null
     */
    public function parseToolCallDelta(array $data, int $index = 0): ?StreamChunk;
}
