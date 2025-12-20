<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Core\Message;

/**
 * Interface for provider-specific message formatting.
 *
 * Implementations handle the conversion between AgentPHP's internal
 * message format and the provider's expected API format.
 */
interface MessageFormatterInterface
{
    /**
     * Gets the provider name this formatter is for.
     *
     * @return string Provider identifier (e.g., 'openai', 'anthropic', 'google')
     */
    public function getProviderName(): string;

    /**
     * Formats an array of messages for the provider API.
     *
     * @param array<Message|array> $messages Messages to format
     * @param array $options Optional formatting options
     *
     * @return array The formatted messages in provider-specific format
     */
    public function formatMessages(array $messages, array $options = []): array;

    /**
     * Formats a single message for the provider API.
     *
     * @param Message|array $message The message to format
     *
     * @return array The formatted message
     */
    public function formatMessage(Message|array $message): array;

    /**
     * Extracts the system message if provider handles it separately.
     *
     * Some providers (Anthropic, Google) handle system messages at a
     * different level than regular messages.
     *
     * @param array<Message|array> $messages All messages
     *
     * @return array{system: string|null, messages: array} Separated system and conversation messages
     */
    public function extractSystemMessage(array $messages): array;

    /**
     * Maps an internal role to the provider's role format.
     *
     * @param string $role Internal role (user, assistant, system, tool)
     *
     * @return string Provider-specific role
     */
    public function mapRole(string $role): string;

    /**
     * Formats tool result messages.
     *
     * @param string $toolCallId The ID of the tool call
     * @param string $toolName The name of the tool
     * @param mixed $result The tool execution result
     *
     * @return array The formatted tool result message
     */
    public function formatToolResultMessage(string $toolCallId, string $toolName, mixed $result): array;
}
