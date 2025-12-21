<?php

declare(strict_types=1);

namespace AgentPHP\Tools\Todo;

use AgentPHP\Middleware\Todo\TodoItem;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

/**
 * Tool for managing todo lists.
 *
 * This tool allows AI agents to create and manage structured task lists
 * during their execution. It integrates with the TodoMiddleware to provide
 * visual feedback on task progress.
 *
 * The agent can:
 * - Create new tasks with descriptions
 * - Update task status (pending, in_progress, completed)
 * - Track progress through complex multi-step operations
 */
class TodoWriteTool extends AbstractTool
{
    protected string $name = 'TodoWrite';

    protected string $description = <<<'DESC'
Use this tool to create and manage a structured task list for tracking progress.

When to use:
- Complex multi-step tasks (3+ steps)
- Tasks requiring planning or multiple operations
- When you want to show progress to the user

Task states:
- pending: Task not yet started
- in_progress: Currently working on (only ONE at a time)
- completed: Task finished successfully

Important:
- Each task needs 'content' (imperative: "Run tests") and 'activeForm' (continuous: "Running tests")
- Mark tasks complete IMMEDIATELY after finishing
- Only one task should be in_progress at any time
DESC;

    /** @var TodoMiddleware|null Reference to the middleware for direct updates */
    private ?TodoMiddleware $middleware = null;

    /** @var array Stored todos when no middleware is connected */
    private array $storedTodos = [];

    /**
     * Creates a new TodoWriteTool.
     *
     * @param TodoMiddleware|null $middleware Optional middleware for direct integration
     */
    public function __construct(?TodoMiddleware $middleware = null)
    {
        $this->middleware = $middleware;
    }

    /**
     * Sets the TodoMiddleware for direct integration.
     *
     * @param TodoMiddleware $middleware The middleware instance
     *
     * @return self
     */
    public function setMiddleware(TodoMiddleware $middleware): self
    {
        $this->middleware = $middleware;

        return $this;
    }

    /**
     * Gets the TodoMiddleware.
     *
     * @return TodoMiddleware|null
     */
    public function getMiddleware(): ?TodoMiddleware
    {
        return $this->middleware;
    }

    /**
     * Gets stored todos (when no middleware is connected).
     *
     * @return array
     */
    public function getStoredTodos(): array
    {
        return $this->storedTodos;
    }

    /**
     * Clears stored todos.
     *
     * @return self
     */
    public function clearStoredTodos(): self
    {
        $this->storedTodos = [];

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addArray(
                'todos',
                'The complete todo list with all tasks and their current status',
                ToolSchemaBuilder::objectItem(
                    [
                        'content' => [
                            'type' => 'string',
                            'description' => 'Task description in imperative form (e.g., "Create config file")',
                            'minLength' => 1,
                        ],
                        'activeForm' => [
                            'type' => 'string',
                            'description' => 'Task description in present continuous (e.g., "Creating config file")',
                            'minLength' => 1,
                        ],
                        'status' => [
                            'type' => 'string',
                            'description' => 'Current task status',
                            'enum' => ['pending', 'in_progress', 'completed'],
                        ],
                    ],
                    ['content', 'status', 'activeForm'],
                    'A single todo item'
                ),
                required: true,
                minItems: 1
            )
            ->additionalProperties(false)
            ->build();
    }

    /**
     * {@inheritdoc}
     */
    protected function handle(array $arguments): array
    {
        $todos = $arguments['todos'] ?? [];

        if (empty($todos)) {
            return [
                'success' => false,
                'error' => 'No todos provided',
                'todos' => [],
            ];
        }

        // Validate todos structure
        $validatedTodos = [];
        $inProgressCount = 0;

        foreach ($todos as $index => $todo) {
            if (!isset($todo['content']) || !isset($todo['status']) || !isset($todo['activeForm'])) {
                continue;
            }

            $status = $todo['status'];

            if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
                $status = 'pending';
            }

            if ($status === 'in_progress') {
                $inProgressCount++;
            }

            $validatedTodos[] = [
                'content' => trim($todo['content']),
                'activeForm' => trim($todo['activeForm']),
                'status' => $status,
            ];
        }

        // Store the todos
        $this->storedTodos = $validatedTodos;

        // Update middleware if connected
        if ($this->middleware !== null) {
            $this->middleware->updateTodos($validatedTodos);
        }

        // Count by status
        $counts = [
            'pending' => 0,
            'in_progress' => 0,
            'completed' => 0,
        ];

        foreach ($validatedTodos as $todo) {
            $counts[$todo['status']]++;
        }

        return [
            'success' => true,
            'message' => sprintf(
                'Todo list updated: %d pending, %d in progress, %d completed',
                $counts['pending'],
                $counts['in_progress'],
                $counts['completed']
            ),
            'counts' => $counts,
            'todos' => $validatedTodos,
        ];
    }
}
