<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

/**
 * Null output handler that does nothing.
 *
 * Used when no output is desired, such as in tests
 * or when todos are tracked silently.
 */
class NullOutput implements TodoOutputInterface
{
    /**
     * {@inheritdoc}
     */
    public function onTodoAdded(TodoItem $item): void
    {
        // Do nothing
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoStarted(TodoItem $item): void
    {
        // Do nothing
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoCompleted(TodoItem $item): void
    {
        // Do nothing
    }

    /**
     * {@inheritdoc}
     */
    public function render(array $todos): void
    {
        // Do nothing
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        // Do nothing
    }
}
