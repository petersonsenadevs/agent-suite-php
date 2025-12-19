# AgentPHP SDK - Development Plan

## Overview

This document outlines the phased implementation plan for the AgentPHP SDK. The plan follows a bottom-up approach, starting with foundational components and progressively building higher-level abstractions.

**Estimated Total Duration**: 12-16 weeks (depending on team size and scope adjustments)

---

## Implementation Phases

### Phase 0: Project Foundation (Week 1)

**Objective**: Establish project structure, tooling, and development standards.

#### Components to Implement

| Priority | Component | Description |
|----------|-----------|-------------|
| P0 | `composer.json` | Package configuration with dependencies |
| P0 | `phpunit.xml` | PHPUnit configuration |
| P0 | `.php-cs-fixer.php` | Code style configuration (PSR-12) |
| P0 | Directory structure | Create all namespace directories |
| P0 | CI/CD pipeline | GitHub Actions for tests and linting |

#### Dependencies

```
composer.json
    └── Directory Structure
            └── phpunit.xml
            └── .php-cs-fixer.php
            └── CI/CD Pipeline
```

#### Tasks

1. Initialize Composer project with metadata
2. Configure autoloading (PSR-4)
3. Add development dependencies:
   - `phpunit/phpunit: ^9.5 || ^10.0`
   - `friendsofphp/php-cs-fixer: ^3.0`
   - `phpstan/phpstan: ^1.0`
   - `guzzlehttp/guzzle: ^7.0`
   - `psr/log: ^1.1 || ^2.0 || ^3.0`
   - `psr/http-client: ^1.0`
4. Create directory structure as per ARCHITECTURE.md
5. Set up PHPUnit with test suites (Unit, Integration)
6. Configure GitHub Actions workflow

#### Acceptance Criteria

- [ ] `composer install` executes without errors
- [ ] `composer dump-autoload` generates autoload files correctly
- [ ] `./vendor/bin/phpunit` runs (even with 0 tests)
- [ ] `./vendor/bin/php-cs-fixer fix --dry-run` validates code style
- [ ] CI pipeline executes on push/PR
- [ ] All directories from architecture exist

#### Required Tests

```
tests/
├── bootstrap.php          # PHPUnit bootstrap
└── Unit/
    └── .gitkeep           # Placeholder
```

---

### Phase 1: Contracts & Exceptions (Week 2)

**Objective**: Define all interfaces and exception hierarchy. This creates the "contract" that all implementations must follow.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `ProviderInterface` | `Contracts/` | LLM provider contract |
| P0 | `ToolInterface` | `Contracts/` | Tool definition contract |
| P0 | `MiddlewareInterface` | `Contracts/` | Middleware contract |
| P0 | `MemoryInterface` | `Contracts/` | Memory backend contract |
| P0 | `StreamInterface` | `Contracts/` | Streaming contract |
| P0 | `HumanLoopInterface` | `Contracts/` | Human-in-the-loop contract |
| P0 | `AgentException` | `Exceptions/` | Base exception |
| P0 | `ProviderException` | `Exceptions/` | Provider errors |
| P0 | `ToolException` | `Exceptions/` | Tool errors |
| P0 | `ValidationException` | `Exceptions/` | Validation errors |
| P0 | `RateLimitException` | `Exceptions/` | Rate limit errors |
| P0 | `TimeoutException` | `Exceptions/` | Timeout errors |
| P0 | `HumanApprovalException` | `Exceptions/` | Approval required |

#### Dependencies

```
Contracts (no dependencies - pure interfaces)
    │
    └── Exceptions (extend base PHP Exception)
            │
            └── AgentException (base)
                    ├── ProviderException
                    ├── ToolException
                    ├── ValidationException
                    ├── RateLimitException
                    ├── TimeoutException
                    └── HumanApprovalException
```

#### Interface Specifications

```php
// ProviderInterface.php
interface ProviderInterface
{
    public function getName(): string;
    public function chat(array $messages, array $options = []): Response;
    public function chatStream(array $messages, array $options = []): StreamInterface;
    public function supportsTools(): bool;
    public function supportsFunctionCalling(): bool;
}

// ToolInterface.php
interface ToolInterface
{
    public function getName(): string;
    public function getDescription(): string;
    public function getParameters(): array;  // JSON Schema format
    public function execute(array $arguments): ToolResult;
    public function requiresApproval(): bool;
}

// MiddlewareInterface.php
interface MiddlewareInterface
{
    public function process(Request $request, callable $next): Response;
}

// MemoryInterface.php
interface MemoryInterface
{
    public function add(Message $message): void;
    public function getMessages(): array;
    public function clear(): void;
    public function getTokenCount(): int;
}

// StreamInterface.php
interface StreamInterface extends \Iterator
{
    public function getChunks(): \Generator;
    public function onChunk(callable $callback): self;
    public function getFullResponse(): Response;
}

// HumanLoopInterface.php
interface HumanLoopInterface
{
    public function requestApproval(ApprovalRequest $request): bool;
    public function onApproval(callable $callback): void;
    public function onRejection(callable $callback): void;
    public function setTimeout(int $seconds): void;
}
```

#### Acceptance Criteria

- [ ] All interfaces defined with proper PHPDoc
- [ ] All exceptions extend AgentException
- [ ] Exceptions include error codes and context
- [ ] Interfaces are PHP 7.4 compatible (no union types in signatures)
- [ ] 100% interface coverage with unit tests for exceptions
- [ ] Static analysis passes (PHPStan level 6+)

#### Required Tests

```
tests/Unit/
├── Contracts/
│   ├── ProviderInterfaceTest.php      # Interface existence test
│   ├── ToolInterfaceTest.php
│   ├── MiddlewareInterfaceTest.php
│   ├── MemoryInterfaceTest.php
│   ├── StreamInterfaceTest.php
│   └── HumanLoopInterfaceTest.php
└── Exceptions/
    ├── AgentExceptionTest.php
    ├── ProviderExceptionTest.php
    ├── ToolExceptionTest.php
    ├── ValidationExceptionTest.php
    ├── RateLimitExceptionTest.php
    ├── TimeoutExceptionTest.php
    └── HumanApprovalExceptionTest.php
```

---

### Phase 2: Core Value Objects (Week 3)

**Objective**: Implement fundamental value objects that carry data through the system.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `Message` | `Core/` | Single message representation |
| P0 | `Response` | `Core/` | LLM response wrapper |
| P0 | `ToolResult` | `Tools/` | Tool execution result |
| P0 | `ToolCall` | `Tools/` | Tool call request from LLM |
| P0 | `ApprovalRequest` | `HumanLoop/` | Human approval request |
| P1 | `Usage` | `Core/` | Token usage statistics |
| P1 | `Metadata` | `Core/` | Response metadata |

#### Dependencies

```
Exceptions (from Phase 1)
    │
    └── Message
    │       └── Role enum/constants (user, assistant, system, tool)
    │
    └── Response
    │       ├── Message
    │       ├── Usage
    │       ├── Metadata
    │       └── ToolCall[]
    │
    └── ToolResult
    │       └── ValidationException
    │
    └── ToolCall
    │       └── JSON Schema validation
    │
    └── ApprovalRequest
            └── ToolCall (optional)
            └── Message (context)
```

#### Implementation Details

```php
// Message.php
class Message
{
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_SYSTEM = 'system';
    public const ROLE_TOOL = 'tool';

    private string $role;
    private string $content;
    private ?string $name;
    private ?string $toolCallId;
    private array $metadata;

    // Constructor, getters, toArray(), fromArray()
}

// Response.php
class Response
{
    private Message $message;
    private ?Usage $usage;
    private array $toolCalls;
    private string $finishReason;
    private ?string $model;
    private array $metadata;

    public function hasToolCalls(): bool;
    public function getToolCalls(): array;
    public function isComplete(): bool;
}

// ToolResult.php
class ToolResult
{
    private string $toolName;
    private mixed $result;
    private bool $success;
    private ?string $error;

    public static function success(string $toolName, $result): self;
    public static function failure(string $toolName, string $error): self;
}
```

#### Acceptance Criteria

- [ ] All value objects are immutable (no setters)
- [ ] Full serialization support (toArray/fromArray or JsonSerializable)
- [ ] Proper validation in constructors
- [ ] Message supports all role types
- [ ] Response properly encapsulates tool calls
- [ ] 100% unit test coverage

#### Required Tests

```
tests/Unit/Core/
├── MessageTest.php
│   ├── testCreateUserMessage
│   ├── testCreateAssistantMessage
│   ├── testCreateSystemMessage
│   ├── testCreateToolMessage
│   ├── testToArray
│   ├── testFromArray
│   └── testInvalidRoleThrowsException
├── ResponseTest.php
│   ├── testCreateResponse
│   ├── testHasToolCalls
│   ├── testGetToolCalls
│   ├── testIsComplete
│   └── testSerialization
└── UsageTest.php
    ├── testTokenCounts
    └── testTotalTokens

tests/Unit/Tools/
├── ToolResultTest.php
│   ├── testSuccessResult
│   ├── testFailureResult
│   └── testSerialization
└── ToolCallTest.php
    ├── testCreateToolCall
    ├── testGetArguments
    └── testValidation

tests/Unit/HumanLoop/
└── ApprovalRequestTest.php
    ├── testCreateRequest
    ├── testWithToolCall
    └── testWithContext
```

---

### Phase 3: Tool System (Weeks 4-5)

**Objective**: Implement the complete tool system including validation, registration, and execution.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `AbstractTool` | `Tools/` | Base tool class |
| P0 | `ToolRegistry` | `Tools/` | Tool registration and lookup |
| P0 | `ToolValidator` | `Tools/` | Parameter validation |
| P0 | `ToolExecutor` | `Tools/` | Safe tool execution |
| P1 | `ToolSchemaBuilder` | `Tools/` | Fluent schema builder |

#### Dependencies

```
Phase 2 Components
    │
    ├── ToolInterface (from Phase 1)
    │       │
    │       └── AbstractTool
    │               └── ToolResult (from Phase 2)
    │
    ├── ToolRegistry
    │       └── AbstractTool[]
    │       └── ToolException
    │
    ├── ToolValidator
    │       └── JSON Schema validation
    │       └── ValidationException
    │
    └── ToolExecutor
            ├── ToolRegistry
            ├── ToolValidator
            ├── ToolResult
            └── ToolException
```

#### Implementation Details

```php
// AbstractTool.php
abstract class AbstractTool implements ToolInterface
{
    protected string $name;
    protected string $description;
    protected array $parameters = [];
    protected bool $requiresApproval = false;

    abstract public function handle(array $arguments): mixed;

    public function execute(array $arguments): ToolResult
    {
        try {
            $result = $this->handle($arguments);
            return ToolResult::success($this->name, $result);
        } catch (\Throwable $e) {
            return ToolResult::failure($this->name, $e->getMessage());
        }
    }

    public function toFunctionDefinition(): array; // OpenAI format
    public function toToolDefinition(): array;     // Anthropic format
}

// ToolRegistry.php
class ToolRegistry
{
    private array $tools = [];

    public function register(ToolInterface $tool): self;
    public function registerMany(array $tools): self;
    public function get(string $name): ToolInterface;
    public function has(string $name): bool;
    public function all(): array;
    public function toDefinitions(string $format = 'openai'): array;
}

// ToolExecutor.php
class ToolExecutor
{
    private ToolRegistry $registry;
    private ToolValidator $validator;
    private ?HumanLoopInterface $humanLoop;

    public function execute(ToolCall $toolCall): ToolResult;
    public function executeMany(array $toolCalls): array;
}
```

#### Acceptance Criteria

- [ ] AbstractTool provides sensible defaults
- [ ] ToolRegistry prevents duplicate registrations
- [ ] ToolValidator validates against JSON Schema
- [ ] ToolExecutor handles errors gracefully
- [ ] Tool definitions exportable in OpenAI/Anthropic formats
- [ ] Support for tools requiring human approval
- [ ] 90%+ test coverage

#### Required Tests

```
tests/Unit/Tools/
├── AbstractToolTest.php
│   ├── testImplementsInterface
│   ├── testExecuteSuccess
│   ├── testExecuteFailure
│   ├── testToFunctionDefinition
│   └── testToToolDefinition
├── ToolRegistryTest.php
│   ├── testRegisterTool
│   ├── testRegisterDuplicateThrows
│   ├── testGetTool
│   ├── testGetNonExistentThrows
│   ├── testHasTool
│   ├── testAllTools
│   └── testToDefinitions
├── ToolValidatorTest.php
│   ├── testValidateValidArguments
│   ├── testValidateInvalidThrows
│   ├── testValidateRequiredFields
│   ├── testValidateTypes
│   └── testValidateNestedObjects
├── ToolExecutorTest.php
│   ├── testExecuteSuccess
│   ├── testExecuteWithValidation
│   ├── testExecuteWithApproval
│   ├── testExecuteNonExistentTool
│   └── testExecuteMany
└── ToolSchemaBuilderTest.php
    ├── testBuildSimpleSchema
    ├── testBuildWithRequiredFields
    └── testBuildNestedSchema

tests/Integration/Tools/
└── ToolSystemIntegrationTest.php
    ├── testFullToolWorkflow
    └── testToolWithHumanApproval
```

---

### Phase 4: Memory System (Week 6)

**Objective**: Implement conversation memory with different strategies.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `InMemoryStore` | `Memory/` | Simple array-based storage |
| P0 | `ConversationMemory` | `Memory/` | Full conversation history |
| P0 | `SlidingWindowMemory` | `Memory/` | Token-aware window |
| P1 | `SummaryMemory` | `Memory/` | Summarized history |
| P2 | `TokenCounter` | `Memory/` | Token counting utility |

#### Dependencies

```
Phase 2 Components
    │
    ├── MemoryInterface (from Phase 1)
    │       │
    │       └── InMemoryStore
    │               └── Message[]
    │
    ├── ConversationMemory
    │       └── InMemoryStore
    │       └── Message
    │
    ├── SlidingWindowMemory
    │       └── ConversationMemory
    │       └── TokenCounter
    │
    └── TokenCounter
            └── Provider-specific tokenizers (optional)
```

#### Implementation Details

```php
// ConversationMemory.php
class ConversationMemory implements MemoryInterface
{
    private array $messages = [];
    private ?Message $systemMessage = null;

    public function setSystemMessage(Message $message): void;
    public function add(Message $message): void;
    public function getMessages(): array;
    public function getMessagesWithSystem(): array;
    public function clear(): void;
    public function getTokenCount(): int;
    public function getLastN(int $n): array;
}

// SlidingWindowMemory.php
class SlidingWindowMemory implements MemoryInterface
{
    private ConversationMemory $memory;
    private TokenCounter $tokenCounter;
    private int $maxTokens;

    public function add(Message $message): void;
    public function getMessages(): array; // Returns messages within token limit
    public function setMaxTokens(int $tokens): void;
}
```

#### Acceptance Criteria

- [ ] InMemoryStore is thread-safe for single request
- [ ] ConversationMemory preserves message order
- [ ] SlidingWindowMemory respects token limits
- [ ] System message always included in output
- [ ] Token counting is reasonably accurate
- [ ] Memory can be serialized for persistence
- [ ] 90%+ test coverage

#### Required Tests

```
tests/Unit/Memory/
├── InMemoryStoreTest.php
│   ├── testAddMessage
│   ├── testGetMessages
│   ├── testClear
│   └── testSerialization
├── ConversationMemoryTest.php
│   ├── testAddMessage
│   ├── testSetSystemMessage
│   ├── testGetMessagesWithSystem
│   ├── testMessageOrder
│   ├── testGetLastN
│   └── testClear
├── SlidingWindowMemoryTest.php
│   ├── testWithinLimit
│   ├── testExceedsLimit
│   ├── testSystemMessageAlwaysIncluded
│   ├── testOldMessagesDropped
│   └── testSetMaxTokens
└── TokenCounterTest.php
    ├── testCountSimpleText
    ├── testCountWithSpecialCharacters
    └── testEstimateAccuracy
```

---

### Phase 5: Provider Layer (Weeks 7-9)

**Objective**: Implement LLM provider integrations with full feature support.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `AbstractProvider` | `Providers/` | Base provider class |
| P0 | `OpenAIProvider` | `Providers/` | OpenAI GPT integration |
| P0 | `AnthropicProvider` | `Providers/` | Anthropic Claude integration |
| P0 | `GoogleProvider` | `Providers/` | Google Gemini integration |
| P0 | `ProviderFactory` | `Providers/` | Provider instantiation |
| P1 | `ProviderConfig` | `Providers/` | Provider configuration DTO |

#### Dependencies

```
Phase 1-4 Components
    │
    ├── ProviderInterface (from Phase 1)
    │       │
    │       └── AbstractProvider
    │               ├── ProviderConfig
    │               ├── HttpClient (PSR-18)
    │               ├── Message (from Phase 2)
    │               ├── Response (from Phase 2)
    │               └── ProviderException
    │
    ├── OpenAIProvider
    │       └── AbstractProvider
    │       └── Tool definitions (OpenAI format)
    │
    ├── AnthropicProvider
    │       └── AbstractProvider
    │       └── Tool definitions (Anthropic format)
    │
    ├── GoogleProvider
    │       └── AbstractProvider
    │       └── Tool definitions (Google format)
    │
    └── ProviderFactory
            └── All providers
            └── ProviderConfig
```

#### Implementation Details

```php
// AbstractProvider.php
abstract class AbstractProvider implements ProviderInterface
{
    protected ProviderConfig $config;
    protected ClientInterface $httpClient;

    abstract protected function getEndpoint(): string;
    abstract protected function formatRequest(array $messages, array $options): array;
    abstract protected function parseResponse(array $response): Response;

    public function chat(array $messages, array $options = []): Response
    {
        $request = $this->formatRequest($messages, $options);
        $response = $this->sendRequest($request);
        return $this->parseResponse($response);
    }

    protected function sendRequest(array $payload): array;
    protected function handleError(array $response): void;
}

// ProviderFactory.php
class ProviderFactory
{
    public static function create(string $provider, array $config): ProviderInterface
    {
        return match ($provider) {
            'openai' => new OpenAIProvider(new ProviderConfig($config)),
            'anthropic' => new AnthropicProvider(new ProviderConfig($config)),
            'google' => new GoogleProvider(new ProviderConfig($config)),
            default => throw new ProviderException("Unknown provider: $provider"),
        };
    }
}

// ProviderConfig.php
class ProviderConfig
{
    public string $apiKey;
    public string $model;
    public ?string $baseUrl = null;
    public int $timeout = 30;
    public int $maxRetries = 3;
    public array $defaultOptions = [];
}
```

#### Provider-Specific Implementation Notes

**OpenAI Provider:**
- Endpoint: `https://api.openai.com/v1/chat/completions`
- Models: gpt-4, gpt-4-turbo, gpt-3.5-turbo
- Tool format: `functions` array with JSON Schema
- Streaming: SSE with `data:` prefix

**Anthropic Provider:**
- Endpoint: `https://api.anthropic.com/v1/messages`
- Models: claude-3-opus, claude-3-sonnet, claude-3-haiku
- Tool format: `tools` array with input_schema
- Streaming: SSE with event types
- Header: `anthropic-version`, `x-api-key`

**Google Provider:**
- Endpoint: `https://generativelanguage.googleapis.com/v1/models/{model}:generateContent`
- Models: gemini-pro, gemini-pro-vision
- Tool format: `functionDeclarations`
- Auth: API key in query string or OAuth

#### Acceptance Criteria

- [ ] All providers implement ProviderInterface
- [ ] Proper error handling for API errors
- [ ] Rate limit headers parsed and exposed
- [ ] Tool definitions properly formatted per provider
- [ ] Streaming support (basic, to be enhanced in Phase 7)
- [ ] Configurable timeouts and retries
- [ ] API keys never logged
- [ ] 80%+ test coverage with mocked HTTP

#### Required Tests

```
tests/Unit/Providers/
├── AbstractProviderTest.php
│   ├── testSendRequest
│   ├── testHandleError
│   └── testConfigValidation
├── OpenAIProviderTest.php
│   ├── testChat
│   ├── testChatWithTools
│   ├── testFormatRequest
│   ├── testParseResponse
│   ├── testHandleRateLimitError
│   └── testHandleAuthError
├── AnthropicProviderTest.php
│   ├── testChat
│   ├── testChatWithTools
│   ├── testFormatRequest
│   ├── testParseResponse
│   └── testAnthropicVersionHeader
├── GoogleProviderTest.php
│   ├── testChat
│   ├── testChatWithTools
│   ├── testFormatRequest
│   └── testParseResponse
├── ProviderFactoryTest.php
│   ├── testCreateOpenAI
│   ├── testCreateAnthropic
│   ├── testCreateGoogle
│   └── testUnknownProviderThrows
└── ProviderConfigTest.php
    ├── testRequiredFields
    ├── testDefaults
    └── testValidation

tests/Integration/Providers/
├── OpenAIIntegrationTest.php    # Requires API key (skip in CI)
├── AnthropicIntegrationTest.php
└── GoogleIntegrationTest.php
```

---

### Phase 6: Middleware Pipeline (Week 10)

**Objective**: Implement the middleware system for request/response processing.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `Pipeline` | `Middleware/` | Middleware chain executor |
| P0 | `LoggingMiddleware` | `Middleware/` | Request/response logging |
| P0 | `RetryMiddleware` | `Middleware/` | Automatic retry with backoff |
| P0 | `RateLimitMiddleware` | `Middleware/` | Rate limiting |
| P1 | `CacheMiddleware` | `Middleware/` | Response caching |
| P1 | `TimeoutMiddleware` | `Middleware/` | Request timeout |

#### Dependencies

```
Phase 1-5 Components
    │
    ├── MiddlewareInterface (from Phase 1)
    │       │
    │       └── Pipeline
    │               └── MiddlewareInterface[]
    │
    ├── LoggingMiddleware
    │       └── PSR-3 LoggerInterface
    │
    ├── RetryMiddleware
    │       └── RateLimitException
    │       └── ProviderException
    │
    ├── RateLimitMiddleware
    │       └── RateLimitException
    │       └── Cache/Storage for rate tracking
    │
    └── CacheMiddleware
            └── PSR-16 CacheInterface (optional)
```

#### Implementation Details

```php
// Pipeline.php
class Pipeline
{
    private array $middlewares = [];
    private $core;

    public function pipe(MiddlewareInterface $middleware): self;
    public function through(array $middlewares): self;
    public function then(callable $core): self;

    public function process(Request $request): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            fn ($next, $middleware) => fn ($req) => $middleware->process($req, $next),
            $this->core
        );

        return $pipeline($request);
    }
}

// RetryMiddleware.php
class RetryMiddleware implements MiddlewareInterface
{
    private int $maxRetries;
    private int $delayMs;
    private float $multiplier;
    private array $retryableExceptions;

    public function process(Request $request, callable $next): Response
    {
        $attempt = 0;
        while (true) {
            try {
                return $next($request);
            } catch (\Throwable $e) {
                if (!$this->shouldRetry($e, ++$attempt)) {
                    throw $e;
                }
                $this->delay($attempt);
            }
        }
    }
}

// RateLimitMiddleware.php
class RateLimitMiddleware implements MiddlewareInterface
{
    private int $maxRequests;
    private int $windowSeconds;
    private StorageInterface $storage;

    public function process(Request $request, callable $next): Response
    {
        $key = $this->getKey($request);

        if ($this->isRateLimited($key)) {
            throw new RateLimitException('Rate limit exceeded', $this->getRetryAfter($key));
        }

        $this->increment($key);
        return $next($request);
    }
}
```

#### Acceptance Criteria

- [ ] Pipeline executes middlewares in correct order
- [ ] Middlewares can modify request and response
- [ ] RetryMiddleware implements exponential backoff
- [ ] RateLimitMiddleware tracks requests per window
- [ ] LoggingMiddleware sanitizes sensitive data
- [ ] CacheMiddleware respects TTL
- [ ] Middlewares are independently testable
- [ ] 90%+ test coverage

#### Required Tests

```
tests/Unit/Middleware/
├── PipelineTest.php
│   ├── testEmptyPipeline
│   ├── testSingleMiddleware
│   ├── testMultipleMiddlewares
│   ├── testMiddlewareOrder
│   └── testMiddlewareCanModifyRequest
├── LoggingMiddlewareTest.php
│   ├── testLogsRequest
│   ├── testLogsResponse
│   ├── testSanitizesApiKey
│   └── testLogsErrors
├── RetryMiddlewareTest.php
│   ├── testNoRetryOnSuccess
│   ├── testRetryOnFailure
│   ├── testMaxRetriesExceeded
│   ├── testExponentialBackoff
│   └── testNonRetryableExceptions
├── RateLimitMiddlewareTest.php
│   ├── testAllowsWithinLimit
│   ├── testBlocksOverLimit
│   ├── testWindowReset
│   └── testRetryAfterHeader
└── CacheMiddlewareTest.php
    ├── testCacheMiss
    ├── testCacheHit
    ├── testCacheTTL
    └── testCacheKeyGeneration
```

---

### Phase 7: Streaming System (Week 11)

**Objective**: Implement real-time streaming response handling.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `StreamHandler` | `Streaming/` | Manages streaming responses |
| P0 | `ChunkProcessor` | `Streaming/` | Processes incoming chunks |
| P0 | `SSEEmitter` | `Streaming/` | Server-Sent Events output |
| P1 | `StreamBuffer` | `Streaming/` | Buffers partial tokens |
| P1 | `StreamingResponse` | `Streaming/` | Streaming response wrapper |

#### Dependencies

```
Phase 1-6 Components
    │
    ├── StreamInterface (from Phase 1)
    │       │
    │       └── StreamHandler
    │               ├── ChunkProcessor
    │               ├── StreamBuffer
    │               └── Response (accumulator)
    │
    ├── ChunkProcessor
    │       └── Provider-specific parsing
    │       └── Message building
    │
    └── SSEEmitter
            └── StreamHandler
            └── HTTP response headers
```

#### Implementation Details

```php
// StreamHandler.php
class StreamHandler implements StreamInterface
{
    private $stream;
    private ChunkProcessor $processor;
    private array $callbacks = [];
    private ?Response $fullResponse = null;

    public function __construct($stream, string $provider)
    {
        $this->stream = $stream;
        $this->processor = ChunkProcessor::forProvider($provider);
    }

    public function getChunks(): \Generator
    {
        foreach ($this->readStream() as $chunk) {
            $processed = $this->processor->process($chunk);
            foreach ($this->callbacks as $callback) {
                $callback($processed);
            }
            yield $processed;
        }
    }

    public function onChunk(callable $callback): self
    {
        $this->callbacks[] = $callback;
        return $this;
    }

    public function getFullResponse(): Response
    {
        if ($this->fullResponse === null) {
            $this->consumeAll();
        }
        return $this->fullResponse;
    }
}

// SSEEmitter.php
class SSEEmitter
{
    public function emit(StreamHandler $handler): void
    {
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');

        foreach ($handler->getChunks() as $chunk) {
            echo "data: " . json_encode($chunk) . "\n\n";
            ob_flush();
            flush();
        }

        echo "data: [DONE]\n\n";
    }
}
```

#### Provider-Specific Streaming Notes

**OpenAI:**
- Format: `data: {"choices":[{"delta":{"content":"..."}}]}`
- End: `data: [DONE]`

**Anthropic:**
- Format: `event: content_block_delta\ndata: {"delta":{"text":"..."}}`
- Events: `message_start`, `content_block_start`, `content_block_delta`, `message_stop`

**Google:**
- Format: JSON array of candidates
- Streaming via `streamGenerateContent` endpoint

#### Acceptance Criteria

- [ ] StreamHandler properly iterates over chunks
- [ ] ChunkProcessor handles all provider formats
- [ ] SSEEmitter properly formats SSE output
- [ ] Callbacks fire for each chunk
- [ ] Full response can be accumulated
- [ ] Tool calls detected in stream
- [ ] Proper error handling during stream
- [ ] 80%+ test coverage

#### Required Tests

```
tests/Unit/Streaming/
├── StreamHandlerTest.php
│   ├── testGetChunks
│   ├── testOnChunkCallback
│   ├── testGetFullResponse
│   ├── testMultipleCallbacks
│   └── testStreamError
├── ChunkProcessorTest.php
│   ├── testProcessOpenAIChunk
│   ├── testProcessAnthropicChunk
│   ├── testProcessGoogleChunk
│   ├── testPartialToken
│   └── testToolCallInStream
├── SSEEmitterTest.php
│   ├── testEmitFormat
│   ├── testEmitHeaders
│   └── testEmitDone
└── StreamBufferTest.php
    ├── testBufferPartial
    └── testFlushComplete

tests/Integration/Streaming/
└── StreamingIntegrationTest.php
    ├── testOpenAIStreaming
    ├── testAnthropicStreaming
    └── testGoogleStreaming
```

---

### Phase 8: Human-in-the-Loop (Week 12)

**Objective**: Implement human approval workflows for sensitive operations.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `ApprovalHandler` | `HumanLoop/` | Manages approval workflow |
| P0 | `TimeoutHandler` | `HumanLoop/` | Handles approval timeouts |
| P0 | `ApprovalStorage` | `HumanLoop/` | Stores pending approvals |
| P1 | `WebhookNotifier` | `HumanLoop/` | Sends webhook notifications |
| P1 | `ApprovalMiddleware` | `HumanLoop/` | Middleware integration |

#### Dependencies

```
Phase 1-7 Components
    │
    ├── HumanLoopInterface (from Phase 1)
    │       │
    │       └── ApprovalHandler
    │               ├── ApprovalRequest (from Phase 2)
    │               ├── ApprovalStorage
    │               ├── TimeoutHandler
    │               └── HumanApprovalException
    │
    ├── TimeoutHandler
    │       └── TimeoutException
    │
    └── ApprovalMiddleware
            └── ApprovalHandler
            └── ToolExecutor
```

#### Implementation Details

```php
// ApprovalHandler.php
class ApprovalHandler implements HumanLoopInterface
{
    private ApprovalStorage $storage;
    private TimeoutHandler $timeout;
    private array $onApprovalCallbacks = [];
    private array $onRejectionCallbacks = [];

    public function requestApproval(ApprovalRequest $request): string
    {
        $id = $this->generateId();
        $this->storage->store($id, $request);
        $this->timeout->schedule($id, $request->getTimeout());
        return $id;
    }

    public function approve(string $requestId): void
    {
        $request = $this->storage->get($requestId);
        $this->storage->markApproved($requestId);
        $this->fireCallbacks($this->onApprovalCallbacks, $request);
    }

    public function reject(string $requestId, ?string $reason = null): void
    {
        $request = $this->storage->get($requestId);
        $this->storage->markRejected($requestId, $reason);
        $this->fireCallbacks($this->onRejectionCallbacks, $request);
    }

    public function waitForApproval(string $requestId, int $timeout = 300): bool
    {
        // Blocking wait with polling
    }

    public function getPending(): array
    {
        return $this->storage->getPending();
    }
}

// ApprovalRequest.php (extended from Phase 2)
class ApprovalRequest
{
    private string $id;
    private string $type;  // 'tool_execution', 'message_send', etc.
    private ?ToolCall $toolCall;
    private ?Message $context;
    private array $metadata;
    private int $timeout;
    private \DateTimeImmutable $createdAt;

    public function toArray(): array;
    public static function forToolExecution(ToolCall $toolCall): self;
}
```

#### Acceptance Criteria

- [ ] Approval requests properly stored
- [ ] Approve/reject workflows complete
- [ ] Timeout handling works correctly
- [ ] Callbacks fire on approval/rejection
- [ ] Pending approvals retrievable
- [ ] Integration with tool execution
- [ ] 85%+ test coverage

#### Required Tests

```
tests/Unit/HumanLoop/
├── ApprovalHandlerTest.php
│   ├── testRequestApproval
│   ├── testApprove
│   ├── testReject
│   ├── testOnApprovalCallback
│   ├── testOnRejectionCallback
│   ├── testGetPending
│   └── testWaitForApproval
├── TimeoutHandlerTest.php
│   ├── testScheduleTimeout
│   ├── testTimeoutFires
│   └── testCancelTimeout
├── ApprovalStorageTest.php
│   ├── testStore
│   ├── testGet
│   ├── testMarkApproved
│   ├── testMarkRejected
│   └── testGetPending
└── ApprovalMiddlewareTest.php
    ├── testInterceptsToolCall
    ├── testAllowsApprovedCall
    └── testBlocksRejectedCall

tests/Integration/HumanLoop/
└── HumanLoopIntegrationTest.php
    ├── testFullApprovalWorkflow
    ├── testTimeoutWorkflow
    └── testWithToolExecution
```

---

### Phase 9: Agent Core (Weeks 13-14)

**Objective**: Implement the main Agent class and builder, integrating all previous components.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `Agent` | `Core/` | Main agent orchestrator |
| P0 | `AgentBuilder` | `Core/` | Fluent configuration API |
| P0 | `Conversation` | `Core/` | Conversation state manager |
| P1 | `AgentConfig` | `Core/` | Agent configuration DTO |
| P1 | `MultiAgentOrchestrator` | `Core/` | Multi-agent coordination |

#### Dependencies

```
ALL Previous Phases
    │
    ├── Agent
    │       ├── ProviderInterface
    │       ├── ToolRegistry
    │       ├── MemoryInterface
    │       ├── Pipeline (middlewares)
    │       ├── StreamHandler
    │       ├── ApprovalHandler
    │       └── Conversation
    │
    ├── AgentBuilder
    │       └── Agent (builds)
    │       └── AgentConfig
    │
    ├── Conversation
    │       └── MemoryInterface
    │       └── Message[]
    │
    └── MultiAgentOrchestrator
            └── Agent[]
            └── Routing logic
```

#### Implementation Details

```php
// Agent.php
class Agent
{
    private ProviderInterface $provider;
    private ToolRegistry $tools;
    private MemoryInterface $memory;
    private Pipeline $pipeline;
    private ?ApprovalHandler $humanLoop;
    private AgentConfig $config;

    public function chat(string $input): Response
    {
        $message = Message::user($input);
        $this->memory->add($message);

        $response = $this->executeWithPipeline($this->memory->getMessages());

        while ($response->hasToolCalls()) {
            $results = $this->executeTools($response->getToolCalls());
            $response = $this->executeWithPipeline(
                $this->memory->getMessages(),
                $results
            );
        }

        $this->memory->add($response->getMessage());
        return $response;
    }

    public function chatStream(string $input): StreamInterface
    {
        $message = Message::user($input);
        $this->memory->add($message);

        return $this->provider->chatStream(
            $this->memory->getMessages(),
            $this->getOptions()
        );
    }

    public function reset(): void
    {
        $this->memory->clear();
    }

    private function executeTools(array $toolCalls): array;
    private function executeWithPipeline(array $messages, array $toolResults = []): Response;
}

// AgentBuilder.php
class AgentBuilder
{
    private ?ProviderInterface $provider = null;
    private array $tools = [];
    private array $middlewares = [];
    private ?MemoryInterface $memory = null;
    private ?string $systemPrompt = null;
    private array $config = [];

    public static function create(): self;

    public function withProvider(string $provider, array $config): self;
    public function withOpenAI(string $apiKey, string $model = 'gpt-4'): self;
    public function withAnthropic(string $apiKey, string $model = 'claude-3-sonnet'): self;
    public function withGoogle(string $apiKey, string $model = 'gemini-pro'): self;

    public function withTool(ToolInterface $tool): self;
    public function withTools(array $tools): self;

    public function withMiddleware(MiddlewareInterface $middleware): self;
    public function withLogging(LoggerInterface $logger): self;
    public function withRetry(int $maxRetries = 3): self;
    public function withRateLimit(int $requests, int $seconds): self;
    public function withCache(CacheInterface $cache, int $ttl = 3600): self;

    public function withMemory(MemoryInterface $memory): self;
    public function withSlidingWindowMemory(int $maxTokens = 4000): self;

    public function withSystemPrompt(string $prompt): self;

    public function withHumanApproval(HumanLoopInterface $handler): self;

    public function build(): Agent;
}

// Conversation.php
class Conversation
{
    private string $id;
    private MemoryInterface $memory;
    private array $metadata;
    private \DateTimeImmutable $startedAt;

    public function addMessage(Message $message): void;
    public function getHistory(): array;
    public function getMetadata(): array;
    public function setMetadata(string $key, $value): void;
    public function toArray(): array;
}
```

#### Fluent API Example

```php
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withTool(new SearchTool())
    ->withTool(new CalculatorTool())
    ->withLogging($logger)
    ->withRetry(3)
    ->withSlidingWindowMemory(8000)
    ->build();

$response = $agent->chat('What is the capital of France?');
```

#### Acceptance Criteria

- [ ] Agent orchestrates all components correctly
- [ ] AgentBuilder provides intuitive fluent API
- [ ] Tool calling loop works correctly
- [ ] Streaming works end-to-end
- [ ] Memory persists across chat calls
- [ ] Human approval integrates with tool execution
- [ ] Conversation tracking works
- [ ] Error handling is comprehensive
- [ ] 85%+ test coverage

#### Required Tests

```
tests/Unit/Core/
├── AgentTest.php
│   ├── testChat
│   ├── testChatWithTools
│   ├── testChatWithMultipleToolCalls
│   ├── testChatStream
│   ├── testReset
│   ├── testWithMiddleware
│   └── testWithHumanApproval
├── AgentBuilderTest.php
│   ├── testCreateWithOpenAI
│   ├── testCreateWithAnthropic
│   ├── testCreateWithGoogle
│   ├── testWithTools
│   ├── testWithMiddlewares
│   ├── testWithMemory
│   ├── testWithSystemPrompt
│   ├── testBuildValidation
│   └── testFluentChaining
├── ConversationTest.php
│   ├── testAddMessage
│   ├── testGetHistory
│   ├── testMetadata
│   └── testSerialization
└── AgentConfigTest.php
    ├── testDefaults
    └── testValidation

tests/Integration/Core/
├── AgentIntegrationTest.php
│   ├── testFullConversation
│   ├── testToolExecution
│   └── testStreamingConversation
└── MultiAgentTest.php
    ├── testAgentHandoff
    └── testParallelExecution
```

---

### Phase 10: Framework Integrations (Weeks 15-16)

**Objective**: Implement Laravel and Symfony integrations.

#### Components to Implement

| Priority | Component | Location | Description |
|----------|-----------|----------|-------------|
| P0 | `AgentServiceProvider` | `Framework/Laravel/` | Laravel service provider |
| P0 | `Agent` Facade | `Framework/Laravel/Facades/` | Laravel facade |
| P0 | `agent.php` config | `Framework/Laravel/config/` | Laravel config file |
| P0 | `AgentBundle` | `Framework/Symfony/` | Symfony bundle |
| P0 | `AgentExtension` | `Framework/Symfony/DI/` | Symfony DI extension |
| P1 | Artisan commands | `Framework/Laravel/Commands/` | Laravel CLI commands |
| P1 | Console commands | `Framework/Symfony/Command/` | Symfony CLI commands |

#### Dependencies

```
Phase 9 Components
    │
    ├── Laravel Integration
    │       ├── AgentServiceProvider
    │       │       └── Agent
    │       │       └── AgentBuilder
    │       ├── Agent Facade
    │       │       └── AgentServiceProvider
    │       └── Config
    │
    └── Symfony Integration
            ├── AgentBundle
            │       └── AgentExtension
            ├── AgentExtension
            │       └── Agent
            │       └── AgentBuilder
            └── services.yaml
```

#### Implementation Details

```php
// Laravel/AgentServiceProvider.php
class AgentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/agent.php', 'agent');

        $this->app->singleton(Agent::class, function ($app) {
            $config = $app['config']['agent'];

            return AgentBuilder::create()
                ->withProvider($config['default'], $config['providers'][$config['default']])
                ->withSystemPrompt($config['system_prompt'] ?? '')
                ->build();
        });

        $this->app->alias(Agent::class, 'agent');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/config/agent.php' => config_path('agent.php'),
        ], 'agent-config');
    }
}

// Laravel/Facades/Agent.php
class Agent extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'agent';
    }
}

// Laravel/config/agent.php
return [
    'default' => env('AGENT_PROVIDER', 'openai'),

    'providers' => [
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4'),
        ],
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-3-sonnet'),
        ],
        'google' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => env('GOOGLE_MODEL', 'gemini-pro'),
        ],
    ],

    'system_prompt' => env('AGENT_SYSTEM_PROMPT', ''),

    'memory' => [
        'driver' => 'sliding_window',
        'max_tokens' => 4000,
    ],
];

// Symfony/AgentBundle.php
class AgentBundle extends Bundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}

// Symfony/DependencyInjection/AgentExtension.php
class AgentExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');

        $container->setParameter('agent.provider', $config['provider']);
        $container->setParameter('agent.api_key', $config['api_key']);
    }
}
```

#### Acceptance Criteria

- [ ] Laravel service provider registers correctly
- [ ] Facade works as expected
- [ ] Config publishable and customizable
- [ ] Symfony bundle registers correctly
- [ ] DI extension properly configures services
- [ ] Both frameworks support all agent features
- [ ] Documentation for each framework
- [ ] 80%+ test coverage

#### Required Tests

```
tests/Unit/Framework/
├── Laravel/
│   ├── AgentServiceProviderTest.php
│   │   ├── testRegister
│   │   ├── testBoot
│   │   └── testPublishesConfig
│   └── FacadeTest.php
│       └── testFacadeResolves
└── Symfony/
    ├── AgentBundleTest.php
    │   └── testBundleLoads
    └── AgentExtensionTest.php
        ├── testLoad
        └── testConfiguration

tests/Integration/Framework/
├── Laravel/
│   └── LaravelIntegrationTest.php
│       ├── testAgentFromContainer
│       └── testFacadeChat
└── Symfony/
    └── SymfonyIntegrationTest.php
        ├── testAgentFromContainer
        └── testServiceWiring
```

---

## Dependency Matrix

```
Phase 0: Foundation
    │
    ▼
Phase 1: Contracts & Exceptions ──────────────────┐
    │                                              │
    ▼                                              │
Phase 2: Value Objects ◄──────────────────────────┤
    │                                              │
    ├──────────────┬──────────────┬───────────────┤
    ▼              ▼              ▼               │
Phase 3:       Phase 4:       Phase 5:            │
Tool System    Memory         Providers           │
    │              │              │               │
    └──────────────┴──────────────┘               │
                   │                              │
                   ▼                              │
              Phase 6: Middleware ◄───────────────┤
                   │                              │
                   ▼                              │
              Phase 7: Streaming ◄────────────────┤
                   │                              │
                   ▼                              │
              Phase 8: Human Loop ◄───────────────┘
                   │
                   ▼
              Phase 9: Agent Core
                   │
                   ▼
              Phase 10: Framework Integrations
```

---

## Testing Strategy

### Test Pyramid

```
                    ╱╲
                   ╱  ╲
                  ╱ E2E╲          (5%)  - Full workflow tests with real APIs
                 ╱──────╲
                ╱        ╲
               ╱Integration╲      (25%) - Component interaction tests
              ╱────────────╲
             ╱              ╲
            ╱   Unit Tests   ╲    (70%) - Individual component tests
           ╱──────────────────╲
```

### Test Types by Phase

| Phase | Unit Tests | Integration Tests | E2E Tests |
|-------|------------|-------------------|-----------|
| 0 | - | - | - |
| 1 | Interface existence, Exception behavior | - | - |
| 2 | Value object construction, serialization | - | - |
| 3 | Tool validation, execution | Tool system workflow | - |
| 4 | Memory operations | Memory + Messages | - |
| 5 | Request formatting, response parsing | Provider API calls (mocked) | Real API calls |
| 6 | Individual middlewares | Pipeline execution | - |
| 7 | Chunk processing, SSE format | Streaming workflow | Real streaming |
| 8 | Approval logic | Full approval workflow | - |
| 9 | Agent orchestration | Full agent workflow | Real conversations |
| 10 | Service registration | Framework integration | - |

### Test Utilities to Create

```php
// tests/Fixtures/
├── MockProvider.php           // Mock LLM provider for testing
├── MockHttpClient.php         // Mock HTTP client with responses
├── TestTool.php              // Simple tool for testing
├── ResponseFactory.php        // Creates test responses
└── MessageFactory.php         // Creates test messages

// tests/Helpers/
├── AssertionHelpers.php      // Custom PHPUnit assertions
└── StreamHelpers.php         // Helpers for testing streams
```

---

## Milestones and Deliverables

### Milestone 1: Foundation Complete (End of Week 3)
- Project structure established
- All contracts defined
- All exceptions implemented
- Core value objects working
- Basic test infrastructure in place

### Milestone 2: Tool System Complete (End of Week 5)
- Full tool lifecycle working
- Tool validation functional
- Tool execution with error handling
- Tool definitions exportable

### Milestone 3: Provider Integration (End of Week 9)
- All three providers working
- Memory system integrated
- Basic chat functionality complete
- Middleware pipeline functional

### Milestone 4: Advanced Features (End of Week 12)
- Streaming fully functional
- Human-in-the-loop working
- All middleware types implemented

### Milestone 5: Production Ready (End of Week 14)
- Agent class complete
- Builder API finalized
- Comprehensive test coverage
- Documentation complete

### Milestone 6: Framework Integrations (End of Week 16)
- Laravel integration complete
- Symfony integration complete
- Example applications
- Published to Packagist

---

## Risk Mitigation

| Risk | Impact | Mitigation |
|------|--------|------------|
| Provider API changes | High | Abstract provider layer, version lock |
| Streaming complexity | Medium | Extensive testing, fallback to non-streaming |
| Token counting accuracy | Low | Use provider-specific tokenizers when available |
| PHP version compatibility | Medium | Test on PHP 7.4, 8.0, 8.1, 8.2 |
| Framework version compatibility | Medium | Test with multiple Laravel/Symfony versions |

---

## Success Metrics

- **Code Coverage**: Minimum 80% overall, 90% for core components
- **Static Analysis**: PHPStan level 6 minimum
- **Documentation**: Complete API documentation
- **Performance**: < 100ms overhead for non-API operations
- **Compatibility**: PHP 7.4+ and major framework versions

---

## Post-Launch Roadmap

### v1.1
- Additional providers (Cohere, Mistral)
- Redis/database memory backends
- Webhook integrations for human-in-the-loop

### v1.2
- Multi-agent orchestration
- Agent-to-agent communication
- Supervisor patterns

### v2.0
- Async support with Fibers (PHP 8.1+)
- Observability integrations (OpenTelemetry)
- Visual agent builder (separate package)
