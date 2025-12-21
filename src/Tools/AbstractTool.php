<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ToolException;
use stdClass;
use Throwable;

/**
 * Abstract base class for tool implementations.
 *
 * Provides common functionality and sensible defaults for tools.
 * Extend this class and implement the handle() method to create custom tools.
 */
abstract class AbstractTool implements ToolInterface
{
    /** @var string The unique name of the tool */
    protected string $name;

    /** @var string Human-readable description of the tool */
    protected string $description;

    /** @var array JSON Schema for tool parameters */
    protected array $parameters = [];

    /** @var bool Whether this tool requires human approval */
    protected bool $requiresApproval = false;

    /**
     * Gets the tool name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the tool description.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Gets the parameter schema.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Checks if this tool requires approval.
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
     */
    public function execute(array $arguments): ToolResult
    {
        $toolCallId = $arguments['__tool_call_id'] ?? $this->generateToolCallId();
        unset($arguments['__tool_call_id']);

        $name = $this->getName();

        try {
            $result = $this->handle($arguments);

            return ToolResult::success($name, $toolCallId, $result);
        } catch (Throwable $e) {
            return ToolResult::failure($name, $toolCallId, $e->getMessage());
        }
    }

    /**
     * Converts the tool to OpenAI function definition format.
     */
    public function toFunctionDefinition(): array
    {
        $parameters = $this->getParameters();

        $definition = [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
        ];

        if (!empty($parameters)) {
            $definition['parameters'] = $parameters;
        } else {
            $definition['parameters'] = [
                'type' => 'object',
                'properties' => new stdClass(),
            ];
        }

        return $definition;
    }

    /**
     * Converts the tool to OpenAI tools array format.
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
     */
    public function toAnthropicFormat(): array
    {
        $parameters = $this->getParameters();

        $definition = [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
        ];

        if (!empty($parameters)) {
            $definition['input_schema'] = $parameters;
        } else {
            $definition['input_schema'] = [
                'type' => 'object',
                'properties' => new stdClass(),
            ];
        }

        return $definition;
    }

    /**
     * Converts the tool to Google Gemini format.
     */
    public function toGoogleFormat(): array
    {
        $parameters = $this->getParameters();

        $declaration = [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
        ];

        if (!empty($parameters)) {
            $declaration['parameters'] = $parameters;
        }

        return $declaration;
    }

    /**
     * Converts to the specified provider format.
     *
     * @param string $provider The provider name ('openai', 'anthropic', 'google')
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
     */
    public function getRequiredParameters(): array
    {
        return $this->parameters['required'] ?? [];
    }

    /**
     * Gets the properties from the parameter schema.
     */
    public function getProperties(): array
    {
        return $this->parameters['properties'] ?? [];
    }

    /**
     * Checks if a parameter is required.
     *
     * @param string $name The parameter name
     */
    public function isParameterRequired(string $name): bool
    {
        return in_array($name, $this->getRequiredParameters(), true);
    }

    /**
     * Handles the actual tool execution logic.
     *
     * Implement this method in your tool subclass to define what the tool does.
     *
     * @param array $arguments The validated arguments
     *
     * @throws ToolException If execution fails
     *
     * @return mixed The result of the tool execution
     */
    abstract protected function handle(array $arguments);

    /**
     * Generates a unique tool call ID.
     */
    protected function generateToolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }
}
