<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

/**
 * Array output handler that collects events.
 *
 * Useful for testing, web APIs, or when you need
 * to process todo events programmatically.
 */
class ArrayOutput implements TodoOutputInterface
{
    /** @var array Collected events */
    private array $events = [];

    /** @var TodoItem[] Current todos snapshot */
    private array $todos = [];

    /**
     * {@inheritdoc}
     */
    public function onTodoAdded(TodoItem $item): void
    {
        $this->events[] = [
            'type' => 'added',
            'item' => $item->toArray(),
            'timestamp' => microtime(true),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoStarted(TodoItem $item): void
    {
        $this->events[] = [
            'type' => 'started',
            'item' => $item->toArray(),
            'timestamp' => microtime(true),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoCompleted(TodoItem $item): void
    {
        $this->events[] = [
            'type' => 'completed',
            'item' => $item->toArray(),
            'timestamp' => microtime(true),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function render(array $todos): void
    {
        $this->todos = $todos;
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        $this->events = [];
        $this->todos = [];
    }

    /**
     * Gets all collected events.
     *
     * @return array
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    /**
     * Gets events of a specific type.
     *
     * @param string $type Event type (added, started, completed)
     *
     * @return array
     */
    public function getEventsByType(string $type): array
    {
        return array_filter(
            $this->events,
            fn ($event) => $event['type'] === $type
        );
    }

    /**
     * Gets the last rendered todos.
     *
     * @return TodoItem[]
     */
    public function getTodos(): array
    {
        return $this->todos;
    }

    /**
     * Gets the event count.
     *
     * @return int
     */
    public function getEventCount(): int
    {
        return count($this->events);
    }

    /**
     * Checks if an event of type exists for a todo ID.
     *
     * @param string $type Event type
     * @param string $todoId Todo ID
     *
     * @return bool
     */
    public function hasEvent(string $type, string $todoId): bool
    {
        foreach ($this->events as $event) {
            if ($event['type'] === $type && $event['item']['id'] === $todoId) {
                return true;
            }
        }

        return false;
    }
}
