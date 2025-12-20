<?php

declare(strict_types=1);

/**
 * CLI Streaming Example
 *
 * This example shows how to stream responses in a terminal/CLI application.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Get API key (from .env or environment)
$apiKey = requireEnv('OPENAI_API_KEY');

// Create agent with OpenAI
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->build();

echo "Streaming response from OpenAI...\n\n";

// Get streaming response
$stream = $agent->chatStream('Write a short poem about programming.');

// Process each chunk as it arrives
foreach ($stream as $chunk) {
    // Check if this is a content chunk
    if ($chunk->hasContent()) {
        // Print without newline for streaming effect
        echo $chunk->getContent();

        // Flush output buffer for real-time display
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    // Check if stream is finished (use isFinal() or isDone())
    if ($chunk->isFinal()) {
        echo "\n\n--- Stream Complete ---\n";

        // Get usage information if available
        $usage = $chunk->getUsage();
        if ($usage !== null) {
            echo "Tokens used: " . $usage->getTotalTokens() . "\n";
        }
    }
}

// Google example (optional)
$googleKey = env('GOOGLE_API_KEY');
if ($googleKey) {
    echo "\n--- Google Gemini Streaming ---\n\n";

    $googleAgent = AgentBuilder::create()
        ->withGoogle($googleKey, 'gemini-1.5-flash')
        ->withSystemPrompt('You are a creative writer.')
        ->build();

    $stream = $googleAgent->chatStream('Write a haiku about PHP.');

    foreach ($stream as $chunk) {
        if ($chunk->hasContent()) {
            echo $chunk->getContent();
            flush();
        }
    }

    echo "\n";
}
