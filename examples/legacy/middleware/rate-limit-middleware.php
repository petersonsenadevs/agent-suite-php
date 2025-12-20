<?php

declare(strict_types=1);

/**
 * Rate Limit Middleware Example
 *
 * This example shows how to add rate limiting to prevent API overuse.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\RateLimitMiddleware;

// Create agent with rate limiting
// Limit to 5 requests per minute
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new RateLimitMiddleware(
        maxRequests: 5,         // Maximum requests allowed
        windowSeconds: 60       // Time window in seconds
    ))
    ->build();

echo "=== Rate Limit Demo (5 requests/minute) ===\n\n";

$questions = [
    'What is PHP?',
    'What is Python?',
    'What is JavaScript?',
    'What is Ruby?',
    'What is Go?',
    'What is Rust?',  // This should be rate limited
];

foreach ($questions as $i => $question) {
    $num = $i + 1;
    echo "Request {$num}: {$question}\n";

    try {
        $response = $agent->chat($question);
        echo "Response: " . substr($response->getContent(), 0, 100) . "...\n\n";
    } catch (\AgentPHP\Exceptions\RateLimitException $e) {
        echo "RATE LIMITED: " . $e->getMessage() . "\n";
        echo "Wait {$e->getRetryAfter()} seconds before retrying.\n\n";
    }
}

// Combining multiple middlewares
echo "=== Combined Middlewares ===\n\n";

use AgentPHP\Middleware\LoggingMiddleware;
use AgentPHP\Middleware\RetryMiddleware;
use Psr\Log\AbstractLogger;

class SimpleLogger extends AbstractLogger
{
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        echo "[{$level}] {$message}\n";
    }
}

$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    // Middlewares are executed in order: Logging -> RateLimit -> Retry
    ->withMiddleware(new LoggingMiddleware(new SimpleLogger()))
    ->withMiddleware(new RateLimitMiddleware(10, 60))
    ->withMiddleware(new RetryMiddleware(3, 1000))
    ->build();

$response = $agent->chat('Hello!');
echo "\nAgent: " . $response->getContent() . "\n";
