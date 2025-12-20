<?php

declare(strict_types=1);

/**
 * ReAct (Reasoning + Acting) Agent Example
 *
 * This example demonstrates how to create an agent that follows the ReAct pattern:
 * 1. THINK: Reason about what information is needed
 * 2. ACT: Use tools to gather information
 * 3. OBSERVE: Analyze the results
 * 4. Repeat until the agent has enough information to answer
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Tools\AbstractTool;

/**
 * Weather Tool - Gets current weather for a city.
 */
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';

    protected string $description = 'Gets the current weather for a specified city. Returns temperature and conditions.';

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

        // Simulated weather data
        $weatherData = [
            'paris' => ['temp' => 12, 'conditions' => 'cloudy', 'humidity' => 75],
            'london' => ['temp' => 10, 'conditions' => 'rainy', 'humidity' => 85],
            'tokyo' => ['temp' => 18, 'conditions' => 'sunny', 'humidity' => 60],
            'new york' => ['temp' => 15, 'conditions' => 'partly cloudy', 'humidity' => 65],
        ];

        $key = strtolower($city);
        $data = $weatherData[$key] ?? ['temp' => rand(5, 25), 'conditions' => 'unknown', 'humidity' => rand(40, 80)];

        return json_encode([
            'city' => $city,
            'temperature_celsius' => $data['temp'],
            'conditions' => $data['conditions'],
            'humidity_percent' => $data['humidity'],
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

        // Simulated search results
        if (strpos($query, 'paris') !== false && strpos($query, 'december') !== false) {
            return json_encode([
                'results' => [
                    'Average December temperature in Paris: 5-8°C',
                    'Paris in December: Cold with occasional rain',
                    'Historical data shows December is one of the coldest months',
                ],
            ]);
        }

        if (strpos($query, 'eiffel tower') !== false) {
            return json_encode([
                'results' => [
                    'The Eiffel Tower is 330 meters tall',
                    'Built in 1889 for the World\'s Fair',
                    'Most visited paid monument in the world',
                ],
            ]);
        }

        return json_encode([
            'results' => [
                "Information about: {$arguments['query']}",
                'This is simulated search data for demonstration.',
            ],
        ]);
    }
}

/**
 * Calculator Tool - Performs mathematical calculations.
 */
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';

    protected string $description = 'Performs mathematical calculations. Supports basic operations and comparisons.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'The mathematical expression to evaluate (e.g., "15 - 7" or "12 > 8")',
            ],
        ],
        'required' => ['expression'],
    ];

    protected function handle(array $arguments): string
    {
        $expression = $arguments['expression'];

        // Simple and safe expression evaluation
        // Only allow numbers, basic operators, and comparison
        if (preg_match('/^[\d\s\+\-\*\/\.\(\)\>\<\=]+$/', $expression)) {
            try {
                // Handle comparison operators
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

                // Simple arithmetic
                $result = eval("return $expression;");

                return json_encode([
                    'expression' => $expression,
                    'result' => $result,
                ]);
            } catch (\Throwable $e) {
                return json_encode(['error' => 'Invalid expression']);
            }
        }

        return json_encode(['error' => 'Expression contains invalid characters']);
    }
}

// Create the ReAct agent
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful research assistant that answers questions thoroughly.')
    ->withTools([
        new WeatherTool(),
        new SearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)           // Enable ReAct mode
    ->withMaxReasoningSteps(5)      // Maximum 5 reasoning cycles
    ->build();

// Register callbacks to see the ReAct process
$agent->onThought(function (int $step, ?string $thought) {
    if ($thought) {
        echo "\n[Step $step - THOUGHT]\n";
        echo "  " . substr($thought, 0, 200) . (strlen($thought) > 200 ? '...' : '') . "\n";
    }
});

$agent->onAction(function (int $step, Response $response) {
    $toolCalls = $response->getToolCalls();
    $tools = array_map(fn($t) => $t->getName(), $toolCalls);
    echo "\n[Step $step - ACTION]\n";
    echo "  Using tools: " . implode(', ', $tools) . "\n";
});

$agent->onObservation(function (int $step, array $results) {
    echo "\n[Step $step - OBSERVATION]\n";
    echo "  Received " . count($results) . " result(s)\n";
});

$agent->onFinal(function (ReActStep $finalStep) {
    echo "\n[Step {$finalStep->getStepNumber()} - FINAL ANSWER]\n";
    if ($finalStep->reachedMaxSteps()) {
        echo "  (Note: Max reasoning steps reached)\n";
    }
});

echo "=== ReAct Agent Demo ===\n\n";

// Example 1: Simple question requiring one tool
echo "--- Example 1: Weather Query ---\n";
echo "User: What's the weather like in Paris right now?\n";
$response = $agent->chat('What\'s the weather like in Paris right now?');
echo "\nAgent: " . $response->getContent() . "\n";

// Reset for next example
$agent->reset();

// Example 2: Complex question requiring multiple tools
echo "\n\n--- Example 2: Comparative Analysis ---\n";
echo "User: What is the current weather in Paris and how does it compare to the average December temperature?\n";
$response = $agent->chat('What is the current weather in Paris and how does it compare to the average December temperature there?');
echo "\nAgent: " . $response->getContent() . "\n";

// Show the reasoning steps
echo "\n--- ReAct Steps Summary ---\n";
$steps = $agent->getReActSteps();
foreach ($steps as $step) {
    echo (string) $step . "\n";
}
