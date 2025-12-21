<?php

declare(strict_types=1);

/**
 * Todo Agent Example
 *
 * This example demonstrates an AI agent that:
 * 1. Receives a task from the user
 * 2. Creates its own todo list to plan the work
 * 3. Executes each task using available tools
 * 4. Updates the todo list as it progresses
 *
 * The TodoMiddleware displays progress in real-time.
 */

require_once __DIR__ . '/legacy/bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ConsoleOutput;
use AgentPHP\Tools\Todo\TodoWriteTool;
use AgentPHP\Tools\File\FileReadTool;
use AgentPHP\Tools\File\FileWriteTool;
use AgentPHP\Tools\File\FileEditTool;
use AgentPHP\Tools\File\FileDeleteTool;

echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║              AI Agent with Todo Management                   ║\n";
echo "╠══════════════════════════════════════════════════════════════╣\n";
echo "║  The agent will create and manage its own task list while    ║\n";
echo "║  executing your request.                                     ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

// Create a temporary project directory
$projectDir = sys_get_temp_dir() . '/agent_todo_demo_' . uniqid();
mkdir($projectDir, 0755, true);
echo "Working directory: {$projectDir}\n\n";

// Get API key
$apiKey = requireEnv('OPENAI_API_KEY');

// Create TodoMiddleware with console output for CLI
$todoMiddleware = new TodoMiddleware(
    new ConsoleOutput(useColors: true),
    autoRender: true  // Auto-render on changes
);

// Create TodoWriteTool and connect it to the middleware
$todoWriteTool = new TodoWriteTool($todoMiddleware);

// Create file tools
$fileTools = [
    new FileReadTool(),
    new FileWriteTool(),
    new FileEditTool(createBackup: false),
    new FileDeleteTool(),
];

// System prompt that teaches the agent how to use todos
$systemPrompt = <<<PROMPT
You are a helpful AI assistant that manages tasks systematically.

IMPORTANT: When given a complex task, you MUST:
1. First, use TodoWrite to create a task list breaking down the work
2. Before starting each task, update the todo to mark it as "in_progress"
3. After completing each task, update the todo to mark it as "completed"
4. Only ONE task should be in_progress at a time

For each todo item:
- content: Imperative form (e.g., "Create configuration file")
- activeForm: Present continuous (e.g., "Creating configuration file")
- status: "pending", "in_progress", or "completed"

You have access to file tools:
- file_read: Read file contents
- file_write: Create/write files (use absolute paths, set create_directories: true)
- file_edit: Edit existing files (find and replace)
- file_delete: Delete files

Working directory: {$projectDir}
Always use absolute paths starting with this directory.

Be methodical: plan first with TodoWrite, then execute each task one by one, updating status as you go.
PROMPT;

// Create the agent with tools
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt($systemPrompt)
    ->withTools(array_merge([$todoWriteTool], $fileTools))
    ->withMaxIterations(15)  // Allow enough iterations for complex tasks
    ->skipApproval()         // Auto-approve file operations for this demo
    ->build();

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "User Request:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

// The user's request - the agent will plan and execute this
$userRequest = <<<REQUEST
Create a simple PHP project with the following structure:
1. A src/Calculator.php class with add and subtract methods
2. A config/app.php configuration file with app name and version
3. A README.md explaining the project

Make sure each file has proper PHP documentation.
REQUEST;

echo $userRequest . "\n\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Agent Progress:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Run the agent
$response = $agent->chat($userRequest);

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Agent Response:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
echo $response->getContent() . "\n";

// Show final todo status
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Final Task Status:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
$todoMiddleware->render();

$counts = $todoMiddleware->getManager()->countByStatus();
echo "\nSummary: {$counts['completed']} completed, {$counts['in_progress']} in progress, {$counts['pending']} pending\n";

// Show created files
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Created Files:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// List files recursively
function listFiles(string $dir, string $prefix = ''): array
{
    $files = [];
    if (!is_dir($dir)) {
        return $files;
    }

    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            $files = array_merge($files, listFiles($path, $prefix . $item . '/'));
        } else {
            $files[] = $prefix . $item;
        }
    }

    return $files;
}

$files = listFiles($projectDir);
if (empty($files)) {
    echo "No files created.\n";
} else {
    foreach ($files as $file) {
        echo "  📄 {$file}\n";
    }

    // Show content of one file as example
    echo "\n--- Example: src/Calculator.php ---\n";
    $calcPath = $projectDir . '/src/Calculator.php';
    if (file_exists($calcPath)) {
        echo file_get_contents($calcPath) . "\n";
    } else {
        echo "(File not found)\n";
    }
}

// Cleanup info
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Cleanup:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Project directory: {$projectDir}\n";
echo "To clean up, run: rm -rf {$projectDir}\n";

echo "\n✓ Example complete!\n";
