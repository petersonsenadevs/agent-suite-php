<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools\Todo;

use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Tools\Todo\TodoWriteTool;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\Todo\TodoWriteTool
 */
class TodoWriteToolTest extends TestCase
{
    private TodoWriteTool $tool;

    protected function setUp(): void
    {
        $this->tool = new TodoWriteTool();
    }

    public function testGetName(): void
    {
        $this->assertSame('TodoWrite', $this->tool->getName());
    }

    public function testGetDescription(): void
    {
        $description = $this->tool->getDescription();
        $this->assertStringContainsString('task list', $description);
        $this->assertStringContainsString('pending', $description);
        $this->assertStringContainsString('in_progress', $description);
        $this->assertStringContainsString('completed', $description);
    }

    public function testGetParameters(): void
    {
        $params = $this->tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('todos', $params['properties']);
        $this->assertSame('array', $params['properties']['todos']['type']);
    }

    public function testRequiresApproval(): void
    {
        $this->assertFalse($this->tool->requiresApproval());
    }

    public function testExecuteWithValidTodos(): void
    {
        $result = $this->tool->execute([
            'todos' => [
                [
                    'content' => 'Create file',
                    'activeForm' => 'Creating file',
                    'status' => 'pending',
                ],
                [
                    'content' => 'Edit config',
                    'activeForm' => 'Editing config',
                    'status' => 'in_progress',
                ],
                [
                    'content' => 'Run tests',
                    'activeForm' => 'Running tests',
                    'status' => 'completed',
                ],
            ],
        ]);

        $this->assertTrue($result->isSuccess());

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertSame(1, $data['counts']['pending']);
        $this->assertSame(1, $data['counts']['in_progress']);
        $this->assertSame(1, $data['counts']['completed']);
        $this->assertCount(3, $data['todos']);
    }

    public function testExecuteWithEmptyTodos(): void
    {
        $result = $this->tool->execute([
            'todos' => [],
        ]);

        $this->assertTrue($result->isSuccess());

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertSame('No todos provided', $data['error']);
    }

    public function testExecuteWithoutTodos(): void
    {
        $result = $this->tool->execute([]);

        $this->assertTrue($result->isSuccess());

        $data = $result->getResult();
        $this->assertFalse($data['success']);
    }

    public function testExecuteStoresTodosInternally(): void
    {
        $this->tool->execute([
            'todos' => [
                [
                    'content' => 'Task 1',
                    'activeForm' => 'Doing Task 1',
                    'status' => 'pending',
                ],
            ],
        ]);

        $stored = $this->tool->getStoredTodos();
        $this->assertCount(1, $stored);
        $this->assertSame('Task 1', $stored[0]['content']);
    }

    public function testClearStoredTodos(): void
    {
        $this->tool->execute([
            'todos' => [
                [
                    'content' => 'Task 1',
                    'activeForm' => 'Doing Task 1',
                    'status' => 'pending',
                ],
            ],
        ]);

        $this->assertNotEmpty($this->tool->getStoredTodos());

        $this->tool->clearStoredTodos();

        $this->assertEmpty($this->tool->getStoredTodos());
    }

    public function testExecuteWithMiddlewareIntegration(): void
    {
        $middleware = new TodoMiddleware(new ArrayOutput());
        $tool = new TodoWriteTool($middleware);

        $tool->execute([
            'todos' => [
                [
                    'content' => 'Task A',
                    'activeForm' => 'Doing Task A',
                    'status' => 'pending',
                ],
                [
                    'content' => 'Task B',
                    'activeForm' => 'Doing Task B',
                    'status' => 'completed',
                ],
            ],
        ]);

        $todos = $middleware->getTodos();
        $this->assertCount(2, $todos);
    }

    public function testSetMiddleware(): void
    {
        $middleware = new TodoMiddleware(new ArrayOutput());

        $this->assertNull($this->tool->getMiddleware());

        $this->tool->setMiddleware($middleware);

        $this->assertSame($middleware, $this->tool->getMiddleware());
    }

    public function testExecuteWithInvalidStatus(): void
    {
        $result = $this->tool->execute([
            'todos' => [
                [
                    'content' => 'Task',
                    'activeForm' => 'Doing Task',
                    'status' => 'invalid_status',
                ],
            ],
        ]);

        $this->assertTrue($result->isSuccess());

        $data = $result->getResult();
        // Invalid status should default to 'pending'
        $this->assertSame('pending', $data['todos'][0]['status']);
    }

    public function testExecuteTrimsContent(): void
    {
        $result = $this->tool->execute([
            'todos' => [
                [
                    'content' => '  Task with spaces  ',
                    'activeForm' => '  Doing task  ',
                    'status' => 'pending',
                ],
            ],
        ]);

        $data = $result->getResult();
        $this->assertSame('Task with spaces', $data['todos'][0]['content']);
        $this->assertSame('Doing task', $data['todos'][0]['activeForm']);
    }

    public function testExecuteSkipsIncompleteTodos(): void
    {
        $result = $this->tool->execute([
            'todos' => [
                [
                    'content' => 'Valid task',
                    'activeForm' => 'Doing valid task',
                    'status' => 'pending',
                ],
                [
                    'content' => 'Missing status and activeForm',
                    // Missing 'status' and 'activeForm'
                ],
                [
                    'status' => 'pending',
                    // Missing 'content' and 'activeForm'
                ],
            ],
        ]);

        $data = $result->getResult();
        $this->assertCount(1, $data['todos']);
        $this->assertSame('Valid task', $data['todos'][0]['content']);
    }

    public function testMessageFormat(): void
    {
        $result = $this->tool->execute([
            'todos' => [
                ['content' => 'A', 'activeForm' => 'Doing A', 'status' => 'pending'],
                ['content' => 'B', 'activeForm' => 'Doing B', 'status' => 'pending'],
                ['content' => 'C', 'activeForm' => 'Doing C', 'status' => 'in_progress'],
                ['content' => 'D', 'activeForm' => 'Doing D', 'status' => 'completed'],
                ['content' => 'E', 'activeForm' => 'Doing E', 'status' => 'completed'],
            ],
        ]);

        $data = $result->getResult();
        $this->assertStringContainsString('2 pending', $data['message']);
        $this->assertStringContainsString('1 in progress', $data['message']);
        $this->assertStringContainsString('2 completed', $data['message']);
    }

    public function testMiddlewareUpdatesWhenConnected(): void
    {
        $middleware = new TodoMiddleware(new ArrayOutput(), autoRender: false);
        $tool = new TodoWriteTool($middleware);

        // First update
        $tool->execute([
            'todos' => [
                ['content' => 'Task 1', 'activeForm' => 'Doing 1', 'status' => 'pending'],
                ['content' => 'Task 2', 'activeForm' => 'Doing 2', 'status' => 'pending'],
            ],
        ]);

        $counts = $middleware->getManager()->countByStatus();
        $this->assertSame(2, $counts['pending']);
        $this->assertSame(0, $counts['in_progress']);

        // Second update - start task 1
        $tool->execute([
            'todos' => [
                ['content' => 'Task 1', 'activeForm' => 'Doing 1', 'status' => 'in_progress'],
                ['content' => 'Task 2', 'activeForm' => 'Doing 2', 'status' => 'pending'],
            ],
        ]);

        $counts = $middleware->getManager()->countByStatus();
        $this->assertSame(1, $counts['pending']);
        $this->assertSame(1, $counts['in_progress']);

        // Third update - complete task 1
        $tool->execute([
            'todos' => [
                ['content' => 'Task 1', 'activeForm' => 'Doing 1', 'status' => 'completed'],
                ['content' => 'Task 2', 'activeForm' => 'Doing 2', 'status' => 'in_progress'],
            ],
        ]);

        $counts = $middleware->getManager()->countByStatus();
        $this->assertSame(0, $counts['pending']);
        $this->assertSame(1, $counts['in_progress']);
        $this->assertSame(1, $counts['completed']);
    }

    public function testToOpenAIFormat(): void
    {
        $format = $this->tool->toOpenAIFormat();

        $this->assertSame('function', $format['type']);
        $this->assertSame('TodoWrite', $format['function']['name']);
        $this->assertArrayHasKey('parameters', $format['function']);
    }

    public function testToAnthropicFormat(): void
    {
        $format = $this->tool->toAnthropicFormat();

        $this->assertSame('TodoWrite', $format['name']);
        $this->assertArrayHasKey('input_schema', $format);
    }
}
