<?php

declare(strict_types=1);

namespace AgentPHP\Memory;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Core\Message;
use JsonSerializable;

/**
 * Token-aware sliding window memory.
 *
 * Maintains conversation history within a token limit by removing
 * oldest messages when the limit is exceeded. System message is
 * always preserved.
 *
 * @package AgentPHP\Memory
 */
class SlidingWindowMemory implements MemoryInterface, JsonSerializable
{
    /**
     * Default max tokens.
     */
    private const DEFAULT_MAX_TOKENS = 4000;

    /**
     * @var ConversationMemory The underlying conversation memory
     */
    private ConversationMemory $memory;

    /**
     * @var TokenCounter Token counter
     */
    private TokenCounter $tokenCounter;

    /**
     * @var int Maximum tokens allowed
     */
    private int $maxTokens;

    /**
     * @var int Reserved tokens for response
     */
    private int $reservedTokens;

    /**
     * Creates a new SlidingWindowMemory instance.
     *
     * @param int               $maxTokens      Maximum tokens allowed
     * @param int               $reservedTokens Tokens reserved for response
     * @param TokenCounter|null $tokenCounter   Optional token counter
     */
    public function __construct(
        int $maxTokens = self::DEFAULT_MAX_TOKENS,
        int $reservedTokens = 500,
        ?TokenCounter $tokenCounter = null
    ) {
        $this->maxTokens = $maxTokens;
        $this->reservedTokens = $reservedTokens;
        $this->tokenCounter = $tokenCounter ?? new TokenCounter();
        $this->memory = new ConversationMemory($this->tokenCounter);
    }

    /**
     * Creates a sliding window memory for a specific context size.
     *
     * @param int    $contextSize Total context window size
     * @param float  $usageRatio  Ratio of context to use (default 0.75)
     * @param string $provider    Provider name for token counting
     *
     * @return self
     */
    public static function forContextSize(
        int $contextSize,
        float $usageRatio = 0.75,
        string $provider = 'openai'
    ): self {
        $maxTokens = (int) floor($contextSize * $usageRatio);
        $reserved = (int) floor($contextSize * 0.15);

        $tokenCounter = match (strtolower($provider)) {
            'anthropic' => TokenCounter::forAnthropic(),
            'google' => TokenCounter::forGoogle(),
            default => TokenCounter::forOpenAI(),
        };

        return new self($maxTokens, $reserved, $tokenCounter);
    }

    /**
     * Sets the system message.
     *
     * @param Message|string $message The system message
     *
     * @return self
     */
    public function setSystemMessage($message): self
    {
        $this->memory->setSystemMessage($message);

        return $this;
    }

    /**
     * Gets the system message.
     *
     * @return Message|null
     */
    public function getSystemMessage(): ?Message
    {
        return $this->memory->getSystemMessage();
    }

    /**
     * Adds a message, trimming old messages if necessary.
     *
     * @param Message $message The message to add
     *
     * @return void
     */
    public function add($message): void
    {
        $this->memory->add($message);
        $this->trimToLimit();
    }

    /**
     * Adds a user message.
     *
     * @param string $content  The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public function addUserMessage(string $content, array $metadata = []): self
    {
        $this->memory->addUserMessage($content, $metadata);
        $this->trimToLimit();

        return $this;
    }

    /**
     * Adds an assistant message.
     *
     * @param string $content  The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public function addAssistantMessage(string $content, array $metadata = []): self
    {
        $this->memory->addAssistantMessage($content, $metadata);
        $this->trimToLimit();

        return $this;
    }

    /**
     * Gets messages within the token limit.
     *
     * @return Message[]
     */
    public function getMessages(): array
    {
        return $this->memory->getMessages();
    }

    /**
     * Clears all messages.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->memory->clear();
    }

    /**
     * Clears conversation but keeps system message.
     *
     * @return self
     */
    public function clearConversation(): self
    {
        $this->memory->clearConversation();

        return $this;
    }

    /**
     * Gets the current token count.
     *
     * @return int
     */
    public function getTokenCount(): int
    {
        return $this->memory->getTokenCount();
    }

    /**
     * Gets the available tokens for conversation.
     *
     * @return int
     */
    public function getAvailableTokens(): int
    {
        $available = $this->maxTokens - $this->reservedTokens - $this->getTokenCount();

        return max(0, $available);
    }

    /**
     * Gets the effective token limit for messages.
     *
     * @return int
     */
    public function getEffectiveLimit(): int
    {
        return $this->maxTokens - $this->reservedTokens;
    }

    /**
     * Gets the maximum token limit.
     *
     * @return int
     */
    public function getMaxTokens(): int
    {
        return $this->maxTokens;
    }

    /**
     * Sets the maximum token limit.
     *
     * @param int $maxTokens The maximum tokens
     *
     * @return self
     */
    public function setMaxTokens(int $maxTokens): self
    {
        $this->maxTokens = $maxTokens;
        $this->trimToLimit();

        return $this;
    }

    /**
     * Gets the reserved tokens.
     *
     * @return int
     */
    public function getReservedTokens(): int
    {
        return $this->reservedTokens;
    }

    /**
     * Sets the reserved tokens.
     *
     * @param int $reservedTokens The reserved tokens
     *
     * @return self
     */
    public function setReservedTokens(int $reservedTokens): self
    {
        $this->reservedTokens = $reservedTokens;
        $this->trimToLimit();

        return $this;
    }

    /**
     * Gets the message count.
     *
     * @return int
     */
    public function getMessageCount(): int
    {
        return $this->memory->getMessageCount();
    }

    /**
     * Checks if the memory is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->memory->isEmpty();
    }

    /**
     * Gets the usage ratio (current / max).
     *
     * @return float
     */
    public function getUsageRatio(): float
    {
        $effectiveLimit = $this->getEffectiveLimit();

        if ($effectiveLimit <= 0) {
            return 1.0;
        }

        return $this->getTokenCount() / $effectiveLimit;
    }

    /**
     * Checks if the memory is near capacity.
     *
     * @param float $threshold Threshold ratio (default 0.9)
     *
     * @return bool
     */
    public function isNearCapacity(float $threshold = 0.9): bool
    {
        return $this->getUsageRatio() >= $threshold;
    }

    /**
     * Trims messages to fit within the token limit.
     *
     * @return int Number of messages removed
     */
    private function trimToLimit(): int
    {
        $effectiveLimit = $this->getEffectiveLimit();
        $removed = 0;

        // Get messages without system
        $messages = $this->memory->getMessagesWithoutSystem();

        while ($this->getTokenCount() > $effectiveLimit && !empty($messages)) {
            // Remove oldest message (first in array)
            array_shift($messages);
            $removed++;

            // Rebuild memory with remaining messages
            $systemMessage = $this->memory->getSystemMessage();
            $this->memory->clearConversation();

            foreach ($messages as $message) {
                $this->memory->add($message);
            }
        }

        return $removed;
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'max_tokens' => $this->maxTokens,
            'reserved_tokens' => $this->reservedTokens,
            'memory' => $this->memory->toArray(),
        ];
    }

    /**
     * Creates from array format.
     *
     * @param array             $data         The data array
     * @param TokenCounter|null $tokenCounter Optional token counter
     *
     * @return self
     */
    public static function fromArray(array $data, ?TokenCounter $tokenCounter = null): self
    {
        $window = new self(
            $data['max_tokens'] ?? self::DEFAULT_MAX_TOKENS,
            $data['reserved_tokens'] ?? 500,
            $tokenCounter
        );

        if (isset($data['memory'])) {
            $memory = ConversationMemory::fromArray($data['memory'], $tokenCounter);

            if ($memory->hasSystemMessage()) {
                $window->setSystemMessage($memory->getSystemMessage());
            }

            foreach ($memory->getMessagesWithoutSystem() as $message) {
                $window->memory->add($message);
            }
        }

        return $window;
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
