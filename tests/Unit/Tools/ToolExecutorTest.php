<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolExecutor;
use AgentPHP\Tools\ToolRegistry;
use AgentPHP\Tools\ToolResult;
use AgentPHP\Tools\ToolValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolExecutor
 */
class ToolExecutorTest extends TestCase
{
    private ToolRegistry $registry;
    private ToolExecutor $executor;

    protected function setUp(): void
    {
        $this->registry = new ToolRegistry();
        $this->executor = new ToolExecutor($this->registry);
    }

    private function createTool(string $name, bool $requiresApproval = false): AbstractTool
    {
        return new class($name, $requiresApproval) extends AbstractTool {
            public function __construct(string $name, bool $requiresApproval)
            {
                $this->name = $name;
                $this->description = "Tool: {$name}";
                $this->requiresApproval = $requiresApproval;
                $this->parameters = [
                    'type' => 'object',
                    'properties' => [
                        'input' => ['type' => 'string'],
                    ],
                ];
            }

            protected function handle(array $arguments)
            {
                $input = $arguments['input'] ?? 'none';
                return "Result for {$input}";
            }
        };
    }

    private function createFailingTool(string $name): AbstractTool
    {
        return new class($name) extends AbstractTool {
            public function __construct(string $name)
            {
                $this->name = $name;
                $this->description = "Failing tool";
            }

            protected function handle(array $arguments)
            {
                throw new \RuntimeException('Tool failed');
            }
        };
    }

    public function testExecuteSuccess(): void
    {
        $this->registry->register($this->createTool('search'));

        $toolCall = new ToolCall('call_123', 'search', ['input' => 'test query']);

        $result = $this->executor->execute($toolCall);

        $this->assertInstanceOf(ToolResult::class, $result);
        $this->assertTrue($result->isSuccess());
        $this->assertSame('search', $result->getToolName());
        $this->assertSame('call_123', $result->getToolCallId());
        $this->assertStringContainsString('test query', $result->getResult());
    }

    public function testExecuteToolNotFound(): void
    {
        $toolCall = new ToolCall('call_123', 'nonexistent', []);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isFailure());
        $this->assertStringContainsString('not found', $result->getError());
    }

    public function testExecuteWithValidationError(): void
    {
        $tool = new class extends AbstractTool {
            protected string $name = 'strict_tool';
            protected string $description = 'Strict tool';
            protected array $parameters = [
                'type' => 'object',
                'properties' => [
                    'required_field' => ['type' => 'string'],
                ],
                'required' => ['required_field'],
            ];

            protected function handle(array $arguments)
            {
                return 'ok';
            }
        };

        $this->registry->register($tool);

        $toolCall = new ToolCall('call_123', 'strict_tool', []);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isFailure());
        $this->assertStringContainsString('required', strtolower($result->getError()));
    }

    public function testExecuteWithValidationDisabled(): void
    {
        $tool = new class extends AbstractTool {
            protected string $name = 'any_tool';
            protected string $description = 'Any tool';
            protected array $parameters = [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string'],
                ],
                'required' => ['field'],
            ];

            protected function handle(array $arguments)
            {
                return 'executed';
            }
        };

        $this->registry->register($tool);
        $this->executor->setValidateArguments(false);

        $toolCall = new ToolCall('call_123', 'any_tool', []);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isSuccess());
    }

    public function testExecuteToolFailure(): void
    {
        $this->registry->register($this->createFailingTool('bad_tool'));

        $toolCall = new ToolCall('call_123', 'bad_tool', []);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isFailure());
        $this->assertSame('Tool failed', $result->getError());
    }

    public function testExecuteWithApprovalRequired(): void
    {
        $this->registry->register($this->createTool('dangerous', true));

        $humanLoop = $this->createMock(HumanLoopInterface::class);
        $humanLoop->method('requestApproval')->willReturn(true);

        $this->executor->setHumanLoop($humanLoop);

        $toolCall = new ToolCall('call_123', 'dangerous', ['input' => 'data']);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isSuccess());
    }

    public function testExecuteWithApprovalDenied(): void
    {
        $this->registry->register($this->createTool('dangerous', true));

        $humanLoop = $this->createMock(HumanLoopInterface::class);
        $humanLoop->method('requestApproval')->willReturn(false);

        $this->executor->setHumanLoop($humanLoop);

        $toolCall = new ToolCall('call_123', 'dangerous', ['input' => 'data']);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isFailure());
        $this->assertStringContainsString('denied', $result->getError());
    }

    public function testExecuteWithApprovalRequiredNoHandler(): void
    {
        $this->registry->register($this->createTool('dangerous', true));

        $toolCall = new ToolCall('call_123', 'dangerous', ['input' => 'data']);

        $this->expectException(HumanApprovalException::class);

        $this->executor->execute($toolCall);
    }

    public function testExecuteWithApprovalSkipped(): void
    {
        $this->registry->register($this->createTool('dangerous', true));
        $this->executor->setSkipApproval(true);

        $toolCall = new ToolCall('call_123', 'dangerous', ['input' => 'data']);

        $result = $this->executor->execute($toolCall);

        $this->assertTrue($result->isSuccess());
    }

    public function testExecuteMany(): void
    {
        $this->registry->register($this->createTool('tool1'));
        $this->registry->register($this->createTool('tool2'));

        $toolCalls = [
            new ToolCall('call_1', 'tool1', ['input' => 'a']),
            new ToolCall('call_2', 'tool2', ['input' => 'b']),
        ];

        $results = $this->executor->executeMany($toolCalls);

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]->isSuccess());
        $this->assertTrue($results[1]->isSuccess());
    }

    public function testExecuteManyParallel(): void
    {
        $this->registry->register($this->createTool('tool1'));
        $this->registry->register($this->createTool('tool2'));

        $toolCalls = [
            new ToolCall('call_1', 'tool1', ['input' => 'a']),
            new ToolCall('call_2', 'tool2', ['input' => 'b']),
        ];

        $results = $this->executor->executeManyParallel($toolCalls);

        $this->assertCount(2, $results);
    }

    public function testExecuteByName(): void
    {
        $this->registry->register($this->createTool('calculator'));

        $result = $this->executor->executeByName('calculator', ['input' => '2+2']);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('calculator', $result->getToolName());
    }

    public function testExecuteByNameWithCustomCallId(): void
    {
        $this->registry->register($this->createTool('tool'));

        $result = $this->executor->executeByName('tool', ['input' => 'x'], 'custom_id');

        $this->assertSame('custom_id', $result->getToolCallId());
    }

    public function testCanExecute(): void
    {
        $tool = new class extends AbstractTool {
            protected string $name = 'validated';
            protected string $description = 'Validated tool';
            protected array $parameters = [
                'type' => 'object',
                'properties' => [
                    'required' => ['type' => 'string'],
                ],
                'required' => ['required'],
            ];

            protected function handle(array $arguments)
            {
                return null;
            }
        };

        $this->registry->register($tool);

        $validCall = new ToolCall('call_1', 'validated', ['required' => 'value']);
        $invalidCall = new ToolCall('call_2', 'validated', []);
        $unknownCall = new ToolCall('call_3', 'unknown', []);

        $this->assertTrue($this->executor->canExecute($validCall));
        $this->assertFalse($this->executor->canExecute($invalidCall));
        $this->assertFalse($this->executor->canExecute($unknownCall));
    }

    public function testGetValidationErrors(): void
    {
        $tool = new class extends AbstractTool {
            protected string $name = 'tool';
            protected string $description = 'Tool';
            protected array $parameters = [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string'],
                ],
                'required' => ['field'],
            ];

            protected function handle(array $arguments)
            {
                return null;
            }
        };

        $this->registry->register($tool);

        $toolCall = new ToolCall('call_1', 'tool', []);

        $errors = $this->executor->getValidationErrors($toolCall);

        $this->assertNotEmpty($errors);
    }

    public function testGetValidationErrorsForUnknownTool(): void
    {
        $toolCall = new ToolCall('call_1', 'unknown', []);

        $errors = $this->executor->getValidationErrors($toolCall);

        $this->assertStringContainsString('not found', $errors[0]);
    }

    public function testGetRegistry(): void
    {
        $this->assertSame($this->registry, $this->executor->getRegistry());
    }

    public function testGetValidator(): void
    {
        $this->assertInstanceOf(ToolValidator::class, $this->executor->getValidator());
    }

    public function testWithTools(): void
    {
        $tools = [
            $this->createTool('tool1'),
            $this->createTool('tool2'),
        ];

        $executor = ToolExecutor::withTools($tools);

        $this->assertTrue($executor->getRegistry()->has('tool1'));
        $this->assertTrue($executor->getRegistry()->has('tool2'));
    }
}
