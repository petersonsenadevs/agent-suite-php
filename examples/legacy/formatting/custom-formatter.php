<?php

declare(strict_types=1);

/**
 * Custom Formatter Example
 *
 * This example demonstrates how to create and use custom formatting components
 * with the AgentPHP SDK providers. Custom formatters allow you to:
 *
 * - Modify message formatting before sending to the API
 * - Add custom logging or debugging
 * - Implement provider-specific transformations
 * - Support custom message types or metadata
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Core\Message;
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;
use AgentPHP\Providers\OpenAIProvider;

/**
 * Custom message formatter that adds logging and custom transformations.
 *
 * This formatter extends the base OpenAI formatter and adds:
 * - Logging of formatted messages
 * - Custom metadata injection
 * - Message content transformations
 */
class LoggingMessageFormatter implements MessageFormatterInterface
{
    private OpenAIMessageFormatter $baseFormatter;
    private array $logs = [];

    public function __construct()
    {
        $this->baseFormatter = new OpenAIMessageFormatter();
    }

    public function getProviderName(): string
    {
        return 'openai-custom';
    }

    public function formatMessages(array $messages, array $options = []): array
    {
        $this->log('Formatting ' . count($messages) . ' messages');

        $formatted = [];
        foreach ($messages as $message) {
            $formatted[] = $this->formatMessage($message);
        }

        $this->log('Formatted messages: ' . json_encode(array_column($formatted, 'role')));

        return $formatted;
    }

    public function formatMessage(Message|array $message): array
    {
        // Use the base formatter
        $formatted = $this->baseFormatter->formatMessage($message);

        // Add custom transformation: inject timestamp into user messages
        if ($formatted['role'] === 'user') {
            $formatted['content'] = '[' . date('H:i:s') . '] ' . $formatted['content'];
            $this->log('Added timestamp to user message');
        }

        return $formatted;
    }

    public function extractSystemMessage(array $messages): array
    {
        return $this->baseFormatter->extractSystemMessage($messages);
    }

    public function mapRole(string $role): string
    {
        return $this->baseFormatter->mapRole($role);
    }

    public function formatToolResultMessage(string $toolCallId, string $toolName, mixed $result): array
    {
        $this->log("Formatting tool result for: {$toolName}");

        return $this->baseFormatter->formatToolResultMessage($toolCallId, $toolName, $result);
    }

    /**
     * Internal logging.
     */
    private function log(string $message): void
    {
        $this->logs[] = '[' . date('Y-m-d H:i:s') . '] ' . $message;
    }

    /**
     * Gets the accumulated logs.
     */
    public function getLogs(): array
    {
        return $this->logs;
    }

    /**
     * Clears the logs.
     */
    public function clearLogs(): void
    {
        $this->logs = [];
    }
}

// --- Example Usage ---

echo "=== Custom Formatter Example ===\n\n";

// Check if API key is available
$apiKey = getenv('OPENAI_API_KEY') ?: ($_ENV['OPENAI_API_KEY'] ?? null);

if (!$apiKey) {
    echo "Note: Running in demo mode (no API key provided)\n\n";

    // Demonstrate the custom formatter without making API calls
    $customFormatter = new LoggingMessageFormatter();

    echo "1. Creating messages...\n";
    $messages = [
        Message::system('You are a helpful assistant.'),
        Message::user('Hello, what time is it?'),
        Message::assistant('I cannot tell time, but I can help with other questions!'),
        Message::user('What is the capital of France?'),
    ];

    echo "2. Formatting messages with custom formatter...\n";
    $formatted = $customFormatter->formatMessages($messages);

    echo "3. Formatted output:\n";
    foreach ($formatted as $i => $msg) {
        echo "   Message {$i}: role={$msg['role']}, content=" . substr($msg['content'], 0, 50) . "...\n";
    }

    echo "\n4. Formatter logs:\n";
    foreach ($customFormatter->getLogs() as $log) {
        echo "   {$log}\n";
    }

    echo "\n5. Demonstrating provider integration:\n";
    echo "   In a real scenario, you would inject the custom formatter like this:\n";
    echo "   \$provider = OpenAIProvider::create(\$apiKey);\n";
    echo "   \$provider->setMessageFormatter(\$customFormatter);\n";
    echo "   \$response = \$provider->chat(\$messages);\n";
} else {
    // Full example with API call
    echo "1. Creating provider with custom formatter...\n";

    $customFormatter = new LoggingMessageFormatter();
    $provider = OpenAIProvider::create($apiKey, 'gpt-4o-mini');
    $provider->setMessageFormatter($customFormatter);

    echo "2. Verifying custom formatter is set...\n";
    $formatter = $provider->getMessageFormatter();
    echo "   Formatter provider name: {$formatter->getProviderName()}\n";

    echo "3. Sending chat request...\n";
    $response = $provider->chat([
        Message::system('You are a helpful assistant. Be brief.'),
        Message::user('What is 2 + 2?'),
    ]);

    echo "4. Response received:\n";
    echo "   Content: {$response->getContent()}\n";

    echo "\n5. Formatter logs:\n";
    foreach ($customFormatter->getLogs() as $log) {
        echo "   {$log}\n";
    }
}

echo "\n=== Example Complete ===\n";
