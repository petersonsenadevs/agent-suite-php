<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Framework\Laravel;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Framework\Laravel\AgentServiceProvider;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Tools\ToolRegistry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Framework\Laravel\AgentServiceProvider
 */
class AgentServiceProviderTest extends TestCase
{
    private MockApplication $app;

    protected function setUp(): void
    {
        $this->app = new MockApplication();
    }

    public function testRegister(): void
    {
        $provider = new AgentServiceProvider($this->app);

        $provider->register();

        // Check that services are registered
        $this->assertTrue($this->app->hasSingleton(Agent::class));
        $this->assertTrue($this->app->hasSingleton(ProviderInterface::class));
        $this->assertTrue($this->app->hasSingleton(MemoryInterface::class));
        $this->assertTrue($this->app->hasSingleton(ToolRegistry::class));
        $this->assertTrue($this->app->hasSingleton(AgentConfig::class));
        $this->assertTrue($this->app->hasBinding(AgentBuilder::class));
        $this->assertTrue($this->app->hasAlias('agent'));
    }

    public function testProvides(): void
    {
        $provider = new AgentServiceProvider($this->app);

        $provides = $provider->provides();

        $this->assertContains(Agent::class, $provides);
        $this->assertContains(AgentBuilder::class, $provides);
        $this->assertContains(AgentConfig::class, $provides);
        $this->assertContains(ProviderInterface::class, $provides);
        $this->assertContains(MemoryInterface::class, $provides);
        $this->assertContains(ToolRegistry::class, $provides);
        $this->assertContains('agent', $provides);
    }

    public function testDefaultMemoryIsConversationMemory(): void
    {
        $this->app->setConfig([
            'agent' => [
                'default' => 'openai',
                'providers' => [
                    'openai' => ['api_key' => 'test-key', 'model' => 'gpt-4'],
                ],
                'memory' => [
                    'driver' => 'conversation',
                ],
            ],
        ]);

        $provider = new AgentServiceProvider($this->app);
        $provider->register();

        $memory = $this->app->resolveSingleton(MemoryInterface::class);

        $this->assertInstanceOf(ConversationMemory::class, $memory);
    }

    public function testSlidingWindowMemory(): void
    {
        $this->app->setConfig([
            'agent' => [
                'default' => 'openai',
                'providers' => [
                    'openai' => ['api_key' => 'test-key', 'model' => 'gpt-4'],
                ],
                'memory' => [
                    'driver' => 'sliding_window',
                    'max_tokens' => 8000,
                ],
            ],
        ]);

        $provider = new AgentServiceProvider($this->app);
        $provider->register();

        $memory = $this->app->resolveSingleton(MemoryInterface::class);

        $this->assertInstanceOf(SlidingWindowMemory::class, $memory);
    }

    public function testAgentConfigFromConfiguration(): void
    {
        $this->app->setConfig([
            'agent' => [
                'default' => 'openai',
                'name' => 'TestAgent',
                'system_prompt' => 'You are a test assistant.',
                'max_iterations' => 5,
                'temperature' => 0.5,
                'max_tokens' => 1000,
                'providers' => [
                    'openai' => ['api_key' => 'test-key', 'model' => 'gpt-4'],
                ],
                'memory' => ['driver' => 'conversation'],
            ],
        ]);

        $provider = new AgentServiceProvider($this->app);
        $provider->register();

        $config = $this->app->resolveSingleton(AgentConfig::class);

        $this->assertSame('TestAgent', $config->getName());
        $this->assertSame('You are a test assistant.', $config->getSystemPrompt());
        $this->assertSame(5, $config->getMaxIterations());
        $this->assertSame(0.5, $config->getTemperature());
        $this->assertSame(1000, $config->getMaxTokens());
    }

    public function testHumanLoopDisabledByDefault(): void
    {
        $this->app->setConfig([
            'agent' => [
                'default' => 'openai',
                'providers' => [
                    'openai' => ['api_key' => 'test-key', 'model' => 'gpt-4'],
                ],
                'memory' => ['driver' => 'conversation'],
                'human_loop' => [
                    'enabled' => false,
                ],
            ],
        ]);

        $provider = new AgentServiceProvider($this->app);
        $provider->register();

        $humanLoop = $this->app->resolveSingleton(HumanLoopInterface::class);

        $this->assertNull($humanLoop);
    }

    public function testBootPublishesConfig(): void
    {
        $provider = new AgentServiceProvider($this->app);
        $provider->register();
        $provider->boot();

        // Check that paths are published using Laravel's static method
        $paths = AgentServiceProvider::pathsToPublish(AgentServiceProvider::class, 'agent-config');

        $this->assertNotEmpty($paths);
        $this->assertCount(1, $paths);
    }

    public function testConfigMergedFromPackage(): void
    {
        $provider = new AgentServiceProvider($this->app);
        $provider->register();

        $merged = $this->app->getMergedConfig();

        $this->assertArrayHasKey('agent', $merged);
    }
}

/**
 * Mock Laravel Application for testing.
 *
 * @implements \ArrayAccess<string, mixed>
 */
class MockApplication implements \ArrayAccess
{
    private array $singletons = [];
    private array $bindings = [];
    private array $aliases = [];
    private array $config = [];
    private array $published = [];
    private array $mergedConfig = [];
    private array $resolved = [];
    private MockConfigRepository $configRepository;

    public function __construct()
    {
        $this->configRepository = new MockConfigRepository($this);
    }

    public function singleton(string $abstract, callable $factory = null): void
    {
        $this->singletons[$abstract] = $factory;
    }

    public function bind(string $abstract, callable $factory = null): void
    {
        $this->bindings[$abstract] = $factory;
    }

    public function alias(string $abstract, string $alias): void
    {
        $this->aliases[$alias] = $abstract;
    }

    public function hasSingleton(string $abstract): bool
    {
        return isset($this->singletons[$abstract]);
    }

    public function hasBinding(string $abstract): bool
    {
        return isset($this->bindings[$abstract]);
    }

    public function hasAlias(string $alias): bool
    {
        return isset($this->aliases[$alias]);
    }

    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function offsetGet($key): mixed
    {
        if ($key === 'config') {
            return $this->configRepository;
        }
        return null;
    }

    public function offsetExists($key): bool
    {
        return $key === 'config';
    }

    public function offsetSet($key, $value): void
    {
        // Not implemented for testing
    }

    public function offsetUnset($key): void
    {
        // Not implemented for testing
    }

    public function make(string $abstract)
    {
        // Handle config service specially
        if ($abstract === 'config') {
            return $this->configRepository;
        }

        if (isset($this->resolved[$abstract])) {
            return $this->resolved[$abstract];
        }

        if (isset($this->singletons[$abstract])) {
            $this->resolved[$abstract] = ($this->singletons[$abstract])($this);
            return $this->resolved[$abstract];
        }

        return null;
    }

    public function bound(string $abstract): bool
    {
        return isset($this->singletons[$abstract]) || isset($this->bindings[$abstract]);
    }

    public function resolveSingleton(string $abstract)
    {
        if (isset($this->singletons[$abstract])) {
            return ($this->singletons[$abstract])($this);
        }
        return null;
    }

    public function publishes(array $paths, string $group): void
    {
        $this->published[$group] = $paths;
    }

    public function getPublished(): array
    {
        return $this->published;
    }

    public function markAsMerged(string $key, string $path): void
    {
        $this->mergedConfig[$key] = $path;
    }

    public function getMergedConfig(): array
    {
        return $this->mergedConfig;
    }

    public function configPath(string $path): string
    {
        return '/config/' . $path;
    }

    public function runningInConsole(): bool
    {
        return true;
    }
}

/**
 * Mock Config Repository for testing.
 *
 * @implements \ArrayAccess<string, mixed>
 */
class MockConfigRepository implements \ArrayAccess
{
    private MockApplication $app;

    public function __construct(MockApplication $app)
    {
        $this->app = $app;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $config = $this->app->getConfig();
        $keys = explode('.', $key);
        $value = $config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        // Track that config was set (for mergeConfigFrom testing)
        $this->app->markAsMerged($key, is_string($value) ? $value : 'merged');
    }

    public function offsetExists($offset): bool
    {
        return $this->get($offset) !== null;
    }

    public function offsetGet($offset): mixed
    {
        return $this->get($offset);
    }

    public function offsetSet($offset, $value): void
    {
        $this->set($offset, $value);
    }

    public function offsetUnset($offset): void
    {
        // Not implemented for testing
    }
}
