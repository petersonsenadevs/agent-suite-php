<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Exceptions\ValidationException;
use JsonSerializable;

/**
 * Agent configuration data transfer object.
 *
 * Holds all configuration options for an Agent instance including
 * provider settings, memory options, and behavior flags.
 */
class AgentConfig implements JsonSerializable
{
    /** @var string|null The agent name */
    private ?string $name = null;

    /** @var string|null The system prompt */
    private ?string $systemPrompt = null;

    /** @var int Maximum iterations for tool loops */
    private int $maxIterations = 10;

    /** @var int Request timeout in seconds */
    private int $timeout = 30;

    /** @var bool Whether to enable streaming by default */
    private bool $streaming = false;

    /** @var bool Whether to validate tool arguments */
    private bool $validateToolArguments = true;

    /** @var bool Whether to skip human approval requirements */
    private bool $skipApproval = false;

    /** @var float Default temperature for LLM */
    private float $temperature = 0.7;

    /** @var int|null Maximum tokens for response */
    private ?int $maxTokens = null;

    /** @var array Additional provider options */
    private array $providerOptions = [];

    /** @var array Custom metadata */
    private array $metadata = [];

    /** @var bool Whether to auto-execute tool calls */
    private bool $autoExecuteTools = true;

    /** @var int Maximum context tokens for memory */
    private int $maxContextTokens = 4000;

    /** @var bool Whether to throw exceptions on errors */
    private bool $throwOnError = true;

    /** @var bool Whether ReAct (Reasoning + Acting) mode is enabled */
    private bool $reactMode = false;

    /** @var int Maximum reasoning steps in ReAct mode */
    private int $maxReasoningSteps = 5;

    /** @var string|null Custom thought prompt for ReAct mode */
    private ?string $thoughtPrompt = null;

    /** @var bool Whether to require explicit thought step before actions */
    private bool $requireThought = false;

    /** @var bool Whether verbose/debug mode is enabled */
    private bool $verbose = false;

    /** @var int Verbose output level (1=minimal, 2=normal, 3=detailed) */
    private int $verboseLevel = 2;

    /** @var bool Whether distributed tracing is enabled */
    private bool $tracingEnabled = false;

    // =========================================================================
    // Thought Provider Configuration (for ReAct mode)
    // =========================================================================

    /** @var ProviderInterface|null Dedicated provider for thought/reasoning phase */
    private ?ProviderInterface $thoughtProvider = null;

    /** @var string|null Model to use for thought phase (if using same provider) */
    private ?string $thoughtModel = null;

    /** @var float|null Temperature for thought phase */
    private ?float $thoughtTemperature = null;

    /** @var int|null Max tokens for thought phase */
    private ?int $thoughtMaxTokens = null;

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
     */
    public static function defaults(): self
    {
        return new self();
    }

    /**
     * Creates configuration from an array.
     *
     * @param array $options The configuration options
     */
    public static function fromArray(array $options): self
    {
        return new self($options);
    }

    /**
     * Gets the agent name.
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Sets the agent name.
     *
     * @param string|null $name The agent name
     */
    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Gets the system prompt.
     */
    public function getSystemPrompt(): ?string
    {
        return $this->systemPrompt;
    }

    /**
     * Sets the system prompt.
     *
     * @param string|null $prompt The system prompt
     */
    public function setSystemPrompt(?string $prompt): self
    {
        $this->systemPrompt = $prompt;

        return $this;
    }

    /**
     * Gets the maximum iterations for tool loops.
     */
    public function getMaxIterations(): int
    {
        return $this->maxIterations;
    }

    /**
     * Sets the maximum iterations.
     *
     * @param int $max Maximum iterations
     */
    public function setMaxIterations(int $max): self
    {
        $this->maxIterations = max(1, $max);

        return $this;
    }

    /**
     * Gets the request timeout.
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Sets the request timeout.
     *
     * @param int $seconds Timeout in seconds
     */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = max(1, $seconds);

        return $this;
    }

    /**
     * Checks if streaming is enabled.
     */
    public function isStreaming(): bool
    {
        return $this->streaming;
    }

    /**
     * Sets streaming mode.
     *
     * @param bool $enabled Whether to enable streaming
     */
    public function setStreaming(bool $enabled): self
    {
        $this->streaming = $enabled;

        return $this;
    }

    /**
     * Checks if tool argument validation is enabled.
     */
    public function shouldValidateToolArguments(): bool
    {
        return $this->validateToolArguments;
    }

    /**
     * Sets tool argument validation.
     *
     * @param bool $validate Whether to validate
     */
    public function setValidateToolArguments(bool $validate): self
    {
        $this->validateToolArguments = $validate;

        return $this;
    }

    /**
     * Checks if approval should be skipped.
     */
    public function shouldSkipApproval(): bool
    {
        return $this->skipApproval;
    }

    /**
     * Sets whether to skip approval.
     *
     * @param bool $skip Whether to skip
     */
    public function setSkipApproval(bool $skip): self
    {
        $this->skipApproval = $skip;

        return $this;
    }

    /**
     * Gets the temperature setting.
     */
    public function getTemperature(): float
    {
        return $this->temperature;
    }

    /**
     * Sets the temperature.
     *
     * @param float $temperature The temperature (0.0 - 2.0)
     */
    public function setTemperature(float $temperature): self
    {
        $this->temperature = max(0.0, min(2.0, $temperature));

        return $this;
    }

    /**
     * Gets the max tokens setting.
     */
    public function getMaxTokens(): ?int
    {
        return $this->maxTokens;
    }

    /**
     * Sets the max tokens.
     *
     * @param int|null $max Maximum tokens
     */
    public function setMaxTokens(?int $max): self
    {
        $this->maxTokens = $max !== null ? max(1, $max) : null;

        return $this;
    }

    /**
     * Gets provider options.
     */
    public function getProviderOptions(): array
    {
        return $this->providerOptions;
    }

    /**
     * Sets provider options.
     *
     * @param array $options The options
     */
    public function setProviderOptions(array $options): self
    {
        $this->providerOptions = $options;

        return $this;
    }

    /**
     * Adds a provider option.
     *
     * @param string $key The option key
     * @param mixed $value The option value
     */
    public function addProviderOption(string $key, $value): self
    {
        $this->providerOptions[$key] = $value;

        return $this;
    }

    /**
     * Gets metadata.
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Sets metadata.
     *
     * @param array $metadata The metadata
     */
    public function setMetadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * Adds metadata.
     *
     * @param string $key The key
     * @param mixed $value The value
     */
    public function addMetadata(string $key, $value): self
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    /**
     * Gets metadata value.
     *
     * @param string $key The key
     * @param mixed $default Default value
     *
     * @return mixed
     */
    public function getMetadataValue(string $key, $default = null)
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Checks if auto-execute tools is enabled.
     */
    public function shouldAutoExecuteTools(): bool
    {
        return $this->autoExecuteTools;
    }

    /**
     * Sets auto-execute tools.
     *
     * @param bool $auto Whether to auto-execute
     */
    public function setAutoExecuteTools(bool $auto): self
    {
        $this->autoExecuteTools = $auto;

        return $this;
    }

    /**
     * Gets max context tokens.
     */
    public function getMaxContextTokens(): int
    {
        return $this->maxContextTokens;
    }

    /**
     * Sets max context tokens.
     *
     * @param int $tokens Maximum tokens
     */
    public function setMaxContextTokens(int $tokens): self
    {
        $this->maxContextTokens = max(100, $tokens);

        return $this;
    }

    /**
     * Checks if should throw on error.
     */
    public function shouldThrowOnError(): bool
    {
        return $this->throwOnError;
    }

    /**
     * Sets throw on error.
     *
     * @param bool $throw Whether to throw
     */
    public function setThrowOnError(bool $throw): self
    {
        $this->throwOnError = $throw;

        return $this;
    }

    /**
     * Checks if ReAct mode is enabled.
     */
    public function isReActEnabled(): bool
    {
        return $this->reactMode;
    }

    /**
     * Enables or disables ReAct mode.
     *
     * @param bool $enabled Whether to enable ReAct mode
     */
    public function setReActMode(bool $enabled): self
    {
        $this->reactMode = $enabled;

        return $this;
    }

    /**
     * Gets the maximum reasoning steps for ReAct mode.
     */
    public function getMaxReasoningSteps(): int
    {
        return $this->maxReasoningSteps;
    }

    /**
     * Sets the maximum reasoning steps.
     *
     * @param int $steps Maximum steps (1-20)
     */
    public function setMaxReasoningSteps(int $steps): self
    {
        $this->maxReasoningSteps = max(1, min(20, $steps));

        return $this;
    }

    /**
     * Gets the thought prompt for ReAct mode.
     */
    public function getThoughtPrompt(): ?string
    {
        return $this->thoughtPrompt;
    }

    /**
     * Sets the thought prompt for ReAct mode.
     *
     * @param string|null $prompt The thought prompt
     */
    public function setThoughtPrompt(?string $prompt): self
    {
        $this->thoughtPrompt = $prompt;

        return $this;
    }

    /**
     * Checks if thought step is required before actions.
     */
    public function shouldRequireThought(): bool
    {
        return $this->requireThought;
    }

    /**
     * Sets whether thought step is required.
     *
     * @param bool $require Whether to require thought
     */
    public function setRequireThought(bool $require): self
    {
        $this->requireThought = $require;

        return $this;
    }

    /**
     * Checks if verbose mode is enabled.
     */
    public function isVerbose(): bool
    {
        return $this->verbose;
    }

    /**
     * Enables or disables verbose mode.
     *
     * @param bool $verbose Whether to enable verbose mode
     */
    public function setVerbose(bool $verbose): self
    {
        $this->verbose = $verbose;

        return $this;
    }

    /**
     * Gets the verbose output level.
     */
    public function getVerboseLevel(): int
    {
        return $this->verboseLevel;
    }

    /**
     * Sets the verbose output level.
     *
     * @param int $level Level (1=minimal, 2=normal, 3=detailed)
     */
    public function setVerboseLevel(int $level): self
    {
        $this->verboseLevel = max(1, min(3, $level));

        return $this;
    }

    /**
     * Checks if distributed tracing is enabled.
     */
    public function isTracingEnabled(): bool
    {
        return $this->tracingEnabled;
    }

    /**
     * Enables or disables distributed tracing.
     *
     * @param bool $enabled Whether tracing is enabled
     */
    public function setTracing(bool $enabled): self
    {
        $this->tracingEnabled = $enabled;

        return $this;
    }

    // =========================================================================
    // Thought Provider Getters and Setters
    // =========================================================================

    /**
     * Gets the thought provider for ReAct reasoning phase.
     */
    public function getThoughtProvider(): ?ProviderInterface
    {
        return $this->thoughtProvider;
    }

    /**
     * Sets a dedicated provider for the thought/reasoning phase.
     *
     * When set, this provider will be used for generating thoughts
     * in ReAct mode, while the main provider handles actions.
     *
     * @param ProviderInterface|null $provider The thought provider
     */
    public function setThoughtProvider(?ProviderInterface $provider): self
    {
        $this->thoughtProvider = $provider;

        return $this;
    }

    /**
     * Gets the thought model name.
     */
    public function getThoughtModel(): ?string
    {
        return $this->thoughtModel;
    }

    /**
     * Sets the model to use for thought phase.
     *
     * When set (without a separate thought provider), this model
     * will be used with the main provider for generating thoughts.
     *
     * @param string|null $model The model name
     */
    public function setThoughtModel(?string $model): self
    {
        $this->thoughtModel = $model;

        return $this;
    }

    /**
     * Gets the thought temperature.
     */
    public function getThoughtTemperature(): ?float
    {
        return $this->thoughtTemperature;
    }

    /**
     * Sets the temperature for thought phase.
     *
     * @param float|null $temperature The temperature (0.0 - 2.0)
     */
    public function setThoughtTemperature(?float $temperature): self
    {
        $this->thoughtTemperature = $temperature !== null
            ? max(0.0, min(2.0, $temperature))
            : null;

        return $this;
    }

    /**
     * Gets the thought max tokens.
     */
    public function getThoughtMaxTokens(): ?int
    {
        return $this->thoughtMaxTokens;
    }

    /**
     * Sets the max tokens for thought phase.
     *
     * @param int|null $maxTokens Maximum tokens
     */
    public function setThoughtMaxTokens(?int $maxTokens): self
    {
        $this->thoughtMaxTokens = $maxTokens !== null ? max(1, $maxTokens) : null;

        return $this;
    }

    /**
     * Checks if a separate thought configuration is set.
     *
     * Returns true if either a thought provider or thought model is configured.
     */
    public function hasThoughtConfiguration(): bool
    {
        return $this->thoughtProvider !== null || $this->thoughtModel !== null;
    }

    /**
     * Gets chat options for thought phase.
     *
     * Returns options array for the thought phase, using thought-specific
     * settings when available, falling back to main settings.
     */
    public function toThoughtChatOptions(): array
    {
        $options = [];

        // Use thought temperature or fall back to main temperature
        $options['temperature'] = $this->thoughtTemperature ?? $this->temperature;

        // Use thought max tokens or fall back to main max tokens
        if ($this->thoughtMaxTokens !== null) {
            $options['max_tokens'] = $this->thoughtMaxTokens;
        } elseif ($this->maxTokens !== null) {
            $options['max_tokens'] = $this->maxTokens;
        }

        // If using a different model via the same provider
        if ($this->thoughtModel !== null) {
            $options['model'] = $this->thoughtModel;
        }

        return array_merge($options, $this->providerOptions);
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
    public function merge(self $other): self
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
        $merged->reactMode = $other->reactMode;
        $merged->maxReasoningSteps = $other->maxReasoningSteps;
        $merged->requireThought = $other->requireThought;
        $merged->verbose = $other->verbose;
        $merged->verboseLevel = $other->verboseLevel;

        if ($other->thoughtPrompt !== null) {
            $merged->thoughtPrompt = $other->thoughtPrompt;
        }

        // Thought provider configuration
        if ($other->thoughtProvider !== null) {
            $merged->thoughtProvider = $other->thoughtProvider;
        }

        if ($other->thoughtModel !== null) {
            $merged->thoughtModel = $other->thoughtModel;
        }

        if ($other->thoughtTemperature !== null) {
            $merged->thoughtTemperature = $other->thoughtTemperature;
        }

        if ($other->thoughtMaxTokens !== null) {
            $merged->thoughtMaxTokens = $other->thoughtMaxTokens;
        }

        return $merged;
    }

    /**
     * Gets options for provider chat call.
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
            'react_mode' => $this->reactMode,
            'max_reasoning_steps' => $this->maxReasoningSteps,
            'thought_prompt' => $this->thoughtPrompt,
            'require_thought' => $this->requireThought,
            'verbose' => $this->verbose,
            'verbose_level' => $this->verboseLevel,
            // Thought provider configuration (provider itself not serialized)
            'thought_model' => $this->thoughtModel,
            'thought_temperature' => $this->thoughtTemperature,
            'thought_max_tokens' => $this->thoughtMaxTokens,
            'has_thought_provider' => $this->thoughtProvider !== null,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Validates the configuration.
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

    /**
     * Applies options to the configuration.
     *
     * @param array $options The options to apply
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

        if (isset($options['react_mode'])) {
            $this->reactMode = (bool) $options['react_mode'];
        }

        if (isset($options['max_reasoning_steps'])) {
            $this->maxReasoningSteps = max(1, min(20, (int) $options['max_reasoning_steps']));
        }

        if (isset($options['thought_prompt'])) {
            $this->thoughtPrompt = (string) $options['thought_prompt'];
        }

        if (isset($options['require_thought'])) {
            $this->requireThought = (bool) $options['require_thought'];
        }

        if (isset($options['verbose'])) {
            $this->verbose = (bool) $options['verbose'];
        }

        if (isset($options['verbose_level'])) {
            $this->verboseLevel = max(1, min(3, (int) $options['verbose_level']));
        }

        // Thought provider configuration
        if (isset($options['thought_model'])) {
            $this->thoughtModel = (string) $options['thought_model'];
        }

        if (isset($options['thought_temperature'])) {
            $this->thoughtTemperature = max(0.0, min(2.0, (float) $options['thought_temperature']));
        }

        if (isset($options['thought_max_tokens'])) {
            $this->thoughtMaxTokens = max(1, (int) $options['thought_max_tokens']);
        }
    }
}
