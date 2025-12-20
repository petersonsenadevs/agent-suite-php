<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;

/**
 * Message formatter for OpenAI API.
 *
 * Handles the conversion of messages to OpenAI's chat completion format.
 */
class OpenAIMessageFormatter extends AbstractMessageFormatter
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
    public function formatMessage(Message|array $message): array
    {
        $normalized = $this->normalizeMessage($message);

        $formatted = [
            'role' => $this->mapRole($normalized['role'] ?? 'user'),
        ];

        // Handle content
        if (isset($normalized['content'])) {
            $formatted['content'] = $normalized['content'];
        }

        // Handle tool call ID for tool responses
        if (($normalized['role'] ?? '') === 'tool' && isset($normalized['tool_call_id'])) {
            $formatted['tool_call_id'] = $normalized['tool_call_id'];
        }

        // Handle name for tool responses
        if (isset($normalized['name'])) {
            $formatted['name'] = $normalized['name'];
        }

        // Handle tool calls in assistant messages
        if (isset($normalized['tool_calls'])) {
            $formatted['tool_calls'] = $this->formatToolCalls($normalized['tool_calls']);
        }

        return $formatted;
    }

    /**
     * {@inheritdoc}
     */
    public function mapRole(string $role): string
    {
        // OpenAI uses roles directly (user, assistant, system, tool)
        return $role;
    }

    /**
     * {@inheritdoc}
     */
    public function formatToolResultMessage(string $toolCallId, string $toolName, mixed $result): array
    {
        return [
            'role' => 'tool',
            'tool_call_id' => $toolCallId,
            'name' => $toolName,
            'content' => $this->encodeResult($result),
        ];
    }

    /**
     * Formats tool calls for OpenAI format.
     *
     * @param array $toolCalls The tool calls to format
     *
     * @return array The formatted tool calls
     */
    protected function formatToolCalls(array $toolCalls): array
    {
        return array_map(function ($tc) {
            if ($tc instanceof ToolCall) {
                return $tc->toOpenAIFormat();
            }

            // Already in correct format
            if (isset($tc['function'])) {
                return $tc;
            }

            // Convert from generic format
            return [
                'id' => $tc['id'] ?? '',
                'type' => 'function',
                'function' => [
                    'name' => $tc['name'] ?? '',
                    'arguments' => is_string($tc['arguments'] ?? '')
                        ? $tc['arguments']
                        : json_encode($tc['arguments'] ?? []),
                ],
            ];
        }, $toolCalls);
    }
}
