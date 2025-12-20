<?php

declare(strict_types=1);

/**
 * Logging Middleware Example
 *
 * This example shows how to add logging middleware to track all agent interactions.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\LoggingMiddleware;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Simple Console Logger - Outputs logs to console with colors.
 */
class ConsoleLogger extends AbstractLogger
{
    private array $colors = [
        LogLevel::DEBUG => "\033[36m",     // Cyan
        LogLevel::INFO => "\033[32m",      // Green
        LogLevel::WARNING => "\033[33m",   // Yellow
        LogLevel::ERROR => "\033[31m",     // Red
    ];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $color = $this->colors[$level] ?? "\033[0m";
        $reset = "\033[0m";
        $timestamp = date('Y-m-d H:i:s');

        echo "{$color}[{$timestamp}] [{$level}] {$message}{$reset}\n";

        if (!empty($context)) {
            echo "  Context: " . json_encode($context, JSON_PRETTY_PRINT) . "\n";
        }
    }
}

/**
 * File Logger - Writes logs to a file.
 */
class FileLogger extends AbstractLogger
{
    private string $logFile;

    public function __construct(string $logFile = 'agent.log')
    {
        $this->logFile = __DIR__ . '/' . $logFile;
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
        $line = "[{$timestamp}] [{$level}] {$message}{$contextStr}\n";

        file_put_contents($this->logFile, $line, FILE_APPEND);
    }
}

// Create loggers
$consoleLogger = new ConsoleLogger();
$fileLogger = new FileLogger();

// Create agent with logging middleware
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new LoggingMiddleware($consoleLogger))
    ->build();

echo "=== Agent with Console Logging ===\n\n";

// Make some requests - logs will be displayed
$response = $agent->chat('Hello! What is 2+2?');
echo "\nAgent Response: " . $response->getContent() . "\n\n";

$response = $agent->chat('And what is 10 times that?');
echo "\nAgent Response: " . $response->getContent() . "\n\n";

// Create agent with file logging
$agentWithFileLog = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new LoggingMiddleware($fileLogger))
    ->build();

echo "=== Agent with File Logging ===\n\n";

$response = $agentWithFileLog->chat('Write a haiku about PHP.');
echo "Agent Response: " . $response->getContent() . "\n";
echo "\nLogs written to: " . __DIR__ . "/agent.log\n";
