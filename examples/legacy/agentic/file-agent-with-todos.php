<?php

declare(strict_types=1);

/**
 * File Agent with TodoMiddleware Example (Legacy)
 *
 * NOTE: For a better example of AI-driven todo management, see:
 * examples/todo-agent.php
 *
 * This example shows manual todo management where YOU control the tasks.
 * The main todo-agent.php shows the AI creating and managing its own tasks.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ConsoleOutput;
use AgentPHP\Tools\File\FileWriteTool;
use AgentPHP\Tools\File\FileReadTool;

echo "=== Manual Todo Management Example ===\n";
echo "For AI-driven todo management, see: examples/todo-agent.php\n\n";

// Create project directory
$projectDir = sys_get_temp_dir() . '/manual_todo_' . uniqid();
mkdir($projectDir, 0755, true);
echo "Project directory: {$projectDir}\n\n";

// Create TodoMiddleware
$todoMiddleware = new TodoMiddleware(
    new ConsoleOutput(useColors: true),
    autoRender: false
);

// Create tools
$writeTool = new FileWriteTool();
$readTool = new FileReadTool();

// Define tasks manually
$tasks = [
    $todoMiddleware->addTodo('Create main file', 'Creating main file'),
    $todoMiddleware->addTodo('Create config', 'Creating config'),
    $todoMiddleware->addTodo('Verify files', 'Verifying files'),
];

echo "--- Initial Tasks ---\n";
$todoMiddleware->render();

// Execute task 1
$todoMiddleware->startTodo($tasks[0]->getId());
$todoMiddleware->render();

$writeTool->execute([
    'file_path' => $projectDir . '/main.php',
    'content' => "<?php\necho 'Hello World';\n",
    'create_directories' => true,
]);

$todoMiddleware->completeTodo($tasks[0]->getId());
$todoMiddleware->render();

// Execute task 2
$todoMiddleware->startTodo($tasks[1]->getId());
$todoMiddleware->render();

$writeTool->execute([
    'file_path' => $projectDir . '/config.php',
    'content' => "<?php\nreturn ['app' => 'demo'];\n",
]);

$todoMiddleware->completeTodo($tasks[1]->getId());
$todoMiddleware->render();

// Execute task 3
$todoMiddleware->startTodo($tasks[2]->getId());
$todoMiddleware->render();

$mainExists = file_exists($projectDir . '/main.php');
$configExists = file_exists($projectDir . '/config.php');
echo "main.php exists: " . ($mainExists ? 'yes' : 'no') . "\n";
echo "config.php exists: " . ($configExists ? 'yes' : 'no') . "\n";

$todoMiddleware->completeTodo($tasks[2]->getId());
$todoMiddleware->render();

// Summary
echo "\n--- Summary ---\n";
$counts = $todoMiddleware->getManager()->countByStatus();
echo "Completed: {$counts['completed']}, In Progress: {$counts['in_progress']}, Pending: {$counts['pending']}\n";

echo "\nCleanup: rm -rf {$projectDir}\n";
echo "\n=== Done ===\n";
