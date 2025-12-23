<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;

/**
 * Message formatter for Google Gemini API.
 *
 * Handles the conversion of messages to Google's parts-based format,
 * including functionCall and functionResponse parts.
 */
class GoogleMessageFormatter extends AbstractMessageFormatter
{
    /** @var bool Whether the model supports systemInstruction */
    private bool $supportsSystemInstruction;

    /**
     * Creates a new GoogleMessageFormatter.
     *
     * @param bool $supportsSystemInstruction Whether the model supports systemInstruction
     */
    public function __construct(bool $supportsSystemInstruction = true)
    {
        $this->supportsSystemInstruction = $supportsSystemInstruction;
    }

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
    public function formatMessage(Message|array $message): array
    {
        $normalized = $this->normalizeMessage($message);
        $role = $this->mapRole($normalized['role'] ?? 'user');
        $parts = [];

        // Handle text content
        if (!empty($normalized['content'])) {
            $parts[] = ['text' => $normalized['content']];
        }

        // Handle tool calls
        if (isset($normalized['tool_calls'])) {
            foreach ($normalized['tool_calls'] as $tc) {
                $parts[] = $this->formatFunctionCall($tc);
            }
        }

        // Handle tool results
        if (($normalized['role'] ?? '') === 'tool') {
            $parts = [
                [
                    'functionResponse' => [
                        'name' => $normalized['name'] ?? '',
                        'response' => [
                            'content' => $normalized['content'] ?? '',
                        ],
                    ],
                ],
            ];
        }

        return [
            'role' => $role,
            'parts' => $parts,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function mapRole(string $role): string
    {
        return match ($role) {
            'user', 'tool' => 'user',
            'assistant' => 'model',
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
            'parts' => [
                [
                    'functionResponse' => [
                        'name' => $toolName,
                        'response' => [
                            'content' => $this->encodeResult($result),
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     *
     * Google handles system messages differently:
     * - Models with systemInstruction support: extracted to top-level
     * - Older models: prepended as user message with acknowledgment
     */
    public function extractSystemMessage(array $messages): array
    {
        $result = parent::extractSystemMessage($messages);

        // If model doesn't support systemInstruction, convert system message to user message
        if (!$this->supportsSystemInstruction && $result['system'] !== null) {
            $systemAsUser = [
                'role' => 'user',
                'parts' => [['text' => "[System Instructions]\n" . $result['system']]],
            ];

            $acknowledgment = [
                'role' => 'model',
                'parts' => [['text' => 'I understand and will follow these instructions.']],
            ];

            // Prepend system-as-user and acknowledgment
            array_unshift($result['messages'], $acknowledgment);
            array_unshift($result['messages'], $systemAsUser);

            $result['system'] = null;
        }

        return $result;
    }

    /**
     * Sets whether the model supports systemInstruction.
     *
     * @param bool $supports Whether systemInstruction is supported
     */
    public function setSupportsSystemInstruction(bool $supports): self
    {
        $this->supportsSystemInstruction = $supports;

        return $this;
    }

    /**
     * Formats a tool call as a functionCall part.
     *
     * @param ToolCall|array $toolCall The tool call
     *
     * @return array The functionCall part
     */
    protected function formatFunctionCall(ToolCall|array $toolCall): array
    {
        if ($toolCall instanceof ToolCall) {
            $args = $toolCall->getArguments();
            // Ensure args is an array, not a JSON string
            if (is_string($args)) {
                $decoded = json_decode($args, true);
                $args = is_array($decoded) ? $decoded : [];
            }

            return [
                'functionCall' => [
                    'name' => $toolCall->getName(),
                    'args' => $args,
                ],
            ];
        }

        $args = $toolCall['arguments'] ?? $toolCall['input'] ?? ($toolCall['function']['arguments'] ?? []);
        // Ensure args is an array, not a JSON string
        if (is_string($args)) {
            $decoded = json_decode($args, true);
            $args = is_array($decoded) ? $decoded : [];
        }

        return [
            'functionCall' => [
                'name' => $toolCall['name'] ?? ($toolCall['function']['name'] ?? ''),
                'args' => $args,
            ],
        ];
    }
}
