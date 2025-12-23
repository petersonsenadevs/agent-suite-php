<?php

declare(strict_types=1);

/**
 * Basic Groq Agent Example
 *
 * This example shows how to create a simple conversational agent using Groq.
 * Groq provides ultra-fast inference for open-source models.
 *
 * Prerequisites:
 * 1. Get API key from https://console.groq.com/
 * 2. Set GROQ_API_KEY environment variable
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\GroqProvider;

// Get API key
$apiKey = requireEnv('GROQ_API_KEY');

echo "=== Groq Agent Example ===\n\n";

// Show available models
echo "Recommended models:\n";
foreach (GroqProvider::getRecommendedModels() as $model) {
    echo "  - {$model['id']}: {$model['description']}\n";
}
echo "\n";

// Create an agent with Groq
$agent = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-70b-versatile')
    ->withSystemPrompt('You are a helpful assistant that provides concise answers.')
    ->withMaxTokens(500)
    ->withTemperature(0.7)
    ->build();

// Simple conversation
echo "Agent: Hello! How can I help you today?\n\n";

// Single message
echo "User: What is the capital of France?\n";
$response = $agent->chat('What is the capital of France?');
echo "Agent: " . $response->getContent() . "\n\n";

// Show response time (Groq is fast!)
$metadata = $response->getMetadata();
echo "Model: " . $response->getModel() . "\n";

// Continue the conversation (memory is preserved)
echo "User: What is its population?\n";
$response = $agent->chat('What is its population?');
echo "Agent: " . $response->getContent() . "\n\n";

// Show usage statistics
$usage = $response->getUsage();
if ($usage) {
    echo "--- Token Usage ---\n";
    echo "Prompt tokens: " . $usage->getPromptTokens() . "\n";
    echo "Completion tokens: " . $usage->getCompletionTokens() . "\n";
    echo "Total tokens: " . $usage->getTotalTokens() . "\n";
}
