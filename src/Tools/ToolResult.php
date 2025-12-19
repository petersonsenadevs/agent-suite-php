<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use JsonSerializable;

/**
 * Represents the result of a tool execution.
 *
 * ToolResult encapsulates the outcome of running a tool, including
 * success/failure status, the result data, and any error messages.
 *
 * @package AgentPHP\Tools
 */
class ToolResult implements JsonSerializable
{
    /**
     * @var string The name of the tool that was executed
     */
    private string $toolName;

    /**
     * @var string The ID of the tool call this result responds to
     */
    private string $toolCallId;

    /**
     * @var mixed The result data from the tool execution
     */
    private $result;

    /**
     * @var bool Whether the execution was successful
     */
    private bool $success;

    /**
     * @var string|null Error message if execution failed
     */
    private ?string $error;

    /**
     * @var array Additional metadata about the execution
     */
    private array $metadata;

    /**
     * Creates a new ToolResult instance.
     *
     * @param string      $toolName   The name of the tool
     * @param string      $toolCallId The ID of the tool call
     * @param mixed       $result     The result data
     * @param bool        $success    Whether execution was successful
     * @param string|null $error      Error message if failed
     * @param array       $metadata   Additional metadata
     */
    public function __construct(
        string $toolName,
        string $toolCallId,
        $result,
        bool $success = true,
        ?string $error = null,
        array $metadata = []
    ) {
        $this->toolName = $toolName;
        $this->toolCallId = $toolCallId;
        $this->result = $result;
        $this->success = $success;
        $this->error = $error;
        $this->metadata = $metadata;
    }

    /**
     * Creates a successful tool result.
     *
     * @param string $toolName   The name of the tool
     * @param string $toolCallId The ID of the tool call
     * @param mixed  $result     The result data
     * @param array  $metadata   Additional metadata
     *
     * @return self
     */
    public static function success(
        string $toolName,
        string $toolCallId,
        $result,
        array $metadata = []
    ): self {
        return new self($toolName, $toolCallId, $result, true, null, $metadata);
    }

    /**
     * Creates a failed tool result.
     *
     * @param string $toolName   The name of the tool
     * @param string $toolCallId The ID of the tool call
     * @param string $error      The error message
     * @param array  $metadata   Additional metadata
     *
     * @return self
     */
    public static function failure(
        string $toolName,
        string $toolCallId,
        string $error,
        array $metadata = []
    ): self {
        return new self($toolName, $toolCallId, null, false, $error, $metadata);
    }

    /**
     * Creates a ToolResult from a ToolCall.
     *
     * @param ToolCall $toolCall The tool call this responds to
     * @param mixed    $result   The result data
     * @param array    $metadata Additional metadata
     *
     * @return self
     */
    public static function fromToolCall(
        ToolCall $toolCall,
        $result,
        array $metadata = []
    ): self {
        return self::success(
            $toolCall->getName(),
            $toolCall->getId(),
            $result,
            $metadata
        );
    }

    /**
     * Creates a failure ToolResult from a ToolCall.
     *
     * @param ToolCall $toolCall The tool call this responds to
     * @param string   $error    The error message
     * @param array    $metadata Additional metadata
     *
     * @return self
     */
    public static function failureFromToolCall(
        ToolCall $toolCall,
        string $error,
        array $metadata = []
    ): self {
        return self::failure(
            $toolCall->getName(),
            $toolCall->getId(),
            $error,
            $metadata
        );
    }

    /**
     * Gets the tool name.
     *
     * @return string
     */
    public function getToolName(): string
    {
        return $this->toolName;
    }

    /**
     * Gets the tool call ID.
     *
     * @return string
     */
    public function getToolCallId(): string
    {
        return $this->toolCallId;
    }

    /**
     * Gets the result data.
     *
     * @return mixed
     */
    public function getResult()
    {
        return $this->result;
    }

    /**
     * Gets the result as a string.
     *
     * @return string
     */
    public function getResultAsString(): string
    {
        if ($this->result === null) {
            return '';
        }

        if (is_string($this->result)) {
            return $this->result;
        }

        if (is_scalar($this->result)) {
            return (string) $this->result;
        }

        return json_encode($this->result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Checks if the execution was successful.
     *
     * @return bool
     */
    public function isSuccess(): bool
    {
        return $this->success;
    }

    /**
     * Checks if the execution failed.
     *
     * @return bool
     */
    public function isFailure(): bool
    {
        return !$this->success;
    }

    /**
     * Gets the error message.
     *
     * @return string|null
     */
    public function getError(): ?string
    {
        return $this->error;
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
     * Converts the tool result to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'tool_name' => $this->toolName,
            'tool_call_id' => $this->toolCallId,
            'success' => $this->success,
        ];

        if ($this->success) {
            $data['result'] = $this->result;
        } else {
            $data['error'] = $this->error;
        }

        if (!empty($this->metadata)) {
            $data['metadata'] = $this->metadata;
        }

        return $data;
    }

    /**
     * Converts to a Message for the conversation.
     *
     * @return \AgentPHP\Core\Message
     */
    public function toMessage(): \AgentPHP\Core\Message
    {
        $content = $this->success
            ? $this->getResultAsString()
            : sprintf('Error: %s', $this->error);

        return \AgentPHP\Core\Message::tool(
            $content,
            $this->toolCallId,
            $this->toolName,
            $this->metadata
        );
    }

    /**
     * Creates a ToolResult from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['tool_name'] ?? '',
            $data['tool_call_id'] ?? '',
            $data['result'] ?? null,
            $data['success'] ?? true,
            $data['error'] ?? null,
            $data['metadata'] ?? []
        );
    }

    /**
     * Serializes the tool result to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
