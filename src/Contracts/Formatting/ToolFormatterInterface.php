<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

/**
 * Interface for provider-specific tool formatting.
 *
 * Implementations handle the conversion between AgentPHP's tool
 * definitions and the provider's expected format.
 */
interface ToolFormatterInterface
{
    /**
     * Gets the provider name this formatter is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Formats an array of tools for the provider API.
     *
     * @param array<ToolInterface|array> $tools Tools to format
     *
     * @return array Provider-specific tool definitions
     */
    public function formatTools(array $tools): array;

    /**
     * Formats a single tool for the provider API.
     *
     * @param ToolInterface|array $tool The tool to format
     *
     * @return array Provider-specific tool definition
     */
    public function formatTool(ToolInterface|array $tool): array;

    /**
     * Formats a tool choice option for the provider.
     *
     * @param string|array $toolChoice The tool choice ('auto', 'none', specific tool name, or array)
     *
     * @return mixed Provider-specific tool choice format
     */
    public function formatToolChoice(string|array $toolChoice): mixed;

    /**
     * Parses a tool call from provider response data.
     *
     * @param array $data Raw tool call data from provider
     *
     * @return ToolCall Parsed tool call object
     */
    public function parseToolCall(array $data): ToolCall;

    /**
     * Parses multiple tool calls from provider response.
     *
     * @param array $data Raw response data containing tool calls
     *
     * @return array<ToolCall> Array of parsed tool calls
     */
    public function parseToolCalls(array $data): array;

    /**
     * Formats a ToolCall for including in a request message.
     *
     * @param ToolCall $toolCall The tool call to format
     *
     * @return array Provider-specific tool call format
     */
    public function formatToolCallForMessage(ToolCall $toolCall): array;
}
