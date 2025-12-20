<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Exceptions\ValidationException;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Memory\SlidingWindowMemory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \AgentPHP\Core\AgentBuilder
 */
class AgentBuilderTest extends TestCase
{
    public function testCreate(): void
    {
        $builder = AgentBuilder::create();

        $this->assertInstanceOf(AgentBuilder::class, $builder);
    }

    public function testWithCustomProvider(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider);

        $agent = $builder->build();

        $this->assertSame($provider, $agent->getProvider());
    }

    public function testWithTool(): void
    {
        $provider = $this->createMockProvider();
        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test_tool');

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withTool($tool)
            ->build();

        $this->assertTrue($agent->getTools()->has('test_tool'));
    }

    public function testWithTools(): void
    {
        $provider = $this->createMockProvider();

        $tool1 = $this->createMock(ToolInterface::class);
        $tool1->method('getName')->willReturn('tool1');

        $tool2 = $this->createMock(ToolInterface::class);
        $tool2->method('getName')->willReturn('tool2');

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withTools([$tool1, $tool2])
            ->build();

        $this->assertTrue($agent->getTools()->has('tool1'));
        $this->assertTrue($agent->getTools()->has('tool2'));
    }

    public function testWithMiddleware(): void
    {
        $provider = $this->createMockProvider();
        $middleware = $this->createMock(MiddlewareInterface::class);

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMiddleware($middleware)
            ->build();

        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testWithMiddlewares(): void
    {
        $provider = $this->createMockProvider();
        $middleware1 = $this->createMock(MiddlewareInterface::class);
        $middleware2 = $this->createMock(MiddlewareInterface::class);

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMiddlewares([$middleware1, $middleware2])
            ->build();

        $this->assertSame(2, $agent->getPipeline()->count());
    }

    public function testWithLogging(): void
    {
        $provider = $this->createMockProvider();
        $logger = $this->createMock(LoggerInterface::class);

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withLogging($logger)
            ->build();

        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testWithRetry(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withRetry(3, 1000, 2.0)
            ->build();

        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testWithRateLimit(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withRateLimit(10, 60)
            ->build();

        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testWithTimeout(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withTimeout(30)
            ->build();

        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testWithMemory(): void
    {
        $provider = $this->createMockProvider();
        $memory = new ConversationMemory();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMemory($memory)
            ->build();

        $this->assertSame($memory, $agent->getMemory());
    }

    public function testWithConversationMemory(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withConversationMemory()
            ->build();

        $this->assertInstanceOf(ConversationMemory::class, $agent->getMemory());
    }

    public function testWithSlidingWindowMemory(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withSlidingWindowMemory(8000)
            ->build();

        $this->assertInstanceOf(SlidingWindowMemory::class, $agent->getMemory());
    }

    public function testWithHumanApproval(): void
    {
        $provider = $this->createMockProvider();
        $humanLoop = $this->createMock(HumanLoopInterface::class);

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withHumanApproval($humanLoop)
            ->build();

        $this->assertSame($humanLoop, $agent->getHumanLoop());
    }

    public function testWithAutoApproval(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withAutoApproval()
            ->build();

        $this->assertNotNull($agent->getHumanLoop());
    }

    public function testWithSystemPrompt(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withSystemPrompt('You are helpful.')
            ->build();

        $this->assertSame('You are helpful.', $agent->getConfig()->getSystemPrompt());
    }

    public function testWithName(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withName('TestAgent')
            ->build();

        $this->assertSame('TestAgent', $agent->getName());
    }

    public function testWithTemperature(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withTemperature(0.5)
            ->build();

        $this->assertSame(0.5, $agent->getConfig()->getTemperature());
    }

    public function testWithMaxTokens(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMaxTokens(1000)
            ->build();

        $this->assertSame(1000, $agent->getConfig()->getMaxTokens());
    }

    public function testWithMaxIterations(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMaxIterations(20)
            ->build();

        $this->assertSame(20, $agent->getConfig()->getMaxIterations());
    }

    public function testWithStreaming(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withStreaming()
            ->build();

        $this->assertTrue($agent->getConfig()->isStreaming());
    }

    public function testWithoutToolValidation(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withoutToolValidation()
            ->build();

        $this->assertFalse($agent->getConfig()->shouldValidateToolArguments());
    }

    public function testSkipApproval(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->skipApproval()
            ->build();

        $this->assertTrue($agent->getConfig()->shouldSkipApproval());
    }

    public function testWithoutAutoToolExecution(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withoutAutoToolExecution()
            ->build();

        $this->assertFalse($agent->getConfig()->shouldAutoExecuteTools());
    }

    public function testThrowOnError(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->throwOnError(false)
            ->build();

        $this->assertFalse($agent->getConfig()->shouldThrowOnError());
    }

    public function testWithOption(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withOption('model', 'gpt-4')
            ->build();

        $options = $agent->getConfig()->getProviderOptions();

        $this->assertSame('gpt-4', $options['model']);
    }

    public function testWithOptions(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withOptions(['model' => 'gpt-4', 'top_p' => 0.9])
            ->build();

        $options = $agent->getConfig()->getProviderOptions();

        $this->assertSame('gpt-4', $options['model']);
        $this->assertSame(0.9, $options['top_p']);
    }

    public function testWithMetadata(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withMetadata('key', 'value')
            ->build();

        $this->assertSame('value', $agent->getConfig()->getMetadataValue('key'));
    }

    public function testWithConfig(): void
    {
        $provider = $this->createMockProvider();
        $config = new AgentConfig();
        $config->setName('CustomAgent');

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withConfig($config)
            ->build();

        $this->assertSame('CustomAgent', $agent->getName());
    }

    public function testBuildThrowsWithoutProvider(): void
    {
        $this->expectException(ValidationException::class);

        AgentBuilder::create()->build();
    }

    public function testGetConfig(): void
    {
        $builder = AgentBuilder::create()
            ->withName('Test');

        $config = $builder->getConfig();

        $this->assertInstanceOf(AgentConfig::class, $config);
        $this->assertSame('Test', $config->getName());
    }

    public function testGetTools(): void
    {
        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test');

        $builder = AgentBuilder::create()
            ->withTool($tool);

        $this->assertCount(1, $builder->getTools());
    }

    public function testGetMiddlewares(): void
    {
        $middleware = $this->createMock(MiddlewareInterface::class);

        $builder = AgentBuilder::create()
            ->withMiddleware($middleware);

        $this->assertCount(1, $builder->getMiddlewares());
    }

    public function testCopy(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withName('Original');

        $copy = $builder->copy();

        $this->assertNotSame($builder, $copy);
        $this->assertSame('Original', $copy->getConfig()->getName());
    }

    public function testFluentChaining(): void
    {
        $provider = $this->createMockProvider();

        $agent = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withName('TestAgent')
            ->withSystemPrompt('Be helpful')
            ->withTemperature(0.8)
            ->withMaxTokens(1000)
            ->withMaxIterations(5)
            ->withStreaming(false)
            ->withRetry(3)
            ->build();

        $this->assertInstanceOf(Agent::class, $agent);
        $this->assertSame('TestAgent', $agent->getName());
        $this->assertSame('Be helpful', $agent->getConfig()->getSystemPrompt());
        $this->assertSame(0.8, $agent->getConfig()->getTemperature());
        $this->assertSame(1000, $agent->getConfig()->getMaxTokens());
        $this->assertSame(5, $agent->getConfig()->getMaxIterations());
    }

    public function testWithVerbose(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withVerbose(true);

        $config = $builder->getConfig();
        $this->assertTrue($config->isVerbose());
        $this->assertSame(2, $config->getVerboseLevel());
    }

    public function testWithVerboseLevel(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withVerbose(true, 3);

        $config = $builder->getConfig();
        $this->assertTrue($config->isVerbose());
        $this->assertSame(3, $config->getVerboseLevel());
    }

    public function testWithDebugMode(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withDebugMode(true);

        $config = $builder->getConfig();
        $this->assertTrue($config->isVerbose());
        $this->assertSame(3, $config->getVerboseLevel()); // Debug mode uses level 3
    }

    public function testWithVerboseDisabled(): void
    {
        $provider = $this->createMockProvider();

        $builder = AgentBuilder::create()
            ->withCustomProvider($provider)
            ->withVerbose(false);

        $config = $builder->getConfig();
        $this->assertFalse($config->isVerbose());
    }

    private function createMockProvider(): ProviderInterface
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getName')->willReturn('test');
        $provider->method('supportsTools')->willReturn(true);

        return $provider;
    }
}
