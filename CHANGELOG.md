# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.2] - 2024-12-20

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
- **Documentation**: Completely rewritten streaming documentation with detailed examples for:
  - Terminal/CLI streaming
  - Web browser SSE streaming (complete backend + frontend)
  - AJAX POST streaming with Fetch API
  - StreamChunk methods reference
  - Error handling
  - Nginx/Apache configuration
- **Laravel tools documentation**: Updated to show registering tools directly on Agent instead of ServiceProvider

### Improved
- **Usage class**: Enhanced to include all provider response data (input/output tokens, cached tokens, reasoning tokens, model, finish reason)

## [1.0.1] - 2024-12-19

### Added
- Laravel framework integration (ServiceProvider, Facade, config publishing)
- Symfony framework integration (Bundle, DI Extension, Configuration)
- Framework-specific streaming response examples

### Fixed
- Laravel config file removed `env()` calls to avoid requiring `vlucas/phpdotenv`

## [1.0.0] - 2024-12-19

### Added
- Initial release
- Multi-provider support: OpenAI, Anthropic, Google
- Tool system with AbstractTool and ToolSchemaBuilder
- Middleware pipeline: Logging, Retry, RateLimit, Cache, Timeout
- Memory management: ConversationMemory, SlidingWindowMemory
- Human-in-the-loop approval workflows
- Streaming infrastructure (StreamHandler, SSEParser, StreamResponse, StreamChunk)
- Comprehensive test suite (1200+ tests)
