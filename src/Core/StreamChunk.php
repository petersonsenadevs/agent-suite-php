<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Tools\ToolCall;
use JsonSerializable;

/**
 * Represents a single chunk in a streaming response.
 *
 * StreamChunk is an immutable value object that contains a piece of the
 * response as it arrives from the LLM provider. Chunks can contain text
 * content, tool call deltas, or metadata about the stream state.
 *
 * @package AgentPHP\Core
 */
class StreamChunk implements JsonSerializable
{
    /**
     * Chunk type constants.
     */
    public const TYPE_CONTENT = 'content';
    public const TYPE_TOOL_CALL = 'tool_call';
    public const TYPE_TOOL_CALL_DELTA = 'tool_call_delta';
    public const TYPE_MESSAGE_START = 'message_start';
    public const TYPE_MESSAGE_STOP = 'message_stop';
    public const TYPE_CONTENT_BLOCK_START = 'content_block_start';
    public const TYPE_CONTENT_BLOCK_STOP = 'content_block_stop';
    public const TYPE_ERROR = 'error';
    public const TYPE_DONE = 'done';

    /**
     * @var string The type of chunk
     */
    private string $type;

    /**
     * @var string The text content delta
     */
    private string $content;

    /**
     * @var int|null The index of this chunk in the stream
     */
    private ?int $index;

    /**
     * @var string|null The finish reason if this is the final chunk
     */
    private ?string $finishReason;

    /**
     * @var ToolCall|null Tool call data if this chunk contains a tool call
     */
    private ?ToolCall $toolCall;

    /**
     * @var array Tool call delta data for partial tool calls
     */
    private array $toolCallDelta;

    /**
     * @var string|null The model that generated this chunk
     */
    private ?string $model;

    /**
     * @var Usage|null Usage statistics (usually only in final chunk)
     */
    private ?Usage $usage;

    /**
     * @var array Additional metadata
     */
    private array $metadata;

    /**
     * Creates a new StreamChunk instance.
     *
     * @param string      $type          The type of chunk
     * @param string      $content       The text content delta
     * @param int|null    $index         The chunk index
     * @param string|null $finishReason  The finish reason
     * @param ToolCall|null $toolCall    Tool call data
     * @param array       $toolCallDelta Tool call delta data
     * @param string|null $model         The model name
     * @param Usage|null  $usage         Usage statistics
     * @param array       $metadata      Additional metadata
     */
    public function __construct(
        string $type = self::TYPE_CONTENT,
        string $content = '',
        ?int $index = null,
        ?string $finishReason = null,
        ?ToolCall $toolCall = null,
        array $toolCallDelta = [],
        ?string $model = null,
        ?Usage $usage = null,
        array $metadata = []
    ) {
        $this->type = $type;
        $this->content = $content;
        $this->index = $index;
        $this->finishReason = $finishReason;
        $this->toolCall = $toolCall;
        $this->toolCallDelta = $toolCallDelta;
        $this->model = $model;
        $this->usage = $usage;
        $this->metadata = $metadata;
    }

    /**
     * Creates a content chunk.
     *
     * @param string   $content  The text content
     * @param int|null $index    The chunk index
     * @param array    $metadata Additional metadata
     *
     * @return self
     */
    public static function content(string $content, ?int $index = null, array $metadata = []): self
    {
        return new self(
            self::TYPE_CONTENT,
            $content,
            $index,
            null,
            null,
            [],
            null,
            null,
            $metadata
        );
    }

    /**
     * Creates a tool call chunk.
     *
     * @param ToolCall $toolCall The tool call
     * @param int|null $index    The chunk index
     * @param array    $metadata Additional metadata
     *
     * @return self
     */
    public static function toolCall(ToolCall $toolCall, ?int $index = null, array $metadata = []): self
    {
        return new self(
            self::TYPE_TOOL_CALL,
            '',
            $index,
            null,
            $toolCall,
            [],
            null,
            null,
            $metadata
        );
    }

    /**
     * Creates a tool call delta chunk.
     *
     * @param array    $delta    The tool call delta data
     * @param int|null $index    The chunk index
     * @param array    $metadata Additional metadata
     *
     * @return self
     */
    public static function toolCallDelta(array $delta, ?int $index = null, array $metadata = []): self
    {
        return new self(
            self::TYPE_TOOL_CALL_DELTA,
            '',
            $index,
            null,
            null,
            $delta,
            null,
            null,
            $metadata
        );
    }

    /**
     * Creates a message start chunk.
     *
     * @param string|null $model    The model name
     * @param array       $metadata Additional metadata
     *
     * @return self
     */
    public static function messageStart(?string $model = null, array $metadata = []): self
    {
        return new self(
            self::TYPE_MESSAGE_START,
            '',
            0,
            null,
            null,
            [],
            $model,
            null,
            $metadata
        );
    }

    /**
     * Creates a message stop chunk.
     *
     * @param string|null $finishReason The finish reason
     * @param Usage|null  $usage        Usage statistics
     * @param array       $metadata     Additional metadata
     *
     * @return self
     */
    public static function messageStop(
        ?string $finishReason = null,
        ?Usage $usage = null,
        array $metadata = []
    ): self {
        return new self(
            self::TYPE_MESSAGE_STOP,
            '',
            null,
            $finishReason,
            null,
            [],
            null,
            $usage,
            $metadata
        );
    }

    /**
     * Creates a done chunk indicating stream end.
     *
     * @param string|null $finishReason The finish reason
     * @param Usage|null  $usage        Usage statistics
     * @param array       $metadata     Additional metadata
     *
     * @return self
     */
    public static function done(
        ?string $finishReason = null,
        ?Usage $usage = null,
        array $metadata = []
    ): self {
        return new self(
            self::TYPE_DONE,
            '',
            null,
            $finishReason,
            null,
            [],
            null,
            $usage,
            $metadata
        );
    }

    /**
     * Creates an error chunk.
     *
     * @param string $errorMessage The error message
     * @param array  $metadata     Additional metadata including error details
     *
     * @return self
     */
    public static function error(string $errorMessage, array $metadata = []): self
    {
        return new self(
            self::TYPE_ERROR,
            $errorMessage,
            null,
            null,
            null,
            [],
            null,
            null,
            $metadata
        );
    }

    /**
     * Gets the chunk type.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Gets the text content.
     *
     * @return string
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Alias for getContent() for compatibility.
     *
     * @return string
     */
    public function getText(): string
    {
        return $this->content;
    }

    /**
     * Gets the chunk index.
     *
     * @return int|null
     */
    public function getIndex(): ?int
    {
        return $this->index;
    }

    /**
     * Gets the finish reason.
     *
     * @return string|null
     */
    public function getFinishReason(): ?string
    {
        return $this->finishReason;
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
     * Gets the tool call delta data.
     *
     * @return array
     */
    public function getToolCallDelta(): array
    {
        return $this->toolCallDelta;
    }

    /**
     * Gets the model name.
     *
     * @return string|null
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the usage statistics.
     *
     * @return Usage|null
     */
    public function getUsage(): ?Usage
    {
        return $this->usage;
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
     * Checks if this is a content chunk.
     *
     * @return bool
     */
    public function isContent(): bool
    {
        return $this->type === self::TYPE_CONTENT;
    }

    /**
     * Checks if this is a tool call chunk.
     *
     * @return bool
     */
    public function isToolCall(): bool
    {
        return $this->type === self::TYPE_TOOL_CALL;
    }

    /**
     * Checks if this is a tool call delta chunk.
     *
     * @return bool
     */
    public function isToolCallDelta(): bool
    {
        return $this->type === self::TYPE_TOOL_CALL_DELTA;
    }

    /**
     * Checks if this is a message start chunk.
     *
     * @return bool
     */
    public function isMessageStart(): bool
    {
        return $this->type === self::TYPE_MESSAGE_START;
    }

    /**
     * Checks if this is a message stop chunk.
     *
     * @return bool
     */
    public function isMessageStop(): bool
    {
        return $this->type === self::TYPE_MESSAGE_STOP;
    }

    /**
     * Checks if this is a done chunk.
     *
     * @return bool
     */
    public function isDone(): bool
    {
        return $this->type === self::TYPE_DONE;
    }

    /**
     * Checks if this is an error chunk.
     *
     * @return bool
     */
    public function isError(): bool
    {
        return $this->type === self::TYPE_ERROR;
    }

    /**
     * Checks if this chunk has content.
     *
     * @return bool
     */
    public function hasContent(): bool
    {
        return $this->content !== '';
    }

    /**
     * Checks if this chunk has a tool call.
     *
     * @return bool
     */
    public function hasToolCall(): bool
    {
        return $this->toolCall !== null;
    }

    /**
     * Checks if this chunk has tool call delta data.
     *
     * @return bool
     */
    public function hasToolCallDelta(): bool
    {
        return !empty($this->toolCallDelta);
    }

    /**
     * Checks if this is a final chunk (done, stop, or error).
     *
     * @return bool
     */
    public function isFinal(): bool
    {
        return $this->type === self::TYPE_DONE
            || $this->type === self::TYPE_MESSAGE_STOP
            || $this->type === self::TYPE_ERROR
            || $this->finishReason !== null;
    }

    /**
     * Converts the chunk to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type,
            'content' => $this->content,
        ];

        if ($this->index !== null) {
            $data['index'] = $this->index;
        }

        if ($this->finishReason !== null) {
            $data['finish_reason'] = $this->finishReason;
        }

        if ($this->toolCall !== null) {
            $data['tool_call'] = $this->toolCall->toArray();
        }

        if (!empty($this->toolCallDelta)) {
            $data['tool_call_delta'] = $this->toolCallDelta;
        }

        if ($this->model !== null) {
            $data['model'] = $this->model;
        }

        if ($this->usage !== null) {
            $data['usage'] = $this->usage->toArray();
        }

        if (!empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        return $data;
    }

    /**
     * Creates a StreamChunk from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $toolCall = null;
        if (isset($data['tool_call'])) {
            $toolCall = ToolCall::fromArray($data['tool_call']);
        }

        $usage = null;
        if (isset($data['usage'])) {
            $usage = Usage::fromArray($data['usage']);
        }

        return new self(
            $data['type'] ?? self::TYPE_CONTENT,
            $data['content'] ?? '',
            $data['index'] ?? null,
            $data['finish_reason'] ?? null,
            $toolCall,
            $data['tool_call_delta'] ?? [],
            $data['model'] ?? null,
            $usage,
            $data['metadata'] ?? []
        );
    }

    /**
     * Serializes the chunk to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
