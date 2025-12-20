<?php

declare(strict_types=1);

/**
 * Basic Human-in-the-Loop Approval Example
 *
 * This example shows how to require human approval before executing sensitive tools.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\CallbackApprovalHandler;
use AgentPHP\Tools\AbstractTool;

/**
 * Delete User Tool - Requires human approval due to destructive nature.
 */
class DeleteUserTool extends AbstractTool
{
    public function getName(): string
    {
        return 'delete_user';
    }

    public function getDescription(): string
    {
        return 'Permanently deletes a user from the system. This action cannot be undone.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => [
                    'type' => 'integer',
                    'description' => 'The ID of the user to delete',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Reason for deletion',
                ],
            ],
            'required' => ['user_id', 'reason'],
        ];
    }

    public function requiresApproval(): bool
    {
        return true; // This tool requires human approval
    }

    protected function handle(array $arguments): string
    {
        $userId = $arguments['user_id'];
        $reason = $arguments['reason'];

        // Simulate deletion
        return json_encode([
            'success' => true,
            'message' => "User {$userId} has been deleted. Reason: {$reason}",
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }
}

/**
 * Send Email Tool - Requires approval for external communications.
 */
class SendEmailTool extends AbstractTool
{
    public function getName(): string
    {
        return 'send_email';
    }

    public function getDescription(): string
    {
        return 'Sends an email to a user. Requires approval before sending.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'to' => [
                    'type' => 'string',
                    'description' => 'Recipient email address',
                ],
                'subject' => [
                    'type' => 'string',
                    'description' => 'Email subject',
                ],
                'body' => [
                    'type' => 'string',
                    'description' => 'Email body content',
                ],
            ],
            'required' => ['to', 'subject', 'body'],
        ];
    }

    public function requiresApproval(): bool
    {
        return true;
    }

    protected function handle(array $arguments): string
    {
        return json_encode([
            'success' => true,
            'message' => "Email sent to {$arguments['to']}",
            'subject' => $arguments['subject'],
        ]);
    }
}

// Create approval handler with CLI-based approval
$approvalHandler = new CallbackApprovalHandler(
    function (string $toolName, array $arguments): bool {
        echo "\n╔══════════════════════════════════════════╗\n";
        echo "║     HUMAN APPROVAL REQUIRED              ║\n";
        echo "╠══════════════════════════════════════════╣\n";
        echo "║ Tool: {$toolName}\n";
        echo "║ Arguments:\n";
        foreach ($arguments as $key => $value) {
            echo "║   - {$key}: {$value}\n";
        }
        echo "╚══════════════════════════════════════════╝\n";
        echo "\nApprove this action? (yes/no): ";

        $input = trim(fgets(STDIN));

        return strtolower($input) === 'yes' || strtolower($input) === 'y';
    }
);

// Create agent with approval handler
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt(
        'You are a system administrator assistant. You can delete users and send emails, ' .
        'but these actions require human approval before execution.'
    )
    ->withTools([
        new DeleteUserTool(),
        new SendEmailTool(),
    ])
    ->withHumanLoop($approvalHandler)
    ->build();

echo "=== Human-in-the-Loop Approval Demo ===\n\n";

// This will trigger approval request
echo "Requesting agent to delete a user...\n";
$response = $agent->chat('Delete user 123 because they violated terms of service.');
echo "\nAgent: " . $response->getContent() . "\n\n";

// This will also trigger approval
echo "Requesting agent to send an email...\n";
$response = $agent->chat('Send an email to admin@example.com with subject "Test" and body "Hello World".');
echo "\nAgent: " . $response->getContent() . "\n";
