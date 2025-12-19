<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ToolException;

/**
 * Abstract base class for tool implementations.
 *
 * Provides common functionality and sensible defaults for tools.
 * Extend this class and implement the handle() method to create custom tools.
 *
 * @package AgentPHP\Tools
 */
abstract class AbstractTool implements ToolInterface
{
    /**
     * @var string The unique name of the tool
     */
    protected string $name;

    /**
     * @var string Human-readable description of the tool
     */
    protected string $description;

    /**
     * @var array JSON Schema for tool parameters
     */
    protected array $parameters = [];

    /**
     * @var bool Whether this tool requires human approval
     */
    protected bool $requiresApproval = false;

    /**
     * Handles the actual tool execution logic.
     *
     * Implement this method in your tool subclass to define what the tool does.
     *
     * @param array $arguments The validated arguments
     *
     * @return mixed The result of the tool execution
     *
     * @throws ToolException If execution fails
     */
    abstract protected function handle(array $arguments);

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
     * Gets the tool description.
     *
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Gets the parameter schema.
     *
     * @return array
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Checks if this tool requires approval.
     *
     * @return bool
     */
    public function requiresApproval(): bool
    {
        return $this->requiresApproval;
    }

    /**
     * Executes the tool with the given arguments.
     *
     * This method wraps the handle() method and converts the result
     * to a ToolResult object, handling any exceptions.
     *
     * @param array $arguments The arguments to pass to the tool
     *
     * @return ToolResult
     */
    public function execute(array $arguments): ToolResult
    {
        $toolCallId = $arguments['__tool_call_id'] ?? $this->generateToolCallId();
        unset($arguments['__tool_call_id']);

        try {
            $result = $this->handle($arguments);

            return ToolResult::success($this->name, $toolCallId, $result);
        } catch (\Throwable $e) {
            return ToolResult::failure($this->name, $toolCallId, $e->getMessage());
        }
    }

    /**
     * Converts the tool to OpenAI function definition format.
     *
     * @return array
     */
    public function toFunctionDefinition(): array
    {
        $definition = [
            'name' => $this->name,
            'description' => $this->description,
        ];

        if (!empty($this->parameters)) {
            $definition['parameters'] = $this->parameters;
        } else {
            $definition['parameters'] = [
                'type' => 'object',
                'properties' => new \stdClass(),
            ];
        }

        return $definition;
    }

    /**
     * Converts the tool to OpenAI tools array format.
     *
     * @return array
     */
    public function toOpenAIFormat(): array
    {
        return [
            'type' => 'function',
            'function' => $this->toFunctionDefinition(),
        ];
    }

    /**
     * Converts the tool to Anthropic tool definition format.
     *
     * @return array
     */
    public function toAnthropicFormat(): array
    {
        $definition = [
            'name' => $this->name,
            'description' => $this->description,
        ];

        if (!empty($this->parameters)) {
            $definition['input_schema'] = $this->parameters;
        } else {
            $definition['input_schema'] = [
                'type' => 'object',
                'properties' => new \stdClass(),
            ];
        }

        return $definition;
    }

    /**
     * Converts the tool to Google Gemini format.
     *
     * @return array
     */
    public function toGoogleFormat(): array
    {
        $declaration = [
            'name' => $this->name,
            'description' => $this->description,
        ];

        if (!empty($this->parameters)) {
            $declaration['parameters'] = $this->parameters;
        }

        return $declaration;
    }

    /**
     * Converts to the specified provider format.
     *
     * @param string $provider The provider name ('openai', 'anthropic', 'google')
     *
     * @return array
     *
     * @throws ToolException If the provider is unknown
     */
    public function toProviderFormat(string $provider): array
    {
        return match (strtolower($provider)) {
            'openai' => $this->toOpenAIFormat(),
            'anthropic' => $this->toAnthropicFormat(),
            'google', 'gemini' => $this->toGoogleFormat(),
            default => throw new ToolException("Unknown provider: {$provider}"),
        };
    }

    /**
     * Gets the list of required parameters.
     *
     * @return array
     */
    public function getRequiredParameters(): array
    {
        return $this->parameters['required'] ?? [];
    }

    /**
     * Gets the properties from the parameter schema.
     *
     * @return array
     */
    public function getProperties(): array
    {
        return $this->parameters['properties'] ?? [];
    }

    /**
     * Checks if a parameter is required.
     *
     * @param string $name The parameter name
     *
     * @return bool
     */
    public function isParameterRequired(string $name): bool
    {
        return in_array($name, $this->getRequiredParameters(), true);
    }

    /**
     * Generates a unique tool call ID.
     *
     * @return string
     */
    protected function generateToolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }
}
