<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;
use DateTimeImmutable;
use JsonSerializable;

/**
 * Represents a request for human approval.
 *
 * ApprovalRequest encapsulates all information needed for a human
 * to make a decision about whether to approve an operation.
 *
 * @package AgentPHP\HumanLoop
 */
class ApprovalRequest implements JsonSerializable
{
    /**
     * Type constants for approval requests.
     */
    public const TYPE_TOOL_EXECUTION = 'tool_execution';
    public const TYPE_MESSAGE_SEND = 'message_send';
    public const TYPE_DATA_ACCESS = 'data_access';
    public const TYPE_EXTERNAL_API = 'external_api';
    public const TYPE_CUSTOM = 'custom';

    /**
     * Status constants.
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_TIMEOUT = 'timeout';

    /**
     * @var string Unique identifier for this request
     */
    private string $id;

    /**
     * @var string The type of approval request
     */
    private string $type;

    /**
     * @var string A description of what is being requested
     */
    private string $description;

    /**
     * @var ToolCall|null The tool call requiring approval
     */
    private ?ToolCall $toolCall;

    /**
     * @var Message|null Context message for the request
     */
    private ?Message $context;

    /**
     * @var array Additional metadata
     */
    private array $metadata;

    /**
     * @var int Timeout in seconds
     */
    private int $timeout;

    /**
     * @var DateTimeImmutable When the request was created
     */
    private DateTimeImmutable $createdAt;

    /**
     * @var string Current status of the request
     */
    private string $status;

    /**
     * Creates a new ApprovalRequest instance.
     *
     * @param string            $id          Unique identifier
     * @param string            $type        Type of request
     * @param string            $description Description of the request
     * @param ToolCall|null     $toolCall    Tool call requiring approval
     * @param Message|null      $context     Context message
     * @param array             $metadata    Additional metadata
     * @param int               $timeout     Timeout in seconds
     */
    public function __construct(
        string $id,
        string $type,
        string $description,
        ?ToolCall $toolCall = null,
        ?Message $context = null,
        array $metadata = [],
        int $timeout = 300
    ) {
        $this->id = $id;
        $this->type = $type;
        $this->description = $description;
        $this->toolCall = $toolCall;
        $this->context = $context;
        $this->metadata = $metadata;
        $this->timeout = $timeout;
        $this->createdAt = new DateTimeImmutable();
        $this->status = self::STATUS_PENDING;
    }

    /**
     * Creates an approval request for tool execution.
     *
     * @param ToolCall     $toolCall    The tool call requiring approval
     * @param Message|null $context     Context message
     * @param int          $timeout     Timeout in seconds
     * @param array        $metadata    Additional metadata
     *
     * @return self
     */
    public static function forToolExecution(
        ToolCall $toolCall,
        ?Message $context = null,
        int $timeout = 300,
        array $metadata = []
    ): self {
        return new self(
            self::generateId(),
            self::TYPE_TOOL_EXECUTION,
            sprintf('Approval required to execute tool: %s', $toolCall->getName()),
            $toolCall,
            $context,
            $metadata,
            $timeout
        );
    }

    /**
     * Creates an approval request for message sending.
     *
     * @param Message $message  The message to send
     * @param int     $timeout  Timeout in seconds
     * @param array   $metadata Additional metadata
     *
     * @return self
     */
    public static function forMessageSend(
        Message $message,
        int $timeout = 300,
        array $metadata = []
    ): self {
        return new self(
            self::generateId(),
            self::TYPE_MESSAGE_SEND,
            'Approval required to send message',
            null,
            $message,
            $metadata,
            $timeout
        );
    }

    /**
     * Creates a custom approval request.
     *
     * @param string       $description Description of what needs approval
     * @param array        $metadata    Additional metadata
     * @param int          $timeout     Timeout in seconds
     * @param Message|null $context     Context message
     *
     * @return self
     */
    public static function custom(
        string $description,
        array $metadata = [],
        int $timeout = 300,
        ?Message $context = null
    ): self {
        return new self(
            self::generateId(),
            self::TYPE_CUSTOM,
            $description,
            null,
            $context,
            $metadata,
            $timeout
        );
    }

    /**
     * Generates a unique ID for an approval request.
     *
     * @return string
     */
    private static function generateId(): string
    {
        return sprintf(
            'apr_%s_%s',
            bin2hex(random_bytes(8)),
            time()
        );
    }

    /**
     * Gets the request ID.
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Gets the request type.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Gets the description.
     *
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Gets the tool call.
     *
     * @return ToolCall|null
     */
    public function getToolCall(): ?ToolCall
    {
        return $this->toolCall;
    }

    /**
     * Checks if this request has a tool call.
     *
     * @return bool
     */
    public function hasToolCall(): bool
    {
        return $this->toolCall !== null;
    }

    /**
     * Gets the context message.
     *
     * @return Message|null
     */
    public function getContext(): ?Message
    {
        return $this->context;
    }

    /**
     * Checks if this request has context.
     *
     * @return bool
     */
    public function hasContext(): bool
    {
        return $this->context !== null;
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
     * Gets the timeout in seconds.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Gets the creation timestamp.
     *
     * @return DateTimeImmutable
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Gets the current status.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Checks if the request is pending.
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Checks if the request was approved.
     *
     * @return bool
     */
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Checks if the request was rejected.
     *
     * @return bool
     */
    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /**
     * Checks if the request timed out.
     *
     * @return bool
     */
    public function isTimedOut(): bool
    {
        return $this->status === self::STATUS_TIMEOUT;
    }

    /**
     * Checks if the request has expired.
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        $expiresAt = $this->createdAt->getTimestamp() + $this->timeout;

        return time() > $expiresAt;
    }

    /**
     * Gets the expiration timestamp.
     *
     * @return DateTimeImmutable
     */
    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->createdAt->modify("+{$this->timeout} seconds");
    }

    /**
     * Gets the remaining time in seconds.
     *
     * @return int
     */
    public function getRemainingTime(): int
    {
        $remaining = ($this->createdAt->getTimestamp() + $this->timeout) - time();

        return max(0, $remaining);
    }

    /**
     * Creates a copy with approved status.
     *
     * @return self
     */
    public function approve(): self
    {
        $clone = clone $this;
        $clone->status = self::STATUS_APPROVED;

        return $clone;
    }

    /**
     * Creates a copy with rejected status.
     *
     * @return self
     */
    public function reject(): self
    {
        $clone = clone $this;
        $clone->status = self::STATUS_REJECTED;

        return $clone;
    }

    /**
     * Creates a copy with timeout status.
     *
     * @return self
     */
    public function timeout(): self
    {
        $clone = clone $this;
        $clone->status = self::STATUS_TIMEOUT;

        return $clone;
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
        $clone = clone $this;
        $clone->metadata = array_merge($this->metadata, $metadata);

        return $clone;
    }

    /**
     * Converts the request to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'description' => $this->description,
            'status' => $this->status,
            'timeout' => $this->timeout,
            'created_at' => $this->createdAt->format('c'),
            'expires_at' => $this->getExpiresAt()->format('c'),
        ];

        if ($this->toolCall !== null) {
            $data['tool_call'] = $this->toolCall->toArray();
        }

        if ($this->context !== null) {
            $data['context'] = $this->context->toArray();
        }

        if (!empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        return $data;
    }

    /**
     * Creates an ApprovalRequest from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $toolCall = isset($data['tool_call'])
            ? ToolCall::fromArray($data['tool_call'])
            : null;

        $context = isset($data['context'])
            ? Message::fromArray($data['context'])
            : null;

        $request = new self(
            $data['id'],
            $data['type'],
            $data['description'],
            $toolCall,
            $context,
            $data['metadata'] ?? [],
            $data['timeout'] ?? 300
        );

        if (isset($data['status'])) {
            $request->status = $data['status'];
        }

        if (isset($data['created_at'])) {
            $request->createdAt = new DateTimeImmutable($data['created_at']);
        }

        return $request;
    }

    /**
     * Serializes the request to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
