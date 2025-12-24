# Guia de Inicio Rapido

Esta guia te ayudara a crear tu primer agente con AgentPHP SDK en menos de 5 minutos.

## Requisitos

- PHP 8.1+
- Composer
- API key de OpenAI, Anthropic o Google

## Instalacion

```bash
composer require agentphp/sdk
```

## Tu Primer Agente

### 1. Agente Basico

```php
<?php

require_once 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withSystemPrompt('Eres un asistente amable y util.')
    ->build();

$response = $agent->chat('Hola, como estas?');
echo $response->getContent();
```

### 2. Ejecutar

```bash
export OPENAI_API_KEY="sk-tu-api-key"
php mi-agente.php
```

## Agregar Herramientas

Las herramientas permiten que tu agente ejecute acciones:

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Calcula expresiones matematicas';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresion a calcular (ej: 2+2)'
            ],
        ],
        'required' => ['expression'],
    ];

    protected function handle(array $arguments): mixed
    {
        return eval('return ' . $arguments['expression'] . ';');
    }
}

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withTools([new CalculatorTool()])
    ->build();

$response = $agent->chat('Cuanto es 15 * 8 + 12?');
echo $response->getContent(); // 132
```

## Usar Diferentes Proveedores

### OpenAI

```php
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->build();
```

### Anthropic Claude

```php
$agent = AgentBuilder::create()
    ->withAnthropic(getenv('ANTHROPIC_API_KEY'), 'claude-3-sonnet-20240229')
    ->build();
```

### Google Gemini

```php
$agent = AgentBuilder::create()
    ->withGoogle(getenv('GOOGLE_API_KEY'), 'gemini-1.5-pro')
    ->build();
```

### Ollama (Local)

```php
$agent = AgentBuilder::create()
    ->withOllama('llama3', 'http://localhost:11434')
    ->build();
```

## Streaming

Para respuestas en tiempo real:

```php
$stream = $agent->chatStream('Cuentame una historia');

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo $chunk->getContent();
        flush();
    }
}
```

## Memoria de Conversacion

Por defecto, el agente mantiene memoria de la conversacion:

```php
$agent->chat('Mi nombre es Carlos');
$response = $agent->chat('Como me llamo?');
echo $response->getContent(); // "Tu nombre es Carlos"

// Limpiar memoria
$agent->reset();
```

### Memoria con Limite de Tokens

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withSlidingWindowMemory(4000) // Maximo 4000 tokens de contexto
    ->build();
```

## Modo ReAct (Razonamiento)

Para tareas complejas que requieren razonamiento:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool(), new CalculatorTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Observar el proceso de razonamiento
$agent->onThought(fn($step, $thought) => echo "Pensando: $thought\n");
$agent->onAction(fn($step, $resp) => echo "Ejecutando herramienta...\n");
$agent->onFinal(fn($step) => echo "Respuesta lista\n");

$response = $agent->chat('Busca el PIB de Francia y calcula el 15%');
```

## Trazabilidad

Para monitorear tu agente:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTracing(
        'http://localhost:4000',  // URL del dashboard
        'aphp_sk_tu_api_key'      // API key
    )
    ->build();

$agentTracer = $agent->getAgentTracer();

// Agrupar chats en una sesion
$agentTracer->startSession();
$agent->chat('Hola');
$agent->chat('Adios');
$agentTracer->endSession();
```

## Middleware

Agrega comportamiento transversal:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withRetry(3, 1000, 2.0)     // Reintentar 3 veces
    ->withRateLimit(60, 60)       // 60 req/min
    ->withLogging($logger)         // PSR-3 logger
    ->build();
```

## Modo Debug

Para desarrollo:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withVerbose(true, 3)  // Nivel 3 = detallado
    ->withDebugMode(true)
    ->build();
```

## Siguiente Pasos

- [Documentacion de API](../api/CORE.md)
- [Sistema de Herramientas](../api/TOOLS.md)
- [Agentes ReAct](../REACT_AGENTS.md)
- [Multi-Agent](../MULTI_AGENT_ORCHESTRATOR.md)
- [Sistema de Tracing](./TRACING.md)
