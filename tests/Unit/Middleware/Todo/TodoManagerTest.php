<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware\Todo;

use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Middleware\Todo\TodoItem;
use AgentPHP\Middleware\Todo\TodoManager;
use AgentPHP\Middleware\Todo\NullOutput;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\Todo\TodoManager
 */
class TodoManagerTest extends TestCase
{
    public function testConstruction(): void
    {
        $manager = new TodoManager();

        $this->assertSame(0, $manager->count());
        $this->assertSame([], $manager->getTodos());
    }

    public function testConstructionWithOutput(): void
    {
        $output = new NullOutput();
        $manager = new TodoManager($output);

        $this->assertSame($output, $manager->getOutput());
    }

    public function testSetOutput(): void
    {
        $manager = new TodoManager();
        $output = new NullOutput();

        $result = $manager->setOutput($output);

        $this->assertSame($manager, $result);
        $this->assertSame($output, $manager->getOutput());
    }

    public function testAddTodo(): void
    {
        $manager = new TodoManager();

        $item = $manager->addTodo('Run tests', 'Running tests');

        $this->assertInstanceOf(TodoItem::class, $item);
        $this->assertSame('Run tests', $item->getContent());
        $this->assertSame('Running tests', $item->getActiveForm());
        $this->assertSame(1, $manager->count());
    }

    public function testAdd(): void
    {
        $manager = new TodoManager();
        $item = new TodoItem('Task', 'Tasking');

        $result = $manager->add($item);

        $this->assertSame($manager, $result);
        $this->assertSame(1, $manager->count());
        $this->assertTrue($manager->hasTodo($item->getId()));
    }

    public function testStartTodo(): void
    {
        $manager = new TodoManager();
        $item = $manager->addTodo('Task', 'Tasking');

        $started = $manager->startTodo($item->getId());

        $this->assertTrue($started->isInProgress());
        $this->assertTrue($manager->getTodo($item->getId())->isInProgress());
    }

    public function testStartTodoNotFound(): void
    {
        $manager = new TodoManager();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Todo not found: nonexistent');

        $manager->startTodo('nonexistent');
    }

    public function testCompleteTodo(): void
    {
        $manager = new TodoManager();
        $item = $manager->addTodo('Task', 'Tasking');

        $completed = $manager->completeTodo($item->getId());

        $this->assertTrue($completed->isCompleted());
        $this->assertTrue($manager->getTodo($item->getId())->isCompleted());
    }

    public function testCompleteTodoNotFound(): void
    {
        $manager = new TodoManager();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Todo not found: nonexistent');

        $manager->completeTodo('nonexistent');
    }

    public function testGetTodo(): void
    {
        $manager = new TodoManager();
        $item = $manager->addTodo('Task', 'Tasking');

        $retrieved = $manager->getTodo($item->getId());

        $this->assertSame($item->getId(), $retrieved->getId());
    }

    public function testGetTodoNotFound(): void
    {
        $manager = new TodoManager();

        $result = $manager->getTodo('nonexistent');

        $this->assertNull($result);
    }

    public function testHasTodo(): void
    {
        $manager = new TodoManager();
        $item = $manager->addTodo('Task', 'Tasking');

        $this->assertTrue($manager->hasTodo($item->getId()));
        $this->assertFalse($manager->hasTodo('nonexistent'));
    }

    public function testGetTodos(): void
    {
        $manager = new TodoManager();
        $manager->addTodo('Task 1', 'Tasking 1');
        $manager->addTodo('Task 2', 'Tasking 2');

        $todos = $manager->getTodos();

        $this->assertCount(2, $todos);
        $this->assertContainsOnlyInstancesOf(TodoItem::class, $todos);
    }

    public function testGetPending(): void
    {
        $manager = new TodoManager();
        $item1 = $manager->addTodo('Task 1', 'Tasking 1');
        $item2 = $manager->addTodo('Task 2', 'Tasking 2');
        $manager->startTodo($item1->getId());

        $pending = $manager->getPending();

        $this->assertCount(1, $pending);
        $this->assertSame($item2->getId(), $pending[0]->getId());
    }

    public function testGetInProgress(): void
    {
        $manager = new TodoManager();
        $item1 = $manager->addTodo('Task 1', 'Tasking 1');
        $item2 = $manager->addTodo('Task 2', 'Tasking 2');
        $manager->startTodo($item1->getId());

        $inProgress = $manager->getInProgress();

        $this->assertCount(1, $inProgress);
        $this->assertSame($item1->getId(), $inProgress[0]->getId());
    }

    public function testGetCompleted(): void
    {
        $manager = new TodoManager();
        $item1 = $manager->addTodo('Task 1', 'Tasking 1');
        $item2 = $manager->addTodo('Task 2', 'Tasking 2');
        $manager->completeTodo($item1->getId());

        $completed = $manager->getCompleted();

        $this->assertCount(1, $completed);
        $this->assertSame($item1->getId(), $completed[0]->getId());
    }

    public function testCountByStatus(): void
    {
        $manager = new TodoManager();
        $item1 = $manager->addTodo('Task 1', 'Tasking 1');
        $item2 = $manager->addTodo('Task 2', 'Tasking 2');
        $item3 = $manager->addTodo('Task 3', 'Tasking 3');
        $manager->startTodo($item1->getId());
        $manager->completeTodo($item2->getId());

        $counts = $manager->countByStatus();

        $this->assertSame(1, $counts['pending']);
        $this->assertSame(1, $counts['in_progress']);
        $this->assertSame(1, $counts['completed']);
    }

    public function testRemoveTodo(): void
    {
        $manager = new TodoManager();
        $item = $manager->addTodo('Task', 'Tasking');

        $result = $manager->removeTodo($item->getId());

        $this->assertSame($manager, $result);
        $this->assertSame(0, $manager->count());
        $this->assertFalse($manager->hasTodo($item->getId()));
    }

    public function testClear(): void
    {
        $manager = new TodoManager();
        $manager->addTodo('Task 1', 'Tasking 1');
        $manager->addTodo('Task 2', 'Tasking 2');

        $result = $manager->clear();

        $this->assertSame($manager, $result);
        $this->assertSame(0, $manager->count());
    }

    public function testUpdateFromArray(): void
    {
        $manager = new TodoManager();

        $todosData = [
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'pending'],
            ['id' => 'todo_2', 'content' => 'Task 2', 'activeForm' => 'Tasking 2', 'status' => 'in_progress'],
        ];

        $manager->updateFromArray($todosData);

        $this->assertSame(2, $manager->count());
        $this->assertTrue($manager->hasTodo('todo_1'));
        $this->assertTrue($manager->hasTodo('todo_2'));
    }

    public function testUpdateFromArrayUpdatesStatus(): void
    {
        $output = new ArrayOutput();
        $manager = new TodoManager($output);

        // Add initial todo
        $manager->updateFromArray([
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'pending'],
        ]);

        // Update to in_progress
        $manager->updateFromArray([
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'in_progress'],
        ]);

        $todo = $manager->getTodo('todo_1');
        $this->assertTrue($todo->isInProgress());
        $this->assertTrue($output->hasEvent('started', 'todo_1'));
    }

    public function testUpdateFromArrayRemovesOldItems(): void
    {
        $manager = new TodoManager();

        $manager->updateFromArray([
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'pending'],
            ['id' => 'todo_2', 'content' => 'Task 2', 'activeForm' => 'Tasking 2', 'status' => 'pending'],
        ]);

        // Update with only one item
        $manager->updateFromArray([
            ['id' => 'todo_1', 'content' => 'Task 1', 'activeForm' => 'Tasking 1', 'status' => 'pending'],
        ]);

        $this->assertSame(1, $manager->count());
        $this->assertTrue($manager->hasTodo('todo_1'));
        $this->assertFalse($manager->hasTodo('todo_2'));
    }

    public function testRender(): void
    {
        $output = new ArrayOutput();
        $manager = new TodoManager($output);
        $manager->addTodo('Task', 'Tasking');

        $result = $manager->render();

        $this->assertSame($manager, $result);
        $this->assertCount(1, $output->getTodos());
    }

    public function testToArray(): void
    {
        $manager = new TodoManager();
        $manager->addTodo('Task 1', 'Tasking 1');
        $manager->addTodo('Task 2', 'Tasking 2');

        $array = $manager->toArray();

        $this->assertCount(2, $array);
        $this->assertSame('Task 1', $array[0]['content']);
        $this->assertSame('Task 2', $array[1]['content']);
    }

    public function testOutputNotificationsOnAdd(): void
    {
        $output = new ArrayOutput();
        $manager = new TodoManager($output);

        $item = $manager->addTodo('Task', 'Tasking');

        $this->assertTrue($output->hasEvent('added', $item->getId()));
    }

    public function testOutputNotificationsOnStart(): void
    {
        $output = new ArrayOutput();
        $manager = new TodoManager($output);
        $item = $manager->addTodo('Task', 'Tasking');

        $manager->startTodo($item->getId());

        $this->assertTrue($output->hasEvent('started', $item->getId()));
    }

    public function testOutputNotificationsOnComplete(): void
    {
        $output = new ArrayOutput();
        $manager = new TodoManager($output);
        $item = $manager->addTodo('Task', 'Tasking');

        $manager->completeTodo($item->getId());

        $this->assertTrue($output->hasEvent('completed', $item->getId()));
    }
}
