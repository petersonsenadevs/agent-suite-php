<?php

declare(strict_types=1);

/**
 * Policy-Based Approval Example
 *
 * This example shows how to implement approval policies that automatically
 * approve or deny based on rules.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\ApprovalPolicy;
use AgentPHP\HumanLoop\CallbackApprovalHandler;
use AgentPHP\Tools\AbstractTool;

/**
 * File Operation Tool - Different approval levels based on operation type.
 */
class FileOperationTool extends AbstractTool
{
    public function getName(): string
    {
        return 'file_operation';
    }

    public function getDescription(): string
    {
        return 'Performs file operations: read, write, delete.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'operation' => [
                    'type' => 'string',
                    'enum' => ['read', 'write', 'delete'],
                    'description' => 'Type of file operation',
                ],
                'path' => [
                    'type' => 'string',
                    'description' => 'File path',
                ],
                'content' => [
                    'type' => 'string',
                    'description' => 'Content for write operation',
                ],
            ],
            'required' => ['operation', 'path'],
        ];
    }

    public function requiresApproval(): bool
    {
        return true;
    }

    protected function handle(array $arguments): string
    {
        $op = $arguments['operation'];
        $path = $arguments['path'];

        return match ($op) {
            'read' => "Content of {$path}: [file content here]",
            'write' => "Written to {$path} successfully",
            'delete' => "Deleted {$path} successfully",
            default => "Unknown operation",
        };
    }
}

/**
 * Money Transfer Tool - Approval based on amount.
 */
class MoneyTransferTool extends AbstractTool
{
    public function getName(): string
    {
        return 'transfer_money';
    }

    public function getDescription(): string
    {
        return 'Transfers money between accounts.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Source account'],
                'to' => ['type' => 'string', 'description' => 'Destination account'],
                'amount' => ['type' => 'number', 'description' => 'Amount to transfer'],
            ],
            'required' => ['from', 'to', 'amount'],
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
            'from' => $arguments['from'],
            'to' => $arguments['to'],
            'amount' => $arguments['amount'],
            'transaction_id' => uniqid('TXN_'),
        ]);
    }
}

// Define approval policies
$policies = [
    // Auto-approve read operations
    new ApprovalPolicy(
        name: 'auto_approve_reads',
        condition: fn($tool, $args) => $tool === 'file_operation' && ($args['operation'] ?? '') === 'read',
        action: ApprovalPolicy::AUTO_APPROVE
    ),

    // Auto-deny delete operations on system paths
    new ApprovalPolicy(
        name: 'deny_system_deletes',
        condition: fn($tool, $args) =>
            $tool === 'file_operation'
            && ($args['operation'] ?? '') === 'delete'
            && str_starts_with($args['path'] ?? '', '/system'),
        action: ApprovalPolicy::AUTO_DENY
    ),

    // Auto-approve small transfers (< $50)
    new ApprovalPolicy(
        name: 'auto_approve_small_transfers',
        condition: fn($tool, $args) => $tool === 'transfer_money' && ($args['amount'] ?? 0) < 50,
        action: ApprovalPolicy::AUTO_APPROVE
    ),

    // Require approval for large transfers (> $1000)
    new ApprovalPolicy(
        name: 'require_approval_large_transfers',
        condition: fn($tool, $args) => $tool === 'transfer_money' && ($args['amount'] ?? 0) > 1000,
        action: ApprovalPolicy::REQUIRE_APPROVAL
    ),
];

// Create handler with policy-based decisions
$approvalHandler = new CallbackApprovalHandler(
    callback: function (string $toolName, array $arguments) use ($policies): bool {
        // Check policies first
        foreach ($policies as $policy) {
            $result = $policy->evaluate($toolName, $arguments);

            if ($result === ApprovalPolicy::AUTO_APPROVE) {
                echo "✅ Policy '{$policy->getName()}' auto-approved\n";

                return true;
            }

            if ($result === ApprovalPolicy::AUTO_DENY) {
                echo "❌ Policy '{$policy->getName()}' auto-denied\n";

                return false;
            }
        }

        // Default: ask for manual approval
        echo "\n⚠️ Manual approval required for {$toolName}\n";
        echo "Arguments: " . json_encode($arguments) . "\n";
        echo "Approve? (yes/no): ";

        return strtolower(trim(fgets(STDIN))) === 'yes';
    }
);

// Create agent
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a system assistant that can perform file and money operations.')
    ->withTools([
        new FileOperationTool(),
        new MoneyTransferTool(),
    ])
    ->withHumanLoop($approvalHandler)
    ->build();

echo "=== Policy-Based Approval Demo ===\n\n";

// This should be auto-approved (read operation)
echo "1. Reading a file (should auto-approve):\n";
$response = $agent->chat('Read the file /home/user/notes.txt');
echo "Agent: " . $response->getContent() . "\n\n";

// This should be auto-denied (system path delete)
echo "2. Deleting system file (should auto-deny):\n";
$response = $agent->chat('Delete the file /system/config.ini');
echo "Agent: " . $response->getContent() . "\n\n";

// This should be auto-approved (small amount)
echo "3. Small transfer (should auto-approve):\n";
$response = $agent->chat('Transfer $25 from account A to account B');
echo "Agent: " . $response->getContent() . "\n\n";

// This should require manual approval
echo "4. Large transfer (requires manual approval):\n";
$response = $agent->chat('Transfer $5000 from savings to checking');
echo "Agent: " . $response->getContent() . "\n";
