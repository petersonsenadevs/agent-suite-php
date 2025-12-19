<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\ValidationException;
use JsonSerializable;

/**
 * Represents a single message in a conversation.
 *
 * Messages are immutable value objects that carry conversation data between
 * the user, assistant, system, and tools.
 *
 * @package AgentPHP\Core
 */
class Message implements JsonSerializable
{
    /**
     * Role constants for message types.
     */
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_SYSTEM = 'system';
    public const ROLE_TOOL = 'tool';

    /**
     * Valid roles for messages.
     */
    private const VALID_ROLES = [
        self::ROLE_USER,
        self::ROLE_ASSISTANT,
        self::ROLE_SYSTEM,
        self::ROLE_TOOL,
    ];

    /**
     * @var string The role of the message sender
     */
    private string $role;

    /**
     * @var string The content of the message
     */
    private string $content;

    /**
     * @var string|null Optional name for the message sender
     */
    private ?string $name;

    /**
     * @var string|null Tool call ID for tool messages
     */
    private ?string $toolCallId;

    /**
     * @var array Additional metadata for the message
     */
    private array $metadata;

    /**
     * Creates a new Message instance.
     *
     * @param string      $role       The role of the message sender
     * @param string      $content    The content of the message
     * @param string|null $name       Optional name for the sender
     * @param string|null $toolCallId Tool call ID for tool messages
     * @param array       $metadata   Additional metadata
     *
     * @throws ValidationException If the role is invalid
     */
    public function __construct(
        string $role,
        string $content,
        ?string $name = null,
        ?string $toolCallId = null,
        array $metadata = []
    ) {
        $this->validateRole($role);

        $this->role = $role;
        $this->content = $content;
        $this->name = $name;
        $this->toolCallId = $toolCallId;
        $this->metadata = $metadata;
    }

    /**
     * Creates a user message.
     *
     * @param string $content  The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public static function user(string $content, array $metadata = []): self
    {
        return new self(self::ROLE_USER, $content, null, null, $metadata);
    }

    /**
     * Creates an assistant message.
     *
     * @param string $content  The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public static function assistant(string $content, array $metadata = []): self
    {
        return new self(self::ROLE_ASSISTANT, $content, null, null, $metadata);
    }

    /**
     * Creates a system message.
     *
     * @param string $content  The message content
     * @param array  $metadata Optional metadata
     *
     * @return self
     */
    public static function system(string $content, array $metadata = []): self
    {
        return new self(self::ROLE_SYSTEM, $content, null, null, $metadata);
    }

    /**
     * Creates a tool message.
     *
     * @param string $content    The tool result content
     * @param string $toolCallId The ID of the tool call this responds to
     * @param string $name       The name of the tool
     * @param array  $metadata   Optional metadata
     *
     * @return self
     */
    public static function tool(
        string $content,
        string $toolCallId,
        string $name,
        array $metadata = []
    ): self {
        return new self(self::ROLE_TOOL, $content, $name, $toolCallId, $metadata);
    }

    /**
     * Gets the role of the message sender.
     *
     * @return string
     */
    public function getRole(): string
    {
        return $this->role;
    }

    /**
     * Gets the content of the message.
     *
     * @return string
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Gets the name of the message sender.
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Gets the tool call ID.
     *
     * @return string|null
     */
    public function getToolCallId(): ?string
    {
        return $this->toolCallId;
    }

    /**
     * Gets the metadata.
     *
     * @return array
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Gets a specific metadata value.
     *
     * @param string $key     The metadata key
     * @param mixed  $default Default value if key doesn't exist
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Checks if this is a user message.
     *
     * @return bool
     */
    public function isUser(): bool
    {
        return $this->role === self::ROLE_USER;
    }

    /**
     * Checks if this is an assistant message.
     *
     * @return bool
     */
    public function isAssistant(): bool
    {
        return $this->role === self::ROLE_ASSISTANT;
    }

    /**
     * Checks if this is a system message.
     *
     * @return bool
     */
    public function isSystem(): bool
    {
        return $this->role === self::ROLE_SYSTEM;
    }

    /**
     * Checks if this is a tool message.
     *
     * @return bool
     */
    public function isTool(): bool
    {
        return $this->role === self::ROLE_TOOL;
    }

    /**
     * Creates a copy with additional metadata.
     *
     * @param array $metadata The metadata to add
     *
     * @return self
     */
    public function withMetadata(array $metadata): self
    {
        return new self(
            $this->role,
            $this->content,
            $this->name,
            $this->toolCallId,
            array_merge($this->metadata, $metadata)
        );
    }

    /**
     * Converts the message to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'role' => $this->role,
            'content' => $this->content,
        ];

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        if ($this->toolCallId !== null) {
            $data['tool_call_id'] = $this->toolCallId;
        }

        if (!empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        return $data;
    }

    /**
     * Creates a Message from an array.
     *
     * @param array $data The array data
     *
     * @return self
     *
     * @throws ValidationException If required fields are missing
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['role'])) {
            throw new ValidationException('Message role is required');
        }

        if (!isset($data['content'])) {
            throw new ValidationException('Message content is required');
        }

        return new self(
            $data['role'],
            $data['content'],
            $data['name'] ?? null,
            $data['tool_call_id'] ?? null,
            $data['metadata'] ?? []
        );
    }

    /**
     * Serializes the message to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Validates the message role.
     *
     * @param string $role The role to validate
     *
     * @throws ValidationException If the role is invalid
     */
    private function validateRole(string $role): void
    {
        if (!in_array($role, self::VALID_ROLES, true)) {
            throw new ValidationException(
                sprintf(
                    'Invalid message role "%s". Valid roles are: %s',
                    $role,
                    implode(', ', self::VALID_ROLES)
                )
            );
        }
    }
}
