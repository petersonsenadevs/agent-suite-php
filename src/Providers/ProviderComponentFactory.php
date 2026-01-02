<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\Streaming\StreamParserInterface;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Formatting\Messages\AnthropicMessageFormatter;
use AgentPHP\Formatting\Messages\GoogleMessageFormatter;
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;
use AgentPHP\Formatting\Response\AnthropicResponseParser;
use AgentPHP\Formatting\Response\GoogleResponseParser;
use AgentPHP\Formatting\Response\OpenAIResponseParser;
use AgentPHP\Formatting\Tools\AnthropicToolFormatter;
use AgentPHP\Formatting\Tools\GoogleToolFormatter;
use AgentPHP\Formatting\Tools\OpenAIToolFormatter;
use AgentPHP\Streaming\Parsers\AnthropicStreamParser;
use AgentPHP\Streaming\Parsers\GoogleStreamParser;
use AgentPHP\Streaming\Parsers\OpenAIStreamParser;

/**
 * Factory for creating provider-specific components.
 *
 * This factory encapsulates the creation of formatting and parsing
 * components for each supported provider, following the Factory Pattern.
 *
 * The factory supports dependency injection by allowing pre-built
 * components to be cached and reused.
 */
class ProviderComponentFactory
{
    /** @var array<string, MessageFormatterInterface> Cached message formatters */
    private static array $messageFormatters = [];

    /** @var array<string, ToolFormatterInterface> Cached tool formatters */
    private static array $toolFormatters = [];

    /** @var array<string, ResponseParserInterface> Cached response parsers */
    private static array $responseParsers = [];

    /** @var array<string, StreamParserInterface> Cached stream parsers */
    private static array $streamParsers = [];

    /**
     * Creates a message formatter for the given provider.
     *
     * @param string $provider Provider name (openai, anthropic, google)
     * @param array $options Optional configuration options
     *
     * @throws ProviderException If provider is unknown
     *
     * @return MessageFormatterInterface The message formatter
     */
    public static function createMessageFormatter(
        string $provider,
        array $options = []
    ): MessageFormatterInterface {
        $provider = strtolower($provider);
        $fresh = $options['fresh'] ?? false;

        // Check cache first (skip if fresh is requested)
        if (!$fresh && isset(self::$messageFormatters[$provider])) {
            return self::$messageFormatters[$provider];
        }

        $formatter = match ($provider) {
            'openai', 'ollama', 'groq', 'openrouter' => new OpenAIMessageFormatter(),
            'anthropic' => new AnthropicMessageFormatter(),
            'google', 'gemini' => new GoogleMessageFormatter(
                $options['supportsSystemInstruction'] ?? true
            ),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };

        // Only cache if not requesting fresh (avoid polluting cache with model-specific formatters)
        if (!$fresh) {
            self::$messageFormatters[$provider] = $formatter;
        }

        return $formatter;
    }

    /**
     * Creates a tool formatter for the given provider.
     *
     * @param string $provider Provider name
     * @param array $options Optional configuration options
     *
     * @throws ProviderException If provider is unknown
     *
     * @return ToolFormatterInterface The tool formatter
     */
    public static function createToolFormatter(
        string $provider,
        array $options = []
    ): ToolFormatterInterface {
        $provider = strtolower($provider);

        // Check cache first
        if (!($options['fresh'] ?? false) && isset(self::$toolFormatters[$provider])) {
            return self::$toolFormatters[$provider];
        }

        $formatter = match ($provider) {
            'openai', 'ollama', 'groq', 'openrouter' => new OpenAIToolFormatter(),
            'anthropic' => new AnthropicToolFormatter(),
            'google', 'gemini' => new GoogleToolFormatter(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };

        self::$toolFormatters[$provider] = $formatter;

        return $formatter;
    }

    /**
     * Creates a response parser for the given provider.
     *
     * @param string $provider Provider name
     * @param array $options Optional configuration options
     *
     * @throws ProviderException If provider is unknown
     *
     * @return ResponseParserInterface The response parser
     */
    public static function createResponseParser(
        string $provider,
        array $options = []
    ): ResponseParserInterface {
        $provider = strtolower($provider);

        // Check cache first
        if (!($options['fresh'] ?? false) && isset(self::$responseParsers[$provider])) {
            return self::$responseParsers[$provider];
        }

        // Get the tool formatter for the parser
        $toolFormatter = $options['toolFormatter']
            ?? self::createToolFormatter($provider, $options);

        $parser = match ($provider) {
            'openai', 'ollama', 'groq', 'openrouter' => new OpenAIResponseParser(
                $toolFormatter instanceof OpenAIToolFormatter ? $toolFormatter : null
            ),
            'anthropic' => new AnthropicResponseParser(
                $toolFormatter instanceof AnthropicToolFormatter ? $toolFormatter : null
            ),
            'google', 'gemini' => new GoogleResponseParser(
                $toolFormatter instanceof GoogleToolFormatter ? $toolFormatter : null
            ),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };

        self::$responseParsers[$provider] = $parser;

        return $parser;
    }

    /**
     * Creates a stream parser for the given provider.
     *
     * @param string $provider Provider name
     * @param array $options Optional configuration options
     *
     * @throws ProviderException If provider is unknown
     *
     * @return StreamParserInterface The stream parser
     */
    public static function createStreamParser(
        string $provider,
        array $options = []
    ): StreamParserInterface {
        $provider = strtolower($provider);

        // Check cache first
        if (!($options['fresh'] ?? false) && isset(self::$streamParsers[$provider])) {
            return self::$streamParsers[$provider];
        }

        $parser = match ($provider) {
            'openai', 'ollama', 'groq', 'openrouter' => new OpenAIStreamParser(),
            'anthropic' => new AnthropicStreamParser(),
            'google', 'gemini' => new GoogleStreamParser(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };

        self::$streamParsers[$provider] = $parser;

        return $parser;
    }

    /**
     * Creates all components for a provider.
     *
     * @param string $provider Provider name
     * @param array $options Optional configuration options
     *
     * @throws ProviderException If provider is unknown
     *
     * @return array{
     *     messageFormatter: MessageFormatterInterface,
     *     toolFormatter: ToolFormatterInterface,
     *     responseParser: ResponseParserInterface,
     *     streamParser: StreamParserInterface
     * } All components for the provider
     */
    public static function createAll(string $provider, array $options = []): array
    {
        $toolFormatter = self::createToolFormatter($provider, $options);

        // Pass the tool formatter to parsers that need it
        $parserOptions = array_merge($options, ['toolFormatter' => $toolFormatter]);

        return [
            'messageFormatter' => self::createMessageFormatter($provider, $options),
            'toolFormatter' => $toolFormatter,
            'responseParser' => self::createResponseParser($provider, $parserOptions),
            'streamParser' => self::createStreamParser($provider, $options),
        ];
    }

    /**
     * Clears all cached components.
     *
     * Useful for testing or when component configuration changes.
     */
    public static function clearCache(): void
    {
        self::$messageFormatters = [];
        self::$toolFormatters = [];
        self::$responseParsers = [];
        self::$streamParsers = [];
    }

    /**
     * Gets the list of supported provider names.
     *
     * @return array<string> List of provider names
     */
    public static function getSupportedProviders(): array
    {
        return ['openai', 'anthropic', 'google', 'gemini', 'ollama', 'groq', 'openrouter'];
    }

    /**
     * Checks if a provider is supported.
     *
     * @param string $provider Provider name to check
     *
     * @return bool True if supported
     */
    public static function isSupported(string $provider): bool
    {
        return in_array(strtolower($provider), self::getSupportedProviders(), true);
    }
}
