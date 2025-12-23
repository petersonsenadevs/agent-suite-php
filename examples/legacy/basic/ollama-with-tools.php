<?php

declare(strict_types=1);

/**
 * Ollama Agent with Tools Example
 *
 * This example shows how to use Ollama with function calling (tools).
 * Note: Only some Ollama models support tool calling (llama3.1+, mistral, mixtral).
 *
 * Prerequisites:
 * 1. Install Ollama: https://ollama.ai/
 * 2. Pull a model that supports tools: ollama pull llama3.1
 * 3. Start Ollama: ollama serve
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\OllamaProvider;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// Define a weather tool
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Get the current weather for a location';

    public function __construct()
    {
        $this->parameters = ToolSchemaBuilder::create()
            ->addString('location', 'The city and country, e.g., "Madrid, Spain"', required:   true)
            ->addEnum('unit', 'Temperature unit', ['celsius', 'fahrenheit'],  required: false)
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
            ->addString('expression', 'The mathematical expression to evaluate, e.g., "2 + 2"', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $expression = $arguments['expression'];

        // Simple safe expression evaluation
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

// Check if Ollama is available
$provider = OllamaProvider::create('llama3.1');
if (!$provider->isAvailable()) {
    echo "Error: Ollama is not running.\n";
    echo "Please start Ollama with: ollama serve\n";
    exit(1);
}

// Check if model supports tools
if (!$provider->supportsTools()) {
    echo "Warning: The selected model may not support tool calling.\n";
    echo "Consider using llama3.1, mistral, or mixtral.\n\n";
}

echo "=== Ollama Agent with Tools ===\n\n";

// Create an agent with tools
$agent = AgentBuilder::create()
    ->withOllama('llama3.1')
    ->withSystemPrompt('You are a helpful assistant. Use the available tools to help answer questions.')
    ->withTools([
        new WeatherTool(),
        new CalculatorTool(),
    ])
    ->withMaxTokens(1000)
    ->build();

// Test weather tool
echo "User: What's the weather like in Tokyo, Japan?\n";
$response = $agent->chat("What's the weather like in Tokyo, Japan?");
echo "Agent: " . $response->getContent() . "\n\n";

// Test calculator tool
echo "User: What is 125 * 8 + 340?\n";
$response = $agent->chat("What is 125 * 8 + 340?");
echo "Agent: " . $response->getContent() . "\n\n";

// Test combining tools
echo "User: What's the weather in Paris, and convert the temperature to Fahrenheit if it's in Celsius?\n";
$response = $agent->chat("What's the weather in Paris, and convert the temperature to Fahrenheit if it's in Celsius?");
echo "Agent: " . $response->getContent() . "\n";
