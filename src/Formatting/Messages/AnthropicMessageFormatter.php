<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;

/**
 * Message formatter for Anthropic API.
 *
 * Handles the conversion of messages to Anthropic's messages format,
 * including content blocks for tool use and tool results.
 */
class AnthropicMessageFormatter extends AbstractMessageFormatter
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
    public function formatMessage(Message|array $message): array
    {
        $normalized = $this->normalizeMessage($message);
        $role = $normalized['role'] ?? 'user';

        $formatted = [
            'role' => $this->mapRole($role),
        ];

        // Handle content - Anthropic uses content blocks
        if (isset($normalized['content']) || isset($normalized['tool_calls']) || $role === 'tool') {
            $formatted['content'] = $this->formatContent($normalized);
        }

        return $formatted;
    }

    /**
     * {@inheritdoc}
     */
    public function mapRole(string $role): string
    {
        // Anthropic only supports 'user' and 'assistant' roles in messages
        // Tool results come as 'user' messages with tool_result content blocks
        return match ($role) {
            'user', 'tool' => 'user',
            'assistant' => 'assistant',
            default => 'user',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolResultMessage(string $toolCallId, string $toolName, mixed $result): array
    {
        return [
            'role' => 'user',
            'content' => [
                [
                    'type' => 'tool_result',
                    'tool_use_id' => $toolCallId,
                    'content' => $this->encodeResult($result),
                ],
            ],
        ];
    }

    /**
     * Formats message content for Anthropic.
     *
     * @param array $message The message data
     *
     * @return string|array The formatted content
     */
    protected function formatContent(array $message): string|array
    {
        $role = $message['role'] ?? 'user';

        // Handle tool result messages
        if ($role === 'tool') {
            return [
                [
                    'type' => 'tool_result',
                    'tool_use_id' => $message['tool_call_id'] ?? '',
                    'content' => $message['content'] ?? '',
                ],
            ];
        }

        // Handle messages with tool calls (assistant messages)
        if (isset($message['tool_calls'])) {
            $content = [];

            // Add text content if present
            if (!empty($message['content'])) {
                $content[] = [
                    'type' => 'text',
                    'text' => $message['content'],
                ];
            }

            // Add tool use blocks
            foreach ($message['tool_calls'] as $tc) {
                $content[] = $this->formatToolUseBlock($tc);
            }

            return $content;
        }

        // Simple text content
        return $message['content'] ?? '';
    }

    /**
     * Formats a tool call as a tool_use content block.
     *
     * @param ToolCall|array $toolCall The tool call
     *
     * @return array The tool_use block
     */
    protected function formatToolUseBlock(ToolCall|array $toolCall): array
    {
        if ($toolCall instanceof ToolCall) {
            return $toolCall->toAnthropicFormat();
        }

        return [
            'type' => 'tool_use',
            'id' => $toolCall['id'] ?? '',
            'name' => $toolCall['name'] ?? ($toolCall['function']['name'] ?? ''),
            'input' => $toolCall['input'] ?? $toolCall['arguments'] ?? ($toolCall['function']['arguments'] ?? []),
        ];
    }
}
