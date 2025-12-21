<?php

declare(strict_types=1);

/**
 * TodoMiddleware Example
 *
 * This example demonstrates the TodoMiddleware for tracking task progress
 * during agent execution. The middleware can display tasks in different
 * outputs (console, array, null/silent).
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\Pipeline;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Middleware\Todo\ConsoleOutput;
use AgentPHP\Middleware\Todo\NullOutput;
use AgentPHP\Middleware\Todo\TodoItem;

echo "=== TodoMiddleware Example ===\n\n";

// --- Demo 1: Console Output ---
echo "--- Demo 1: Console Output ---\n\n";

$consoleMiddleware = TodoMiddleware::console(useColors: true);

// Add some tasks
$task1 = $consoleMiddleware->addTodo('Analyze requirements', 'Analyzing requirements');
$task2 = $consoleMiddleware->addTodo('Design solution', 'Designing solution');
$task3 = $consoleMiddleware->addTodo('Implement code', 'Implementing code');
$task4 = $consoleMiddleware->addTodo('Run tests', 'Running tests');

echo "\nInitial task list:\n";
$consoleMiddleware->render();

// Simulate progress
echo "\nStarting first task...\n";
$consoleMiddleware->startTodo($task1->getId());

echo "\nCompleting first task and starting second...\n";
$consoleMiddleware->completeTodo($task1->getId());
$consoleMiddleware->startTodo($task2->getId());

echo "\nFinal state:\n";
$consoleMiddleware->render();

// --- Demo 2: Array Output (for Web/API) ---
echo "\n--- Demo 2: Array Output (for Web/API) ---\n\n";

$arrayOutput = new ArrayOutput();
$arrayMiddleware = new TodoMiddleware($arrayOutput);

$arrayMiddleware->addTodo('Task A', 'Doing Task A');
$arrayMiddleware->addTodo('Task B', 'Doing Task B');

// Get events
$events = $arrayOutput->getEvents();
echo "Events captured: " . count($events) . "\n";
foreach ($events as $event) {
    echo "  - {$event['type']}: {$event['item']['content']}\n";
}

// Convert to JSON (useful for API responses)
$jsonData = json_encode([
    'todos' => $arrayMiddleware->toArray(),
    'summary' => $arrayMiddleware->getManager()->countByStatus(),
], JSON_PRETTY_PRINT);
echo "\nJSON output:\n{$jsonData}\n";

// --- Demo 3: Silent Mode (for Background Processing) ---
echo "\n--- Demo 3: Silent Mode ---\n\n";

$silentMiddleware = TodoMiddleware::silent();

// Tasks are tracked but no output
$silentMiddleware->addTodo('Background task 1', 'Processing task 1');
$silentMiddleware->addTodo('Background task 2', 'Processing task 2');

echo "Tasks tracked silently: " . count($silentMiddleware->getTodos()) . "\n";

// --- Demo 4: Pipeline Integration ---
echo "\n--- Demo 4: Pipeline Integration ---\n\n";

$todoMiddleware = new TodoMiddleware(new ConsoleOutput(useColors: true), autoRender: false);

// Create a pipeline with the middleware
$pipeline = Pipeline::create()
    ->pipe($todoMiddleware)
    ->then(function (Request $request) use ($todoMiddleware) {
        // Simulate agent work with task tracking
        $task = $todoMiddleware->addTodo('Process request', 'Processing request');
        $todoMiddleware->startTodo($task->getId());

        // Simulate processing
        usleep(100000); // 100ms

        $todoMiddleware->completeTodo($task->getId());

        return Response::text('Request processed successfully');
    });

// Process a request
echo "Processing request through pipeline...\n";
$request = Request::fromString('Hello, Agent!');
$response = $pipeline->process($request);

echo "Response: " . $response->getContent() . "\n";
echo "\nTasks after processing:\n";
$todoMiddleware->render();

// --- Demo 5: Update from Array (like TodoWrite tool) ---
echo "\n--- Demo 5: Update from Array (like TodoWrite tool) ---\n\n";

$updateMiddleware = new TodoMiddleware(new ConsoleOutput(useColors: true), autoRender: false);

// Simulate TodoWrite tool data
$todoWriteData = [
    ['id' => 'todo_1', 'content' => 'Analyze code', 'activeForm' => 'Analyzing code', 'status' => 'completed'],
    ['id' => 'todo_2', 'content' => 'Fix bugs', 'activeForm' => 'Fixing bugs', 'status' => 'in_progress'],
    ['id' => 'todo_3', 'content' => 'Write tests', 'activeForm' => 'Writing tests', 'status' => 'pending'],
    ['id' => 'todo_4', 'content' => 'Deploy', 'activeForm' => 'Deploying', 'status' => 'pending'],
];

$updateMiddleware->updateTodos($todoWriteData);
echo "Updated tasks from TodoWrite:\n";
$updateMiddleware->render();

// Simulate further updates (task completion)
$todoWriteData[1]['status'] = 'completed'; // Fix bugs now completed
$todoWriteData[2]['status'] = 'in_progress'; // Write tests now in progress

$updateMiddleware->updateTodos($todoWriteData);
echo "\nAfter progress update:\n";
$updateMiddleware->render();

// --- Demo 6: Custom Extractor ---
echo "\n--- Demo 6: Custom Todo Extractor ---\n\n";

$customMiddleware = new TodoMiddleware(new ConsoleOutput(useColors: true));

// Set a custom extractor that looks for todos in specific format
$customMiddleware->setTodoExtractor(function ($data, $type) {
    // This could parse tool calls, messages, or any custom format
    if ($type === 'request') {
        // Return null to skip, or array of todos
        return [
            [
                'id' => 'custom_1',
                'content' => 'Custom extracted task',
                'activeForm' => 'Extracting custom task',
                'status' => 'pending'
            ]
        ];
    }
    return null;
});

// Process request (will trigger custom extractor)
$pipeline = Pipeline::create()
    ->pipe($customMiddleware)
    ->then(fn ($r) => Response::text('Done'));

$pipeline->process(Request::fromString('Test'));

echo "Tasks after custom extraction:\n";
$customMiddleware->render();

echo "\n=== Example Complete ===\n";
