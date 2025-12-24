# Dashboard Specifications

This document provides detailed specifications for implementing LangSmith Studio-like features in the AgentPHP Dashboard.

---

## 1. Agent Studio

### 1.1 Overview

The Agent Studio provides two modes for interacting with agents:
- **Graph Mode**: Visual representation of agent execution flow
- **Chat Mode**: Interactive chat interface

### 1.2 Graph Mode Specification

#### Purpose
Visualize agent execution as a flow diagram similar to LangSmith Studio, showing the path of execution through different nodes (LLM calls, tools, ReAct steps).

#### Data Source
Construct graph from trace spans:

```typescript
interface GraphNode {
  id: string;           // span_id
  type: 'agent' | 'llm' | 'tool' | 'thought' | 'action' | 'observation';
  label: string;        // span name
  status: 'ok' | 'error' | 'running';
  duration_ms: number;
  attributes: Record<string, any>;
  children: string[];   // child span IDs
}

interface GraphEdge {
  source: string;       // parent span_id
  target: string;       // child span_id
  label?: string;       // optional label (e.g., "tool_call")
}

interface ExecutionGraph {
  trace_id: string;
  nodes: GraphNode[];
  edges: GraphEdge[];
  root_node: string;
}
```

#### Graph Construction Algorithm

```typescript
function buildGraphFromSpans(spans: Span[]): ExecutionGraph {
  const nodes: Map<string, GraphNode> = new Map();
  const edges: GraphEdge[] = [];
  let rootNode: string | null = null;

  // Create nodes
  for (const span of spans) {
    const node: GraphNode = {
      id: span.id,
      type: mapKindToType(span.kind),
      label: formatLabel(span.name),
      status: span.status,
      duration_ms: span.end_time_ns
        ? (span.end_time_ns - span.start_time_ns) / 1e6
        : 0,
      attributes: span.attributes,
      children: []
    };
    nodes.set(span.id, node);

    if (span.parent_span_id === null) {
      rootNode = span.id;
    }
  }

  // Create edges and build parent-child relationships
  for (const span of spans) {
    if (span.parent_span_id !== null) {
      const parentNode = nodes.get(span.parent_span_id);
      if (parentNode) {
        parentNode.children.push(span.id);
        edges.push({
          source: span.parent_span_id,
          target: span.id
        });
      }
    }
  }

  return {
    trace_id: spans[0]?.trace_id ?? '',
    nodes: Array.from(nodes.values()),
    edges,
    root_node: rootNode ?? ''
  };
}

function mapKindToType(kind: string): GraphNode['type'] {
  switch (kind) {
    case 'agent': return 'agent';
    case 'llm': return 'llm';
    case 'tool': return 'tool';
    case 'internal':
      // Determine from span name
      if (name.includes('thought')) return 'thought';
      if (name.includes('action')) return 'action';
      if (name.includes('observation')) return 'observation';
      return 'agent';
    default: return 'agent';
  }
}
```

#### Visual Design

```
┌─────────────────────────────────────────────────────────────────┐
│                         Graph View                               │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│    ┌──────────────┐                                             │
│    │   session    │  ← Root node (agent kind)                   │
│    │   456ms      │                                             │
│    └──────┬───────┘                                             │
│           │                                                      │
│    ┌──────▼───────┐                                             │
│    │   chat.1     │  ← LLM node                                 │
│    │   123ms      │                                             │
│    └──────┬───────┘                                             │
│           │                                                      │
│    ┌──────▼───────┐                                             │
│    │ calculator   │  ← Tool node                                │
│    │   23ms       │                                             │
│    └──────┬───────┘                                             │
│           │                                                      │
│    ┌──────▼───────┐                                             │
│    │   chat.2     │                                             │
│    │   156ms      │                                             │
│    └─────────────┘                                              │
│                                                                  │
└─────────────────────────────────────────────────────────────────┘
```

#### Node Styling

| Node Type | Color | Icon |
|-----------|-------|------|
| agent | Blue (#3B82F6) | 🤖 |
| llm | Purple (#8B5CF6) | 💬 |
| tool | Green (#10B981) | 🔧 |
| thought | Yellow (#F59E0B) | 💭 |
| action | Orange (#F97316) | ⚡ |
| observation | Cyan (#06B6D4) | 👁️ |
| error | Red (#EF4444) | ❌ |

#### Interactivity

1. **Click node**: Show node details panel
   - Span attributes
   - Input/output content
   - Token usage
   - Duration

2. **Hover node**: Show quick stats tooltip

3. **Zoom/Pan**: Navigate large graphs

4. **Timeline view**: Toggle between graph and timeline

### 1.3 Chat Mode Specification

#### Purpose
Interactive chat interface to test agents directly from the dashboard.

#### Implementation Options

**Option A: Code Snippet (Recommended for v1)**
```typescript
// Dashboard generates code snippet for local execution
const codeSnippet = `
<?php
require_once 'vendor/autoload.php';

$agent = AgentBuilder::create()
    ->withOpenAI('YOUR_API_KEY', '${agent.model}')
    ->withTracing('${dashboardUrl}', '${apiKey}')
    ->build();

$response = $agent->chat('Your message here');
echo $response->getContent();
`;
```

**Option B: Proxy Chat (Future)**
- Dashboard acts as proxy
- Requires user to provide API keys
- More complex security considerations

#### UI Design

```
┌─────────────────────────────────────────────────────────────────┐
│  Agent: customer-support-01          │  Mode: [Graph] [Chat]    │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │ 👤 User:                                                    │ │
│  │ How can I return my order?                                  │ │
│  └─────────────────────────────────────────────────────────────┘ │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │ 🤖 Agent:                                                   │ │
│  │ I'd be happy to help you with your return...                │ │
│  │                                                             │ │
│  │ [View Trace] [View Graph]                                   │ │
│  └─────────────────────────────────────────────────────────────┘ │
│                                                                  │
├─────────────────────────────────────────────────────────────────┤
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │ Type your message...                                   [Send] │
│  └─────────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────┘
```

---

## 2. Monitoring Dashboard

### 2.1 Overview

Real-time metrics dashboard showing agent performance, usage, and costs.

### 2.2 Metrics Specification

#### Available Metrics (from trace data)

| Metric | Source | Aggregation |
|--------|--------|-------------|
| Traces | Count of root spans | Sum per time period |
| LLM Calls | Count of kind=llm spans | Sum per time period |
| Tokens (Input) | Sum of llm.input_tokens | Sum per time period |
| Tokens (Output) | Sum of llm.output_tokens | Sum per time period |
| Cost | Sum of llm.cost_usd | Sum per time period |
| Latency | duration_ms from spans | p50, p90, p99 |
| Error Rate | Count of status=error / total | Percentage |
| Tool Usage | Count by tool.name | Count per tool |

#### API Endpoints

```typescript
// GET /api/v1/metrics/overview
interface MetricsOverview {
  period: string;  // "1h", "24h", "7d", "30d"
  traces: {
    total: number;
    trend: number;  // percentage change
  };
  llm_calls: {
    total: number;
    trend: number;
  };
  tokens: {
    input: number;
    output: number;
    total: number;
    trend: number;
  };
  cost: {
    total_usd: number;
    trend: number;
  };
  latency: {
    p50_ms: number;
    p90_ms: number;
    p99_ms: number;
  };
  errors: {
    count: number;
    rate: number;  // 0-1
  };
}

// GET /api/v1/metrics/timeseries?metric=traces&period=24h&interval=1h
interface TimeseriesData {
  metric: string;
  period: string;
  interval: string;
  data: Array<{
    timestamp: string;  // ISO 8601
    value: number;
  }>;
}

// GET /api/v1/metrics/breakdown?by=model&period=24h
interface BreakdownData {
  dimension: string;
  period: string;
  data: Array<{
    label: string;
    count: number;
    percentage: number;
  }>;
}
```

### 2.3 Dashboard Layout

```
┌─────────────────────────────────────────────────────────────────────────────┐
│  Monitoring Dashboard                                    Period: [24h ▼]    │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ┌─────────────┐ ┌─────────────┐ ┌─────────────┐ ┌─────────────┐            │
│  │   Traces    │ │  LLM Calls  │ │   Tokens    │ │    Cost     │            │
│  │    1,234    │ │    2,456    │ │   456.7K    │ │   $12.34    │            │
│  │   ↑ +12%    │ │   ↑ +8%     │ │   ↓ -3%     │ │   ↑ +15%    │            │
│  └─────────────┘ └─────────────┘ └─────────────┘ └─────────────┘            │
│                                                                              │
│  ┌────────────────────────────────────┐ ┌────────────────────────────────┐  │
│  │         Traces Over Time           │ │         Latency (p50/p99)      │  │
│  │                                    │ │                                │  │
│  │     ╭───────────────────────╮      │ │     ╭───────────────────╮     │  │
│  │    ╱                         ╲     │ │    ╱ ╲                 ╱      │  │
│  │   ╱                           ╲    │ │   ╱   ╲───────────────╱       │  │
│  │  ╱                             ╲   │ │  ╱                            │  │
│  │ ╱                               ╲  │ │ ╱                             │  │
│  └────────────────────────────────────┘ └────────────────────────────────┘  │
│                                                                              │
│  ┌────────────────────────────────────┐ ┌────────────────────────────────┐  │
│  │      Tokens by Model               │ │       Error Rate               │  │
│  │                                    │ │                                │  │
│  │  gpt-4o ████████████ 45%           │ │     ╭─────────────────╮        │  │
│  │  gpt-4o-mini ██████ 30%            │ │    ╱                   ╲       │  │
│  │  claude-3 ████ 20%                 │ │   ╱                     ╲      │  │
│  │  other ██ 5%                       │ │  ╱───────────────────────╲     │  │
│  │                                    │ │ ╱                         ╲    │  │
│  └────────────────────────────────────┘ └────────────────────────────────┘  │
│                                                                              │
│  ┌────────────────────────────────────┐ ┌────────────────────────────────┐  │
│  │      Top Tools Used                │ │      Cost Breakdown            │  │
│  │                                    │ │                                │  │
│  │  1. calculator     234 calls       │ │   Input Tokens:    $4.56       │  │
│  │  2. search         189 calls       │ │   Output Tokens:   $7.78       │  │
│  │  3. weather        156 calls       │ │   ─────────────────────────    │  │
│  │  4. database       98 calls        │ │   Total:           $12.34      │  │
│  │  5. email          45 calls        │ │                                │  │
│  └────────────────────────────────────┘ └────────────────────────────────┘  │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

### 2.4 Chart Components

#### Traces Over Time
- Type: Line chart
- X-axis: Time
- Y-axis: Count
- Data: Aggregated trace count per interval

#### Latency Chart
- Type: Multi-line chart
- Lines: p50, p90, p99
- X-axis: Time
- Y-axis: Milliseconds

#### Token Usage by Model
- Type: Horizontal bar chart or pie chart
- Segments: Model names
- Values: Token counts

#### Error Rate
- Type: Line chart with threshold line
- X-axis: Time
- Y-axis: Percentage (0-100%)
- Alert threshold: Configurable (default 5%)

---

## 3. Agent Builder

### 3.1 Overview

Visual interface for configuring agents with code export capability.

### 3.2 Builder Form Specification

#### Sections

1. **Basic Configuration**
   - Agent Name
   - System Prompt (textarea)

2. **Provider Selection**
   - Provider Type (dropdown): OpenAI, Anthropic, Google, Groq, Ollama
   - Model (dropdown): Based on provider
   - API Key (password input, not stored)

3. **Advanced Settings**
   - Temperature (slider: 0.0 - 2.0)
   - Max Tokens (number input)
   - Timeout (seconds)

4. **Tools**
   - List of tool definitions
   - Add Tool button
   - Tool editor (name, description, parameters JSON)

5. **Middlewares**
   - Checkbox list with configuration:
     - [ ] Retry (max_retries, initial_delay_ms, multiplier)
     - [ ] Rate Limit (max_requests, window_seconds)
     - [ ] Cache (ttl)
     - [ ] Timeout (timeout_seconds)
     - [ ] Logging

6. **Memory**
   - Memory Type (dropdown): Conversation, SlidingWindow, Summary
   - Max Tokens (for SlidingWindow)

7. **ReAct Mode**
   - [ ] Enable ReAct Mode
   - Max Reasoning Steps (number)
   - Custom Thought Prompt (textarea)

8. **Tracing**
   - [ ] Enable Tracing
   - Dashboard URL (auto-filled)
   - API Key (auto-filled)

### 3.3 Data Model

```typescript
interface AgentBuilderConfig {
  name: string;
  system_prompt: string;
  provider: {
    type: 'openai' | 'anthropic' | 'google' | 'groq' | 'ollama';
    model: string;
  };
  settings: {
    temperature: number;
    max_tokens?: number;
    timeout: number;
  };
  tools: Array<{
    name: string;
    description: string;
    parameters: object;
    requires_approval: boolean;
  }>;
  middlewares: {
    retry?: {
      max_retries: number;
      initial_delay_ms: number;
      multiplier: number;
    };
    rate_limit?: {
      max_requests: number;
      window_seconds: number;
    };
    cache?: {
      ttl: number;
    };
    timeout?: {
      timeout_seconds: number;
    };
    logging?: boolean;
  };
  memory: {
    type: 'conversation' | 'sliding_window' | 'summary';
    max_tokens?: number;
  };
  react: {
    enabled: boolean;
    max_steps: number;
    thought_prompt?: string;
  };
  tracing: {
    enabled: boolean;
    dashboard_url?: string;
    api_key?: string;
  };
}
```

### 3.4 Code Export

#### Export Template

```php
<?php
/**
 * AgentPHP Agent Configuration
 * Generated by AgentPHP Dashboard
 *
 * Agent: {{name}}
 * Created: {{timestamp}}
 */

require_once 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
{{#if tools}}

// ============================================================================
// Custom Tools
// ============================================================================

{{#each tools}}
/**
 * {{description}}
 */
class {{className}}Tool extends AbstractTool
{
    protected string $name = '{{name}}';
    protected string $description = '{{description}}';
    protected array $parameters = {{parametersJson}};
    {{#if requires_approval}}
    protected bool $requiresApproval = true;
    {{/if}}

    protected function handle(array $arguments): mixed
    {
        // TODO: Implement {{name}} tool logic
        // Available arguments:
        {{#each parameterNames}}
        // - $arguments['{{this}}']
        {{/each}}

        throw new \Exception('Tool {{name}} not implemented');
    }
}

{{/each}}
{{/if}}

// ============================================================================
// Agent Configuration
// ============================================================================

$agent = AgentBuilder::create()
    // Provider
    ->with{{providerMethod}}(
        getenv('{{envApiKey}}'),
        '{{model}}'
    )

    // Basic settings
    ->withName('{{name}}')
    ->withSystemPrompt(<<<'PROMPT'
{{systemPrompt}}
PROMPT
    )

    // Model parameters
    ->withTemperature({{temperature}})
{{#if maxTokens}}
    ->withMaxTokens({{maxTokens}})
{{/if}}
{{#if timeout}}
    ->withTimeout({{timeout}})
{{/if}}

{{#if tools}}
    // Tools
{{#each tools}}
    ->withTool(new {{className}}Tool())
{{/each}}
{{/if}}

{{#if middlewares.retry}}
    // Retry middleware
    ->withRetry({{middlewares.retry.max_retries}}, {{middlewares.retry.initial_delay_ms}}, {{middlewares.retry.multiplier}})
{{/if}}
{{#if middlewares.rate_limit}}
    // Rate limit middleware
    ->withRateLimit({{middlewares.rate_limit.max_requests}}, {{middlewares.rate_limit.window_seconds}})
{{/if}}
{{#if middlewares.cache}}
    // Cache middleware
    ->withCache(null, {{middlewares.cache.ttl}})
{{/if}}
{{#if middlewares.timeout}}
    // Timeout middleware
    ->withTimeout({{middlewares.timeout.timeout_seconds}})
{{/if}}

{{#if memory.sliding_window}}
    // Memory
    ->withSlidingWindowMemory({{memory.max_tokens}})
{{/if}}

{{#if react.enabled}}
    // ReAct mode
    ->withReActMode(true)
    ->withMaxReasoningSteps({{react.max_steps}})
{{#if react.thought_prompt}}
    ->withThoughtPrompt(<<<'PROMPT'
{{react.thought_prompt}}
PROMPT
    )
{{/if}}
{{/if}}

{{#if tracing.enabled}}
    // Tracing
    ->withTracing(
        '{{tracing.dashboard_url}}',
        getenv('AGENTPHP_API_KEY')
    )
{{/if}}

    ->build();

// ============================================================================
// Usage Example
// ============================================================================

// Start a session (groups traces)
$agentTracer = $agent->getAgentTracer();
if ($agentTracer) {
    $agentTracer->startSession();
}

// Chat with the agent
$response = $agent->chat('Hello! How can you help me?');
echo $response->getContent();

// End session
if ($agentTracer) {
    $agentTracer->endSession();
}
```

### 3.5 UI Layout

```
┌─────────────────────────────────────────────────────────────────────────────┐
│  Agent Builder                                      [Test] [Export Code]    │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ┌─── Basic Configuration ─────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  Agent Name: [customer-support-agent_____________]                      │ │
│  │                                                                         │ │
│  │  System Prompt:                                                         │ │
│  │  ┌─────────────────────────────────────────────────────────────────────┐│ │
│  │  │ You are a helpful customer support agent. Be friendly and          ││ │
│  │  │ professional. Help customers with their questions about            ││ │
│  │  │ orders, returns, and general inquiries.                            ││ │
│  │  └─────────────────────────────────────────────────────────────────────┘│ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── Provider ────────────────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  Provider: [OpenAI ▼]    Model: [gpt-4o ▼]                             │ │
│  │                                                                         │ │
│  │  ⚠️ API Key will be provided via environment variable                  │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── Advanced Settings ───────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  Temperature: ────●───────────────── 0.7                               │ │
│  │  Max Tokens:  [4096______]                                              │ │
│  │  Timeout:     [30________] seconds                                      │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── Tools ───────────────────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  ┌───────────────────────────────────────────────────────────────────┐  │ │
│  │  │ 🔧 order_lookup - Look up order details by order ID         [Edit] │  │ │
│  │  └───────────────────────────────────────────────────────────────────┘  │ │
│  │  ┌───────────────────────────────────────────────────────────────────┐  │ │
│  │  │ 🔧 initiate_return - Start a return process                 [Edit] │  │ │
│  │  └───────────────────────────────────────────────────────────────────┘  │ │
│  │                                                                         │ │
│  │  [+ Add Tool]                                                           │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── Middlewares ─────────────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  [✓] Retry      Max: [3] Delay: [1000]ms  Multiplier: [2.0]            │ │
│  │  [ ] Rate Limit Max: [60] requests per [60] seconds                    │ │
│  │  [ ] Cache      TTL: [3600] seconds                                     │ │
│  │  [✓] Timeout    [30] seconds                                           │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── ReAct Mode ──────────────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  [✓] Enable ReAct Mode                                                  │ │
│  │  Max Steps: [5]                                                         │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
│  ┌─── Tracing ─────────────────────────────────────────────────────────────┐ │
│  │                                                                         │ │
│  │  [✓] Enable Tracing                                                     │ │
│  │  Dashboard: http://localhost:4000 (this dashboard)                      │ │
│  │                                                                         │ │
│  └─────────────────────────────────────────────────────────────────────────┘ │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

---

## 4. API Requirements Summary

### 4.1 New API Endpoints

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/api/v1/agents` | GET | List registered agents |
| `/api/v1/agents/:id` | GET | Get agent details |
| `/api/v1/agents/:id/config` | GET | Get exportable config |
| `/api/v1/agents/:id/traces` | GET | Get traces for agent |
| `/api/v1/agents/:id/graph/:trace_id` | GET | Get execution graph |
| `/api/v1/metrics/overview` | GET | Aggregated metrics |
| `/api/v1/metrics/timeseries` | GET | Time series data |
| `/api/v1/metrics/breakdown` | GET | Breakdown by dimension |
| `/api/v1/builder/export` | POST | Generate code from config |
| `/api/v1/builder/validate` | POST | Validate agent config |

### 4.2 Database Schema

```sql
-- Traces table (existing)
CREATE TABLE traces (
  id UUID PRIMARY KEY,
  agent_id VARCHAR(255),
  trace_id VARCHAR(255),
  name VARCHAR(255),
  created_at TIMESTAMP
);

-- Spans table (existing)
CREATE TABLE spans (
  id UUID PRIMARY KEY,
  trace_id VARCHAR(255),
  span_id VARCHAR(255),
  parent_span_id VARCHAR(255),
  name VARCHAR(255),
  kind VARCHAR(50),
  start_time_ns BIGINT,
  end_time_ns BIGINT,
  status VARCHAR(20),
  attributes JSONB,
  created_at TIMESTAMP
);

-- Metrics cache table (new)
CREATE TABLE metrics_cache (
  id UUID PRIMARY KEY,
  metric_name VARCHAR(100),
  period VARCHAR(20),
  interval VARCHAR(20),
  data JSONB,
  expires_at TIMESTAMP,
  created_at TIMESTAMP
);

-- Agent configs table (new)
CREATE TABLE agent_configs (
  id UUID PRIMARY KEY,
  agent_id VARCHAR(255),
  name VARCHAR(255),
  config JSONB,
  created_at TIMESTAMP,
  updated_at TIMESTAMP
);
```

---

## 5. Implementation Phases

### Phase 1: Monitoring Dashboard
- Implement metrics aggregation from existing span data
- Build chart components
- Create overview page

### Phase 2: Agent Studio - Graph Mode
- Implement graph construction from spans
- Build graph visualization component
- Add node detail panel

### Phase 3: Agent Builder
- Build form components
- Implement code export
- Add validation

### Phase 4: Agent Studio - Chat Mode
- Implement code snippet generation
- (Future) Consider proxy chat option

---

## 6. Technology Recommendations

### Frontend
- React/Next.js (consistent with existing dashboard)
- Chart library: Recharts or Chart.js
- Graph visualization: React Flow or D3.js
- Code highlighting: Prism or Monaco Editor

### Backend
- Existing dashboard API structure
- Add metrics aggregation endpoints
- Implement caching for expensive queries
