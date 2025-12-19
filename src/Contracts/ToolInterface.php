<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

/**
 * Interface for tool implementations.
 *
 * Tools are functions that can be called by the LLM to perform specific actions.
 * This interface defines the contract for all tools in the AgentPHP SDK.
 *
 * @package AgentPHP\Contracts
 */
interface ToolInterface
{
    /**
     * Gets the unique name of the tool.
     *
     * This name is used by the LLM to identify and call the tool.
     * It should be lowercase, alphanumeric, and may contain underscores.
     *
     * @return string The tool name (e.g., 'search', 'calculator', 'get_weather')
     */
    public function getName(): string;

    /**
     * Gets a human-readable description of what the tool does.
     *
     * This description is sent to the LLM to help it understand when to use the tool.
     *
     * @return string The tool description
     */
    public function getDescription(): string;

    /**
     * Gets the parameters schema for the tool.
     *
     * Returns a JSON Schema compatible array describing the tool's parameters.
     * This is used for validation and sent to the LLM for proper argument formatting.
     *
     * Example:
     * ```php
     * return [
     *     'type' => 'object',
     *     'properties' => [
     *         'query' => [
     *             'type' => 'string',
     *             'description' => 'The search query'
     *         ],
     *         'limit' => [
     *             'type' => 'integer',
     *             'description' => 'Maximum number of results',
     *             'default' => 10
     *         ]
     *     ],
     *     'required' => ['query']
     * ];
     * ```
     *
     * @return array The JSON Schema for tool parameters
     */
    public function getParameters(): array;

    /**
     * Executes the tool with the given arguments.
     *
     * @param array $arguments The arguments provided by the LLM, validated against the schema
     *
     * @return \AgentPHP\Tools\ToolResult The result of the tool execution
     *
     * @throws \AgentPHP\Exceptions\ToolException If the execution fails
     * @throws \AgentPHP\Exceptions\ValidationException If arguments are invalid
     */
    public function execute(array $arguments);

    /**
     * Checks if this tool requires human approval before execution.
     *
     * Tools that perform sensitive operations (e.g., sending emails, making purchases,
     * modifying data) should return true to trigger the human-in-the-loop workflow.
     *
     * @return bool True if human approval is required
     */
    public function requiresApproval(): bool;
}
