<?php

declare(strict_types=1);

/**
 * Google Gemini Interactions API Agent Example
 *
 * This example demonstrates using the new unified Interactions API which supports:
 * - Stateful conversations (previous_interaction_id)
 * - Built-in tools (Google Search, Code Execution, URL Context)
 * - Agents (Deep Research)
 * - MCP (Model Context Protocol)
 *
 * @see https://ai.google.dev/gemini-api/docs/interactions
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\GoogleInteractionsProvider;

// Get API key
$apiKey = requireEnv('GOOGLE_API_KEY');

echo "=== Google Gemini Interactions API Example ===\n\n";

// Create an agent using the new Interactions API
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a helpful assistant. Be concise in your responses.')
    ->withTemperature(0.7)
    ->withMaxTokens(1000)
    ->build();

echo "1. Basic Chat\n";
echo "-------------\n";

$response = $agent->chat('What is the capital of Dominican Republic?');
echo "Q: What is the capital of Dominican Republic?\n";
echo "A: " . $response->getContent() . "\n\n";

// Follow-up question (uses conversation memory)
$response = $agent->chat('What is its population?');
echo "Q: What is its population?\n";
echo "A: " . $response->getContent() . "\n\n";

// Show usage stats
$usage = $response->getUsage();
if ($usage) {
    echo "Tokens used: " . $usage->getTotalTokens() . " (input: " . $usage->getInputTokens() . ", output: " . $usage->getOutputTokens() . ")\n\n";
}

echo "2. With Built-in Google Search\n";
echo "------------------------------\n";

// Create provider with Google Search enabled
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withGoogleSearch();

$agentWithSearch = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withSystemPrompt('You are a research assistant. Use Google Search to find current information.')
    ->build();

$response = $agentWithSearch->chat('What are the latest news about AI?');
echo "Q: What are the latest news about AI?\n";
echo "A: " . $response->getContent() . "\n\n";

echo "3. With Code Execution\n";
echo "----------------------\n";

// Create provider with Code Execution enabled
$providerWithCode = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$providerWithCode->withCodeExecution();

$agentWithCode = AgentBuilder::create()
    ->withCustomProvider($providerWithCode)
    ->withSystemPrompt('You are a math assistant. Use code execution to solve problems.')
    ->build();

$response = $agentWithCode->chat('Calculate the 20th Fibonacci number');
echo "Q: Calculate the 20th Fibonacci number\n";
echo "A: " . $response->getContent() . "\n\n";

echo "4. Stateful Conversation Mode\n";
echo "-----------------------------\n";

// Create provider with stateful mode
$statefulProvider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$statefulProvider->withStatefulMode(true);

$statefulAgent = AgentBuilder::create()
    ->withCustomProvider($statefulProvider)
    ->withSystemPrompt('You are a friendly assistant. Remember our conversation.')
    ->build();

$response = $statefulAgent->chat('My name is John and I love programming.');
echo "Q: My name is John and I love programming.\n";
echo "A: " . $response->getContent() . "\n";

// Get the interaction ID
$interactionId = $statefulProvider->getLastInteractionId();
echo "Interaction ID: " . ($interactionId ?? 'N/A') . "\n\n";

$response = $statefulAgent->chat('What is my name and what do I love?');
echo "Q: What is my name and what do I love?\n";
echo "A: " . $response->getContent() . "\n\n";

echo "=== Example Complete ===\n";
