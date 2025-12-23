# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Build and Development Commands

```bash
# Install dependencies
composer install

# Run all tests
composer test

# Run unit tests only
composer test:unit

# Run integration tests only
composer test:integration

# Run tests with coverage
composer test:coverage

# Check code style (PSR-12)
composer cs:check

# Fix code style
composer cs:fix

# Static analysis (PHPStan level 6)
composer analyse

# Run full CI suite (analyse + test)
composer ci
```

### Running a Single Test

```bash
# Run a specific test file
./vendor/bin/phpunit tests/Unit/Core/AgentTest.php

# Run a specific test method
./vendor/bin/phpunit --filter testMethodName tests/Unit/Core/AgentTest.php
```

## Architecture Overview

### Core Components

The SDK follows a layered architecture with these key components:

- **Agent** (`src/Core/Agent.php`): Central orchestrator that coordinates provider, tools, memory, middleware, and human-in-the-loop. Supports both standard chat and ReAct (Reasoning + Acting) mode.

- **AgentBuilder** (`src/Core/AgentBuilder.php`): Fluent builder pattern for constructing Agent instances with providers, tools, middleware, and configuration.

- **Providers** (`src/Providers/`): LLM provider implementations (OpenAI, Anthropic, Google). All implement `ProviderInterface`. Each provider has associated formatters and parsers in `src/Formatting/`.

### Tool System

- **AbstractTool** (`src/Tools/AbstractTool.php`): Base class for custom tools. Extend and implement `handle(array $arguments)` method.
- **ToolRegistry**: Manages tool registration and format conversion for different providers.
- **ToolExecutor**: Executes tools with optional human approval workflow.
- **ToolSchemaBuilder**: Fluent API for building JSON Schema parameter definitions.

### Middleware Pipeline

Request/response middleware in `src/Middleware/`:
- LoggingMiddleware, RetryMiddleware, RateLimitMiddleware, CacheMiddleware, TimeoutMiddleware
- Pipeline class handles middleware chain execution

### Memory System

Conversation memory backends in `src/Memory/`:
- **ConversationMemory**: Full conversation history
- **SlidingWindowMemory**: Token-limited sliding window
- **SummaryMemory**: Summarized memory for long conversations

### Provider Formatting System

Each provider has three formatter types in `src/Formatting/`:
- **Messages/**: Format conversation messages (OpenAI, Anthropic, Google formats)
- **Tools/**: Format tool definitions for each provider
- **Response/**: Parse provider responses into unified Response objects

Stream parsers in `src/Streaming/Parsers/` handle SSE parsing for each provider.

### ReAct Mode

The ReAct (Reasoning + Acting) loop (`src/Core/ReActLoop.php`) enables:
- Thought -> Action -> Observation cycles
- Separate thought provider configuration for cost optimization
- Callbacks for each step (on_thought, on_action, on_observation, on_final)

### Framework Integration

- **Laravel**: `src/Framework/Laravel/` - ServiceProvider, Facades, config
- **Symfony**: `src/Framework/Symfony/` - Bundle, DependencyInjection

## Code Style

- PHP 8.1+ with strict types
- PSR-12 coding standard enforced by PHP-CS-Fixer
- PHPStan level 6 for static analysis
- Class elements ordered: traits, constants, static properties, properties, constructor, magic methods, public/protected/private methods

## Key Patterns

- All tools extend `AbstractTool` and implement `handle(array $arguments)` returning any value (automatically wrapped in ToolResult)
- Providers implement `ProviderInterface` with `chat()` and `chatStream()` methods
- Middleware implements `MiddlewareInterface` with `process(ChatRequest, callable $next)` pattern
- Memory backends implement `MemoryInterface`
