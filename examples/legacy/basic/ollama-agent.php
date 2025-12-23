<?php

declare(strict_types=1);

/**
 * Basic Ollama Agent Example
 *
 * This example shows how to create a simple conversational agent using Ollama.
 * Ollama runs LLMs locally without requiring an API key.
 *
 * Prerequisites:
 * 1. Install Ollama: https://ollama.ai/
 * 2. Pull a model: ollama pull llama3.1
 * 3. Start Ollama: ollama serve
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\OllamaProvider;

// Check if Ollama is available
$provider = OllamaProvider::create('llama3.1');
if (!$provider->isAvailable()) {
    echo "Error: Ollama is not running.\n";
    echo "Please start Ollama with: ollama serve\n";
    exit(1);
}

echo "=== Ollama Agent Example ===\n\n";

// List available models
echo "Available models:\n";
$models = $provider->listModels();
foreach ($models as $model) {
    echo "  - {$model['name']}\n";
}
echo "\n";

// Create an agent with Ollama
$agent = AgentBuilder::create()
    ->withOllama('llama3.1')  // or 'mistral', 'codellama', etc.
    ->withSystemPrompt('You are a helpful assistant that provides concise answers.')
    ->withMaxTokens(500)
    ->withTemperature(0.7)
    ->build();

// Simple conversation
echo "Agent: Hello! How can I help you today?\n\n";

// Single message
$response = $agent->chat('What is the capital of France?');
echo "User: What is the capital of France?\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Continue the conversation (memory is preserved)
$response = $agent->chat('What is its population?');
echo "User: What is its population?\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Show usage statistics
$usage = $response->getUsage();
if ($usage) {
    echo "--- Token Usage ---\n";
    echo "Prompt tokens: " . $usage->getPromptTokens() . "\n";
    echo "Completion tokens: " . $usage->getCompletionTokens() . "\n";
    echo "Total tokens: " . $usage->getTotalTokens() . "\n";
}
