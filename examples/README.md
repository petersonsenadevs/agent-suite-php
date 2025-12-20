# AgentPHP SDK Examples

This directory contains practical examples for using the AgentPHP SDK.

## Directory Structure

```
examples/
├── legacy/          # Plain PHP examples (no framework)
│   ├── basic/       # Basic agent usage
│   ├── streaming/   # Streaming responses
│   ├── tools/       # Custom tools
│   ├── middleware/  # Middleware pipeline
│   └── human-loop/  # Human-in-the-loop approval
│
└── laravel/         # Laravel framework examples
    ├── basic/       # Controllers and services
    ├── streaming/   # SSE and AJAX streaming
    ├── tools/       # Database and notification tools
    ├── middleware/  # Service provider with middleware
    └── human-loop/  # Approval workflow with database
```

## Quick Start

### Legacy PHP

```bash
# Set your API keys
export OPENAI_API_KEY="your-key"
export GOOGLE_API_KEY="your-key"

# Run an example
php examples/legacy/basic/openai-agent.php
```

### Laravel

Copy the example files to your Laravel project and adapt them to your needs:

```bash
# Copy controller
cp examples/laravel/basic/ChatController.php app/Http/Controllers/

# Copy tool
cp examples/laravel/tools/DatabaseQueryTool.php app/Tools/
```

## Examples Overview

### Basic Agent
- `openai-agent.php` - Simple conversation with OpenAI
- `google-agent.php` - Simple conversation with Google Gemini
- `multi-provider.php` - Switching between providers

### Streaming
- `cli-streaming.php` - Terminal/CLI streaming
- `sse-streaming.php` - Server-Sent Events for browsers
- `ajax-streaming.php` - AJAX POST streaming
- `sse-client.html` - Frontend HTML for SSE

### Tools
- `basic-tools.php` - Calculator and weather tools
- `database-tool.php` - Database query tool
- `api-tool.php` - External API integration (GitHub)

### Middleware
- `logging-middleware.php` - Request/response logging
- `retry-middleware.php` - Automatic retry on failure
- `rate-limit-middleware.php` - API rate limiting
- `cache-middleware.php` - Response caching

### Human-in-the-Loop
- `basic-approval.php` - CLI-based approval
- `timeout-approval.php` - Approval with timeout
- `policy-based-approval.php` - Automatic policy decisions

## Requirements

- PHP 8.1+
- Composer dependencies installed
- Valid API keys for OpenAI and/or Google
