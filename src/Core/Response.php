<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Tools\ToolCall;
use JsonSerializable;

/**
 * Represents a response from an LLM provider.
 *
 * This immutable value object encapsulates the complete response including
 * the message content, tool calls, usage statistics, and metadata.
 */
class Response implements JsonSerializable
{
    /** Finish reason constants. */
    public const FINISH_STOP = 'stop';

    public const FINISH_TOOL_CALLS = 'tool_calls';

    public const FINISH_LENGTH = 'length';

    public const FINISH_CONTENT_FILTER = 'content_filter';

    /** @var Message The response message */
    private Message $message;

    /** @var Usage|null Token usage statistics */
    private ?Usage $usage;

    /** @var ToolCall[] Array of tool calls */
    private array $toolCalls;

    /** @var string The reason the response finished */
    private string $finishReason;

    /** @var string|null The model that generated the response */
    private ?string $model;

    /** @var Metadata Response metadata */
    private Metadata $metadata;

    /**
     * Creates a new Response instance.
     *
     * @param Message $message The response message
     * @param Usage|null $usage Token usage statistics
     * @param ToolCall[] $toolCalls Array of tool calls
     * @param string $finishReason The reason the response finished
     * @param string|null $model The model that generated the response
     * @param Metadata|null $metadata Response metadata
     */
    public function __construct(
        Message $message,
        ?Usage $usage = null,
        array $toolCalls = [],
        string $finishReason = self::FINISH_STOP,
        ?string $model = null,
        ?Metadata $metadata = null
    ) {
        $this->message = $message;
        $this->usage = $usage;
        $this->toolCalls = $toolCalls;
        $this->finishReason = $finishReason;
        $this->model = $model;
        $this->metadata = $metadata ?? Metadata::empty();
    }

    /**
     * Creates a Response from an array.
     *
     * @param array $data The array data
     */
    public static function fromArray(array $data): self
    {
        $message = isset($data['message'])
            ? Message::fromArray($data['message'])
            : Message::assistant($data['content'] ?? '');

        $usage = isset($data['usage'])
            ? Usage::fromArray($data['usage'])
            : null;

        $toolCalls = [];

        if (isset($data['tool_calls'])) {
            foreach ($data['tool_calls'] as $tc) {
                $toolCalls[] = ToolCall::fromArray($tc);
            }
        }

        $metadata = isset($data['metadata'])
            ? Metadata::fromArray($data['metadata'])
            : Metadata::empty();

        return new self(
            $message,
            $usage,
            $toolCalls,
            $data['finish_reason'] ?? self::FINISH_STOP,
            $data['model'] ?? null,
            $metadata
        );
    }

    /**
     * Creates a simple text response.
     *
     * @param string $content The response content
     * @param string|null $model The model name
     */
    public static function text(string $content, ?string $model = null): self
    {
        return new self(
            Message::assistant($content),
            null,
            [],
            self::FINISH_STOP,
            $model
        );
    }

    /**
     * Creates a response with tool calls.
     *
     * @param ToolCall[] $toolCalls The tool calls
     * @param string $content Optional content
     * @param string|null $model The model name
     */
    public static function withTools(
        array $toolCalls,
        string $content = '',
        ?string $model = null
    ): self {
        return new self(
            Message::assistant($content),
            null,
            $toolCalls,
            self::FINISH_TOOL_CALLS,
            $model
        );
    }

    /**
     * Gets the response message.
     */
    public function getMessage(): Message
    {
        return $this->message;
    }

    /**
     * Gets the message content.
     */
    public function getContent(): string
    {
        return $this->message->getContent();
    }

    /**
     * Gets the token usage statistics.
     */
    public function getUsage(): ?Usage
    {
        return $this->usage;
    }

    /**
     * Gets the tool calls.
     *
     * @return ToolCall[]
     */
    public function getToolCalls(): array
    {
        return $this->toolCalls;
    }

    /**
     * Gets the first tool call.
     */
    public function getFirstToolCall(): ?ToolCall
    {
        return $this->toolCalls[0] ?? null;
    }

    /**
     * Gets a tool call by ID.
     *
     * @param string $id The tool call ID
     */
    public function getToolCallById(string $id): ?ToolCall
    {
        foreach ($this->toolCalls as $toolCall) {
            if ($toolCall->getId() === $id) {
                return $toolCall;
            }
        }

        return null;
    }

    /**
     * Checks if the response contains tool calls.
     */
    public function hasToolCalls(): bool
    {
        return !empty($this->toolCalls);
    }

    /**
     * Gets the number of tool calls.
     */
    public function getToolCallCount(): int
    {
        return count($this->toolCalls);
    }

    /**
     * Gets the finish reason.
     */
    public function getFinishReason(): string
    {
        return $this->finishReason;
    }

    /**
     * Checks if the response is complete (not truncated).
     */
    public function isComplete(): bool
    {
        return $this->finishReason === self::FINISH_STOP
            || $this->finishReason === self::FINISH_TOOL_CALLS;
    }

    /**
     * Checks if the response was truncated due to length.
     */
    public function isTruncated(): bool
    {
        return $this->finishReason === self::FINISH_LENGTH;
    }

    /**
     * Checks if the response requires tool execution.
     */
    public function requiresToolExecution(): bool
    {
        return $this->finishReason === self::FINISH_TOOL_CALLS
            || $this->hasToolCalls();
    }

    /**
     * Gets the model name.
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the response metadata.
     */
    public function getMetadata(): Metadata
    {
        return $this->metadata;
    }

    /**
     * Gets a specific metadata value.
     *
     * @param string $key The metadata key
     * @param mixed $default Default value if key doesn't exist
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata->get($key, $default);
    }

    /**
     * Creates a copy with updated message.
     *
     * @param Message $message The new message
     */
    public function withMessage(Message $message): self
    {
        return new self(
            $message,
            $this->usage,
            $this->toolCalls,
            $this->finishReason,
            $this->model,
            $this->metadata
        );
    }

    /**
     * Creates a copy with usage statistics.
     *
     * @param Usage $usage The usage statistics
     */
    public function withUsage(Usage $usage): self
    {
        return new self(
            $this->message,
            $usage,
            $this->toolCalls,
            $this->finishReason,
            $this->model,
            $this->metadata
        );
    }

    /**
     * Creates a copy with additional metadata.
     *
     * @param Metadata|array $metadata The metadata to add
     */
    public function withMetadata($metadata): self
    {
        $newMetadata = $metadata instanceof Metadata
            ? $this->metadata->merge($metadata)
            : $this->metadata->merge($metadata);

        return new self(
            $this->message,
            $this->usage,
            $this->toolCalls,
            $this->finishReason,
            $this->model,
            $newMetadata
        );
    }

    /**
     * Converts the response to an array.
     */
    public function toArray(): array
    {
        $data = [
            'message' => $this->message->toArray(),
            'finish_reason' => $this->finishReason,
        ];

        if ($this->usage !== null) {
            $data['usage'] = $this->usage->toArray();
        }

        if (!empty($this->toolCalls)) {
            $data['tool_calls'] = array_map(
                fn (ToolCall $tc) => $tc->toArray(),
                $this->toolCalls
            );
        }

        if ($this->model !== null) {
            $data['model'] = $this->model;
        }

        if (!$this->metadata->isEmpty()) {
            $data['metadata'] = $this->metadata->toArray();
        }

        return $data;
    }

    /**
     * Serializes the response to JSON.
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
