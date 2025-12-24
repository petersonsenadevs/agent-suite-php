# SDK Data Analysis for Dashboard Features

This document analyzes the data the AgentPHP SDK currently provides and identifies what's needed for implementing LangSmith Studio-like dashboard features.

## Target Dashboard Features

Based on LangSmith Studio, we need to implement:

1. **Agent Studio** - Graph mode (visual flow) + Chat mode (interactive)
2. **Monitoring Dashboard** - Charts for traces, LLM calls, cost, tokens, latency, errors
3. **Agent Builder** - Visual agent configuration with code export

---

## 1. Current SDK Data Available

### 1.1 Tracing Data (via HttpExporter)

The SDK sends the following payload to the dashboard:

```json
{
  "agent_id": "customer-support-01",
  "trace_id": "trace-uuid-12345",
  "name": "session.MyAgent",
  "spans": [
    {
      "id": "span-001",
      "trace_id": "trace-uuid-12345",
      "parent_span_id": null,
      "name": "session.MyAgent",
      "kind": "agent|llm|tool|internal|orchestrator|workflow",
      "start_time_ns": 1700000000000000,
      "end_time_ns": 1700000000500000,
      "status": "ok|error|unset",
      "attributes": {
        // Session attributes
        "session.id": "session_abc123",
        "session.chat_count": 5,

        // Agent attributes
        "agent.name": "MyAgent",
        "agent.has_tools": true,
        "agent.tool_count": 3,
        "agent.react_enabled": true,

        // LLM attributes
        "llm.provider": "openai",
        "llm.model": "gpt-4o",
        "llm.input_tokens": 150,
        "llm.output_tokens": 200,
        "llm.tokens.total": 350,
        "llm.cost_usd": 0.0035,

        // Chat attributes
        "user_prompt": "Hello, how are you?",
        "user_prompt_length": 21,
        "assistant_response": "I'm doing well...",
        "assistant_response_length": 45,
        "finish_reason": "stop",
        "conversation.message_count": 4,
        "conversation.history": [...],

        // Tool attributes
        "tool.id": "call_xyz",
        "tool.name": "calculator",
        "tool.arguments": "{...}",
        "tool.arguments.count": 2,
        "tool.result": "42",
        "tool.result.length": 2,
        "tool.success": true,
        "tools.called": true,
        "tools.count": 1,
        "tools.names": ["calculator"],

        // ReAct attributes
        "react.enabled": true,
        "react.max_steps": 5,
        "react.total_steps": 3,
        "react.thought_count": 3,
        "react.action_count": 2,
        "react.observation_count": 2,
        "react.step": 1,
        "react.type": "thought|action|observation",
        "thought.content": "I need to...",
        "react.final_answer": "The result is..."
      },
      "llm": {
        "provider": "openai",
        "model": "gpt-4o",
        "input_tokens": 150,
        "output_tokens": 200,
        "cost_usd": 0.0035
      }
    }
  ]
}
```

### 1.2 Span Kinds Available

- `agent` - Root agent spans and session spans
- `llm` - Chat/LLM call spans
- `tool` - Tool execution spans
- `internal` - Internal operations (ReAct steps)
- `orchestrator` - Multi-agent orchestration
- `workflow` - Workflow execution

### 1.3 Events Captured

- `session.start`, `session.end`
- `chat.input`, `chat.output`
- `tool.start`, `tool.complete`, `tool.error`
- `react.loop_start`, `react.loop_end`
- `react.thought`, `react.action`, `react.observation`, `react.final_answer`
- `exception` (with type, message, stacktrace)

---

## 2. Dashboard Feature Requirements

### 2.1 Agent Studio - Graph Mode

**Purpose**: Visualize agent execution flow similar to LangSmith Studio graph

**Data AVAILABLE:**
- Span hierarchy (parent_span_id relationships)
- Span names and kinds (agent, llm, tool, internal)
- Span durations (start_time_ns, end_time_ns)
- ReAct steps (thought, action, observation)
- Tool calls and results

**Data MISSING:**
- ❌ **Graph node definitions** - The SDK doesn't send a pre-defined graph structure
- ❌ **Node state/metadata** - Input/output for each node
- ❌ **Edge definitions** - Connections between nodes

**RECOMMENDATION:**
The graph should be constructed dynamically from spans:
1. Parse span hierarchy into nodes
2. Create edges from parent-child relationships
3. Use span kind for node styling
4. Use span name for node labels

**Implementation Approach:**
```
session.MyAgent (root)
├── chat.1 (llm node)
│   └── tool.calculator (tool node)
├── chat.2 (llm node)
│   ├── react.thought.1 (internal node)
│   ├── react.action.1 (internal node)
│   │   └── tool.weather (tool node)
│   └── react.observation.1 (internal node)
└── chat.3 (llm node)
```

### 2.2 Agent Studio - Chat Mode

**Purpose**: Interactive chat with the agent from the dashboard

**Data AVAILABLE:**
- Agent ID for targeting specific agent
- Session management (startSession, endSession)
- Full chat history (conversation.history attribute)

**Data MISSING:**
- ❌ **Live chat endpoint** - SDK sends traces but doesn't receive commands
- ❌ **Agent registration endpoint** - For agent discovery

**RECOMMENDATION:**
Need new SDK feature: **LiveAgent API**
- Register agent with WebSocket/SSE endpoint
- Allow dashboard to send chat messages
- Stream responses back to dashboard

**Alternative:**
Dashboard could generate code snippets that users run locally, with results sent via tracing.

### 2.3 Monitoring Dashboard

**Purpose**: Charts showing traces, latency, tokens, cost, errors, etc.

**Data AVAILABLE (can compute from spans):**
- ✅ **Traces**: Count of root spans per time period
- ✅ **LLM Calls**: Count of spans with kind=llm
- ✅ **Tokens**: Sum of llm.input_tokens + llm.output_tokens
- ✅ **Cost**: Sum of llm.cost_usd (if populated)
- ✅ **Latency**: Compute from duration_ms (p50, p90, p99)
- ✅ **Error Rate**: Count of spans with status=error
- ✅ **Tool Usage**: Count of spans with kind=tool, grouped by tool.name
- ✅ **Model Usage**: Group by llm.model
- ✅ **Provider Distribution**: Group by llm.provider

**Data MISSING:**
- ⚠️ **Cost calculation** - SDK doesn't calculate cost automatically

**RECOMMENDATION:**
Add cost calculation in SDK based on model pricing:
```php
// In AgentTracer or Span
private function calculateCost(string $provider, string $model, int $inputTokens, int $outputTokens): float
{
    $pricing = [
        'openai' => [
            'gpt-4o' => ['input' => 0.0025, 'output' => 0.01],
            'gpt-4o-mini' => ['input' => 0.00015, 'output' => 0.0006],
            // ...
        ],
        'anthropic' => [
            'claude-3-opus' => ['input' => 0.015, 'output' => 0.075],
            // ...
        ]
    ];
    // Calculate per 1K tokens
}
```

### 2.4 Agent Builder

**Purpose**: Visual configuration of agents with code export

**Data AVAILABLE:**
- ✅ Agent configuration (AgentConfig with toArray())
- ✅ Tool definitions (AbstractTool with toProviderFormat())
- ✅ Middleware list (Pipeline with getMiddlewares())
- ✅ Provider info (getName(), getModel())

**Data MISSING:**
- ⚠️ **Tool source code** - Can't reconstruct tool implementations
- ⚠️ **Middleware configuration** - Middleware parameters not exposed

**RECOMMENDATION:**
Add serialization methods:

```php
// In Agent class - new method
public function toExportableConfig(): array
{
    return [
        'name' => $this->config->getName(),
        'provider' => [
            'type' => $this->provider->getName(),
            'model' => $this->provider->getModel(),
        ],
        'config' => $this->config->toArray(),
        'tools' => array_map(fn($t) => [
            'name' => $t->getName(),
            'description' => $t->getDescription(),
            'parameters' => $t->getParameters(),
            'requires_approval' => $t->requiresApproval(),
        ], $this->tools->all()),
        'middlewares' => array_map(fn($m) => [
            'class' => get_class($m),
            'config' => method_exists($m, 'toArray') ? $m->toArray() : [],
        ], $this->pipeline->getMiddlewares()),
        'memory' => [
            'type' => get_class($this->memory),
            'max_tokens' => $this->config->getMaxContextTokens(),
        ],
    ];
}
```

**Code Export Template:**
```php
<?php
// Generated by AgentPHP Dashboard
// Agent: {{name}}
// Created: {{timestamp}}

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

{{#tools}}
class {{className}} extends AbstractTool
{
    protected string $name = '{{name}}';
    protected string $description = '{{description}}';
    protected array $parameters = {{parameters}};

    protected function handle(array $arguments): mixed
    {
        // TODO: Implement tool logic
        throw new \Exception('Implement {{name}} tool');
    }
}
{{/tools}}

$agent = AgentBuilder::create()
    ->with{{providerMethod}}($apiKey, '{{model}}')
    ->withName('{{name}}')
    ->withSystemPrompt('{{systemPrompt}}')
{{#tools}}
    ->withTool(new {{className}}())
{{/tools}}
{{#middlewares}}
    ->{{middlewareMethod}}({{middlewareParams}})
{{/middlewares}}
{{#memory}}
    ->{{memoryMethod}}({{memoryParams}})
{{/memory}}
{{#react}}
    ->withReActMode(true)
    ->withMaxReasoningSteps({{maxSteps}})
{{/react}}
    ->build();
```

---

## 3. Data Flow Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                         PHP Application                          │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────────┐  │
│  │   Agent     │  │   Tools     │  │     AgentTracer         │  │
│  │  (chat)     │──│  (execute)  │──│  (spans, attributes)    │  │
│  └─────────────┘  └─────────────┘  └───────────┬─────────────┘  │
└───────────────────────────────────────────────┬─────────────────┘
                                                │
                                    ┌───────────▼───────────┐
                                    │    HttpExporter       │
                                    │ POST /api/v1/traces   │
                                    └───────────┬───────────┘
                                                │
┌───────────────────────────────────────────────▼─────────────────┐
│                        Dashboard Backend                         │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────────┐  │
│  │  Ingest API │  │  Database   │  │     Aggregation         │  │
│  │ /traces     │──│  (spans)    │──│  (metrics, charts)      │  │
│  └─────────────┘  └─────────────┘  └─────────────────────────┘  │
└─────────────────────────────────────────────────────────────────┘
                                                │
┌───────────────────────────────────────────────▼─────────────────┐
│                        Dashboard Frontend                        │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────────┐  │
│  │ Agent Studio│  │ Monitoring  │  │    Agent Builder        │  │
│  │ Graph/Chat  │  │  Charts     │  │  Config + Export        │  │
│  └─────────────┘  └─────────────┘  └─────────────────────────┘  │
└─────────────────────────────────────────────────────────────────┘
```

---

## 4. Required SDK Changes

### 4.1 High Priority

1. **Add cost calculation to Span**
```php
// In Span::setLLMAttributes()
$this->cost = $this->calculateCost($provider, $model, $inputTokens, $outputTokens);
```

2. **Add Agent::toExportableConfig()**
```php
public function toExportableConfig(): array
```

3. **Add Middleware::toArray() to all middlewares**
```php
// In each middleware class
public function toArray(): array
{
    return [
        'type' => 'retry',
        'max_retries' => $this->maxRetries,
        'delay_ms' => $this->delayMs,
        // ...
    ];
}
```

### 4.2 Medium Priority

4. **Add agent registration endpoint**
```php
// New class: AgentRegistry
class AgentRegistry
{
    public function register(Agent $agent): string; // Returns agent_id
    public function heartbeat(string $agentId): void;
    public function deregister(string $agentId): void;
}
```

5. **Add graph node representation**
```php
// In AgentTracer - optional
public function getExecutionGraph(): array
{
    // Build graph from spans
    return [
        'nodes' => [...],
        'edges' => [...],
    ];
}
```

### 4.3 Low Priority (Future)

6. **Live chat capability**
- WebSocket/SSE support for real-time chat from dashboard
- Requires significant architectural changes

---

## 5. Dashboard API Endpoints Required

### Existing (from traces ingest)
- `POST /api/v1/traces/ingest` - Receive trace data

### New Required
- `POST /api/v1/agents/register` - Register agent
- `GET /api/v1/agents` - List registered agents
- `GET /api/v1/agents/:id` - Get agent details
- `GET /api/v1/agents/:id/traces` - Get traces for agent
- `GET /api/v1/agents/:id/config` - Get exportable config
- `GET /api/v1/metrics/overview` - Aggregated metrics
- `GET /api/v1/metrics/traces` - Trace count over time
- `GET /api/v1/metrics/latency` - Latency percentiles
- `GET /api/v1/metrics/tokens` - Token usage over time
- `GET /api/v1/metrics/cost` - Cost over time
- `GET /api/v1/metrics/errors` - Error rate over time

---

## 6. Summary

### What Works Today
- ✅ Full trace data with spans
- ✅ Token counts (input/output)
- ✅ Tool execution tracking
- ✅ ReAct step tracking
- ✅ Session grouping
- ✅ Error tracking

### What Needs SDK Changes
- ⚠️ Cost calculation (add pricing table)
- ⚠️ Middleware serialization (add toArray())
- ⚠️ Agent config export (add toExportableConfig())

### What Needs Dashboard Work
- ❌ Graph visualization (construct from spans)
- ❌ Metrics aggregation (compute from span data)
- ❌ Agent Builder UI (form + code generation)
- ❌ Code export templates

### Nice to Have (Future)
- ❌ Live chat from dashboard
- ❌ Real-time streaming of traces
- ❌ Agent discovery/registry
