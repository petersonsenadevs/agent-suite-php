<?php

declare(strict_types=1);

namespace AgentPHP\Memory;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Core\Message;
use Countable;
use IteratorAggregate;
use Traversable;
use ArrayIterator;
use JsonSerializable;

/**
 * Simple array-based message storage.
 *
 * Stores messages in memory with no persistence.
 * Thread-safe for single-request contexts.
 *
 * @package AgentPHP\Memory
 * @implements IteratorAggregate<int, Message>
 */
class InMemoryStore implements MemoryInterface, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @var Message[] Stored messages
     */
    private array $messages = [];

    /**
     * @var TokenCounter Token counter for estimations
     */
    private TokenCounter $tokenCounter;

    /**
     * @var int|null Cached token count
     */
    private ?int $cachedTokenCount = null;

    /**
     * Creates a new InMemoryStore instance.
     *
     * @param TokenCounter|null $tokenCounter Optional token counter
     */
    public function __construct(?TokenCounter $tokenCounter = null)
    {
        $this->tokenCounter = $tokenCounter ?? new TokenCounter();
    }

    /**
     * Adds a message to the store.
     *
     * @param Message $message The message to add
     *
     * @return void
     */
    public function add($message): void
    {
        $this->messages[] = $message;
        $this->cachedTokenCount = null;
    }

    /**
     * Adds multiple messages to the store.
     *
     * @param Message[] $messages The messages to add
     *
     * @return void
     */
    public function addMany(array $messages): void
    {
        foreach ($messages as $message) {
            $this->messages[] = $message;
        }
        $this->cachedTokenCount = null;
    }

    /**
     * Gets all messages.
     *
     * @return Message[]
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Gets the last N messages.
     *
     * @param int $count Number of messages to get
     *
     * @return Message[]
     */
    public function getLastN(int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        return array_slice($this->messages, -$count);
    }

    /**
     * Gets the first N messages.
     *
     * @param int $count Number of messages to get
     *
     * @return Message[]
     */
    public function getFirstN(int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        return array_slice($this->messages, 0, $count);
    }

    /**
     * Gets a message by index.
     *
     * @param int $index The message index
     *
     * @return Message|null
     */
    public function get(int $index): ?Message
    {
        return $this->messages[$index] ?? null;
    }

    /**
     * Gets the first message.
     *
     * @return Message|null
     */
    public function first(): ?Message
    {
        return $this->messages[0] ?? null;
    }

    /**
     * Gets the last message.
     *
     * @return Message|null
     */
    public function last(): ?Message
    {
        if (empty($this->messages)) {
            return null;
        }

        return $this->messages[count($this->messages) - 1];
    }

    /**
     * Clears all messages.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->messages = [];
        $this->cachedTokenCount = null;
    }

    /**
     * Removes the last N messages.
     *
     * @param int $count Number of messages to remove
     *
     * @return Message[] The removed messages
     */
    public function removeLast(int $count = 1): array
    {
        if ($count <= 0) {
            return [];
        }

        $removed = array_splice($this->messages, -$count);
        $this->cachedTokenCount = null;

        return $removed;
    }

    /**
     * Removes the first N messages.
     *
     * @param int $count Number of messages to remove
     *
     * @return Message[] The removed messages
     */
    public function removeFirst(int $count = 1): array
    {
        if ($count <= 0) {
            return [];
        }

        $removed = array_splice($this->messages, 0, $count);
        $this->cachedTokenCount = null;

        return $removed;
    }

    /**
     * Gets the estimated token count.
     *
     * @return int
     */
    public function getTokenCount(): int
    {
        if ($this->cachedTokenCount === null) {
            $this->cachedTokenCount = $this->tokenCounter->countMessages($this->messages);
        }

        return $this->cachedTokenCount;
    }

    /**
     * Checks if the store is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->messages);
    }

    /**
     * Gets messages filtered by role.
     *
     * @param string $role The role to filter by
     *
     * @return Message[]
     */
    public function getByRole(string $role): array
    {
        return array_values(
            array_filter(
                $this->messages,
                fn(Message $m) => $m->getRole() === $role
            )
        );
    }

    /**
     * Gets user messages.
     *
     * @return Message[]
     */
    public function getUserMessages(): array
    {
        return $this->getByRole(Message::ROLE_USER);
    }

    /**
     * Gets assistant messages.
     *
     * @return Message[]
     */
    public function getAssistantMessages(): array
    {
        return $this->getByRole(Message::ROLE_ASSISTANT);
    }

    /**
     * Replaces a message at a given index.
     *
     * @param int     $index   The index
     * @param Message $message The new message
     *
     * @return bool True if replaced
     */
    public function replace(int $index, Message $message): bool
    {
        if (!isset($this->messages[$index])) {
            return false;
        }

        $this->messages[$index] = $message;
        $this->cachedTokenCount = null;

        return true;
    }

    /**
     * @inheritDoc
     */
    public function count(): int
    {
        return count($this->messages);
    }

    /**
     * @inheritDoc
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->messages);
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        return array_map(fn(Message $m) => $m->toArray(), $this->messages);
    }

    /**
     * Creates from array format.
     *
     * @param array             $data         The message data arrays
     * @param TokenCounter|null $tokenCounter Optional token counter
     *
     * @return self
     */
    public static function fromArray(array $data, ?TokenCounter $tokenCounter = null): self
    {
        $store = new self($tokenCounter);

        foreach ($data as $messageData) {
            $store->add(Message::fromArray($messageData));
        }

        return $store;
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
