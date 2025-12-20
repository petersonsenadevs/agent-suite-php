# Legacy PHP Examples

These examples show how to use AgentPHP SDK in plain PHP without any framework.

## Setup

```bash
# Install dependencies
composer install
```

### Option 1: Using .env file (recommended)

Copy the example file and add your API keys:

```bash
cd examples/legacy
cp .env.example .env
```

Edit `.env` with your keys:
```env
OPENAI_API_KEY=sk-your-openai-key
GOOGLE_API_KEY=your-google-key
```

### Option 2: Environment variables

```bash
# Windows CMD
set OPENAI_API_KEY=sk-your-key

# Windows PowerShell
$env:OPENAI_API_KEY = "sk-your-key"

# Linux/Mac
export OPENAI_API_KEY="sk-your-key"
```

## Running Examples

```bash
# Basic agent examples
php examples/legacy/basic/openai-agent.php
php examples/legacy/basic/google-agent.php
php examples/legacy/basic/multi-provider.php

# Streaming examples
php examples/legacy/streaming/cli-streaming.php

# Tools examples
php examples/legacy/tools/basic-tools.php
php examples/legacy/tools/database-tool.php

# Middleware examples
php examples/legacy/middleware/logging-middleware.php
php examples/legacy/middleware/cache-middleware.php

# Human-in-the-loop examples
php examples/legacy/human-loop/basic-approval.php
```

## Web Server Examples

For SSE and AJAX streaming examples, use PHP's built-in server:

```bash
cd examples/legacy/streaming
php -S localhost:8080

# Then open in browser:
# http://localhost:8080/sse-client.html
```

## Example Categories

### Basic (`basic/`)
Learn the fundamentals of creating and using agents.

### Streaming (`streaming/`)
Real-time response streaming for CLI and web applications.

### Tools (`tools/`)
Extend agent capabilities with custom tools.

### Middleware (`middleware/`)
Add logging, caching, rate limiting, and retry logic.

### Human-in-the-Loop (`human-loop/`)
Implement approval workflows for sensitive operations.
