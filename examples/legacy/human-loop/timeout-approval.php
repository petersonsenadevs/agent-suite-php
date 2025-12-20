<?php

declare(strict_types=1);

/**
 * Approval with Timeout Example
 *
 * This example shows how to implement approval with automatic timeout.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\InMemoryApprovalStore;
use AgentPHP\Tools\AbstractTool;

/**
 * Payment Tool - Requires approval with timeout.
 */
class PaymentTool extends AbstractTool
{
    protected string $name = 'process_payment';

    protected string $description = 'Processes a payment. Requires approval for amounts over $100.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'amount' => [
                'type' => 'number',
                'description' => 'Payment amount in dollars',
            ],
            'recipient' => [
                'type' => 'string',
                'description' => 'Payment recipient',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Payment description',
            ],
        ],
        'required' => ['amount', 'recipient'],
    ];

    protected bool $requiresApproval = true;

    protected function handle(array $arguments): string
    {
        return json_encode([
            'success' => true,
            'transaction_id' => 'TXN_' . uniqid(),
            'amount' => $arguments['amount'],
            'recipient' => $arguments['recipient'],
        ]);
    }
}

// Create approval store and handler with 30 second timeout
$store = new InMemoryApprovalStore();
$handler = new ApprovalHandler($store, 30); // 30 seconds to approve

// Register callbacks for approval events
$handler->onApproval(function (ApprovalRequest $request): void {
    $toolCall = $request->getToolCall();
    $toolName = $toolCall ? $toolCall->getName() : 'unknown';
    echo "\n Approved: {$toolName}\n";
});

$handler->onRejection(function (ApprovalRequest $request, ?string $reason): void {
    $toolCall = $request->getToolCall();
    $toolName = $toolCall ? $toolCall->getName() : 'unknown';
    echo "\n Rejected: {$toolName}" . ($reason ? " - Reason: {$reason}" : "") . "\n";
});

$handler->onTimeout(function (ApprovalRequest $request): void {
    echo "\n Approval timed out for request: {$request->getId()}\n";
});

// Set resolver that prompts for user input
$handler->setApprovalResolver(function (ApprovalRequest $request): ?bool {
    $toolCall = $request->getToolCall();
    $toolName = $toolCall ? $toolCall->getName() : 'unknown';
    $arguments = $toolCall ? $toolCall->getArguments() : [];

    $amount = $arguments['amount'] ?? 0;
    $recipient = $arguments['recipient'] ?? 'unknown';
    $description = $arguments['description'] ?? 'No description';

    echo "\n APPROVAL REQUIRED (ID: {$request->getId()})\n";
    echo "Tool: {$toolName}\n";
    echo "Payment of \${$amount} to {$recipient}: {$description}\n";
    echo "Remaining time: {$request->getRemainingTime()} seconds\n";
    echo "Approve? (yes/no): ";

    $input = trim(fgets(STDIN));
    return strtolower($input) === 'yes' || strtolower($input) === 'y';
});

// Create agent
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a payment processing assistant.')
    ->withTool(new PaymentTool())
    ->withHumanApproval($handler)
    ->build();

echo "=== Approval with Timeout Demo ===\n\n";

echo "You have 30 seconds to approve or reject each payment request.\n\n";

// Request payment processing
echo "Requesting payment processing...\n";

try {
    $response = $agent->chat('Process a payment of $500 to John Doe for consulting services.');
    echo "Agent: " . $response->getContent() . "\n";
} catch (\AgentPHP\Exceptions\HumanApprovalException $e) {
    echo "Action was not approved: " . $e->getMessage() . "\n";
} catch (\AgentPHP\Exceptions\TimeoutException $e) {
    echo "Approval timed out: " . $e->getMessage() . "\n";
}

// Show pending requests status
echo "\n--- Pending Requests Status ---\n";
$pendingCount = $handler->getPendingCount();
echo "Pending requests: {$pendingCount}\n";

if ($pendingCount > 0) {
    foreach ($handler->getPendingRequests() as $request) {
        echo "- Request ID: {$request->getId()}, Status: {$request->getStatus()}\n";
    }
}
