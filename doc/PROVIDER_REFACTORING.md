# Provider Refactoring Plan - SOLID Separation of Concerns

## Executive Summary

This document outlines a comprehensive refactoring plan to separate provider-specific implementations in the AgentPHP SDK following SOLID principles, with a primary focus on the Single Responsibility Principle (SRP).

**Author**: AI Architect
**Date**: 2025-12-20
**Status**: Proposed

---

## 1. Problem Analysis

### 1.1 Current State

Each provider class (`OpenAIProvider`, `AnthropicProvider`, `GoogleProvider`) currently handles multiple responsibilities:

| Responsibility | OpenAI | Anthropic | Google |
|----------------|--------|-----------|--------|
| **Message Formatting** | `formatMessagesForOpenAI()` | `formatMessagesForAnthropic()`, `mapRole()`, `formatContent()` | `formatMessage()`, `mapRole()` |
| **Tool Definitions** | `formatTools()` | `formatTools()`, `formatToolChoice()` | `formatTools()`, `formatToolConfig()` |
| **Tool Call Parsing** | `parseToolCall()`, `ToolCall::fromOpenAIFormat()` | `parseToolCall()`, `ToolCall::fromAnthropicFormat()` | `parseToolCall()` |
| **Response Parsing** | `parseResponse()`, `mapFinishReason()` | `parseResponse()`, `mapFinishReason()` | `parseResponse()`, `mapFinishReason()` |
| **HTTP Communication** | Via `AbstractProvider` | Via `AbstractProvider` | Via `AbstractProvider` |
| **Stream Handling** | Via `StreamHandler` (switch statement) | Via `StreamHandler` (switch statement) | Via `StreamHandler` (switch statement) |

### 1.2 Current SOLID Violations

#### Single Responsibility Principle (SRP) Violations

1. **Provider Classes**: Handle HTTP, formatting, parsing, and configuration
2. **ToolCall Class**: Contains provider-specific conversion methods (`toOpenAIFormat`, `toAnthropicFormat`)
3. **AbstractTool Class**: Contains provider-specific conversion methods
4. **StreamHandler Class**: Contains large switch statement with provider-specific parsing logic

#### Open/Closed Principle (OCP) Violations

1. Adding a new provider requires modifying `StreamHandler` to add new parsing method
2. Adding a new provider requires modifying `ProviderFactory`

#### Dependency Inversion Principle (DIP) Violations

1. High-level modules (Agent, Providers) depend on concrete implementations rather than abstractions

### 1.3 Provider Format Differences

**Message Roles:**
```
| Role      | OpenAI      | Anthropic   | Google  |
|-----------|-------------|-------------|---------|
| User      | "user"      | "user"      | "user"  |
| Assistant | "assistant" | "assistant" | "model" |
| System    | "system"    | (top-level) | systemInstruction |
| Tool      | "tool"      | "user" + content block | "user" + functionResponse |
```

**Tool Call Formats:**
```php
// OpenAI
["tool_calls" => [["id" => "...", "function" => ["name" => "...", "arguments" => "{...}"]]]]

// Anthropic
["content" => [["type" => "tool_use", "id" => "...", "name" => "...", "input" => [...]]]]

// Google
["parts" => [["functionCall" => ["name" => "...", "args" => [...]]]]]
```

**Tool Definition Formats:**
```php
// OpenAI
["type" => "function", "function" => ["name" => "...", "description" => "...", "parameters" => {...}]]

// Anthropic
["name" => "...", "description" => "...", "input_schema" => {...}]

// Google
["name" => "...", "description" => "...", "parameters" => {...}]
```

---

## 2. Proposed Architecture

### 2.1 New Directory Structure

```
src/
├── Contracts/
│   ├── Formatting/
│   │   ├── MessageFormatterInterface.php
│   │   ├── ToolFormatterInterface.php
│   │   └── ResponseParserInterface.php
│   ├── Streaming/
│   │   └── StreamParserInterface.php
│   └── ... (existing)
│
├── Formatting/
│   ├── Messages/
│   │   ├── AbstractMessageFormatter.php
│   │   ├── OpenAIMessageFormatter.php
│   │   ├── AnthropicMessageFormatter.php
│   │   └── GoogleMessageFormatter.php
│   ├── Tools/
│   │   ├── AbstractToolFormatter.php
│   │   ├── OpenAIToolFormatter.php
│   │   ├── AnthropicToolFormatter.php
│   │   └── GoogleToolFormatter.php
│   └── Response/
│       ├── AbstractResponseParser.php
│       ├── OpenAIResponseParser.php
│       ├── AnthropicResponseParser.php
│       └── GoogleResponseParser.php
│
├── Streaming/
│   ├── Parsers/
│   │   ├── AbstractStreamParser.php
│   │   ├── OpenAIStreamParser.php
│   │   ├── AnthropicStreamParser.php
│   │   └── GoogleStreamParser.php
│   └── ... (existing)
│
└── Providers/
    ├── AbstractProvider.php (simplified)
    ├── OpenAIProvider.php (simplified)
    ├── AnthropicProvider.php (simplified)
    ├── GoogleProvider.php (simplified)
    └── ProviderComponentFactory.php (new)
```

### 2.2 Component Diagram

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                              Provider Layer                                  │
│  ┌────────────────────────────────────────────────────────────────────────┐ │
│  │                        AbstractProvider                                 │ │
│  │  - HTTP client management                                               │ │
│  │  - Request/Response orchestration                                       │ │
│  │  - Uses components via composition                                      │ │
│  └────────────────────────────────────────────────────────────────────────┘ │
│         │                     │                     │                        │
│         ▼                     ▼                     ▼                        │
│  ┌────────────┐       ┌─────────────┐       ┌──────────────┐                │
│  │  Message   │       │    Tool     │       │   Response   │                │
│  │ Formatter  │       │  Formatter  │       │    Parser    │                │
│  └────────────┘       └─────────────┘       └──────────────┘                │
└─────────────────────────────────────────────────────────────────────────────┘
                                │
                                ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                             Streaming Layer                                  │
│  ┌────────────────────────────────────────────────────────────────────────┐ │
│  │                         StreamHandler                                   │ │
│  │  - Stream orchestration                                                 │ │
│  │  - Buffer management                                                    │ │
│  │  - Uses StreamParser via composition                                    │ │
│  └────────────────────────────────────────────────────────────────────────┘ │
│                                │                                             │
│                                ▼                                             │
│                    ┌────────────────────┐                                   │
│                    │   Stream Parser    │                                   │
│                    │  (per provider)    │                                   │
│                    └────────────────────┘                                   │
└─────────────────────────────────────────────────────────────────────────────┘
```

### 2.3 Class Relationships

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                           Composition Pattern                                │
└─────────────────────────────────────────────────────────────────────────────┘

     ┌─────────────────┐
     │  OpenAIProvider │
     └────────┬────────┘
              │ uses (composition)
              │
     ┌────────▼─────────────────────────────────────────────────────────┐
     │                                                                   │
     │  ┌─────────────────────┐  ┌──────────────────┐  ┌─────────────┐ │
     │  │OpenAIMessageFormatter│  │OpenAIToolFormatter│  │OpenAI       │ │
     │  │                     │  │                  │  │ResponseParser│ │
     │  └─────────────────────┘  └──────────────────┘  └─────────────┘ │
     │                                                                   │
     └───────────────────────────────────────────────────────────────────┘

     ┌───────────────────┐
     │  AnthropicProvider│
     └────────┬──────────┘
              │ uses (composition)
              │
     ┌────────▼─────────────────────────────────────────────────────────┐
     │                                                                   │
     │  ┌───────────────────────┐  ┌────────────────────┐  ┌──────────┐│
     │  │AnthropicMessageFormatter│  │AnthropicToolFormatter│  │Anthropic ││
     │  │                       │  │                    │  │Response  ││
     │  └───────────────────────┘  └────────────────────┘  │Parser    ││
     │                                                      └──────────┘│
     └───────────────────────────────────────────────────────────────────┘
```

---

## 3. Interface Definitions

### 3.1 MessageFormatterInterface

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Core\Message;

/**
 * Interface for provider-specific message formatting.
 *
 * Implementations handle the conversion between AgentPHP's internal
 * message format and the provider's expected API format.
 */
interface MessageFormatterInterface
{
    /**
     * Gets the provider name this formatter is for.
     *
     * @return string Provider identifier (e.g., 'openai', 'anthropic', 'google')
     */
    public function getProviderName(): string;

    /**
     * Formats an array of messages for the provider API.
     *
     * @param array<Message|array> $messages Messages to format
     * @param array $options Optional formatting options
     *
     * @return array The formatted messages in provider-specific format
     */
    public function formatMessages(array $messages, array $options = []): array;

    /**
     * Formats a single message for the provider API.
     *
     * @param Message|array $message The message to format
     *
     * @return array The formatted message
     */
    public function formatMessage(Message|array $message): array;

    /**
     * Extracts the system message if provider handles it separately.
     *
     * Some providers (Anthropic, Google) handle system messages at a
     * different level than regular messages.
     *
     * @param array<Message|array> $messages All messages
     *
     * @return array{system: string|null, messages: array} Separated system and conversation messages
     */
    public function extractSystemMessage(array $messages): array;

    /**
     * Maps an internal role to the provider's role format.
     *
     * @param string $role Internal role (user, assistant, system, tool)
     *
     * @return string Provider-specific role
     */
    public function mapRole(string $role): string;

    /**
     * Formats tool result messages.
     *
     * @param string $toolCallId The ID of the tool call
     * @param string $toolName The name of the tool
     * @param mixed $result The tool execution result
     *
     * @return array The formatted tool result message
     */
    public function formatToolResultMessage(string $toolCallId, string $toolName, mixed $result): array;
}
```

### 3.2 ToolFormatterInterface

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

/**
 * Interface for provider-specific tool formatting.
 *
 * Implementations handle the conversion between AgentPHP's tool
 * definitions and the provider's expected format.
 */
interface ToolFormatterInterface
{
    /**
     * Gets the provider name this formatter is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Formats an array of tools for the provider API.
     *
     * @param array<ToolInterface|array> $tools Tools to format
     *
     * @return array Provider-specific tool definitions
     */
    public function formatTools(array $tools): array;

    /**
     * Formats a single tool for the provider API.
     *
     * @param ToolInterface|array $tool The tool to format
     *
     * @return array Provider-specific tool definition
     */
    public function formatTool(ToolInterface|array $tool): array;

    /**
     * Formats a tool choice option for the provider.
     *
     * @param string|array $toolChoice The tool choice ('auto', 'none', specific tool name, or array)
     *
     * @return mixed Provider-specific tool choice format
     */
    public function formatToolChoice(string|array $toolChoice): mixed;

    /**
     * Parses a tool call from provider response data.
     *
     * @param array $data Raw tool call data from provider
     *
     * @return ToolCall Parsed tool call object
     */
    public function parseToolCall(array $data): ToolCall;

    /**
     * Parses multiple tool calls from provider response.
     *
     * @param array $data Raw response data containing tool calls
     *
     * @return array<ToolCall> Array of parsed tool calls
     */
    public function parseToolCalls(array $data): array;

    /**
     * Formats a ToolCall for including in a request message.
     *
     * @param ToolCall $toolCall The tool call to format
     *
     * @return array Provider-specific tool call format
     */
    public function formatToolCallForMessage(ToolCall $toolCall): array;
}
```

### 3.3 ResponseParserInterface

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Formatting;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;

/**
 * Interface for provider-specific response parsing.
 *
 * Implementations handle the conversion from provider API responses
 * to AgentPHP's internal Response objects.
 */
interface ResponseParserInterface
{
    /**
     * Gets the provider name this parser is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Parses a complete API response into a Response object.
     *
     * @param array $data Raw response data from provider
     *
     * @return Response Parsed response object
     */
    public function parseResponse(array $data): Response;

    /**
     * Parses the message content from response data.
     *
     * @param array $data Raw response data
     *
     * @return Message Parsed message
     */
    public function parseMessage(array $data): Message;

    /**
     * Parses usage statistics from response data.
     *
     * @param array $data Raw response data
     *
     * @return Usage|null Parsed usage or null if not available
     */
    public function parseUsage(array $data): ?Usage;

    /**
     * Parses metadata from response data.
     *
     * @param array $data Raw response data
     *
     * @return Metadata Parsed metadata
     */
    public function parseMetadata(array $data): Metadata;

    /**
     * Maps provider-specific finish reason to standard format.
     *
     * @param string $reason Provider's finish reason
     *
     * @return string Standard finish reason constant
     */
    public function mapFinishReason(string $reason): string;

    /**
     * Extracts error information from a failed response.
     *
     * @param array $data Raw response data
     *
     * @return array{message: string, code: string|null, details: array}
     */
    public function parseError(array $data): array;
}
```

### 3.4 StreamParserInterface

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Contracts\Streaming;

use AgentPHP\Core\StreamChunk;

/**
 * Interface for provider-specific stream parsing.
 *
 * Implementations handle the conversion of SSE events from
 * provider streaming APIs to StreamChunk objects.
 */
interface StreamParserInterface
{
    /**
     * Gets the provider name this parser is for.
     *
     * @return string Provider identifier
     */
    public function getProviderName(): string;

    /**
     * Parses an SSE event into a StreamChunk.
     *
     * @param array $event Parsed SSE event with 'event' and 'data' keys
     *
     * @return StreamChunk|null Parsed chunk or null if event should be ignored
     */
    public function parseEvent(array $event): ?StreamChunk;

    /**
     * Checks if the event indicates end of stream.
     *
     * @param array $event Parsed SSE event
     *
     * @return bool True if this is the final event
     */
    public function isEndOfStream(array $event): bool;

    /**
     * Gets the data field name used in done signals.
     *
     * @return string The done signal (e.g., '[DONE]' for OpenAI)
     */
    public function getDoneSignal(): string;

    /**
     * Parses tool call delta from streaming data.
     *
     * @param array $data Tool call delta data
     * @param int $index Content block index
     *
     * @return StreamChunk|null Tool call chunk or null
     */
    public function parseToolCallDelta(array $data, int $index = 0): ?StreamChunk;
}
```

---

## 4. Implementation Details

### 4.1 Abstract Base Classes

#### AbstractMessageFormatter

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Core\Message;

abstract class AbstractMessageFormatter implements MessageFormatterInterface
{
    /**
     * Normalizes a message to array format.
     *
     * @param Message|array $message
     *
     * @return array
     */
    protected function normalizeMessage(Message|array $message): array
    {
        if ($message instanceof Message) {
            return $message->toArray();
        }

        return $message;
    }

    /**
     * {@inheritdoc}
     */
    public function formatMessages(array $messages, array $options = []): array
    {
        return array_map(
            fn ($message) => $this->formatMessage($message),
            $messages
        );
    }

    /**
     * {@inheritdoc}
     */
    public function extractSystemMessage(array $messages): array
    {
        $systemMessage = null;
        $conversationMessages = [];

        foreach ($messages as $message) {
            $normalized = $this->normalizeMessage($message);

            if ($normalized['role'] === 'system') {
                $systemMessage = $normalized['content'];
            } else {
                $conversationMessages[] = $message;
            }
        }

        return [
            'system' => $systemMessage,
            'messages' => $conversationMessages,
        ];
    }
}
```

#### AbstractToolFormatter

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\ToolInterface;
use stdClass;

abstract class AbstractToolFormatter implements ToolFormatterInterface
{
    /**
     * Gets the default empty parameters schema.
     *
     * @return array
     */
    protected function getEmptyParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => new stdClass(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function formatTools(array $tools): array
    {
        return array_map(
            fn ($tool) => $this->formatTool($tool),
            $tools
        );
    }

    /**
     * Extracts tool definition from various input formats.
     *
     * @param ToolInterface|array $tool
     *
     * @return array{name: string, description: string, parameters: array}
     */
    protected function extractToolDefinition(ToolInterface|array $tool): array
    {
        if ($tool instanceof ToolInterface) {
            return [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'parameters' => $tool->getParameters() ?: $this->getEmptyParameters(),
            ];
        }

        return [
            'name' => $tool['name'] ?? '',
            'description' => $tool['description'] ?? '',
            'parameters' => $tool['parameters'] ?? $this->getEmptyParameters(),
        ];
    }
}
```

### 4.2 OpenAI Implementations

#### OpenAIMessageFormatter

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;

class OpenAIMessageFormatter extends AbstractMessageFormatter
{
    public function getProviderName(): string
    {
        return 'openai';
    }

    public function formatMessage(Message|array $message): array
    {
        $normalized = $this->normalizeMessage($message);

        $formatted = [
            'role' => $this->mapRole($normalized['role']),
        ];

        if (isset($normalized['content'])) {
            $formatted['content'] = $normalized['content'];
        }

        // Handle tool call ID for tool responses
        if ($normalized['role'] === 'tool' && isset($normalized['tool_call_id'])) {
            $formatted['tool_call_id'] = $normalized['tool_call_id'];
        }

        if (isset($normalized['name'])) {
            $formatted['name'] = $normalized['name'];
        }

        // Handle tool calls in assistant messages
        if (isset($normalized['tool_calls'])) {
            $formatted['tool_calls'] = array_map(function ($tc) {
                if ($tc instanceof ToolCall) {
                    return $tc->toOpenAIFormat();
                }
                return $tc;
            }, $normalized['tool_calls']);
        }

        return $formatted;
    }

    public function mapRole(string $role): string
    {
        // OpenAI uses roles directly
        return $role;
    }

    public function formatToolResultMessage(
        string $toolCallId,
        string $toolName,
        mixed $result
    ): array {
        return [
            'role' => 'tool',
            'tool_call_id' => $toolCallId,
            'name' => $toolName,
            'content' => is_string($result) ? $result : json_encode($result),
        ];
    }
}
```

#### OpenAIToolFormatter

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\ToolCall;

class OpenAIToolFormatter extends AbstractToolFormatter
{
    public function getProviderName(): string
    {
        return 'openai';
    }

    public function formatTool(ToolInterface|array $tool): array
    {
        // If already in correct format
        if (is_array($tool) && isset($tool['type']) && $tool['type'] === 'function') {
            return $tool;
        }

        $definition = $this->extractToolDefinition($tool);

        return [
            'type' => 'function',
            'function' => [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'parameters' => $definition['parameters'],
            ],
        ];
    }

    public function formatToolChoice(string|array $toolChoice): mixed
    {
        if (is_array($toolChoice)) {
            return $toolChoice;
        }

        // OpenAI accepts 'auto', 'none', 'required', or specific function
        if (in_array($toolChoice, ['auto', 'none', 'required'], true)) {
            return $toolChoice;
        }

        // Specific function
        return [
            'type' => 'function',
            'function' => ['name' => $toolChoice],
        ];
    }

    public function parseToolCall(array $data): ToolCall
    {
        return ToolCall::fromOpenAIFormat($data);
    }

    public function parseToolCalls(array $data): array
    {
        $toolCalls = [];

        $messageData = $data['choices'][0]['message'] ?? $data;

        if (isset($messageData['tool_calls'])) {
            foreach ($messageData['tool_calls'] as $tc) {
                $toolCalls[] = $this->parseToolCall($tc);
            }
        }

        return $toolCalls;
    }

    public function formatToolCallForMessage(ToolCall $toolCall): array
    {
        return $toolCall->toOpenAIFormat();
    }
}
```

#### OpenAIResponseParser

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Formatting\Response;

use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Formatting\Tools\OpenAIToolFormatter;

class OpenAIResponseParser implements ResponseParserInterface
{
    private OpenAIToolFormatter $toolFormatter;

    public function __construct(?OpenAIToolFormatter $toolFormatter = null)
    {
        $this->toolFormatter = $toolFormatter ?? new OpenAIToolFormatter();
    }

    public function getProviderName(): string
    {
        return 'openai';
    }

    public function parseResponse(array $data): Response
    {
        $choice = $data['choices'][0] ?? [];

        $message = $this->parseMessage($data);
        $usage = $this->parseUsage($data);
        $toolCalls = $this->toolFormatter->parseToolCalls($data);
        $finishReason = $this->mapFinishReason($choice['finish_reason'] ?? 'stop');
        $metadata = $this->parseMetadata($data);

        return new Response(
            $message,
            $usage,
            $toolCalls,
            $finishReason,
            $data['model'] ?? null,
            $metadata
        );
    }

    public function parseMessage(array $data): Message
    {
        $choice = $data['choices'][0] ?? [];
        $messageData = $choice['message'] ?? [];

        return Message::assistant($messageData['content'] ?? '');
    }

    public function parseUsage(array $data): ?Usage
    {
        if (!isset($data['usage'])) {
            return null;
        }

        return new Usage(
            $data['usage']['prompt_tokens'] ?? 0,
            $data['usage']['completion_tokens'] ?? 0,
            $data['usage']['prompt_tokens_details']['cached_tokens'] ?? null
        );
    }

    public function parseMetadata(array $data): Metadata
    {
        return Metadata::fromArray([
            'id' => $data['id'] ?? null,
            'created' => $data['created'] ?? null,
            'system_fingerprint' => $data['system_fingerprint'] ?? null,
        ]);
    }

    public function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'tool_calls', 'function_call' => Response::FINISH_TOOL_CALLS,
            'length' => Response::FINISH_LENGTH,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }

    public function parseError(array $data): array
    {
        $error = $data['error'] ?? [];

        return [
            'message' => $error['message'] ?? 'Unknown error',
            'code' => $error['code'] ?? null,
            'details' => $error,
        ];
    }
}
```

#### OpenAIStreamParser

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Streaming\Parsers;

use AgentPHP\Contracts\Streaming\StreamParserInterface;
use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\Usage;

class OpenAIStreamParser implements StreamParserInterface
{
    public function getProviderName(): string
    {
        return 'openai';
    }

    public function parseEvent(array $event): ?StreamChunk
    {
        $data = $event['data'] ?? null;

        if ($data === null || $data === '') {
            return null;
        }

        if ($this->isEndOfStream($event)) {
            return StreamChunk::done();
        }

        $parsed = json_decode($data, true);

        if ($parsed === null) {
            return null;
        }

        if (isset($parsed['error'])) {
            return StreamChunk::error(
                $parsed['error']['message'] ?? 'Unknown error',
                ['error' => $parsed['error']]
            );
        }

        return $this->parseStreamData($parsed);
    }

    public function isEndOfStream(array $event): bool
    {
        return ($event['data'] ?? '') === $this->getDoneSignal();
    }

    public function getDoneSignal(): string
    {
        return '[DONE]';
    }

    public function parseToolCallDelta(array $data, int $index = 0): ?StreamChunk
    {
        return StreamChunk::toolCallDelta([
            'index' => $data['index'] ?? 0,
            'id' => $data['id'] ?? '',
            'function' => $data['function'] ?? [],
        ], $index);
    }

    private function parseStreamData(array $parsed): ?StreamChunk
    {
        $choices = $parsed['choices'] ?? [];

        if (empty($choices)) {
            if (isset($parsed['model'])) {
                return StreamChunk::messageStart($parsed['model']);
            }
            return null;
        }

        $choice = $choices[0];
        $delta = $choice['delta'] ?? [];
        $index = $choice['index'] ?? 0;
        $finishReason = $choice['finish_reason'] ?? null;

        // Handle tool calls
        if (isset($delta['tool_calls'])) {
            foreach ($delta['tool_calls'] as $toolCallDelta) {
                return $this->parseToolCallDelta($toolCallDelta, $index);
            }
        }

        $content = $delta['content'] ?? '';

        // Get usage if available
        $usage = null;
        if (isset($parsed['usage'])) {
            $usage = new Usage(
                $parsed['usage']['prompt_tokens'] ?? 0,
                $parsed['usage']['completion_tokens'] ?? 0
            );
        }

        if ($finishReason !== null) {
            return new StreamChunk(
                StreamChunk::TYPE_MESSAGE_STOP,
                $content,
                $index,
                $this->mapFinishReason($finishReason),
                null,
                [],
                $parsed['model'] ?? null,
                $usage
            );
        }

        if ($content !== '') {
            return StreamChunk::content($content, $index);
        }

        if (isset($delta['role'])) {
            return StreamChunk::messageStart($parsed['model'] ?? null);
        }

        return null;
    }

    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => Response::FINISH_STOP,
            'tool_calls', 'function_call' => Response::FINISH_TOOL_CALLS,
            'length' => Response::FINISH_LENGTH,
            'content_filter' => Response::FINISH_CONTENT_FILTER,
            default => Response::FINISH_STOP,
        };
    }
}
```

### 4.3 Anthropic and Google Implementations

Similar implementations would be created for Anthropic and Google following the same patterns:

- `AnthropicMessageFormatter` - Handles system message extraction, tool result blocks
- `AnthropicToolFormatter` - Handles input_schema format, tool_use blocks
- `AnthropicResponseParser` - Handles content blocks parsing
- `AnthropicStreamParser` - Handles event-based streaming

- `GoogleMessageFormatter` - Handles parts format, systemInstruction
- `GoogleToolFormatter` - Handles functionDeclarations format
- `GoogleResponseParser` - Handles candidates/parts format
- `GoogleStreamParser` - Handles Google's streaming format

---

## 5. Provider Component Factory

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\Streaming\StreamParserInterface;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Formatting\Messages\AnthropicMessageFormatter;
use AgentPHP\Formatting\Messages\GoogleMessageFormatter;
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;
use AgentPHP\Formatting\Response\AnthropicResponseParser;
use AgentPHP\Formatting\Response\GoogleResponseParser;
use AgentPHP\Formatting\Response\OpenAIResponseParser;
use AgentPHP\Formatting\Tools\AnthropicToolFormatter;
use AgentPHP\Formatting\Tools\GoogleToolFormatter;
use AgentPHP\Formatting\Tools\OpenAIToolFormatter;
use AgentPHP\Streaming\Parsers\AnthropicStreamParser;
use AgentPHP\Streaming\Parsers\GoogleStreamParser;
use AgentPHP\Streaming\Parsers\OpenAIStreamParser;

/**
 * Factory for creating provider-specific components.
 *
 * This factory encapsulates the creation of formatting and parsing
 * components for each supported provider.
 */
class ProviderComponentFactory
{
    /**
     * Creates a message formatter for the given provider.
     *
     * @param string $provider Provider name
     *
     * @throws ProviderException If provider is unknown
     */
    public static function createMessageFormatter(string $provider): MessageFormatterInterface
    {
        return match (strtolower($provider)) {
            'openai' => new OpenAIMessageFormatter(),
            'anthropic' => new AnthropicMessageFormatter(),
            'google', 'gemini' => new GoogleMessageFormatter(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };
    }

    /**
     * Creates a tool formatter for the given provider.
     *
     * @param string $provider Provider name
     *
     * @throws ProviderException If provider is unknown
     */
    public static function createToolFormatter(string $provider): ToolFormatterInterface
    {
        return match (strtolower($provider)) {
            'openai' => new OpenAIToolFormatter(),
            'anthropic' => new AnthropicToolFormatter(),
            'google', 'gemini' => new GoogleToolFormatter(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };
    }

    /**
     * Creates a response parser for the given provider.
     *
     * @param string $provider Provider name
     *
     * @throws ProviderException If provider is unknown
     */
    public static function createResponseParser(string $provider): ResponseParserInterface
    {
        return match (strtolower($provider)) {
            'openai' => new OpenAIResponseParser(),
            'anthropic' => new AnthropicResponseParser(),
            'google', 'gemini' => new GoogleResponseParser(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };
    }

    /**
     * Creates a stream parser for the given provider.
     *
     * @param string $provider Provider name
     *
     * @throws ProviderException If provider is unknown
     */
    public static function createStreamParser(string $provider): StreamParserInterface
    {
        return match (strtolower($provider)) {
            'openai' => new OpenAIStreamParser(),
            'anthropic' => new AnthropicStreamParser(),
            'google', 'gemini' => new GoogleStreamParser(),
            default => throw new ProviderException("Unknown provider: {$provider}"),
        };
    }

    /**
     * Creates all components for a provider.
     *
     * @param string $provider Provider name
     *
     * @return array{
     *     messageFormatter: MessageFormatterInterface,
     *     toolFormatter: ToolFormatterInterface,
     *     responseParser: ResponseParserInterface,
     *     streamParser: StreamParserInterface
     * }
     */
    public static function createAll(string $provider): array
    {
        return [
            'messageFormatter' => self::createMessageFormatter($provider),
            'toolFormatter' => self::createToolFormatter($provider),
            'responseParser' => self::createResponseParser($provider),
            'streamParser' => self::createStreamParser($provider),
        ];
    }
}
```

---

## 6. Refactored Provider Classes

### 6.1 Updated AbstractProvider

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\Formatting\MessageFormatterInterface;
use AgentPHP\Contracts\Formatting\ResponseParserInterface;
use AgentPHP\Contracts\Formatting\ToolFormatterInterface;
use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Streaming\StreamHandler;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Abstract base class for LLM providers.
 *
 * Uses composition with formatter and parser components to handle
 * provider-specific logic while maintaining common HTTP functionality.
 */
abstract class AbstractProvider implements ProviderInterface
{
    protected ProviderConfig $config;
    protected ClientInterface $httpClient;
    protected MessageFormatterInterface $messageFormatter;
    protected ToolFormatterInterface $toolFormatter;
    protected ResponseParserInterface $responseParser;
    protected array $tools = [];

    public function __construct(
        ProviderConfig $config,
        ?ClientInterface $httpClient = null,
        ?MessageFormatterInterface $messageFormatter = null,
        ?ToolFormatterInterface $toolFormatter = null,
        ?ResponseParserInterface $responseParser = null
    ) {
        $this->config = $config;
        $this->httpClient = $httpClient ?? $this->createDefaultHttpClient();

        // Use factory if components not provided
        $providerName = $this->getName();
        $this->messageFormatter = $messageFormatter
            ?? ProviderComponentFactory::createMessageFormatter($providerName);
        $this->toolFormatter = $toolFormatter
            ?? ProviderComponentFactory::createToolFormatter($providerName);
        $this->responseParser = $responseParser
            ?? ProviderComponentFactory::createResponseParser($providerName);
    }

    public function chat(array $messages, array $options = [])
    {
        // Extract system message if needed
        $extracted = $this->messageFormatter->extractSystemMessage($messages);

        // Format messages
        $formattedMessages = $this->messageFormatter->formatMessages(
            $extracted['messages'],
            $options
        );

        // Build request payload
        $payload = $this->buildRequestPayload(
            $formattedMessages,
            $extracted['system'],
            $options
        );

        // Send request
        $responseData = $this->sendRequest($payload);

        // Parse response
        return $this->responseParser->parseResponse($responseData);
    }

    public function setTools(array $tools): self
    {
        $this->tools = $tools;
        return $this;
    }

    /**
     * Gets the formatted tools for API request.
     */
    protected function getFormattedTools(array $options): array
    {
        $tools = $options['tools'] ?? $this->tools;

        if (empty($tools)) {
            return [];
        }

        return $this->toolFormatter->formatTools($tools);
    }

    /**
     * Builds the request payload.
     * Override in subclasses for provider-specific structure.
     */
    abstract protected function buildRequestPayload(
        array $formattedMessages,
        ?string $systemMessage,
        array $options
    ): array;

    // ... HTTP methods remain similar
}
```

### 6.2 Simplified OpenAIProvider

```php
<?php

declare(strict_types=1);

namespace AgentPHP\Providers;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Streaming\StreamHandler;

class OpenAIProvider extends AbstractProvider
{
    public const NAME = 'openai';

    public function getName(): string
    {
        return self::NAME;
    }

    public function chatStream(array $messages, array $options = []): StreamInterface
    {
        $extracted = $this->messageFormatter->extractSystemMessage($messages);
        $formattedMessages = $this->messageFormatter->formatMessages(
            $extracted['messages'],
            $options
        );

        $payload = $this->buildRequestPayload(
            $formattedMessages,
            $extracted['system'],
            $options
        );

        $payload['stream'] = true;
        $payload['stream_options'] = ['include_usage' => true];

        $response = $this->sendStreamingRequest($payload);
        $streamHandler = StreamHandler::forProvider(self::NAME);

        return $streamHandler->handle($response->getBody());
    }

    protected function getEndpoint(): string
    {
        $baseUrl = $this->config->getBaseUrl() ?? 'https://api.openai.com/v1';
        return rtrim($baseUrl, '/') . '/chat/completions';
    }

    protected function getHeaders(): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->config->getApiKey(),
            'Content-Type' => 'application/json',
        ];

        if ($this->config->hasOrganization()) {
            $headers['OpenAI-Organization'] = $this->config->getOrganization();
        }

        return array_merge($headers, $this->config->getHeaders());
    }

    protected function buildRequestPayload(
        array $formattedMessages,
        ?string $systemMessage,
        array $options
    ): array {
        // Add system message back into messages for OpenAI
        $messages = $formattedMessages;
        if ($systemMessage !== null) {
            array_unshift($messages, [
                'role' => 'system',
                'content' => $systemMessage,
            ]);
        }

        $payload = [
            'model' => $options['model'] ?? $this->config->getModel(),
            'messages' => $messages,
        ];

        // Add optional parameters
        foreach (['temperature', 'max_tokens', 'top_p', 'frequency_penalty',
                  'presence_penalty', 'stop', 'user', 'response_format', 'seed'] as $param) {
            if (isset($options[$param])) {
                $payload[$param] = $options[$param];
            }
        }

        // Add tools
        $formattedTools = $this->getFormattedTools($options);
        if (!empty($formattedTools)) {
            $payload['tools'] = $formattedTools;

            if (isset($options['tool_choice'])) {
                $payload['tool_choice'] = $this->toolFormatter->formatToolChoice(
                    $options['tool_choice']
                );
            }
        }

        return $payload;
    }
}
```

---

## 7. Migration Strategy

### 7.1 Phase 1: Create New Components (Non-Breaking)

1. Create new interfaces in `src/Contracts/Formatting/` and `src/Contracts/Streaming/`
2. Implement all formatter and parser classes
3. Create `ProviderComponentFactory`
4. Add comprehensive unit tests for all new components

**Duration**: 3-4 days

### 7.2 Phase 2: Update Providers (Internal Changes)

1. Add new components as dependencies to providers via constructor
2. Update `AbstractProvider` to use composition
3. Refactor each provider to delegate to components
4. Deprecate old methods (keep for backward compatibility)

**Duration**: 2-3 days

### 7.3 Phase 3: Update StreamHandler

1. Update `StreamHandler` to use `StreamParserInterface`
2. Remove switch statement and provider-specific parsing methods
3. Update tests

**Duration**: 1-2 days

### 7.4 Phase 4: Cleanup (Breaking Changes - Major Version)

1. Remove deprecated methods from providers
2. Remove provider-specific methods from `ToolCall` and `AbstractTool`
3. Update documentation

**Duration**: 1 day

---

## 8. Testing Strategy

### 8.1 Unit Tests

```
tests/Unit/
├── Formatting/
│   ├── Messages/
│   │   ├── OpenAIMessageFormatterTest.php
│   │   ├── AnthropicMessageFormatterTest.php
│   │   └── GoogleMessageFormatterTest.php
│   ├── Tools/
│   │   ├── OpenAIToolFormatterTest.php
│   │   ├── AnthropicToolFormatterTest.php
│   │   └── GoogleToolFormatterTest.php
│   └── Response/
│       ├── OpenAIResponseParserTest.php
│       ├── AnthropicResponseParserTest.php
│       └── GoogleResponseParserTest.php
└── Streaming/
    └── Parsers/
        ├── OpenAIStreamParserTest.php
        ├── AnthropicStreamParserTest.php
        └── GoogleStreamParserTest.php
```

### 8.2 Test Cases Per Component

**MessageFormatter Tests:**
- Format simple user/assistant messages
- Format messages with tool calls
- Format tool result messages
- Extract system messages correctly
- Handle multimodal content (images)
- Handle empty content

**ToolFormatter Tests:**
- Format single tool from ToolInterface
- Format single tool from array
- Format multiple tools
- Format tool choice options
- Parse tool calls from response
- Handle already-formatted tools

**ResponseParser Tests:**
- Parse successful response
- Parse response with tool calls
- Parse usage statistics
- Map finish reasons correctly
- Parse error responses
- Handle missing/optional fields

**StreamParser Tests:**
- Parse content delta events
- Parse tool call delta events
- Parse message start/stop events
- Handle error events
- Detect end of stream
- Handle malformed events

---

## 9. Benefits

### 9.1 SOLID Compliance

| Principle | Before | After |
|-----------|--------|-------|
| **Single Responsibility** | Provider handles 5+ concerns | Each class has one responsibility |
| **Open/Closed** | Must modify StreamHandler for new provider | Add new classes, no modification needed |
| **Liskov Substitution** | N/A | All implementations are interchangeable |
| **Interface Segregation** | Large provider interface | Focused interfaces per concern |
| **Dependency Inversion** | Depends on concrete implementations | Depends on abstractions |

### 9.2 Other Benefits

1. **Testability**: Each component can be unit tested in isolation
2. **Maintainability**: Changes to one provider don't affect others
3. **Extensibility**: Adding new providers is straightforward
4. **Reusability**: Formatters can be used outside providers
5. **Clarity**: Clear separation makes code easier to understand

---

## 10. Risks and Mitigations

| Risk | Impact | Mitigation |
|------|--------|------------|
| Breaking existing code | High | Phase-based migration with deprecation |
| Performance overhead | Low | Factory caching, lazy instantiation |
| Increased complexity | Medium | Clear documentation, consistent patterns |
| Test coverage gaps | Medium | Comprehensive test suite before migration |

---

## 11. Success Metrics

- [ ] 100% of provider-specific logic extracted to components
- [ ] No switch statements on provider type
- [ ] Each component has single responsibility
- [ ] 90%+ test coverage for new components
- [ ] No breaking changes in Phase 1-3
- [ ] Documentation updated for all new interfaces

---

## 12. Appendix: File Checklist

### New Files to Create

```
src/Contracts/Formatting/
├── MessageFormatterInterface.php
├── ToolFormatterInterface.php
└── ResponseParserInterface.php

src/Contracts/Streaming/
└── StreamParserInterface.php

src/Formatting/
├── Messages/
│   ├── AbstractMessageFormatter.php
│   ├── OpenAIMessageFormatter.php
│   ├── AnthropicMessageFormatter.php
│   └── GoogleMessageFormatter.php
├── Tools/
│   ├── AbstractToolFormatter.php
│   ├── OpenAIToolFormatter.php
│   ├── AnthropicToolFormatter.php
│   └── GoogleToolFormatter.php
└── Response/
    ├── AbstractResponseParser.php
    ├── OpenAIResponseParser.php
    ├── AnthropicResponseParser.php
    └── GoogleResponseParser.php

src/Streaming/Parsers/
├── AbstractStreamParser.php
├── OpenAIStreamParser.php
├── AnthropicStreamParser.php
└── GoogleStreamParser.php

src/Providers/
└── ProviderComponentFactory.php
```

### Files to Modify

```
src/Providers/
├── AbstractProvider.php
├── OpenAIProvider.php
├── AnthropicProvider.php
└── GoogleProvider.php

src/Streaming/
└── StreamHandler.php
```

### Files to Eventually Deprecate (v2.0)

Methods in:
- `ToolCall::toOpenAIFormat()`, `toAnthropicFormat()`
- `AbstractTool::toOpenAIFormat()`, `toAnthropicFormat()`, `toGoogleFormat()`
