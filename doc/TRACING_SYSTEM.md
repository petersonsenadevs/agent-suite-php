# Sistema de Trazabilidad Distribuida

## Descripcion General

El sistema de trazabilidad de AgentPHP permite registrar, analizar y exportar todas las operaciones realizadas por agentes, herramientas y llamadas LLM en tiempo real. Esta implementado siguiendo el estandar OpenTelemetry, lo que permite integracion con sistemas de observabilidad como Jaeger, Zipkin, y otros backends OTLP-compatibles.

---

## Arquitectura

```
+------------------+     +------------------+     +------------------+
|     Tracer       |---->|      Span        |---->|   SpanContext    |
|   (Singleton)    |     |  (Operacion)     |     |   (IDs/Baggage)  |
+------------------+     +------------------+     +------------------+
         |
         v
+------------------+
|  TraceExporter   |
|   (Interface)    |
+------------------+
         |
    +----+----+----+----+
    |    |    |    |    |
    v    v    v    v    v
Console JSON OTLP Callback ...
```

---

## Componentes Principales

### Tracer

Clase principal singleton para gestionar la trazabilidad.

```php
use AgentPHP\Tracing\Tracer;

// Obtener instancia singleton
$tracer = Tracer::getInstance('mi-servicio');

// Configurar
$tracer->setEnabled(true);
$tracer->setGlobalAttributes([
    'environment' => 'production',
    'version' => '1.0.0',
]);
$tracer->setMaxBufferSize(100);
```

**Metodos principales:**

| Metodo | Descripcion |
|--------|-------------|
| `getInstance(string $serviceName)` | Obtiene la instancia singleton |
| `startTrace(string $name, string $kind, array $attributes)` | Inicia una nueva traza raiz |
| `startSpan(string $name, string $kind, ?Span $parent, array $attributes)` | Inicia un span hijo |
| `endSpan(Span $span)` | Finaliza un span |
| `trace(string $name, callable $callback, string $kind, array $attributes)` | Ejecuta codigo dentro de un span |
| `addExporter(TraceExporter $exporter)` | Agrega un exportador |
| `flush()` | Exporta spans pendientes |
| `shutdown()` | Cierra el tracer y exporta todo |
| `setEnabled(bool $enabled)` | Habilita/deshabilita tracing |
| `addEvent(string $name, array $attributes)` | Agrega evento al span actual |
| `setAttribute(string $key, mixed $value)` | Agrega atributo al span actual |
| `recordException(Throwable $e)` | Registra excepcion en span actual |
| `getCurrentSpan()` | Obtiene el span activo |
| `getLastTrace()` | Obtiene la ultima traza completada |
| `getStats()` | Obtiene estadisticas del tracer |

---

### Span

Representa una operacion individual dentro de una traza.

```php
use AgentPHP\Tracing\Span;

$span = $tracer->startSpan('mi-operacion', Span::KIND_INTERNAL);

// Agregar atributos
$span->setAttribute('user.id', 123);
$span->setAttributes([
    'request.method' => 'POST',
    'request.path' => '/api/chat',
]);

// Agregar eventos
$span->addEvent('checkpoint', ['mensaje' => 'Proceso iniciado']);

// Establecer estado
$span->setStatus(Span::STATUS_OK);

// Registrar excepcion
try {
    // ...
} catch (Exception $e) {
    $span->recordException($e);
}

// Finalizar
$span->end();
```

**Tipos de Span (Kinds):**

| Constante | Uso |
|-----------|-----|
| `KIND_INTERNAL` | Operaciones internas genericas |
| `KIND_AGENT` | Operaciones de agente |
| `KIND_LLM` | Llamadas a modelos de lenguaje |
| `KIND_TOOL` | Ejecucion de herramientas |
| `KIND_ORCHESTRATOR` | Operaciones de orquestador |
| `KIND_WORKFLOW` | Flujos de trabajo |

**Estados de Span:**

| Constante | Descripcion |
|-----------|-------------|
| `STATUS_UNSET` | Estado no definido |
| `STATUS_OK` | Operacion exitosa |
| `STATUS_ERROR` | Operacion fallida |

**Atributos LLM:**

```php
$span->setLLMAttributes(
    'openai',      // Provider
    'gpt-4',       // Model
    150,           // Input tokens
    250,           // Output tokens
    0.012          // Cost USD (opcional)
);
```

---

### SpanContext

Contexto de identificacion para propagacion de trazas.

```php
use AgentPHP\Tracing\SpanContext;

// Crear contexto raiz
$context = SpanContext::createRoot();

// Crear contexto hijo
$childContext = $context->createChild();

// Obtener IDs
$traceId = $context->getTraceId();     // ID de la traza completa
$spanId = $context->getSpanId();       // ID del span actual
$parentId = $context->getParentSpanId(); // ID del padre (null si es raiz)

// Baggage (datos propagados)
$context->setBaggage('user_id', '123');
$userId = $context->getBaggage('user_id');

// W3C Trace Context
$traceParent = $context->toTraceParent();
// Ejemplo: "00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01"

$restored = SpanContext::fromTraceParent($traceParent);
```

---

## Exportadores

### ConsoleExporter

Muestra trazas en la consola. Ideal para desarrollo y debugging.

```php
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Formato compacto
$exporter = new ConsoleExporter(ConsoleExporter::FORMAT_COMPACT, true);

// Formato detallado
$exporter = new ConsoleExporter(ConsoleExporter::FORMAT_DETAILED, true);

// Formato arbol (jerarquico)
$exporter = new ConsoleExporter(ConsoleExporter::FORMAT_TREE, true);

$tracer->addExporter($exporter);
```

**Formatos disponibles:**

- `FORMAT_COMPACT`: Una linea por span con informacion esencial
- `FORMAT_DETAILED`: Informacion completa con atributos y eventos
- `FORMAT_TREE`: Vista jerarquica de spans padre-hijo

**Ejemplo de salida (FORMAT_TREE):**

```
✓ [workflow] workflow 45.32ms
  ├─ ✓ [agent] paso-1-analisis 12.45ms
  ├─ ✓ [agent] paso-2-procesamiento 25.67ms
  │   ├─ ✓ [llm] sub-tarea-a 15.23ms
  │   └─ ✓ [tool] sub-tarea-b 8.44ms
  └─ ✓ [agent] paso-3-finalizacion 7.20ms
```

---

### JsonExporter

Exporta trazas a archivo JSON/JSONL.

```php
use AgentPHP\Tracing\Exporters\JsonExporter;

$exporter = new JsonExporter(
    '/path/to/traces.jsonl',  // Ruta del archivo
    true,                      // Append (agregar al final)
    false,                     // Pretty print
    1024 * 1024,              // Max file size antes de rotacion (1MB)
    5                          // Max archivos de backup
);

$tracer->addExporter($exporter);
```

**Caracteristicas:**

- Formato JSONL (una linea JSON por span)
- Rotacion automatica de archivos por tamano
- Soporte para pretty print (debugging)
- Creacion automatica de directorios

**Ejemplo de salida:**

```json
{
    "trace_id": "4bf92f3577b34da6a3ce929d0e0e4736",
    "span_id": "00f067aa0ba902b7",
    "parent_span_id": null,
    "name": "chat-completion",
    "kind": "llm",
    "start_time": 1703347200.123456,
    "end_time": 1703347201.234567,
    "duration_ms": 1111.11,
    "status": "ok",
    "attributes": {
        "llm.provider": "openai",
        "llm.model": "gpt-4",
        "llm.input_tokens": 150,
        "llm.output_tokens": 250,
        "llm.total_tokens": 400
    }
}
```

---

### OpenTelemetryExporter

Envia trazas a backends OTLP (Jaeger, Zipkin, etc.).

```php
use AgentPHP\Tracing\Exporters\OpenTelemetryExporter;

$exporter = new OpenTelemetryExporter(
    'http://localhost:4318/v1/traces',  // Endpoint OTLP
    'mi-agente-php',                     // Nombre del servicio
    ['Authorization' => 'Bearer token'], // Headers opcionales
    30,                                   // Timeout (segundos)
    100                                   // Batch size
);

// Agregar atributos de recurso
$exporter->setResourceAttributes([
    'deployment.environment' => 'production',
    'host.name' => gethostname(),
]);

$tracer->addExporter($exporter);
```

**Configuracion con Jaeger:**

```php
$exporter = new OpenTelemetryExporter(
    'http://jaeger:4318/v1/traces',
    'agent-php-app'
);
```

**Configuracion con Collector OTEL:**

```php
$exporter = new OpenTelemetryExporter(
    'http://otel-collector:4318/v1/traces',
    'agent-php-app',
    ['Authorization' => 'Bearer ' . $apiKey]
);
```

---

### CallbackExporter

Permite logica de exportacion personalizada.

```php
use AgentPHP\Tracing\Exporters\CallbackExporter;
use AgentPHP\Tracing\Span;

$exporter = new CallbackExporter(
    // Callback para cada span
    function (Span $span) {
        // Enviar a sistema de logging personalizado
        MyLogger::log('trace', $span->toArray());
    },
    // Callback para batch (opcional)
    function (array $spans) {
        $data = array_map(fn($s) => $s->toArray(), $spans);
        MyBatchLogger::logBatch($data);
    },
    // Callback de flush (opcional)
    function () {
        MyLogger::flush();
    }
);

$tracer->addExporter($exporter);
```

---

## Integracion con AgentBuilder

El sistema de tracing se integra automaticamente con AgentBuilder:

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Configurar tracer global
$tracer = Tracer::getInstance('mi-app');
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

// Crear agente con tracing habilitado
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withName('asistente')
    ->withTracing(true)  // Habilitar tracing
    ->build();

// Las operaciones del agente se trazan automaticamente
$response = $agent->chat('Hola, como estas?');
```

### Callbacks para Tracing Avanzado

```php
$agent->beforeChat(function (string $input, array $options) use ($tracer) {
    $tracer->addEvent('chat.started', ['input_length' => strlen($input)]);
});

$agent->afterChat(function (string $input, Response $response) use ($tracer) {
    $usage = $response->getUsage();
    if ($usage) {
        $tracer->setAttribute('llm.total_tokens', $usage->getTotalTokens());
    }
});

$agent->beforeTool(function (ToolCall $toolCall) use ($tracer) {
    $tracer->addEvent('tool.invoked', ['tool' => $toolCall->getName()]);
});

$agent->afterTool(function (ToolCall $toolCall, ToolResult $result) use ($tracer) {
    $tracer->addEvent('tool.completed', [
        'tool' => $toolCall->getName(),
        'success' => $result->isSuccess(),
    ]);
});
```

---

## Tracing en Herramientas Personalizadas

```php
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Span;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'operation' => ['type' => 'string', 'enum' => ['add', 'subtract', 'multiply', 'divide']],
            'a' => ['type' => 'number'],
            'b' => ['type' => 'number'],
        ],
        'required' => ['operation', 'a', 'b'],
    ];

    protected function handle(array $arguments): string
    {
        $tracer = Tracer::getInstance();
        $span = $tracer->startSpan('calculator.compute', Span::KIND_TOOL);
        $span->setAttributes([
            'calculator.operation' => $arguments['operation'],
            'calculator.a' => $arguments['a'],
            'calculator.b' => $arguments['b'],
        ]);

        try {
            $result = match ($arguments['operation']) {
                'add' => $arguments['a'] + $arguments['b'],
                'subtract' => $arguments['a'] - $arguments['b'],
                'multiply' => $arguments['a'] * $arguments['b'],
                'divide' => $arguments['b'] != 0 ? $arguments['a'] / $arguments['b'] : 'Error: Division by zero',
            };

            $span->setAttribute('calculator.result', $result);
            $span->setStatus(Span::STATUS_OK);

            return json_encode(['result' => $result]);
        } catch (\Throwable $e) {
            $span->recordException($e);
            throw $e;
        } finally {
            $tracer->endSpan($span);
        }
    }
}
```

---

## Tracing con ReAct Mode

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withTracing(true)
    ->build();

// Callbacks de ReAct para tracing detallado
$agent->onThought(function (int $step, ?string $thought) use ($tracer) {
    if ($thought) {
        $span = $tracer->startSpan("react.thought.{$step}", Span::KIND_INTERNAL);
        $span->setAttribute('react.step', $step);
        $span->setAttribute('react.type', 'thought');
        $span->setAttribute('thought.length', strlen($thought));
        $tracer->endSpan($span);
    }
});

$agent->onAction(function (int $step, Response $response) use ($tracer) {
    $span = $tracer->startSpan("react.action.{$step}", Span::KIND_INTERNAL);
    $span->setAttribute('react.step', $step);
    $span->setAttribute('tools.count', count($response->getToolCalls()));
    $tracer->endSpan($span);
});

$agent->onObservation(function (int $step, array $results) use ($tracer) {
    $span = $tracer->startSpan("react.observation.{$step}", Span::KIND_INTERNAL);
    $span->setAttribute('react.step', $step);
    $span->setAttribute('results.count', count($results));
    $tracer->endSpan($span);
});
```

---

## Patron trace() - Tracing Automatico

```php
// Tracing automatico con closure
$resultado = $tracer->trace(
    'calcular-fibonacci',
    function (Span $span) {
        $span->setAttribute('algoritmo', 'recursivo');
        $n = 20;
        $span->setAttribute('input.n', $n);

        $fib = function ($n) use (&$fib) {
            if ($n <= 1) return $n;
            return $fib($n - 1) + $fib($n - 2);
        };

        $resultado = $fib($n);
        $span->setAttribute('output.resultado', $resultado);

        return $resultado;
    },
    Span::KIND_INTERNAL,
    ['tipo' => 'calculo-matematico']
);
```

El metodo `trace()`:
- Crea automaticamente el span
- Maneja excepciones (las registra y re-lanza)
- Finaliza el span automaticamente
- Establece el estado correcto (OK/ERROR)

---

## Manejo de Errores

```php
$span = $tracer->startSpan('operacion-riesgosa', Span::KIND_INTERNAL);

try {
    $resultado = operacionRiesgosa();
    $span->setStatus(Span::STATUS_OK);
} catch (\Throwable $e) {
    // Registra excepcion con stack trace completo
    $span->recordException($e);
    throw $e;
} finally {
    $tracer->endSpan($span);
}
```

---

## Estadisticas y Debugging

```php
// Obtener estadisticas del tracer
$stats = $tracer->getStats();
echo "Servicio: {$stats['service_name']}\n";
echo "Habilitado: " . ($stats['enabled'] ? 'Si' : 'No') . "\n";
echo "Spans activos: {$stats['active_spans']}\n";
echo "Spans pendientes: {$stats['pending_spans']}\n";
echo "Exportadores: {$stats['exporters']}\n";

// Obtener ultima traza completada
$lastTrace = $tracer->getLastTrace();
if ($lastTrace) {
    echo "Ultima traza: {$lastTrace->getName()}\n";
    echo "Trace ID: {$lastTrace->getContext()->getTraceId()}\n";
    echo "Duracion: {$lastTrace->getDurationMs()}ms\n";
    echo "Estado: {$lastTrace->getStatus()}\n";
    echo "Spans hijos: " . count($lastTrace->getChildren()) . "\n";
}
```

---

## Mejores Practicas

### 1. Nombrado de Spans
```php
// Bien: nombres descriptivos y jerarquicos
$tracer->startSpan('user.authentication', Span::KIND_INTERNAL);
$tracer->startSpan('llm.completion.gpt4', Span::KIND_LLM);

// Mal: nombres genericos
$tracer->startSpan('process', Span::KIND_INTERNAL);
```

### 2. Siempre Finalizar Spans
```php
$span = $tracer->startSpan('operacion');
try {
    // ...
} finally {
    $tracer->endSpan($span);
}
```

### 3. Limitar Atributos
```php
// Evitar datos muy grandes
$span->setAttribute('response.preview', substr($response, 0, 500));
```

---

## Tracing Automatico con AgentTracer

A partir de la version 1.5.0, AgentPHP incluye tracing automatico integrado en el Agent. Simplemente habilita tracing con `withTracing(true)` y todas las operaciones se trazan automaticamente.

### Habilitacion Simple

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\HttpExporter;

// Configurar tracer global
$tracer = Tracer::getInstance('mi-app');
$tracer->addExporter(HttpExporter::create(
    'https://api.mi-dashboard.com/v1/traces',
    'mi-api-key'
));

// Crear agente con tracing automatico
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withTracing(true)  // Habilita tracing automatico
    ->build();

// Todas las operaciones se trazan automaticamente
$response = $agent->chat('Hola');

// Las trazas incluyen:
// - Mensajes de entrada/salida
// - Tokens utilizados (input/output)
// - Llamadas a herramientas
// - Pasos ReAct (si esta habilitado)
// - Errores y excepciones
```

### Datos Trazados Automaticamente

| Categoria | Datos Incluidos |
|-----------|-----------------|
| **Chat** | Input/output content, message lengths, conversation context |
| **LLM** | Provider, model, input/output tokens, finish reason |
| **Tools** | Tool name, arguments, results, success/failure |
| **ReAct** | Thoughts, actions, observations, final answer |
| **Errors** | Exception type, message, stack trace |

### Configuracion del AgentTracer

```php
use AgentPHP\Tracing\AgentTracer;

// Configuracion manual con opciones
$agentTracer = new AgentTracer($agent, $tracer, [
    'include_message_content' => true,   // Incluir contenido de mensajes
    'include_tool_arguments' => true,    // Incluir argumentos de tools
    'include_tool_results' => true,      // Incluir resultados de tools
    'max_content_length' => 10000,       // Truncar contenido largo
]);
```

---

## HttpExporter

El `HttpExporter` permite enviar trazas a un backend HTTP/HTTPS como un dashboard personalizado o collector.

### Configuracion Basica

```php
use AgentPHP\Tracing\Exporters\HttpExporter;

$exporter = HttpExporter::create(
    'https://api.dashboard.com/v1/traces',
    'api-key-here'
);

$tracer->addExporter($exporter);
```

### Configuracion Completa

```php
$exporter = new HttpExporter([
    // Endpoint (requerido)
    'endpoint' => 'https://api.dashboard.com/v1/traces',

    // Autenticacion
    'api_key' => $_ENV['TRACING_API_KEY'],

    // Configuracion de red
    'timeout' => 30,              // Segundos
    'batch_size' => 50,           // Spans por batch

    // Headers adicionales
    'headers' => [
        'X-Custom-Header' => 'value',
    ],

    // Retry configuration
    'retry' => [
        'max_attempts' => 3,
        'initial_delay_ms' => 100,
        'multiplier' => 2.0,
    ],

    // Fallback a archivo local si falla
    'fallback' => [
        'enabled' => true,
        'path' => '/var/log/traces/fallback.jsonl',
    ],

    // Multi-tenant
    'tenant' => [
        'id' => 'org-123',
        'name' => 'Mi Organizacion',
        'environment' => 'production',
        'project' => 'chatbot-principal',
    ],

    // Tags globales
    'global_tags' => [
        'version' => '1.0.0',
        'region' => 'us-east-1',
    ],

    // Compresion
    'compress' => true,
    'compression_level' => 6,

    // Circuit breaker
    'circuit_breaker' => [
        'enabled' => true,
        'failure_threshold' => 5,
        'reset_timeout_seconds' => 60,
    ],
]);
```

### Filtrado de Datos Sensibles

```php
$exporter->setSensitiveDataFilter(function (array $attributes) {
    $sensitiveKeys = ['password', 'api_key', 'token', 'secret'];

    foreach ($attributes as $key => $value) {
        foreach ($sensitiveKeys as $sensitive) {
            if (stripos($key, $sensitive) !== false) {
                $attributes[$key] = '[REDACTED]';
                break;
            }
        }
    }

    return $attributes;
});
```

### Caracteristicas

| Caracteristica | Descripcion |
|----------------|-------------|
| **Batching** | Agrupa spans para envios eficientes |
| **Retry** | Reintentos con backoff exponencial |
| **Fallback** | Guarda en archivo local si falla |
| **Compression** | Compresion gzip para payloads grandes |
| **Circuit Breaker** | Proteccion contra fallos cascada |
| **Signature** | HMAC-SHA256 para integridad |
| **Multi-tenant** | Soporte para organizaciones |

---

## Estructura de Datos Exportados

### Span JSON

```json
{
    "trace_id": "4bf92f3577b34da6a3ce929d0e0e4736",
    "span_id": "00f067aa0ba902b7",
    "parent_span_id": null,
    "name": "agent.chat.assistant",
    "kind": "agent",
    "start_time_ns": 1703347200123456000,
    "end_time_ns": 1703347201234567000,
    "duration_ms": 1111.11,
    "status": "ok",
    "status_message": null,
    "attributes": {
        "agent.name": "assistant",
        "llm.provider": "openai",
        "llm.model": "gpt-4",
        "agent.has_tools": true,
        "agent.tool_count": 3
    },
    "events": [
        {
            "name": "chat.input",
            "timestamp": 1703347200.123,
            "attributes": {
                "input.length": 25,
                "input.content": "Hola, necesito ayuda"
            }
        },
        {
            "name": "chat.output",
            "timestamp": 1703347201.234,
            "attributes": {
                "output.length": 150,
                "output.content": "Claro, ¿en que puedo ayudarte?",
                "output.finish_reason": "stop"
            }
        }
    ],
    "llm": {
        "provider": "openai",
        "model": "gpt-4",
        "input_tokens": 150,
        "output_tokens": 250,
        "total_tokens": 400,
        "cost_usd": 0.012
    },
    "tags": {
        "environment": "production",
        "version": "1.0.0"
    }
}
```

---

## Archivos de Ejemplo

| Archivo | Descripcion |
|---------|-------------|
| [01-basic-tracing.php](../examples/legacy/tracing/01-basic-tracing.php) | Uso basico del sistema de tracing |
| [02-agent-tracing.php](../examples/legacy/tracing/02-agent-tracing.php) | Integracion completa con AgentBuilder |

---

## Compatibilidad OpenTelemetry

El sistema es compatible con el estandar OpenTelemetry:

- **Trace ID**: 32 caracteres hex (128 bits)
- **Span ID**: 16 caracteres hex (64 bits)
- **W3C Trace Context**: Soporte para headers `traceparent`
- **OTLP JSON**: Formato nativo para exportacion

Integracion con: Jaeger, Zipkin, Grafana Tempo, AWS X-Ray, Google Cloud Trace
