<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

/**
 * Interface for LLM provider implementations.
 *
 * This interface defines the contract that all LLM providers (OpenAI, Anthropic, Google, etc.)
 * must implement. It provides methods for chat interactions, streaming, and capability detection.
 */
interface ProviderInterface
{
    /**
     * Gets the provider name.
     *
     * @return string The provider name (e.g., 'openai', 'anthropic', 'google')
     */
    public function getName(): string;

    /**
     * Gets the model identifier being used.
     *
     * @return string The model name (e.g., 'gpt-4', 'claude-3-sonnet', 'gemini-pro')
     */
    public function getModel(): string;

    /**
     * Sends a chat request to the LLM provider.
     *
     * @param array $messages An array of message objects or arrays with 'role' and 'content' keys
     * @param array $options Optional provider-specific options (model, temperature, max_tokens, etc.)
     *
     * @throws \AgentPHP\Exceptions\ProviderException If the request fails
     * @throws \AgentPHP\Exceptions\RateLimitException If rate limit is exceeded
     * @throws \AgentPHP\Exceptions\TimeoutException If the request times out
     *
     * @return \AgentPHP\Core\Response The response from the LLM
     */
    public function chat(array $messages, array $options = []);

    /**
     * Sends a streaming chat request to the LLM provider.
     *
     * @param array $messages An array of message objects or arrays with 'role' and 'content' keys
     * @param array $options Optional provider-specific options
     *
     * @throws \AgentPHP\Exceptions\ProviderException If the request fails
     * @throws \AgentPHP\Exceptions\RateLimitException If rate limit is exceeded
     *
     * @return StreamInterface A stream handler for processing chunks
     */
    public function chatStream(array $messages, array $options = []): StreamInterface;

    /**
     * Checks if the provider supports tool/function calling.
     *
     * @return bool True if tools are supported
     */
    public function supportsTools(): bool;

    /**
     * Checks if the provider supports function calling (legacy OpenAI format).
     *
     * @return bool True if function calling is supported
     */
    public function supportsFunctionCalling(): bool;
}
