<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

use InvalidArgumentException;

/**
 * Manages a collection of todo items.
 *
 * The TodoManager is responsible for tracking todo items,
 * managing their state transitions, and notifying outputs.
 */
class TodoManager
{
    /** @var TodoItem[] Indexed by ID */
    private array $todos = [];

    /** @var TodoOutputInterface|null Optional output handler */
    private ?TodoOutputInterface $output;

    /**
     * Creates a new TodoManager.
     *
     * @param TodoOutputInterface|null $output Optional output handler
     */
    public function __construct(?TodoOutputInterface $output = null)
    {
        $this->output = $output;
    }

    /**
     * Sets the output handler.
     *
     * @param TodoOutputInterface|null $output The output handler
     *
     * @return self
     */
    public function setOutput(?TodoOutputInterface $output): self
    {
        $this->output = $output;

        return $this;
    }

    /**
     * Gets the output handler.
     *
     * @return TodoOutputInterface|null
     */
    public function getOutput(): ?TodoOutputInterface
    {
        return $this->output;
    }

    /**
     * Adds a new todo item.
     *
     * @param string $content The task description (imperative form)
     * @param string $activeForm The active form description (present continuous)
     *
     * @return TodoItem The created item
     */
    public function addTodo(string $content, string $activeForm): TodoItem
    {
        $item = new TodoItem($content, $activeForm);
        $this->todos[$item->getId()] = $item;

        if ($this->output !== null) {
            $this->output->onTodoAdded($item);
        }

        return $item;
    }

    /**
     * Adds a TodoItem directly.
     *
     * @param TodoItem $item The item to add
     *
     * @return self
     */
    public function add(TodoItem $item): self
    {
        $this->todos[$item->getId()] = $item;

        if ($this->output !== null) {
            $this->output->onTodoAdded($item);
        }

        return $this;
    }

    /**
     * Starts a todo item (sets status to in_progress).
     *
     * @param string $id The todo ID
     *
     * @throws InvalidArgumentException If todo not found
     *
     * @return TodoItem The updated item
     */
    public function startTodo(string $id): TodoItem
    {
        if (!isset($this->todos[$id])) {
            throw new InvalidArgumentException("Todo not found: {$id}");
        }

        $item = $this->todos[$id]->start();
        $this->todos[$id] = $item;

        if ($this->output !== null) {
            $this->output->onTodoStarted($item);
        }

        return $item;
    }

    /**
     * Completes a todo item.
     *
     * @param string $id The todo ID
     *
     * @throws InvalidArgumentException If todo not found
     *
     * @return TodoItem The updated item
     */
    public function completeTodo(string $id): TodoItem
    {
        if (!isset($this->todos[$id])) {
            throw new InvalidArgumentException("Todo not found: {$id}");
        }

        $item = $this->todos[$id]->complete();
        $this->todos[$id] = $item;

        if ($this->output !== null) {
            $this->output->onTodoCompleted($item);
        }

        return $item;
    }

    /**
     * Gets a todo item by ID.
     *
     * @param string $id The todo ID
     *
     * @return TodoItem|null The item or null if not found
     */
    public function getTodo(string $id): ?TodoItem
    {
        return $this->todos[$id] ?? null;
    }

    /**
     * Checks if a todo exists.
     *
     * @param string $id The todo ID
     *
     * @return bool
     */
    public function hasTodo(string $id): bool
    {
        return isset($this->todos[$id]);
    }

    /**
     * Gets all todo items.
     *
     * @return TodoItem[]
     */
    public function getTodos(): array
    {
        return array_values($this->todos);
    }

    /**
     * Gets all pending todo items.
     *
     * @return TodoItem[]
     */
    public function getPending(): array
    {
        return array_values(array_filter(
            $this->todos,
            fn (TodoItem $item) => $item->isPending()
        ));
    }

    /**
     * Gets all in-progress todo items.
     *
     * @return TodoItem[]
     */
    public function getInProgress(): array
    {
        return array_values(array_filter(
            $this->todos,
            fn (TodoItem $item) => $item->isInProgress()
        ));
    }

    /**
     * Gets all completed todo items.
     *
     * @return TodoItem[]
     */
    public function getCompleted(): array
    {
        return array_values(array_filter(
            $this->todos,
            fn (TodoItem $item) => $item->isCompleted()
        ));
    }

    /**
     * Gets the count of todos.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->todos);
    }

    /**
     * Gets the count by status.
     *
     * @return array{pending: int, in_progress: int, completed: int}
     */
    public function countByStatus(): array
    {
        return [
            'pending' => count($this->getPending()),
            'in_progress' => count($this->getInProgress()),
            'completed' => count($this->getCompleted()),
        ];
    }

    /**
     * Removes a todo item.
     *
     * @param string $id The todo ID
     *
     * @return self
     */
    public function removeTodo(string $id): self
    {
        unset($this->todos[$id]);

        return $this;
    }

    /**
     * Clears all todo items.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->todos = [];

        if ($this->output !== null) {
            $this->output->clear();
        }

        return $this;
    }

    /**
     * Updates todos from an array (typically from TodoWrite tool).
     *
     * @param array $todosData Array of todo data
     *
     * @return self
     */
    public function updateFromArray(array $todosData): self
    {
        // Track which IDs are in the new data
        $newIds = [];

        foreach ($todosData as $data) {
            $item = TodoItem::fromArray($data);
            $id = $item->getId();
            $newIds[] = $id;

            // Check if this is a status update
            $existing = $this->todos[$id] ?? null;

            if ($existing === null) {
                // New item
                $this->todos[$id] = $item;

                if ($this->output !== null) {
                    $this->output->onTodoAdded($item);
                }
            } else {
                // Update existing
                $oldStatus = $existing->getStatus();
                $newStatus = $item->getStatus();

                if ($oldStatus !== $newStatus) {
                    // Apply status transition
                    if ($newStatus === TodoItem::STATUS_IN_PROGRESS) {
                        $this->todos[$id] = $existing->start();

                        if ($this->output !== null) {
                            $this->output->onTodoStarted($this->todos[$id]);
                        }
                    } elseif ($newStatus === TodoItem::STATUS_COMPLETED) {
                        $this->todos[$id] = $existing->complete();

                        if ($this->output !== null) {
                            $this->output->onTodoCompleted($this->todos[$id]);
                        }
                    }
                } else {
                    // Update content if changed
                    if ($existing->getContent() !== $item->getContent()) {
                        $this->todos[$id] = $existing->withContent(
                            $item->getContent(),
                            $item->getActiveForm()
                        );
                    }
                }
            }
        }

        // Remove items not in the new data
        foreach (array_keys($this->todos) as $id) {
            if (!in_array($id, $newIds, true)) {
                unset($this->todos[$id]);
            }
        }

        return $this;
    }

    /**
     * Renders the current todos via the output handler.
     *
     * @return self
     */
    public function render(): self
    {
        if ($this->output !== null) {
            $this->output->render($this->getTodos());
        }

        return $this;
    }

    /**
     * Converts all todos to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return array_map(
            fn (TodoItem $item) => $item->toArray(),
            $this->getTodos()
        );
    }
}
