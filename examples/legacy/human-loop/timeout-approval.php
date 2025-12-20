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
use AgentPHP\HumanLoop\TimeoutHandler;
use AgentPHP\Tools\AbstractTool;

/**
 * Payment Tool - Requires approval with timeout.
 */
class PaymentTool extends AbstractTool
{
    public function getName(): string
    {
        return 'process_payment';
    }

    public function getDescription(): string
    {
        return 'Processes a payment. Requires approval for amounts over $100.';
    }

    public function getParameters(): array
    {
        return [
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
    }

    public function requiresApproval(): bool
    {
        return true;
    }

    public function getApprovalMessage(array $arguments): string
    {
        return sprintf(
            'Payment of $%.2f to %s: %s',
            $arguments['amount'],
            $arguments['recipient'],
            $arguments['description'] ?? 'No description'
        );
    }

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

// Create approval store and handler
$store = new InMemoryApprovalStore();

$handler = new ApprovalHandler(
    store: $store,
    defaultTimeout: 30, // 30 seconds to approve
    onApprovalRequired: function (ApprovalRequest $request): void {
        echo "\n🔔 APPROVAL REQUIRED (ID: {$request->getId()})\n";
        echo "Tool: {$request->getToolName()}\n";
        echo "Message: {$request->getMessage()}\n";
        echo "Expires in: 30 seconds\n";
        echo "Type 'approve {$request->getId()}' or 'deny {$request->getId()}'\n\n";
    },
    onTimeout: function (ApprovalRequest $request): void {
        echo "\n⏰ APPROVAL TIMEOUT for request {$request->getId()}\n";
    }
);

// Create agent
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a payment processing assistant.')
    ->withTool(new PaymentTool())
    ->withHumanLoop($handler)
    ->build();

echo "=== Approval with Timeout Demo ===\n\n";

// Start the request in background (simulated)
echo "Requesting payment processing...\n";

try {
    $response = $agent->chat('Process a payment of $500 to John Doe for consulting services.');
    echo "Agent: " . $response->getContent() . "\n";
} catch (\AgentPHP\Exceptions\HumanApprovalException $e) {
    echo "Action was not approved: " . $e->getMessage() . "\n";
}

// Simulating manual approval process
echo "\n--- Simulating approval workflow ---\n";

// Get pending requests
$pending = $store->getPending();
if (count($pending) > 0) {
    foreach ($pending as $request) {
        echo "Pending request: {$request->getId()}\n";

        // Auto-approve for demo (in real app, this would be user input)
        $store->approve($request->getId());
        echo "Request approved!\n";
    }
}
