<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Exceptions\ProviderException;
use GuzzleHttp\ClientInterface;

/**
 * Factory for creating LLM provider instances.
 *
 * This factory provides a convenient way to instantiate providers
 * by name with configuration arrays.
 *
 * @package AgentPHP\Providers
 */
class ProviderFactory
{
    /**
     * @var array<string, class-string<ProviderInterface>> Registered provider classes
     */
    private static array $providers = [
        'openai' => OpenAIProvider::class,
        'anthropic' => AnthropicProvider::class,
        'google' => GoogleProvider::class,
    ];

    /**
     * Creates a provider instance.
     *
     * @param string               $provider   The provider name
     * @param array                $config     Configuration array
     * @param ClientInterface|null $httpClient Optional HTTP client
     *
     * @return ProviderInterface
     *
     * @throws ProviderException If provider is unknown
     */
    public static function create(
        string $provider,
        array $config,
        ?ClientInterface $httpClient = null
    ): ProviderInterface {
        $provider = strtolower($provider);

        if (!isset(self::$providers[$provider])) {
            throw new ProviderException(
                "Unknown provider: {$provider}",
                ProviderException::CODE_PROVIDER,
                null,
                ['provider' => $provider, 'available' => array_keys(self::$providers)]
            );
        }

        $providerClass = self::$providers[$provider];
        $providerConfig = ProviderConfig::fromArray($config);

        return new $providerClass($providerConfig, $httpClient);
    }

    /**
     * Creates an OpenAI provider.
     *
     * @param string      $apiKey       The API key
     * @param string      $model        The model to use
     * @param string|null $organization Optional organization ID
     *
     * @return OpenAIProvider
     */
    public static function openai(
        string $apiKey,
        string $model = 'gpt-4',
        ?string $organization = null
    ): OpenAIProvider {
        return OpenAIProvider::create($apiKey, $model, $organization);
    }

    /**
     * Creates an Anthropic provider.
     *
     * @param string $apiKey     The API key
     * @param string $model      The model to use
     * @param string $apiVersion The API version
     *
     * @return AnthropicProvider
     */
    public static function anthropic(
        string $apiKey,
        string $model = 'claude-3-sonnet-20240229',
        string $apiVersion = '2023-06-01'
    ): AnthropicProvider {
        return AnthropicProvider::create($apiKey, $model, $apiVersion);
    }

    /**
     * Creates a Google provider.
     *
     * @param string $apiKey The API key
     * @param string $model  The model to use
     *
     * @return GoogleProvider
     */
    public static function google(
        string $apiKey,
        string $model = 'gemini-pro'
    ): GoogleProvider {
        return GoogleProvider::create($apiKey, $model);
    }

    /**
     * Creates a provider from environment variables.
     *
     * @param string $provider The provider name
     *
     * @return ProviderInterface
     *
     * @throws ProviderException If environment variables are not set
     */
    public static function fromEnvironment(string $provider): ProviderInterface
    {
        $provider = strtolower($provider);

        return match ($provider) {
            'openai' => self::openai(
                self::getEnv('OPENAI_API_KEY'),
                self::getEnv('OPENAI_MODEL', 'gpt-4'),
                self::getEnv('OPENAI_ORGANIZATION', null)
            ),
            'anthropic' => self::anthropic(
                self::getEnv('ANTHROPIC_API_KEY'),
                self::getEnv('ANTHROPIC_MODEL', 'claude-3-sonnet-20240229'),
                self::getEnv('ANTHROPIC_API_VERSION', '2023-06-01')
            ),
            'google' => self::google(
                self::getEnv('GOOGLE_API_KEY'),
                self::getEnv('GOOGLE_MODEL', 'gemini-pro')
            ),
            default => throw new ProviderException(
                "Unknown provider: {$provider}",
                ProviderException::CODE_PROVIDER
            ),
        };
    }

    /**
     * Gets an environment variable.
     *
     * @param string      $key     The environment variable name
     * @param string|null $default Default value if not set
     *
     * @return string|null
     *
     * @throws ProviderException If required and not set
     */
    private static function getEnv(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);

        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        }

        if ($value === null || $value === false) {
            if ($default === null && !str_contains($key, 'ORGANIZATION') && !str_contains($key, 'VERSION')) {
                throw new ProviderException(
                    "Environment variable {$key} is not set",
                    ProviderException::CODE_PROVIDER
                );
            }

            return $default;
        }

        return $value;
    }

    /**
     * Registers a custom provider.
     *
     * @param string                             $name          The provider name
     * @param class-string<ProviderInterface> $providerClass The provider class
     *
     * @return void
     */
    public static function register(string $name, string $providerClass): void
    {
        self::$providers[strtolower($name)] = $providerClass;
    }

    /**
     * Checks if a provider is registered.
     *
     * @param string $name The provider name
     *
     * @return bool
     */
    public static function has(string $name): bool
    {
        return isset(self::$providers[strtolower($name)]);
    }

    /**
     * Gets all registered provider names.
     *
     * @return string[]
     */
    public static function getAvailable(): array
    {
        return array_keys(self::$providers);
    }

    /**
     * Removes a registered provider.
     *
     * @param string $name The provider name
     *
     * @return void
     */
    public static function unregister(string $name): void
    {
        unset(self::$providers[strtolower($name)]);
    }

    /**
     * Resets to default providers.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$providers = [
            'openai' => OpenAIProvider::class,
            'anthropic' => AnthropicProvider::class,
            'google' => GoogleProvider::class,
        ];
    }
}
