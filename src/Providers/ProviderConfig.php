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
 *
 * @package AgentPHP\Providers
 */
class ProviderConfig implements JsonSerializable
{
    /**
     * Default timeout in seconds.
     */
    private const DEFAULT_TIMEOUT = 30;

    /**
     * Default max retries.
     */
    private const DEFAULT_MAX_RETRIES = 3;

    /**
     * @var string The API key
     */
    private string $apiKey;

    /**
     * @var string The model identifier
     */
    private string $model;

    /**
     * @var string|null Custom base URL
     */
    private ?string $baseUrl;

    /**
     * @var int Request timeout in seconds
     */
    private int $timeout;

    /**
     * @var int Maximum number of retries
     */
    private int $maxRetries;

    /**
     * @var array Default options for requests
     */
    private array $defaultOptions;

    /**
     * @var array Additional headers
     */
    private array $headers;

    /**
     * @var string|null Organization ID (OpenAI specific)
     */
    private ?string $organization;

    /**
     * @var string|null API version (Anthropic specific)
     */
    private ?string $apiVersion;

    /**
     * Creates a new ProviderConfig instance.
     *
     * @param string      $apiKey         The API key
     * @param string      $model          The model identifier
     * @param string|null $baseUrl        Custom base URL
     * @param int         $timeout        Request timeout in seconds
     * @param int         $maxRetries     Maximum number of retries
     * @param array       $defaultOptions Default options for requests
     * @param array       $headers        Additional headers
     * @param string|null $organization   Organization ID
     * @param string|null $apiVersion     API version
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
     *
     * @return self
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
     * @param string      $apiKey       The API key
     * @param string      $model        The model (default: gpt-4)
     * @param string|null $organization Organization ID
     *
     * @return self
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
     * @param string $apiKey     The API key
     * @param string $model      The model (default: claude-3-sonnet-20240229)
     * @param string $apiVersion The API version (default: 2023-06-01)
     *
     * @return self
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
     * @param string $model  The model (default: gemini-pro)
     *
     * @return self
     */
    public static function forGoogle(
        string $apiKey,
        string $model = 'gemini-pro'
    ): self {
        return new self(
            $apiKey,
            $model,
            'https://generativelanguage.googleapis.com/v1',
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
     *
     * @return string
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * Gets the model identifier.
     *
     * @return string
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * Gets the base URL.
     *
     * @return string|null
     */
    public function getBaseUrl(): ?string
    {
        return $this->baseUrl;
    }

    /**
     * Gets the timeout in seconds.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Gets the maximum number of retries.
     *
     * @return int
     */
    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    /**
     * Gets the default options.
     *
     * @return array
     */
    public function getDefaultOptions(): array
    {
        return $this->defaultOptions;
    }

    /**
     * Gets a specific default option.
     *
     * @param string $key     The option key
     * @param mixed  $default Default value if not set
     *
     * @return mixed
     */
    public function getDefaultOption(string $key, $default = null)
    {
        return $this->defaultOptions[$key] ?? $default;
    }

    /**
     * Gets the additional headers.
     *
     * @return array
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Gets the organization ID.
     *
     * @return string|null
     */
    public function getOrganization(): ?string
    {
        return $this->organization;
    }

    /**
     * Gets the API version.
     *
     * @return string|null
     */
    public function getApiVersion(): ?string
    {
        return $this->apiVersion;
    }

    /**
     * Creates a copy with a different model.
     *
     * @param string $model The new model
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     *
     * @return self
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
     * Merges options with defaults.
     *
     * @param array $options The options to merge
     *
     * @return array
     */
    public function mergeOptions(array $options): array
    {
        return array_merge($this->defaultOptions, $options);
    }

    /**
     * Checks if a base URL is set.
     *
     * @return bool
     */
    public function hasBaseUrl(): bool
    {
        return $this->baseUrl !== null;
    }

    /**
     * Checks if an organization is set.
     *
     * @return bool
     */
    public function hasOrganization(): bool
    {
        return $this->organization !== null;
    }

    /**
     * Checks if an API version is set.
     *
     * @return bool
     */
    public function hasApiVersion(): bool
    {
        return $this->apiVersion !== null;
    }

    /**
     * Converts to array format.
     *
     * Note: API key is masked for security.
     *
     * @return array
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
     *
     * @return string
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
     * @inheritDoc
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
