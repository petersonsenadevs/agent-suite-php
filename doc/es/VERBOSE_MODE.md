# Modo Verbose (Depuracion)

## Vision General

El modo verbose proporciona logging detallado de todas las operaciones del agente, incluyendo:

- Solicitudes y respuestas de chat
- Ejecucion de herramientas
- Iteraciones del bucle de herramientas
- Pasos de razonamiento ReAct
- Uso de tokens
- Tiempos de ejecucion

## Inicio Rapido

### Habilitar Modo Verbose

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4')
    ->withVerbose(true)           // Habilitar modo verbose
    ->build();

$response = $agent->chat('Hola');
// La salida incluye logs detallados
```

### Niveles de Verbose

```php
// Nivel 1: Informacion basica (por defecto cuando verbose=true)
->withVerbose(true)

// Nivel 2: Informacion detallada
->withVerbose(true, level: 2)

// Nivel 3: Depuracion completa (incluye payloads)
->withDebugMode(true)  // Equivalente a nivel 3
```

| Nivel | Descripcion | Incluye |
|-------|-------------|---------|
| 1 | Basico | Inicio/fin de chat, resumen de herramientas |
| 2 | Detallado | + Parametros de herramientas, conteo de tokens |
| 3 | Debug | + Payloads completos, respuestas raw |

## Salida del Logger

### Formato de Consola

```
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🚀 Chat iniciado
[AgentPHP]    Mensaje: "Cual es el clima en Paris?"
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🔧 Ejecutando herramienta: get_weather
[AgentPHP]    Argumentos: {"location": "Paris"}
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] ✅ Herramienta completada: get_weather
[AgentPHP]    Resultado: {"temperature": 22, "condition": "soleado"}
[AgentPHP]    Tiempo: 0.45s
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 📊 Respuesta recibida
[AgentPHP]    Tokens: 150 (entrada: 80, salida: 70)
[AgentPHP]    Modelo: gpt-4
[AgentPHP]    Razon de finalizacion: stop
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🏁 Chat completado en 1.23s
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
```

### Salida JSON (para archivos de log)

```json
{
  "timestamp": "2024-12-20T15:30:00.000Z",
  "event": "chat_start",
  "data": {
    "message": "Cual es el clima en Paris?",
    "agent": "MiAgente",
    "provider": "openai",
    "model": "gpt-4"
  }
}
```

## Configuracion Avanzada

### Logger Personalizado

Puedes proporcionar tu propio logger compatible con PSR-3:

```php
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

$logger = new Logger('agentphp');
$logger->pushHandler(new StreamHandler('agent.log', Logger::DEBUG));

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withVerbose(true)
    ->withLogging($logger)
    ->build();
```

### Salida Personalizada

```php
use AgentPHP\Debug\VerboseLogger;

// Crear logger con opciones personalizadas
$verboseLogger = new VerboseLogger(
    output: STDERR,              // Salida a stderr en lugar de stdout
    useColors: true,             // Habilitar colores ANSI
    showTimestamps: true,        // Mostrar timestamps
    level: VerboseLogger::LEVEL_DEBUG
);

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withVerboseLogger($verboseLogger)
    ->build();
```

## Usando con Agentes ReAct

El modo verbose es especialmente util con agentes ReAct para ver el proceso de razonamiento:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool(), new SearchTool()])
    ->withReActMode(true)
    ->withVerbose(true, level: 2)
    ->build();

$response = $agent->chat('Compara el clima en Paris y Tokyo');
```

Salida:
```
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🧠 ReAct Paso 1 - PENSAR
[AgentPHP]    "Necesito obtener el clima de Paris primero"
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🔧 ReAct Paso 1 - ACTUAR
[AgentPHP]    Herramienta: get_weather
[AgentPHP]    Argumentos: {"location": "Paris"}
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 👁 ReAct Paso 1 - OBSERVAR
[AgentPHP]    Resultado: {"temperature": 22, "condition": "soleado"}
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
[AgentPHP] 🧠 ReAct Paso 2 - PENSAR
[AgentPHP]    "Ahora necesito obtener el clima de Tokyo para comparar"
[AgentPHP] ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
...
```

## Integracion en Produccion

### Deshabilitar Verbose en Produccion

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey)
    ->withVerbose(getenv('APP_DEBUG') === 'true')
    ->build();
```

### Logging Estructurado para Produccion

```php
use AgentPHP\Debug\VerboseLogger;

$logger = new VerboseLogger(
    output: null,                // Sin salida a consola
    jsonOutput: $fileHandle,     // Salida JSON a archivo
    level: VerboseLogger::LEVEL_INFO
);
```

## API de VerboseLogger

### Metodos Principales

```php
class VerboseLogger
{
    // Niveles
    const LEVEL_NONE = 0;
    const LEVEL_BASIC = 1;
    const LEVEL_DETAILED = 2;
    const LEVEL_DEBUG = 3;

    // Eventos de chat
    public function logChatStart(string $message, array $context = []): void;
    public function logChatEnd(Response $response, float $duration): void;

    // Eventos de herramientas
    public function logToolStart(ToolCall $call): void;
    public function logToolEnd(ToolResult $result, float $duration): void;

    // Eventos de iteracion
    public function logIterationStart(int $iteration, int $maxIterations): void;
    public function logIterationEnd(int $iteration, bool $hasToolCalls): void;

    // Eventos ReAct
    public function logReActThought(int $step, string $thought): void;
    public function logReActAction(int $step, array $toolCalls): void;
    public function logReActObservation(int $step, array $results): void;
    public function logReActFinal(int $step, string $answer): void;

    // Utilidades
    public function separator(): void;
    public function log(string $message, string $level = 'info'): void;
}
```

## Ejemplo Completo

```php
<?php
// Archivo: examples/verbose-agent.php

require 'vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima para una ubicacion';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('location', 'Nombre de la ciudad', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        return [
            'temperature' => rand(15, 30),
            'condition' => ['soleado', 'nublado', 'lluvioso'][rand(0, 2)]
        ];
    }
}

// Crear agente con modo verbose
$agent = AgentBuilder::create()
    ->withOpenAI(getenv('OPENAI_API_KEY'), 'gpt-4')
    ->withSystemPrompt('Eres un asistente del clima.')
    ->withTool(new WeatherTool())
    ->withVerbose(true, level: 2)  // Verbose detallado
    ->build();

// Ejecutar chat - los logs apareceran automaticamente
$response = $agent->chat('Como esta el clima en Madrid y Barcelona?');

echo "\n\nRespuesta final:\n";
echo $response->getContent();
```

## Notas de Rendimiento

- El modo verbose agrega minima sobrecarga (< 1ms por operacion)
- Los logs de nivel 3 (debug) pueden ser grandes para conversaciones largas
- Considera usar JSON output para ambientes de produccion para facil parseo
- El buffer de salida se descarga despues de cada log para streaming en tiempo real
