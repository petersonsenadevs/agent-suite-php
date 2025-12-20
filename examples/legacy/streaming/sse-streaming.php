<?php

declare(strict_types=1);

/**
 * Server-Sent Events (SSE) Streaming Example
 *
 * This example shows how to stream responses to a web browser using SSE.
 * Access this file directly from a browser or use the companion HTML file.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Disable output buffering for real-time streaming
while (ob_get_level()) {
    ob_end_clean();
}

// Set SSE headers
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // Disable Nginx buffering

// Get the prompt from query string or use default
$prompt = $_GET['prompt'] ?? 'Tell me a short story about a robot learning to code.';

// Get API key (from .env or environment)
$apiKey = requireEnv('OPENAI_API_KEY');

// Create agent
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a creative storyteller.')
    ->build();

// Send initial event
echo "event: start\n";
echo "data: {\"status\": \"started\"}\n\n";
flush();

try {
    // Stream the response
    $stream = $agent->chatStream($prompt);

    foreach ($stream as $chunk) {
        if ($chunk->hasContent()) {
            $content = $chunk->getContent();

            // Send content event
            echo "event: content\n";
            echo "data: " . json_encode(['text' => $content]) . "\n\n";
            flush();
        }

        if ($chunk->isFinal()) {
            // Send completion event
            $usage = $chunk->getUsage();
            echo "event: done\n";
            echo "data: " . json_encode([
                'status' => 'completed',
                'usage' => $usage ? $usage->toArray() : null,
            ]) . "\n\n";
            flush();
        }
    }
} catch (Throwable $e) {
    // Send error event
    echo "event: error\n";
    echo "data: " . json_encode(['error' => $e->getMessage()]) . "\n\n";
    flush();
}
