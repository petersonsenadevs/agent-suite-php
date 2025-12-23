<?php

declare(strict_types=1);

/**
 * Groq Agent with Tools Example
 *
 * This example shows how to use Groq with function calling (tools).
 * Groq supports tool calling with Llama 3.1 and Mixtral models.
 *
 * Prerequisites:
 * 1. Get API key from https://console.groq.com/
 * 2. Set GROQ_API_KEY environment variable
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// Get API key
$apiKey = requireEnv('GROQ_API_KEY');

// Define a weather tool
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Get the current weather for a location';

    public function __construct()
    {
        $this->parameters = ToolSchemaBuilder::create()
            ->addString('location', 'The city and country, e.g., "San Francisco, USA"', required: true)
            ->addEnum('unit', 'Temperature unit', ['celsius', 'fahrenheit'], default: 'celsius')
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $location = $arguments['location'];
        $unit = $arguments['unit'] ?? 'celsius';

        // Simulated weather data
        $temp = rand(15, 30);
        if ($unit === 'fahrenheit') {
            $temp = ($temp * 9 / 5) + 32;
        }

        return [
            'location' => $location,
            'temperature' => $temp,
            'unit' => $unit,
            'condition' => ['sunny', 'cloudy', 'rainy'][rand(0, 2)],
            'humidity' => rand(40, 80) . '%',
        ];
    }
}

// Define a calculator tool
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Perform mathematical calculations';

    public function __construct()
    {
        $this->parameters = ToolSchemaBuilder::create()
            ->addString('expression', 'The mathematical expression to evaluate', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $expression = $arguments['expression'];
        $expression = preg_replace('/[^0-9+\-*\/\(\)\.\s]/', '', $expression);

        try {
            $result = eval("return $expression;");
            return [
                'expression' => $arguments['expression'],
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            return [
                'error' => 'Invalid expression',
                'expression' => $arguments['expression'],
            ];
        }
    }
}

echo "=== Groq Agent with Tools ===\n\n";

// Create agent with tools
// Using llama-3.1-70b-versatile for best tool calling support
$agent = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-70b-versatile')
    ->withSystemPrompt('You are a helpful assistant. Use the available tools to help answer questions accurately.')
    ->withTools([
        new WeatherTool(),
        new CalculatorTool(),
    ])
    ->withMaxTokens(500)
    ->build();

// Test weather tool
echo "User: What's the weather like in Tokyo, Japan?\n";
$response = $agent->chat("What's the weather like in Tokyo, Japan?");
echo "Agent: " . $response->getContent() . "\n\n";

// Test calculator tool
echo "User: What is 156 * 23 + 89?\n";
$response = $agent->chat("What is 156 * 23 + 89?");
echo "Agent: " . $response->getContent() . "\n\n";

// Test combining conversation with tools
echo "User: What's the weather in New York and convert the temperature to Fahrenheit?\n";
$response = $agent->chat("What's the weather in New York and convert the temperature to Fahrenheit?");
echo "Agent: " . $response->getContent() . "\n";
