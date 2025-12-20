<?php

declare(strict_types=1);

/**
 * Basic OpenAI Agent Example
 *
 * This example shows how to create a simple conversational agent using OpenAI.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Get API key (from .env or environment)
$apiKey = requireEnv('OPENAI_API_KEY');

// Create an agent with OpenAI
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant that provides concise answers.')
    ->withMaxTokens(1000)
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

// Get conversation history
echo "--- Conversation History ---\n";
foreach ($agent->getHistory() as $message) {
    echo "[{$message->getRole()}]: " . substr($message->getContent(), 0, 100) . "...\n";
}
