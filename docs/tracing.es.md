# Sistema de Trazabilidad (Tracing)

El SDK de AgentPHP incluye un sistema completo de trazabilidad distribuida que permite monitorear y analizar el comportamiento de tus agentes en tiempo real.

## Tabla de Contenidos

- [Introduccion](#introducción)
- [Conceptos Clave](#conceptos-clave)
- [Configuracion Basica](#configuración-básica)
- [Sesiones de Conversacion](#sesiones-de-conversación)
- [Integracion con Dashboard](#integración-con-dashboard)
- [Exportadores Disponibles](#exportadores-disponibles)
- [Datos Capturados](#qué-datos-se-capturan)
- [Modo Sin Tracing](#modo-sin-tracing)
- [Ejemplos Completos](#ejemplos-completos)
- [Troubleshooting](#troubleshooting)

---

## Introduccion

El sistema de tracing captura automaticamente:
- Cada conversacion con el agente (chat)
- Ejecucion de herramientas (tools)
- Tokens utilizados (input/output)
- Tiempos de respuesta
- Errores y excepciones
- Pasos de ReAct (si esta habilitado)

### Arquitectura

```
Usuario -> Agent.chat() -> AgentTracer -> Tracer -> Exporters -> Backend/Console/Archivo
```

---

## Conceptos Clave

### Trace (Traza)

Una **traza** es el registro completo de una operacion o sesion. Tiene un `trace_id` unico que agrupa todos los spans relacionados.

### Span

Un **span** es una unidad de trabajo dentro de una traza. Por ejemplo:
- Un span para la sesion completa
- Un span hijo para cada mensaje de chat
- Un span nieto para cada herramienta ejecutada

### Session (Sesion)

Una **sesion** agrupa multiples chats bajo el mismo `trace_id`. Esto permite:
- Ver toda una conversacion como una sola traza en el dashboard
- Analizar el flujo completo de interaccion
- Calcular metricas agregadas por sesion

```
Sesion (trace_id: abc123)
├── Chat 1 (span_id: xyz001)
│   └── Tool: calculator (span_id: xyz002)
├── Chat 2 (span_id: xyz003)
│   └── Tool: weather (span_id: xyz004)
└── Chat 3 (span_id: xyz005)
```

---

## Configuracion Basica

### Sin Tracing (por defecto)

```php
// El agente funciona normalmente sin overhead de tracing
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->build();
```

### Con Tracing Simple (sin Dashboard)

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withTracing() // Habilita tracing sin dashboard
    ->build();

// Agregar exportador de consola manualmente
$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter());
```

### Con Tracing y Dashboard

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withTracing(
        'http://localhost:4000',           // URL del dashboard
        'aphp_sk_tu_api_key',              // API key
        [
            'project' => 'mi-proyecto',
            'environment' => 'development',
            'version' => '1.0.0',
        ]
    )
    ->build();
```

---

## Sesiones de Conversacion

Las sesiones permiten agrupar multiples mensajes de chat bajo un mismo `trace_id`. Esto es crucial para:

1. **Visualizacion en Dashboard**: Ver toda la conversacion como una sola traza
2. **Metricas Agregadas**: Calcular tokens totales, duracion, etc. por sesion
3. **Depuracion**: Seguir el flujo completo de una interaccion

### Iniciar una Sesion

```php
// Obtener el AgentTracer
$agentTracer = $agent->getAgentTracer();

if ($agentTracer !== null) {
    // Iniciar sesion (genera session_id automatico)
    $sessionId = $agentTracer->startSession();
    echo "Sesion iniciada: {$sessionId}\n";

    // O con un ID personalizado
    $sessionId = $agentTracer->startSession('usuario_123_sesion_456');
}
```

### Usar la Sesion

```php
// Todos los chats ahora comparten el mismo trace_id
$response1 = $agent->chat("Hola");           // -> chat.1 (hijo de sesion)
$response2 = $agent->chat("¿Cuanto es 5+3?"); // -> chat.2 (hijo de sesion)
$response3 = $agent->chat("Gracias");         // -> chat.3 (hijo de sesion)
```

### Cerrar la Sesion

```php
// Cerrar la sesion (envia todas las trazas pendientes)
$agentTracer->endSession();
```

### Ejemplo Completo con Sesiones

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withTracing('http://localhost:4000', $dashboardApiKey)
    ->build();

$agentTracer = $agent->getAgentTracer();

// Iniciar sesion
$agentTracer->startSession();

// Loop de conversacion
while (true) {
    echo "Tu: ";
    $input = trim(fgets(STDIN));

    if ($input === 'salir') {
        break;
    }

    $response = $agent->chat($input);
    echo "Agente: {$response->getContent()}\n";
}

// Cerrar sesion (envia todo al dashboard)
$agentTracer->endSession();
```

### Metodos de Sesion

| Metodo | Descripcion |
|--------|-------------|
| `startSession(?string $id)` | Inicia nueva sesion, retorna session_id |
| `endSession()` | Cierra sesion actual y hace flush |
| `hasActiveSession()` | Verifica si hay sesion activa |
| `getSessionId()` | Obtiene el ID de sesion actual |
| `getSessionSpan()` | Obtiene el span raiz de la sesion |

---

## Integracion con Dashboard

### Variables de Entorno

```bash
# .env
AGENTPHP_DASHBOARD_URL=http://localhost:4000
AGENTPHP_API_KEY=aphp_sk_tu_api_key
OPENAI_API_KEY=sk-...
```

### Flujo de Registro

Cuando usas `withTracing(url, key)`:

1. El SDK intenta registrar el agente en el dashboard
2. Si tiene exito, configura automaticamente `HttpExporter`
3. Si falla, el tracing sigue funcionando pero no se envian trazas

```php
// Verificar si el registro fue exitoso
$tracer = Tracer::getInstance();
$stats = $tracer->getStats();

if ($stats['exporters'] === 0) {
    echo "Registro al dashboard fallo\n";

    // Puedes agregar HttpExporter manualmente
    $tracer->addExporter(new HttpExporter([
        'endpoint' => $dashboardUrl . '/api/v1/traces/ingest',
        'api_key' => $apiKey,
        'agent_id' => 'mi-agente',
    ]));
}
```

### Estructura de Datos Enviada

El `HttpExporter` envia datos en este formato:

```json
{
    "agent_id": "mi-agente",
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

## Exportadores Disponibles

### ConsoleExporter

Muestra trazas en terminal con colores.

```php
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Formatos disponibles
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_COMPACT));
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_DETAILED));
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));
```

### JsonExporter

Guarda trazas en archivo JSON Lines.

```php
use AgentPHP\Tracing\Exporters\JsonExporter;

$tracer->addExporter(new JsonExporter(
    '/var/log/traces.jsonl',  // Ruta
    true,                      // Append mode
    true                       // Pretty print
));
```

### HttpExporter

Envia trazas a un backend HTTP.

```php
use AgentPHP\Tracing\Exporters\HttpExporter;

$tracer->addExporter(new HttpExporter([
    'endpoint' => 'http://dashboard:4000/api/v1/traces/ingest',
    'api_key' => 'aphp_sk_xxx',
    'agent_id' => 'mi-agente',
    'batch_size' => 10,          // Enviar cada 10 spans
    'timeout' => 30,
    'compress' => true,          // Gzip
    'global_tags' => [
        'project' => 'mi-proyecto',
        'environment' => 'production',
    ],
]));
```

### Multiples Exportadores

```php
// Desarrollo: consola + archivo
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));
$tracer->addExporter(new JsonExporter('/tmp/traces.jsonl'));

// Produccion: HTTP al dashboard
$tracer->addExporter(new HttpExporter([...]));
```

---

## Que Datos se Capturan

### Span de Sesion (session.{nombre})

| Atributo | Descripcion |
|----------|-------------|
| `session.id` | ID unico de la sesion |
| `session.chat_count` | Numero de chats en la sesion |
| `agent.name` | Nombre del agente |
| `llm.provider` | Proveedor LLM |
| `llm.model` | Modelo utilizado |

### Span de Chat (chat.{n})

| Atributo | Descripcion |
|----------|-------------|
| `user_prompt` | Mensaje del usuario |
| `assistant_response` | Respuesta del agente |
| `llm.input_tokens` | Tokens de entrada |
| `llm.output_tokens` | Tokens de salida |
| `finish_reason` | Razon de finalizacion |
| `chat.number` | Numero del chat en sesion |

### Span de Herramienta (tool.{nombre})

| Atributo | Descripcion |
|----------|-------------|
| `tool.id` | ID unico de la llamada |
| `tool.name` | Nombre de la herramienta |
| `tool.arguments` | Argumentos en JSON |
| `tool.success` | Si fue exitosa |
| `tool.result` | Resultado |

---

## Modo Sin Tracing

Si no llamas a `withTracing()`:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->build();
```

- `config->isTracingEnabled()` = `false`
- No se crea `AgentTracer`
- `$agent->getAgentTracer()` retorna `null`
- Cero overhead de tracing
- El agente funciona normalmente

---

## Ejemplos Completos

### Chat Interactivo con Sesiones

```php
<?php

require_once 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Herramienta de ejemplo
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Calcula operaciones matematicas';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => ['type' => 'string'],
        ],
        'required' => ['expression'],
    ];

    public function handle(array $arguments): mixed
    {
        return eval('return ' . $arguments['expression'] . ';');
    }
}

// Crear agente con tracing
$agent = AgentBuilder::create()
    ->withOpenAI($_ENV['OPENAI_API_KEY'], 'gpt-4')
    ->withName('Calculadora')
    ->withTools([new CalculatorTool()])
    ->withTracing(
        $_ENV['AGENTPHP_DASHBOARD_URL'],
        $_ENV['AGENTPHP_API_KEY'],
        ['project' => 'demo']
    )
    ->build();

// Agregar visualizacion en consola
$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

// Obtener el tracer del agente
$agentTracer = $agent->getAgentTracer();

// Iniciar sesion
$sessionId = $agentTracer->startSession();
echo "Sesion iniciada: {$sessionId}\n\n";

// Loop de conversacion
while (true) {
    echo "Tu: ";
    $input = trim(fgets(STDIN));

    if ($input === 'salir') {
        break;
    }

    if ($input === '/session') {
        $span = $agentTracer->getSessionSpan();
        echo "Trace ID: {$span->getContext()->getTraceId()}\n\n";
        continue;
    }

    $response = $agent->chat($input);
    echo "Agente: {$response->getContent()}\n\n";

    // Flush para ver trazas
    $tracer->flush();
}

// Cerrar sesion
$agentTracer->endSession();
echo "Sesion cerrada. Trazas enviadas.\n";
```

### Verificar Estado del Tracer

```php
$tracer = Tracer::getInstance();
$stats = $tracer->getStats();

echo "Servicio: {$stats['service_name']}\n";
echo "Habilitado: " . ($stats['enabled'] ? 'Si' : 'No') . "\n";
echo "Exportadores: {$stats['exporters']}\n";
echo "Spans pendientes: {$stats['pending_spans']}\n";
```

---

## Troubleshooting

### Las trazas no se envian al dashboard

1. Verifica que el dashboard este corriendo
2. Verifica URL y API key
3. Asegurate de llamar `$tracer->flush()` o `$agentTracer->endSession()`
4. Revisa logs de error

### No veo output en consola

1. Agrega `ConsoleExporter` al tracer
2. Llama `$tracer->flush()` despues de cada chat

### El registro al dashboard falla

```php
$stats = $tracer->getStats();
if ($stats['exporters'] === 0) {
    // Agregar HttpExporter manualmente
    $tracer->addExporter(new HttpExporter([
        'endpoint' => $url . '/api/v1/traces/ingest',
        'api_key' => $apiKey,
        'agent_id' => 'mi-agente',
    ]));
}
```

### Trazas separadas en vez de agrupadas

Asegurate de usar sesiones:

```php
// CORRECTO: Usar sesion
$agentTracer->startSession();
$agent->chat("msg1");
$agent->chat("msg2");
$agentTracer->endSession();

// INCORRECTO: Sin sesion (cada chat = trace separada)
$agent->chat("msg1");  // trace_id: aaa
$agent->chat("msg2");  // trace_id: bbb (diferente!)
```

---

## Buenas Practicas

1. **Siempre usa sesiones** para conversaciones multi-mensaje
2. **Llama `endSession()`** al terminar (hace flush automatico)
3. **Usa variables de entorno** para URLs y API keys
4. **En desarrollo**: agrega `ConsoleExporter` para debug
5. **En produccion**: solo `HttpExporter` hacia el dashboard
6. **Ajusta `batch_size`** segun volumen de trazas
