# API de Tracing

Documentacion completa del sistema de trazabilidad distribuida en AgentPHP SDK.

## Indice

- [Tracer](#tracer)
- [AgentTracer](#agenttracer)
- [Span](#span)
- [SpanContext](#spancontext)
- [TraceExporter](#traceexporter)
- [ConsoleExporter](#consoleexporter)
- [JsonExporter](#jsonexporter)
- [HttpExporter](#httpexporter)

---

## Tracer

**Ubicacion:** `src/Tracing/Tracer.php`

Clase principal singleton para gestionar trazas distribuidas. Responsable de crear y gestionar spans, mantener el contexto actual y exportar trazas.

### Patron Singleton

```php
use AgentPHP\Tracing\Tracer;

// Obtener instancia
$tracer = Tracer::getInstance();

// Con nombre de servicio personalizado
$tracer = Tracer::getInstance('mi-servicio');

// Reiniciar instancia (util para testing)
Tracer::resetInstance();
```

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `$enabled` | `bool` | Si el tracing esta habilitado |
| `$serviceName` | `string` | Nombre del servicio |
| `$exporters` | `array<TraceExporter>` | Exportadores registrados |
| `$currentSpan` | `Span\|null` | Span activo actual |
| `$activeSpans` | `array<string, Span>` | Spans activos por ID |
| `$completedSpans` | `array<Span>` | Spans completados pendientes de exportar |
| `$globalAttributes` | `array` | Atributos globales para todos los spans |
| `$maxBufferSize` | `int` | Tamano maximo del buffer antes de auto-exportar |

### Metodos de Control

#### setEnabled()

```php
public function setEnabled(bool $enabled): self
```

Habilita o deshabilita el tracing.

```php
$tracer->setEnabled(false); // Desactivar tracing
```

---

#### isEnabled()

```php
public function isEnabled(): bool
```

Verifica si el tracing esta habilitado.

---

### Gestion de Exportadores

#### addExporter()

```php
public function addExporter(TraceExporter $exporter): self
```

Agrega un exportador.

```php
use AgentPHP\Tracing\Exporters\ConsoleExporter;

$tracer->addExporter(new ConsoleExporter());
```

---

#### clearExporters()

```php
public function clearExporters(): self
```

Elimina todos los exportadores.

---

### Atributos Globales

#### setGlobalAttributes()

```php
public function setGlobalAttributes(array $attributes): self
```

Establece atributos globales para todos los spans.

```php
$tracer->setGlobalAttributes([
    'environment' => 'production',
    'version' => '1.0.0',
]);
```

---

#### addGlobalAttribute()

```php
public function addGlobalAttribute(string $key, $value): self
```

Agrega un atributo global.

---

### Creacion de Spans

#### startTrace()

```php
public function startTrace(
    string $name,
    string $kind = Span::KIND_INTERNAL,
    array $attributes = []
): Span
```

Inicia una nueva traza (span raiz).

```php
$rootSpan = $tracer->startTrace('mi-operacion', Span::KIND_AGENT, [
    'agent.name' => 'MiAgente',
]);
```

---

#### startSpan()

```php
public function startSpan(
    string $name,
    string $kind = Span::KIND_INTERNAL,
    ?Span $parent = null,
    array $attributes = []
): Span
```

Inicia un nuevo span. Si no se proporciona padre, usa el span actual.

```php
// Hijo del span actual
$childSpan = $tracer->startSpan('sub-operacion', Span::KIND_LLM);

// Con padre explicito
$childSpan = $tracer->startSpan('otro', Span::KIND_TOOL, $parentSpan);
```

---

#### endSpan()

```php
public function endSpan(Span $span): void
```

Finaliza un span y lo agrega al buffer de exportacion.

```php
$tracer->endSpan($span);
```

---

### Contexto de Span

#### getCurrentSpan()

```php
public function getCurrentSpan(): ?Span
```

Obtiene el span activo actual.

---

#### setCurrentSpan()

```php
public function setCurrentSpan(?Span $span): self
```

Establece el span actual.

---

#### getLastTrace()

```php
public function getLastTrace(): ?Span
```

Obtiene la ultima traza raiz completada.

---

#### getSpan()

```php
public function getSpan(string $spanId): ?Span
```

Obtiene un span por su ID.

---

### Eventos y Atributos

#### addEvent()

```php
public function addEvent(string $name, array $attributes = []): void
```

Agrega un evento al span actual.

```php
$tracer->addEvent('user.action', ['action' => 'click']);
```

---

#### setAttribute()

```php
public function setAttribute(string $key, $value): void
```

Establece un atributo en el span actual.

---

#### recordException()

```php
public function recordException(\Throwable $exception): void
```

Registra una excepcion en el span actual.

---

### Metodo Trace (Decorador)

#### trace()

```php
public function trace(
    string $name,
    callable $callback,
    string $kind = Span::KIND_INTERNAL,
    array $attributes = []
): mixed
```

Ejecuta un callable dentro de un span. Automaticamente maneja inicio, fin y excepciones.

```php
$result = $tracer->trace('mi-operacion', function (Span $span) {
    // Tu logica aqui
    $span->setAttribute('custom', 'value');
    return $resultado;
}, Span::KIND_INTERNAL, ['initial' => 'attr']);
```

---

### Exportacion

#### flush()

```php
public function flush(): void
```

Exporta todos los spans completados a los exportadores registrados.

```php
$tracer->flush();
```

---

#### shutdown()

```php
public function shutdown(): void
```

Hace flush final y apaga todos los exportadores.

---

### Estadisticas

#### getStats()

```php
public function getStats(): array
```

Obtiene estadisticas del tracer.

```php
$stats = $tracer->getStats();
// [
//     'enabled' => true,
//     'service_name' => 'agent-php',
//     'active_spans' => 2,
//     'pending_spans' => 5,
//     'exporters' => 3,
//     'has_current_span' => true,
// ]
```

---

## AgentTracer

**Ubicacion:** `src/Tracing/AgentTracer.php`

Integracion de tracing para Agent. Automaticamente traza chats, tool calls y sesiones de conversacion.

### Constructor

```php
public function __construct(
    Agent $agent,
    Tracer $tracer,
    array $metadata = []
)
```

### Sistema de Sesiones

Las sesiones permiten agrupar multiples chats bajo un mismo `trace_id`.

#### startSession()

```php
public function startSession(?string $sessionId = null): string
```

Inicia una nueva sesion de conversacion.

```php
// Con ID automatico
$sessionId = $agentTracer->startSession();

// Con ID personalizado
$sessionId = $agentTracer->startSession('user_123_session_456');
```

---

#### endSession()

```php
public function endSession(): void
```

Cierra la sesion actual y hace flush de todas las trazas.

```php
$agentTracer->endSession();
```

---

#### hasActiveSession()

```php
public function hasActiveSession(): bool
```

Verifica si hay una sesion activa.

---

#### getSessionId()

```php
public function getSessionId(): ?string
```

Obtiene el ID de la sesion actual.

---

#### getSessionSpan()

```php
public function getSessionSpan(): ?Span
```

Obtiene el span raiz de la sesion.

---

### Jerarquia de Spans

Cuando hay sesion activa:

```
Sesion (trace_id: abc123)
├── chat.1 (span_id: xyz001)
│   └── tool.calculator (span_id: xyz002)
├── chat.2 (span_id: xyz003)
│   └── tool.weather (span_id: xyz004)
└── chat.3 (span_id: xyz005)
```

Sin sesion, cada chat es una traza separada:

```
Traza 1 (trace_id: aaa111)
└── chat.MiAgente

Traza 2 (trace_id: bbb222)
└── chat.MiAgente
```

### Ejemplo Completo

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTracing(
        'http://localhost:4000',
        'aphp_sk_api_key',
        ['project' => 'demo']
    )
    ->build();

$agentTracer = $agent->getAgentTracer();

// Iniciar sesion
$sessionId = $agentTracer->startSession();
echo "Session: $sessionId\n";

// Loop de conversacion
while (true) {
    $input = readline("Tu: ");
    if ($input === 'exit') break;

    $response = $agent->chat($input);
    echo "Agent: " . $response->getContent() . "\n";
}

// Cerrar sesion
$agentTracer->endSession();
```

### Metodos de Sesion

| Metodo | Descripcion |
|--------|-------------|
| `startSession(?string $id)` | Inicia sesion, retorna session_id |
| `endSession()` | Cierra sesion y hace flush |
| `hasActiveSession()` | Verifica si hay sesion activa |
| `getSessionId()` | Obtiene ID de sesion actual |
| `getSessionSpan()` | Obtiene span raiz de sesion |

---

## Span

**Ubicacion:** `src/Tracing/Span.php`

Representa una unidad de trabajo individual dentro de una traza.

### Constantes de Kind

```php
Span::KIND_INTERNAL  // Operacion interna
Span::KIND_AGENT     // Operacion de agente
Span::KIND_LLM       // Llamada a LLM
Span::KIND_TOOL      // Ejecucion de herramienta
Span::KIND_CLIENT    // Llamada a cliente externo
Span::KIND_SERVER    // Procesamiento de servidor
```

### Constantes de Status

```php
Span::STATUS_UNSET   // Sin estado
Span::STATUS_OK      // Exitoso
Span::STATUS_ERROR   // Error
```

### Constructor

```php
public function __construct(
    string $name,
    string $kind = self::KIND_INTERNAL,
    ?SpanContext $parentContext = null
)
```

### Atributos

#### setAttribute()

```php
public function setAttribute(string $key, $value): self
```

Establece un atributo.

```php
$span->setAttribute('user.id', 'abc123');
$span->setAttribute('llm.tokens', 150);
```

---

#### setAttributes()

```php
public function setAttributes(array $attributes): self
```

Establece multiples atributos.

```php
$span->setAttributes([
    'llm.model' => 'gpt-4',
    'llm.input_tokens' => 100,
    'llm.output_tokens' => 50,
]);
```

---

#### getAttribute()

```php
public function getAttribute(string $key, $default = null): mixed
```

Obtiene un atributo.

---

#### getAttributes()

```php
public function getAttributes(): array
```

Obtiene todos los atributos.

---

### Eventos

#### addEvent()

```php
public function addEvent(string $name, array $attributes = []): self
```

Agrega un evento al span.

```php
$span->addEvent('tool.started', ['tool' => 'calculator']);
$span->addEvent('tool.completed', ['result' => 42]);
```

---

#### getEvents()

```php
public function getEvents(): array
```

Obtiene todos los eventos.

---

### Status

#### setStatus()

```php
public function setStatus(string $status, ?string $description = null): self
```

Establece el estado del span.

```php
$span->setStatus(Span::STATUS_OK);
$span->setStatus(Span::STATUS_ERROR, 'Connection timeout');
```

---

#### getStatus()

```php
public function getStatus(): string
```

---

#### getStatusDescription()

```php
public function getStatusDescription(): ?string
```

---

### Excepciones

#### recordException()

```php
public function recordException(\Throwable $exception): self
```

Registra una excepcion.

```php
try {
    // ...
} catch (\Exception $e) {
    $span->recordException($e);
    throw $e;
}
```

---

### Ciclo de Vida

#### end()

```php
public function end(): self
```

Finaliza el span (registra tiempo de fin).

---

#### isEnded()

```php
public function isEnded(): bool
```

---

### Spans Hijos

#### createChild()

```php
public function createChild(string $name, string $kind = self::KIND_INTERNAL): Span
```

Crea un span hijo.

```php
$parentSpan = new Span('operacion', Span::KIND_AGENT);
$childSpan = $parentSpan->createChild('sub-operacion', Span::KIND_LLM);
```

---

#### getChildren()

```php
public function getChildren(): array
```

Obtiene todos los spans hijos.

---

### Getters

```php
public function getName(): string;
public function getKind(): string;
public function getContext(): SpanContext;
public function getStartTime(): float;
public function getEndTime(): ?float;
public function getDuration(): ?float;      // En segundos
public function getDurationMs(): ?float;    // En milisegundos
```

### Serializacion

#### toArray()

```php
public function toArray(): array
```

Convierte a array para exportacion.

```php
$data = $span->toArray();
// [
//     'id' => 'span-xxx',
//     'trace_id' => 'trace-yyy',
//     'parent_span_id' => null,
//     'name' => 'chat.1',
//     'kind' => 'llm',
//     'start_time_ns' => 1700000000000000,
//     'end_time_ns' => 1700000001000000,
//     'status' => 'ok',
//     'attributes' => [...],
//     'events' => [...],
// ]
```

---

## SpanContext

**Ubicacion:** `src/Tracing/SpanContext.php`

Contexto inmutable de un span que permite propagacion.

### Propiedades

| Propiedad | Tipo | Descripcion |
|-----------|------|-------------|
| `traceId` | `string` | ID unico de la traza |
| `spanId` | `string` | ID unico del span |
| `parentSpanId` | `string\|null` | ID del span padre |

### Constructor

```php
public function __construct(
    string $traceId,
    string $spanId,
    ?string $parentSpanId = null
)
```

### Metodos

```php
public function getTraceId(): string;
public function getSpanId(): string;
public function getParentSpanId(): ?string;
public function isRoot(): bool;           // true si no tiene padre
public function withParent(?string $parentSpanId): self;
```

### Generacion de IDs

```php
public static function generateTraceId(): string;  // 32 hex chars
public static function generateSpanId(): string;   // 16 hex chars
```

---

## TraceExporter

**Ubicacion:** `src/Tracing/TraceExporter.php`

Interface para implementar exportadores de trazas.

### Metodos

```php
interface TraceExporter
{
    public function export(Span $span): void;
    public function exportBatch(array $spans): void;
    public function flush(): void;
    public function shutdown(): void;
}
```

---

## ConsoleExporter

**Ubicacion:** `src/Tracing/Exporters/ConsoleExporter.php`

Exportador que muestra trazas en la consola con formato y colores.

### Formatos

```php
ConsoleExporter::FORMAT_COMPACT   // Una linea por span
ConsoleExporter::FORMAT_DETAILED  // Multiples lineas con atributos
ConsoleExporter::FORMAT_TREE      // Estructura de arbol visual
```

### Uso

```php
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Formato por defecto (DETAILED)
$exporter = new ConsoleExporter();

// Formato especifico
$exporter = new ConsoleExporter(ConsoleExporter::FORMAT_TREE);

$tracer->addExporter($exporter);
```

### Salida de Ejemplo (TREE)

```
[TRACE] abc123def456
├── [AGENT] session.MiAgente (1234ms)
│   ├── [LLM] chat.1 (456ms) tokens: 150
│   │   └── [TOOL] tool.calculator (23ms)
│   └── [LLM] chat.2 (389ms) tokens: 120
```

---

## JsonExporter

**Ubicacion:** `src/Tracing/Exporters/JsonExporter.php`

Exportador que guarda trazas en archivo JSON Lines.

### Constructor

```php
public function __construct(
    string $filePath,
    bool $append = true,
    bool $prettyPrint = false
)
```

### Uso

```php
use AgentPHP\Tracing\Exporters\JsonExporter;

$exporter = new JsonExporter(
    '/var/log/traces.jsonl',
    true,   // Append mode
    false   // No pretty print (una linea por JSON)
);

$tracer->addExporter($exporter);
```

---

## HttpExporter

**Ubicacion:** `src/Tracing/Exporters/HttpExporter.php`

Exportador que envia trazas a un endpoint HTTP (dashboard).

### Opciones

| Opcion | Tipo | Descripcion |
|--------|------|-------------|
| `endpoint` | `string` | URL del endpoint de ingestion |
| `api_key` | `string` | API key para autenticacion |
| `agent_id` | `string` | ID del agente registrado |
| `batch_size` | `int` | Tamano del batch antes de enviar (default: 10) |
| `timeout` | `int` | Timeout HTTP en segundos (default: 30) |
| `compress` | `bool` | Comprimir con gzip (default: false) |
| `global_tags` | `array` | Tags globales para todas las trazas |

### Constructor

```php
public function __construct(array $options)
```

### Uso

```php
use AgentPHP\Tracing\Exporters\HttpExporter;

$exporter = new HttpExporter([
    'endpoint' => 'http://localhost:4000/api/v1/traces/ingest',
    'api_key' => 'aphp_sk_xxx',
    'agent_id' => 'mi-agente-123',
    'batch_size' => 10,
    'timeout' => 30,
    'compress' => true,
    'global_tags' => [
        'project' => 'mi-proyecto',
        'environment' => 'production',
    ],
]);

$tracer->addExporter($exporter);
```

### Metodos Adicionales

#### setAgentId()

```php
public function setAgentId(string $agentId): void
```

---

#### getAgentId()

```php
public function getAgentId(): ?string
```

---

### Formato de Datos Enviados

```json
{
    "agent_id": "mi-agente-123",
    "trace_id": "abc123def456",
    "name": "session.MiAgente",
    "spans": [
        {
            "id": "span-001",
            "trace_id": "abc123def456",
            "parent_span_id": null,
            "name": "session.MiAgente",
            "kind": "agent",
            "start_time_ns": 1700000000000000,
            "end_time_ns": 1700000005000000,
            "status": "ok",
            "attributes": {
                "session.id": "session_xxx",
                "session.chat_count": 3
            }
        },
        {
            "id": "span-002",
            "trace_id": "abc123def456",
            "parent_span_id": "span-001",
            "name": "chat.1",
            "kind": "llm",
            "attributes": {
                "user_prompt": "Hola",
                "assistant_response": "Hola! Como puedo ayudarte?",
                "llm.input_tokens": 50,
                "llm.output_tokens": 15
            }
        }
    ]
}
```

---

## Atributos Estandar

### Span de Sesion

| Atributo | Descripcion |
|----------|-------------|
| `session.id` | ID unico de la sesion |
| `session.chat_count` | Numero de chats en la sesion |
| `agent.name` | Nombre del agente |
| `llm.provider` | Proveedor LLM |
| `llm.model` | Modelo utilizado |

### Span de Chat

| Atributo | Descripcion |
|----------|-------------|
| `user_prompt` | Mensaje del usuario |
| `assistant_response` | Respuesta del agente |
| `llm.input_tokens` | Tokens de entrada |
| `llm.output_tokens` | Tokens de salida |
| `finish_reason` | Razon de finalizacion |
| `chat.number` | Numero del chat en sesion |
| `conversation.history` | Historial de conversacion (si habilitado) |

### Span de Herramienta

| Atributo | Descripcion |
|----------|-------------|
| `tool.id` | ID de la llamada |
| `tool.name` | Nombre de la herramienta |
| `tool.arguments` | Argumentos en JSON |
| `tool.success` | Si fue exitosa |
| `tool.result` | Resultado |

---

## Ejemplo Completo

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;
use AgentPHP\Tracing\Exporters\HttpExporter;

// Crear agente con tracing
$agent = AgentBuilder::create()
    ->withOpenAI($_ENV['OPENAI_API_KEY'], 'gpt-4o')
    ->withName('AsistenteDemo')
    ->withTracing(
        $_ENV['DASHBOARD_URL'],
        $_ENV['DASHBOARD_API_KEY'],
        ['project' => 'demo']
    )
    ->build();

// Agregar exportador de consola para desarrollo
$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

// Obtener AgentTracer
$agentTracer = $agent->getAgentTracer();

if ($agentTracer !== null) {
    // Iniciar sesion
    $sessionId = $agentTracer->startSession();
    echo "Sesion: $sessionId\n\n";

    // Loop interactivo
    while (true) {
        echo "Tu: ";
        $input = trim(fgets(STDIN));

        if ($input === '/exit') {
            break;
        }

        if ($input === '/session') {
            $span = $agentTracer->getSessionSpan();
            echo "Trace ID: " . $span->getContext()->getTraceId() . "\n";
            continue;
        }

        $response = $agent->chat($input);
        echo "Agent: " . $response->getContent() . "\n\n";

        // Flush para ver trazas inmediatamente
        $tracer->flush();
    }

    // Cerrar sesion
    $agentTracer->endSession();
    echo "Sesion cerrada. Trazas enviadas.\n";
}
```

---

## Ver Tambien

- [Sistema de Tracing](../../TRACING_SYSTEM.md) - Arquitectura completa
- [Dashboard Integration](../../TRACING_DASHBOARD.md) - Integracion con dashboard
- [Guia de Uso](../../tracing.es.md) - Guia practica
