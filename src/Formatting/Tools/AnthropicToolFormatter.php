<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

/**
 * Tool formatter for Anthropic API.
 *
 * Handles the conversion of tools to Anthropic's tool format with input_schema.
 */
class AnthropicToolFormatter extends AbstractToolFormatter
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'anthropic';
    }

    /**
     * {@inheritdoc}
     */
    public function formatTool(ToolInterface|array $tool): array
    {
        // If it has a toAnthropicFormat method
        if (is_object($tool) && method_exists($tool, 'toAnthropicFormat')) {
            return $tool->toAnthropicFormat();
        }

        // If already in correct format (has input_schema)
        if (is_array($tool) && isset($tool['input_schema'])) {
            return $tool;
        }

        $definition = $this->extractToolDefinition($tool);

        return [
            'name' => $definition['name'],
            'description' => $definition['description'],
            'input_schema' => $definition['parameters'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolChoice(string|array $toolChoice): mixed
    {
        if (is_array($toolChoice)) {
            return $toolChoice;
        }

        return match ($toolChoice) {
            'auto' => ['type' => 'auto'],
            'any' => ['type' => 'any'],
            'none' => ['type' => 'none'],
            default => ['type' => 'tool', 'name' => $toolChoice],
        };
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCall(array $data): ToolCall
    {
        return ToolCall::fromAnthropicFormat($data);
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCalls(array $data): array
    {
        $toolCalls = [];

        // Anthropic returns tool calls as content blocks with type 'tool_use'
        $content = $data['content'] ?? [];

        foreach ($content as $block) {
            if (($block['type'] ?? '') === 'tool_use') {
                $toolCalls[] = $this->parseToolCall($block);
            }
        }

        return $toolCalls;
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolCallForMessage(ToolCall $toolCall): array
    {
        return $toolCall->toAnthropicFormat();
    }
}
