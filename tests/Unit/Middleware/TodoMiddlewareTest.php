<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Message;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Middleware\Todo\NullOutput;
use AgentPHP\Middleware\Todo\TodoItem;
use AgentPHP\Middleware\TodoMiddleware;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\TodoMiddleware
 */
class TodoMiddlewareTest extends TestCase
{
    public function testConstruction(): void
    {
        $middleware = new TodoMiddleware();

        $this->assertInstanceOf(TodoMiddleware::class, $middleware);
        $this->assertNotNull($middleware->getManager());
    }

    public function testConstructionWithOutput(): void
    {
        $output = new NullOutput();
        $middleware = new TodoMiddleware($output);

        $this->assertSame($output, $middleware->getManager()->getOutput());
    }

    public function testConsoleFactory(): void
    {
        $middleware = TodoMiddleware::console();

        $this->assertInstanceOf(TodoMiddleware::class, $middleware);
    }

    public function testSilentFactory(): void
    {
        $middleware = TodoMiddleware::silent();

        $this->assertInstanceOf(TodoMiddleware::class, $middleware);
        $this->assertInstanceOf(NullOutput::class, $middleware->getManager()->getOutput());
    }

    public function testProcess(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $request = Request::fromString('Hello');
        $response = Response::text('World');

        $result = $middleware->process($request, fn ($r) => $response);

        $this->assertSame($response, $result);
    }

    public function testProcessPassesRequestThrough(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $request = Request::chat([Message::user('Test')]);
        $capturedRequest = null;

        $middleware->process($request, function ($r) use (&$capturedRequest) {
            $capturedRequest = $r;

            return Response::text('Response');
        });

        $this->assertSame($request, $capturedRequest);
    }

    public function testSetOutput(): void
    {
        $middleware = new TodoMiddleware();
        $output = new ArrayOutput();

        $result = $middleware->setOutput($output);

        $this->assertSame($middleware, $result);
        $this->assertSame($output, $middleware->getManager()->getOutput());
    }

    public function testSetAutoRender(): void
    {
        $middleware = new TodoMiddleware();

        $result = $middleware->setAutoRender(false);

        $this->assertSame($middleware, $result);
    }

    public function testAddTodo(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $item = $middleware->addTodo('Run tests', 'Running tests');

        $this->assertInstanceOf(TodoItem::class, $item);
        $this->assertSame('Run tests', $item->getContent());
        $this->assertCount(1, $middleware->getTodos());
    }

    public function testStartTodo(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());
        $item = $middleware->addTodo('Task', 'Tasking');

        $started = $middleware->startTodo($item->getId());

        $this->assertTrue($started->isInProgress());
    }

    public function testCompleteTodo(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());
        $item = $middleware->addTodo('Task', 'Tasking');

        $completed = $middleware->completeTodo($item->getId());

        $this->assertTrue($completed->isCompleted());
    }

    public function testUpdateTodos(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $result = $middleware->updateTodos([
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'pending'],
            ['id' => 'todo_2', 'content' => 'Task 2', 'activeForm' => 'Tasking 2', 'status' => 'completed'],
        ]);

        $this->assertSame($middleware, $result);
        $this->assertCount(2, $middleware->getTodos());
    }

    public function testGetTodos(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());
        $middleware->addTodo('Task 1', 'Tasking 1');
        $middleware->addTodo('Task 2', 'Tasking 2');

        $todos = $middleware->getTodos();

        $this->assertCount(2, $todos);
        $this->assertContainsOnlyInstancesOf(TodoItem::class, $todos);
    }

    public function testToArray(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());
        $middleware->addTodo('Task', 'Tasking');

        $array = $middleware->toArray();

        $this->assertIsArray($array);
        $this->assertCount(1, $array);
        $this->assertArrayHasKey('content', $array[0]);
    }

    public function testClear(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());
        $middleware->addTodo('Task', 'Tasking');

        $result = $middleware->clear();

        $this->assertSame($middleware, $result);
        $this->assertCount(0, $middleware->getTodos());
    }

    public function testRender(): void
    {
        $output = new ArrayOutput();
        $middleware = new TodoMiddleware($output);
        $middleware->addTodo('Task', 'Tasking');

        $result = $middleware->render();

        $this->assertSame($middleware, $result);
        $this->assertCount(1, $output->getTodos());
    }

    public function testSetTodoExtractor(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $result = $middleware->setTodoExtractor(function ($data, $type) {
            return null;
        });

        $this->assertSame($middleware, $result);
    }

    public function testCustomTodoExtractor(): void
    {
        $middleware = new TodoMiddleware(new NullOutput());

        $middleware->setTodoExtractor(function ($data, $type) {
            if ($type === 'request') {
                return [
                    ['id' => 'extracted_1', 'content' => 'Extracted', 'activeForm' => 'Extracting', 'status' => 'pending'],
                ];
            }

            return null;
        });

        $request = Request::fromString('Hello');
        $middleware->process($request, fn ($r) => Response::text('World'));

        $this->assertCount(1, $middleware->getTodos());
        $this->assertTrue($middleware->getManager()->hasTodo('extracted_1'));
    }

    public function testAutoRenderEnabled(): void
    {
        $output = new ArrayOutput();
        $middleware = new TodoMiddleware($output, autoRender: true);

        $middleware->addTodo('Task', 'Tasking');

        // After adding with autoRender, render should have been called
        $this->assertCount(1, $output->getTodos());
    }

    public function testAutoRenderDisabled(): void
    {
        $output = new ArrayOutput();
        $middleware = new TodoMiddleware($output, autoRender: false);

        $middleware->addTodo('Task', 'Tasking');

        // Without autoRender, getTodos from output should be empty
        // (only added event, no render call)
        $this->assertCount(0, $output->getTodos());

        // But the manager should have the todo
        $this->assertCount(1, $middleware->getTodos());
    }

    public function testGetManager(): void
    {
        $middleware = new TodoMiddleware();

        $manager = $middleware->getManager();

        $this->assertNotNull($manager);
    }
}
