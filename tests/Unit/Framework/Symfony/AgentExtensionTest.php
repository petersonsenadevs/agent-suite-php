<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Framework\Symfony;

use AgentPHP\Contracts\MemoryInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Framework\Symfony\DependencyInjection\AgentExtension;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Tools\ToolRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * @covers \AgentPHP\Framework\Symfony\DependencyInjection\AgentExtension
 */
class AgentExtensionTest extends TestCase
{
    private AgentExtension $extension;

    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->extension = new AgentExtension();
        $this->container = new ContainerBuilder();
    }

    public function testLoad(): void
    {
        $config = $this->getMinimalConfig();

        $this->extension->load([$config], $this->container);

        // Check that core services are registered
        $this->assertTrue($this->container->hasDefinition(ProviderInterface::class));
        $this->assertTrue($this->container->hasDefinition(MemoryInterface::class));
        $this->assertTrue($this->container->hasDefinition(AgentConfig::class));
        $this->assertTrue($this->container->hasDefinition(Agent::class));
        $this->assertTrue($this->container->hasDefinition(AgentBuilder::class));
        $this->assertTrue($this->container->hasDefinition(ToolRegistry::class));
    }

    public function testLoadSetsParameters(): void
    {
        $config = [
            'provider' => 'anthropic',
            'name' => 'TestAgent',
            'system_prompt' => 'Be helpful.',
        ];

        $this->extension->load([$config], $this->container);

        $this->assertSame('anthropic', $this->container->getParameter('agent.provider'));
        $this->assertSame('TestAgent', $this->container->getParameter('agent.name'));
        $this->assertSame('Be helpful.', $this->container->getParameter('agent.system_prompt'));
    }

    public function testLoadWithOpenAIProvider(): void
    {
        $config = [
            'provider' => 'openai',
            'providers' => [
                'openai' => [
                    'api_key' => 'test-key',
                    'model' => 'gpt-4-turbo',
                ],
            ],
        ];

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->hasDefinition(ProviderInterface::class));
    }

    public function testLoadWithAnthropicProvider(): void
    {
        $config = [
            'provider' => 'anthropic',
            'providers' => [
                'anthropic' => [
                    'api_key' => 'test-key',
                    'model' => 'claude-3-opus',
                ],
            ],
        ];

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->hasDefinition(ProviderInterface::class));
    }

    public function testLoadWithGoogleProvider(): void
    {
        $config = [
            'provider' => 'google',
            'providers' => [
                'google' => [
                    'api_key' => 'test-key',
                    'model' => 'gemini-pro',
                ],
            ],
        ];

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->hasDefinition(ProviderInterface::class));
    }

    public function testLoadWithConversationMemory(): void
    {
        $config = [
            'memory' => [
                'driver' => 'conversation',
            ],
        ];

        $this->extension->load([$config], $this->container);

        $definition = $this->container->getDefinition(MemoryInterface::class);
        $this->assertSame(ConversationMemory::class, $definition->getClass());
    }

    public function testLoadWithSlidingWindowMemory(): void
    {
        $config = [
            'memory' => [
                'driver' => 'sliding_window',
                'max_tokens' => 8000,
            ],
        ];

        $this->extension->load([$config], $this->container);

        $definition = $this->container->getDefinition(MemoryInterface::class);
        $this->assertSame(SlidingWindowMemory::class, $definition->getClass());
    }

    public function testLoadWithAgentConfig(): void
    {
        $config = [
            'name' => 'CustomAgent',
            'system_prompt' => 'You are a custom assistant.',
            'max_iterations' => 20,
            'temperature' => 0.5,
            'max_tokens' => 2000,
            'timeout' => 60,
            'streaming' => true,
        ];

        $this->extension->load([$config], $this->container);

        $definition = $this->container->getDefinition(AgentConfig::class);
        $methodCalls = $definition->getMethodCalls();

        $methods = array_column($methodCalls, 0);

        $this->assertContains('setName', $methods);
        $this->assertContains('setSystemPrompt', $methods);
        $this->assertContains('setMaxIterations', $methods);
        $this->assertContains('setTemperature', $methods);
        $this->assertContains('setMaxTokens', $methods);
        $this->assertContains('setTimeout', $methods);
        $this->assertContains('setStreaming', $methods);
    }

    public function testLoadWithHumanLoopEnabled(): void
    {
        $config = [
            'human_loop' => [
                'enabled' => true,
            ],
        ];

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->hasDefinition('AgentPHP\Contracts\HumanLoopInterface'));
    }

    public function testLoadWithHumanLoopDisabled(): void
    {
        $config = [
            'human_loop' => [
                'enabled' => false,
            ],
        ];

        $this->extension->load([$config], $this->container);

        $this->assertFalse($this->container->hasDefinition('AgentPHP\Contracts\HumanLoopInterface'));
    }

    public function testGetAlias(): void
    {
        $this->assertSame('agent', $this->extension->getAlias());
    }

    public function testAliasesAreRegistered(): void
    {
        $config = $this->getMinimalConfig();

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->hasAlias('agent'));
        $this->assertTrue($this->container->hasAlias('agent.provider'));
        $this->assertTrue($this->container->hasAlias('agent.memory'));
        $this->assertTrue($this->container->hasAlias('agent.config'));
        $this->assertTrue($this->container->hasAlias('agent.tools'));
        $this->assertTrue($this->container->hasAlias('agent.builder'));
    }

    public function testServicesArePublic(): void
    {
        $config = $this->getMinimalConfig();

        $this->extension->load([$config], $this->container);

        $this->assertTrue($this->container->getDefinition(Agent::class)->isPublic());
        $this->assertTrue($this->container->getDefinition(AgentBuilder::class)->isPublic());
        $this->assertTrue($this->container->getDefinition(ProviderInterface::class)->isPublic());
    }

    public function testAgentBuilderIsNotShared(): void
    {
        $config = $this->getMinimalConfig();

        $this->extension->load([$config], $this->container);

        $definition = $this->container->getDefinition(AgentBuilder::class);
        $this->assertFalse($definition->isShared());
    }

    private function getMinimalConfig(): array
    {
        return [
            'provider' => 'openai',
            'providers' => [
                'openai' => [
                    'api_key' => 'test-key',
                    'model' => 'gpt-4',
                ],
            ],
        ];
    }
}
