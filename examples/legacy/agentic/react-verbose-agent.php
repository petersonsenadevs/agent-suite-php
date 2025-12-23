<?php

declare(strict_types=1);

/**
 * ReAct Verbose Agent Example
 *
 * This example demonstrates the enhanced verbose output for ReAct agents,
 * including:
 * - Detailed step-by-step logging with timing
 * - Token usage tracking per step
 * - Tool arguments and results display
 * - Loop summary with statistics
 * - Multiple output formats (compact, detailed, structured)
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Debug\ReActVerboseFormatter;
use AgentPHP\Tools\AbstractTool;

use function Symfony\Component\String\s;

// ======================================================
// Example Tools
// ======================================================

/**
 * Weather Tool - Gets current weather for a city.
 */
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Gets the current weather for a specified city. Returns temperature, conditions, and humidity.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'city' => [
                'type' => 'string',
                'description' => 'The city name to get weather for',
            ],
        ],
        'required' => ['city'],
    ];

    protected function handle(array $arguments): string
    {
        $city = $arguments['city'];

        // Simulate API delay
        usleep(100000); // 100ms

        $weatherData = [
            'paris' => ['temp' => 12, 'conditions' => 'cloudy', 'humidity' => 75],
            'london' => ['temp' => 10, 'conditions' => 'rainy', 'humidity' => 85],
            'tokyo' => ['temp' => 18, 'conditions' => 'sunny', 'humidity' => 60],
            'new york' => ['temp' => 15, 'conditions' => 'partly cloudy', 'humidity' => 65],
            'madrid' => ['temp' => 20, 'conditions' => 'sunny', 'humidity' => 45],
        ];

        $key = strtolower($city);
        $data = $weatherData[$key] ?? ['temp' => rand(5, 25), 'conditions' => 'unknown', 'humidity' => rand(40, 80)];

        return json_encode([
            'city' => $city,
            'temperature_celsius' => $data['temp'],
            'conditions' => $data['conditions'],
            'humidity_percent' => $data['humidity'],
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }
}

/**
 * Search Tool - Searches for information.
 */
class SearchTool extends AbstractTool
{
    protected string $name = 'search';
    protected string $description = 'Searches for information on a given topic. Returns relevant facts and data.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
                'description' => 'The search query',
            ],
        ],
        'required' => ['query'],
    ];

    protected function handle(array $arguments): string
    {
        $query = strtolower($arguments['query']);

        // Simulate search delay
        usleep(150000); // 150ms

        if (strpos($query, 'paris') !== false && strpos($query, 'december') !== false) {
            return json_encode([
                'results' => [
                    'Average December temperature in Paris: 5-8 degrees Celsius',
                    'Paris in December: Cold with occasional rain and overcast skies',
                    'Historical data shows December is one of the coldest months in Paris',
                    'December averages 10 rainy days',
                ],
                'source' => 'Weather History Database',
            ]);
        }

        if (strpos($query, 'average') !== false && strpos($query, 'temperature') !== false) {
            return json_encode([
                'results' => [
                    'Global average temperature varies by region and season',
                    'European capitals average 5-10C in winter, 20-25C in summer',
                ],
                'source' => 'Climate Statistics',
            ]);
        }

        return json_encode([
            'results' => [
                "Information about: {$arguments['query']}",
                'This is simulated search data for demonstration purposes.',
            ],
            'source' => 'Demo Search Engine',
        ]);
    }
}

/**
 * Calculator Tool - Performs mathematical calculations.
 */
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Performs mathematical calculations including basic operations and comparisons.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'The mathematical expression to evaluate (e.g., "15 - 7", "12 > 8")',
            ],
        ],
        'required' => ['expression'],
    ];

    protected function handle(array $arguments): string
    {
        $expression = $arguments['expression'];

        // Simple and safe expression evaluation
        if (preg_match('/^[\d\s\+\-\*\/\.\(\)\>\<\=]+$/', $expression)) {
            try {
                if (preg_match('/(\d+(?:\.\d+)?)\s*([<>=]+)\s*(\d+(?:\.\d+)?)/', $expression, $matches)) {
                    $left = floatval($matches[1]);
                    $op = $matches[2];
                    $right = floatval($matches[3]);

                    $result = match ($op) {
                        '>' => $left > $right,
                        '<' => $left < $right,
                        '>=' => $left >= $right,
                        '<=' => $left <= $right,
                        '==' => $left == $right,
                        default => null,
                    };

                    if ($result !== null) {
                        return json_encode([
                            'expression' => $expression,
                            'result' => $result ? 'true' : 'false',
                            'explanation' => sprintf('%.2f %s %.2f = %s', $left, $op, $right, $result ? 'true' : 'false'),
                        ]);
                    }
                }

                $result = eval("return $expression;");

                return json_encode([
                    'expression' => $expression,
                    'result' => $result,
                ]);
            } catch (\Throwable $e) {
                return json_encode(['error' => 'Invalid expression: ' . $e->getMessage()]);
            }
        }

        return json_encode(['error' => 'Expression contains invalid characters']);
    }
}

// ======================================================
// Get API key
// ======================================================

$apiKey = requireEnv('GOOGLE_API_KEY');

echo "==============================================\n";
echo "  ReAct Verbose Agent Demo\n";
echo "==============================================\n\n";

// ======================================================
// Demo 1: Using built-in verbose mode
// ======================================================

echo ">>> Demo 1: Built-in Verbose Mode (Level 3 - Detailed)\n";
echo "    Shows all ReAct steps with timing and token info.\n";
echo "----------------------------------------------\n\n";

$agent1 = AgentBuilder::create()
    ->withGoogle($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a helpful research assistant. Think step by step.')
    ->withTools([
        new WeatherTool(),
        new SearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withVerbose(true, 3)  // Detailed verbose mode
    ->build();

$response1 = $agent1->chat("Quel es el clima actual en París y cómo se compara con la temperatura típica de diciembre allí?");

echo "\n>>> Final Answer:\n";
echo $response1->getContent() . "\n";

// Show statistics
$stats = $agent1->getReActStatistics();
if ($stats) {
    echo "\n>>> Statistics:\n";
    echo "   Total steps: {$stats['total_steps']}\n";
    echo "   Tool calls: {$stats['total_tool_calls']}\n";
    echo "   Duration: {$stats['total_duration_ms']}ms\n";
    echo "   Tokens: {$stats['tokens']['input']} in, {$stats['tokens']['output']} out\n";
}
sleep(5); // Pause before next demo
// ======================================================
// Demo 2: Using ReActVerboseFormatter directly
// ======================================================

echo "\n\n>>> Demo 2: Custom ReActVerboseFormatter (Structured)\n";
echo "    Uses box-drawing characters for structured output.\n";
echo "----------------------------------------------\n\n";

// Create formatter with structured output
$formatter = ReActVerboseFormatter::structured(true, 80);

$agent2 = AgentBuilder::create()
    ->withGoogle($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a research assistant. Be thorough in your analysis.')
    ->withTools([
        new WeatherTool(),
        new SearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Register custom callbacks using the formatter
$agent2->onLoopStart(function (string $input, int $maxSteps) use ($formatter) {
    $formatter->logLoopStart($input, $maxSteps);
});

$agent2->onStepStart(function (int $step) use ($formatter) {
    $formatter->logStepStart($step);
});

$agent2->onThought(function (int $step, ?string $thought, ?Response $response = null) use ($formatter) {
    $formatter->logThought($step, $thought, $response);
});

$agent2->onAction(function (int $step, Response $response) use ($formatter) {
    $formatter->logAction($step, $response, true);
});

$agent2->onObservation(function (int $step, array $results) use ($formatter) {
    $formatter->logObservation($step, $results, true);
});

$agent2->onFinal(function (ReActStep $finalStep, ?Response $response = null) use ($formatter) {
    $formatter->logFinalAnswer($finalStep, $response);
});

$agent2->onLoopEnd(function (array $steps, Response $response) use ($formatter) {
    $formatter->logLoopSummary($steps, $response);
});

$response2 = $agent2->chat(
    "What is the current weather in Paris and how does it compare to the typical December temperature there?"
);

// ======================================================
// Demo 3: Compact format for production logging
// ======================================================
sleep(5); // Pause before next demo
echo "\n\n>>> Demo 3: Compact Format (Production-friendly)\n";
echo "    Minimal output suitable for log files.\n";
echo "----------------------------------------------\n\n";

$compactFormatter = ReActVerboseFormatter::compact(true);

$agent3 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withTools([new CalculatorTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(3)
    ->build();

$agent3->onLoopStart(fn($input, $max) => $compactFormatter->logLoopStart($input, $max));
$agent3->onStepStart(fn($step) => $compactFormatter->logStepStart($step));
$agent3->onThought(fn($step, $thought, $resp) => $compactFormatter->logThought($step, $thought, $resp));
$agent3->onAction(fn($step, $resp) => $compactFormatter->logAction($step, $resp, false));
$agent3->onObservation(fn($step, $results) => $compactFormatter->logObservation($step, $results, false));
$agent3->onFinal(fn($final, $resp) => $compactFormatter->logFinalAnswer($final, $resp));

$response3 = $agent3->chat("What is 15 + 27 and then multiply by 3?");

echo "\n>>> Result: " . $response3->getContent() . "\n";

// ======================================================
// Demo 4: Accessing detailed step information
// ======================================================
sleep(5); // Pause before next demo
echo "\n\n>>> Demo 4: Accessing Detailed Step Information\n";
echo "    Programmatic access to all step data.\n";
echo "----------------------------------------------\n\n";

$agent4 = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(3)
    ->build();

$response4 = $agent4->chat("Get the weather in Tokyo");

echo "ReAct Steps Detail:\n";
echo "-------------------\n";

foreach ($agent4->getReActSteps() as $step) {
    // Use the new toDetailedString method
    echo $step->toDetailedString() . "\n\n";
}

// Access raw step data
echo "\nRaw Step Data (JSON):\n";
foreach ($agent4->getReActSteps() as $step) {
    echo json_encode($step->toArray(), JSON_PRETTY_PRINT) . "\n";
}

echo "\n==============================================\n";
echo "  Demo Complete!\n";
echo "==============================================\n";
