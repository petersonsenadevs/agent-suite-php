<?php

declare(strict_types=1);

/**
 * Verbose/Debug Mode Example
 *
 * This example demonstrates the verbose/debug mode that shows
 * detailed information about agent operations including:
 * - API calls being made
 * - Messages being formatted
 * - Tool calls and results
 * - Thinking/reasoning steps (in ReAct mode)
 * - Timing information
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// ======================================================
// Example Tool: Calculator
// ======================================================

class CalculatorTool extends AbstractTool
{
    public function getName(): string
    {
        return 'calculator';
    }

    public function getDescription(): string
    {
        return 'Perform basic mathematical calculations';
    }

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('operation', 'The operation to perform: add, subtract, multiply, divide', true)
            ->addNumber('a', 'First number', true)
            ->addNumber('b', 'Second number', true)
            ->build();
    }

    public function handle(array $arguments): mixed
    {
        $op = $arguments['operation'];
        $a = $arguments['a'];
        $b = $arguments['b'];

        return match ($op) {
            'add' => $a + $b,
            'subtract' => $a - $b,
            'multiply' => $a * $b,
            'divide' => $b != 0 ? $a / $b : 'Error: Division by zero',
            default => 'Unknown operation: ' . $op,
        };
    }
}

// ======================================================
// Get API key
// ======================================================

$apiKey = requireEnv('OPENAI_API_KEY');

echo "==============================================\n";
echo "  AgentPHP Verbose Mode Demo\n";
echo "==============================================\n\n";

// ======================================================
// Example 1: Basic Verbose Mode (Level 2 - Normal)
// ======================================================

echo ">>> Example 1: Normal Verbose Mode\n";
echo "    This shows API calls, tool executions, and timing.\n\n";

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful math assistant. Use the calculator tool for calculations.')
    ->withTool(new CalculatorTool())
    ->withMaxTokens(500)
    ->withVerbose(true)  // Enable verbose mode (default level 2)
    ->build();

$response = $agent->chat('What is 42 multiplied by 7?');
echo "\n>>> Final Answer: " . $response->getContent() . "\n\n";

// ======================================================
// Example 2: Detailed Debug Mode (Level 3)
// ======================================================

echo "\n>>> Example 2: Detailed Debug Mode\n";
echo "    This shows everything including options and arguments.\n\n";

$agent2 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMaxTokens(200)
    ->withDebugMode(true)  // Enable debug mode (level 3)
    ->build();

$response2 = $agent2->chat('What is the square root of 144?');
echo "\n>>> Final Answer: " . $response2->getContent() . "\n\n";

// ======================================================
// Example 3: Minimal Verbose Mode (Level 1)
// ======================================================

echo "\n>>> Example 3: Minimal Verbose Mode\n";
echo "    This shows only essential information.\n\n";

$agent3 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMaxTokens(200)
    ->withVerbose(true, 1)  // Minimal verbose mode
    ->build();

$response3 = $agent3->chat('Say hello in Spanish.');
echo "\n>>> Final Answer: " . $response3->getContent() . "\n\n";

// ======================================================
// Example 4: ReAct Mode with Verbose
// ======================================================

echo "\n>>> Example 4: ReAct Mode with Verbose\n";
echo "    This shows thinking, acting, and observing steps.\n\n";

$agent4 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful math assistant. Think step by step.')
    ->withTool(new CalculatorTool())
    ->withMaxTokens(500)
    ->withReActMode(true)  // Enable ReAct reasoning
    ->withVerbose(true)    // With verbose output
    ->build();

$response4 = $agent4->chat('Calculate 15 plus 8, then multiply the result by 3.');
echo "\n>>> Final Answer: " . $response4->getContent() . "\n\n";

echo "==============================================\n";
echo "  Demo Complete!\n";
echo "==============================================\n";
