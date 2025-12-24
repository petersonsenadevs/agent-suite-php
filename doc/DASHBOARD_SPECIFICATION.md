# AgentPHP Dashboard - Complete Specification

Technical specification for the AgentPHP Dashboard built with SvelteKit + Node.js + SQLite.

## Table of Contents

1. [Architecture Overview](#architecture-overview)
2. [Tech Stack](#tech-stack)
3. [Database Schema](#database-schema)
4. [API Endpoints](#api-endpoints)
5. [Authentication System](#authentication-system)
6. [Agent Registration Flow](#agent-registration-flow)
7. [Trace Ingestion](#trace-ingestion)
8. [Frontend Components](#frontend-components)
9. [Graph Visualization](#graph-visualization)
10. [Real-time Updates](#real-time-updates)
11. [Deployment](#deployment)

---

## Architecture Overview

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                           AgentPHP Dashboard                                 │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ┌──────────────┐    ┌──────────────┐    ┌──────────────┐                  │
│  │   SvelteKit  │    │   Node.js    │    │   SQLite     │                  │
│  │   Frontend   │◄──►│   Backend    │◄──►│   Database   │                  │
│  │              │    │              │    │              │                  │
│  │  - Pages     │    │  - API       │    │  - Users     │                  │
│  │  - Components│    │  - Auth      │    │  - Tenants   │                  │
│  │  - Stores    │    │  - WebSocket │    │  - Agents    │                  │
│  │  - SSR       │    │  - Ingestion │    │  - Traces    │                  │
│  └──────────────┘    └──────────────┘    └──────────────┘                  │
│                              ▲                                              │
│                              │                                              │
└──────────────────────────────┼──────────────────────────────────────────────┘
                               │
                    ┌──────────┴──────────┐
                    │                     │
              ┌─────┴─────┐         ┌─────┴─────┐
              │  Agent 1  │         │  Agent 2  │
              │  (PHP)    │         │  (PHP)    │
              │           │         │           │
              │ Register  │         │ Register  │
              │ + Traces  │         │ + Traces  │
              └───────────┘         └───────────┘
```

---

## Tech Stack

### Frontend
- **SvelteKit** - Full-stack framework with SSR
- **TailwindCSS** - Utility-first CSS
- **Svelvet** or **@xyflow/svelte** - Graph visualization
- **Chart.js** or **Apache ECharts** - Metrics charts
- **date-fns** - Date formatting

### Backend
- **SvelteKit API Routes** - REST API endpoints
- **better-sqlite3** - SQLite driver (sync, fast)
- **jose** - JWT tokens
- **bcrypt** - Password hashing
- **nanoid** - ID generation
- **zod** - Validation

### Development
- **TypeScript** - Type safety
- **Vitest** - Testing
- **ESLint + Prettier** - Linting

---

## Database Schema

### SQLite Schema

```sql
-- ============================================================================
-- AUTHENTICATION & TENANTS
-- ============================================================================

-- Users table
CREATE TABLE users (
    id TEXT PRIMARY KEY,                          -- nanoid
    email TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    name TEXT NOT NULL,
    avatar_url TEXT,
    role TEXT DEFAULT 'user',                     -- 'admin', 'user', 'viewer'
    email_verified INTEGER DEFAULT 0,
    created_at TEXT DEFAULT (datetime('now')),
    updated_at TEXT DEFAULT (datetime('now')),
    last_login_at TEXT
);

-- Tenants (Organizations)
CREATE TABLE tenants (
    id TEXT PRIMARY KEY,                          -- nanoid
    name TEXT NOT NULL,
    slug TEXT UNIQUE NOT NULL,                    -- URL-friendly name
    plan TEXT DEFAULT 'free',                     -- 'free', 'pro', 'enterprise'
    settings TEXT DEFAULT '{}',                   -- JSON settings
    created_at TEXT DEFAULT (datetime('now')),
    updated_at TEXT DEFAULT (datetime('now'))
);

-- User-Tenant membership
CREATE TABLE tenant_members (
    id TEXT PRIMARY KEY,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    role TEXT DEFAULT 'member',                   -- 'owner', 'admin', 'member', 'viewer'
    invited_by TEXT REFERENCES users(id),
    joined_at TEXT DEFAULT (datetime('now')),
    UNIQUE(tenant_id, user_id)
);

-- API Keys
CREATE TABLE api_keys (
    id TEXT PRIMARY KEY,                          -- nanoid
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name TEXT NOT NULL,                           -- Descriptive name
    key_hash TEXT NOT NULL,                       -- bcrypt hash of the key
    key_prefix TEXT NOT NULL,                     -- First 8 chars for identification
    scopes TEXT DEFAULT '["*"]',                  -- JSON array of permissions
    last_used_at TEXT,
    expires_at TEXT,                              -- NULL = never expires
    revoked INTEGER DEFAULT 0,
    created_at TEXT DEFAULT (datetime('now'))
);

-- Sessions (for web auth)
CREATE TABLE sessions (
    id TEXT PRIMARY KEY,
    user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    tenant_id TEXT REFERENCES tenants(id) ON DELETE CASCADE,
    token_hash TEXT NOT NULL,
    ip_address TEXT,
    user_agent TEXT,
    expires_at TEXT NOT NULL,
    created_at TEXT DEFAULT (datetime('now'))
);

-- ============================================================================
-- PROJECTS & ENVIRONMENTS
-- ============================================================================

-- Projects
CREATE TABLE projects (
    id TEXT PRIMARY KEY,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    description TEXT,
    settings TEXT DEFAULT '{}',
    created_at TEXT DEFAULT (datetime('now')),
    updated_at TEXT DEFAULT (datetime('now')),
    UNIQUE(tenant_id, slug)
);

-- Environments
CREATE TABLE environments (
    id TEXT PRIMARY KEY,
    project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    name TEXT NOT NULL,                           -- 'development', 'staging', 'production'
    color TEXT DEFAULT '#6b7280',                 -- For UI display
    is_production INTEGER DEFAULT 0,
    created_at TEXT DEFAULT (datetime('now')),
    UNIQUE(project_id, name)
);

-- ============================================================================
-- AGENTS
-- ============================================================================

-- Registered Agents
CREATE TABLE agents (
    id TEXT PRIMARY KEY,                          -- agent_id from SDK
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    project_id TEXT REFERENCES projects(id) ON DELETE SET NULL,
    environment_id TEXT REFERENCES environments(id) ON DELETE SET NULL,

    -- Agent metadata
    name TEXT NOT NULL,
    description TEXT,
    version TEXT DEFAULT '1.0.0',
    tags TEXT DEFAULT '[]',                       -- JSON array

    -- Schema (node graph)
    schema_version TEXT DEFAULT '1.0.0',
    schema_nodes TEXT NOT NULL,                   -- JSON array of nodes
    schema_edges TEXT NOT NULL,                   -- JSON array of edges
    schema_config TEXT NOT NULL,                  -- JSON agent configuration
    schema_summary TEXT NOT NULL,                 -- JSON summary

    -- Visualization data
    visualization TEXT NOT NULL,                  -- JSON for graph rendering

    -- Status
    status TEXT DEFAULT 'active',                 -- 'active', 'inactive', 'archived'
    last_seen_at TEXT,

    -- Timestamps
    registered_at TEXT DEFAULT (datetime('now')),
    updated_at TEXT DEFAULT (datetime('now'))
);

-- Agent versions history
CREATE TABLE agent_versions (
    id TEXT PRIMARY KEY,
    agent_id TEXT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,
    version TEXT NOT NULL,
    schema_nodes TEXT NOT NULL,
    schema_edges TEXT NOT NULL,
    schema_config TEXT NOT NULL,
    changes_summary TEXT,                         -- What changed
    created_at TEXT DEFAULT (datetime('now')),
    UNIQUE(agent_id, version)
);

-- ============================================================================
-- TRACES & SPANS
-- ============================================================================

-- Traces (top-level grouping)
CREATE TABLE traces (
    id TEXT PRIMARY KEY,                          -- trace_id from SDK
    agent_id TEXT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,

    -- Trace metadata
    name TEXT,                                    -- Root span name
    status TEXT DEFAULT 'unset',                  -- 'unset', 'ok', 'error'

    -- Timing
    start_time_ns INTEGER NOT NULL,               -- Nanoseconds
    end_time_ns INTEGER,
    duration_ms REAL,

    -- Aggregated stats
    span_count INTEGER DEFAULT 0,
    error_count INTEGER DEFAULT 0,

    -- LLM stats (aggregated from spans)
    total_input_tokens INTEGER DEFAULT 0,
    total_output_tokens INTEGER DEFAULT 0,
    total_cost_usd REAL DEFAULT 0,

    -- User info (optional)
    user_id TEXT,                                 -- End-user ID (from app)
    session_id TEXT,                              -- Session ID (from app)

    -- Metadata
    metadata TEXT DEFAULT '{}',                   -- JSON
    tags TEXT DEFAULT '[]',                       -- JSON array

    -- Timestamps
    received_at TEXT DEFAULT (datetime('now'))
);

-- Spans
CREATE TABLE spans (
    id TEXT PRIMARY KEY,                          -- span_id from SDK
    trace_id TEXT NOT NULL REFERENCES traces(id) ON DELETE CASCADE,
    parent_span_id TEXT,                          -- NULL for root spans
    agent_id TEXT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,

    -- Span info
    name TEXT NOT NULL,
    kind TEXT NOT NULL,                           -- 'agent', 'llm', 'tool', 'internal'

    -- Timing
    start_time_ns INTEGER NOT NULL,
    end_time_ns INTEGER,
    duration_ms REAL,

    -- Status
    status TEXT DEFAULT 'unset',                  -- 'unset', 'ok', 'error'
    status_message TEXT,

    -- LLM specific
    llm_provider TEXT,
    llm_model TEXT,
    llm_input_tokens INTEGER,
    llm_output_tokens INTEGER,
    llm_cost_usd REAL,

    -- Tool specific
    tool_name TEXT,
    tool_success INTEGER,

    -- Data (JSON)
    attributes TEXT DEFAULT '{}',
    events TEXT DEFAULT '[]',
    links TEXT DEFAULT '[]',

    -- Received timestamp
    received_at TEXT DEFAULT (datetime('now'))
);

-- Span events (for quick querying)
CREATE TABLE span_events (
    id TEXT PRIMARY KEY,
    span_id TEXT NOT NULL REFERENCES spans(id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    timestamp_ns INTEGER NOT NULL,
    attributes TEXT DEFAULT '{}'
);

-- ============================================================================
-- METRICS & ANALYTICS
-- ============================================================================

-- Hourly aggregated metrics
CREATE TABLE metrics_hourly (
    id TEXT PRIMARY KEY,
    agent_id TEXT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,
    hour TEXT NOT NULL,                           -- ISO format: 2024-01-15T14:00:00Z

    -- Request metrics
    request_count INTEGER DEFAULT 0,
    error_count INTEGER DEFAULT 0,

    -- Latency metrics (milliseconds)
    latency_p50 REAL,
    latency_p95 REAL,
    latency_p99 REAL,
    latency_avg REAL,
    latency_min REAL,
    latency_max REAL,

    -- Token metrics
    input_tokens INTEGER DEFAULT 0,
    output_tokens INTEGER DEFAULT 0,
    total_tokens INTEGER DEFAULT 0,

    -- Cost metrics
    cost_usd REAL DEFAULT 0,

    -- Tool metrics
    tool_calls INTEGER DEFAULT 0,
    tool_errors INTEGER DEFAULT 0,

    UNIQUE(agent_id, hour)
);

-- Daily aggregated metrics
CREATE TABLE metrics_daily (
    id TEXT PRIMARY KEY,
    agent_id TEXT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,
    date TEXT NOT NULL,                           -- ISO format: 2024-01-15

    -- Same fields as hourly
    request_count INTEGER DEFAULT 0,
    error_count INTEGER DEFAULT 0,
    latency_p50 REAL,
    latency_p95 REAL,
    latency_p99 REAL,
    latency_avg REAL,
    input_tokens INTEGER DEFAULT 0,
    output_tokens INTEGER DEFAULT 0,
    cost_usd REAL DEFAULT 0,
    tool_calls INTEGER DEFAULT 0,
    unique_users INTEGER DEFAULT 0,

    UNIQUE(agent_id, date)
);

-- ============================================================================
-- ALERTS & NOTIFICATIONS
-- ============================================================================

-- Alert rules
CREATE TABLE alert_rules (
    id TEXT PRIMARY KEY,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    agent_id TEXT REFERENCES agents(id) ON DELETE CASCADE,  -- NULL = all agents

    name TEXT NOT NULL,
    description TEXT,

    -- Condition
    metric TEXT NOT NULL,                         -- 'error_rate', 'latency_p95', 'cost'
    operator TEXT NOT NULL,                       -- 'gt', 'lt', 'gte', 'lte', 'eq'
    threshold REAL NOT NULL,
    window_minutes INTEGER DEFAULT 5,

    -- Actions
    notify_email INTEGER DEFAULT 1,
    notify_webhook TEXT,                          -- Webhook URL

    -- Status
    enabled INTEGER DEFAULT 1,
    last_triggered_at TEXT,

    created_at TEXT DEFAULT (datetime('now')),
    updated_at TEXT DEFAULT (datetime('now'))
);

-- Alert history
CREATE TABLE alert_events (
    id TEXT PRIMARY KEY,
    rule_id TEXT NOT NULL REFERENCES alert_rules(id) ON DELETE CASCADE,
    agent_id TEXT REFERENCES agents(id) ON DELETE SET NULL,

    triggered_at TEXT NOT NULL,
    resolved_at TEXT,

    metric_value REAL NOT NULL,
    threshold REAL NOT NULL,

    status TEXT DEFAULT 'triggered',              -- 'triggered', 'resolved', 'acknowledged'
    notes TEXT
);

-- ============================================================================
-- INDEXES
-- ============================================================================

-- Users & Auth
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_sessions_user ON sessions(user_id);
CREATE INDEX idx_sessions_token ON sessions(token_hash);
CREATE INDEX idx_api_keys_tenant ON api_keys(tenant_id);
CREATE INDEX idx_api_keys_prefix ON api_keys(key_prefix);

-- Agents
CREATE INDEX idx_agents_tenant ON agents(tenant_id);
CREATE INDEX idx_agents_project ON agents(project_id);
CREATE INDEX idx_agents_status ON agents(status);

-- Traces & Spans
CREATE INDEX idx_traces_agent ON traces(agent_id);
CREATE INDEX idx_traces_tenant ON traces(tenant_id);
CREATE INDEX idx_traces_time ON traces(start_time_ns);
CREATE INDEX idx_traces_status ON traces(status);
CREATE INDEX idx_spans_trace ON spans(trace_id);
CREATE INDEX idx_spans_agent ON spans(agent_id);
CREATE INDEX idx_spans_parent ON spans(parent_span_id);
CREATE INDEX idx_spans_kind ON spans(kind);
CREATE INDEX idx_spans_time ON spans(start_time_ns);

-- Metrics
CREATE INDEX idx_metrics_hourly_agent_hour ON metrics_hourly(agent_id, hour);
CREATE INDEX idx_metrics_daily_agent_date ON metrics_daily(agent_id, date);
```

---

## API Endpoints

### Authentication

```
POST   /api/auth/register              # Create account
POST   /api/auth/login                 # Login (returns JWT + session)
POST   /api/auth/logout                # Logout (invalidate session)
POST   /api/auth/refresh               # Refresh JWT token
POST   /api/auth/forgot-password       # Request password reset
POST   /api/auth/reset-password        # Reset password with token
GET    /api/auth/me                    # Get current user
PATCH  /api/auth/me                    # Update current user
```

### API Keys

```
GET    /api/keys                       # List API keys
POST   /api/keys                       # Create API key
GET    /api/keys/:id                   # Get API key details
PATCH  /api/keys/:id                   # Update API key
DELETE /api/keys/:id                   # Revoke API key
POST   /api/keys/:id/rotate            # Rotate API key
```

### Tenants

```
GET    /api/tenants                    # List user's tenants
POST   /api/tenants                    # Create tenant
GET    /api/tenants/:id                # Get tenant details
PATCH  /api/tenants/:id                # Update tenant
DELETE /api/tenants/:id                # Delete tenant

GET    /api/tenants/:id/members        # List members
POST   /api/tenants/:id/members        # Invite member
PATCH  /api/tenants/:id/members/:uid   # Update member role
DELETE /api/tenants/:id/members/:uid   # Remove member
```

### Projects

```
GET    /api/projects                   # List projects
POST   /api/projects                   # Create project
GET    /api/projects/:id               # Get project
PATCH  /api/projects/:id               # Update project
DELETE /api/projects/:id               # Delete project

GET    /api/projects/:id/environments  # List environments
POST   /api/projects/:id/environments  # Create environment
```

### Agents (SDK Registration)

```
POST   /api/v1/agents/register         # Register new agent
PUT    /api/v1/agents/:id              # Update agent
GET    /api/v1/agents/:id              # Get agent details
DELETE /api/v1/agents/:id              # Unregister agent
GET    /api/v1/agents                  # List agents (with filters)

GET    /api/v1/agents/:id/schema       # Get agent schema
GET    /api/v1/agents/:id/versions     # Get version history
GET    /api/v1/agents/:id/stats        # Get agent statistics
```

### Traces (SDK Ingestion)

```
POST   /api/v1/traces                  # Ingest traces (batch)
GET    /api/v1/traces                  # List traces (with filters)
GET    /api/v1/traces/:id              # Get trace details
GET    /api/v1/traces/:id/spans        # Get trace spans
GET    /api/v1/traces/:id/timeline     # Get trace timeline
```

### Metrics

```
GET    /api/metrics/overview           # Dashboard overview
GET    /api/metrics/agents/:id         # Agent-specific metrics
GET    /api/metrics/agents/:id/hourly  # Hourly breakdown
GET    /api/metrics/agents/:id/daily   # Daily breakdown
GET    /api/metrics/costs              # Cost analysis
GET    /api/metrics/tokens             # Token usage
GET    /api/metrics/errors             # Error analysis
```

### Alerts

```
GET    /api/alerts/rules               # List alert rules
POST   /api/alerts/rules               # Create alert rule
PATCH  /api/alerts/rules/:id           # Update alert rule
DELETE /api/alerts/rules/:id           # Delete alert rule

GET    /api/alerts/events              # List alert events
PATCH  /api/alerts/events/:id          # Acknowledge alert
```

---

## Authentication System

### Registration Flow

```
┌──────────┐     ┌──────────────┐     ┌──────────────┐
│  Client  │     │   SvelteKit  │     │   Database   │
└────┬─────┘     └──────┬───────┘     └──────┬───────┘
     │                  │                    │
     │ POST /register   │                    │
     │ {email,password} │                    │
     │─────────────────►│                    │
     │                  │                    │
     │                  │ Hash password      │
     │                  │ (bcrypt)           │
     │                  │                    │
     │                  │ INSERT user        │
     │                  │───────────────────►│
     │                  │                    │
     │                  │ CREATE tenant      │
     │                  │───────────────────►│
     │                  │                    │
     │                  │ Generate JWT       │
     │                  │ Create session     │
     │                  │───────────────────►│
     │                  │                    │
     │ Set-Cookie       │                    │
     │ {token, user}    │                    │
     │◄─────────────────│                    │
     │                  │                    │
```

### API Key Generation

```typescript
// Generate API key
function generateApiKey(): { key: string; hash: string; prefix: string } {
    const key = `agp_${nanoid(32)}`; // agp_abc123...
    const hash = bcrypt.hashSync(key, 10);
    const prefix = key.substring(0, 12); // agp_abc1

    return { key, hash, prefix };
}

// Validate API key
function validateApiKey(providedKey: string, storedHash: string): boolean {
    return bcrypt.compareSync(providedKey, storedHash);
}
```

### JWT Structure

```typescript
interface JWTPayload {
    sub: string;        // User ID
    email: string;
    name: string;
    tenant_id: string;  // Current tenant
    role: string;       // User role in tenant
    iat: number;        // Issued at
    exp: number;        // Expires at (1 hour)
}

interface RefreshTokenPayload {
    sub: string;
    session_id: string;
    exp: number;        // Expires at (7 days)
}
```

### Middleware Authentication

```typescript
// src/hooks.server.ts
export const handle: Handle = async ({ event, resolve }) => {
    // Check for API key (SDK requests)
    const apiKey = event.request.headers.get('Authorization')?.replace('Bearer ', '');

    if (apiKey?.startsWith('agp_')) {
        const keyData = await validateApiKey(apiKey);
        if (keyData) {
            event.locals.tenant = keyData.tenant;
            event.locals.authType = 'api_key';
            return resolve(event);
        }
    }

    // Check for session cookie (web requests)
    const sessionToken = event.cookies.get('session');
    if (sessionToken) {
        const session = await validateSession(sessionToken);
        if (session) {
            event.locals.user = session.user;
            event.locals.tenant = session.tenant;
            event.locals.authType = 'session';
            return resolve(event);
        }
    }

    return resolve(event);
};
```

---

## Agent Registration Flow

### SDK → Dashboard Communication

```
┌─────────────────┐                    ┌─────────────────┐
│   PHP Agent     │                    │    Dashboard    │
│   (AgentPHP)    │                    │    (SvelteKit)  │
└────────┬────────┘                    └────────┬────────┘
         │                                      │
         │  POST /api/v1/agents/register        │
         │  Authorization: Bearer agp_xxx       │
         │  {                                   │
         │    agent_id: "agent_abc123",         │
         │    name: "CustomerBot",              │
         │    schema: {...},                    │
         │    visualization: {...},             │
         │    project: "support",               │
         │    environment: "production",        │
         │    version: "1.2.0"                  │
         │  }                                   │
         │─────────────────────────────────────►│
         │                                      │
         │                                      │ Validate API key
         │                                      │ Get tenant_id
         │                                      │
         │                                      │ Upsert agent
         │                                      │ Create version record
         │                                      │
         │  {                                   │
         │    agent_id: "agent_abc123",         │
         │    trace_key: "agp_xxx",             │
         │    dashboard_url: "/agents/abc123",  │
         │    trace_endpoint: "/api/v1/traces"  │
         │  }                                   │
         │◄─────────────────────────────────────│
         │                                      │
```

### Registration Request Schema

```typescript
interface AgentRegistrationRequest {
    agent_id: string;
    name: string;
    description?: string;
    version?: string;
    tags?: string[];
    project?: string;
    environment?: string;

    schema: {
        agent_id: string;
        name: string | null;
        schema_version: string;
        generated_at: number;
        nodes: Array<{
            id: string;
            type: 'input' | 'output' | 'agent' | 'llm' | 'tool' | 'memory' | 'middleware' | 'react';
            label: string;
            data: Record<string, any>;
        }>;
        edges: Array<{
            source: string;
            target: string;
            type: 'flow' | 'tool_call' | 'context' | 'middleware';
            label: string | null;
        }>;
        config: Record<string, any>;
        summary: {
            total_nodes: number;
            total_edges: number;
            has_react: boolean;
            has_tools: boolean;
            tool_count: number;
            middleware_count: number;
        };
    };

    visualization: {
        nodes: Array<{
            id: string;
            type: string;
            data: { label: string; [key: string]: any };
            position: { x: number; y: number };
            style: Record<string, string>;
        }>;
        edges: Array<{
            id: string;
            source: string;
            target: string;
            type: string;
            label: string | null;
            animated: boolean;
            style: Record<string, any>;
        }>;
    };

    sdk_version: string;
    registered_at: string;
}
```

### Registration Response Schema

```typescript
interface AgentRegistrationResponse {
    agent_id: string;
    trace_key: string;           // Same as API key used for registration
    dashboard_url: string;       // Full URL to agent dashboard
    trace_endpoint: string;      // URL for trace submission

    // Optionally include created/updated agent info
    agent?: {
        id: string;
        name: string;
        version: string;
        status: string;
        registered_at: string;
    };
}
```

---

## Trace Ingestion

### Trace Request Schema

```typescript
interface TraceIngestionRequest {
    agent_id?: string;           // Can be in payload or inferred from API key

    spans: Array<{
        trace_id: string;
        span_id: string;
        parent_span_id: string | null;
        name: string;
        kind: 'agent' | 'llm' | 'tool' | 'internal';
        start_time_ns: number;
        end_time_ns: number;
        duration_ms: number;
        status: 'unset' | 'ok' | 'error';
        status_message?: string;
        attributes: Record<string, any>;
        events: Array<{
            name: string;
            timestamp: number;
            attributes: Record<string, any>;
        }>;
        links: Array<{
            trace_id: string;
            span_id: string;
            attributes: Record<string, any>;
        }>;
        llm?: {
            provider: string;
            model: string;
            input_tokens: number;
            output_tokens: number;
            total_tokens: number;
            cost_usd: number;
        };
        tags?: Record<string, string>;
    }>;

    metadata: {
        sent_at: number;
        sent_at_iso: string;
        sdk_version: string;
        sdk_language: string;
        php_version?: string;
        span_count: number;
    };

    tenant?: {
        id?: string;
        name?: string;
        environment?: string;
        project?: string;
    };
}
```

### Ingestion Pipeline

```typescript
// src/routes/api/v1/traces/+server.ts

import { json } from '@sveltejs/kit';
import type { RequestHandler } from './$types';

export const POST: RequestHandler = async ({ request, locals }) => {
    // 1. Validate authentication
    if (!locals.tenant) {
        return json({ error: 'Unauthorized' }, { status: 401 });
    }

    // 2. Parse and validate payload
    const payload = await request.json();
    const validated = traceSchema.parse(payload);

    // 3. Get agent_id
    const agentId = validated.agent_id || locals.defaultAgentId;
    if (!agentId) {
        return json({ error: 'agent_id required' }, { status: 400 });
    }

    // 4. Verify agent exists and belongs to tenant
    const agent = await db.get('SELECT id FROM agents WHERE id = ? AND tenant_id = ?',
        [agentId, locals.tenant.id]);

    if (!agent) {
        return json({ error: 'Agent not found' }, { status: 404 });
    }

    // 5. Group spans by trace_id
    const traceGroups = groupBy(validated.spans, 'trace_id');

    // 6. Insert traces and spans
    const traceIds: string[] = [];

    await db.transaction(async (tx) => {
        for (const [traceId, spans] of Object.entries(traceGroups)) {
            // Find root span
            const rootSpan = spans.find(s => !s.parent_span_id) || spans[0];

            // Calculate trace stats
            const stats = calculateTraceStats(spans);

            // Upsert trace
            await tx.run(`
                INSERT INTO traces (id, agent_id, tenant_id, name, status,
                    start_time_ns, end_time_ns, duration_ms, span_count, error_count,
                    total_input_tokens, total_output_tokens, total_cost_usd)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT(id) DO UPDATE SET
                    end_time_ns = excluded.end_time_ns,
                    duration_ms = excluded.duration_ms,
                    span_count = span_count + excluded.span_count,
                    error_count = error_count + excluded.error_count,
                    total_input_tokens = total_input_tokens + excluded.total_input_tokens,
                    total_output_tokens = total_output_tokens + excluded.total_output_tokens,
                    total_cost_usd = total_cost_usd + excluded.total_cost_usd
            `, [
                traceId, agentId, locals.tenant.id, rootSpan.name, stats.status,
                stats.startTime, stats.endTime, stats.duration, spans.length, stats.errorCount,
                stats.inputTokens, stats.outputTokens, stats.cost
            ]);

            // Insert spans
            for (const span of spans) {
                await tx.run(`
                    INSERT INTO spans (id, trace_id, parent_span_id, agent_id, name, kind,
                        start_time_ns, end_time_ns, duration_ms, status, status_message,
                        llm_provider, llm_model, llm_input_tokens, llm_output_tokens, llm_cost_usd,
                        tool_name, tool_success, attributes, events, links)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT(id) DO NOTHING
                `, [
                    span.span_id, traceId, span.parent_span_id, agentId, span.name, span.kind,
                    span.start_time_ns, span.end_time_ns, span.duration_ms, span.status, span.status_message,
                    span.llm?.provider, span.llm?.model, span.llm?.input_tokens, span.llm?.output_tokens, span.llm?.cost_usd,
                    span.attributes?.['tool.name'], span.attributes?.['tool.success'],
                    JSON.stringify(span.attributes), JSON.stringify(span.events), JSON.stringify(span.links)
                ]);
            }

            traceIds.push(traceId);
        }

        // 7. Update agent last_seen
        await tx.run('UPDATE agents SET last_seen_at = datetime("now") WHERE id = ?', [agentId]);
    });

    // 8. Update metrics (async, don't block response)
    updateMetricsAsync(agentId, validated.spans);

    // 9. Notify WebSocket clients
    broadcastTraceUpdate(locals.tenant.id, agentId, traceIds);

    return json({
        success: true,
        traces_created: traceIds.length,
        spans_received: validated.spans.length
    });
};
```

---

## Frontend Components

### Directory Structure

```
src/
├── routes/
│   ├── +layout.svelte              # Root layout
│   ├── +layout.server.ts           # Auth check
│   ├── +page.svelte                # Landing page
│   ├── (auth)/
│   │   ├── login/+page.svelte
│   │   ├── register/+page.svelte
│   │   └── forgot-password/+page.svelte
│   ├── (app)/
│   │   ├── +layout.svelte          # App layout with sidebar
│   │   ├── dashboard/+page.svelte  # Overview
│   │   ├── agents/
│   │   │   ├── +page.svelte        # Agent list
│   │   │   └── [id]/
│   │   │       ├── +page.svelte    # Agent detail
│   │   │       ├── graph/+page.svelte
│   │   │       ├── traces/+page.svelte
│   │   │       └── metrics/+page.svelte
│   │   ├── traces/
│   │   │   ├── +page.svelte        # All traces
│   │   │   └── [id]/+page.svelte   # Trace detail
│   │   ├── metrics/+page.svelte
│   │   ├── alerts/+page.svelte
│   │   └── settings/
│   │       ├── +page.svelte
│   │       ├── api-keys/+page.svelte
│   │       ├── team/+page.svelte
│   │       └── billing/+page.svelte
│   └── api/
│       └── v1/
│           ├── agents/
│           ├── traces/
│           └── ...
├── lib/
│   ├── components/
│   │   ├── ui/                     # Base UI components
│   │   │   ├── Button.svelte
│   │   │   ├── Card.svelte
│   │   │   ├── Input.svelte
│   │   │   ├── Modal.svelte
│   │   │   ├── Table.svelte
│   │   │   ├── Badge.svelte
│   │   │   ├── Dropdown.svelte
│   │   │   └── Toast.svelte
│   │   ├── layout/
│   │   │   ├── Sidebar.svelte
│   │   │   ├── Header.svelte
│   │   │   └── Breadcrumbs.svelte
│   │   ├── agents/
│   │   │   ├── AgentCard.svelte
│   │   │   ├── AgentGraph.svelte
│   │   │   ├── AgentStats.svelte
│   │   │   └── AgentToolList.svelte
│   │   ├── traces/
│   │   │   ├── TraceList.svelte
│   │   │   ├── TraceTimeline.svelte
│   │   │   ├── SpanDetail.svelte
│   │   │   └── SpanTree.svelte
│   │   ├── metrics/
│   │   │   ├── MetricCard.svelte
│   │   │   ├── LatencyChart.svelte
│   │   │   ├── TokenChart.svelte
│   │   │   └── CostChart.svelte
│   │   └── graph/
│   │       ├── AgentFlowGraph.svelte
│   │       ├── NodeComponent.svelte
│   │       └── EdgeComponent.svelte
│   ├── stores/
│   │   ├── auth.ts
│   │   ├── agents.ts
│   │   ├── traces.ts
│   │   └── realtime.ts
│   ├── server/
│   │   ├── db.ts
│   │   ├── auth.ts
│   │   └── metrics.ts
│   └── utils/
│       ├── format.ts
│       ├── dates.ts
│       └── validation.ts
└── app.css                         # TailwindCSS
```

### Key Components

#### AgentGraph.svelte

```svelte
<script lang="ts">
    import { Svelvet, Node, Anchor, Edge } from 'svelvet';
    import type { AgentVisualization } from '$lib/types';

    export let visualization: AgentVisualization;
    export let interactive = true;

    // Node type colors
    const nodeColors: Record<string, string> = {
        input: '#10b981',
        output: '#3b82f6',
        agent: '#8b5cf6',
        llm: '#f59e0b',
        tool: '#06b6d4',
        memory: '#ec4899',
        middleware: '#6366f1',
        react: '#14b8a6'
    };

    // Transform nodes for Svelvet
    $: nodes = visualization.nodes.map(node => ({
        id: node.id,
        position: node.position,
        data: {
            label: node.data.label,
            type: node.type,
            ...node.data
        },
        bgColor: nodeColors[node.type] || '#9ca3af'
    }));

    // Transform edges for Svelvet
    $: edges = visualization.edges.map(edge => ({
        id: edge.id,
        source: edge.source,
        target: edge.target,
        label: edge.label,
        animated: edge.animated,
        type: edge.type === 'tool_call' ? 'smoothstep' : 'default'
    }));
</script>

<div class="w-full h-[600px] bg-gray-900 rounded-lg overflow-hidden">
    <Svelvet
        {nodes}
        {edges}
        fitView
        controls
        minimap
        theme="dark"
        readonly={!interactive}
    >
        {#each nodes as node (node.id)}
            <Node
                id={node.id}
                position={node.position}
                bgColor={node.bgColor}
                textColor="white"
                borderRadius={node.data.type === 'input' || node.data.type === 'output' ? 50 : 8}
            >
                <div class="px-3 py-2 text-center">
                    <div class="text-xs opacity-70 uppercase">{node.data.type}</div>
                    <div class="font-medium">{node.data.label}</div>
                    {#if node.data.model}
                        <div class="text-xs opacity-70">{node.data.model}</div>
                    {/if}
                </div>
                <Anchor position="left" />
                <Anchor position="right" />
            </Node>
        {/each}
    </Svelvet>
</div>
```

#### TraceTimeline.svelte

```svelte
<script lang="ts">
    import { formatDuration, formatTime } from '$lib/utils/dates';
    import type { Span } from '$lib/types';

    export let spans: Span[];
    export let selectedSpanId: string | null = null;

    // Calculate timeline scale
    $: minTime = Math.min(...spans.map(s => s.start_time_ns));
    $: maxTime = Math.max(...spans.map(s => s.end_time_ns || s.start_time_ns));
    $: totalDuration = maxTime - minTime;

    function getSpanStyle(span: Span) {
        const left = ((span.start_time_ns - minTime) / totalDuration) * 100;
        const width = ((span.end_time_ns - span.start_time_ns) / totalDuration) * 100;
        return `left: ${left}%; width: ${Math.max(width, 0.5)}%;`;
    }

    function getSpanColor(kind: string) {
        const colors: Record<string, string> = {
            agent: 'bg-purple-500',
            llm: 'bg-amber-500',
            tool: 'bg-cyan-500',
            internal: 'bg-gray-500'
        };
        return colors[kind] || 'bg-gray-500';
    }

    function buildSpanTree(spans: Span[]): Span[] {
        const map = new Map(spans.map(s => [s.id, { ...s, children: [] }]));
        const roots: Span[] = [];

        for (const span of map.values()) {
            if (span.parent_span_id && map.has(span.parent_span_id)) {
                map.get(span.parent_span_id)!.children.push(span);
            } else {
                roots.push(span);
            }
        }

        return roots;
    }

    $: spanTree = buildSpanTree(spans);
</script>

<div class="space-y-1">
    {#each spanTree as span, index}
        <SpanRow
            {span}
            {getSpanStyle}
            {getSpanColor}
            depth={0}
            selected={selectedSpanId === span.id}
            on:select
        />
    {/each}
</div>

<!-- Time scale -->
<div class="flex justify-between text-xs text-gray-500 mt-2">
    <span>0ms</span>
    <span>{formatDuration(totalDuration / 1e6)}ms</span>
</div>
```

#### SpanDetail.svelte

```svelte
<script lang="ts">
    import { Badge, Card } from '$lib/components/ui';
    import { formatTime, formatDuration } from '$lib/utils/dates';
    import type { Span } from '$lib/types';

    export let span: Span;

    $: attributes = JSON.parse(span.attributes || '{}');
    $: events = JSON.parse(span.events || '[]');

    const kindIcons: Record<string, string> = {
        agent: '🤖',
        llm: '🧠',
        tool: '🔧',
        internal: '⚙️'
    };
</script>

<Card>
    <div class="p-4 border-b">
        <div class="flex items-center gap-2">
            <span class="text-2xl">{kindIcons[span.kind] || '📦'}</span>
            <div>
                <h3 class="font-bold text-lg">{span.name}</h3>
                <Badge variant={span.status === 'error' ? 'destructive' : 'default'}>
                    {span.status}
                </Badge>
            </div>
        </div>
    </div>

    <div class="p-4 space-y-4">
        <!-- Timing -->
        <section>
            <h4 class="font-medium mb-2">Timing</h4>
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <dt class="text-gray-500">Duration</dt>
                <dd>{span.duration_ms?.toFixed(2)}ms</dd>
                <dt class="text-gray-500">Start</dt>
                <dd>{formatTime(span.start_time_ns)}</dd>
                <dt class="text-gray-500">End</dt>
                <dd>{formatTime(span.end_time_ns)}</dd>
            </dl>
        </section>

        <!-- LLM Info -->
        {#if span.llm_provider}
            <section>
                <h4 class="font-medium mb-2">LLM</h4>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt class="text-gray-500">Provider</dt>
                    <dd>{span.llm_provider}</dd>
                    <dt class="text-gray-500">Model</dt>
                    <dd>{span.llm_model}</dd>
                    <dt class="text-gray-500">Input Tokens</dt>
                    <dd>{span.llm_input_tokens?.toLocaleString()}</dd>
                    <dt class="text-gray-500">Output Tokens</dt>
                    <dd>{span.llm_output_tokens?.toLocaleString()}</dd>
                    <dt class="text-gray-500">Cost</dt>
                    <dd>${span.llm_cost_usd?.toFixed(4)}</dd>
                </dl>
            </section>
        {/if}

        <!-- Tool Info -->
        {#if span.tool_name}
            <section>
                <h4 class="font-medium mb-2">Tool</h4>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt class="text-gray-500">Name</dt>
                    <dd>{span.tool_name}</dd>
                    <dt class="text-gray-500">Success</dt>
                    <dd>{span.tool_success ? '✅ Yes' : '❌ No'}</dd>
                </dl>
            </section>
        {/if}

        <!-- Attributes -->
        {#if Object.keys(attributes).length > 0}
            <section>
                <h4 class="font-medium mb-2">Attributes</h4>
                <pre class="bg-gray-100 dark:bg-gray-800 p-3 rounded text-xs overflow-auto">
{JSON.stringify(attributes, null, 2)}
                </pre>
            </section>
        {/if}

        <!-- Events -->
        {#if events.length > 0}
            <section>
                <h4 class="font-medium mb-2">Events ({events.length})</h4>
                <div class="space-y-2">
                    {#each events as event}
                        <div class="bg-gray-50 dark:bg-gray-800 p-2 rounded">
                            <div class="flex justify-between text-sm">
                                <span class="font-medium">{event.name}</span>
                                <span class="text-gray-500">{formatTime(event.timestamp)}</span>
                            </div>
                            {#if event.attributes && Object.keys(event.attributes).length > 0}
                                <pre class="text-xs mt-1 text-gray-600">
{JSON.stringify(event.attributes, null, 2)}
                                </pre>
                            {/if}
                        </div>
                    {/each}
                </div>
            </section>
        {/if}
    </div>
</Card>
```

---

## Graph Visualization

### Using Svelvet

```bash
npm install svelvet
```

### Custom Node Types

```svelte
<!-- src/lib/components/graph/nodes/LLMNode.svelte -->
<script lang="ts">
    export let data: {
        label: string;
        provider: string;
        model: string;
        supports_tools: boolean;
    };
</script>

<div class="bg-amber-500 text-white rounded-lg p-3 min-w-[150px] shadow-lg">
    <div class="flex items-center gap-2 mb-2">
        <span class="text-xl">🧠</span>
        <span class="font-bold">{data.label}</span>
    </div>
    <div class="text-xs space-y-1 opacity-90">
        <div>Provider: {data.provider}</div>
        <div>Model: {data.model}</div>
        {#if data.supports_tools}
            <div class="flex items-center gap-1">
                <span>🔧</span> Tools supported
            </div>
        {/if}
    </div>
</div>
```

```svelte
<!-- src/lib/components/graph/nodes/ToolNode.svelte -->
<script lang="ts">
    export let data: {
        label: string;
        description: string;
        parameters: Array<{ name: string; type: string; required: boolean }>;
    };

    let expanded = false;
</script>

<div
    class="bg-cyan-500 text-white rounded p-3 min-w-[140px] shadow-lg cursor-pointer"
    on:click={() => expanded = !expanded}
>
    <div class="flex items-center gap-2">
        <span>🔧</span>
        <span class="font-bold">{data.label}</span>
    </div>

    {#if expanded && data.parameters?.length}
        <div class="mt-2 text-xs space-y-1 border-t border-cyan-400 pt-2">
            {#each data.parameters as param}
                <div class="flex items-center gap-1">
                    <span class:text-yellow-300={param.required}>
                        {param.required ? '*' : ''}
                    </span>
                    <span>{param.name}</span>
                    <span class="opacity-70">({param.type})</span>
                </div>
            {/each}
        </div>
    {/if}
</div>
```

### Full Graph Component

```svelte
<!-- src/lib/components/graph/AgentFlowGraph.svelte -->
<script lang="ts">
    import { Svelvet, Node, Edge, Anchor, Controls, Minimap, Background } from 'svelvet';
    import LLMNode from './nodes/LLMNode.svelte';
    import ToolNode from './nodes/ToolNode.svelte';
    import AgentNode from './nodes/AgentNode.svelte';
    import MemoryNode from './nodes/MemoryNode.svelte';
    import type { AgentVisualization } from '$lib/types';

    export let visualization: AgentVisualization;
    export let height = 600;
    export let interactive = true;

    // Custom node components by type
    const nodeComponents: Record<string, any> = {
        llm: LLMNode,
        tool: ToolNode,
        agent: AgentNode,
        memory: MemoryNode
    };

    function getNodeComponent(type: string) {
        return nodeComponents[type] || null;
    }
</script>

<div class="relative bg-gray-900 rounded-xl overflow-hidden" style="height: {height}px">
    <Svelvet
        nodes={visualization.nodes}
        edges={visualization.edges}
        fitView
        theme="dark"
        TD
        readonly={!interactive}
    >
        {#each visualization.nodes as node (node.id)}
            {@const CustomNode = getNodeComponent(node.type)}
            <Node
                id={node.id}
                position={node.position}
                let:selected
                let:grabbing
            >
                {#if CustomNode}
                    <CustomNode data={node.data} {selected} />
                {:else}
                    <!-- Default node -->
                    <div
                        class="rounded-lg p-3 text-white shadow-lg"
                        style="background-color: {node.style?.background || '#6b7280'}"
                    >
                        <div class="text-xs opacity-70 uppercase">{node.type}</div>
                        <div class="font-bold">{node.data.label}</div>
                    </div>
                {/if}

                <!-- Anchors for connections -->
                <Anchor position="left" direction="west" />
                <Anchor position="right" direction="east" />
                <Anchor position="top" direction="north" />
                <Anchor position="bottom" direction="south" />
            </Node>
        {/each}

        {#each visualization.edges as edge (edge.id)}
            <Edge
                id={edge.id}
                source={edge.source}
                target={edge.target}
                label={edge.label}
                animate={edge.animated}
                color={edge.style?.stroke || '#6b7280'}
                width={edge.style?.strokeWidth || 2}
            />
        {/each}

        <Controls />
        <Minimap />
        <Background />
    </Svelvet>

    <!-- Legend -->
    <div class="absolute bottom-4 left-4 bg-gray-800/90 p-3 rounded-lg text-xs text-white">
        <div class="font-bold mb-2">Legend</div>
        <div class="grid grid-cols-2 gap-2">
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-purple-500"></div>
                <span>Agent</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-amber-500"></div>
                <span>LLM</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-cyan-500"></div>
                <span>Tool</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-pink-500"></div>
                <span>Memory</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-teal-500"></div>
                <span>ReAct</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded bg-indigo-500"></div>
                <span>Middleware</span>
            </div>
        </div>
    </div>
</div>
```

---

## Real-time Updates

### WebSocket Server (SvelteKit)

```typescript
// src/hooks.server.ts
import { createWSServer } from '$lib/server/websocket';

// Initialize WebSocket server
const wss = createWSServer();

export { wss };
```

```typescript
// src/lib/server/websocket.ts
import { WebSocketServer, WebSocket } from 'ws';

interface Client {
    ws: WebSocket;
    tenantId: string;
    agentId?: string;
    subscriptions: Set<string>;
}

const clients = new Map<string, Client>();

export function createWSServer() {
    const wss = new WebSocketServer({ noServer: true });

    wss.on('connection', (ws, request) => {
        const clientId = nanoid();
        const client: Client = {
            ws,
            tenantId: '', // Set after auth
            subscriptions: new Set()
        };

        clients.set(clientId, client);

        ws.on('message', async (data) => {
            try {
                const message = JSON.parse(data.toString());
                await handleMessage(clientId, message);
            } catch (e) {
                ws.send(JSON.stringify({ error: 'Invalid message' }));
            }
        });

        ws.on('close', () => {
            clients.delete(clientId);
        });
    });

    return wss;
}

async function handleMessage(clientId: string, message: any) {
    const client = clients.get(clientId);
    if (!client) return;

    switch (message.type) {
        case 'auth':
            // Validate token and set tenant
            const session = await validateToken(message.token);
            if (session) {
                client.tenantId = session.tenantId;
                client.ws.send(JSON.stringify({ type: 'auth_ok' }));
            } else {
                client.ws.send(JSON.stringify({ type: 'auth_error' }));
            }
            break;

        case 'subscribe':
            // Subscribe to agent updates
            if (message.agentId) {
                client.agentId = message.agentId;
                client.subscriptions.add(`agent:${message.agentId}`);
            }
            if (message.channel) {
                client.subscriptions.add(message.channel);
            }
            break;

        case 'unsubscribe':
            client.subscriptions.delete(message.channel);
            break;
    }
}

// Broadcast to subscribed clients
export function broadcast(channel: string, data: any) {
    const message = JSON.stringify({ channel, data, timestamp: Date.now() });

    for (const client of clients.values()) {
        if (client.subscriptions.has(channel) && client.ws.readyState === WebSocket.OPEN) {
            client.ws.send(message);
        }
    }
}

// Broadcast trace update
export function broadcastTraceUpdate(tenantId: string, agentId: string, traceIds: string[]) {
    broadcast(`agent:${agentId}`, {
        type: 'trace_update',
        agentId,
        traceIds,
        count: traceIds.length
    });

    broadcast(`tenant:${tenantId}`, {
        type: 'trace_update',
        agentId,
        count: traceIds.length
    });
}

// Broadcast agent status change
export function broadcastAgentStatus(tenantId: string, agentId: string, status: string) {
    broadcast(`tenant:${tenantId}`, {
        type: 'agent_status',
        agentId,
        status
    });
}
```

### Client-side Store

```typescript
// src/lib/stores/realtime.ts
import { writable, derived } from 'svelte/store';
import { browser } from '$app/environment';

interface RealtimeState {
    connected: boolean;
    reconnecting: boolean;
    lastMessage: any | null;
}

function createRealtimeStore() {
    const { subscribe, set, update } = writable<RealtimeState>({
        connected: false,
        reconnecting: false,
        lastMessage: null
    });

    let ws: WebSocket | null = null;
    let reconnectTimer: NodeJS.Timeout | null = null;
    const listeners = new Map<string, Set<(data: any) => void>>();

    function connect(token: string) {
        if (!browser) return;

        const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        ws = new WebSocket(`${protocol}//${window.location.host}/ws`);

        ws.onopen = () => {
            update(s => ({ ...s, connected: true, reconnecting: false }));
            ws?.send(JSON.stringify({ type: 'auth', token }));
        };

        ws.onmessage = (event) => {
            try {
                const message = JSON.parse(event.data);
                update(s => ({ ...s, lastMessage: message }));

                // Notify channel listeners
                if (message.channel && listeners.has(message.channel)) {
                    for (const callback of listeners.get(message.channel)!) {
                        callback(message.data);
                    }
                }
            } catch (e) {
                console.error('WS message parse error:', e);
            }
        };

        ws.onclose = () => {
            update(s => ({ ...s, connected: false }));
            scheduleReconnect(token);
        };

        ws.onerror = (error) => {
            console.error('WS error:', error);
        };
    }

    function scheduleReconnect(token: string) {
        if (reconnectTimer) return;

        update(s => ({ ...s, reconnecting: true }));
        reconnectTimer = setTimeout(() => {
            reconnectTimer = null;
            connect(token);
        }, 3000);
    }

    function disconnect() {
        if (reconnectTimer) {
            clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }
        ws?.close();
        ws = null;
    }

    function subscribeToChannel(channel: string, callback: (data: any) => void) {
        if (!listeners.has(channel)) {
            listeners.set(channel, new Set());
            ws?.send(JSON.stringify({ type: 'subscribe', channel }));
        }
        listeners.get(channel)!.add(callback);

        return () => {
            listeners.get(channel)?.delete(callback);
            if (listeners.get(channel)?.size === 0) {
                listeners.delete(channel);
                ws?.send(JSON.stringify({ type: 'unsubscribe', channel }));
            }
        };
    }

    function subscribeToAgent(agentId: string, callback: (data: any) => void) {
        ws?.send(JSON.stringify({ type: 'subscribe', agentId }));
        return subscribeToChannel(`agent:${agentId}`, callback);
    }

    return {
        subscribe,
        connect,
        disconnect,
        subscribeToChannel,
        subscribeToAgent
    };
}

export const realtime = createRealtimeStore();
```

### Using Real-time in Components

```svelte
<!-- src/routes/(app)/agents/[id]/+page.svelte -->
<script lang="ts">
    import { onMount, onDestroy } from 'svelte';
    import { realtime } from '$lib/stores/realtime';
    import { page } from '$app/stores';

    export let data;

    let recentTraces: any[] = [];
    let unsubscribe: (() => void) | null = null;

    onMount(() => {
        unsubscribe = realtime.subscribeToAgent($page.params.id, (event) => {
            if (event.type === 'trace_update') {
                // Refresh traces or add to list
                recentTraces = [event, ...recentTraces].slice(0, 10);
            }
        });
    });

    onDestroy(() => {
        unsubscribe?.();
    });
</script>

<div>
    {#if $realtime.connected}
        <span class="text-green-500">● Live</span>
    {:else}
        <span class="text-gray-500">● Offline</span>
    {/if}

    <!-- Recent activity indicator -->
    {#if recentTraces.length > 0}
        <div class="text-sm text-gray-500">
            {recentTraces.length} new traces
        </div>
    {/if}
</div>
```

---

## Deployment

### Development Setup

```bash
# Clone and install
git clone https://github.com/yourusername/agentphp-dashboard.git
cd agentphp-dashboard
npm install

# Create database
npm run db:setup

# Start dev server
npm run dev
```

### Environment Variables

```env
# .env
DATABASE_URL=./data/agentphp.db
JWT_SECRET=your-secret-key-here
SESSION_SECRET=another-secret-key

# Optional
PUBLIC_APP_NAME=AgentPHP Dashboard
PUBLIC_APP_URL=http://localhost:5173
```

### Database Setup Script

```typescript
// scripts/setup-db.ts
import Database from 'better-sqlite3';
import { readFileSync } from 'fs';
import { join } from 'path';

const db = new Database('./data/agentphp.db');

// Read and execute schema
const schema = readFileSync(join(__dirname, '../schema.sql'), 'utf-8');
db.exec(schema);

// Create default admin user
const bcrypt = require('bcrypt');
const { nanoid } = require('nanoid');

const userId = nanoid();
const tenantId = nanoid();
const passwordHash = bcrypt.hashSync('admin123', 10);

db.exec(`
    INSERT INTO users (id, email, password_hash, name, role, email_verified)
    VALUES ('${userId}', 'admin@example.com', '${passwordHash}', 'Admin', 'admin', 1);

    INSERT INTO tenants (id, name, slug, plan)
    VALUES ('${tenantId}', 'Default', 'default', 'pro');

    INSERT INTO tenant_members (id, tenant_id, user_id, role)
    VALUES ('${nanoid()}', '${tenantId}', '${userId}', 'owner');

    INSERT INTO projects (id, tenant_id, name, slug)
    VALUES ('${nanoid()}', '${tenantId}', 'Default Project', 'default');
`);

console.log('Database setup complete!');
console.log('Default admin: admin@example.com / admin123');
```

### Production Docker

```dockerfile
# Dockerfile
FROM node:20-alpine AS builder

WORKDIR /app
COPY package*.json ./
RUN npm ci

COPY . .
RUN npm run build

FROM node:20-alpine AS runner

WORKDIR /app

# Install production dependencies only
COPY package*.json ./
RUN npm ci --production

# Copy built app
COPY --from=builder /app/build ./build
COPY --from=builder /app/package.json ./

# Create data directory
RUN mkdir -p /app/data

ENV NODE_ENV=production
ENV DATABASE_URL=/app/data/agentphp.db

EXPOSE 3000

CMD ["node", "build"]
```

```yaml
# docker-compose.yml
version: '3.8'

services:
  dashboard:
    build: .
    ports:
      - "3000:3000"
    volumes:
      - ./data:/app/data
    environment:
      - DATABASE_URL=/app/data/agentphp.db
      - JWT_SECRET=${JWT_SECRET}
      - SESSION_SECRET=${SESSION_SECRET}
    restart: unless-stopped
```

---

## Summary

This specification provides everything needed to build the AgentPHP Dashboard:

1. **Complete SQLite schema** with all tables for users, tenants, agents, traces, and metrics
2. **Full API specification** for auth, agents, traces, and metrics
3. **Authentication system** with JWT, sessions, and API keys
4. **Agent registration flow** with schema and visualization data
5. **Trace ingestion pipeline** for receiving span data from agents
6. **Frontend component structure** with SvelteKit
7. **Graph visualization** using Svelvet
8. **Real-time updates** via WebSocket
9. **Deployment configuration** for development and production

The dashboard will provide a LangSmith-like experience for monitoring and debugging AgentPHP agents.
