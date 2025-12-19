<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

/**
 * Interface for conversation memory implementations.
 *
 * Memory stores conversation history and provides it to the LLM for context.
 * Different implementations can provide various strategies for managing
 * conversation history (e.g., full history, sliding window, summarization).
 *
 * @package AgentPHP\Contracts
 */
interface MemoryInterface
{
    /**
     * Adds a message to the conversation memory.
     *
     * @param mixed $message The message to add (AgentPHP\Core\Message)
     *
     * @return void
     */
    public function add($message): void;

    /**
     * Gets all messages in the conversation memory.
     *
     * Returns messages in chronological order, ready to be sent to the LLM.
     * The implementation may filter, truncate, or summarize messages based
     * on its memory strategy.
     *
     * @return array An array of Message objects
     */
    public function getMessages(): array;

    /**
     * Clears all messages from the conversation memory.
     *
     * @return void
     */
    public function clear(): void;

    /**
     * Gets the estimated token count of all messages in memory.
     *
     * This is used by token-aware memory implementations to manage
     * the context window size.
     *
     * @return int The estimated total token count
     */
    public function getTokenCount(): int;
}
