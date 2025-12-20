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
     * @var array Tool calls for assistant messages (when the assistant invokes tools)
     */
    private array $toolCalls;

    /**
     * Creates a new Message instance.
     *
     * @param string      $role       The role of the message sender
     * @param string      $content    The content of the message
     * @param string|null $name       Optional name for the sender
     * @param string|null $toolCallId Tool call ID for tool messages
     * @param array       $metadata   Additional metadata
     * @param array       $toolCalls  Tool calls for assistant messages
     *
     * @throws ValidationException If the role is invalid
     */
    public function __construct(
        string $role,
        string $content,
        ?string $name = null,
        ?string $toolCallId = null,
        array $metadata = [],
        array $toolCalls = []
    ) {
        $this->validateRole($role);

        $this->role = $role;
        $this->content = $content;
        $this->name = $name;
        $this->toolCallId = $toolCallId;
        $this->metadata = $metadata;
        $this->toolCalls = $toolCalls;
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
        return new self(self::ROLE_ASSISTANT, $content, null, null, $metadata, []);
    }

    /**
     * Creates an assistant message with tool calls.
     *
     * @param string $content   The message content (can be empty)
     * @param array  $toolCalls Array of ToolCall objects or arrays
     * @param array  $metadata  Optional metadata
     *
     * @return self
     */
    public static function assistantWithToolCalls(string $content, array $toolCalls, array $metadata = []): self
    {
        return new self(self::ROLE_ASSISTANT, $content, null, null, $metadata, $toolCalls);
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
     * Gets the tool calls for assistant messages.
     *
     * @return array
     */
    public function getToolCalls(): array
    {
        return $this->toolCalls;
    }

    /**
     * Checks if this message has tool calls.
     *
     * @return bool
     */
    public function hasToolCalls(): bool
    {
        return !empty($this->toolCalls);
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
            array_merge($this->metadata, $metadata),
            $this->toolCalls
        );
    }

    /**
     * Creates a copy with tool calls.
     *
     * @param array $toolCalls The tool calls to add
     *
     * @return self
     */
    public function withToolCalls(array $toolCalls): self
    {
        return new self(
            $this->role,
            $this->content,
            $this->name,
            $this->toolCallId,
            $this->metadata,
            $toolCalls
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

        if (!empty($this->toolCalls)) {
            $data['tool_calls'] = array_map(function ($tc) {
                // OpenAI requires arguments as JSON string
                if (is_object($tc) && method_exists($tc, 'toOpenAIFormat')) {
                    return $tc->toOpenAIFormat();
                }
                // If it's already an array, ensure arguments is JSON encoded
                if (is_array($tc)) {
                    if (isset($tc['function']['arguments']) && !is_string($tc['function']['arguments'])) {
                        $tc['function']['arguments'] = json_encode($tc['function']['arguments']);
                    }
                    return $tc;
                }
                return $tc;
            }, $this->toolCalls);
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

        // Content might be null/empty for tool call responses
        $content = $data['content'] ?? '';

        return new self(
            $data['role'],
            $content,
            $data['name'] ?? null,
            $data['tool_call_id'] ?? null,
            $data['metadata'] ?? [],
            $data['tool_calls'] ?? []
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
