# AgentPHP SDK

[![CI](https://github.com/agentphp/sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/agentphp/sdk/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/agentphp/sdk/v/stable)](https://packagist.org/packages/agentphp/sdk)
[![Total Downloads](https://poser.pugx.org/agentphp/sdk/downloads)](https://packagist.org/packages/agentphp/sdk)
[![License](https://poser.pugx.org/agentphp/sdk/license)](https://packagist.org/packages/agentphp/sdk)
[![PHP Version](https://img.shields.io/packagist/php-v/agentphp/sdk)](https://packagist.org/packages/agentphp/sdk)

A comprehensive PHP SDK for building AI conversational agents with support for multiple LLM providers.

## Features

- **Multi-Provider Support**: OpenAI (GPT-4), Anthropic (Claude), Google (Gemini)
- **Tool System**: Extensible tool framework with validation and execution
- **Streaming**: Real-time response streaming with Server-Sent Events
- **Memory Management**: Conversation history with sliding window support
- **Middleware Pipeline**: Logging, retry, rate limiting, caching
- **Human-in-the-Loop**: Approval workflows for sensitive operations
- **Framework Integration**: Laravel and Symfony support

## Requirements

- PHP 7.4 or higher
- Composer
- JSON extension
- cURL extension

## Installation

```bash
composer require agentphp/sdk
```

## Quick Start

```php
<?php

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('You are a helpful assistant.')
    ->build();

$response = $agent->chat('Hello, how are you?');
echo $response->getMessage()->getContent();
```

## Documentation

- [Architecture](doc/ARCHITECTURE.md)
- [Development Plan](doc/DEVELOPMENT_PLAN.md)
- [API Reference](doc/API.md) (coming soon)

## Providers

### OpenAI

```php
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->build();
```

### Anthropic

```php
$agent = AgentBuilder::create()
    ->withAnthropic(getenv('ANTHROPIC_API_KEY'), 'claude-3-sonnet')
    ->build();
```

### Google

```php
$agent = AgentBuilder::create()
    ->withGoogle(getenv('GOOGLE_API_KEY'), 'gemini-pro')
    ->build();
```

## Tools

Create custom tools by extending `AbstractTool`:

```php
<?php

use AgentPHP\Tools\AbstractTool;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Perform mathematical calculations';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'The mathematical expression to evaluate',
            ],
        ],
        'required' => ['expression'],
    ];

    public function handle(array $arguments): mixed
    {
        // Implement calculation logic
        return eval('return ' . $arguments['expression'] . ';');
    }
}

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'))
    ->withTool(new CalculatorTool())
    ->build();
```

## Streaming

```php
$stream = $agent->chatStream('Tell me a story');

foreach ($stream->getChunks() as $chunk) {
    echo $chunk->getContent();
    flush();
}
```

## Framework Integration

### Laravel

```php
// config/app.php
'providers' => [
    AgentPHP\Framework\Laravel\AgentServiceProvider::class,
],

// Usage
use AgentPHP\Framework\Laravel\Facades\Agent;

$response = Agent::chat('Hello!');
```

### Symfony

```yaml
# config/bundles.php
return [
    AgentPHP\Framework\Symfony\AgentBundle::class => ['all' => true],
];
```

## Development

### Setup

```bash
# Clone the repository
git clone https://github.com/agentphp/sdk.git
cd sdk

# Install dependencies
composer install

# Run tests
composer test

# Run code style check
composer cs:check

# Run static analysis
composer analyse
```

### Testing

```bash
# Run all tests
composer test

# Run unit tests only
composer test:unit

# Run integration tests only
composer test:integration

# Run tests with coverage
composer test:coverage
```

## Contributing

Contributions are welcome! Please read our [Contributing Guide](CONTRIBUTING.md) for details.

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

## Security

If you discover any security-related issues, please email security@agentphp.dev instead of using the issue tracker.
