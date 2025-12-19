<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Exceptions\ValidationException;
use JsonSerializable;

/**
 * Represents a tool call request from the LLM.
 *
 * When the LLM decides to use a tool, it generates a ToolCall containing
 * the tool name, arguments, and a unique ID for tracking.
 *
 * @package AgentPHP\Tools
 */
class ToolCall implements JsonSerializable
{
    /**
     * @var string Unique identifier for this tool call
     */
    private string $id;

    /**
     * @var string The name of the tool to call
     */
    private string $name;

    /**
     * @var array The arguments to pass to the tool
     */
    private array $arguments;

    /**
     * @var string|null The type of tool call (e.g., 'function')
     */
    private ?string $type;

    /**
     * Creates a new ToolCall instance.
     *
     * @param string      $id        Unique identifier for this tool call
     * @param string      $name      The name of the tool to call
     * @param array       $arguments The arguments to pass to the tool
     * @param string|null $type      The type of tool call
     *
     * @throws ValidationException If required fields are empty
     */
    public function __construct(
        string $id,
        string $name,
        array $arguments = [],
        ?string $type = 'function'
    ) {
        if (empty($id)) {
            throw new ValidationException('Tool call ID cannot be empty');
        }

        if (empty($name)) {
            throw new ValidationException('Tool name cannot be empty');
        }

        $this->id = $id;
        $this->name = $name;
        $this->arguments = $arguments;
        $this->type = $type;
    }

    /**
     * Gets the tool call ID.
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Gets the tool name.
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the tool arguments.
     *
     * @return array
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    /**
     * Gets a specific argument value.
     *
     * @param string $key     The argument key
     * @param mixed  $default Default value if key doesn't exist
     *
     * @return mixed
     */
    public function getArgument(string $key, $default = null)
    {
        return $this->arguments[$key] ?? $default;
    }

    /**
     * Checks if an argument exists.
     *
     * @param string $key The argument key
     *
     * @return bool
     */
    public function hasArgument(string $key): bool
    {
        return array_key_exists($key, $this->arguments);
    }

    /**
     * Gets the tool call type.
     *
     * @return string|null
     */
    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * Converts the tool call to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'function' => [
                'name' => $this->name,
                'arguments' => $this->arguments,
            ],
        ];

        return $data;
    }

    /**
     * Converts to OpenAI format.
     *
     * @return array
     */
    public function toOpenAIFormat(): array
    {
        return [
            'id' => $this->id,
            'type' => 'function',
            'function' => [
                'name' => $this->name,
                'arguments' => json_encode($this->arguments),
            ],
        ];
    }

    /**
     * Converts to Anthropic format.
     *
     * @return array
     */
    public function toAnthropicFormat(): array
    {
        return [
            'id' => $this->id,
            'type' => 'tool_use',
            'name' => $this->name,
            'input' => $this->arguments,
        ];
    }

    /**
     * Creates a ToolCall from an array.
     *
     * @param array $data The array data
     *
     * @return self
     *
     * @throws ValidationException If required fields are missing
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['id'])) {
            throw new ValidationException('Tool call ID is required');
        }

        // Handle both direct format and nested function format
        $name = $data['name'] ?? ($data['function']['name'] ?? null);
        if ($name === null) {
            throw new ValidationException('Tool name is required');
        }

        $arguments = $data['arguments'] ?? ($data['function']['arguments'] ?? []);

        // If arguments is a JSON string, decode it
        if (is_string($arguments)) {
            $decoded = json_decode($arguments, true);
            $arguments = $decoded !== null ? $decoded : [];
        }

        return new self(
            $data['id'],
            $name,
            $arguments,
            $data['type'] ?? 'function'
        );
    }

    /**
     * Creates a ToolCall from OpenAI format.
     *
     * @param array $data The OpenAI tool call data
     *
     * @return self
     */
    public static function fromOpenAIFormat(array $data): self
    {
        $arguments = [];
        if (isset($data['function']['arguments'])) {
            $decoded = json_decode($data['function']['arguments'], true);
            $arguments = $decoded !== null ? $decoded : [];
        }

        return new self(
            $data['id'],
            $data['function']['name'],
            $arguments,
            'function'
        );
    }

    /**
     * Creates a ToolCall from Anthropic format.
     *
     * @param array $data The Anthropic tool use data
     *
     * @return self
     */
    public static function fromAnthropicFormat(array $data): self
    {
        return new self(
            $data['id'],
            $data['name'],
            $data['input'] ?? [],
            'tool_use'
        );
    }

    /**
     * Serializes the tool call to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
