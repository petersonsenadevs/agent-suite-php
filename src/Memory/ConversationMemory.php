<?php

declare(strict_types=1);

namespace AgentPHP\Memory;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Core\Message;
use JsonSerializable;

/**
 * Full conversation history memory.
 *
 * Stores the complete conversation history including an optional
 * system message that is always included at the beginning.
 *
 * @package AgentPHP\Memory
 */
class ConversationMemory implements MemoryInterface, JsonSerializable
{
    /**
     * @var InMemoryStore The message store
     */
    private InMemoryStore $store;

    /**
     * @var Message|null The system message
     */
    private ?Message $systemMessage = null;

    /**
     * @var TokenCounter Token counter
     */
    private TokenCounter $tokenCounter;

    /**
     * Creates a new ConversationMemory instance.
     *
     * @param TokenCounter|null $tokenCounter Optional token counter
     */
    public function __construct(?TokenCounter $tokenCounter = null)
    {
        $this->tokenCounter = $tokenCounter ?? new TokenCounter();
        $this->store = new InMemoryStore($this->tokenCounter);
    }

    /**
     * Sets the system message.
     *
     * The system message is always included at the beginning of the
     * message list returned by getMessages().
     *
     * @param Message|string $message The system message or content string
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
     * Checks if a system message is set.
     *
     * @return bool
     */
    public function hasSystemMessage(): bool
    {
        return $this->systemMessage !== null;
    }

    /**
     * Clears the system message.
     *
     * @return self
     */
    public function clearSystemMessage(): self
    {
        $this->systemMessage = null;

        return $this;
    }

    /**
     * Adds a message to the conversation.
     *
     * @param Message $message The message to add
     *
     * @return void
     */
    public function add($message): void
    {
        $this->store->add($message);
    }

    /**
     * Adds a user message.
     *
     * @param string $content The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public function addUserMessage(string $content, array $metadata = []): self
    {
        $this->store->add(Message::user($content, $metadata));

        return $this;
    }

    /**
     * Adds an assistant message.
     *
     * @param string $content The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public function addAssistantMessage(string $content, array $metadata = []): self
    {
        $this->store->add(Message::assistant($content, $metadata));

        return $this;
    }

    /**
     * Adds a tool message.
     *
     * @param string $content    The tool result content
     * @param string $toolCallId The tool call ID
     * @param string $toolName   The tool name
     * @param array  $metadata   Optional metadata
     *
     * @return self
     */
    public function addToolMessage(
        string $content,
        string $toolCallId,
        string $toolName,
        array $metadata = []
    ): self {
        $this->store->add(Message::tool($content, $toolCallId, $toolName, $metadata));

        return $this;
    }

    /**
     * Gets all messages including the system message.
     *
     * @return Message[]
     */
    public function getMessages(): array
    {
        $messages = [];

        if ($this->systemMessage !== null) {
            $messages[] = $this->systemMessage;
        }

        return array_merge($messages, $this->store->getMessages());
    }

    /**
     * Gets messages without the system message.
     *
     * @return Message[]
     */
    public function getMessagesWithoutSystem(): array
    {
        return $this->store->getMessages();
    }

    /**
     * Gets the last N messages (excluding system message).
     *
     * @param int $count Number of messages
     *
     * @return Message[]
     */
    public function getLastN(int $count): array
    {
        return $this->store->getLastN($count);
    }

    /**
     * Gets the last N messages with the system message prepended.
     *
     * @param int $count Number of conversation messages
     *
     * @return Message[]
     */
    public function getLastNWithSystem(int $count): array
    {
        $messages = [];

        if ($this->systemMessage !== null) {
            $messages[] = $this->systemMessage;
        }

        return array_merge($messages, $this->store->getLastN($count));
    }

    /**
     * Clears all messages (including system message).
     *
     * @return void
     */
    public function clear(): void
    {
        $this->store->clear();
        $this->systemMessage = null;
    }

    /**
     * Clears conversation messages but keeps system message.
     *
     * @return self
     */
    public function clearConversation(): self
    {
        $this->store->clear();

        return $this;
    }

    /**
     * Gets the token count including system message.
     *
     * @return int
     */
    public function getTokenCount(): int
    {
        $tokens = $this->store->getTokenCount();

        if ($this->systemMessage !== null) {
            $tokens += $this->tokenCounter->countMessage($this->systemMessage);
        }

        return $tokens;
    }

    /**
     * Gets the token count of just the system message.
     *
     * @return int
     */
    public function getSystemMessageTokenCount(): int
    {
        if ($this->systemMessage === null) {
            return 0;
        }

        return $this->tokenCounter->countMessage($this->systemMessage);
    }

    /**
     * Gets the token count of conversation messages only.
     *
     * @return int
     */
    public function getConversationTokenCount(): int
    {
        return $this->store->getTokenCount();
    }

    /**
     * Gets the message count (excluding system message).
     *
     * @return int
     */
    public function getMessageCount(): int
    {
        return count($this->store);
    }

    /**
     * Gets the total message count (including system message).
     *
     * @return int
     */
    public function getTotalMessageCount(): int
    {
        $count = count($this->store);

        if ($this->systemMessage !== null) {
            $count++;
        }

        return $count;
    }

    /**
     * Checks if the conversation is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->store->isEmpty();
    }

    /**
     * Gets the last message.
     *
     * @return Message|null
     */
    public function getLastMessage(): ?Message
    {
        return $this->store->last();
    }

    /**
     * Gets the last user message.
     *
     * @return Message|null
     */
    public function getLastUserMessage(): ?Message
    {
        $userMessages = $this->store->getUserMessages();

        return empty($userMessages) ? null : end($userMessages);
    }

    /**
     * Gets the last assistant message.
     *
     * @return Message|null
     */
    public function getLastAssistantMessage(): ?Message
    {
        $assistantMessages = $this->store->getAssistantMessages();

        return empty($assistantMessages) ? null : end($assistantMessages);
    }

    /**
     * Converts to array format.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'messages' => $this->store->toArray(),
        ];

        if ($this->systemMessage !== null) {
            $data['system_message'] = $this->systemMessage->toArray();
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
        $memory = new self($tokenCounter);

        if (isset($data['system_message'])) {
            $memory->setSystemMessage(Message::fromArray($data['system_message']));
        }

        if (isset($data['messages'])) {
            foreach ($data['messages'] as $messageData) {
                $memory->add(Message::fromArray($messageData));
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
