<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Middleware\Todo\ConsoleOutput;
use AgentPHP\Middleware\Todo\TodoItem;
use AgentPHP\Middleware\Todo\TodoManager;
use AgentPHP\Middleware\Todo\TodoOutputInterface;

/**
 * Middleware for managing todo lists during agent execution.
 *
 * The TodoMiddleware tracks tasks through the request/response lifecycle,
 * providing visual feedback on task progress. It integrates with the
 * TodoWrite tool to display and update task status.
 *
 * Supports multiple output strategies:
 * - ConsoleOutput: For CLI applications with ANSI colors
 * - ArrayOutput: For web/API applications
 * - NullOutput: For silent tracking or tests
 */
class TodoMiddleware implements MiddlewareInterface
{
    /** @var TodoManager The todo manager */
    private TodoManager $manager;

    /** @var bool Whether to auto-render after changes */
    private bool $autoRender;

    /** @var callable|null Callback for custom todo extraction */
    private $todoExtractor;

    /**
     * Creates a new TodoMiddleware.
     *
     * @param TodoOutputInterface|null $output Output handler (defaults to ConsoleOutput)
     * @param bool $autoRender Whether to render after each change
     */
    public function __construct(
        ?TodoOutputInterface $output = null,
        bool $autoRender = true
    ) {
        $this->manager = new TodoManager($output ?? new ConsoleOutput());
        $this->autoRender = $autoRender;
        $this->todoExtractor = null;
    }

    /**
     * Creates a TodoMiddleware with console output.
     *
     * @param bool $useColors Whether to use ANSI colors
     *
     * @return self
     */
    public static function console(bool $useColors = true): self
    {
        return new self(new ConsoleOutput($useColors));
    }

    /**
     * Creates a TodoMiddleware with no output (silent mode).
     *
     * @return self
     */
    public static function silent(): self
    {
        return new self(new Todo\NullOutput());
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        // Pre-processing: Check if request contains todo updates
        $this->processRequestTodos($request);

        // Call next handler
        $response = $next($request);

        // Post-processing: Check response for todo updates
        $this->processResponseTodos($response);

        return $response;
    }

    /**
     * Gets the todo manager.
     *
     * @return TodoManager
     */
    public function getManager(): TodoManager
    {
        return $this->manager;
    }

    /**
     * Sets the output handler.
     *
     * @param TodoOutputInterface $output The output handler
     *
     * @return self
     */
    public function setOutput(TodoOutputInterface $output): self
    {
        $this->manager->setOutput($output);

        return $this;
    }

    /**
     * Sets the auto-render option.
     *
     * @param bool $autoRender Whether to auto-render
     *
     * @return self
     */
    public function setAutoRender(bool $autoRender): self
    {
        $this->autoRender = $autoRender;

        return $this;
    }

    /**
     * Sets a custom todo extractor callback.
     *
     * The callback receives the request/response and should return
     * an array of todo data or null.
     *
     * @param callable $extractor The extractor callback
     *
     * @return self
     */
    public function setTodoExtractor(callable $extractor): self
    {
        $this->todoExtractor = $extractor;

        return $this;
    }

    /**
     * Adds a todo item manually.
     *
     * @param string $content Task description (imperative form)
     * @param string $activeForm Active description (present continuous)
     *
     * @return TodoItem
     */
    public function addTodo(string $content, string $activeForm): TodoItem
    {
        $item = $this->manager->addTodo($content, $activeForm);

        if ($this->autoRender) {
            $this->manager->render();
        }

        return $item;
    }

    /**
     * Starts a todo item.
     *
     * @param string $id The todo ID
     *
     * @return TodoItem
     */
    public function startTodo(string $id): TodoItem
    {
        $item = $this->manager->startTodo($id);

        if ($this->autoRender) {
            $this->manager->render();
        }

        return $item;
    }

    /**
     * Completes a todo item.
     *
     * @param string $id The todo ID
     *
     * @return TodoItem
     */
    public function completeTodo(string $id): TodoItem
    {
        $item = $this->manager->completeTodo($id);

        if ($this->autoRender) {
            $this->manager->render();
        }

        return $item;
    }

    /**
     * Updates todos from an array.
     *
     * @param array $todos Array of todo data
     *
     * @return self
     */
    public function updateTodos(array $todos): self
    {
        $this->manager->updateFromArray($todos);

        if ($this->autoRender) {
            $this->manager->render();
        }

        return $this;
    }

    /**
     * Gets all todos.
     *
     * @return TodoItem[]
     */
    public function getTodos(): array
    {
        return $this->manager->getTodos();
    }

    /**
     * Gets todos as array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return $this->manager->toArray();
    }

    /**
     * Clears all todos.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->manager->clear();

        return $this;
    }

    /**
     * Renders the current todos.
     *
     * @return self
     */
    public function render(): self
    {
        $this->manager->render();

        return $this;
    }

    /**
     * Processes todos from a request.
     *
     * @param mixed $request The request object
     */
    private function processRequestTodos($request): void
    {
        if ($this->todoExtractor !== null) {
            $todos = ($this->todoExtractor)($request, 'request');

            if (is_array($todos)) {
                $this->manager->updateFromArray($todos);

                if ($this->autoRender) {
                    $this->manager->render();
                }
            }

            return;
        }

        // Check for TodoWrite tool calls in the request
        $this->extractTodosFromToolCalls($request);
    }

    /**
     * Processes todos from a response.
     *
     * @param mixed $response The response object
     */
    private function processResponseTodos($response): void
    {
        if ($this->todoExtractor !== null) {
            $todos = ($this->todoExtractor)($response, 'response');

            if (is_array($todos)) {
                $this->manager->updateFromArray($todos);

                if ($this->autoRender) {
                    $this->manager->render();
                }
            }

            return;
        }

        // Check for TodoWrite tool results in the response
        $this->extractTodosFromResponse($response);
    }

    /**
     * Extracts todos from tool calls in a request.
     *
     * @param mixed $request The request object
     */
    private function extractTodosFromToolCalls($request): void
    {
        // Check if request has messages with tool results
        if (!method_exists($request, 'getMessages')) {
            return;
        }

        foreach ($request->getMessages() as $message) {
            if (!is_array($message)) {
                continue;
            }

            // Look for TodoWrite tool results
            if (isset($message['role']) && $message['role'] === 'tool') {
                $this->tryExtractTodoData($message);
            }
        }
    }

    /**
     * Extracts todos from a response object.
     *
     * @param mixed $response The response object
     */
    private function extractTodosFromResponse($response): void
    {
        // Check for tool calls in response
        if (!method_exists($response, 'getToolCalls')) {
            return;
        }

        foreach ($response->getToolCalls() as $toolCall) {
            if (!method_exists($toolCall, 'getName') || !method_exists($toolCall, 'getArguments')) {
                continue;
            }

            // Check if this is a TodoWrite call
            if ($toolCall->getName() === 'TodoWrite') {
                $args = $toolCall->getArguments();

                if (isset($args['todos']) && is_array($args['todos'])) {
                    $this->manager->updateFromArray($args['todos']);

                    if ($this->autoRender) {
                        $this->manager->render();
                    }
                }
            }
        }
    }

    /**
     * Tries to extract todo data from a message.
     *
     * @param array $message The message
     */
    private function tryExtractTodoData(array $message): void
    {
        if (!isset($message['content'])) {
            return;
        }

        $content = $message['content'];

        // Try to decode JSON
        if (is_string($content)) {
            $decoded = json_decode($content, true);

            if (is_array($decoded) && isset($decoded['todos'])) {
                $this->manager->updateFromArray($decoded['todos']);

                if ($this->autoRender) {
                    $this->manager->render();
                }
            }
        }
    }
}
