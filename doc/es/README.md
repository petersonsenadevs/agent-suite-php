# AgentPHP SDK - Documentacion en Espanol

SDK completo para construir agentes conversacionales de IA en PHP. Proporciona una interfaz unificada para interactuar con multiples proveedores LLM (OpenAI, Anthropic, Google) con soporte para herramientas, memoria, middleware, streaming y trazabilidad.

## Tabla de Contenidos

### Guias de Uso

- [Inicio Rapido](./guides/QUICK_START.md) - Tu primer agente en 5 minutos
- [Sistema de Tracing](./guides/TRACING.md) - Guia practica de trazabilidad con sesiones

### Arquitectura y Conceptos

- [Arquitectura del Sistema](./ARCHITECTURE.md) - Vision general, componentes y flujos de datos
- [Plan de Desarrollo](./DEVELOPMENT_PLAN.md) - Roadmap y objetivos del proyecto

### Referencia de API

Documentacion detallada de todas las clases y metodos:

| Documento | Descripcion |
|-----------|-------------|
| [Core](./api/CORE.md) | Agent, AgentBuilder, AgentConfig, Message, Response, Usage, ReActLoop |
| [Providers](./api/PROVIDERS.md) | OpenAI, Anthropic, Google, GoogleInteractions, ProviderConfig |
| [Tools](./api/TOOLS.md) | AbstractTool, ToolRegistry, ToolValidator, ToolExecutor, ToolResult |
| [Memory](./api/MEMORY.md) | ConversationMemory, SlidingWindowMemory, SummaryMemory |
| [Middleware](./api/MIDDLEWARE.md) | Pipeline, Logging, Retry, RateLimit, Cache, Timeout |
| [Streaming](./api/STREAMING.md) | StreamHandler, StreamChunk, SSE |
| [HumanLoop](./api/HUMANLOOP.md) | Sistema de aprobacion humana |
| [Exceptions](./api/EXCEPTIONS.md) | Excepciones del SDK |
| [Tracing](./api/TRACING.md) | Tracer, AgentTracer, Span, Exporters |

### Patrones Avanzados

- [Agentes ReAct](./REACT_AGENTS.md) - Razonamiento + Accion con callbacks y observabilidad
- [MultiAgent Orchestrator](./MULTI_AGENT_ORCHESTRATOR.md) - Orquestacion de multiples agentes
- [Modo Verbose](./VERBOSE_MODE.md) - Depuracion y logging detallado

### Proveedores

- [Google Interactions API](./GOOGLE_INTERACTIONS_API.md) - API unificada de Google con estado
- [Refactoring de Providers](./PROVIDER_REFACTORING.md) - Sistema de formateo SOLID
- [Plan de Integracion](./PROVIDER_INTEGRATION_PLAN.md) - Guia para nuevos proveedores

### Trazabilidad

- [API de Tracing](./api/TRACING.md) - Referencia completa de clases
- [Guia de Tracing](./guides/TRACING.md) - Guia practica con sesiones
- [Arquitectura de Tracing](../TRACING_SYSTEM.md) - Arquitectura del sistema
- [Dashboard Integration](../TRACING_DASHBOARD.md) - Integracion con dashboard

### Ejemplos

- [Indice de Ejemplos](./examples/README.md) - Todos los ejemplos disponibles
- [Ejemplos Basicos](../../examples/legacy/basic/) - Agentes simples
- [Ejemplos ReAct](../../examples/legacy/agentic/) - Agentes con razonamiento
- [Ejemplos Multi-Agente](../../examples/legacy/multi-agent/) - Orquestacion
- [Ejemplos de Tracing](../../examples/legacy/tracing/) - Trazabilidad

---

## Inicio Rapido

### Instalacion

```bash
composer require agentphp/sdk
```

### Agente Basico

```php
<?php

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withSystemPrompt('Eres un asistente util.')
    ->build();

$response = $agent->chat('Hola, como estas?');
echo $response->getContent();
```

### Agente con Herramientas

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresion matematica a evaluar'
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

$response = $agent->chat('Cuanto es 15 * 8 + 32?');
echo $response->getContent(); // 152
```

### Agente ReAct

```php
<?php

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withTools([new SearchTool(), new CalculatorTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Observar el proceso de razonamiento
$agent->onThought(fn($step, $thought) => echo "Pensando: $thought\n");
$agent->onAction(fn($step, $response) => echo "Actuando...\n");
$agent->onObservation(fn($step, $results) => echo "Observando resultados\n");
$agent->onFinal(fn($step) => echo "Respuesta final\n");

$response = $agent->chat('Busca el PIB de Francia y calcula el 15%');
```

### Agente con Streaming

```php
<?php

$stream = $agent->chatStream('Cuentame una historia');

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo $chunk->getContent();
        flush();
    }
}
```

### Agente con Memoria

```php
<?php

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withSlidingWindowMemory(8000) // 8000 tokens de contexto
    ->build();

// La memoria persiste entre chats
$agent->chat('Mi nombre es Carlos');
$response = $agent->chat('Como me llamo?');
echo $response->getContent(); // "Tu nombre es Carlos"
```

### Agente con Tracing y Sesiones

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;

$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4o')
    ->withTracing(
        'http://localhost:4000',     // URL del dashboard
        'aphp_sk_tu_api_key',        // API key
        ['project' => 'mi-proyecto'] // Metadata
    )
    ->build();

// Obtener el tracer del agente
$agentTracer = $agent->getAgentTracer();

// Iniciar sesion para agrupar chats
$agentTracer->startSession();

// Todos los chats pertenecen a la misma traza
$agent->chat('Hola');
$agent->chat('Como estas?');
$agent->chat('Adios');

// Cerrar sesion y enviar trazas
$agentTracer->endSession();
```

---

## Diagrama de Arquitectura

```
+------------------------------------------------------------------+
|                        AgentPHP SDK                               |
+------------------------------------------------------------------+
|                                                                   |
|  +-----------------------------------------------------------+   |
|  |                      Agent Layer                           |   |
|  |  +-------------+  +----------------+  +----------------+   |   |
|  |  |    Agent    |  | MultiAgent     |  |  AgentBuilder  |   |   |
|  |  |  (Single)   |  | Orchestrator   |  |  (Fluent API)  |   |   |
|  |  +-------------+  +----------------+  +----------------+   |   |
|  +-----------------------------------------------------------+   |
|                              |                                    |
|  +-----------------------------------------------------------+   |
|  |                   Middleware Pipeline                      |   |
|  |  +--------+ +--------+ +-------+ +-------+ +----------+   |   |
|  |  |Logging |→|RateLmt |→| Retry |→| Cache |→|  Custom  |   |   |
|  |  +--------+ +--------+ +-------+ +-------+ +----------+   |   |
|  +-----------------------------------------------------------+   |
|                              |                                    |
|  +-----------------------------------------------------------+   |
|  |                     Provider Layer                         |   |
|  |  +---------------------------------------------------------+  |
|  |  |              AbstractProvider (Base)                    |  |
|  |  +---------------------------------------------------------+  |
|  |         ^              ^              ^              ^        |
|  |  +------+------+ +-----+-----+ +------+-----+ +------+-----+ |
|  |  |   OpenAI    | | Anthropic | |   Google   | |   Ollama   | |
|  |  +-------------+ +-----------+ +------------+ +------------+ |
|  +-----------------------------------------------------------+   |
|                              |                                    |
|  +-----------------------------------------------------------+   |
|  |                      Tool System                           |   |
|  |  +------------+  +---------------+  +---------------+      |   |
|  |  |ToolRegistry|  | ToolValidator |  | ToolExecutor  |      |   |
|  |  +------------+  +---------------+  +---------------+      |   |
|  +-----------------------------------------------------------+   |
|                              |                                    |
|  +-----------------------------------------------------------+   |
|  |                    Support Systems                         |   |
|  |  +--------+ +--------+ +-----------+ +--------+ +-------+ |   |
|  |  | Memory | |Streaming| |HumanLoop | | Tracing| |ReAct  | |   |
|  |  +--------+ +--------+ +-----------+ +--------+ +-------+ |   |
|  +-----------------------------------------------------------+   |
|                                                                   |
+------------------------------------------------------------------+
```

---

## Proveedores Soportados

| Proveedor | Modelos | Streaming | Tools | Vision |
|-----------|---------|-----------|-------|--------|
| **OpenAI** | GPT-4o, GPT-4, GPT-3.5 | Si | Si | GPT-4V |
| **Anthropic** | Claude 3 Opus/Sonnet/Haiku | Si | Si | Claude 3 |
| **Google** | Gemini Pro, Gemini 1.5 | Si | Si | Vision |
| **Google Interactions** | Gemini 2.0+ | Si | Si | Multimodal |
| **Ollama** | Llama, Mistral, etc. | Si | Si | Depende |
| **Groq** | Llama, Mixtral | Si | Si | No |

---

## Tipos de Memoria

| Tipo | Descripcion | Caso de Uso |
|------|-------------|-------------|
| `ConversationMemory` | Historial completo | Conversaciones cortas |
| `SlidingWindowMemory` | Ventana de tokens | Conversaciones largas |
| `SummaryMemory` | Resumen periodico | Contexto extenso |

---

## Middleware Disponible

| Middleware | Descripcion |
|------------|-------------|
| `LoggingMiddleware` | Registra requests/responses |
| `RetryMiddleware` | Reintenta en fallos con backoff |
| `RateLimitMiddleware` | Limita tasa de requests |
| `CacheMiddleware` | Cachea respuestas |
| `TimeoutMiddleware` | Timeout de operaciones |

---

## Sistema de Trazabilidad

El SDK incluye un sistema completo de trazabilidad distribuida:

### Componentes

- **Tracer**: Singleton que gestiona spans y exportadores
- **AgentTracer**: Integracion automatica con Agent
- **Span**: Unidad de trabajo con atributos y eventos
- **Exporters**: ConsoleExporter, JsonExporter, HttpExporter

### Sesiones

Las sesiones agrupan multiples chats bajo una misma traza:

```php
$agentTracer->startSession();  // Inicia sesion
$agent->chat('msg1');          // chat.1 (hijo de sesion)
$agent->chat('msg2');          // chat.2 (hijo de sesion)
$agentTracer->endSession();    // Cierra y envia
```

Ver [Guia de Tracing](../../doc/tracing.es.md) para mas detalles.

---

## Estructura del Proyecto

```
agent-php-sdk/
├── src/
│   ├── Core/           # Agent, AgentBuilder, Message, Response
│   ├── Providers/      # OpenAI, Anthropic, Google, Ollama
│   ├── Tools/          # AbstractTool, ToolRegistry, ToolExecutor
│   ├── Memory/         # ConversationMemory, SlidingWindowMemory
│   ├── Middleware/     # Pipeline, Logging, Retry, Cache
│   ├── Streaming/      # StreamHandler, Parsers
│   ├── HumanLoop/      # ApprovalHandler
│   ├── Tracing/        # Tracer, AgentTracer, Exporters
│   ├── Formatting/     # Message/Tool/Response formatters
│   └── Framework/      # Laravel, Symfony integrations
├── doc/
│   ├── es/             # Documentacion en espanol
│   │   ├── api/        # Referencia de API
│   │   └── ...
│   └── ...             # Documentacion en ingles
├── examples/           # Ejemplos de uso
└── tests/              # Tests unitarios e integracion
```

---

## Enlaces Utiles

- [Ejemplos Completos](../../examples/)
- [Tests](../../tests/)
- [Changelog](../../CHANGELOG.md)
- [Contribuir](../../CONTRIBUTING.md)

---

## Requisitos

- PHP 8.1+
- Composer
- Extension cURL
- Extension JSON

## Licencia

MIT License - ver [LICENSE](../../LICENSE)
