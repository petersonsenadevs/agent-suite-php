<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

/**
 * Interface for todo list output handlers.
 *
 * Implementations of this interface handle the visual rendering
 * of todo items across different environments (CLI, Web, API).
 */
interface TodoOutputInterface
{
    /**
     * Called when a new todo item is added.
     *
     * @param TodoItem $item The newly added item
     */
    public function onTodoAdded(TodoItem $item): void;

    /**
     * Called when a todo item is started.
     *
     * @param TodoItem $item The started item
     */
    public function onTodoStarted(TodoItem $item): void;

    /**
     * Called when a todo item is completed.
     *
     * @param TodoItem $item The completed item
     */
    public function onTodoCompleted(TodoItem $item): void;

    /**
     * Renders the complete todo list.
     *
     * @param TodoItem[] $todos Array of all todo items
     */
    public function render(array $todos): void;

    /**
     * Clears the output display.
     */
    public function clear(): void;
}
