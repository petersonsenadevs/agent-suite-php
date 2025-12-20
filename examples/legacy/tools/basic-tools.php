<?php

declare(strict_types=1);

/**
 * Basic Tools Example
 *
 * This example shows how to create and use custom tools with agents.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

/**
 * Calculator Tool - Performs basic math operations.
 */
class CalculatorTool extends AbstractTool
{
    public function getName(): string
    {
        return 'calculator';
    }

    public function getDescription(): string
    {
        return 'Performs basic mathematical calculations. Supports add, subtract, multiply, divide operations.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'operation' => [
                    'type' => 'string',
                    'enum' => ['add', 'subtract', 'multiply', 'divide'],
                    'description' => 'The mathematical operation to perform',
                ],
                'a' => [
                    'type' => 'number',
                    'description' => 'First number',
                ],
                'b' => [
                    'type' => 'number',
                    'description' => 'Second number',
                ],
            ],
            'required' => ['operation', 'a', 'b'],
        ];
    }

    protected function handle(array $arguments): string
    {
        $operation = $arguments['operation'];
        $a = $arguments['a'];
        $b = $arguments['b'];

        $result = match ($operation) {
            'add' => $a + $b,
            'subtract' => $a - $b,
            'multiply' => $a * $b,
            'divide' => $b !== 0 ? $a / $b : 'Error: Division by zero',
            default => 'Unknown operation',
        };

        return "Result: {$result}";
    }
}

/**
 * Weather Tool - Simulates getting weather data.
 */
class WeatherTool extends AbstractTool
{
    public function getName(): string
    {
        return 'get_weather';
    }

    public function getDescription(): string
    {
        return 'Gets the current weather for a specified city.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'city' => [
                    'type' => 'string',
                    'description' => 'The city name to get weather for',
                ],
                'unit' => [
                    'type' => 'string',
                    'enum' => ['celsius', 'fahrenheit'],
                    'description' => 'Temperature unit',
                ],
            ],
            'required' => ['city'],
        ];
    }

    protected function handle(array $arguments): string
    {
        $city = $arguments['city'];
        $unit = $arguments['unit'] ?? 'celsius';

        // Simulated weather data
        $temp = rand(15, 30);
        if ($unit === 'fahrenheit') {
            $temp = ($temp * 9 / 5) + 32;
        }

        $conditions = ['sunny', 'cloudy', 'rainy', 'partly cloudy'][rand(0, 3)];

        return json_encode([
            'city' => $city,
            'temperature' => $temp,
            'unit' => $unit,
            'conditions' => $conditions,
            'humidity' => rand(40, 80) . '%',
        ]);
    }
}

// Get API key
$apiKey = requireEnv('OPENAI_API_KEY');

// Create agent with tools
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant with access to a calculator and weather tools.')
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
    ])
    ->build();

// Use the calculator tool
echo "--- Calculator Example ---\n";
$response = $agent->chat('What is 125 multiplied by 8?');
echo "User: What is 125 multiplied by 8?\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Check if tools were called
if ($response->hasToolCalls()) {
    echo "Tools called: ";
    foreach ($response->getToolCalls() as $call) {
        echo $call->getName() . " ";
    }
    echo "\n\n";
}

// Use the weather tool
echo "--- Weather Example ---\n";
$response = $agent->chat('What is the weather like in Tokyo?');
echo "User: What is the weather like in Tokyo?\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Complex query using multiple tools
echo "--- Combined Example ---\n";
$agent->reset();
$response = $agent->chat(
    'If the temperature in Paris is 20 celsius, and in London it is 5 degrees colder, ' .
    'what would be the average temperature of both cities?'
);
echo "Agent: " . $response->getContent() . "\n";
