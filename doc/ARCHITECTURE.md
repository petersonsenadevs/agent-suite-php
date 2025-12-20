# AgentPHP SDK - Architecture Documentation

## 1. Project Vision and Objectives

**AgentPHP** is a comprehensive PHP SDK for building AI conversational agents. It provides a unified, framework-agnostic interface for interacting with multiple LLM providers while offering deep integrations with popular PHP frameworks.

### Core Objectives
- **Simplicity**: Create agents with minimal boilerplate code
- **Flexibility**: Support multiple LLM providers and PHP frameworks
- **Extensibility**: Easy to add new providers, tools, and middleware
- **Production-Ready**: Robust error handling, streaming, and human-in-the-loop support
- **Modern PHP**: PSR-4/PSR-12 compliant, PHP 7.4+ compatible

## 2. System Architecture

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                              AgentPHP SDK                                    │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                        Agent Layer                                   │    │
│  │  ┌──────────────┐  ┌──────────────┐  ┌──────────────────────────┐  │    │
│  │  │    Agent     │  │  MultiAgent  │  │    AgentBuilder          │  │    │
│  │  │  (Single)    │  │ Orchestrator │  │    (Fluent API)          │  │    │
│  │  └──────────────┘  └──────────────┘  └──────────────────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                     Middleware Pipeline                              │    │
│  │  ┌─────────┐ ┌─────────┐ ┌─────────┐ ┌─────────┐ ┌─────────────┐   │    │
│  │  │Logging  │→│RateLimit│→│  Retry  │→│  Cache  │→│   Custom    │   │    │
│  │  └─────────┘ └─────────┘ └─────────┘ └─────────┘ └─────────────┘   │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                       Provider Layer                                 │    │
│  │  ┌──────────────────────────────────────────────────────────────┐   │    │
│  │  │              AbstractProvider (Base Class)                    │   │    │
│  │  └──────────────────────────────────────────────────────────────┘   │    │
│  │         ▲                    ▲                    ▲                  │    │
│  │  ┌──────┴─────┐       ┌──────┴─────┐       ┌──────┴─────┐          │    │
│  │  │  OpenAI    │       │  Anthropic │       │   Google   │          │    │
│  │  │  Provider  │       │  Provider  │       │  Provider  │          │    │
│  │  └────────────┘       └────────────┘       └────────────┘          │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                    │                                         │
│  ┌─────────────────────────────────▼───────────────────────────────────┐    │
│  │                        Tool System                                   │    │
│  │  ┌────────────┐  ┌────────────────┐  ┌──────────────────────────┐  │    │
│  │  │ToolRegistry│  │ ToolValidator  │  │   ToolExecutor           │  │    │
│  │  └────────────┘  └────────────────┘  └──────────────────────────┘  │    │
│  │  ┌────────────────────────────────────────────────────────────────┐│    │
│  │  │                    AbstractTool                                 ││    │
│  │  │    ┌────────────┐ ┌────────────┐ ┌────────────┐               ││    │
│  │  │    │ SearchTool │ │CalculatorT │ │ CustomTool │               ││    │
│  │  │    └────────────┘ └────────────┘ └────────────┘               ││    │
│  │  └────────────────────────────────────────────────────────────────┘│    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                     Support Systems                                  │    │
│  │  ┌──────────┐ ┌──────────┐ ┌──────────────┐ ┌───────────────────┐  │    │
│  │  │  Memory  │ │ Streaming│ │ Human Loop   │ │  Error Handler    │  │    │
│  │  │  System  │ │  Handler │ │   Handler    │ │                   │  │    │
│  │  └──────────┘ └──────────┘ └──────────────┘ └───────────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
│  ┌─────────────────────────────────────────────────────────────────────┐    │
│  │                   Framework Integrations                             │    │
│  │  ┌────────────────────┐  ┌────────────────────┐  ┌──────────────┐  │    │
│  │  │ Laravel Provider   │  │ Symfony Bundle     │  │   Vanilla    │  │    │
│  │  │ (ServiceProvider)  │  │ (Extension/DI)     │  │   Adapter    │  │    │
│  │  └────────────────────┘  └────────────────────┘  └──────────────┘  │    │
│  └─────────────────────────────────────────────────────────────────────┘    │
│                                                                              │
└─────────────────────────────────────────────────────────────────────────────┘
```

## 3. Component Breakdown

### 3.1 Core Namespace (`AgentPHP\Core`)

| Component | Responsibility |
|-----------|----------------|
| `Agent` | Main entry point, orchestrates conversations |
| `AgentBuilder` | Fluent interface for agent configuration |
| `AgentConfig` | Configuration DTO for agent settings |
| `Conversation` | Manages conversation state and history |
| `Message` | Represents a single message (user/assistant/system) |
| `Response` | Encapsulates LLM response with metadata |
| `ReActLoop` | Implements ReAct (Reasoning + Acting) pattern |
| `ReActStep` | Value object for individual reasoning steps |

### 3.2 Providers (`AgentPHP\Providers`)

| Component | Responsibility |
|-----------|----------------|
| `AbstractProvider` | Base class with common provider logic |
| `ProviderInterface` | Contract for all providers |
| `OpenAIProvider` | OpenAI GPT integration |
| `AnthropicProvider` | Anthropic Claude integration |
| `GoogleProvider` | Google Gemini integration |
| `ProviderFactory` | Creates provider instances |

### 3.3 Tools (`AgentPHP\Tools`)

| Component | Responsibility |
|-----------|----------------|
| `ToolInterface` | Contract for all tools |
| `AbstractTool` | Base class with common tool logic |
| `ToolRegistry` | Manages registered tools |
| `ToolValidator` | Validates tool parameters |
| `ToolExecutor` | Executes tool calls safely |
| `ToolResult` | Encapsulates tool execution result |

### 3.4 Middleware (`AgentPHP\Middleware`)

| Component | Responsibility |
|-----------|----------------|
| `MiddlewareInterface` | Contract for middleware |
| `Pipeline` | Executes middleware chain |
| `LoggingMiddleware` | Logs requests/responses |
| `RateLimitMiddleware` | Rate limiting logic |
| `RetryMiddleware` | Automatic retry with backoff |
| `CacheMiddleware` | Response caching |

### 3.5 Memory (`AgentPHP\Memory`)

| Component | Responsibility |
|-----------|----------------|
| `MemoryInterface` | Contract for memory backends |
| `InMemoryStore` | Simple array-based memory |
| `ConversationMemory` | Conversation history management |
| `SlidingWindowMemory` | Token-aware sliding window |

### 3.6 Streaming (`AgentPHP\Streaming`)

| Component | Responsibility |
|-----------|----------------|
| `StreamInterface` | Contract for streaming |
| `StreamHandler` | Manages streaming responses |
| `ChunkProcessor` | Processes incoming chunks |
| `SSEEmitter` | Server-Sent Events output |

### 3.7 Human in the Loop (`AgentPHP\HumanLoop`)

| Component | Responsibility |
|-----------|----------------|
| `HumanLoopInterface` | Contract for human intervention |
| `ApprovalRequest` | Represents pending approval |
| `ApprovalHandler` | Manages approval workflow |
| `TimeoutHandler` | Handles approval timeouts |

### 3.8 Exceptions (`AgentPHP\Exceptions`)

| Component | Responsibility |
|-----------|----------------|
| `AgentException` | Base exception class |
| `ProviderException` | Provider-related errors |
| `ToolException` | Tool execution errors |
| `ValidationException` | Input validation errors |
| `RateLimitException` | Rate limit exceeded |
| `TimeoutException` | Operation timeout |
| `HumanApprovalException` | Human approval required |

### 3.9 Framework Integrations

| Component | Responsibility |
|-----------|----------------|
| `Laravel\AgentServiceProvider` | Laravel service provider |
| `Laravel\Facades\Agent` | Laravel facade |
| `Symfony\AgentBundle` | Symfony bundle |
| `Symfony\DependencyInjection` | Symfony DI extension |

## 4. Technology Stack

| Technology | Purpose | Justification |
|------------|---------|---------------|
| PHP 7.4+ | Runtime | Wide adoption, typed properties |
| PSR-4 | Autoloading | Standard autoloading |
| PSR-12 | Coding Style | Industry standard |
| PSR-3 | Logging | Logger interface compatibility |
| PSR-18 | HTTP Client | HTTP client abstraction |
| Guzzle | HTTP | Default HTTP client |
| PHPUnit | Testing | Standard testing framework |

## 5. Data Flow

### 5.1 Simple Chat Flow
```
User Input
    │
    ▼
┌─────────┐    ┌────────────┐    ┌──────────┐    ┌──────────┐
│  Agent  │───▶│ Middleware │───▶│ Provider │───▶│   LLM    │
│         │    │  Pipeline  │    │          │    │   API    │
└─────────┘    └────────────┘    └──────────┘    └──────────┘
    ▲                                                  │
    │                                                  │
    └──────────────────────────────────────────────────┘
                        Response
```

### 5.2 Tool Calling Flow
```
User Input
    │
    ▼
┌─────────┐         ┌──────────┐         ┌──────────┐
│  Agent  │────────▶│   LLM    │────────▶│ Tool Call│
│         │         │          │         │ Detected │
└─────────┘         └──────────┘         └────┬─────┘
    ▲                                         │
    │                                         ▼
    │                                   ┌──────────┐
    │                                   │   Tool   │
    │                                   │ Executor │
    │                                   └────┬─────┘
    │                                         │
    │         ┌──────────┐                   │
    └─────────│   LLM    │◀──────────────────┘
              │(w/ result)│         Tool Result
              └──────────┘
```

### 5.3 Human-in-the-Loop Flow
```
Agent Decision
    │
    ▼
┌─────────────────┐    ┌──────────────────┐
│ Requires Human  │───▶│ Pause Execution  │
│   Approval?     │    │ Emit Approval Req│
└─────────────────┘    └────────┬─────────┘
                                │
                                ▼
                       ┌────────────────┐
                       │ Wait for Human │
                       │   Decision     │
                       └────────┬───────┘
                                │
                    ┌───────────┴───────────┐
                    ▼                       ▼
              ┌──────────┐            ┌──────────┐
              │ Approved │            │ Rejected │
              └────┬─────┘            └────┬─────┘
                   │                       │
                   ▼                       ▼
              Continue              Abort/Alternative
              Execution                 Action
```

### 5.4 ReAct (Reasoning + Acting) Flow
```
User Input
    │
    ▼
┌─────────────────────────────────────────────────────────────┐
│                      ReAct Loop                              │
│  ┌─────────────────────────────────────────────────────┐    │
│  │                                                      │    │
│  │   ┌───────────┐                                     │    │
│  │   │  THINK    │  "I need to search for X..."        │    │
│  │   │ (Reason)  │                                     │    │
│  │   └─────┬─────┘                                     │    │
│  │         │                                           │    │
│  │         ▼                                           │    │
│  │   ┌───────────┐                                     │    │
│  │   │   ACT     │  Use SearchTool(query="X")          │    │
│  │   │  (Tools)  │                                     │    │
│  │   └─────┬─────┘                                     │    │
│  │         │                                           │    │
│  │         ▼                                           │    │
│  │   ┌───────────┐       Need more info?               │    │
│  │   │  OBSERVE  │──────────────────────┐              │    │
│  │   │ (Results) │                      │              │    │
│  │   └─────┬─────┘                      │              │    │
│  │         │                            │              │    │
│  │         │ Yes                        │ No           │    │
│  │         │                            │              │    │
│  │         └────────────────────────────┼──────────────┘    │
│  │                    Loop              │                    │
│  └──────────────────────────────────────┼────────────────────┘
│                                         │                    │
└─────────────────────────────────────────┼────────────────────┘
                                          │
                                          ▼
                                   ┌─────────────┐
                                   │   FINAL     │
                                   │   ANSWER    │
                                   └─────────────┘
```

**ReAct vs Normal Agent:**
| Aspect | Normal Agent | ReAct Agent |
|--------|--------------|-------------|
| Tool Execution | Implicit | Explicit reasoning first |
| Observability | Limited | Full step-by-step visibility |
| Callbacks | `before_tool`, `after_tool` | `onThought`, `onAction`, `onObservation`, `onFinal` |
| Use Case | Simple tasks | Complex multi-step reasoning |

## 6. Integration Points

### 6.1 LLM Provider APIs
- OpenAI: `https://api.openai.com/v1/`
- Anthropic: `https://api.anthropic.com/v1/`
- Google: `https://generativelanguage.googleapis.com/v1/`

### 6.2 Framework Integration Points

**Laravel:**
- Service Provider registration
- Configuration publishing
- Facade binding
- Artisan commands

**Symfony:**
- Bundle registration
- Service configuration (YAML/XML)
- Dependency injection tags
- Console commands

## 7. Scalability Considerations

- **Stateless Design**: Agents don't hold server state between requests
- **Memory Adapters**: Pluggable memory backends (Redis, Database, etc.)
- **Async Support**: Prepared for async operations with Promises
- **Connection Pooling**: HTTP client reuse

## 8. Security Considerations

- **API Key Management**: Secure credential handling
- **Input Sanitization**: All user inputs validated
- **Tool Sandboxing**: Tools executed in controlled context
- **Rate Limiting**: Built-in rate limit support
- **Audit Logging**: Optional request/response logging

## 9. Directory Structure

```
agent-php-sdk/
├── doc/
│   ├── ARCHITECTURE.md
│   ├── DECISIONS.md
│   ├── DEVELOPMENT_PLAN.md
│   └── REACT_AGENTS.md
├── src/
│   ├── Core/
│   │   ├── Agent.php
│   │   ├── AgentBuilder.php
│   │   ├── AgentConfig.php
│   │   ├── Conversation.php
│   │   ├── Message.php
│   │   ├── ReActLoop.php
│   │   ├── ReActStep.php
│   │   └── Response.php
│   ├── Contracts/
│   │   ├── ProviderInterface.php
│   │   ├── ToolInterface.php
│   │   ├── MiddlewareInterface.php
│   │   ├── MemoryInterface.php
│   │   ├── StreamInterface.php
│   │   └── HumanLoopInterface.php
│   ├── Providers/
│   │   ├── AbstractProvider.php
│   │   ├── ProviderFactory.php
│   │   ├── OpenAIProvider.php
│   │   ├── AnthropicProvider.php
│   │   └── GoogleProvider.php
│   ├── Tools/
│   │   ├── AbstractTool.php
│   │   ├── ToolRegistry.php
│   │   ├── ToolValidator.php
│   │   ├── ToolExecutor.php
│   │   └── ToolResult.php
│   ├── Middleware/
│   │   ├── Pipeline.php
│   │   ├── LoggingMiddleware.php
│   │   ├── RateLimitMiddleware.php
│   │   ├── RetryMiddleware.php
│   │   └── CacheMiddleware.php
│   ├── Memory/
│   │   ├── InMemoryStore.php
│   │   ├── ConversationMemory.php
│   │   └── SlidingWindowMemory.php
│   ├── Streaming/
│   │   ├── StreamHandler.php
│   │   ├── ChunkProcessor.php
│   │   └── SSEEmitter.php
│   ├── HumanLoop/
│   │   ├── ApprovalRequest.php
│   │   ├── ApprovalHandler.php
│   │   └── TimeoutHandler.php
│   ├── Exceptions/
│   │   ├── AgentException.php
│   │   ├── ProviderException.php
│   │   ├── ToolException.php
│   │   ├── ValidationException.php
│   │   ├── RateLimitException.php
│   │   ├── TimeoutException.php
│   │   └── HumanApprovalException.php
│   └── Framework/
│       ├── Laravel/
│       │   ├── AgentServiceProvider.php
│       │   ├── Facades/
│       │   │   └── Agent.php
│       │   └── config/
│       │       └── agent.php
│       └── Symfony/
│           ├── AgentBundle.php
│           ├── DependencyInjection/
│           │   ├── AgentExtension.php
│           │   └── Configuration.php
│           └── Resources/
│               └── config/
│                   └── services.yaml
├── tests/
│   ├── Unit/
│   └── Integration/
├── examples/
│   ├── basic-chat.php
│   ├── with-tools.php
│   ├── streaming.php
│   └── multi-agent.php
├── composer.json
├── phpunit.xml
└── README.md
```
