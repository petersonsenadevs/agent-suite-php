<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

use Generator;
use Iterator;

/**
 * Interface for streaming response handlers.
 *
 * This interface extends Iterator to allow streaming responses to be processed
 * chunk by chunk. It provides methods for registering callbacks and accumulating
 * the full response.
 *
 * @package AgentPHP\Contracts
 */
interface StreamInterface extends Iterator
{
    /**
     * Gets a generator that yields response chunks.
     *
     * Each chunk represents a portion of the LLM's response as it is received.
     * The format of chunks may vary by provider but typically includes the
     * incremental text content.
     *
     * Example usage:
     * ```php
     * foreach ($stream->getChunks() as $chunk) {
     *     echo $chunk->getText();
     *     flush();
     * }
     * ```
     *
     * @return Generator A generator yielding response chunks
     */
    public function getChunks(): Generator;

    /**
     * Registers a callback to be called for each chunk received.
     *
     * Multiple callbacks can be registered and will be called in order.
     * The callback receives the chunk as its argument.
     *
     * Example:
     * ```php
     * $stream->onChunk(function ($chunk) {
     *     echo $chunk->getText();
     * })->onChunk(function ($chunk) {
     *     $this->logger->debug('Chunk received', ['chunk' => $chunk]);
     * });
     * ```
     *
     * @param callable $callback The callback function to register
     *
     * @return self Returns self for method chaining
     */
    public function onChunk(callable $callback): self;

    /**
     * Consumes all chunks and returns the complete response.
     *
     * This method blocks until all chunks have been received and combines
     * them into a single Response object. Use this when you need the
     * complete response and don't need real-time streaming.
     *
     * Note: After calling this method, the stream is consumed and cannot
     * be iterated again.
     *
     * @return mixed The complete Response object (AgentPHP\Core\Response)
     */
    public function getFullResponse();
}
