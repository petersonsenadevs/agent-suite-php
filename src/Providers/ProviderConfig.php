<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Exceptions\ValidationException;
use JsonSerializable;

/**
 * Configuration for LLM providers.
 *
 * This immutable value object holds all configuration needed
 * for connecting to and interacting with LLM providers.
 */
class ProviderConfig implements JsonSerializable
{
    /** Default timeout in seconds. */
    private const DEFAULT_TIMEOUT = 30;

    /** Default max retries. */
    private const DEFAULT_MAX_RETRIES = 3;

    /** @var string The API key */
    private string $apiKey;

    /** @var string The model identifier */
    private string $model;

    /** @var string|null Custom base URL */
    private ?string $baseUrl;

    /** @var int Request timeout in seconds */
    private int $timeout;

    /** @var int Maximum number of retries */
    private int $maxRetries;

    /** @var array Default options for requests */
    private array $defaultOptions;

    /** @var array Additional headers */
    private array $headers;

    /** @var string|null Organization ID (OpenAI specific) */
    private ?string $organization;

    /** @var string|null API version (Anthropic specific) */
    private ?string $apiVersion;

    /**
     * Creates a new ProviderConfig instance.
     *
     * @param string $apiKey The API key
     * @param string $model The model identifier
     * @param string|null $baseUrl Custom base URL
     * @param int $timeout Request timeout in seconds
     * @param int $maxRetries Maximum number of retries
     * @param array $defaultOptions Default options for requests
     * @param array $headers Additional headers
     * @param string|null $organization Organization ID
     * @param string|null $apiVersion API version
     */
    public function __construct(
        string $apiKey,
        string $model,
        ?string $baseUrl = null,
        int $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        array $defaultOptions = [],
        array $headers = [],
        ?string $organization = null,
        ?string $apiVersion = null
    ) {
        if (empty($apiKey)) {
            throw ValidationException::required('apiKey');
        }

        if (empty($model)) {
            throw ValidationException::required('model');
        }

        $this->apiKey = $apiKey;
        $this->model = $model;
        $this->baseUrl = $baseUrl;
        $this->timeout = max(1, $timeout);
        $this->maxRetries = max(0, $maxRetries);
        $this->defaultOptions = $defaultOptions;
        $this->headers = $headers;
        $this->organization = $organization;
        $this->apiVersion = $apiVersion;
    }

    /**
     * Creates a config from an array.
     *
     * @param array $data The configuration data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['api_key'] ?? $data['apiKey'] ?? '',
            $data['model'] ?? '',
            $data['base_url'] ?? $data['baseUrl'] ?? null,
            $data['timeout'] ?? self::DEFAULT_TIMEOUT,
            $data['max_retries'] ?? $data['maxRetries'] ?? self::DEFAULT_MAX_RETRIES,
            $data['default_options'] ?? $data['defaultOptions'] ?? [],
            $data['headers'] ?? [],
            $data['organization'] ?? null,
            $data['api_version'] ?? $data['apiVersion'] ?? null
        );
    }

    /**
     * Creates an OpenAI-specific config.
     *
     * @param string $apiKey The API key
     * @param string $model The model (default: gpt-4)
     * @param string|null $organization Organization ID
     */
    public static function forOpenAI(
        string $apiKey,
        string $model = 'gpt-4',
        ?string $organization = null
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://api.openai.com/v1',
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            $organization,
            null
        );
    }

    /**
     * Creates an Anthropic-specific config.
     *
     * @param string $apiKey The API key
     * @param string $model The model (default: claude-3-sonnet-20240229)
     * @param string $apiVersion The API version (default: 2023-06-01)
     */
    public static function forAnthropic(
        string $apiKey,
        string $model = 'claude-3-sonnet-20240229',
        string $apiVersion = '2023-06-01'
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://api.anthropic.com/v1',
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            $apiVersion
        );
    }

    /**
     * Creates a Google-specific config.
     *
     * @param string $apiKey The API key
     * @param string $model The model (default: gemini-pro)
     */
    public static function forGoogle(
        string $apiKey,
        string $model = 'gemini-pro'
    ): self {
        // Don't set base URL - let GoogleProvider determine it based on model capabilities
        // (v1beta for models supporting systemInstruction, v1 for legacy models)
        return new self(
            $apiKey,
            $model,
            null,
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            null
        );
    }

    /**
     * Creates a Google Interactions API config.
     *
     * Uses the new unified Interactions API that supports stateful conversations,
     * built-in tools, agents, and MCP.
     *
     * @param string $apiKey The API key
     * @param string $model The model (default: gemini-2.5-flash)
     *
     * @see https://ai.google.dev/gemini-api/docs/interactions
     */
    public static function forGoogleInteractions(
        string $apiKey,
        string $model = 'gemini-2.5-flash'
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://generativelanguage.googleapis.com/v1beta',
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            null
        );
    }

    /**
     * Creates an Ollama-specific config.
     *
     * Ollama runs locally and doesn't require an API key.
     * Uses a placeholder key internally.
     *
     * @param string $model The model (default: llama3.1)
     * @param string $baseUrl The Ollama server URL (default: http://localhost:11434)
     *
     * @see https://ollama.ai/
     */
    public static function forOllama(
        string $model = 'llama3.1',
        string $baseUrl = 'http://localhost:11434'
    ): self {
        return new self(
            'ollama-local',  // Placeholder - Ollama doesn't need API key
            $model,
            $baseUrl,
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            null
        );
    }

    /**
     * Creates a Groq-specific config.
     *
     * Groq provides ultra-fast inference for open-source models.
     *
     * @param string $apiKey The Groq API key
     * @param string $model The model (default: llama-3.1-70b-versatile)
     *
     * @see https://groq.com/
     */
    public static function forGroq(
        string $apiKey,
        string $model = 'llama-3.1-70b-versatile'
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://api.groq.com/openai/v1',
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            null
        );
    }

    /**
     * Creates an OpenRouter-specific config.
     *
     * OpenRouter provides a unified API gateway with access to 400+ models
     * from 50+ providers (OpenAI, Anthropic, Google, Meta, etc.).
     *
     * @param string $apiKey The OpenRouter API key
     * @param string $model The model (e.g., 'openai/gpt-4', 'anthropic/claude-3-opus')
     *
     * @see https://openrouter.ai/
     */
    public static function forOpenRouter(
        string $apiKey,
        string $model = 'openai/gpt-4-turbo'
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://openrouter.ai/api/v1',
            self::DEFAULT_TIMEOUT,
            self::DEFAULT_MAX_RETRIES,
            [],
            [],
            null,
            null
        );
    }

    /**
     * Gets the API key.
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * Gets the model identifier.
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * Gets the base URL.
     */
    public function getBaseUrl(): ?string
    {
        return $this->baseUrl;
    }

    /**
     * Gets the timeout in seconds.
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Gets the maximum number of retries.
     */
    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    /**
     * Gets the default options.
     */
    public function getDefaultOptions(): array
    {
        return $this->defaultOptions;
    }

    /**
     * Gets a specific default option.
     *
     * @param string $key The option key
     * @param mixed $default Default value if not set
     *
     * @return mixed
     */
    public function getDefaultOption(string $key, $default = null)
    {
        return $this->defaultOptions[$key] ?? $default;
    }

    /**
     * Gets the additional headers.
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Gets the organization ID.
     */
    public function getOrganization(): ?string
    {
        return $this->organization;
    }

    /**
     * Gets the API version.
     */
    public function getApiVersion(): ?string
    {
        return $this->apiVersion;
    }

    /**
     * Creates a copy with a different model.
     *
     * @param string $model The new model
     */
    public function withModel(string $model): self
    {
        return new self(
            $this->apiKey,
            $model,
            $this->baseUrl,
            $this->timeout,
            $this->maxRetries,
            $this->defaultOptions,
            $this->headers,
            $this->organization,
            $this->apiVersion
        );
    }

    /**
     * Creates a copy with a different base URL.
     *
     * @param string|null $baseUrl The new base URL
     */
    public function withBaseUrl(?string $baseUrl): self
    {
        return new self(
            $this->apiKey,
            $this->model,
            $baseUrl,
            $this->timeout,
            $this->maxRetries,
            $this->defaultOptions,
            $this->headers,
            $this->organization,
            $this->apiVersion
        );
    }

    /**
     * Creates a copy with a different timeout.
     *
     * @param int $timeout The new timeout in seconds
     */
    public function withTimeout(int $timeout): self
    {
        return new self(
            $this->apiKey,
            $this->model,
            $this->baseUrl,
            $timeout,
            $this->maxRetries,
            $this->defaultOptions,
            $this->headers,
            $this->organization,
            $this->apiVersion
        );
    }

    /**
     * Creates a copy with additional default options.
     *
     * @param array $options The options to add
     */
    public function withDefaultOptions(array $options): self
    {
        return new self(
            $this->apiKey,
            $this->model,
            $this->baseUrl,
            $this->timeout,
            $this->maxRetries,
            array_merge($this->defaultOptions, $options),
            $this->headers,
            $this->organization,
            $this->apiVersion
        );
    }

    /**
     * Creates a copy with additional headers.
     *
     * @param array $headers The headers to add
     */
    public function withHeaders(array $headers): self
    {
        return new self(
            $this->apiKey,
            $this->model,
            $this->baseUrl,
            $this->timeout,
            $this->maxRetries,
            $this->defaultOptions,
            array_merge($this->headers, $headers),
            $this->organization,
            $this->apiVersion
        );
    }

    /**
     * Creates a copy with a specific temperature setting.
     *
     * @param float $temperature The temperature (0.0 - 2.0)
     */
    public function withTemperature(float $temperature): self
    {
        return $this->withDefaultOptions(['temperature' => $temperature]);
    }

    /**
     * Creates a copy with a specific max tokens setting.
     *
     * @param int $maxTokens Maximum tokens for response
     */
    public function withMaxTokens(int $maxTokens): self
    {
        return $this->withDefaultOptions(['max_tokens' => $maxTokens]);
    }

    /**
     * Merges options with defaults.
     *
     * @param array $options The options to merge
     */
    public function mergeOptions(array $options): array
    {
        return array_merge($this->defaultOptions, $options);
    }

    /**
     * Checks if a base URL is set.
     */
    public function hasBaseUrl(): bool
    {
        return $this->baseUrl !== null;
    }

    /**
     * Checks if an organization is set.
     */
    public function hasOrganization(): bool
    {
        return $this->organization !== null;
    }

    /**
     * Checks if an API version is set.
     */
    public function hasApiVersion(): bool
    {
        return $this->apiVersion !== null;
    }

    /**
     * Converts to array format.
     *
     * Note: API key is masked for security.
     */
    public function toArray(): array
    {
        $data = [
            'api_key' => $this->getMaskedApiKey(),
            'model' => $this->model,
            'timeout' => $this->timeout,
            'max_retries' => $this->maxRetries,
        ];

        if ($this->baseUrl !== null) {
            $data['base_url'] = $this->baseUrl;
        }

        if (!empty($this->defaultOptions)) {
            $data['default_options'] = $this->defaultOptions;
        }

        if (!empty($this->headers)) {
            $data['headers'] = $this->headers;
        }

        if ($this->organization !== null) {
            $data['organization'] = $this->organization;
        }

        if ($this->apiVersion !== null) {
            $data['api_version'] = $this->apiVersion;
        }

        return $data;
    }

    /**
     * Gets a masked version of the API key for logging.
     */
    public function getMaskedApiKey(): string
    {
        $length = strlen($this->apiKey);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        return substr($this->apiKey, 0, 4) . str_repeat('*', $length - 8) . substr($this->apiKey, -4);
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
