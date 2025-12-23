<?php

declare(strict_types=1);

/**
 * Groq Streaming Example
 *
 * This example shows how to use streaming with Groq.
 * Streaming allows you to receive tokens as they are generated.
 *
 * Prerequisites:
 * 1. Get API key from https://console.groq.com/
 * 2. Set GROQ_API_KEY environment variable
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Get API key
$apiKey = requireEnv('GROQ_API_KEY');

echo "=== Groq Streaming Example ===\n\n";

// Create an agent with streaming enabled
$agent = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-8b-instant')  // Using fast model for streaming demo
    ->withSystemPrompt('You are a helpful assistant.')
    ->withStreaming(true)
    ->withMaxTokens(300)
    ->build();

echo "User: Tell me a short story about a robot learning to paint.\n";
echo "Agent: ";

// Chat with streaming - tokens arrive as they're generated
$stream = $agent->chatStream('Tell me a short story about a robot learning to paint.');

foreach ($stream as $chunk) {
    // Print each token as it arrives
    echo $chunk->getContent();
    flush(); // Ensure output is displayed immediately
}

echo "\n\n";
echo "--- Stream completed ---\n";

// Compare with non-streaming to see the speed difference
echo "\n=== Non-Streaming Comparison ===\n\n";

$agent2 = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-8b-instant')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMaxTokens(100)
    ->build();

echo "User: What is 2+2?\n";

$start = microtime(true);
$response = $agent2->chat('What is 2+2?');
$elapsed = (microtime(true) - $start) * 1000;

echo "Agent: " . $response->getContent() . "\n";
echo sprintf("\nResponse time: %.2f ms (Groq is fast!)\n", $elapsed);
