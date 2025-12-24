# Agent Registration & Dashboard Integration

This document describes how to register agents with the AgentPHP Dashboard for visualization, monitoring, and tracing.

## Overview

The Agent Registration system provides:

1. **Agent Schema**: A graph-based representation of your agent's architecture
2. **Dashboard Registration**: Register agents with the dashboard for visualization
3. **Trace Linking**: Link all traces to registered agents for complete observability

## Architecture

```
┌─────────────────┐     ┌──────────────────┐     ┌─────────────────┐
│   Your Agent    │────▶│  AgentRegistry   │────▶│   Dashboard     │
│   (AgentPHP)    │     │  (Registration)  │     │   (Metrics UI)  │
└─────────────────┘     └──────────────────┘     └─────────────────┘
         │                       │                       │
         │                       ▼                       │
         │              ┌──────────────────┐            │
         │              │   AgentSchema    │            │
         │              │  (Node Graph)    │            │
         │              └──────────────────┘            │
         │                                              │
         │              ┌──────────────────┐            │
         └─────────────▶│   HttpExporter   │───────────▶│
                        │    (Traces)      │
                        └──────────────────┘
```

## Quick Start

### 1. Register Agent and Enable Tracing

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\AgentRegistry;

// Create your agent
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withName('Customer Support Bot')
    ->withSystemPrompt('You are a helpful customer support agent.')
    ->withTool(new SearchKnowledgeBaseTool())
    ->withTool(new CreateTicketTool())
    ->build();

// Register and enable tracing
$registry = new AgentRegistry(
    'https://dashboard.agentphp.dev',
    'your-api-key',
    'your-tenant-id'
);

$tracer = $registry->registerAndTrace($agent, [
    'project' => 'customer-support',
    'environment' => 'production',
    'version' => '1.2.0',
]);

// Now all chat interactions are traced!
$response = $agent->chat('How can I reset my password?');
```

### 2. Using Environment Variables

```php
// Set environment variables:
// AGENTPHP_DASHBOARD_URL=https://dashboard.agentphp.dev
// AGENTPHP_API_KEY=your-api-key
// AGENTPHP_TENANT_ID=your-tenant-id

$registry = AgentRegistry::fromEnvironment();
$registration = $registry->register($agent);

echo "View your agent: " . $registration->getDashboardUrl();
```

## Agent Schema

The `AgentSchema` class generates a node-based representation of your agent's architecture.

### Generated Nodes

| Node Type | Description |
|-----------|-------------|
| `input` | Entry point for user messages |
| `output` | Final response output |
| `agent` | Main agent orchestrator |
| `llm` | LLM provider (OpenAI, Anthropic, etc.) |
| `memory` | Conversation memory |
| `tool` | Individual tools |
| `middleware` | Request/response middlewares |
| `react` | ReAct loop (if enabled) |

### Generated Edges

| Edge Type | Description |
|-----------|-------------|
| `flow` | Main data flow |
| `tool_call` | Tool execution |
| `context` | Memory context |
| `middleware` | Middleware processing |

### Manual Schema Generation

```php
use AgentPHP\Tracing\AgentSchema;

$schema = AgentSchema::fromAgent($agent);

// Get the node graph
$nodes = $schema->getNodes();
$edges = $schema->getEdges();

// Get schema summary
$summary = $schema->getSummary();
// [
//     'total_nodes' => 8,
//     'total_edges' => 12,
//     'has_react' => false,
//     'has_tools' => true,
//     'tool_count' => 2,
// ]

// Export as JSON
echo $schema->toJson();

// Get visualization-ready format (for React Flow, D3, etc.)
$visualization = $schema->toVisualizationFormat();
```

### Visualization Format

The `toVisualizationFormat()` method returns data compatible with popular graph libraries:

```php
$visual = $schema->toVisualizationFormat();

// Returns:
// [
//     'nodes' => [
//         [
//             'id' => 'llm',
//             'type' => 'llm',
//             'data' => ['label' => 'openai', 'provider' => 'openai', 'model' => 'gpt-4'],
//             'position' => ['x' => 300, 'y' => 200],
//             'style' => ['background' => '#f59e0b', 'color' => '#ffffff'],
//         ],
//         // ... more nodes
//     ],
//     'edges' => [
//         [
//             'id' => 'e_0',
//             'source' => 'input',
//             'target' => 'agent',
//             'type' => 'flow',
//             'animated' => false,
//             'style' => ['stroke' => '#9ca3af'],
//         ],
//         // ... more edges
//     ],
// ]
```

## Agent Registration

### Full Registration Flow

```php
use AgentPHP\Tracing\AgentRegistry;
use AgentPHP\Tracing\Tracer;

// 1. Create registry
$registry = new AgentRegistry(
    'https://dashboard.agentphp.dev',
    'your-api-key',
    'tenant-123'
);

// 2. Register agent
$registration = $registry->register($agent, [
    'project' => 'my-project',
    'environment' => 'production',
    'version' => '2.0.0',
    'tags' => ['chatbot', 'support'],
    'description' => 'Customer support agent with FAQ search',
]);

// 3. Access registration details
echo "Agent ID: " . $registration->getAgentId();
echo "Dashboard: " . $registration->getDashboardUrl();
echo "Trace Endpoint: " . $registration->getTraceEndpoint();

// 4. Create exporter linked to this agent
$exporter = $registry->createExporter($registration, [
    'batch_size' => 100,
    'timeout' => 30,
]);

// 5. Configure tracer
$tracer = Tracer::getInstance('my-service');
$tracer->addExporter($exporter);
```

### AgentRegistration Object

The registration response contains:

```php
$registration->getAgentId();       // Unique agent identifier
$registration->getTraceKey();      // API key for trace submission
$registration->getDashboardUrl();  // Direct link to dashboard UI
$registration->getTraceEndpoint(); // Endpoint for HttpExporter
$registration->getSchema();        // The agent's schema
$registration->getProject();       // Project name
$registration->getEnvironment();   // Environment (dev, staging, prod)
$registration->getVersion();       // Agent version
$registration->getTags();          // Associated tags
```

### List Registered Agents

```php
// List all agents
$agents = $registry->list();

// Filter by project
$agents = $registry->list(['project' => 'my-project']);

// Filter by environment
$agents = $registry->list(['environment' => 'production']);
```

### Update Registration

```php
// After modifying agent (adding tools, changing config, etc.)
$agent->addTool(new NewTool());

$registration = $registry->update($agent, [
    'version' => '2.1.0',
]);
```

### Unregister Agent

```php
$success = $registry->unregister($registration->getAgentId());
```

## HttpExporter Integration

### From Registration

```php
use AgentPHP\Tracing\Exporters\HttpExporter;

// Create from registration (recommended)
$exporter = HttpExporter::fromRegistration($registration);

// Or manually with registration config
$exporter = new HttpExporter($registration->toExporterConfig([
    'batch_size' => 50,
    'compress' => true,
]));
```

### Manual Configuration

```php
$exporter = HttpExporter::create(
    'https://dashboard.agentphp.dev/api/v1/traces',
    'your-trace-key',
    [
        'agent_id' => 'agent_abc123',  // Link traces to agent
        'global_tags' => [
            'project' => 'my-project',
            'environment' => 'production',
        ],
    ]
);
```

## Trace Data Structure

When traces are sent to the dashboard, they include:

```json
{
    "agent_id": "agent_abc123",
    "spans": [
        {
            "trace_id": "abc123...",
            "span_id": "def456...",
            "parent_span_id": null,
            "name": "agent.chat.CustomerBot",
            "kind": "agent",
            "start_time_ns": 1703001234567890000,
            "end_time_ns": 1703001234789012000,
            "duration_ms": 221.12,
            "status": "ok",
            "attributes": {
                "agent.name": "CustomerBot",
                "llm.provider": "openai",
                "llm.model": "gpt-4",
                "llm.input_tokens": 150,
                "llm.output_tokens": 75,
                "tools.called": true,
                "tools.count": 2
            },
            "events": [
                {
                    "name": "chat.input",
                    "timestamp": 1703001234567890,
                    "attributes": {
                        "input.content": "How do I reset my password?",
                        "input.length": 28
                    }
                },
                {
                    "name": "chat.output",
                    "timestamp": 1703001234789012,
                    "attributes": {
                        "output.content": "To reset your password...",
                        "output.length": 150
                    }
                }
            ],
            "llm": {
                "provider": "openai",
                "model": "gpt-4",
                "input_tokens": 150,
                "output_tokens": 75,
                "total_tokens": 225,
                "cost_usd": 0.0045
            }
        }
    ],
    "metadata": {
        "sent_at": 1703001235.123,
        "sdk_version": "1.5.0",
        "sdk_language": "php",
        "span_count": 5
    },
    "tenant": {
        "id": "tenant-123",
        "name": "My Company"
    }
}
```

## Dashboard Features (Coming Soon)

The AgentPHP Dashboard will provide:

### Agent View
- Visual node graph of agent architecture
- Real-time configuration display
- Version history

### Metrics
- Request volume and latency
- Token usage and costs
- Error rates and types
- Tool usage statistics

### Traces
- Full trace timeline view
- Span details with attributes
- Chat message content
- Tool call/result inspection

### Alerts
- Cost threshold alerts
- Error rate monitoring
- Latency anomaly detection

## Example: Complete Integration

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\AgentRegistry;
use AgentPHP\Tracing\Tracer;

// Configure
$dashboardUrl = getenv('AGENTPHP_DASHBOARD_URL');
$apiKey = getenv('AGENTPHP_API_KEY');
$tenantId = getenv('AGENTPHP_TENANT_ID');

// Build agent
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withName('ProductAssistant')
    ->withSystemPrompt('You help customers find products.')
    ->withTool(new SearchProductsTool())
    ->withTool(new GetProductDetailsTool())
    ->withTool(new AddToCartTool())
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Register
$registry = new AgentRegistry($dashboardUrl, $apiKey, $tenantId);
$registration = $registry->register($agent, [
    'project' => 'e-commerce',
    'environment' => getenv('APP_ENV') ?: 'development',
    'version' => '1.0.0',
    'description' => 'Product search and cart management agent',
]);

// Set up tracing
$exporter = $registry->createExporter($registration);
$tracer = Tracer::getInstance('product-assistant');
$tracer->addExporter($exporter);

// Attach tracer to agent
AgentTracer::attach($agent, $tracer);

// Log registration
echo "Agent registered!\n";
echo "Dashboard: {$registration->getDashboardUrl()}\n";
echo "Schema nodes: " . count($registration->getSchema()->getNodes()) . "\n";

// Use agent - all interactions are now traced
$response = $agent->chat('I need a laptop for gaming under $1500');
echo $response->getContent();

// Flush traces on shutdown
register_shutdown_function(function() use ($tracer) {
    $tracer->flush();
    $tracer->shutdown();
});
```

## API Reference

### AgentSchema

| Method | Description |
|--------|-------------|
| `fromAgent(Agent $agent, ?string $agentId = null)` | Create schema from agent |
| `getAgentId()` | Get unique agent ID |
| `getName()` | Get agent name |
| `getNodes()` | Get all nodes |
| `getEdges()` | Get all edges |
| `getSummary()` | Get schema summary |
| `getConfig()` | Get agent configuration |
| `toArray()` | Convert to array |
| `toJson()` | Convert to JSON |
| `toVisualizationFormat()` | Get visualization-ready format |

### AgentRegistry

| Method | Description |
|--------|-------------|
| `fromEnvironment()` | Create from env vars |
| `register(Agent $agent, array $options)` | Register agent |
| `update(Agent $agent, array $options)` | Update registration |
| `unregister(string $agentId)` | Unregister agent |
| `get(string $agentId)` | Get registration |
| `list(array $filters)` | List registered agents |
| `createExporter(AgentRegistration $reg)` | Create HttpExporter |
| `registerAndTrace(Agent $agent, array $options)` | Register + setup tracing |

### AgentRegistration

| Method | Description |
|--------|-------------|
| `getAgentId()` | Get agent ID |
| `getTraceKey()` | Get trace API key |
| `getDashboardUrl()` | Get dashboard URL |
| `getTraceEndpoint()` | Get trace endpoint |
| `getSchema()` | Get agent schema |
| `getProject()` | Get project name |
| `getEnvironment()` | Get environment |
| `getVersion()` | Get version |
| `getTags()` | Get tags |
| `toExporterConfig(array $overrides)` | Get HttpExporter config |
