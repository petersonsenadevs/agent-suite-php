<?php

declare(strict_types=1);

/**
 * AJAX POST Streaming Example
 *
 * This example shows how to stream responses via AJAX POST requests.
 * Useful when you need to send complex data or use POST method.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

// Handle CORS if needed
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Disable output buffering
while (ob_get_level()) {
    ob_end_clean();
}

// Set streaming headers
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);
$prompt = $input['prompt'] ?? 'Hello!';
$provider = $input['provider'] ?? 'openai';

// Create agent based on provider
$builder = AgentBuilder::create()
    ->withSystemPrompt('You are a helpful assistant.');

if ($provider === 'google') {
    $builder->withGoogle(requireEnv('GOOGLE_API_KEY'), 'gemini-1.5-flash');
} else {
    $builder->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini');
}

$agent = $builder->build();

try {
    $stream = $agent->chatStream($prompt);

    foreach ($stream as $chunk) {
        if ($chunk->hasContent()) {
            // Send raw text chunks
            echo $chunk->getContent();
            flush();
        }
    }
} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage();
}
