<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ToolException;
use Countable;
use IteratorAggregate;
use Traversable;
use ArrayIterator;

/**
 * Registry for managing tool instances.
 *
 * Provides methods for registering, retrieving, and managing tools.
 * Also handles conversion of tools to provider-specific formats.
 *
 * @package AgentPHP\Tools
 * @implements IteratorAggregate<string, ToolInterface>
 */
class ToolRegistry implements Countable, IteratorAggregate
{
    /**
     * @var array<string, ToolInterface> Registered tools indexed by name
     */
    private array $tools = [];

    /**
     * Registers a tool.
     *
     * @param ToolInterface $tool The tool to register
     *
     * @return self
     *
     * @throws ToolException If a tool with the same name already exists
     */
    public function register(ToolInterface $tool): self
    {
        $name = $tool->getName();

        if ($this->has($name)) {
            throw new ToolException(
                sprintf('Tool "%s" is already registered', $name)
            );
        }

        $this->tools[$name] = $tool;

        return $this;
    }

    /**
     * Registers multiple tools.
     *
     * @param ToolInterface[] $tools The tools to register
     *
     * @return self
     *
     * @throws ToolException If any tool is already registered
     */
    public function registerMany(array $tools): self
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }

        return $this;
    }

    /**
     * Registers or replaces a tool.
     *
     * @param ToolInterface $tool The tool to register
     *
     * @return self
     */
    public function set(ToolInterface $tool): self
    {
        $this->tools[$tool->getName()] = $tool;

        return $this;
    }

    /**
     * Gets a tool by name.
     *
     * @param string $name The tool name
     *
     * @return ToolInterface
     *
     * @throws ToolException If the tool is not found
     */
    public function get(string $name): ToolInterface
    {
        if (!$this->has($name)) {
            throw new ToolException(
                sprintf('Tool "%s" is not registered', $name)
            );
        }

        return $this->tools[$name];
    }

    /**
     * Checks if a tool is registered.
     *
     * @param string $name The tool name
     *
     * @return bool
     */
    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * Removes a tool from the registry.
     *
     * @param string $name The tool name
     *
     * @return self
     */
    public function remove(string $name): self
    {
        unset($this->tools[$name]);

        return $this;
    }

    /**
     * Clears all registered tools.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->tools = [];

        return $this;
    }

    /**
     * Gets all registered tools.
     *
     * @return ToolInterface[]
     */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /**
     * Gets all tool names.
     *
     * @return string[]
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /**
     * Gets tools that require approval.
     *
     * @return ToolInterface[]
     */
    public function getRequiringApproval(): array
    {
        return array_values(
            array_filter(
                $this->tools,
                fn(ToolInterface $tool) => $tool->requiresApproval()
            )
        );
    }

    /**
     * Gets tools that don't require approval.
     *
     * @return ToolInterface[]
     */
    public function getNotRequiringApproval(): array
    {
        return array_values(
            array_filter(
                $this->tools,
                fn(ToolInterface $tool) => !$tool->requiresApproval()
            )
        );
    }

    /**
     * Converts all tools to definitions for the specified provider.
     *
     * @param string $format The provider format ('openai', 'anthropic', 'google')
     *
     * @return array
     */
    public function toDefinitions(string $format = 'openai'): array
    {
        $definitions = [];

        foreach ($this->tools as $tool) {
            if ($tool instanceof AbstractTool) {
                $definitions[] = $tool->toProviderFormat($format);
            } else {
                // For tools not extending AbstractTool, create basic definition
                $definitions[] = $this->createBasicDefinition($tool, $format);
            }
        }

        return $definitions;
    }

    /**
     * Converts all tools to OpenAI format.
     *
     * @return array
     */
    public function toOpenAIFormat(): array
    {
        return $this->toDefinitions('openai');
    }

    /**
     * Converts all tools to Anthropic format.
     *
     * @return array
     */
    public function toAnthropicFormat(): array
    {
        return $this->toDefinitions('anthropic');
    }

    /**
     * Converts all tools to Google format.
     *
     * @return array
     */
    public function toGoogleFormat(): array
    {
        return $this->toDefinitions('google');
    }

    /**
     * Filters tools using a callback.
     *
     * @param callable $callback The filter callback
     *
     * @return self A new registry with filtered tools
     */
    public function filter(callable $callback): self
    {
        $registry = new self();

        foreach ($this->tools as $tool) {
            if ($callback($tool)) {
                $registry->set($tool);
            }
        }

        return $registry;
    }

    /**
     * Maps tools using a callback.
     *
     * @param callable $callback The map callback
     *
     * @return array
     */
    public function map(callable $callback): array
    {
        return array_map($callback, $this->all());
    }

    /**
     * Merges another registry into this one.
     *
     * @param ToolRegistry $other    The registry to merge
     * @param bool         $override Whether to override existing tools
     *
     * @return self
     *
     * @throws ToolException If override is false and a tool already exists
     */
    public function merge(ToolRegistry $other, bool $override = false): self
    {
        foreach ($other->all() as $tool) {
            if ($override) {
                $this->set($tool);
            } else {
                $this->register($tool);
            }
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function count(): int
    {
        return count($this->tools);
    }

    /**
     * Checks if the registry is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->tools);
    }

    /**
     * @inheritDoc
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->tools);
    }

    /**
     * Creates a new registry from an array of tools.
     *
     * @param ToolInterface[] $tools The tools
     *
     * @return self
     */
    public static function fromArray(array $tools): self
    {
        $registry = new self();
        $registry->registerMany($tools);

        return $registry;
    }

    /**
     * Creates a basic definition for tools not extending AbstractTool.
     *
     * @param ToolInterface $tool   The tool
     * @param string        $format The format
     *
     * @return array
     */
    private function createBasicDefinition(ToolInterface $tool, string $format): array
    {
        $parameters = $tool->getParameters();

        if (empty($parameters)) {
            $parameters = [
                'type' => 'object',
                'properties' => new \stdClass(),
            ];
        }

        return match (strtolower($format)) {
            'openai' => [
                'type' => 'function',
                'function' => [
                    'name' => $tool->getName(),
                    'description' => $tool->getDescription(),
                    'parameters' => $parameters,
                ],
            ],
            'anthropic' => [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'input_schema' => $parameters,
            ],
            'google', 'gemini' => [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'parameters' => $parameters,
            ],
            default => throw new ToolException("Unknown format: {$format}"),
        };
    }
}
