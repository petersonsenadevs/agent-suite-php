<?php

declare(strict_types=1);

/**
 * Retry Middleware Example
 *
 * This example shows how to add automatic retry functionality for failed requests.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\RetryMiddleware;

// Create agent with retry middleware
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new RetryMiddleware(
        maxRetries: 3,              // Maximum number of retry attempts
        delayMs: 1000,              // Initial delay between retries (1 second)
        multiplier: 2.0,            // Exponential backoff multiplier
        retryableExceptions: [      // Exception types that trigger retry
            \AgentPHP\Exceptions\ProviderException::class,
            \AgentPHP\Exceptions\RateLimitException::class,
        ]
    ))
    ->build();

echo "=== Agent with Retry Middleware ===\n\n";

// If the API fails, it will automatically retry up to 3 times
// with exponential backoff (1s, 2s, 4s)

try {
    $response = $agent->chat('What is the meaning of life?');
    echo "Agent: " . $response->getContent() . "\n";
} catch (\Throwable $e) {
    echo "Failed after all retries: " . $e->getMessage() . "\n";
}

// You can also use callbacks to track retry attempts
echo "\n=== With Retry Callbacks ===\n\n";

$agentWithCallbacks = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new RetryMiddleware(
        maxRetries: 3,
        delayMs: 500,
        onRetry: function (int $attempt, \Throwable $exception) {
            echo "Retry attempt {$attempt} due to: {$exception->getMessage()}\n";
        }
    ))
    ->build();

$response = $agentWithCallbacks->chat('Tell me a joke.');
echo "Agent: " . $response->getContent() . "\n";
