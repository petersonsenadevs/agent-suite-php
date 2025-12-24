# Guia de Trazabilidad

Esta guia explica como usar el sistema de trazabilidad distribuida del SDK para monitorear y analizar el comportamiento de tus agentes.

## Tabla de Contenidos

1. [Introduccion](#introduccion)
2. [Configuracion](#configuracion)
3. [Sesiones](#sesiones)
4. [Exportadores](#exportadores)
5. [Integracion con Dashboard](#integracion-con-dashboard)
6. [Ejemplos Practicos](#ejemplos-practicos)
7. [Troubleshooting](#troubleshooting)

---

## Introduccion

El sistema de tracing captura automaticamente:

- Cada conversacion con el agente
- Ejecucion de herramientas
- Tokens utilizados (input/output)
- Tiempos de respuesta
- Errores y excepciones
- Pasos de ReAct (si habilitado)

### Conceptos Clave

| Concepto | Descripcion |
|----------|-------------|
| **Trace** | Registro completo de una operacion. Tiene un `trace_id` unico |
| **Span** | Unidad de trabajo dentro de una traza |
| **Session** | Agrupa multiples chats bajo el mismo `trace_id` |

### Jerarquia de Spans

```
Sesion (trace_id: abc123)
├── chat.1 (span_id: xyz001)
│   └── tool.calculator (span_id: xyz002)
├── chat.2 (span_id: xyz003)
│   └── tool.weather (span_id: xyz004)
└── chat.3 (span_id: xyz005)
```

---

## Configuracion

### Sin Tracing (por defecto)

```php
// El agente funciona normalmente sin overhead
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->build();

// $agent->getAgentTracer() retorna null
```

### Con Tracing Simple

```php
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withTracing() // Habilita tracing sin dashboard
    ->build();

// Agregar exportador manualmente
$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter());
```

### Con Dashboard

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withTracing(
        'http://localhost:4000',           // URL del dashboard
        'aphp_sk_tu_api_key',              // API key
        [
            'project' => 'mi-proyecto',
            'environment' => 'development',
        ]
    )
    ->build();
```

---

## Sesiones

Las sesiones son **cruciales** para agrupar multiples mensajes bajo una misma traza.

### Por que usar Sesiones?

1. **Visualizacion**: Ver toda la conversacion como una sola traza en el dashboard
2. **Metricas**: Calcular tokens totales, duracion, etc. por sesion
3. **Depuracion**: Seguir el flujo completo de una interaccion

### Sin Sesion (Problema)

```php
// Cada chat crea una traza SEPARADA
$agent->chat('Hola');     // trace_id: aaa
$agent->chat('Como estas?'); // trace_id: bbb (diferente!)
$agent->chat('Adios');    // trace_id: ccc (diferente!)
```

En el dashboard veras 3 trazas separadas, no relacionadas.

### Con Sesion (Solucion)

```php
$agentTracer = $agent->getAgentTracer();

// Iniciar sesion
$sessionId = $agentTracer->startSession();

// Todos los chats comparten el mismo trace_id
$agent->chat('Hola');        // hijo de sesion
$agent->chat('Como estas?'); // hijo de sesion
$agent->chat('Adios');       // hijo de sesion

// Cerrar sesion (envia trazas)
$agentTracer->endSession();
```

En el dashboard veras UNA traza con 3 chats hijos.

### Metodos de Sesion

```php
$agentTracer = $agent->getAgentTracer();

// Iniciar (genera ID automatico)
$sessionId = $agentTracer->startSession();

// O con ID personalizado
$sessionId = $agentTracer->startSession('user_123_session_456');

// Verificar estado
if ($agentTracer->hasActiveSession()) {
    echo "Session ID: " . $agentTracer->getSessionId();
    $span = $agentTracer->getSessionSpan();
    echo "Trace ID: " . $span->getContext()->getTraceId();
}

// Cerrar (hace flush automatico)
$agentTracer->endSession();
```

---

## Exportadores

### ConsoleExporter

Muestra trazas en terminal con colores.

```php
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Formatos disponibles
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_COMPACT));
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_DETAILED));
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));
```

**Salida FORMAT_TREE:**
```
[TRACE] abc123def456
├── [AGENT] session.MiAgente (1234ms)
│   ├── [LLM] chat.1 (456ms) tokens: 150
│   │   └── [TOOL] tool.calculator (23ms)
│   └── [LLM] chat.2 (389ms) tokens: 120
```

### JsonExporter

Guarda trazas en archivo JSON Lines.

```php
use AgentPHP\Tracing\Exporters\JsonExporter;

$tracer->addExporter(new JsonExporter(
    '/var/log/traces.jsonl',  // Ruta
    true,                      // Append mode
    false                      // No pretty print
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
    ],
]));
```

### Multiples Exportadores

```php
// Desarrollo: consola + archivo
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));
$tracer->addExporter(new JsonExporter('/tmp/traces.jsonl'));

// Produccion: solo HTTP
$tracer->addExporter(new HttpExporter([...]));
```

---

## Integracion con Dashboard

### Variables de Entorno

```bash
# .env
AGENTPHP_DASHBOARD_URL=http://localhost:4000
AGENTPHP_API_KEY=aphp_sk_tu_api_key
```

### Flujo de Registro

Cuando usas `withTracing(url, key)`:

1. El SDK intenta registrar el agente en el dashboard
2. Si tiene exito, configura automaticamente `HttpExporter`
3. Si falla, el tracing sigue funcionando localmente

### Verificar Registro

```php
$tracer = Tracer::getInstance();
$stats = $tracer->getStats();

if ($stats['exporters'] === 0) {
    echo "Registro al dashboard fallo\n";

    // Configurar HttpExporter manualmente
    $tracer->addExporter(new HttpExporter([
        'endpoint' => $dashboardUrl . '/api/v1/traces/ingest',
        'api_key' => $apiKey,
        'agent_id' => 'mi-agente',
    ]));
}
```

---

## Ejemplos Practicos

### Chat Interactivo con Sesiones

```php
<?php

require_once 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

// Crear agente
$agent = AgentBuilder::create()
    ->withOpenAI($_ENV['OPENAI_API_KEY'], 'gpt-4')
    ->withName('AsistenteInteractivo')
    ->withTracing(
        $_ENV['DASHBOARD_URL'],
        $_ENV['API_KEY'],
        ['project' => 'demo']
    )
    ->build();

// Agregar visualizacion en consola
$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

// Obtener el tracer del agente
$agentTracer = $agent->getAgentTracer();

if ($agentTracer === null) {
    die("Tracing no habilitado\n");
}

// Iniciar sesion
$sessionId = $agentTracer->startSession();
echo "Sesion: $sessionId\n";
echo "Escribe 'salir' para terminar\n\n";

// Loop de conversacion
while (true) {
    echo "Tu: ";
    $input = trim(fgets(STDIN));

    if ($input === 'salir') {
        break;
    }

    if ($input === '/stats') {
        print_r($tracer->getStats());
        continue;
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
```

### Herramienta con Tracing

```php
class WeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Obtiene el clima actual';
    protected array $parameters = [...];

    protected function handle(array $arguments): mixed
    {
        $tracer = Tracer::getInstance();

        // El span de la herramienta ya fue creado por AgentTracer
        // Puedes agregar eventos adicionales
        $tracer->addEvent('weather.fetching', [
            'city' => $arguments['city']
        ]);

        $result = $this->fetchWeather($arguments['city']);

        $tracer->addEvent('weather.fetched', [
            'temperature' => $result['temperature']
        ]);

        return $result;
    }
}
```

### Trazas Personalizadas

```php
$tracer = Tracer::getInstance();

// Crear span manual
$span = $tracer->startSpan('mi-operacion-custom', Span::KIND_INTERNAL, null, [
    'custom.attribute' => 'valor'
]);

try {
    // Tu logica
    $resultado = realizarOperacion();

    $span->setStatus(Span::STATUS_OK);
    $span->setAttribute('resultado', $resultado);
} catch (\Exception $e) {
    $span->recordException($e);
    throw $e;
} finally {
    $tracer->endSpan($span);
}
```

### Usar el Decorador trace()

```php
$resultado = $tracer->trace('mi-operacion', function (Span $span) {
    $span->setAttribute('input', 'valor');

    // Tu logica
    $resultado = calcularAlgo();

    $span->addEvent('calculo.completado', ['resultado' => $resultado]);

    return $resultado;
}, Span::KIND_INTERNAL, ['initial' => 'attrs']);
```

---

## Troubleshooting

### Las trazas no se envian al dashboard

1. Verifica que el dashboard este corriendo
2. Verifica URL y API key
3. Asegurate de llamar `$tracer->flush()` o `$agentTracer->endSession()`
4. Revisa logs de error

```php
// Debug
$stats = $tracer->getStats();
print_r($stats);
// Verifica que exporters > 0
```

### No veo output en consola

1. Agrega `ConsoleExporter` al tracer
2. Llama `$tracer->flush()` despues de cada chat

```php
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));
// ...
$agent->chat('...');
$tracer->flush(); // Forzar salida
```

### Trazas separadas en vez de agrupadas

Asegurate de usar sesiones:

```php
// CORRECTO
$agentTracer->startSession();
$agent->chat('msg1');
$agent->chat('msg2');
$agentTracer->endSession();

// INCORRECTO (cada chat = trace separada)
$agent->chat('msg1');  // trace_id: aaa
$agent->chat('msg2');  // trace_id: bbb
```

### El registro al dashboard falla

```php
// Verificar
$stats = $tracer->getStats();
if ($stats['exporters'] === 0) {
    // Agregar manualmente
    $tracer->addExporter(new HttpExporter([
        'endpoint' => $url . '/api/v1/traces/ingest',
        'api_key' => $apiKey,
        'agent_id' => 'mi-agente',
    ]));
}
```

---

## Buenas Practicas

1. **Siempre usa sesiones** para conversaciones multi-mensaje
2. **Llama `endSession()`** al terminar (hace flush automatico)
3. **Usa variables de entorno** para URLs y API keys
4. **En desarrollo**: agrega `ConsoleExporter` para debug
5. **En produccion**: solo `HttpExporter` hacia el dashboard
6. **Ajusta `batch_size`** segun volumen de trazas

---

## Ver Tambien

- [API de Tracing](../api/TRACING.md) - Referencia completa de clases
- [Sistema de Tracing](../../TRACING_SYSTEM.md) - Arquitectura
- [Dashboard Integration](../../TRACING_DASHBOARD.md) - Detalles de integracion
