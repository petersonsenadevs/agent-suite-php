<?php

declare(strict_types=1);

/**
 * Basic Google Gemini Agent Example
 *
 * This example shows how to create a simple conversational agent using Google Gemini.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Get API key (from .env or environment)
$apiKey = requireEnv('GOOGLE_API_KEY');

// Create an agent with Google Gemini
// Using gemini-1.5-flash which supports systemInstruction
$agent = AgentBuilder::create()
    ->withGoogle($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a helpful assistant specialized in technology topics.')
    ->withMaxTokens(1000)
    ->withTemperature(0.7)
    ->build();

// Simple conversation
echo "Agent: Hello! I'm your technology assistant.\n\n";

// Ask about technology
$response = $agent->chat('Explain what an API is in simple terms.');
echo "User: Explain what an API is in simple terms.\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Follow-up question
$response = $agent->chat('Can you give me a real-world example?');
echo "User: Can you give me a real-world example?\n";
echo "Agent: " . $response->getContent() . "\n\n";

// Reset conversation if needed
$agent->reset();
echo "--- Conversation Reset ---\n";

// New conversation
$response = $agent->chat('What is machine learning?');
echo "User: What is machine learning?\n";
echo "Agent: " . $response->getContent() . "\n";
