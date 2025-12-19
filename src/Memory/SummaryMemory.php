<?php

declare(strict_types=1);

namespace AgentPHP\Memory;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Core\Message;
use JsonSerializable;

/**
 * Memory with summarization support.
 *
 * Maintains recent conversation in full detail while storing
 * older conversations as summaries. Requires a summarization
 * callback to be set for automatic summarization.
 *
 * @package AgentPHP\Memory
 */
class SummaryMemory implements MemoryInterface, JsonSerializable
{
    /**
     * @var InMemoryStore Recent messages stored in full
     */
    private InMemoryStore $recentMessages;

    /**
     * @var Message|null The current summary of older messages
     */
    private ?Message $summary = null;

    /**
     * @var Message|null The system message
     */
    private ?Message $systemMessage = null;

    /**
     * @var TokenCounter Token counter
     */
    private TokenCounter $tokenCounter;

    /**
     * @var int Maximum tokens for recent messages before summarization
     */
    private int $maxRecentTokens;

    /**
     * @var int Number of recent messages to always keep
     */
    private int $keepRecentCount;

    /**
     * @var callable|null Summarization callback
     */
    private $summarizer = null;

    /**
     * Creates a new SummaryMemory instance.
     *
     * @param int               $maxRecentTokens Max tokens for recent messages
     * @param int               $keepRecentCount Number of messages to always keep
     * @param TokenCounter|null $tokenCounter    Optional token counter
     */
    public function __construct(
        int $maxRecentTokens = 2000,
        int $keepRecentCount = 4,
        ?TokenCounter $tokenCounter = null
    ) {
        $this->maxRecentTokens = $maxRecentTokens;
        $this->keepRecentCount = $keepRecentCount;
        $this->tokenCounter = $tokenCounter ?? new TokenCounter();
        $this->recentMessages = new InMemoryStore($this->tokenCounter);
    }

    /**
     * Sets the summarization callback.
     *
     * The callback receives an array of Message objects and should return
     * a summary string.
     *
     * @param callable $summarizer Function(Message[] $messages): string
     *
     * @return self
     */
    public function setSummarizer(callable $summarizer): self
    {
        $this->summarizer = $summarizer;

        return $this;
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
        if (is_string($message)) {
            $message = Message::system($message);
        }

        $this->systemMessage = $message;

        return $this;
    }

    /**
     * Gets the system message.
     *
     * @return Message|null
     */
    public function getSystemMessage(): ?Message
    {
        return $this->systemMessage;
    }

    /**
     * Sets the summary directly.
     *
     * @param string $summary The summary text
     *
     * @return self
     */
    public function setSummary(string $summary): self
    {
        $this->summary = Message::system(
            "Previous conversation summary:\n{$summary}"
        );

        return $this;
    }

    /**
     * Gets the current summary.
     *
     * @return string|null
     */
    public function getSummary(): ?string
    {
        if ($this->summary === null) {
            return null;
        }

        // Extract summary from message content
        $content = $this->summary->getContent();
        $prefix = "Previous conversation summary:\n";

        if (strpos($content, $prefix) === 0) {
            return substr($content, strlen($prefix));
        }

        return $content;
    }

    /**
     * Checks if a summary exists.
     *
     * @return bool
     */
    public function hasSummary(): bool
    {
        return $this->summary !== null;
    }

    /**
     * Adds a message.
     *
     * @param Message $message The message to add
     *
     * @return void
     */
    public function add($message): void
    {
        $this->recentMessages->add($message);
        $this->checkAndSummarize();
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
        $this->recentMessages->add(Message::user($content, $metadata));
        $this->checkAndSummarize();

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
        $this->recentMessages->add(Message::assistant($content, $metadata));
        $this->checkAndSummarize();

        return $this;
    }

    /**
     * Gets all messages including system and summary.
     *
     * @return Message[]
     */
    public function getMessages(): array
    {
        $messages = [];

        // Add system message first
        if ($this->systemMessage !== null) {
            $messages[] = $this->systemMessage;
        }

        // Add summary if exists
        if ($this->summary !== null) {
            $messages[] = $this->summary;
        }

        // Add recent messages
        return array_merge($messages, $this->recentMessages->getMessages());
    }

    /**
     * Gets only recent messages (no system/summary).
     *
     * @return Message[]
     */
    public function getRecentMessages(): array
    {
        return $this->recentMessages->getMessages();
    }

    /**
     * Clears all memory.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->recentMessages->clear();
        $this->summary = null;
        $this->systemMessage = null;
    }

    /**
     * Clears conversation but keeps system message.
     *
     * @return self
     */
    public function clearConversation(): self
    {
        $this->recentMessages->clear();
        $this->summary = null;

        return $this;
    }

    /**
     * Gets the token count.
     *
     * @return int
     */
    public function getTokenCount(): int
    {
        $tokens = $this->recentMessages->getTokenCount();

        if ($this->systemMessage !== null) {
            $tokens += $this->tokenCounter->countMessage($this->systemMessage);
        }

        if ($this->summary !== null) {
            $tokens += $this->tokenCounter->countMessage($this->summary);
        }

        return $tokens;
    }

    /**
     * Gets the recent messages token count.
     *
     * @return int
     */
    public function getRecentTokenCount(): int
    {
        return $this->recentMessages->getTokenCount();
    }

    /**
     * Gets the message count.
     *
     * @return int
     */
    public function getMessageCount(): int
    {
        return count($this->recentMessages);
    }

    /**
     * Checks if memory is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->recentMessages->isEmpty() && $this->summary === null;
    }

    /**
     * Forces summarization of current messages.
     *
     * @return bool True if summarization occurred
     */
    public function forceSummarize(): bool
    {
        if ($this->summarizer === null) {
            return false;
        }

        $messages = $this->recentMessages->getMessages();

        if (count($messages) <= $this->keepRecentCount) {
            return false;
        }

        // Messages to summarize (older ones)
        $toSummarize = array_slice($messages, 0, -$this->keepRecentCount);

        // Include existing summary in what we're summarizing
        if ($this->summary !== null) {
            array_unshift($toSummarize, $this->summary);
        }

        // Call summarizer
        $summaryText = ($this->summarizer)($toSummarize);

        // Update summary
        $this->setSummary($summaryText);

        // Keep only recent messages
        $toKeep = array_slice($messages, -$this->keepRecentCount);
        $this->recentMessages->clear();

        foreach ($toKeep as $message) {
            $this->recentMessages->add($message);
        }

        return true;
    }

    /**
     * Checks if summarization is needed and performs it.
     *
     * @return void
     */
    private function checkAndSummarize(): void
    {
        if ($this->summarizer === null) {
            return;
        }

        $recentTokens = $this->getRecentTokenCount();

        if ($recentTokens > $this->maxRecentTokens) {
            $this->forceSummarize();
        }
    }

    /**
     * Sets the max recent tokens.
     *
     * @param int $maxTokens The maximum tokens
     *
     * @return self
     */
    public function setMaxRecentTokens(int $maxTokens): self
    {
        $this->maxRecentTokens = $maxTokens;

        return $this;
    }

    /**
     * Sets the number of recent messages to keep.
     *
     * @param int $count The count
     *
     * @return self
     */
    public function setKeepRecentCount(int $count): self
    {
        $this->keepRecentCount = $count;

        return $this;
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'max_recent_tokens' => $this->maxRecentTokens,
            'keep_recent_count' => $this->keepRecentCount,
            'recent_messages' => $this->recentMessages->toArray(),
        ];

        if ($this->systemMessage !== null) {
            $data['system_message'] = $this->systemMessage->toArray();
        }

        if ($this->summary !== null) {
            $data['summary'] = $this->getSummary();
        }

        return $data;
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
        $memory = new self(
            $data['max_recent_tokens'] ?? 2000,
            $data['keep_recent_count'] ?? 4,
            $tokenCounter
        );

        if (isset($data['system_message'])) {
            $memory->setSystemMessage(Message::fromArray($data['system_message']));
        }

        if (isset($data['summary'])) {
            $memory->setSummary($data['summary']);
        }

        if (isset($data['recent_messages'])) {
            foreach ($data['recent_messages'] as $messageData) {
                $memory->recentMessages->add(Message::fromArray($messageData));
            }
        }

        return $memory;
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
