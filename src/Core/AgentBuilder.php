<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ValidationException;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Middleware\CacheMiddleware;
use AgentPHP\Middleware\LoggingMiddleware;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Middleware\RateLimitMiddleware;
use AgentPHP\Middleware\RetryMiddleware;
use AgentPHP\Middleware\TimeoutMiddleware;
use AgentPHP\Providers\AnthropicProvider;
use AgentPHP\Providers\GoogleInteractionsProvider;
use AgentPHP\Providers\GoogleProvider;
use AgentPHP\Providers\GroqProvider;
use AgentPHP\Providers\OllamaProvider;
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\OpenRouterProvider;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Providers\ProviderFactory;
use AgentPHP\Tools\ToolRegistry;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Fluent builder for creating Agent instances.
 *
 * Provides an intuitive API for configuring all aspects of an agent
 * including provider, tools, middleware, memory, and more.
 */
class AgentBuilder
{
    /** @var ProviderInterface|null The provider */
    private ?ProviderInterface $provider = null;

    /** @var ToolInterface[] Tools to register */
    private array $tools = [];

    /** @var MiddlewareInterface[] Middlewares to add */
    private array $middlewares = [];

    /** @var MemoryInterface|null The memory backend */
    private ?MemoryInterface $memory = null;

    /** @var HumanLoopInterface|null The human loop handler */
    private ?HumanLoopInterface $humanLoop = null;

    /** @var AgentConfig The configuration */
    private AgentConfig $config;

    /** @var string|null Dashboard URL for tracing */
    private ?string $dashboardUrl = null;

    /** @var string|null Dashboard API key */
    private ?string $dashboardApiKey = null;

    /** @var array Dashboard options (project, environment, version, tags, description) */
    private array $dashboardOptions = [];

    /**
     * Creates a new AgentBuilder instance.
     */
    public function __construct()
    {
        $this->config = new AgentConfig();
    }

    /**
     * Creates a new builder instance.
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * Sets the provider using a provider name and config.
     *
     * @param string $provider The provider name (openai, anthropic, google)
     * @param array $config The provider configuration
     */
    public function withProvider(string $provider, array $config): self
    {
        $this->provider = ProviderFactory::create($provider, $config);

        return $this;
    }

    /**
     * Sets an OpenAI provider.
     *
     * @param string $apiKey The API key
     * @param string $model The model name
     * @param string|null $baseUrl Optional base URL
     */
    public function withOpenAI(
        string $apiKey,
        string $model = 'gpt-4',
        ?string $baseUrl = null
    ): self {
        $config = ProviderConfig::forOpenAI($apiKey, $model);

        if ($baseUrl !== null) {
            $config = $config->withBaseUrl($baseUrl);
        }

        $this->provider = new OpenAIProvider($config);

        return $this;
    }

    /**
     * Sets an Anthropic provider.
     *
     * @param string $apiKey The API key
     * @param string $model The model name
     * @param string|null $baseUrl Optional base URL
     */
    public function withAnthropic(
        string $apiKey,
        string $model = 'claude-3-sonnet-20240229',
        ?string $baseUrl = null
    ): self {
        $config = ProviderConfig::forAnthropic($apiKey, $model);

        if ($baseUrl !== null) {
            $config = $config->withBaseUrl($baseUrl);
        }

        $this->provider = new AnthropicProvider($config);

        return $this;
    }

    /**
     * Sets a Google provider.
     *
     * @param string $apiKey The API key
     * @param string $model The model name
     * @param string|null $baseUrl Optional base URL
     */
    public function withGoogle(
        string $apiKey,
        string $model = 'gemini-pro',
        ?string $baseUrl = null
    ): self {
        $config = ProviderConfig::forGoogle($apiKey, $model);

        if ($baseUrl !== null) {
            $config = $config->withBaseUrl($baseUrl);
        }

        $this->provider = new GoogleProvider($config);

        return $this;
    }

    /**
     * Sets a Google Gemini provider using the new Interactions API.
     *
     * Uses the unified Interactions API that supports:
     * - Stateful conversations
     * - Built-in tools (Google Search, Code Execution, URL Context)
     * - Agents (Deep Research)
     * - MCP (Model Context Protocol)
     *
     * @param string $apiKey The API key
     * @param string $model The model (default: gemini-2.5-flash)
     *
     * @see https://ai.google.dev/gemini-api/docs/interactions
     */
    public function withGoogleInteractions(
        string $apiKey,
        string $model = 'gemini-2.5-flash'
    ): self {
        $config = ProviderConfig::forGoogleInteractions($apiKey, $model);
        $this->provider = new GoogleInteractionsProvider($config);

        return $this;
    }

    /**
     * Sets an Ollama provider for local LLM inference.
     *
     * Ollama allows running models locally without API keys.
     * Supports Llama, Mistral, CodeLlama, and other models.
     *
     * @param string $model The model name (e.g., 'llama3.1', 'mistral', 'codellama')
     * @param string $baseUrl The Ollama server URL (default: http://localhost:11434)
     *
     * @see https://ollama.ai/
     *
     * @example
     * // Basic usage with default model
     * $agent = AgentBuilder::create()
     *     ->withOllama()
     *     ->build();
     *
     * // With specific model
     * $agent = AgentBuilder::create()
     *     ->withOllama('codellama', 'http://localhost:11434')
     *     ->build();
     */
    public function withOllama(
        string $model = 'llama3.1',
        string $baseUrl = 'http://localhost:11434'
    ): self {
        $this->provider = OllamaProvider::create($model, $baseUrl);

        return $this;
    }

    /**
     * Sets a Groq provider for ultra-fast LLM inference.
     *
     * Groq provides extremely fast inference using custom LPU hardware.
     * Supports Llama 3.1, Mixtral, Gemma, and other open-source models.
     *
     * @param string $apiKey The Groq API key
     * @param string $model The model name (default: llama-3.1-70b-versatile)
     *
     * @see https://groq.com/
     * @see https://console.groq.com/docs/models
     *
     * @example
     * // Basic usage
     * $agent = AgentBuilder::create()
     *     ->withGroq($apiKey)
     *     ->build();
     *
     * // With specific model
     * $agent = AgentBuilder::create()
     *     ->withGroq($apiKey, 'llama-3.1-8b-instant')
     *     ->build();
     *
     * // With Mixtral for longer context
     * $agent = AgentBuilder::create()
     *     ->withGroq($apiKey, 'mixtral-8x7b-32768')
     *     ->build();
     */
    public function withGroq(
        string $apiKey,
        string $model = 'llama-3.1-70b-versatile'
    ): self {
        $this->provider = GroqProvider::create($apiKey, $model);

        return $this;
    }

    /**
     * Sets an OpenRouter provider for accessing 400+ models from 50+ providers.
     *
     * OpenRouter provides a unified API gateway that normalizes requests
     * across multiple LLM providers (OpenAI, Anthropic, Google, Meta, etc.)
     * with features like automatic fallback, smart routing, and consistent API format.
     *
     * @param string $apiKey The OpenRouter API key
     * @param string $model The model ID (e.g., 'openai/gpt-4-turbo', 'anthropic/claude-3-opus')
     * @param string|null $baseUrl Optional custom base URL
     *
     * @see https://openrouter.ai/
     * @see https://openrouter.ai/docs/models
     *
     * @example
     * // Basic usage with OpenAI GPT-4 Turbo
     * $agent = AgentBuilder::create()
     *     ->withOpenRouter($apiKey)
     *     ->build();
     *
     * // With Anthropic Claude 3 Opus
     * $agent = AgentBuilder::create()
     *     ->withOpenRouter($apiKey, 'anthropic/claude-3-opus')
     *     ->build();
     *
     * // With custom base URL
     * $agent = AgentBuilder::create()
     *     ->withOpenRouter($apiKey, 'openai/gpt-4', 'https://custom.openrouter.ai/api/v1')
     *     ->build();
     */
    public function withOpenRouter(
        string $apiKey,
        string $model = 'openai/gpt-4-turbo',
        ?string $baseUrl = null
    ): self {
        $config = ProviderConfig::forOpenRouter($apiKey, $model);

        if ($baseUrl !== null) {
            $config = $config->withBaseUrl($baseUrl);
        }

        $this->provider = new OpenRouterProvider($config);

        return $this;
    }

    /**
     * Sets a custom provider instance.
     *
     * @param ProviderInterface $provider The provider
     */
    public function withCustomProvider(ProviderInterface $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    /**
     * Adds a tool.
     *
     * @param ToolInterface $tool The tool
     */
    public function withTool(ToolInterface $tool): self
    {
        $this->tools[] = $tool;

        return $this;
    }

    /**
     * Adds multiple tools.
     *
     * @param ToolInterface[] $tools The tools
     */
    public function withTools(array $tools): self
    {
        foreach ($tools as $tool) {
            $this->withTool($tool);
        }

        return $this;
    }

    /**
     * Adds a middleware.
     *
     * @param MiddlewareInterface $middleware The middleware
     */
    public function withMiddleware(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;

        return $this;
    }

    /**
     * Adds multiple middlewares.
     *
     * @param MiddlewareInterface[] $middlewares The middlewares
     */
    public function withMiddlewares(array $middlewares): self
    {
        foreach ($middlewares as $middleware) {
            $this->withMiddleware($middleware);
        }

        return $this;
    }

    /**
     * Adds logging middleware.
     *
     * @param LoggerInterface $logger The logger
     * @param string $level The log level
     */
    public function withLogging(LoggerInterface $logger, string $level = 'debug'): self
    {
        $this->middlewares[] = new LoggingMiddleware($logger, $level);

        return $this;
    }

    /**
     * Adds retry middleware.
     *
     * @param int $maxRetries Maximum retry attempts
     * @param int $delayMs Initial delay in milliseconds
     * @param float $multiplier Backoff multiplier
     */
    public function withRetry(
        int $maxRetries = 3,
        int $delayMs = 1000,
        float $multiplier = 2.0
    ): self {
        $this->middlewares[] = new RetryMiddleware($maxRetries, $delayMs, $multiplier);

        return $this;
    }

    /**
     * Adds rate limit middleware.
     *
     * @param int $maxRequests Maximum requests per window
     * @param int $windowSecs Window size in seconds
     * @param bool $waitOnLimit Whether to wait when rate limited
     */
    public function withRateLimit(
        int $maxRequests,
        int $windowSecs,
        bool $waitOnLimit = false
    ): self {
        $this->middlewares[] = new RateLimitMiddleware($maxRequests, $windowSecs, $waitOnLimit);

        return $this;
    }

    /**
     * Adds cache middleware.
     *
     * @param CacheInterface|null $cache The PSR-16 cache backend
     * @param int $ttl Cache TTL in seconds
     */
    public function withCache(?CacheInterface $cache = null, int $ttl = 3600): self
    {
        $this->middlewares[] = new CacheMiddleware($cache, $ttl);

        return $this;
    }

    /**
     * Adds timeout middleware.
     *
     * @param int $timeoutSecs Timeout in seconds
     */
    public function withTimeout(int $timeoutSecs): self
    {
        $this->middlewares[] = new TimeoutMiddleware($timeoutSecs);

        return $this;
    }

    /**
     * Sets the memory backend.
     *
     * @param MemoryInterface $memory The memory backend
     */
    public function withMemory(MemoryInterface $memory): self
    {
        $this->memory = $memory;

        return $this;
    }

    /**
     * Sets conversation memory.
     */
    public function withConversationMemory(): self
    {
        $this->memory = new ConversationMemory();

        return $this;
    }

    /**
     * Sets sliding window memory.
     *
     * @param int $maxTokens Maximum tokens to keep
     */
    public function withSlidingWindowMemory(int $maxTokens = 4000): self
    {
        $this->memory = new SlidingWindowMemory($maxTokens);
        $this->config->setMaxContextTokens($maxTokens);

        return $this;
    }

    /**
     * Sets the human-in-the-loop handler.
     *
     * @param HumanLoopInterface $handler The handler
     */
    public function withHumanApproval(HumanLoopInterface $handler): self
    {
        $this->humanLoop = $handler;

        return $this;
    }

    /**
     * Sets auto-approval for all tools.
     */
    public function withAutoApproval(): self
    {
        $this->humanLoop = ApprovalHandler::autoApprove();

        return $this;
    }

    /**
     * Sets the system prompt.
     *
     * @param string $prompt The system prompt
     */
    public function withSystemPrompt(string $prompt): self
    {
        $this->config->setSystemPrompt($prompt);

        return $this;
    }

    /**
     * Sets the agent name.
     *
     * @param string $name The agent name
     */
    public function withName(string $name): self
    {
        $this->config->setName($name);

        return $this;
    }

    /**
     * Sets the temperature.
     *
     * @param float $temperature The temperature (0.0 - 2.0)
     */
    public function withTemperature(float $temperature): self
    {
        $this->config->setTemperature($temperature);

        return $this;
    }

    /**
     * Sets the max tokens.
     *
     * @param int $maxTokens Maximum tokens for response
     */
    public function withMaxTokens(int $maxTokens): self
    {
        $this->config->setMaxTokens($maxTokens);

        return $this;
    }

    /**
     * Sets the maximum iterations for tool loops.
     *
     * @param int $max Maximum iterations
     */
    public function withMaxIterations(int $max): self
    {
        $this->config->setMaxIterations($max);

        return $this;
    }

    /**
     * Enables streaming mode.
     *
     * @param bool $enabled Whether to enable
     */
    public function withStreaming(bool $enabled = true): self
    {
        $this->config->setStreaming($enabled);

        return $this;
    }

    /**
     * Disables tool argument validation.
     */
    public function withoutToolValidation(): self
    {
        $this->config->setValidateToolArguments(false);

        return $this;
    }

    /**
     * Skips human approval requirements.
     */
    public function skipApproval(): self
    {
        $this->config->setSkipApproval(true);

        return $this;
    }

    /**
     * Disables auto tool execution.
     */
    public function withoutAutoToolExecution(): self
    {
        $this->config->setAutoExecuteTools(false);

        return $this;
    }

    /**
     * Sets throw on error.
     *
     * @param bool $throw Whether to throw
     */
    public function throwOnError(bool $throw = true): self
    {
        $this->config->setThrowOnError($throw);

        return $this;
    }

    /**
     * Enables ReAct (Reasoning + Acting) mode.
     *
     * In ReAct mode, the agent follows a thought -> action -> observation
     * loop, allowing it to reason about what tools to use and when.
     *
     * @param bool $enabled Whether to enable ReAct mode
     */
    public function withReActMode(bool $enabled = true): self
    {
        $this->config->setReActMode($enabled);

        return $this;
    }

    /**
     * Sets the maximum reasoning steps for ReAct mode.
     *
     * This limits how many thought-action-observation cycles the agent
     * can perform before providing a final answer.
     *
     * @param int $steps Maximum steps (1-20)
     */
    public function withMaxReasoningSteps(int $steps): self
    {
        $this->config->setMaxReasoningSteps($steps);

        return $this;
    }

    /**
     * Sets a custom thought prompt for ReAct mode.
     *
     * This prompt is injected into the system prompt to guide the
     * agent's reasoning process.
     *
     * @param string $prompt The thought prompt
     */
    public function withThoughtPrompt(string $prompt): self
    {
        $this->config->setThoughtPrompt($prompt);

        return $this;
    }

    /**
     * Requires explicit thought step before actions.
     *
     * When enabled, the agent must explain its reasoning before
     * deciding which tools to use.
     *
     * @param bool $require Whether to require thought
     */
    public function withRequiredThought(bool $require = true): self
    {
        $this->config->setRequireThought($require);

        return $this;
    }

    /**
     * Enables verbose/debug mode.
     *
     * When enabled, the agent will output detailed debug information
     * including API calls, tool executions, and timing.
     *
     * @param bool $enabled Whether to enable verbose mode
     * @param int $level Verbosity level (1=minimal, 2=normal, 3=detailed)
     */
    public function withVerbose(bool $enabled = true, int $level = 2): self
    {
        $this->config->setVerbose($enabled);
        $this->config->setVerboseLevel($level);

        return $this;
    }

    /**
     * Enables debug mode (alias for withVerbose with detailed level).
     *
     * @param bool $enabled Whether to enable debug mode
     */
    public function withDebugMode(bool $enabled = true): self
    {
        return $this->withVerbose($enabled, 3);
    }

    /**
     * Enables distributed tracing with optional dashboard integration.
     *
     * When enabled, the agent will emit trace spans for all operations
     * including chat requests, tool executions, and ReAct steps.
     *
     * If dashboard URL and API key are provided, the agent will automatically:
     * 1. Register with the dashboard on build()
     * 2. Send all traces to the dashboard
     *
     * @param string|null $dashboardUrl Dashboard URL (e.g., 'http://localhost:4000')
     * @param string|null $apiKey Dashboard API key (e.g., 'aphp_sk_...')
     * @param array $options Additional options:
     *   - project: (string) Project name
     *   - environment: (string) Environment (development, staging, production)
     *   - version: (string) Agent version
     *   - tags: (array) Tags for the agent
     *   - description: (string) Agent description
     *
     * @throws ValidationException If dashboard URL is provided without API key
     *
     * @example
     * // Simple tracing (local only)
     * $agent = AgentBuilder::create()
     *     ->withOpenAI($apiKey)
     *     ->withTracing()
     *     ->build();
     *
     * @example
     * // With dashboard integration
     * $agent = AgentBuilder::create()
     *     ->withOpenAI($apiKey)
     *     ->withTracing(
     *         'http://localhost:4000',
     *         'aphp_sk_your_api_key',
     *         [
     *             'project' => 'my-project',
     *             'environment' => 'production',
     *             'version' => '1.0.0',
     *         ]
     *     )
     *     ->build();
     */
    public function withTracing(
        ?string $dashboardUrl = null,
        ?string $apiKey = null,
        array $options = []
    ): self {
        $this->config->setTracing(true);

        if ($dashboardUrl !== null) {
            if ($apiKey === null) {
                throw ValidationException::withErrors([
                    'Dashboard API key is required when dashboard URL is provided',
                ]);
            }

            $this->dashboardUrl = rtrim($dashboardUrl, '/');
            $this->dashboardApiKey = $apiKey;
            $this->dashboardOptions = $options;
        }

        return $this;
    }

    // =========================================================================
    // Thought Provider Configuration (for ReAct mode)
    // =========================================================================

    /**
     * Sets a dedicated provider for the thought/reasoning phase.
     *
     * In ReAct mode, you can use a different provider (or model) for
     * the reasoning/thinking phase compared to the action phase.
     * This allows cost optimization (cheaper model for thinking)
     * or using different models for different purposes.
     *
     * @param ProviderInterface $provider The provider for thought phase
     *
     * @example
     * // Use Claude for thinking, GPT-4 for actions
     * $agent = AgentBuilder::create()
     *     ->withOpenAI($apiKey, 'gpt-4')
     *     ->withThoughtProvider(new AnthropicProvider($claudeConfig))
     *     ->withReActMode(true)
     *     ->build();
     */
    public function withThoughtProvider(ProviderInterface $provider): self
    {
        $this->config->setThoughtProvider($provider);

        return $this;
    }

    /**
     * Sets the model to use for thought phase (same provider).
     *
     * When you want to use the same provider but a different model
     * for the thinking phase. This is useful for cost optimization
     * (e.g., use gpt-4o-mini for thinking, gpt-4 for actions).
     *
     * @param string $model The model name
     * @param float|null $temperature Optional temperature for thought phase
     * @param int|null $maxTokens Optional max tokens for thought phase
     *
     * @example
     * $agent = AgentBuilder::create()
     *     ->withOpenAI($apiKey, 'gpt-4')           // Main model for actions
     *     ->withThoughtModel('gpt-4o-mini', 0.7)  // Cheaper model for thinking
     *     ->withReActMode(true)
     *     ->build();
     */
    public function withThoughtModel(
        string $model,
        ?float $temperature = null,
        ?int $maxTokens = null
    ): self {
        $this->config->setThoughtModel($model);

        if ($temperature !== null) {
            $this->config->setThoughtTemperature($temperature);
        }

        if ($maxTokens !== null) {
            $this->config->setThoughtMaxTokens($maxTokens);
        }

        return $this;
    }

    /**
     * Sets the temperature for thought phase.
     *
     * @param float $temperature The temperature (0.0 - 2.0)
     */
    public function withThoughtTemperature(float $temperature): self
    {
        $this->config->setThoughtTemperature($temperature);

        return $this;
    }

    /**
     * Sets the max tokens for thought phase.
     *
     * @param int $maxTokens Maximum tokens for thought responses
     */
    public function withThoughtMaxTokens(int $maxTokens): self
    {
        $this->config->setThoughtMaxTokens($maxTokens);

        return $this;
    }

    /**
     * Convenience method to set up OpenAI for thought phase.
     *
     * @param string $apiKey The API key
     * @param string $model The model name (default: gpt-4o-mini for cost efficiency)
     * @param float|null $temperature Optional temperature
     *
     * @example
     * $agent = AgentBuilder::create()
     *     ->withAnthropic($anthropicKey, 'claude-3-opus')  // Main: Claude for actions
     *     ->withThoughtOpenAI($openaiKey, 'gpt-4o-mini')   // Think: GPT-4o-mini
     *     ->withReActMode(true)
     *     ->build();
     */
    public function withThoughtOpenAI(
        string $apiKey,
        string $model = 'gpt-4o-mini',
        ?float $temperature = null
    ): self {
        $config = ProviderConfig::forOpenAI($apiKey, $model);

        if ($temperature !== null) {
            $config = $config->withTemperature($temperature);
        }

        $provider = new OpenAIProvider($config);
        $this->config->setThoughtProvider($provider);

        return $this;
    }

    /**
     * Convenience method to set up Anthropic for thought phase.
     *
     * @param string $apiKey The API key
     * @param string $model The model name (default: claude-3-haiku for cost efficiency)
     * @param float|null $temperature Optional temperature
     *
     * @example
     * $agent = AgentBuilder::create()
     *     ->withOpenAI($openaiKey, 'gpt-4')                     // Main: GPT-4 for actions
     *     ->withThoughtAnthropic($anthropicKey, 'claude-3-haiku') // Think: Claude Haiku
     *     ->withReActMode(true)
     *     ->build();
     */
    public function withThoughtAnthropic(
        string $apiKey,
        string $model = 'claude-3-haiku-20240307',
        ?float $temperature = null
    ): self {
        $config = ProviderConfig::forAnthropic($apiKey, $model);

        if ($temperature !== null) {
            $config = $config->withTemperature($temperature);
        }

        $provider = new AnthropicProvider($config);
        $this->config->setThoughtProvider($provider);

        return $this;
    }

    /**
     * Convenience method to set up Google for thought phase.
     *
     * @param string $apiKey The API key
     * @param string $model The model name (default: gemini-1.5-flash for speed)
     * @param float|null $temperature Optional temperature
     */
    public function withThoughtGoogle(
        string $apiKey,
        string $model = 'gemini-1.5-flash',
        ?float $temperature = null
    ): self {
        $config = ProviderConfig::forGoogle($apiKey, $model);

        if ($temperature !== null) {
            $config = $config->withTemperature($temperature);
        }

        $provider = new GoogleProvider($config);
        $this->config->setThoughtProvider($provider);

        return $this;
    }

    /**
     * Convenience method to set up OpenRouter for thought phase.
     *
     * OpenRouter provides access to 400+ models from 50+ providers,
     * making it an excellent choice for cost-effective thinking phases.
     *
     * @param string $apiKey The OpenRouter API key
     * @param string $model The model ID (default: openai/gpt-4o-mini for cost efficiency)
     * @param float|null $temperature Optional temperature
     *
     * @example
     * $agent = AgentBuilder::create()
     *     ->withAnthropic($anthropicKey, 'claude-3-opus')           // Main: Claude for actions
     *     ->withThoughtOpenRouter($openrouterKey, 'openai/gpt-4o-mini') // Think: Fast & cheap
     *     ->withReActMode(true)
     *     ->build();
     */
    public function withThoughtOpenRouter(
        string $apiKey,
        string $model = 'openai/gpt-4o-mini',
        ?float $temperature = null
    ): self {
        $config = ProviderConfig::forOpenRouter($apiKey, $model);

        if ($temperature !== null) {
            $config = $config->withTemperature($temperature);
        }

        $provider = new OpenRouterProvider($config);
        $this->config->setThoughtProvider($provider);

        return $this;
    }

    /**
     * Adds a provider option.
     *
     * @param string $key The option key
     * @param mixed $value The option value
     */
    public function withOption(string $key, $value): self
    {
        $this->config->addProviderOption($key, $value);

        return $this;
    }

    /**
     * Sets multiple provider options.
     *
     * @param array $options The options
     */
    public function withOptions(array $options): self
    {
        foreach ($options as $key => $value) {
            $this->withOption($key, $value);
        }

        return $this;
    }

    /**
     * Adds metadata.
     *
     * @param string $key The key
     * @param mixed $value The value
     */
    public function withMetadata(string $key, $value): self
    {
        $this->config->addMetadata($key, $value);

        return $this;
    }

    /**
     * Sets the configuration.
     *
     * @param AgentConfig $config The configuration
     */
    public function withConfig(AgentConfig $config): self
    {
        $this->config = $config;

        return $this;
    }

    /**
     * Builds the agent.
     *
     * @throws ValidationException If configuration is invalid
     */
    public function build(): Agent
    {
        $this->validate();

        // Build tool registry
        $toolRegistry = new ToolRegistry();
        foreach ($this->tools as $tool) {
            $toolRegistry->register($tool);
        }

        // Build pipeline
        $pipeline = new Pipeline($this->middlewares);

        // Build memory
        $memory = $this->memory ?? new ConversationMemory();

        $agent = new Agent(
            $this->provider,
            $toolRegistry,
            $memory,
            $pipeline,
            $this->config,
            $this->humanLoop
        );

        // If dashboard is configured, register agent and setup tracing
        if ($this->dashboardUrl !== null && $this->dashboardApiKey !== null) {
            $dashboard = new \AgentPHP\Tracing\DashboardClient(
                $this->dashboardUrl,
                $this->dashboardApiKey,
                $this->dashboardOptions
            );
            $dashboard->registerAndTrace($agent);
        }

        return $agent;
    }

    /**
     * Gets the current configuration.
     */
    public function getConfig(): AgentConfig
    {
        return $this->config;
    }

    /**
     * Gets the tools.
     *
     * @return ToolInterface[]
     */
    public function getTools(): array
    {
        return $this->tools;
    }

    /**
     * Gets the middlewares.
     *
     * @return MiddlewareInterface[]
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * Creates a clone of this builder.
     */
    public function copy(): self
    {
        $copy = new self();
        $copy->provider = $this->provider;
        $copy->tools = $this->tools;
        $copy->middlewares = $this->middlewares;
        $copy->memory = $this->memory;
        $copy->humanLoop = $this->humanLoop;
        $copy->config = clone $this->config;

        return $copy;
    }

    /**
     * Validates the builder state.
     *
     * @throws ValidationException If invalid
     */
    private function validate(): void
    {
        $errors = [];

        if ($this->provider === null) {
            $errors[] = 'Provider is required. Use withOpenAI(), withAnthropic(), withGoogle(), withOpenRouter(), withGroq(), or withProvider()';
        }

        if (!empty($errors)) {
            throw ValidationException::withErrors($errors);
        }

        $this->config->validate();
    }
}
