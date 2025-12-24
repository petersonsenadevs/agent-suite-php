<?php

/**
 * Full Agent Example for Dashboard Testing
 *
 * This example creates a fully-configured agent with:
 * - Multiple tools
 * - ReAct mode
 * - Middleware
 * - Memory
 * - Tracing
 * - Dashboard registration
 *
 * Run: php examples/dashboard/full-agent-example.php
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tracing\AgentSchema;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Middleware\RetryMiddleware;
use AgentPHP\Middleware\RateLimitMiddleware;

// =============================================================================
// CONFIGURATION
// =============================================================================

$config = [
    // Provider settings
    'provider' => 'openai',
    'api_key' => $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: 'your-api-key-here',
    'model' => 'gpt-4',

    // Dashboard settings (required for auto-registration)
    'dashboard_url' => $_ENV['AGENTPHP_DASHBOARD_URL'] ?? getenv('AGENTPHP_DASHBOARD_URL') ?: 'http://localhost:4000',
    'dashboard_api_key' => $_ENV['AGENTPHP_API_KEY'] ?? getenv('AGENTPHP_API_KEY') ?: 'aphp_sk_your_api_key_here',

    // Agent settings
    'agent_name' => 'CustomerSupportBot',
    'project' => 'e-commerce-support',
    'environment' => 'development',
    'version' => '2.1.0',
    'description' => 'Customer support agent with knowledge base, order management, and refund processing.',
];

// =============================================================================
// CUSTOM TOOLS
// =============================================================================

/**
 * Search Knowledge Base Tool
 */
class SearchKnowledgeBaseTool extends AbstractTool
{
    protected string $name = 'search_knowledge_base';
    protected string $description = 'Search the company knowledge base for articles, FAQs, and documentation';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
                'description' => 'The search query to find relevant articles',
            ],
            'category' => [
                'type' => 'string',
                'description' => 'Optional category filter',
                'enum' => ['billing', 'technical', 'shipping', 'returns', 'general'],
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'Maximum number of results to return',
                'default' => 5,
            ],
        ],
        'required' => ['query'],
    ];

    public function handle(array $arguments): mixed
    {
        $query = $arguments['query'];
        $category = $arguments['category'] ?? null;
        $limit = $arguments['limit'] ?? 5;

        // Simulated knowledge base search
        $results = [
            [
                'id' => 'kb_001',
                'title' => 'How to reset your password',
                'category' => 'technical',
                'snippet' => 'To reset your password, go to Settings > Security > Change Password...',
                'relevance' => 0.95,
            ],
            [
                'id' => 'kb_002',
                'title' => 'Return policy overview',
                'category' => 'returns',
                'snippet' => 'You can return items within 30 days of purchase for a full refund...',
                'relevance' => 0.87,
            ],
            [
                'id' => 'kb_003',
                'title' => 'Shipping times and costs',
                'category' => 'shipping',
                'snippet' => 'Standard shipping takes 5-7 business days. Express shipping is 2-3 days...',
                'relevance' => 0.82,
            ],
        ];

        if ($category) {
            $results = array_filter($results, fn($r) => $r['category'] === $category);
        }

        return [
            'query' => $query,
            'total_results' => count($results),
            'results' => array_slice($results, 0, $limit),
        ];
    }
}

/**
 * Get Customer Info Tool
 */
class GetCustomerInfoTool extends AbstractTool
{
    protected string $name = 'get_customer_info';
    protected string $description = 'Retrieve customer information by email or customer ID';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'email' => [
                'type' => 'string',
                'description' => 'Customer email address',
            ],
            'customer_id' => [
                'type' => 'string',
                'description' => 'Customer ID',
            ],
        ],
        'required' => [],
    ];
    protected bool $requiresApproval = true; // Sensitive data

    public function handle(array $arguments): mixed
    {
        $email = $arguments['email'] ?? null;
        $customerId = $arguments['customer_id'] ?? null;

        if (!$email && !$customerId) {
            throw new \InvalidArgumentException('Either email or customer_id is required');
        }

        // Simulated customer lookup
        return [
            'customer_id' => $customerId ?? 'cust_12345',
            'email' => $email ?? 'john.doe@example.com',
            'name' => 'John Doe',
            'tier' => 'gold',
            'member_since' => '2022-03-15',
            'total_orders' => 47,
            'total_spent' => 2456.78,
            'preferences' => [
                'newsletter' => true,
                'sms_notifications' => false,
            ],
        ];
    }
}

/**
 * Create Support Ticket Tool
 */
class CreateTicketTool extends AbstractTool
{
    protected string $name = 'create_support_ticket';
    protected string $description = 'Create a new support ticket for the customer';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'customer_id' => [
                'type' => 'string',
                'description' => 'Customer ID',
            ],
            'subject' => [
                'type' => 'string',
                'description' => 'Ticket subject',
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Detailed description of the issue',
            ],
            'priority' => [
                'type' => 'string',
                'description' => 'Ticket priority',
                'enum' => ['low', 'medium', 'high', 'urgent'],
                'default' => 'medium',
            ],
            'category' => [
                'type' => 'string',
                'description' => 'Ticket category',
                'enum' => ['billing', 'technical', 'shipping', 'returns', 'general'],
            ],
        ],
        'required' => ['customer_id', 'subject', 'description', 'category'],
    ];
    protected bool $requiresApproval = true;

    public function handle(array $arguments): mixed
    {
        $ticketId = 'TKT-' . strtoupper(substr(md5(uniqid()), 0, 8));

        return [
            'ticket_id' => $ticketId,
            'status' => 'created',
            'customer_id' => $arguments['customer_id'],
            'subject' => $arguments['subject'],
            'priority' => $arguments['priority'] ?? 'medium',
            'category' => $arguments['category'],
            'created_at' => date('c'),
            'estimated_response' => '24 hours',
        ];
    }
}

/**
 * Check Order Status Tool
 */
class CheckOrderStatusTool extends AbstractTool
{
    protected string $name = 'check_order_status';
    protected string $description = 'Check the status of a customer order';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'order_id' => [
                'type' => 'string',
                'description' => 'Order ID to check',
            ],
        ],
        'required' => ['order_id'],
    ];

    public function handle(array $arguments): mixed
    {
        $orderId = $arguments['order_id'];

        // Simulated order lookup
        $statuses = ['processing', 'shipped', 'out_for_delivery', 'delivered'];
        $status = $statuses[array_rand($statuses)];

        return [
            'order_id' => $orderId,
            'status' => $status,
            'items' => [
                ['name' => 'Wireless Headphones', 'qty' => 1, 'price' => 79.99],
                ['name' => 'Phone Case', 'qty' => 2, 'price' => 24.99],
            ],
            'total' => 129.97,
            'shipping' => [
                'carrier' => 'FedEx',
                'tracking' => 'FX123456789',
                'estimated_delivery' => date('Y-m-d', strtotime('+3 days')),
            ],
            'timeline' => [
                ['status' => 'ordered', 'date' => date('Y-m-d', strtotime('-5 days'))],
                ['status' => 'processing', 'date' => date('Y-m-d', strtotime('-4 days'))],
                ['status' => 'shipped', 'date' => date('Y-m-d', strtotime('-2 days'))],
            ],
        ];
    }
}

/**
 * Process Refund Tool
 */
class ProcessRefundTool extends AbstractTool
{
    protected string $name = 'process_refund';
    protected string $description = 'Process a refund for an order or specific items';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'order_id' => [
                'type' => 'string',
                'description' => 'Order ID to refund',
            ],
            'reason' => [
                'type' => 'string',
                'description' => 'Reason for the refund',
                'enum' => ['damaged', 'wrong_item', 'not_as_described', 'changed_mind', 'other'],
            ],
            'amount' => [
                'type' => 'number',
                'description' => 'Refund amount (partial refund). If not provided, full refund is processed.',
            ],
            'items' => [
                'type' => 'array',
                'description' => 'Specific item IDs to refund (for partial refund)',
                'items' => ['type' => 'string'],
            ],
        ],
        'required' => ['order_id', 'reason'],
    ];
    protected bool $requiresApproval = true; // Financial operation

    public function handle(array $arguments): mixed
    {
        $refundId = 'REF-' . strtoupper(substr(md5(uniqid()), 0, 8));
        $amount = $arguments['amount'] ?? 129.97; // Full order amount

        return [
            'refund_id' => $refundId,
            'order_id' => $arguments['order_id'],
            'status' => 'approved',
            'amount' => $amount,
            'reason' => $arguments['reason'],
            'method' => 'original_payment_method',
            'estimated_arrival' => '3-5 business days',
            'processed_at' => date('c'),
        ];
    }
}

/**
 * Send Email Tool
 */
class SendEmailTool extends AbstractTool
{
    protected string $name = 'send_email';
    protected string $description = 'Send an email to the customer';
    protected array $parameters = [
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
                'description' => 'Email body (plain text or HTML)',
            ],
            'template' => [
                'type' => 'string',
                'description' => 'Email template to use',
                'enum' => ['order_confirmation', 'shipping_update', 'refund_processed', 'ticket_created', 'custom'],
            ],
        ],
        'required' => ['to', 'subject', 'body'],
    ];
    protected bool $requiresApproval = true;

    public function handle(array $arguments): mixed
    {
        $emailId = 'EMAIL-' . strtoupper(substr(md5(uniqid()), 0, 8));

        return [
            'email_id' => $emailId,
            'status' => 'sent',
            'to' => $arguments['to'],
            'subject' => $arguments['subject'],
            'template' => $arguments['template'] ?? 'custom',
            'sent_at' => date('c'),
        ];
    }
}

/**
 * Calculator Tool (for any calculations needed)
 */
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Perform mathematical calculations';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Mathematical expression to evaluate (e.g., "100 * 0.15" for 15% of 100)',
            ],
        ],
        'required' => ['expression'],
    ];

    public function handle(array $arguments): mixed
    {
        $expression = $arguments['expression'];

        // Safe evaluation of simple math expressions
        $expression = preg_replace('/[^0-9+\-*\/\.\(\)\s]/', '', $expression);

        try {
            $result = eval("return {$expression};");
            return [
                'expression' => $arguments['expression'],
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            return [
                'error' => 'Invalid expression',
                'expression' => $arguments['expression'],
            ];
        }
    }
}

// =============================================================================
// MAIN EXECUTION
// =============================================================================

echo "╔══════════════════════════════════════════════════════════════════╗\n";
echo "║         AgentPHP Dashboard Integration Example                   ║\n";
echo "╚══════════════════════════════════════════════════════════════════╝\n\n";

// -----------------------------------------------------------------------------
// 1. BUILD THE AGENT
// -----------------------------------------------------------------------------

echo "📦 Building agent with full configuration...\n\n";

try {
    $agent = AgentBuilder::create()
        // Provider configuration
        ->withOpenAI($config['api_key'], 'gpt-4')

        // Agent identity
        ->withName($config['agent_name'])
        ->withSystemPrompt(<<<PROMPT
You are a helpful customer support agent for an e-commerce platform.

Your capabilities:
- Search the knowledge base for answers to common questions
- Look up customer information (with proper authorization)
- Check order status and shipping information
- Create support tickets for complex issues
- Process refunds when appropriate
- Send confirmation emails to customers
- Perform calculations (discounts, totals, etc.)

Guidelines:
1. Always be polite and professional
2. Verify customer identity before accessing personal information
3. Escalate complex issues by creating tickets
4. Provide clear, actionable responses
5. Confirm sensitive actions (refunds, emails) before executing

Current date: " . date('Y-m-d') . "
PROMPT)

        // Tools
        ->withTools([
            new SearchKnowledgeBaseTool(),
            new GetCustomerInfoTool(),
            new CreateTicketTool(),
            new CheckOrderStatusTool(),
            new ProcessRefundTool(),
            new SendEmailTool(),
            new CalculatorTool(),
        ])

        // ReAct mode for reasoning
        ->withReActMode(true)
        ->withMaxReasoningSteps(7)
        ->withRequiredThought(true)

        // LLM settings
        ->withTemperature(0.7)
        ->withMaxTokens(2000)
        ->withMaxIterations(10)

        // Middleware
        ->withMiddleware(new RetryMiddleware(3, 1000, 2.0))
        ->withMiddleware(new RateLimitMiddleware(60, 60)) // 60 requests per minute
       

        // Memory
        ->withConversationMemory()

        // Tracing with Dashboard integration
        // This automatically:
        // 1. Registers the agent with the dashboard (POST /api/v1/agents/register)
        // 2. Configures HttpExporter to send traces (POST /api/v1/traces/ingest)
        ->withTracing(
            $config['dashboard_url'],
            $config['dashboard_api_key'],
            [
                'project' => $config['project'],
                'environment' => $config['environment'],
                'version' => $config['version'],
                'description' => $config['description'],
                'tags' => ['customer-support', 'e-commerce', 'react-mode'],
            ]
        )

        // Debug
        ->withVerbose(true, 2)

        // Build
        ->build();

    echo "✅ Agent built and registered with dashboard!\n\n";

} catch (\Exception $e) {
    echo "❌ Failed to build agent: {$e->getMessage()}\n";
    exit(1);
}

// -----------------------------------------------------------------------------
// 2. GENERATE AGENT SCHEMA
// -----------------------------------------------------------------------------

echo "📊 Generating agent schema...\n\n";

$schema = AgentSchema::fromAgent($agent);

echo "Agent ID: {$schema->getAgentId()}\n";
echo "Name: {$schema->getName()}\n";

$summary = $schema->getSummary();
echo "Nodes: {$summary['total_nodes']}\n";
echo "Edges: {$summary['total_edges']}\n";
echo "Tools: {$summary['tool_count']}\n";
echo "Has ReAct: " . ($summary['has_react'] ? 'Yes' : 'No') . "\n";
echo "Has Middleware: " . ($summary['has_middleware'] ? 'Yes' : 'No') . "\n\n";

// Show nodes
echo "📍 Nodes:\n";
foreach ($schema->getNodes() as $node) {
    $icon = match($node['type']) {
        'input' => '🟢',
        'output' => '🔵',
        'agent' => '🤖',
        'llm' => '🧠',
        'tool' => '🔧',
        'memory' => '💾',
        'middleware' => '⚙️',
        'react' => '💭',
        default => '📦',
    };
    echo "  {$icon} [{$node['type']}] {$node['label']}\n";
}
echo "\n";

// -----------------------------------------------------------------------------
// 3. SAVE SCHEMA TO FILE (for manual testing)
// -----------------------------------------------------------------------------

$schemaFile = __DIR__ . '/agent-schema.json';
file_put_contents($schemaFile, $schema->toJson());
echo "💾 Schema saved to: {$schemaFile}\n\n";

// Save visualization format
$vizFile = __DIR__ . '/agent-visualization.json';
file_put_contents($vizFile, json_encode($schema->toVisualizationFormat(), JSON_PRETTY_PRINT));
echo "💾 Visualization saved to: {$vizFile}\n\n";

// -----------------------------------------------------------------------------
// 4. TRACING IS AUTO-CONFIGURED
// -----------------------------------------------------------------------------

// The withTracing() call in the builder automatically:
// 1. Registered the agent with POST {dashboard_url}/api/v1/agents/register
// 2. Configured HttpExporter to send traces to POST {dashboard_url}/api/v1/traces/ingest
// 3. Linked the agent_id to all traces

echo "📊 Tracing Configuration:\n";
echo "   Dashboard: {$config['dashboard_url']}\n";
echo "   Agent ID: {$schema->getAgentId()}\n";
echo "   Project: {$config['project']}\n";
echo "   Environment: {$config['environment']}\n\n";

// Get tracer instance (already configured by withTracing)
$tracer = Tracer::getInstance();

// -----------------------------------------------------------------------------
// 5. SIMULATE CONVERSATIONS
// -----------------------------------------------------------------------------

echo "╔══════════════════════════════════════════════════════════════════╗\n";
echo "║                    Starting Test Conversations                    ║\n";
echo "╚══════════════════════════════════════════════════════════════════╝\n\n";

$testMessages = [
    "Hi, I need help with my order #ORD-12345. It hasn't arrived yet.",
    "Can you check if there's an article about returns in your knowledge base?",
    "I'd like to request a refund for order #ORD-12345. The item arrived damaged.",
];

foreach ($testMessages as $index => $message) {
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "👤 User: {$message}\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

    try {
        // Agent.chat() automatically creates traces that are sent to the dashboard
        $response = $agent->chat($message);

        echo "🤖 Agent: {$response->getContent()}\n\n";

        // Show usage stats
        $usage = $response->getUsage();
        if ($usage) {
            echo "📊 Tokens: {$usage->getPromptTokens()} in / {$usage->getCompletionTokens()} out\n";
        }

        // Show ReAct steps if available
        $steps = $agent->getReActSteps();
        if (!empty($steps)) {
            echo "🔄 ReAct Steps: " . count($steps) . "\n";
        }

    } catch (\Exception $e) {
        echo "❌ Error: {$e->getMessage()}\n";
    }

    echo "\n";
}

echo "✅ All conversations completed. Traces sent to dashboard.\n\n";

// -----------------------------------------------------------------------------
// 6. FLUSH TRACES AND CLEANUP
// -----------------------------------------------------------------------------

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "📤 Flushing traces to dashboard...\n";
Tracer::getInstance()->flush();
Tracer::getInstance()->shutdown();

echo "\n✅ Done!\n";
echo "   Schema file: {$schemaFile}\n";
echo "   Visualization file: {$vizFile}\n";
echo "   Dashboard: {$config['dashboard_url']}\n\n";
