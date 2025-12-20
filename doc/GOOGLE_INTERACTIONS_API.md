# Google Gemini Interactions API

## Overview

The Interactions API is Google's new unified interface for interacting with Gemini models and agents. It provides enhanced capabilities over the traditional `generateContent` API, including:

- **Stateful Conversations**: Server-side conversation state with `previous_interaction_id`
- **Built-in Tools**: Google Search, Code Execution, URL Context
- **Agents**: Deep Research agent for complex tasks
- **MCP Support**: Model Context Protocol for external tool integration
- **Multimodal**: Images, audio, video, and documents

> **Note**: The Interactions API is in beta. Features may change.

## Quick Start

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a helpful assistant.')
    ->build();

$response = $agent->chat('Hello, how are you?');
echo $response->getContent();
```

## Available Models

| Model | Description |
|-------|-------------|
| `gemini-2.5-flash` | Fast, cost-effective (default) |
| `gemini-2.5-pro` | More capable |
| `gemini-2.5-flash-lite` | Fastest, cheapest |
| `gemini-3-flash-preview` | Latest Flash preview |
| `gemini-3-pro-preview` | Latest Pro preview |

## Configuration Options

### Basic Configuration

```php
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withTemperature(0.7)        // 0.0 - 2.0
    ->withMaxTokens(1000)         // Max output tokens
    ->build();
```

### Using the Provider Directly

For advanced features, use the provider directly:

```php
use AgentPHP\Providers\GoogleInteractionsProvider;
use AgentPHP\Core\AgentBuilder;

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');

// Configure built-in tools
$provider->withGoogleSearch();    // Enable Google Search
$provider->withCodeExecution();   // Enable code execution
$provider->withUrlContext();      // Enable URL context

// Enable stateful mode
$provider->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withSystemPrompt('You are a research assistant.')
    ->build();
```

## Built-in Tools

### Google Search

Allows the model to search the web for current information:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withGoogleSearch();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('What are the latest news about AI?');
// Model will search Google and synthesize results
```

### Code Execution

Enables the model to write and execute Python code:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withCodeExecution();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('Calculate the 50th Fibonacci number');
// Model will write and execute Python code to compute the answer
```

### URL Context

Allows the model to fetch and analyze web content:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withUrlContext();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

$response = $agent->chat('Summarize the content of https://example.com');
// Model will fetch the URL and summarize its content
```

### Combining Multiple Built-in Tools

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider
    ->withGoogleSearch()
    ->withCodeExecution()
    ->withUrlContext();

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();
```

## Stateful Conversations

The Interactions API supports server-side conversation state, eliminating the need to send full conversation history:

```php
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->build();

// First message
$response = $agent->chat('My name is Alice and I love PHP.');
$interactionId = $provider->getLastInteractionId();
echo "Interaction ID: $interactionId\n";

// Second message - server remembers the context
$response = $agent->chat('What is my name?');
echo $response->getContent(); // "Your name is Alice"

// Reset conversation if needed
$provider->resetConversation();
```

### Resuming a Conversation

```php
// Later, resume from a previous interaction
$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withStatefulMode(true);
$provider->setPreviousInteractionId($savedInteractionId);

$response = $provider->chat([
    ['role' => 'user', 'content' => 'Continue our conversation']
]);
```

## Custom Function Tools

You can also use custom function tools alongside built-in tools:

```php
use AgentPHP\Tools\AbstractTool;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Gets the weather for a location';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'location' => [
                'type' => 'string',
                'description' => 'The city name'
            ]
        ],
        'required' => ['location']
    ];

    protected function handle(array $arguments): string
    {
        $location = $arguments['location'];
        // Your weather API logic here
        return "The weather in $location is sunny, 25°C";
    }
}

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider->withGoogleSearch(); // Also add Google Search

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withTools([new WeatherTool()])
    ->build();

$response = $agent->chat('What is the weather in Paris?');
```

## Thinking Level

Control the model's reasoning depth:

```php
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.5-flash')
    ->build();

// Via options
$response = $agent->chat('Solve this complex problem', [
    'thinking_level' => 'high'  // minimal, low, medium, high
]);
```

| Level | Description | Best For |
|-------|-------------|----------|
| `minimal` | Minimal reasoning | Simple queries, chat |
| `low` | Light reasoning | Instructions, basic tasks |
| `medium` | Balanced | Most tasks |
| `high` | Deep reasoning | Complex problems |

## Structured Output (JSON Schema)

Get structured JSON responses:

```php
$response = $agent->chat('List 3 programming languages', [
    'response_format' => [
        'type' => 'object',
        'properties' => [
            'languages' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'year' => ['type' => 'integer']
                    ]
                ]
            ]
        ]
    ]
]);
```

## Comparison: generateContent vs Interactions API

| Feature | generateContent (old) | Interactions API (new) |
|---------|----------------------|------------------------|
| Endpoint | `/models/{model}:generateContent` | `/interactions` |
| State | Client-managed | Server-managed option |
| Built-in Tools | ❌ | Google Search, Code Exec, URL |
| Agents | ❌ | Deep Research, etc. |
| MCP | ❌ | Supported |
| System Prompt | `systemInstruction` | `system_instruction` |

## Error Handling

```php
use AgentPHP\Exceptions\ProviderException;

try {
    $response = $agent->chat('Your query');
} catch (ProviderException $e) {
    echo "Error: " . $e->getMessage();
    echo "Provider: " . $e->getProvider();
    echo "Status: " . $e->getStatusCode();
}
```

## Example: Research Assistant

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\GoogleInteractionsProvider;

$provider = GoogleInteractionsProvider::create($apiKey, 'gemini-2.5-flash');
$provider
    ->withGoogleSearch()
    ->withCodeExecution()
    ->withStatefulMode(true);

$agent = AgentBuilder::create()
    ->withCustomProvider($provider)
    ->withSystemPrompt('You are a research assistant. Use Google Search for current information and code execution for calculations.')
    ->build();

// Research query
$response = $agent->chat('What is the current population of Japan and what percentage is that of the world population?');
echo $response->getContent();

// The model will:
// 1. Search for Japan's current population
// 2. Search for world population
// 3. Execute code to calculate the percentage
// 4. Provide a comprehensive answer
```

## See Also

- [Google Interactions API Documentation](https://ai.google.dev/gemini-api/docs/interactions)
- [AgentPHP Provider Architecture](./PROVIDER_REFACTORING.md)
- [ReAct Agents](./REACT_AGENTS.md)
