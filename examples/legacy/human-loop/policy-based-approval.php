<?php

declare(strict_types=1);

/**
 * Policy-Based Approval Example
 *
 * This example shows how to implement approval policies that automatically
 * approve or deny based on rules using ApprovalPolicy.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\HumanLoop\ApprovalPolicy;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\InMemoryApprovalStore;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolCall;

/**
 * File Operation Tool - Different approval levels based on operation type.
 */
class FileOperationTool extends AbstractTool
{
    protected string $name = 'file_operation';

    protected string $description = 'Performs file operations: read, write, delete.';

    protected array $parameters = [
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

    protected bool $requiresApproval = true;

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
    protected string $name = 'transfer_money';

    protected string $description = 'Transfers money between accounts.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'from' => ['type' => 'string', 'description' => 'Source account'],
            'to' => ['type' => 'string', 'description' => 'Destination account'],
            'amount' => ['type' => 'number', 'description' => 'Amount to transfer'],
        ],
        'required' => ['from', 'to', 'amount'],
    ];

    protected bool $requiresApproval = true;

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

// Create approval policy with custom rules
$policy = ApprovalPolicy::blocklist(['file_operation', 'transfer_money']);

// Add custom rules for more granular control
$policy->addRule(function (ToolCall $toolCall): ?bool {
    $name = $toolCall->getName();
    $args = $toolCall->getArguments();

    // Auto-approve read operations (return false = no approval needed)
    if ($name === 'file_operation' && ($args['operation'] ?? '') === 'read') {
        echo "Policy: Auto-approving read operation\n";
        return false; // No approval required
    }

    // Auto-deny delete operations on system paths
    if ($name === 'file_operation'
        && ($args['operation'] ?? '') === 'delete'
        && str_starts_with($args['path'] ?? '', '/system')
    ) {
        echo "Policy: Blocking system path deletion\n";
        return true; // Will be denied when requested
    }

    // Auto-approve small transfers (< $50)
    if ($name === 'transfer_money' && ($args['amount'] ?? 0) < 50) {
        echo "Policy: Auto-approving small transfer (< \$50)\n";
        return false; // No approval required
    }

    return null; // Use default policy logic
});

// Create handler with resolver for interactive approval
$store = new InMemoryApprovalStore();
$handler = new ApprovalHandler($store, 60);

// Set a resolver that asks for manual approval when required
$handler->setApprovalResolver(function (ApprovalRequest $request): ?bool {
    $toolCall = $request->getToolCall();
    $toolName = $toolCall ? $toolCall->getName() : 'unknown';
    $arguments = $toolCall ? $toolCall->getArguments() : [];

    echo "\n Manual approval required for: {$toolName}\n";
    echo "Arguments: " . json_encode($arguments) . "\n";
    echo "Approve? (yes/no): ";

    $input = trim(fgets(STDIN));
    return strtolower($input) === 'yes' || strtolower($input) === 'y';
});

// Create agent
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a system assistant that can perform file and money operations.')
    ->withTools([
        new FileOperationTool(),
        new MoneyTransferTool(),
    ])
    ->withHumanApproval($handler)
    ->build();

echo "=== Policy-Based Approval Demo ===\n\n";

// This should be auto-approved (read operation - policy rule returns false)
echo "1. Reading a file (policy auto-approves reads):\n";
$response = $agent->chat('Lee el archivo /home/user/notes.txt');
echo "Agent: " . $response->getContent() . "\n\n";

// This should be auto-approved (small amount - policy rule returns false)
echo "2. Small transfer (policy auto-approves < \$50):\n";
$response = $agent->chat('Transfiere $25 de la cuenta A a la cuenta B');
echo "Agent: " . $response->getContent() . "\n\n";

// This requires manual approval (large transfer)
echo "3. Large transfer (requires manual approval):\n";
try {
    $response = $agent->chat('Transfer $5000 from savings to checking');
    echo "Agent: " . $response->getContent() . "\n";
} catch (\AgentPHP\Exceptions\HumanApprovalException $e) {
    echo "Action requires approval: " . $e->getMessage() . "\n";
}
