<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\ValidationException;
use JsonSerializable;

/**
 * Agent configuration data transfer object.
 *
 * Holds all configuration options for an Agent instance including
 * provider settings, memory options, and behavior flags.
 *
 * @package AgentPHP\Core
 */
class AgentConfig implements JsonSerializable
{
    /**
     * @var string|null The agent name
     */
    private ?string $name = null;

    /**
     * @var string|null The system prompt
     */
    private ?string $systemPrompt = null;

    /**
     * @var int Maximum iterations for tool loops
     */
    private int $maxIterations = 10;

    /**
     * @var int Request timeout in seconds
     */
    private int $timeout = 30;

    /**
     * @var bool Whether to enable streaming by default
     */
    private bool $streaming = false;

    /**
     * @var bool Whether to validate tool arguments
     */
    private bool $validateToolArguments = true;

    /**
     * @var bool Whether to skip human approval requirements
     */
    private bool $skipApproval = false;

    /**
     * @var float Default temperature for LLM
     */
    private float $temperature = 0.7;

    /**
     * @var int|null Maximum tokens for response
     */
    private ?int $maxTokens = null;

    /**
     * @var array Additional provider options
     */
    private array $providerOptions = [];

    /**
     * @var array Custom metadata
     */
    private array $metadata = [];

    /**
     * @var bool Whether to auto-execute tool calls
     */
    private bool $autoExecuteTools = true;

    /**
     * @var int Maximum context tokens for memory
     */
    private int $maxContextTokens = 4000;

    /**
     * @var bool Whether to throw exceptions on errors
     */
    private bool $throwOnError = true;

    /**
     * Creates a new AgentConfig instance.
     *
     * @param array $options Configuration options
     */
    public function __construct(array $options = [])
    {
        $this->applyOptions($options);
    }

    /**
     * Creates a default configuration.
     *
     * @return self
     */
    public static function defaults(): self
    {
        return new self();
    }

    /**
     * Creates configuration from an array.
     *
     * @param array $options The configuration options
     *
     * @return self
     */
    public static function fromArray(array $options): self
    {
        return new self($options);
    }

    /**
     * Applies options to the configuration.
     *
     * @param array $options The options to apply
     *
     * @return void
     */
    private function applyOptions(array $options): void
    {
        if (isset($options['name'])) {
            $this->name = (string) $options['name'];
        }

        if (isset($options['system_prompt'])) {
            $this->systemPrompt = (string) $options['system_prompt'];
        }

        if (isset($options['max_iterations'])) {
            $this->maxIterations = max(1, (int) $options['max_iterations']);
        }

        if (isset($options['timeout'])) {
            $this->timeout = max(1, (int) $options['timeout']);
        }

        if (isset($options['streaming'])) {
            $this->streaming = (bool) $options['streaming'];
        }

        if (isset($options['validate_tool_arguments'])) {
            $this->validateToolArguments = (bool) $options['validate_tool_arguments'];
        }

        if (isset($options['skip_approval'])) {
            $this->skipApproval = (bool) $options['skip_approval'];
        }

        if (isset($options['temperature'])) {
            $this->temperature = max(0.0, min(2.0, (float) $options['temperature']));
        }

        if (isset($options['max_tokens'])) {
            $this->maxTokens = max(1, (int) $options['max_tokens']);
        }

        if (isset($options['provider_options']) && is_array($options['provider_options'])) {
            $this->providerOptions = $options['provider_options'];
        }

        if (isset($options['metadata']) && is_array($options['metadata'])) {
            $this->metadata = $options['metadata'];
        }

        if (isset($options['auto_execute_tools'])) {
            $this->autoExecuteTools = (bool) $options['auto_execute_tools'];
        }

        if (isset($options['max_context_tokens'])) {
            $this->maxContextTokens = max(100, (int) $options['max_context_tokens']);
        }

        if (isset($options['throw_on_error'])) {
            $this->throwOnError = (bool) $options['throw_on_error'];
        }
    }

    /**
     * Gets the agent name.
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Sets the agent name.
     *
     * @param string|null $name The agent name
     *
     * @return self
     */
    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Gets the system prompt.
     *
     * @return string|null
     */
    public function getSystemPrompt(): ?string
    {
        return $this->systemPrompt;
    }

    /**
     * Sets the system prompt.
     *
     * @param string|null $prompt The system prompt
     *
     * @return self
     */
    public function setSystemPrompt(?string $prompt): self
    {
        $this->systemPrompt = $prompt;

        return $this;
    }

    /**
     * Gets the maximum iterations for tool loops.
     *
     * @return int
     */
    public function getMaxIterations(): int
    {
        return $this->maxIterations;
    }

    /**
     * Sets the maximum iterations.
     *
     * @param int $max Maximum iterations
     *
     * @return self
     */
    public function setMaxIterations(int $max): self
    {
        $this->maxIterations = max(1, $max);

        return $this;
    }

    /**
     * Gets the request timeout.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Sets the request timeout.
     *
     * @param int $seconds Timeout in seconds
     *
     * @return self
     */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = max(1, $seconds);

        return $this;
    }

    /**
     * Checks if streaming is enabled.
     *
     * @return bool
     */
    public function isStreaming(): bool
    {
        return $this->streaming;
    }

    /**
     * Sets streaming mode.
     *
     * @param bool $enabled Whether to enable streaming
     *
     * @return self
     */
    public function setStreaming(bool $enabled): self
    {
        $this->streaming = $enabled;

        return $this;
    }

    /**
     * Checks if tool argument validation is enabled.
     *
     * @return bool
     */
    public function shouldValidateToolArguments(): bool
    {
        return $this->validateToolArguments;
    }

    /**
     * Sets tool argument validation.
     *
     * @param bool $validate Whether to validate
     *
     * @return self
     */
    public function setValidateToolArguments(bool $validate): self
    {
        $this->validateToolArguments = $validate;

        return $this;
    }

    /**
     * Checks if approval should be skipped.
     *
     * @return bool
     */
    public function shouldSkipApproval(): bool
    {
        return $this->skipApproval;
    }

    /**
     * Sets whether to skip approval.
     *
     * @param bool $skip Whether to skip
     *
     * @return self
     */
    public function setSkipApproval(bool $skip): self
    {
        $this->skipApproval = $skip;

        return $this;
    }

    /**
     * Gets the temperature setting.
     *
     * @return float
     */
    public function getTemperature(): float
    {
        return $this->temperature;
    }

    /**
     * Sets the temperature.
     *
     * @param float $temperature The temperature (0.0 - 2.0)
     *
     * @return self
     */
    public function setTemperature(float $temperature): self
    {
        $this->temperature = max(0.0, min(2.0, $temperature));

        return $this;
    }

    /**
     * Gets the max tokens setting.
     *
     * @return int|null
     */
    public function getMaxTokens(): ?int
    {
        return $this->maxTokens;
    }

    /**
     * Sets the max tokens.
     *
     * @param int|null $max Maximum tokens
     *
     * @return self
     */
    public function setMaxTokens(?int $max): self
    {
        $this->maxTokens = $max !== null ? max(1, $max) : null;

        return $this;
    }

    /**
     * Gets provider options.
     *
     * @return array
     */
    public function getProviderOptions(): array
    {
        return $this->providerOptions;
    }

    /**
     * Sets provider options.
     *
     * @param array $options The options
     *
     * @return self
     */
    public function setProviderOptions(array $options): self
    {
        $this->providerOptions = $options;

        return $this;
    }

    /**
     * Adds a provider option.
     *
     * @param string $key   The option key
     * @param mixed  $value The option value
     *
     * @return self
     */
    public function addProviderOption(string $key, $value): self
    {
        $this->providerOptions[$key] = $value;

        return $this;
    }

    /**
     * Gets metadata.
     *
     * @return array
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Sets metadata.
     *
     * @param array $metadata The metadata
     *
     * @return self
     */
    public function setMetadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * Adds metadata.
     *
     * @param string $key   The key
     * @param mixed  $value The value
     *
     * @return self
     */
    public function addMetadata(string $key, $value): self
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    /**
     * Gets metadata value.
     *
     * @param string $key     The key
     * @param mixed  $default Default value
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Checks if auto-execute tools is enabled.
     *
     * @return bool
     */
    public function shouldAutoExecuteTools(): bool
    {
        return $this->autoExecuteTools;
    }

    /**
     * Sets auto-execute tools.
     *
     * @param bool $auto Whether to auto-execute
     *
     * @return self
     */
    public function setAutoExecuteTools(bool $auto): self
    {
        $this->autoExecuteTools = $auto;

        return $this;
    }

    /**
     * Gets max context tokens.
     *
     * @return int
     */
    public function getMaxContextTokens(): int
    {
        return $this->maxContextTokens;
    }

    /**
     * Sets max context tokens.
     *
     * @param int $tokens Maximum tokens
     *
     * @return self
     */
    public function setMaxContextTokens(int $tokens): self
    {
        $this->maxContextTokens = max(100, $tokens);

        return $this;
    }

    /**
     * Checks if should throw on error.
     *
     * @return bool
     */
    public function shouldThrowOnError(): bool
    {
        return $this->throwOnError;
    }

    /**
     * Sets throw on error.
     *
     * @param bool $throw Whether to throw
     *
     * @return self
     */
    public function setThrowOnError(bool $throw): self
    {
        $this->throwOnError = $throw;

        return $this;
    }

    /**
     * Merges with another config.
     *
     * Values from the other config override this config.
     *
     * @param AgentConfig $other The other config
     *
     * @return self New merged config
     */
    public function merge(AgentConfig $other): self
    {
        $merged = clone $this;

        if ($other->name !== null) {
            $merged->name = $other->name;
        }

        if ($other->systemPrompt !== null) {
            $merged->systemPrompt = $other->systemPrompt;
        }

        $merged->maxIterations = $other->maxIterations;
        $merged->timeout = $other->timeout;
        $merged->streaming = $other->streaming;
        $merged->validateToolArguments = $other->validateToolArguments;
        $merged->skipApproval = $other->skipApproval;
        $merged->temperature = $other->temperature;

        if ($other->maxTokens !== null) {
            $merged->maxTokens = $other->maxTokens;
        }

        $merged->providerOptions = array_merge($merged->providerOptions, $other->providerOptions);
        $merged->metadata = array_merge($merged->metadata, $other->metadata);
        $merged->autoExecuteTools = $other->autoExecuteTools;
        $merged->maxContextTokens = $other->maxContextTokens;
        $merged->throwOnError = $other->throwOnError;

        return $merged;
    }

    /**
     * Gets options for provider chat call.
     *
     * @return array
     */
    public function toChatOptions(): array
    {
        $options = [
            'temperature' => $this->temperature,
        ];

        if ($this->maxTokens !== null) {
            $options['max_tokens'] = $this->maxTokens;
        }

        return array_merge($options, $this->providerOptions);
    }

    /**
     * Converts to array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'system_prompt' => $this->systemPrompt,
            'max_iterations' => $this->maxIterations,
            'timeout' => $this->timeout,
            'streaming' => $this->streaming,
            'validate_tool_arguments' => $this->validateToolArguments,
            'skip_approval' => $this->skipApproval,
            'temperature' => $this->temperature,
            'max_tokens' => $this->maxTokens,
            'provider_options' => $this->providerOptions,
            'metadata' => $this->metadata,
            'auto_execute_tools' => $this->autoExecuteTools,
            'max_context_tokens' => $this->maxContextTokens,
            'throw_on_error' => $this->throwOnError,
        ];
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Validates the configuration.
     *
     * @return bool
     *
     * @throws ValidationException If validation fails
     */
    public function validate(): bool
    {
        $errors = [];

        if ($this->maxIterations < 1) {
            $errors[] = 'max_iterations must be at least 1';
        }

        if ($this->timeout < 1) {
            $errors[] = 'timeout must be at least 1 second';
        }

        if ($this->temperature < 0.0 || $this->temperature > 2.0) {
            $errors[] = 'temperature must be between 0.0 and 2.0';
        }

        if ($this->maxTokens !== null && $this->maxTokens < 1) {
            $errors[] = 'max_tokens must be at least 1';
        }

        if ($this->maxContextTokens < 100) {
            $errors[] = 'max_context_tokens must be at least 100';
        }

        if (!empty($errors)) {
            throw ValidationException::withErrors($errors);
        }

        return true;
    }
}
