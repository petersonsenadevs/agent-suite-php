<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

/**
 * Tool formatter for Google Gemini API.
 *
 * Handles the conversion of tools to Google's functionDeclarations format.
 */
class GoogleToolFormatter extends AbstractToolFormatter
{
    /**
     * {@inheritdoc}
     */
    public function getProviderName(): string
    {
        return 'google';
    }

    /**
     * {@inheritdoc}
     */
    public function formatTool(ToolInterface|array $tool): array
    {
        // If it has a toGoogleFormat method
        if (is_object($tool) && method_exists($tool, 'toGoogleFormat')) {
            return $tool->toGoogleFormat();
        }

        $definition = $this->extractToolDefinition($tool);

        $formatted = [
            'name' => $definition['name'],
            'description' => $definition['description'],
        ];

        // Only add parameters if not empty
        if (!empty($definition['parameters'])) {
            $formatted['parameters'] = $definition['parameters'];
        }

        return $formatted;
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
            'auto' => ['functionCallingConfig' => ['mode' => 'AUTO']],
            'any' => ['functionCallingConfig' => ['mode' => 'ANY']],
            'none' => ['functionCallingConfig' => ['mode' => 'NONE']],
            default => [
                'functionCallingConfig' => [
                    'mode' => 'ANY',
                    'allowedFunctionNames' => [$toolChoice],
                ],
            ],
        };
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCall(array $data): ToolCall
    {
        // Google returns functionCall in parts
        $functionCall = $data['functionCall'] ?? $data;

        return new ToolCall(
            $this->generateToolCallId(),
            $functionCall['name'] ?? '',
            $functionCall['args'] ?? [],
            'function'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function parseToolCalls(array $data): array
    {
        $toolCalls = [];

        // Google returns tool calls in candidates[].content.parts[]
        $candidate = $data['candidates'][0] ?? [];
        $content = $candidate['content'] ?? [];
        $parts = $content['parts'] ?? [];

        foreach ($parts as $part) {
            if (isset($part['functionCall'])) {
                $toolCalls[] = $this->parseToolCall($part);
            }
        }

        return $toolCalls;
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolCallForMessage(ToolCall $toolCall): array
    {
        return [
            'functionCall' => [
                'name' => $toolCall->getName(),
                'args' => $toolCall->getArguments(),
            ],
        ];
    }
}
