<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware\Todo;

use AgentPHP\Middleware\Todo\TodoItem;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\Todo\TodoItem
 */
class TodoItemTest extends TestCase
{
    public function testConstruction(): void
    {
        $item = new TodoItem('Run tests', 'Running tests');

        $this->assertNotEmpty($item->getId());
        $this->assertSame('Run tests', $item->getContent());
        $this->assertSame('Running tests', $item->getActiveForm());
        $this->assertSame(TodoItem::STATUS_PENDING, $item->getStatus());
        $this->assertTrue($item->isPending());
        $this->assertFalse($item->isInProgress());
        $this->assertFalse($item->isCompleted());
    }

    public function testConstructionWithCustomId(): void
    {
        $item = new TodoItem('Task', 'Tasking', TodoItem::STATUS_PENDING, 'custom_id');

        $this->assertSame('custom_id', $item->getId());
    }

    public function testConstructionWithStatus(): void
    {
        $item = new TodoItem('Task', 'Tasking', TodoItem::STATUS_IN_PROGRESS);

        $this->assertSame(TodoItem::STATUS_IN_PROGRESS, $item->getStatus());
        $this->assertTrue($item->isInProgress());
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 'test_123',
            'content' => 'Fix bug',
            'activeForm' => 'Fixing bug',
            'status' => TodoItem::STATUS_COMPLETED,
        ];

        $item = TodoItem::fromArray($data);

        $this->assertSame('test_123', $item->getId());
        $this->assertSame('Fix bug', $item->getContent());
        $this->assertSame('Fixing bug', $item->getActiveForm());
        $this->assertSame(TodoItem::STATUS_COMPLETED, $item->getStatus());
    }

    public function testFromArrayWithSnakeCase(): void
    {
        $data = [
            'content' => 'Fix bug',
            'active_form' => 'Fixing bug',
        ];

        $item = TodoItem::fromArray($data);

        $this->assertSame('Fixing bug', $item->getActiveForm());
    }

    public function testStart(): void
    {
        $item = new TodoItem('Task', 'Tasking');
        $started = $item->start();

        // Original unchanged (immutable)
        $this->assertTrue($item->isPending());

        // New item is in progress
        $this->assertTrue($started->isInProgress());
        $this->assertNotNull($started->getStartedAt());
        $this->assertSame($item->getId(), $started->getId());
    }

    public function testComplete(): void
    {
        $item = new TodoItem('Task', 'Tasking');
        $completed = $item->complete();

        // Original unchanged (immutable)
        $this->assertTrue($item->isPending());

        // New item is completed
        $this->assertTrue($completed->isCompleted());
        $this->assertNotNull($completed->getCompletedAt());
        $this->assertNotNull($completed->getStartedAt()); // Auto-set if not started
    }

    public function testCompleteFromInProgress(): void
    {
        $item = new TodoItem('Task', 'Tasking');
        $started = $item->start();
        $completed = $started->complete();

        $this->assertTrue($completed->isCompleted());
        $this->assertNotNull($completed->getStartedAt());
        $this->assertNotNull($completed->getCompletedAt());
    }

    public function testWithContent(): void
    {
        $item = new TodoItem('Old task', 'Old active');
        $updated = $item->withContent('New task', 'New active');

        // Original unchanged
        $this->assertSame('Old task', $item->getContent());

        // New item has new content
        $this->assertSame('New task', $updated->getContent());
        $this->assertSame('New active', $updated->getActiveForm());
    }

    public function testWithContentWithoutActiveForm(): void
    {
        $item = new TodoItem('Old task', 'Old active');
        $updated = $item->withContent('New task');

        $this->assertSame('New task', $updated->getContent());
        $this->assertSame('Old active', $updated->getActiveForm());
    }

    public function testToArray(): void
    {
        $item = new TodoItem('Task', 'Tasking', TodoItem::STATUS_PENDING, 'test_id');

        $array = $item->toArray();

        $this->assertSame('test_id', $array['id']);
        $this->assertSame('Task', $array['content']);
        $this->assertSame('Tasking', $array['activeForm']);
        $this->assertSame(TodoItem::STATUS_PENDING, $array['status']);
        $this->assertArrayHasKey('createdAt', $array);
        $this->assertNull($array['startedAt']);
        $this->assertNull($array['completedAt']);
    }

    public function testGetDisplayText(): void
    {
        $item = new TodoItem('Run tests', 'Running tests');

        // Pending shows content
        $this->assertSame('Run tests', $item->getDisplayText());

        // In progress shows active form
        $started = $item->start();
        $this->assertSame('Running tests', $started->getDisplayText());

        // Completed shows content
        $completed = $started->complete();
        $this->assertSame('Run tests', $completed->getDisplayText());
    }

    public function testGetCreatedAt(): void
    {
        $item = new TodoItem('Task', 'Tasking');

        $this->assertNotNull($item->getCreatedAt());
        $this->assertInstanceOf(\DateTimeInterface::class, $item->getCreatedAt());
    }

    public function testIdGeneration(): void
    {
        $item1 = new TodoItem('Task 1', 'Tasking 1');
        $item2 = new TodoItem('Task 2', 'Tasking 2');

        $this->assertNotSame($item1->getId(), $item2->getId());
        $this->assertStringStartsWith('todo_', $item1->getId());
        $this->assertStringStartsWith('todo_', $item2->getId());
    }
}
