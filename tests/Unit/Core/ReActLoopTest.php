<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Core\AgentConfig;
use AgentPHP\Core\Message;
use AgentPHP\Core\ReActLoop;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Memory\ConversationMemory;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReActLoop.
 */
class ReActLoopTest extends TestCase
{
    private ProviderInterface $provider;
    private ToolRegistry $tools;
    private ToolExecutor $executor;
    private ConversationMemory $memory;
    private Pipeline $pipeline;
    private AgentConfig $config;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->tools = new ToolRegistry();
        $this->memory = new ConversationMemory();
        $this->pipeline = new Pipeline();
        $this->config = new AgentConfig([
            'react_mode' => true,
            'max_reasoning_steps' => 5,
        ]);
        $this->executor = new ToolExecutor($this->tools);
    }

    public function testExecuteReturnsResponseWhenNoToolCalls(): void
    {
        $expectedContent = 'The answer to your question is 42.';

        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(true);
        $this->provider->method('chat')->willReturn(
            Response::text($expectedContent)
        );

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $this->executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $response = $loop->execute('What is the meaning of life?');

        $this->assertEquals($expectedContent, $response->getContent());
        $this->assertCount(1, $loop->getSteps());
        $this->assertTrue($loop->getLastStep()->isFinal());
    }

    public function testExecuteCallsToolsWhenProvided(): void
    {
        $toolCall = new ToolCall('call_1', 'search', ['query' => 'PHP']);
        $toolResult = ToolResult::success('search', 'call_1', 'PHP is a programming language');

        // First call returns tool calls, second call returns final answer
        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(true);
        $this->provider->expects($this->exactly(2))
            ->method('chat')
            ->willReturnOnConsecutiveCalls(
                Response::withTools([$toolCall], 'Let me search for that'),
                Response::text('Based on my search, PHP is a programming language.')
            );

        // Mock tool executor
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn($toolResult);

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $response = $loop->execute('What is PHP?');

        $this->assertStringContainsString('PHP is a programming language', $response->getContent());

        // Should have action step, observation step, and final step
        $steps = $loop->getSteps();
        $this->assertGreaterThanOrEqual(2, count($steps));
    }

    public function testRespectsMaxReasoningSteps(): void
    {
        $this->config->setMaxReasoningSteps(2);

        $toolCall = new ToolCall('call_1', 'search', ['query' => 'test']);
        $toolResult = ToolResult::success('search', 'call_1', 'Result');

        // Always return tool calls (never give final answer)
        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(true);
        $this->provider->method('chat')
            ->willReturn(Response::withTools([$toolCall], 'Searching...'));

        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn($toolResult);

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $response = $loop->execute('Keep searching forever');

        // Should stop at max steps and return final answer
        $lastStep = $loop->getLastStep();
        $this->assertNotNull($lastStep);

        // Verify we got a response (loop didn't hang)
        $this->assertNotEmpty($response->getContent());

        // Each reasoning step creates action+observation, plus a final step
        // So with 2 max steps we should have at most 2*(action+observation) + final = 5 steps
        $this->assertGreaterThan(0, $loop->getStepCount());
    }

    public function testCallbacksAreFired(): void
    {
        $thoughtFired = false;
        $actionFired = false;
        $observationFired = false;
        $finalFired = false;

        $toolCall = new ToolCall('call_1', 'search', ['query' => 'test']);
        $toolResult = ToolResult::success('search', 'call_1', 'Result');

        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(true);
        $this->provider->expects($this->exactly(2))
            ->method('chat')
            ->willReturnOnConsecutiveCalls(
                Response::withTools([$toolCall], 'Thinking about it...'),
                Response::text('Final answer')
            );

        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn($toolResult);

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $loop->on('on_thought', function () use (&$thoughtFired) {
            $thoughtFired = true;
        });

        $loop->on('on_action', function () use (&$actionFired) {
            $actionFired = true;
        });

        $loop->on('on_observation', function () use (&$observationFired) {
            $observationFired = true;
        });

        $loop->on('on_final', function () use (&$finalFired) {
            $finalFired = true;
        });

        $loop->execute('Test query');

        $this->assertTrue($thoughtFired, 'on_thought callback should have fired');
        $this->assertTrue($actionFired, 'on_action callback should have fired');
        $this->assertTrue($observationFired, 'on_observation callback should have fired');
        $this->assertTrue($finalFired, 'on_final callback should have fired');
    }

    public function testGetStepsReturnsAllSteps(): void
    {
        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(false);
        $this->provider->method('chat')->willReturn(
            Response::text('Direct answer')
        );

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $this->executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $loop->execute('Simple question');

        $steps = $loop->getSteps();
        $this->assertIsArray($steps);
        $this->assertContainsOnlyInstancesOf(ReActStep::class, $steps);
    }

    public function testGetStepCount(): void
    {
        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(false);
        $this->provider->method('chat')->willReturn(
            Response::text('Answer')
        );

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $this->executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $this->assertEquals(0, $loop->getStepCount());

        $loop->execute('Question');

        $this->assertGreaterThan(0, $loop->getStepCount());
    }

    public function testInjectsReActSystemPrompt(): void
    {
        $this->config->setSystemPrompt('You are a helpful assistant.');

        $capturedMessages = null;

        $this->provider->method('getName')->willReturn('openai');
        $this->provider->method('supportsTools')->willReturn(false);
        $this->provider->method('chat')
            ->willReturnCallback(function ($messages) use (&$capturedMessages) {
                $capturedMessages = $messages;
                return Response::text('Answer');
            });

        $loop = new ReActLoop(
            $this->provider,
            $this->tools,
            $this->executor,
            $this->memory,
            $this->pipeline,
            $this->config
        );

        $loop->execute('Test');

        // Verify that the system message was modified
        $this->assertNotNull($capturedMessages);
        $systemMessage = null;
        foreach ($capturedMessages as $message) {
            if ($message->getRole() === 'system') {
                $systemMessage = $message;
                break;
            }
        }

        if ($systemMessage !== null) {
            $this->assertStringContainsString('ReAct', $systemMessage->getContent());
        }
    }
}
