# Groq Provider

Groq provides ultra-fast inference for open-source LLM models using their custom Language Processing Unit (LPU) hardware. This provider integrates Groq's API with AgentPHP, offering significantly faster response times compared to traditional cloud providers.

## Table of Contents

- [Features](#features)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [Available Models](#available-models)
- [Configuration Options](#configuration-options)
- [Tool Calling](#tool-calling)
- [Streaming](#streaming)
- [Laravel Integration](#laravel-integration)
- [Performance Benchmarking](#performance-benchmarking)
- [Error Handling](#error-handling)
- [Best Practices](#best-practices)

## Features

- **Ultra-Fast Inference**: Groq's LPU delivers industry-leading speeds (100+ tokens/second)
- **OpenAI-Compatible API**: Uses familiar OpenAI format for easy migration
- **Tool/Function Calling**: Full support for function calling with Llama 3.1 and Mixtral models
- **Streaming Support**: Real-time token streaming for responsive applications
- **Multiple Model Options**: Access to Llama 3.1, Mixtral, Gemma, and specialized models
- **JSON Mode**: Structured output support for reliable parsing
- **Cost Effective**: Competitive pricing for high-performance inference

## Installation

Groq provider is included in AgentPHP. No additional packages required.

```bash
composer require agentphp/sdk
```

Get your API key from [Groq Console](https://console.groq.com/).

## Quick Start

### Using AgentBuilder (Recommended)

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withGroq('gsk_your_api_key', 'llama-3.1-70b-versatile')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMaxTokens(1000)
    ->build();

$response = $agent->chat('What is the capital of France?');
echo $response->getContent();
```

### Using GroqProvider Directly

```php
use AgentPHP\Providers\GroqProvider;

// Create with static factory
$provider = GroqProvider::create('gsk_your_api_key', 'llama-3.1-70b-versatile');

// Or with full configuration
use AgentPHP\Providers\ProviderConfig;

$config = ProviderConfig::forGroq('gsk_your_api_key', 'llama-3.1-8b-instant')
    ->withTemperature(0.7)
    ->withMaxTokens(500);

$provider = new GroqProvider($config);
```

## Available Models

### Recommended Models

| Model ID | Description | Context Window | Tool Calling |
|----------|-------------|----------------|--------------|
| `llama-3.1-70b-versatile` | Best quality, balanced speed | 128K | Yes |
| `llama-3.1-8b-instant` | Fastest, good quality | 128K | Yes |
| `llama-3.3-70b-versatile` | Latest Llama, enhanced capabilities | 128K | Yes |
| `mixtral-8x7b-32768` | Mixture of experts model | 32K | Yes |
| `gemma2-9b-it` | Google's Gemma 2 (instruction-tuned) | 8K | No |

### Specialized Models

| Model ID | Description | Use Case |
|----------|-------------|----------|
| `llama3-groq-70b-8192-tool-use-preview` | Optimized for tool calling | Complex function calling |
| `llama3-groq-8b-8192-tool-use-preview` | Fast tool calling | Simple function calling |

### Get Available Models Programmatically

```php
use AgentPHP\Providers\GroqProvider;

// Get recommended models with details
$recommended = GroqProvider::getRecommendedModels();
foreach ($recommended as $model) {
    echo "{$model['id']}: {$model['description']}\n";
    echo "  Context: {$model['context_window']} tokens\n";
}

// List all available models from API
$provider = GroqProvider::create('gsk_your_api_key');
$allModels = $provider->listModels();
```

## Configuration Options

### AgentBuilder Configuration

```php
$agent = AgentBuilder::create()
    ->withGroq('gsk_your_api_key', 'llama-3.1-70b-versatile')
    ->withTemperature(0.7)        // 0.0 to 2.0, default 0.7
    ->withMaxTokens(1000)         // Up to model limit
    ->withSystemPrompt('...')     // System instructions
    ->withStreaming(true)         // Enable streaming
    ->build();
```

### Provider Options

```php
$response = $provider->chat($messages, [
    'temperature' => 0.7,
    'max_tokens' => 1000,
    'top_p' => 0.95,
    'frequency_penalty' => 0.5,
    'presence_penalty' => 0.5,
    'seed' => 42,                  // For reproducible outputs
    'stop' => ['END', 'STOP'],     // Stop sequences
    'response_format' => ['type' => 'json_object'],  // JSON mode
]);
```

## Tool Calling

Groq supports function calling with Llama 3.1 and Mixtral models.

### Define Tools

```php
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Get the current weather for a location';

    public function __construct()
    {
        $this->parameters = ToolSchemaBuilder::create()
            ->addString('location', 'City and country', required: true)
            ->addEnum('unit', 'Temperature unit', ['celsius', 'fahrenheit'])
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $location = $arguments['location'];
        // Fetch real weather data...
        return [
            'location' => $location,
            'temperature' => 22,
            'condition' => 'sunny',
        ];
    }
}
```

### Use Tools with Agent

```php
$agent = AgentBuilder::create()
    ->withGroq('gsk_your_api_key', 'llama-3.1-70b-versatile')
    ->withTools([
        new WeatherTool(),
        new CalculatorTool(),
    ])
    ->build();

$response = $agent->chat("What's the weather in Tokyo?");
// Agent automatically calls the tool and returns formatted response
```

### Check Tool Support

```php
$provider = GroqProvider::create('gsk_your_key', 'llama-3.1-70b-versatile');

if ($provider->supportsTools()) {
    // Model supports function calling
}
```

## Streaming

Groq streaming delivers tokens as they're generated, ideal for responsive UIs.

### Basic Streaming

```php
$agent = AgentBuilder::create()
    ->withGroq('gsk_your_api_key', 'llama-3.1-8b-instant')
    ->withStreaming(true)
    ->build();

$stream = $agent->chatStream('Tell me a story');

foreach ($stream as $chunk) {
    echo $chunk->getContent();
    flush(); // Display immediately
}
```

### SSE (Server-Sent Events) for Web

```php
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');

$agent = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-8b-instant')
    ->withStreaming(true)
    ->build();

foreach ($agent->chatStream($message) as $chunk) {
    echo "data: " . json_encode(['content' => $chunk->getContent()]) . "\n\n";
    ob_flush();
    flush();
}

echo "data: [DONE]\n\n";
```

## Laravel Integration

### Configuration

Add to `config/agent.php`:

```php
'providers' => [
    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'llama-3.1-70b-versatile'),
    ],
],
```

Add to `.env`:

```env
GROQ_API_KEY=gsk_your_api_key
GROQ_MODEL=llama-3.1-70b-versatile
```

### Controller Example

```php
namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use Illuminate\Http\Request;

class GroqController extends Controller
{
    public function chat(Request $request)
    {
        $request->validate(['message' => 'required|string']);

        $agent = AgentBuilder::create()
            ->withGroq(
                config('agent.providers.groq.api_key'),
                config('agent.providers.groq.model')
            )
            ->build();

        $start = microtime(true);
        $response = $agent->chat($request->input('message'));
        $elapsed = (microtime(true) - $start) * 1000;

        return response()->json([
            'content' => $response->getContent(),
            'model' => $response->getModel(),
            'response_time_ms' => round($elapsed, 2),
        ]);
    }
}
```

### Routes

```php
Route::prefix('groq')->group(function () {
    Route::post('/chat', [GroqController::class, 'chat']);
    Route::get('/stream', [GroqController::class, 'stream']);
    Route::get('/models', [GroqController::class, 'models']);
});
```

## Performance Benchmarking

Groq is known for ultra-fast inference. Here's how to benchmark:

```php
$message = 'Explain quantum computing briefly';
$models = [
    'llama-3.1-8b-instant',      // Fastest
    'llama-3.1-70b-versatile',   // Best quality
    'mixtral-8x7b-32768',        // Alternative
];

$results = [];

foreach ($models as $model) {
    $agent = AgentBuilder::create()
        ->withGroq($apiKey, $model)
        ->withMaxTokens(100)
        ->build();

    $start = microtime(true);
    $response = $agent->chat($message);
    $elapsed = (microtime(true) - $start) * 1000;

    $results[] = [
        'model' => $model,
        'response_time_ms' => round($elapsed, 2),
        'tokens' => $response->getUsage()?->getTotalTokens(),
        'tokens_per_second' => $response->getUsage()
            ? round($response->getUsage()->getCompletionTokens() / ($elapsed / 1000), 1)
            : null,
    ];
}

// Sort by response time
usort($results, fn($a, $b) => $a['response_time_ms'] <=> $b['response_time_ms']);
```

### Typical Performance

| Model | Time to First Token | Throughput |
|-------|---------------------|------------|
| llama-3.1-8b-instant | ~50ms | 200+ tokens/s |
| llama-3.1-70b-versatile | ~100ms | 100+ tokens/s |
| mixtral-8x7b-32768 | ~80ms | 150+ tokens/s |

## Error Handling

```php
use AgentPHP\Exceptions\ProviderException;

try {
    $response = $agent->chat('Hello');
} catch (ProviderException $e) {
    // Handle API errors
    if (str_contains($e->getMessage(), 'rate_limit')) {
        // Rate limited - wait and retry
        sleep(1);
        $response = $agent->chat('Hello');
    } elseif (str_contains($e->getMessage(), 'invalid_api_key')) {
        // Invalid API key
        throw new \Exception('Please check your GROQ_API_KEY');
    } else {
        throw $e;
    }
}
```

### Common Error Codes

| Error | Description | Solution |
|-------|-------------|----------|
| `invalid_api_key` | API key is invalid | Check key at console.groq.com |
| `rate_limit_exceeded` | Too many requests | Implement backoff/retry |
| `model_not_found` | Model doesn't exist | Use `listModels()` to verify |
| `context_length_exceeded` | Input too long | Reduce message length |

## Best Practices

### 1. Choose the Right Model

```php
// For fastest responses (chatbots, real-time apps)
->withGroq($apiKey, 'llama-3.1-8b-instant')

// For best quality (complex reasoning, analysis)
->withGroq($apiKey, 'llama-3.1-70b-versatile')

// For long context (large documents)
->withGroq($apiKey, 'mixtral-8x7b-32768')  // 32K context
```

### 2. Use Streaming for Better UX

```php
// Instead of waiting for full response
$response = $agent->chat($message);

// Stream for immediate feedback
foreach ($agent->chatStream($message) as $chunk) {
    echo $chunk->getContent();
}
```

### 3. Implement Retry Logic

```php
$agent = AgentBuilder::create()
    ->withGroq($apiKey, $model)
    ->withMiddleware([
        new RetryMiddleware(maxAttempts: 3, delayMs: 1000),
    ])
    ->build();
```

### 4. Cache Responses When Appropriate

```php
$cacheKey = md5($message);
$cached = Cache::get($cacheKey);

if ($cached) {
    return $cached;
}

$response = $agent->chat($message);
Cache::put($cacheKey, $response->getContent(), 3600);
```

### 5. Monitor Token Usage

```php
$response = $agent->chat($message);
$usage = $response->getUsage();

if ($usage) {
    Log::info('Token usage', [
        'prompt' => $usage->getPromptTokens(),
        'completion' => $usage->getCompletionTokens(),
        'total' => $usage->getTotalTokens(),
    ]);
}
```

## Comparison with Other Providers

| Feature | Groq | OpenAI | Anthropic |
|---------|------|--------|-----------|
| Speed | Fastest | Fast | Medium |
| Models | Open-source | Proprietary | Proprietary |
| Tool Calling | Yes (Llama, Mixtral) | Yes | Yes |
| Streaming | Yes | Yes | Yes |
| Cost | Low | Medium | Medium |
| Context | Up to 128K | Up to 128K | Up to 200K |

## Resources

- [Groq Console](https://console.groq.com/) - Get API key and manage usage
- [Groq Documentation](https://console.groq.com/docs) - Official API docs
- [Model Cards](https://console.groq.com/docs/models) - Detailed model information
- [Rate Limits](https://console.groq.com/docs/rate-limits) - Request limits and quotas
