<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\ToolInterface;
use stdClass;

/**
 * Abstract base class for tool formatters.
 *
 * Provides common functionality for extracting tool definitions
 * and formatting multiple tools.
 */
abstract class AbstractToolFormatter implements ToolFormatterInterface
{
    /**
     * Gets the default empty parameters schema.
     *
     * @return array The empty parameters schema
     */
    protected function getEmptyParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => new stdClass(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function formatTools(array $tools): array
    {
        return array_map(
            fn ($tool) => $this->formatTool($tool),
            $tools
        );
    }

    /**
     * Extracts tool definition from various input formats.
     *
     * @param ToolInterface|array $tool The tool to extract from
     *
     * @return array{name: string, description: string, parameters: array} The extracted definition
     */
    protected function extractToolDefinition(ToolInterface|array $tool): array
    {
        if ($tool instanceof ToolInterface) {
            $parameters = $tool->getParameters();

            return [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'parameters' => !empty($parameters) ? $parameters : $this->getEmptyParameters(),
            ];
        }

        return [
            'name' => $tool['name'] ?? '',
            'description' => $tool['description'] ?? '',
            'parameters' => $tool['parameters'] ?? $tool['input_schema'] ?? $this->getEmptyParameters(),
        ];
    }

    /**
     * Generates a unique tool call ID.
     *
     * @return string The generated ID
     */
    protected function generateToolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }
}
