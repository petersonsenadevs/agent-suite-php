<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Memory\ConversationMemory;
use DateTimeImmutable;
use JsonSerializable;

/**
 * Manages conversation state and history.
 *
 * Wraps a memory interface and provides additional conversation
 * metadata and state management.
 *
 * @package AgentPHP\Core
 */
class Conversation implements JsonSerializable
{
    /**
     * @var string The conversation ID
     */
    private string $id;

    /**
     * @var MemoryInterface The memory backend
     */
    private MemoryInterface $memory;

    /**
     * @var array Conversation metadata
     */
    private array $metadata = [];

    /**
     * @var DateTimeImmutable When the conversation started
     */
    private DateTimeImmutable $startedAt;

    /**
     * @var DateTimeImmutable|null When the conversation was last updated
     */
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @var string|null The agent name associated with this conversation
     */
    private ?string $agentName = null;

    /**
     * @var int Total turn count
     */
    private int $turnCount = 0;

    /**
     * @var Usage|null Accumulated usage statistics
     */
    private ?Usage $totalUsage = null;

    /**
     * @var array Conversation state flags
     */
    private array $state = [
        'active' => true,
        'paused' => false,
        'completed' => false,
    ];

    /**
     * Creates a new Conversation instance.
     *
     * @param MemoryInterface|null $memory   The memory backend
     * @param string|null          $id       Optional conversation ID
     */
    public function __construct(
        ?MemoryInterface $memory = null,
        ?string $id = null
    ) {
        $this->id = $id ?? $this->generateId();
        $this->memory = $memory ?? new ConversationMemory();
        $this->startedAt = new DateTimeImmutable();
    }

    /**
     * Creates a new conversation.
     *
     * @param MemoryInterface|null $memory The memory backend
     *
     * @return self
     */
    public static function create(?MemoryInterface $memory = null): self
    {
        return new self($memory);
    }

    /**
     * Creates a conversation with a specific ID.
     *
     * @param string               $id     The conversation ID
     * @param MemoryInterface|null $memory The memory backend
     *
     * @return self
     */
    public static function withId(string $id, ?MemoryInterface $memory = null): self
    {
        return new self($memory, $id);
    }

    /**
     * Gets the conversation ID.
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Gets the memory backend.
     *
     * @return MemoryInterface
     */
    public function getMemory(): MemoryInterface
    {
        return $this->memory;
    }

    /**
     * Adds a message to the conversation.
     *
     * @param Message $message The message to add
     *
     * @return self
     */
    public function addMessage(Message $message): self
    {
        $this->memory->add($message);
        $this->updatedAt = new DateTimeImmutable();

        // Increment turn count for user messages
        if ($message->getRole() === Message::ROLE_USER) {
            $this->turnCount++;
        }

        return $this;
    }

    /**
     * Adds a user message.
     *
     * @param string $content The message content
     *
     * @return self
     */
    public function addUserMessage(string $content): self
    {
        return $this->addMessage(Message::user($content));
    }

    /**
     * Adds an assistant message.
     *
     * @param string $content The message content
     *
     * @return self
     */
    public function addAssistantMessage(string $content): self
    {
        return $this->addMessage(Message::assistant($content));
    }

    /**
     * Adds a tool message.
     *
     * @param string $content    The tool result
     * @param string $toolCallId The tool call ID
     * @param string $toolName   The tool name
     *
     * @return self
     */
    public function addToolMessage(string $content, string $toolCallId, string $toolName): self
    {
        return $this->addMessage(Message::tool($content, $toolCallId, $toolName));
    }

    /**
     * Adds messages from a response.
     *
     * @param Response $response The response
     *
     * @return self
     */
    public function addResponse(Response $response): self
    {
        $this->addMessage($response->getMessage());

        if ($response->getUsage() !== null) {
            $this->addUsage($response->getUsage());
        }

        return $this;
    }

    /**
     * Gets the conversation history.
     *
     * @return Message[]
     */
    public function getHistory(): array
    {
        return $this->memory->getMessages();
    }

    /**
     * Gets the message count.
     *
     * @return int
     */
    public function getMessageCount(): int
    {
        return count($this->memory->getMessages());
    }

    /**
     * Gets the token count.
     *
     * @return int
     */
    public function getTokenCount(): int
    {
        return $this->memory->getTokenCount();
    }

    /**
     * Clears the conversation history.
     *
     * @param bool $preserveMetadata Whether to keep metadata
     *
     * @return self
     */
    public function clear(bool $preserveMetadata = true): self
    {
        $this->memory->clear();
        $this->turnCount = 0;
        $this->totalUsage = null;
        $this->updatedAt = new DateTimeImmutable();

        if (!$preserveMetadata) {
            $this->metadata = [];
        }

        return $this;
    }

    /**
     * Resets the conversation to a fresh state.
     *
     * @return self
     */
    public function reset(): self
    {
        $this->clear(false);
        $this->state = [
            'active' => true,
            'paused' => false,
            'completed' => false,
        ];

        return $this;
    }

    /**
     * Gets conversation metadata.
     *
     * @return array
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Sets conversation metadata.
     *
     * @param array $metadata The metadata
     *
     * @return self
     */
    public function setMetadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * Sets a metadata value.
     *
     * @param string $key   The key
     * @param mixed  $value The value
     *
     * @return self
     */
    public function setMetadataValue(string $key, $value): self
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    /**
     * Gets a metadata value.
     *
     * @param string $key     The key
     * @param mixed  $default Default value
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Checks if metadata key exists.
     *
     * @param string $key The key
     *
     * @return bool
     */
    public function hasMetadata(string $key): bool
    {
        return array_key_exists($key, $this->metadata);
    }

    /**
     * Removes a metadata key.
     *
     * @param string $key The key
     *
     * @return self
     */
    public function removeMetadata(string $key): self
    {
        unset($this->metadata[$key]);

        return $this;
    }

    /**
     * Gets when the conversation started.
     *
     * @return DateTimeImmutable
     */
    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    /**
     * Gets when the conversation was last updated.
     *
     * @return DateTimeImmutable|null
     */
    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Gets the agent name.
     *
     * @return string|null
     */
    public function getAgentName(): ?string
    {
        return $this->agentName;
    }

    /**
     * Sets the agent name.
     *
     * @param string|null $name The agent name
     *
     * @return self
     */
    public function setAgentName(?string $name): self
    {
        $this->agentName = $name;

        return $this;
    }

    /**
     * Gets the turn count.
     *
     * @return int
     */
    public function getTurnCount(): int
    {
        return $this->turnCount;
    }

    /**
     * Gets the total usage.
     *
     * @return Usage|null
     */
    public function getTotalUsage(): ?Usage
    {
        return $this->totalUsage;
    }

    /**
     * Adds usage to the total.
     *
     * @param Usage $usage The usage to add
     *
     * @return self
     */
    public function addUsage(Usage $usage): self
    {
        if ($this->totalUsage === null) {
            $this->totalUsage = $usage;
        } else {
            $this->totalUsage = $this->totalUsage->add($usage);
        }

        return $this;
    }

    /**
     * Checks if the conversation is active.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->state['active'] && !$this->state['paused'] && !$this->state['completed'];
    }

    /**
     * Checks if the conversation is paused.
     *
     * @return bool
     */
    public function isPaused(): bool
    {
        return $this->state['paused'];
    }

    /**
     * Checks if the conversation is completed.
     *
     * @return bool
     */
    public function isCompleted(): bool
    {
        return $this->state['completed'];
    }

    /**
     * Pauses the conversation.
     *
     * @return self
     */
    public function pause(): self
    {
        $this->state['paused'] = true;

        return $this;
    }

    /**
     * Resumes the conversation.
     *
     * @return self
     */
    public function resume(): self
    {
        $this->state['paused'] = false;

        return $this;
    }

    /**
     * Marks the conversation as completed.
     *
     * @return self
     */
    public function complete(): self
    {
        $this->state['completed'] = true;
        $this->state['active'] = false;

        return $this;
    }

    /**
     * Deactivates the conversation.
     *
     * @return self
     */
    public function deactivate(): self
    {
        $this->state['active'] = false;

        return $this;
    }

    /**
     * Gets the conversation state.
     *
     * @return array
     */
    public function getState(): array
    {
        return $this->state;
    }

    /**
     * Gets the last message.
     *
     * @return Message|null
     */
    public function getLastMessage(): ?Message
    {
        $messages = $this->memory->getMessages();

        return empty($messages) ? null : end($messages);
    }

    /**
     * Gets the last user message.
     *
     * @return Message|null
     */
    public function getLastUserMessage(): ?Message
    {
        $messages = $this->memory->getMessages();

        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if ($messages[$i]->getRole() === Message::ROLE_USER) {
                return $messages[$i];
            }
        }

        return null;
    }

    /**
     * Gets the last assistant message.
     *
     * @return Message|null
     */
    public function getLastAssistantMessage(): ?Message
    {
        $messages = $this->memory->getMessages();

        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if ($messages[$i]->getRole() === Message::ROLE_ASSISTANT) {
                return $messages[$i];
            }
        }

        return null;
    }

    /**
     * Checks if the conversation is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->getMessageCount() === 0;
    }

    /**
     * Gets the conversation duration in seconds.
     *
     * @return int
     */
    public function getDuration(): int
    {
        $end = $this->updatedAt ?? new DateTimeImmutable();

        return $end->getTimestamp() - $this->startedAt->getTimestamp();
    }

    /**
     * Forks the conversation (creates a copy with a new ID).
     *
     * @return self
     */
    public function fork(): self
    {
        $fork = new self(null, $this->generateId());

        // Copy messages
        foreach ($this->memory->getMessages() as $message) {
            $fork->addMessage($message);
        }

        // Copy metadata
        $fork->metadata = $this->metadata;
        $fork->agentName = $this->agentName;
        $fork->turnCount = $this->turnCount;
        $fork->totalUsage = $this->totalUsage;

        // Set parent reference
        $fork->setMetadataValue('forked_from', $this->id);

        return $fork;
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        $messages = [];
        foreach ($this->memory->getMessages() as $message) {
            $messages[] = $message->toArray();
        }

        return [
            'id' => $this->id,
            'agent_name' => $this->agentName,
            'messages' => $messages,
            'metadata' => $this->metadata,
            'started_at' => $this->startedAt->format('c'),
            'updated_at' => $this->updatedAt?->format('c'),
            'turn_count' => $this->turnCount,
            'total_usage' => $this->totalUsage?->toArray(),
            'state' => $this->state,
        ];
    }

    /**
     * Creates from array format.
     *
     * @param array                $data   The data array
     * @param MemoryInterface|null $memory Optional memory backend
     *
     * @return self
     */
    public static function fromArray(array $data, ?MemoryInterface $memory = null): self
    {
        $conversation = new self($memory, $data['id'] ?? null);

        if (isset($data['agent_name'])) {
            $conversation->agentName = $data['agent_name'];
        }

        if (isset($data['messages'])) {
            foreach ($data['messages'] as $messageData) {
                $conversation->addMessage(Message::fromArray($messageData));
            }
        }

        if (isset($data['metadata'])) {
            $conversation->metadata = $data['metadata'];
        }

        if (isset($data['started_at'])) {
            $conversation->startedAt = new DateTimeImmutable($data['started_at']);
        }

        if (isset($data['updated_at'])) {
            $conversation->updatedAt = new DateTimeImmutable($data['updated_at']);
        }

        if (isset($data['turn_count'])) {
            $conversation->turnCount = $data['turn_count'];
        }

        if (isset($data['total_usage'])) {
            $conversation->totalUsage = Usage::fromArray($data['total_usage']);
        }

        if (isset($data['state'])) {
            $conversation->state = array_merge($conversation->state, $data['state']);
        }

        return $conversation;
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Generates a unique conversation ID.
     *
     * @return string
     */
    private function generateId(): string
    {
        return 'conv_' . bin2hex(random_bytes(12));
    }
}
