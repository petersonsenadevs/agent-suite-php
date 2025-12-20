<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

/**
 * Tool formatter for OpenAI API.
 *
 * Handles the conversion of tools to OpenAI's function calling format.
 */
class OpenAIToolFormatter extends AbstractToolFormatter
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'openai';
    }

    /**
     * {@inheritdoc}
     */
    public function formatTool(ToolInterface|array $tool): array
    {
        // If already in correct format
        if (is_array($tool) && isset($tool['type']) && $tool['type'] === 'function') {
            return $tool;
        }

        // If it has a toOpenAIFormat method
        if (is_object($tool) && method_exists($tool, 'toOpenAIFormat')) {
            return $tool->toOpenAIFormat();
        }

        $definition = $this->extractToolDefinition($tool);

        return [
            'type' => 'function',
            'function' => [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'parameters' => $definition['parameters'],
            ],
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

        // OpenAI accepts 'auto', 'none', 'required', or specific function
        if (in_array($toolChoice, ['auto', 'none', 'required'], true)) {
            return $toolChoice;
        }

        // Specific function
        return [
            'type' => 'function',
            'function' => ['name' => $toolChoice],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCall(array $data): ToolCall
    {
        return ToolCall::fromOpenAIFormat($data);
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCalls(array $data): array
    {
        $toolCalls = [];

        // Handle full response structure
        $messageData = $data['choices'][0]['message'] ?? $data;

        if (isset($messageData['tool_calls'])) {
            foreach ($messageData['tool_calls'] as $tc) {
                $toolCalls[] = $this->parseToolCall($tc);
            }
        }

        return $toolCalls;
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolCallForMessage(ToolCall $toolCall): array
    {
        return $toolCall->toOpenAIFormat();
    }
}
