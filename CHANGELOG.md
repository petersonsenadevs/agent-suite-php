# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.6.0] - 2024-12-24

### Added

- **Tracing Session System** (`AgentTracer`): Group multiple chats under a single trace
  - `startSession(?string $sessionId = null)` - Start a session with optional custom ID
  - `endSession()` - Close session and flush traces
  - `hasActiveSession()` - Check if a session is active
  - `getSessionId()` - Get current session ID
  - `getSessionSpan()` - Get the root session span
  - Sessions ensure all chats share the same `trace_id` for grouping in dashboard

- **Enhanced Tracing Attributes**: Added comprehensive trace attributes
  - `user_prompt` - Captures the user's input message
  - `assistant_response` - Captures the agent's response
  - `conversation.history` - Full conversation context
  - `session.id` - Session identifier for grouping
  - `session.chat_count` - Number of chats in session

- **Model Pricing Calculator** (`ModelPricing`): Automatic cost calculation for LLM calls
  - Support for OpenAI, Anthropic, Google, Groq, and Ollama
  - `ModelPricing::calculate($provider, $model, $inputTokens, $outputTokens)` - Get cost in USD
  - `ModelPricing::getPricing($provider, $model)` - Get pricing per 1K tokens
  - Costs are now automatically calculated in `Span::setLLMAttributes()`

- **Agent Export Configuration** (`Agent::toExportableConfig()`): Export agent configuration
  - Complete agent configuration for dashboard visualization
  - Includes provider, tools, middlewares, memory, and ReAct settings
  - Useful for Agent Builder code generation

- **Middleware Serialization**: All middlewares now support `toArray()` method
  - `RetryMiddleware::toArray()` - Export retry configuration
  - `CacheMiddleware::toArray()` - Export cache configuration
  - `LoggingMiddleware::toArray()` - Export logging configuration
  - `RateLimitMiddleware::toArray()` - Export rate limit configuration
  - `TimeoutMiddleware::toArray()` - Export timeout configuration

- **Dashboard Integration Documentation**:
  - `doc/DASHBOARD_SDK_ANALYSIS.md` - SDK data analysis for dashboard features
  - `doc/DASHBOARD_SPECIFICATIONS.md` - Complete specifications for:
    - Agent Studio (Graph mode + Chat mode)
    - Monitoring Dashboard (Charts for traces, latency, cost, errors)
    - Agent Builder (Visual configuration + Code export)

- **Comprehensive Spanish Documentation** (`doc/es/`):
  - `doc/es/README.md` - Main documentation index
  - `doc/es/api/TRACING.md` - Complete tracing API reference
  - `doc/es/guides/QUICK_START.md` - Getting started guide
  - `doc/es/guides/TRACING.md` - Practical tracing guide with sessions
  - `doc/es/examples/README.md` - Index of all examples

- **New Examples**:
  - `examples/legacy/multi-agent/08-complete-customer-support.php` - Complete customer support system with 3 specialized agents
  - `examples/legacy/agentic/react-complete-example.php` - ReAct agent with all callbacks

- **Groq Provider**: Fast inference with Groq LPU
  - `AgentBuilder::withGroq($apiKey, $model)` - Create agent with Groq
  - Support for Llama 3.1, Mixtral, Gemma models
  - Tool calling support
  - Integration tests

### Fixed

- **Tracer::flush()**: Now properly calls `$exporter->flush()` for all exporters
- **HttpExporter**: Fixed trace data not being sent to dashboard

### Changed

- **Span::setLLMAttributes()**: Cost is now auto-calculated if not provided
- Documentation reorganization for better navigation

### Example: Session-Based Tracing

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTracing(
        'http://localhost:4000',     // Dashboard URL
        'aphp_sk_your_api_key',      // API key
        ['project' => 'my-project']
    )
    ->build();

// Get the tracer from agent
$agentTracer = $agent->getAgentTracer();

// Start session (all chats share same trace_id)
$agentTracer->startSession();

$agent->chat('Hello');
$agent->chat('How are you?');
$agent->chat('Goodbye');

// End session and send traces
$agentTracer->endSession();
```

### Example: Export Agent Configuration

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new CalculatorTool(), new WeatherTool()])
    ->withRetry(3, 1000, 2.0)
    ->withReActMode(true)
    ->build();

// Get exportable configuration
$config = $agent->toExportableConfig();
// Returns: [
//   'name' => 'agent',
//   'provider' => ['type' => 'openai', 'model' => 'gpt-4o'],
//   'tools' => [...],
//   'middlewares' => [...],
//   'react' => ['enabled' => true, 'max_steps' => 5],
//   ...
// ]
```

## [1.5.0] - 2024-12-23

### Added

- **Distributed Tracing System** (`src/Tracing/`): OpenTelemetry-compatible tracing for full observability
  - `Tracer` - Singleton pattern for trace management with global attributes
  - `Span` - Individual operation representation with types: INTERNAL, AGENT, LLM, TOOL, ORCHESTRATOR, WORKFLOW
  - `SpanContext` - W3C Trace Context compatible propagation (traceparent headers)
  - **Exporters**:
    - `ConsoleExporter` - Terminal output with 3 formats: compact, detailed, tree (hierarchical)
    - `JsonExporter` - JSONL file export with automatic rotation
    - `OpenTelemetryExporter` - OTLP HTTP export for Jaeger, Zipkin, Grafana Tempo
    - `CallbackExporter` - Custom export logic via callbacks
  - `AgentBuilder::withTracing(true)` - Enable tracing on agents
  - LLM-specific attributes: provider, model, tokens, cost
  - Documentation: `doc/TRACING_SYSTEM.md`
  - Examples: `examples/legacy/tracing/`

- **Multi-Agent Orchestration System** (`src/Core/`):
  - `MultiAgentOrchestrator` - Coordinate multiple agents with routing strategies:
    - `STRATEGY_ROUND_ROBIN` - Distribute requests evenly
    - `STRATEGY_RANDOM` - Random agent selection
    - `STRATEGY_CLASSIFIER` - Intent-based routing with classifier function
    - `STRATEGY_SEQUENTIAL` - Chain agents in order
    - `STRATEGY_PARALLEL` - Execute all agents simultaneously
    - `STRATEGY_CUSTOM` - Custom routing logic
    - `STRATEGY_REACT_ROUTER` - ReAct-powered intelligent routing
  - Methods: `handoff()`, `handoffWithHistory()`, `broadcast()`, `chain()`, `withSupervisor()`
  - Shared context between agents
  - History tracking and statistics
  - Documentation: Examples in `examples/legacy/multi-agent/`

- **Agent Teams** (`AgentTeam`):
  - Collaborative agent groups with roles
  - `discuss()` - Multi-round group discussions
  - `vote()` - Voting with tally and results
  - `consensus()` - Build unified positions
  - `collaborate()` - Sequential contributions
  - Team leader designation
  - Callbacks: on_discussion_start, on_discussion_round, on_vote, on_consensus

- **Agent Workflows** (`AgentWorkflow`):
  - Multi-step agent processes with conditional branching
  - `step()` - Define workflow steps with agents
  - Conditional transitions:
    - `when()` - Custom condition function
    - `whenMatches()` - Regex pattern matching
    - `whenContains()` - Keyword detection
    - `whenToolCalled()` - Tool usage detection
  - `WorkflowResult` and `WorkflowStepResult` for execution tracking
  - Callbacks: on_workflow_start, on_step_start, on_step_complete, on_workflow_complete
  - Maximum steps limit to prevent infinite loops

- **Ollama Provider** (`OllamaProvider`): Local LLM inference support
  - Run models locally without API keys
  - Support for Llama, Mistral, CodeLlama, and more
  - `OllamaProvider::create($model, $baseUrl)` - Easy instantiation
  - `listModels()` - List available models
  - `pullModel()` - Download models from Ollama library
  - `showModel()` - Get model information
  - `embeddings()` - Generate text embeddings
  - `isAvailable()` - Check server connectivity
  - Tool calling support for compatible models (Llama 3.1+, Mistral)
  - Multimodal support (images)

### Example: Distributed Tracing

```php
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Configure tracer
$tracer = Tracer::getInstance('my-app');
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

// Create agent with tracing
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withTracing(true)
    ->build();

// All operations are automatically traced
$response = $agent->chat('Hello!');

// Output:
// ✓ [agent] chat 234.56ms
//   ├─ ✓ [llm] completion 220.12ms
//   └─ ✓ [tool] weather_lookup 14.44ms
```

### Example: Multi-Agent Orchestration

```php
use AgentPHP\Core\MultiAgentOrchestrator;

$orchestrator = MultiAgentOrchestrator::create()
    ->register($codeAgent, 'coder', ['programming', 'code'])
    ->register($writerAgent, 'writer', ['writing', 'content'])
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER)
    ->setClassifier(fn($input) => classifyIntent($input));

$response = $orchestrator->chat('Write a Python function');
```

### Example: Agent Workflow

```php
use AgentPHP\Core\AgentWorkflow;

$workflow = AgentWorkflow::create('content-pipeline')
    ->step('research', $researchAgent, 'write')
    ->step('write', $writerAgent, 'review')
    ->step('review', $reviewerAgent)
    ->whenContains('research', ['needs_revision'], 'research');

$result = $workflow->execute('Create an article about AI');
echo $result->getFinalContent();
```

### Tests
- All 1543 tests pass
- Total assertions: 3593

## [1.4.0] - 2024-12-22

### Fixed
- **PHPStan Compliance**: Fixed static analysis errors for level 6 compliance
  - `ReActVerboseFormatter::formatValue()` - Added `mixed` type to parameter
  - `VerboseLogger::formatValue()` - Added `mixed` type to parameter
  - `ConsoleOutput::formatTodo()` - Added `default` case to match expression

- **Cross-Platform Test Compatibility**: Fixed `FileWriteToolTest::testWindowsAbsolutePath`
  - Renamed to `testWindowsAbsolutePathIsRecognized`
  - Now properly skips on non-Windows systems
  - Uses temp directory instead of system paths to avoid permission issues
  - Works correctly on both Windows and Linux CI runners

### Changed
- Improved CI/CD reliability across all platforms (Ubuntu, Windows, macOS)
- All 1543 tests pass on all PHP versions (8.2, 8.3, 8.4)

## [1.3.0] - 2024-12-21

### Added
- **TodoMiddleware**: New middleware for managing task lists during agent execution
  - `TodoMiddleware` - Main middleware class integrating with the pipeline
  - `TodoItem` - Immutable value object representing a single task
  - `TodoManager` - Manages todo collection and state transitions
  - **Output Strategies** (Strategy Pattern):
    - `TodoOutputInterface` - Contract for output handlers
    - `ConsoleOutput` - CLI output with ANSI colors support
    - `ArrayOutput` - For web/API applications (returns arrays)
    - `NullOutput` - Silent mode for testing
  - Factory methods: `TodoMiddleware::console()`, `TodoMiddleware::silent()`
  - Auto-render support for real-time progress updates

- **TodoWriteTool**: New tool for AI agents to manage their own task lists
  - Allows agents to create, update, and track tasks autonomously
  - Direct integration with `TodoMiddleware` for real-time display
  - JSON Schema validation for task structure
  - Supports task states: `pending`, `in_progress`, `completed`

- **File Tools** (`src/Tools/File/`): Complete file system operations for agents
  - `FileReadTool` - Read file contents with offset/limit support
    - Line-based reading with configurable limits
    - `requiresApproval: false` (read-only operation)
  - `FileWriteTool` - Create and write files
    - Automatic directory creation (`create_directories` option)
    - Path traversal protection
    - `requiresApproval: true`
  - `FileEditTool` - Edit existing files with find/replace
    - Optional backup creation (`createBackup` option)
    - Supports `replace_all` for multiple occurrences
    - `requiresApproval: true`
  - `FileDeleteTool` - Delete files safely
    - Absolute path validation
    - Path traversal protection
    - `requiresApproval: true`

- **Documentation**:
  - `doc/es/TODO_MIDDLEWARE_AND_FILE_TOOLS.md` - Complete architecture documentation
  - Examples demonstrating AI-driven task management

- **Examples**:
  - `examples/todo-agent.php` - AI agent that creates and manages its own todo list
  - `examples/legacy/agentic/file-agent-with-todos.php` - Manual todo management
  - `examples/legacy/tools/file-tools.php` - File tools demonstration
  - `examples/legacy/middleware/todo-middleware.php` - TodoMiddleware usage

### Example: AI-Driven Todo Management
```php
// Create middleware and tool
$todoMiddleware = new TodoMiddleware(new ConsoleOutput(), autoRender: true);
$todoWriteTool = new TodoWriteTool($todoMiddleware);

// Create agent with todo capabilities
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withTools([
        $todoWriteTool,
        new FileWriteTool(),
        new FileReadTool(),
    ])
    ->skipApproval()
    ->build();

// Agent will create its own todo list and execute tasks
$response = $agent->chat('Create a PHP project with config and README');

// TodoMiddleware displays progress in real-time:
// ○ Create configuration file     [pending]
// ◐ Create README.md              [in_progress]
// ✓ Setup project structure       [completed]
```

### Tests
- Added 136 new tests for TodoMiddleware and File Tools
- `TodoItemTest` - 17 tests
- `TodoManagerTest` - 28 tests
- `TodoMiddlewareTest` - 21 tests
- `TodoWriteToolTest` - 18 tests
- `FileReadToolTest` - 14 tests
- `FileWriteToolTest` - 12 tests
- `FileEditToolTest` - 15 tests
- `FileDeleteToolTest` - 11 tests
- Total test count: 1543 tests, 3594 assertions

### Architecture

```
TodoMiddleware
    │
    ├── TodoManager ────► Manages todo state
    │       │
    │       └── TodoItem[] ──► Immutable task objects
    │
    └── TodoOutputInterface
            │
            ├── ConsoleOutput ──► CLI with colors
            ├── ArrayOutput ────► Web/API
            └── NullOutput ─────► Silent/Testing

File Tools
    │
    ├── FileReadTool ────► Read files (no approval)
    ├── FileWriteTool ───► Create/write files
    ├── FileEditTool ────► Find/replace in files
    └── FileDeleteTool ──► Delete files
```

## [1.2.0] - 2024-12-20

### Added
- **SOLID-Compliant Provider Architecture**: Complete refactoring following Single Responsibility Principle
  - **Message Formatters** (`src/Formatting/Messages/`):
    - `MessageFormatterInterface` - Contract for message formatting
    - `OpenAIMessageFormatter` - OpenAI-specific message formatting
    - `AnthropicMessageFormatter` - Anthropic-specific message formatting
    - `GoogleMessageFormatter` - Google Gemini-specific message formatting
  - **Tool Formatters** (`src/Formatting/Tools/`):
    - `ToolFormatterInterface` - Contract for tool definition formatting
    - `OpenAIToolFormatter` - OpenAI function calling format
    - `AnthropicToolFormatter` - Anthropic input_schema format
    - `GoogleToolFormatter` - Google functionDeclarations format
  - **Response Parsers** (`src/Formatting/Response/`):
    - `ResponseParserInterface` - Contract for response parsing
    - `OpenAIResponseParser` - Parse OpenAI API responses
    - `AnthropicResponseParser` - Parse Anthropic API responses
    - `GoogleResponseParser` - Parse Google Gemini responses
  - **Stream Parsers** (`src/Streaming/Parsers/`):
    - `StreamParserInterface` - Contract for SSE stream parsing
    - `OpenAIStreamParser` - Parse OpenAI SSE streams
    - `AnthropicStreamParser` - Parse Anthropic SSE streams
    - `GoogleStreamParser` - Parse Google SSE streams
  - **Provider Component Factory**: `ProviderComponentFactory` creates all components for a provider
  - **Custom Formatter Support**: Inject custom formatters via `setMessageFormatter()`, `setToolFormatter()`, etc.

- **New Interfaces** (`src/Contracts/Formatting/`, `src/Contracts/Streaming/`):
  - `MessageFormatterInterface`
  - `ToolFormatterInterface`
  - `ResponseParserInterface`
  - `StreamParserInterface`

- **Documentation**:
  - `doc/PROVIDER_REFACTORING.md` - SOLID architecture documentation
  - `doc/PROVIDER_INTEGRATION_PLAN.md` - Integration plan details
  - `examples/legacy/formatting/custom-formatter.php` - Custom formatter example

- **Google Interactions API Provider** (`GoogleInteractionsProvider`):
  - New unified API supporting stateful conversations, built-in tools, and agents
  - `AgentBuilder::withGoogleInteractions()` - Create agents using the new API
  - **Built-in Tools**:
    - `withGoogleSearch()` - Search the web for current information
    - `withCodeExecution()` - Execute Python code for calculations
    - `withUrlContext()` - Fetch and analyze web content
  - **Stateful Conversations**:
    - `withStatefulMode(true)` - Enable server-side conversation state
    - `getLastInteractionId()` - Get the interaction ID for resuming
    - `setPreviousInteractionId()` - Resume a previous conversation
  - Documentation: `doc/GOOGLE_INTERACTIONS_API.md`
  - Example: `examples/legacy/basic/google-interactions-agent.php`

### Fixed
- **Google Provider `systemInstruction` error**: Fixed "Unknown name 'systemInstruction'" error
  - Added model capability detection (`supportsSystemInstruction()`)
  - Automatic API version selection (v1beta for Gemini 1.5+, v1 for legacy)
  - Fallback to user/model message pair for models without systemInstruction support
- **Google Provider API key**: Fixed authentication by adding API key as URL query parameter

### Changed
- **AbstractProvider**: Now uses composition with formatting components
  - Added `$messageFormatter`, `$toolFormatter`, `$responseParser`, `$streamParser` properties
  - Added `initializeComponents()` method
  - Added getter/setter methods for each component
- **All Providers**: Updated to delegate formatting/parsing to SOLID components
  - Legacy methods marked as `@deprecated` but still functional
  - Automatic fallback to legacy code if components not initialized

### Architecture

```
Provider (OpenAI/Anthropic/Google)
    │
    ├── MessageFormatter ──► Formats messages for API
    ├── ToolFormatter ────► Formats tool definitions
    ├── ResponseParser ───► Parses API responses
    └── StreamParser ─────► Parses SSE streams
```

### Example: Custom Formatter
```php
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;

class LoggingFormatter implements MessageFormatterInterface
{
    private OpenAIMessageFormatter $base;

    public function formatMessage(Message|array $message): array
    {
        error_log("Formatting message: " . $message->getRole());
        return $this->base->formatMessage($message);
    }
    // ... other methods
}

$provider = OpenAIProvider::create($apiKey);
$provider->setMessageFormatter(new LoggingFormatter());
```

### Backward Compatibility
- All existing code continues to work without changes
- Deprecated methods remain functional with fallback logic
- New components are optional - providers work without them

### Tests
- Added 136 new tests for formatting components
- Total test count: 1369 tests, 3204 assertions

## [1.1.0] - 2024-12-20

### Added
- **ReAct (Reasoning + Acting) Agent Mode**: New agentic loop pattern that enables agents to reason explicitly before taking actions
  - `AgentBuilder::withReActMode(bool)` - Enable/disable ReAct mode
  - `AgentBuilder::withMaxReasoningSteps(int)` - Set maximum reasoning cycles (1-20)
  - `AgentBuilder::withThoughtPrompt(string)` - Custom prompt to guide reasoning
  - `AgentBuilder::withRequiredThought(bool)` - Require explicit thought before actions
- **ReActLoop class**: Core implementation of the ReAct pattern with thought → action → observation loop
- **ReActStep value object**: Represents individual steps in the reasoning process with types: `thought`, `action`, `observation`, `final`
- **New Agent callbacks for ReAct mode**:
  - `Agent::onThought(callable)` - Called when agent generates reasoning
  - `Agent::onAction(callable)` - Called when agent decides to use tools
  - `Agent::onObservation(callable)` - Called when agent receives tool results
  - `Agent::onFinal(callable)` - Called when agent produces final answer
- **Agent methods for ReAct introspection**:
  - `Agent::getReActLoop()` - Get the ReAct loop handler
  - `Agent::getReActSteps()` - Get all steps from last execution
  - `Agent::isReActEnabled()` - Check if ReAct mode is enabled
- **AgentConfig ReAct properties**:
  - `isReActEnabled()`, `setReActMode(bool)`
  - `getMaxReasoningSteps()`, `setMaxReasoningSteps(int)`
  - `getThoughtPrompt()`, `setThoughtPrompt(?string)`
  - `shouldRequireThought()`, `setRequireThought(bool)`
- **Documentation**: Comprehensive ReAct Agents guide (`doc/REACT_AGENTS.md`)
- **Example**: ReAct agent example (`examples/legacy/agentic/react-agent.php`)

### How ReAct Works
```
User Question → THINK → ACT → OBSERVE → (repeat if needed) → FINAL ANSWER
```

The agent explicitly reasons about what information it needs, uses tools strategically, observes results, and continues until it has enough information to provide a comprehensive answer.

### Example Usage
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool(), new CalculatorTool()])
    ->withReActMode(true)              // Enable ReAct
    ->withMaxReasoningSteps(5)         // Max 5 reasoning cycles
    ->build();

// Observe the reasoning process
$agent->onThought(fn($step, $thought) => echo "Thinking: $thought\n");
$agent->onAction(fn($step, $response) => echo "Using tools...\n");

$response = $agent->chat('Compare the weather in Paris and Tokyo');

// Access reasoning steps
foreach ($agent->getReActSteps() as $step) {
    echo "{$step->getType()}: {$step->getThought()}\n";
}
```

### Backward Compatibility
- ReAct mode is **disabled by default**
- Existing agents continue to work without any changes
- Normal tool loop (`executeWithToolLoop()`) remains unchanged

## [1.0.5] - 2024-12-20

### Fixed
- Human-in-the-loop examples updated to use correct API methods
- Tool definitions in examples now use protected properties pattern
- `CallbackApprovalHandler::withResolver()` usage in all examples
- System prompts updated to instruct LLM to use tools directly

### Changed
- Legacy examples reorganized and fixed for current SDK API
- Laravel example tools updated with correct AbstractTool pattern

## [1.0.4] - 2024-12-20

### Fixed
- Streaming examples updated to use `isFinal()` instead of `isFinished()`
- `AgentBuilder::withHumanApproval()` method usage corrected in examples
- Usage class access patterns fixed in streaming examples

### Added
- Comprehensive legacy PHP examples for tools, streaming, and human-loop
- Laravel integration examples with controllers and tools

## [1.0.2] - 2024-12-19

### Added
- **Streaming support for all providers**: Implemented `chatStream()` method in OpenAI, Anthropic, and Google providers
- **Message tool_calls support**: Messages now properly include `tool_calls` for OpenAI compatibility
- **Agent::addTools()**: New method to register multiple tools at once on the agent
- **Message::assistantWithToolCalls()**: Factory method for creating assistant messages with tool calls
- **Message::withToolCalls()**: Method to add tool calls to an existing message
- **Message::getToolCalls()**: Get tool calls from a message
- **Message::hasToolCalls()**: Check if message has tool calls

### Fixed
- **OpenAI tool calls bug**: Fixed "messages with role 'tool' must be a response to a preceding message with 'tool_calls'" error
- **Tool call arguments format**: Fixed "expected a string, but got an object" error - arguments are now properly JSON encoded
- **ProviderConfig constructor**: Fixed TypeError when using `AgentBuilder::withOpenAI()` and similar methods
- **CacheMiddleware interface**: Changed from PSR-6 `CacheItemPoolInterface` to PSR-16 `CacheInterface`

### Changed
- **Message::fromArray()**: Content is now optional (defaults to empty string) for assistant messages with tool calls
- **Documentation**: Completely rewritten streaming documentation with detailed examples
- **Laravel tools documentation**: Updated to show registering tools directly on Agent instead of ServiceProvider

### Improved
- **Usage class**: Enhanced to include all provider response data (input/output tokens, cached tokens, reasoning tokens, model, finish reason)

## [1.0.0] - 2024-12-19

### Added
- Initial release
- Multi-provider support: OpenAI, Anthropic, Google
- Tool system with AbstractTool and ToolSchemaBuilder
- Middleware pipeline: Logging, Retry, RateLimit, Cache, Timeout
- Memory management: ConversationMemory, SlidingWindowMemory
- Human-in-the-loop approval workflows
- Streaming infrastructure (StreamHandler, SSEParser, StreamResponse, StreamChunk)
- Laravel framework integration (ServiceProvider, Facade, config publishing)
- Symfony framework integration (Bundle, DI Extension, Configuration)
- Comprehensive test suite (1200+ tests)
