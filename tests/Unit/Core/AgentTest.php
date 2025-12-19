<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\Message;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Agent
 */
class AgentTest extends TestCase
{
    private function createMockProvider(): ProviderInterface
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getName')->willReturn('test');
        $provider->method('supportsTools')->willReturn(true);
        $provider->method('supportsFunctionCalling')->willReturn(true);

        return $provider;
    }

    public function testConstruction(): void
    {
        $provider = $this->createMockProvider();

        $agent = new Agent($provider);

        $this->assertSame($provider, $agent->getProvider());
        $this->assertInstanceOf(ToolRegistry::class, $agent->getTools());
        $this->assertInstanceOf(ConversationMemory::class, $agent->getMemory());
        $this->assertInstanceOf(Pipeline::class, $agent->getPipeline());
        $this->assertInstanceOf(AgentConfig::class, $agent->getConfig());
        $this->assertNull($agent->getHumanLoop());
    }

    public function testChat(): void
    {
        $provider = $this->createMockProvider();
        $response = Response::text('Hello there!');

        $provider->expects($this->once())
            ->method('chat')
            ->willReturn($response);

        $agent = new Agent($provider);
        $result = $agent->chat('Hello');

        $this->assertSame('Hello there!', $result->getContent());
        $this->assertSame(2, count($agent->getHistory())); // User + Assistant
    }

    public function testChatWithTools(): void
    {
        $provider = $this->createMockProvider();

        // First call returns tool call, second call returns final response
        $toolCall = new ToolCall('call_1', 'test_tool', ['arg' => 'value']);
        $toolResponse = Response::withTools([$toolCall]);
        $finalResponse = Response::text('Done!');

        $provider->expects($this->exactly(2))
            ->method('chat')
            ->willReturnOnConsecutiveCalls($toolResponse, $finalResponse);

        // Create mock tool
        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test_tool');
        $tool->method('getDescription')->willReturn('A test tool');
        $tool->method('getParameters')->willReturn(['type' => 'object', 'properties' => []]);
        $tool->method('requiresApproval')->willReturn(false);
        $tool->method('execute')->willReturn(ToolResult::success('test_tool', 'call_1', 'Tool result'));

        $toolRegistry = new ToolRegistry();
        $toolRegistry->register($tool);

        $agent = new Agent($provider, $toolRegistry);
        $result = $agent->chat('Use the tool');

        $this->assertSame('Done!', $result->getContent());
    }

    public function testChatWithCallbacks(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Hi'));

        $beforeCalled = false;
        $afterCalled = false;

        $agent = new Agent($provider);
        $agent->beforeChat(function ($input, $options) use (&$beforeCalled) {
            $beforeCalled = true;
            $this->assertSame('Hello', $input);
        });
        $agent->afterChat(function ($input, $response) use (&$afterCalled) {
            $afterCalled = true;
            $this->assertSame('Hi', $response->getContent());
        });

        $agent->chat('Hello');

        $this->assertTrue($beforeCalled);
        $this->assertTrue($afterCalled);
    }

    public function testChatStream(): void
    {
        $provider = $this->createMockProvider();
        $stream = $this->createMock(StreamInterface::class);

        $provider->expects($this->once())
            ->method('chatStream')
            ->willReturn($stream);

        $agent = new Agent($provider);
        $result = $agent->chatStream('Hello');

        $this->assertSame($stream, $result);
    }

    public function testReset(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Hi'));

        $agent = new Agent($provider);
        $agent->chat('Hello');

        $this->assertSame(2, count($agent->getHistory()));

        $result = $agent->reset();

        $this->assertSame($agent, $result);
        $this->assertEmpty($agent->getHistory());
    }

    public function testResetPreservesSystemPrompt(): void
    {
        $provider = $this->createMockProvider();
        $config = new AgentConfig();
        $config->setSystemPrompt('You are helpful.');

        $agent = new Agent($provider, null, null, null, $config);

        $this->assertSame('You are helpful.', $agent->getSystemPrompt());

        $agent->reset();

        $this->assertSame('You are helpful.', $agent->getSystemPrompt());
    }

    public function testSetSystemPrompt(): void
    {
        $provider = $this->createMockProvider();

        $agent = new Agent($provider);
        $result = $agent->setSystemPrompt('Be helpful');

        $this->assertSame($agent, $result);
        $this->assertSame('Be helpful', $agent->getSystemPrompt());
    }

    public function testSetHumanLoop(): void
    {
        $provider = $this->createMockProvider();
        $humanLoop = $this->createMock(HumanLoopInterface::class);

        $agent = new Agent($provider);
        $result = $agent->setHumanLoop($humanLoop);

        $this->assertSame($agent, $result);
        $this->assertSame($humanLoop, $agent->getHumanLoop());
    }

    public function testAddMiddleware(): void
    {
        $provider = $this->createMockProvider();
        $middleware = $this->createMock(MiddlewareInterface::class);

        $agent = new Agent($provider);
        $result = $agent->addMiddleware($middleware);

        $this->assertSame($agent, $result);
        $this->assertSame(1, $agent->getPipeline()->count());
    }

    public function testAddTool(): void
    {
        $provider = $this->createMockProvider();
        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test_tool');

        $agent = new Agent($provider);
        $result = $agent->addTool($tool);

        $this->assertSame($agent, $result);
        $this->assertTrue($agent->getTools()->has('test_tool'));
    }

    public function testHasTools(): void
    {
        $provider = $this->createMockProvider();

        $agent = new Agent($provider);
        $this->assertFalse($agent->hasTools());

        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test_tool');
        $agent->addTool($tool);

        $this->assertTrue($agent->hasTools());
    }

    public function testGetName(): void
    {
        $provider = $this->createMockProvider();
        $config = new AgentConfig();
        $config->setName('TestAgent');

        $agent = new Agent($provider, null, null, null, $config);

        $this->assertSame('TestAgent', $agent->getName());
    }

    public function testGetLastResponse(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Response'));

        $agent = new Agent($provider);
        $agent->chat('Hello');

        $last = $agent->getLastResponse();

        $this->assertNotNull($last);
        $this->assertSame('Response', $last->getContent());
    }

    public function testFork(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Hi'));

        $agent = new Agent($provider);
        $agent->chat('Hello');

        $fork = $agent->fork();

        $this->assertNotSame($agent, $fork);
        $this->assertSame($agent->getProvider(), $fork->getProvider());
        $this->assertEmpty($fork->getHistory()); // Fork has fresh memory
    }

    public function testOnCallback(): void
    {
        $provider = $this->createMockProvider();

        $called = false;
        $agent = new Agent($provider);
        $result = $agent->on('before_chat', function () use (&$called) {
            $called = true;
        });

        $this->assertSame($agent, $result);
    }

    public function testOnErrorCallback(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willThrowException(new \RuntimeException('Test error'));

        $errorCaught = false;
        $agent = new Agent($provider);
        $agent->getConfig()->setThrowOnError(false);
        $agent->onError(function ($e) use (&$errorCaught) {
            $errorCaught = true;
        });

        $response = $agent->chat('Hello');

        $this->assertTrue($errorCaught);
        $this->assertStringContainsString('error', $response->getContent());
    }

    public function testConversation(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Hi'));

        $agent = new Agent($provider);
        $agent->chat('Hello');

        $conversation = $agent->getConversation();

        $this->assertNotNull($conversation);
        $this->assertSame(2, $conversation->getMessageCount());
    }

    public function testGetHistory(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')
            ->willReturnOnConsecutiveCalls(
                Response::text('Hi'),
                Response::text('Good')
            );

        $agent = new Agent($provider);
        $agent->chat('Hello');
        $agent->chat('How are you?');

        $history = $agent->getHistory();

        $this->assertCount(4, $history);
    }

    public function testExecuteTool(): void
    {
        $provider = $this->createMockProvider();

        $tool = $this->createMock(ToolInterface::class);
        $tool->method('getName')->willReturn('test_tool');
        $tool->method('getDescription')->willReturn('Test');
        $tool->method('getParameters')->willReturn(['type' => 'object', 'properties' => []]);
        $tool->method('requiresApproval')->willReturn(false);
        $tool->method('execute')->willReturn(ToolResult::success('test_tool', 'call_1', 'Done'));

        $toolRegistry = new ToolRegistry();
        $toolRegistry->register($tool);

        $agent = new Agent($provider, $toolRegistry);
        $result = $agent->executeTool('test_tool', []);

        $this->assertTrue($result->isSuccess());
    }

    public function testWithMiddlewarePipeline(): void
    {
        $provider = $this->createMockProvider();
        $provider->method('chat')->willReturn(Response::text('Hi'));

        $middlewareCalled = false;
        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware->method('process')
            ->willReturnCallback(function (Request $request, callable $next) use (&$middlewareCalled) {
                $middlewareCalled = true;
                return $next($request);
            });

        $pipeline = new Pipeline([$middleware]);
        $agent = new Agent($provider, null, null, $pipeline);

        $agent->chat('Hello');

        $this->assertTrue($middlewareCalled);
    }
}
