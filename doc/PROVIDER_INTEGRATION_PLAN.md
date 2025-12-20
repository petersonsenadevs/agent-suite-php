# Provider Integration Plan: SOLID-Compliant Formatting Components

## 1. Overview

This document outlines the integration plan for incorporating the new SOLID-compliant formatting components into the existing provider implementations. The goal is to replace inline formatting logic with dedicated, single-responsibility components while maintaining full backward compatibility.

## 2. Current Architecture

### 2.1 Existing Providers
- `AbstractProvider` - Base class with common provider logic
- `OpenAIProvider` - OpenAI GPT integration
- `AnthropicProvider` - Anthropic Claude integration
- `GoogleProvider` - Google Gemini integration

### 2.2 New Components

#### Message Formatters (`src/Formatting/Messages/`)
| Class | Purpose |
|-------|---------|
| `AbstractMessageFormatter` | Base class with common message handling |
| `OpenAIMessageFormatter` | Formats messages for OpenAI API |
| `AnthropicMessageFormatter` | Formats messages for Anthropic API |
| `GoogleMessageFormatter` | Formats messages for Google API |

#### Tool Formatters (`src/Formatting/Tools/`)
| Class | Purpose |
|-------|---------|
| `AbstractToolFormatter` | Base class with common tool handling |
| `OpenAIToolFormatter` | Formats tools for OpenAI function calling |
| `AnthropicToolFormatter` | Formats tools for Anthropic tool use |
| `GoogleToolFormatter` | Formats tools for Google function declarations |

#### Response Parsers (`src/Formatting/Response/`)
| Class | Purpose |
|-------|---------|
| `AbstractResponseParser` | Base class with common parsing logic |
| `OpenAIResponseParser` | Parses OpenAI chat completions |
| `AnthropicResponseParser` | Parses Anthropic messages responses |
| `GoogleResponseParser` | Parses Google Gemini responses |

#### Stream Parsers (`src/Streaming/Parsers/`)
| Class | Purpose |
|-------|---------|
| `AbstractStreamParser` | Base class for stream handling |
| `OpenAIStreamParser` | Parses OpenAI SSE streams |
| `AnthropicStreamParser` | Parses Anthropic SSE streams |
| `GoogleStreamParser` | Parses Google SSE streams |

## 3. Integration Strategy

### 3.1 Composition Over Inheritance

The providers will use composition (has-a relationship) with the formatter components rather than inheriting from them. This follows the Dependency Inversion Principle and allows for easier testing and customization.

```
┌─────────────────────┐
│  AbstractProvider   │
│  ├─ messageFormatter│──────► MessageFormatterInterface
│  ├─ toolFormatter   │──────► ToolFormatterInterface
│  ├─ responseParser  │──────► ResponseParserInterface
│  └─ streamParser    │──────► StreamParserInterface
└─────────────────────┘
```

### 3.2 Backward Compatibility Strategy

1. **Preserve public method signatures** - No changes to public APIs
2. **Deprecate internal methods** - Mark old methods as `@deprecated` but keep them
3. **Delegate to components** - Old methods internally call new components
4. **Allow component override** - Support custom formatters via constructor/setters

## 4. Step-by-Step Integration

### Step 1: Modify AbstractProvider

Add component properties and initialization methods:

```php
abstract class AbstractProvider implements ProviderInterface
{
    // Existing properties...

    /** @var MessageFormatterInterface|null Message formatter component */
    protected ?MessageFormatterInterface $messageFormatter = null;

    /** @var ToolFormatterInterface|null Tool formatter component */
    protected ?ToolFormatterInterface $toolFormatter = null;

    /** @var ResponseParserInterface|null Response parser component */
    protected ?ResponseParserInterface $responseParser = null;

    // New initialization method
    protected function initializeComponents(): void
    {
        $components = ProviderComponentFactory::createAll($this->getName());
        $this->messageFormatter = $components['messageFormatter'];
        $this->toolFormatter = $components['toolFormatter'];
        $this->responseParser = $components['responseParser'];
    }

    // Setter methods for custom components
    public function setMessageFormatter(MessageFormatterInterface $formatter): self
    {
        $this->messageFormatter = $formatter;
        return $this;
    }

    // ... other setters
}
```

### Step 2: Method Delegation Map

| Provider Method | Delegate To | Component |
|-----------------|-------------|-----------|
| `formatMessagesForOpenAI()` | `formatMessages()` | MessageFormatter |
| `formatMessagesForAnthropic()` | `formatMessages()` | MessageFormatter |
| `formatMessage()` (Google) | `formatMessage()` | MessageFormatter |
| `mapRole()` | `mapRole()` | MessageFormatter |
| `formatTools()` | `formatTools()` | ToolFormatter |
| `formatToolChoice()` | `formatToolChoice()` | ToolFormatter |
| `formatToolConfig()` | `formatToolChoice()` | ToolFormatter |
| `parseResponse()` | `parseResponse()` | ResponseParser |
| `parseToolCall()` | `parseToolCall()` | ToolFormatter |
| `mapFinishReason()` | `mapFinishReason()` | ResponseParser |

### Step 3: Modify OpenAIProvider

```php
class OpenAIProvider extends AbstractProvider
{
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);
        $this->initializeComponents();
    }

    protected function formatRequest(array $messages, array $options): array
    {
        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->messageFormatter->formatMessages($messages),
        ];

        // ... rest of options handling

        if (!empty($this->tools) || !empty($options['tools'])) {
            $tools = $options['tools'] ?? $this->tools;
            $payload['tools'] = $this->toolFormatter->formatTools($tools);

            if (isset($options['tool_choice'])) {
                $payload['tool_choice'] = $this->toolFormatter->formatToolChoice($options['tool_choice']);
            }
        }

        return $payload;
    }

    protected function parseResponse(array $response): Response
    {
        return $this->responseParser->parseResponse($response, $this->config->getModel());
    }

    // Deprecated methods kept for backward compatibility
    /**
     * @deprecated Use MessageFormatter::formatMessages() instead
     */
    protected function formatMessagesForOpenAI(array $messages): array
    {
        return $this->messageFormatter->formatMessages($messages);
    }
}
```

### Step 4: Modify AnthropicProvider

Similar changes with Anthropic-specific handling:

```php
class AnthropicProvider extends AbstractProvider
{
    protected function formatRequest(array $messages, array $options): array
    {
        // Use message formatter for system message extraction
        $extracted = $this->messageFormatter->extractSystemMessage($messages);

        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $this->messageFormatter->formatMessages($extracted['messages']),
            'max_tokens' => $options['max_tokens'] ?? 4096,
        ];

        if ($extracted['system'] !== null) {
            $payload['system'] = $extracted['system'];
        }

        // ... rest of implementation
    }
}
```

### Step 5: Modify GoogleProvider

Google-specific considerations:

```php
class GoogleProvider extends AbstractProvider
{
    public function __construct(ProviderConfig $config, ?ClientInterface $httpClient = null)
    {
        parent::__construct($config, $httpClient);

        // Configure message formatter for system instruction support
        $supportsSystemInstruction = $this->supportsSystemInstruction();
        $this->messageFormatter = ProviderComponentFactory::createMessageFormatter(
            'google',
            ['supportsSystemInstruction' => $supportsSystemInstruction]
        );

        $this->toolFormatter = ProviderComponentFactory::createToolFormatter('google');
        $this->responseParser = ProviderComponentFactory::createResponseParser('google');
    }
}
```

## 5. Testing Strategy

### 5.1 Existing Tests
All 1369 existing tests must continue to pass. The integration should be transparent to external code.

### 5.2 New Integration Tests
Add tests to verify component integration:

```php
class ProviderIntegrationTest extends TestCase
{
    public function testOpenAIProviderUsesMessageFormatter(): void
    {
        $provider = OpenAIProvider::create('sk-test', 'gpt-4');
        // Verify formatter is properly initialized
        $this->assertNotNull($provider->getMessageFormatter());
    }

    public function testCustomFormatterCanBeInjected(): void
    {
        $customFormatter = new CustomMessageFormatter();
        $provider = OpenAIProvider::create('sk-test', 'gpt-4');
        $provider->setMessageFormatter($customFormatter);
        // Verify custom formatter is used
    }
}
```

## 6. Risk Assessment

| Risk | Mitigation |
|------|------------|
| Breaking existing tests | Keep deprecated methods, run tests after each change |
| Component initialization order | Initialize in constructor before any method calls |
| Performance overhead | Components are lightweight, cache in factory |
| Type compatibility | Use interface types for flexibility |

## 7. Rollout Plan

1. **Phase 1: AbstractProvider** - Add properties and initialization methods
2. **Phase 2: OpenAIProvider** - Integrate components, verify tests
3. **Phase 3: AnthropicProvider** - Integrate components, verify tests
4. **Phase 4: GoogleProvider** - Integrate components, verify tests
5. **Phase 5: Examples** - Update examples, add custom formatter example
6. **Phase 6: Final Testing** - Run full test suite, verify coverage

## 8. Code Changes Summary

### Files to Modify
- `src/Providers/AbstractProvider.php`
- `src/Providers/OpenAIProvider.php`
- `src/Providers/AnthropicProvider.php`
- `src/Providers/GoogleProvider.php`

### Files to Create
- `examples/legacy/formatting/custom-formatter.php`

### Unchanged Files
- All files in `src/Formatting/` (already complete)
- All files in `src/Contracts/Formatting/` (already complete)
- All existing tests (should pass without modification)

## 9. Acceptance Criteria

- [ ] All 1369 existing tests pass
- [ ] Components are properly initialized in all providers
- [ ] Custom formatters can be injected
- [ ] Deprecated methods remain functional
- [ ] New example demonstrates custom formatter usage
- [ ] No changes to public API signatures
