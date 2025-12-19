<?php

declare(strict_types=1);

namespace AgentPHP\Framework\Laravel;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Middleware\CacheMiddleware;
use AgentPHP\Middleware\LoggingMiddleware;
use AgentPHP\Middleware\RateLimitMiddleware;
use AgentPHP\Middleware\RetryMiddleware;
use AgentPHP\Providers\AnthropicProvider;
use AgentPHP\Providers\GoogleProvider;
use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Providers\ProviderFactory;
use AgentPHP\Tools\ToolRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Laravel service provider for AgentPHP.
 *
 * Registers AgentPHP services with Laravel's service container
 * and publishes configuration files.
 *
 * @package AgentPHP\Framework\Laravel
 */
class AgentServiceProvider extends ServiceProvider
{
    /**
     * Register AgentPHP services.
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/agent.php',
            'agent'
        );

        // Register the provider
        $this->app->singleton(ProviderInterface::class, function (Application $app) {
            return $this->createProvider($app);
        });

        // Register tool registry
        $this->app->singleton(ToolRegistry::class, function () {
            return new ToolRegistry();
        });

        // Register memory interface
        $this->app->singleton(MemoryInterface::class, function (Application $app) {
            return $this->createMemory($app);
        });

        // Register human loop handler
        $this->app->singleton(HumanLoopInterface::class, function (Application $app) {
            return $this->createHumanLoop($app);
        });

        // Register agent config
        $this->app->singleton(AgentConfig::class, function (Application $app) {
            return $this->createAgentConfig($app);
        });

        // Register the main Agent
        $this->app->singleton(Agent::class, function (Application $app) {
            return $this->createAgent($app);
        });

        // Register the AgentBuilder
        $this->app->bind(AgentBuilder::class, function () {
            return AgentBuilder::create();
        });

        // Alias for facade
        $this->app->alias(Agent::class, 'agent');
    }

    /**
     * Bootstrap AgentPHP services.
     *
     * @return void
     */
    public function boot(): void
    {
        // Publish configuration
        $this->publishes([
            __DIR__ . '/config/agent.php' => $this->app->configPath('agent.php'),
        ], 'agent-config');

        // Register tools from configuration
        $this->registerToolsFromConfig();
    }

    /**
     * Creates the LLM provider.
     *
     * @param Application $app The application
     *
     * @return ProviderInterface
     */
    protected function createProvider(Application $app): ProviderInterface
    {
        $config = $app['config']['agent'];
        $default = $config['default'] ?? 'openai';
        $providerConfig = $config['providers'][$default] ?? [];

        return ProviderFactory::create($default, $providerConfig);
    }

    /**
     * Creates the memory backend.
     *
     * @param Application $app The application
     *
     * @return MemoryInterface
     */
    protected function createMemory(Application $app): MemoryInterface
    {
        $config = $app['config']['agent']['memory'] ?? [];
        $driver = $config['driver'] ?? 'conversation';

        switch ($driver) {
            case 'sliding_window':
                $maxTokens = $config['max_tokens'] ?? 4000;
                return new SlidingWindowMemory($maxTokens);

            case 'conversation':
            default:
                return new ConversationMemory();
        }
    }

    /**
     * Creates the human loop handler.
     *
     * @param Application $app The application
     *
     * @return HumanLoopInterface|null
     */
    protected function createHumanLoop(Application $app): ?HumanLoopInterface
    {
        $config = $app['config']['agent']['human_loop'] ?? [];

        if (empty($config['enabled'])) {
            return null;
        }

        return ApprovalHandler::create();
    }

    /**
     * Creates the agent configuration.
     *
     * @param Application $app The application
     *
     * @return AgentConfig
     */
    protected function createAgentConfig(Application $app): AgentConfig
    {
        $config = $app['config']['agent'];

        $agentConfig = new AgentConfig();

        if (isset($config['name'])) {
            $agentConfig->setName($config['name']);
        }

        if (isset($config['system_prompt']) && !empty($config['system_prompt'])) {
            $agentConfig->setSystemPrompt($config['system_prompt']);
        }

        if (isset($config['max_iterations'])) {
            $agentConfig->setMaxIterations((int) $config['max_iterations']);
        }

        if (isset($config['temperature'])) {
            $agentConfig->setTemperature((float) $config['temperature']);
        }

        if (isset($config['max_tokens'])) {
            $agentConfig->setMaxTokens((int) $config['max_tokens']);
        }

        if (isset($config['timeout'])) {
            $agentConfig->setTimeout((int) $config['timeout']);
        }

        if (isset($config['streaming'])) {
            $agentConfig->setStreaming((bool) $config['streaming']);
        }

        return $agentConfig;
    }

    /**
     * Creates the main agent.
     *
     * @param Application $app The application
     *
     * @return Agent
     */
    protected function createAgent(Application $app): Agent
    {
        $config = $app['config']['agent'];
        $builder = AgentBuilder::create();

        // Set provider
        $builder->withCustomProvider($app->make(ProviderInterface::class));

        // Set memory
        $builder->withMemory($app->make(MemoryInterface::class));

        // Set config
        $builder->withConfig($app->make(AgentConfig::class));

        // Set human loop if enabled
        $humanLoop = $app->make(HumanLoopInterface::class);
        if ($humanLoop !== null) {
            $builder->withHumanApproval($humanLoop);
        }

        // Add logging middleware if enabled
        if (!empty($config['middleware']['logging']['enabled'])) {
            if ($app->bound(LoggerInterface::class)) {
                $level = $config['middleware']['logging']['level'] ?? 'debug';
                $builder->withLogging($app->make(LoggerInterface::class), $level);
            }
        }

        // Add retry middleware if enabled
        if (!empty($config['middleware']['retry']['enabled'])) {
            $maxRetries = $config['middleware']['retry']['max_retries'] ?? 3;
            $delay = $config['middleware']['retry']['delay'] ?? 1000;
            $multiplier = $config['middleware']['retry']['multiplier'] ?? 2.0;
            $builder->withRetry($maxRetries, $delay, $multiplier);
        }

        // Add rate limit middleware if enabled
        if (!empty($config['middleware']['rate_limit']['enabled'])) {
            $maxRequests = $config['middleware']['rate_limit']['max_requests'] ?? 60;
            $window = $config['middleware']['rate_limit']['window'] ?? 60;
            $builder->withRateLimit($maxRequests, $window);
        }

        return $builder->build();
    }

    /**
     * Registers tools from configuration.
     *
     * @return void
     */
    protected function registerToolsFromConfig(): void
    {
        $tools = $this->app['config']['agent']['tools'] ?? [];
        $registry = $this->app->make(ToolRegistry::class);

        foreach ($tools as $toolClass) {
            if (class_exists($toolClass)) {
                $tool = $this->app->make($toolClass);
                $registry->register($tool);
            }
        }
    }

    /**
     * Gets the services provided by the provider.
     *
     * @return array
     */
    public function provides(): array
    {
        return [
            Agent::class,
            AgentBuilder::class,
            AgentConfig::class,
            ProviderInterface::class,
            MemoryInterface::class,
            HumanLoopInterface::class,
            ToolRegistry::class,
            'agent',
        ];
    }
}
