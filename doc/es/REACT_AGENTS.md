# Agentes ReAct (Razonamiento + Accion)

## Vision General

ReAct (Reasoning and Acting - Razonamiento y Accion) es un paradigma de agentes que combina razonamiento y accion de manera intercalada. En lugar de simplemente ejecutar herramientas cuando se solicitan, los agentes ReAct razonan explicitamente sobre que informacion necesitan, deciden que herramientas usar, observan los resultados y continuan hasta tener suficiente informacion para proporcionar una respuesta final.

## Como Funciona

El patron ReAct sigue un bucle:

1. **PENSAR**: El agente razona sobre la situacion actual y que informacion necesita
2. **ACTUAR**: El agente decide que herramienta(s) usar para recopilar informacion
3. **OBSERVAR**: El agente analiza los resultados de las ejecuciones de herramientas
4. **REPETIR**: Continuar hasta que el agente tenga suficiente informacion para responder

```
Pregunta del Usuario
     |
     v
+-------------+
|   PENSAR    |<--------------+
|  (Razonar)  |               |
+------+------+               |
       |                      |
       v                      |
+-------------+               |
|   ACTUAR    |               |
| (Usar Herr.)|               |
+------+------+               |
       |                      |
       v                      |
+-------------+    Necesita   |
|  OBSERVAR   |---------------+
| (Resultados)|    mas info?
+------+------+
       | Tiene suficiente info
       v
+-------------+
|  RESPUESTA  |
|    FINAL    |
+-------------+
```

## Uso Basico

### Crear un Agente ReAct

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withSystemPrompt('Eres un asistente de investigacion.')
    ->withTools([
        new SearchTool(),
        new WeatherTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)           // Habilitar modo ReAct
    ->withMaxReasoningSteps(5)      // Ciclos maximos de razonamiento
    ->build();

$response = $agent->chat('Cual es el clima en Paris y como se compara con el promedio de diciembre?');
```

### Opciones de Configuracion

| Metodo | Descripcion | Por Defecto |
|--------|-------------|-------------|
| `withReActMode(bool)` | Habilitar/deshabilitar modo ReAct | `false` |
| `withMaxReasoningSteps(int)` | Ciclos maximos de pensar-actuar-observar (1-20) | `5` |
| `withThoughtPrompt(string)` | Prompt personalizado para guiar el razonamiento | Prompt incorporado |
| `withRequiredThought(bool)` | Requerir pensamiento explicito antes de acciones | `false` |

## Observar el Proceso de Razonamiento

Los agentes ReAct proporcionan callbacks para observar cada paso del proceso de razonamiento:

```php
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool(), new WeatherTool()])
    ->withReActMode(true)
    ->build();

// Se llama cuando el agente genera un pensamiento
$agent->onThought(function (int $step, ?string $thought, ?Response $response = null) {
    echo "Paso $step - Pensando: $thought\n";
    if ($response && $response->getUsage()) {
        echo "  Tokens: {$response->getUsage()->getTotalTokens()}\n";
    }
});

// Se llama cuando el agente decide usar herramientas
$agent->onAction(function (int $step, Response $response) {
    $tools = array_map(fn($t) => $t->getName(), $response->getToolCalls());
    echo "Paso $step - Usando herramientas: " . implode(', ', $tools) . "\n";
});

// Se llama cuando el agente recibe resultados de herramientas
$agent->onObservation(function (int $step, array $results) {
    echo "Paso $step - Observo " . count($results) . " resultado(s)\n";
});

// Se llama cuando el agente produce la respuesta final
$agent->onFinal(function (ReActStep $finalStep, ?Response $response = null) {
    echo "Respuesta final en el paso {$finalStep->getStepNumber()}\n";
    if ($finalStep->getDurationMs()) {
        echo "Duracion: {$finalStep->getDurationMs()}ms\n";
    }
    if ($finalStep->reachedMaxSteps()) {
        echo "(Nota: Se alcanzo el maximo de pasos de razonamiento)\n";
    }
});

$response = $agent->chat('Compara el clima en Paris y Tokyo');
```

### Callbacks Adicionales

El modo ReAct proporciona callbacks adicionales para un control mas granular:

```php
// Se llama cuando inicia el loop
$agent->onLoopStart(function (string $input, int $maxSteps) {
    echo "Iniciando loop ReAct con maximo $maxSteps pasos\n";
});

// Se llama cuando cada paso se completa (con detalles completos)
$agent->onStepComplete(function (ReActStep $step, ?Response $response) {
    echo "Paso {$step->getStepNumber()} completado: {$step->getType()}\n";
    if ($step->getDurationMs()) {
        echo "  Duracion: {$step->getDurationMs()}ms\n";
    }
    if ($step->getTotalTokens()) {
        echo "  Tokens: {$step->getTotalTokens()}\n";
    }
});

// Se llama cuando el loop termina
$agent->onLoopEnd(function (array $steps, Response $response) {
    echo "Loop completado con " . count($steps) . " pasos\n";
});
```

## Acceder a los Pasos de Razonamiento

Despues de la ejecucion, puedes acceder a todos los pasos que tomo el agente:

```php
$response = $agent->chat('Cuanto es 2+2 y cual es el clima en Londres?');

// Obtener todos los pasos
$steps = $agent->getReActSteps();

foreach ($steps as $step) {
    echo "Paso {$step->getStepNumber()}: {$step->getType()}\n";

    if ($step->isThought()) {
        echo "  Pensamiento: {$step->getThought()}\n";
    }

    if ($step->isAction()) {
        $tools = array_map(fn($t) => $t->getName(), $step->getActions());
        echo "  Herramientas: " . implode(', ', $tools) . "\n";
    }

    if ($step->isObservation()) {
        echo "  Resultados: " . count($step->getObservations()) . "\n";
    }

    if ($step->isFinal()) {
        echo "  Respuesta: {$step->getAnswer()}\n";
    }
}
```

## Tipos de ReActStep

| Tipo | Descripcion | Datos Disponibles |
|------|-------------|-------------------|
| `thought` | Razonamiento del agente | `getThought()` |
| `action` | Decision de ejecucion de herramienta | `getActions()`, `getThought()` |
| `observation` | Resultados de herramientas | `getObservations()` |
| `final` | Respuesta final | `getAnswer()`, `getThought()`, `reachedMaxSteps()` |

## Prompt de Pensamiento Personalizado

Puedes personalizar el prompt de razonamiento para guiar el comportamiento del agente:

```php
$customPrompt = <<<PROMPT
Eres un agente de investigacion metodico. Antes de tomar cualquier accion:

1. Indica lo que sabes actualmente
2. Identifica que informacion falta
3. Explica que herramienta ayudara y por que
4. Despues de obtener resultados, resume lo que aprendiste

Se exhaustivo pero eficiente. Detente cuando tengas suficiente informacion.
PROMPT;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool()])
    ->withReActMode(true)
    ->withThoughtPrompt($customPrompt)
    ->build();
```

## Comparacion: Agentes Normales vs ReAct

### Agente Normal
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->build();

// El agente llama herramientas segun sea necesario, sin razonamiento explicito
$response = $agent->chat('Cual es el clima?');
```

### Agente ReAct
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->build();

// El agente razona explicitamente antes de cada accion
$response = $agent->chat('Cual es el clima?');

// Puedes ver lo que el agente estaba pensando
$steps = $agent->getReActSteps();
```

| Caracteristica | Agente Normal | Agente ReAct |
|----------------|---------------|--------------|
| Ejecucion de herramientas | Automatica | Razonada |
| Visibilidad del pensamiento | No | Si |
| Seguimiento paso a paso | No | Si |
| Callbacks | `before_tool`, `after_tool` | `onThought`, `onAction`, `onObservation`, `onFinal` |
| Mejor para | Tareas simples | Razonamiento complejo multi-paso |

## Mejores Practicas

### 1. Usar ReAct para Tareas Complejas
ReAct brilla cuando las tareas requieren multiples piezas de informacion o razonamiento multi-paso:

```php
// Buen caso de uso para ReAct
$agent->chat('Compara el PIB de Francia y Alemania, y calcula la diferencia porcentual');

// Tarea simple - un agente normal esta bien
$agent->chat('Cuanto es 2+2?');
```

### 2. Establecer Pasos Maximos Apropiados
Equilibra exhaustividad con eficiencia:

```php
// Para comparaciones simples
->withMaxReasoningSteps(3)

// Para tareas de investigacion complejas
->withMaxReasoningSteps(7)
```

### 3. Usar Callbacks para Depuracion
Durante el desarrollo, usa callbacks para entender el comportamiento del agente:

```php
$agent->onThought(fn($s, $t) => error_log("Paso $s pensamiento: $t"));
$agent->onAction(fn($s, $r) => error_log("Paso $s herramientas: " . count($r->getToolCalls())));
```

### 4. Proporcionar Descripciones Claras de Herramientas
Los agentes ReAct toman mejores decisiones cuando las herramientas tienen descripciones claras:

```php
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';

    // Descripcion clara y especifica ayuda al agente a decidir cuando usarla
    protected string $description = 'Obtiene el clima actual incluyendo temperatura, humedad y condiciones para una ciudad especifica. Usar cuando necesites datos meteorologicos en tiempo real.';
}
```

## Manejo de Errores

Los agentes ReAct manejan errores de herramientas con gracia y pueden intentar enfoques alternativos:

```php
$agent->onObservation(function (int $step, array $results) {
    foreach ($results as $result) {
        if (!$result->isSuccess()) {
            echo "Herramienta fallo: {$result->getError()}\n";
            // El agente razonara sobre esto y puede intentar un enfoque diferente
        }
    }
});
```

## Consideraciones de Rendimiento

- Los agentes ReAct hacen mas llamadas al LLM (una por paso de razonamiento)
- Cada paso agrega latencia y uso de tokens
- Usa agentes normales para tareas simples de una sola herramienta
- Usa ReAct para tareas que requieren juicio sobre el uso de herramientas

## Ejemplo: Agente de Investigacion

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

class WikiSearchTool extends AbstractTool
{
    protected string $name = 'wiki_search';
    protected string $description = 'Busca en Wikipedia informacion sobre un tema';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => ['type' => 'string', 'description' => 'Consulta de busqueda'],
        ],
        'required' => ['query'],
    ];

    protected function handle(array $arguments): string
    {
        // Implementacion...
    }
}

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos';
    // ...
}

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withSystemPrompt('Eres un asistente de investigacion que proporciona respuestas precisas y bien fundamentadas.')
    ->withTools([
        new WikiSearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// El agente:
// 1. Pensara: "Necesito encontrar datos de poblacion para ambos paises"
// 2. Actuara: Usar wiki_search para poblacion de Francia
// 3. Observara: Obtuvo poblacion de Francia
// 4. Pensara: "Ahora necesito la poblacion de Alemania"
// 5. Actuara: Usar wiki_search para poblacion de Alemania
// 6. Observara: Obtuvo poblacion de Alemania
// 7. Pensara: "Tengo ambos datos, ahora puedo comparar"
// 8. Final: Proporcionar comparacion

$response = $agent->chat('Compara las poblaciones de Francia y Alemania');
echo $response->getContent();
```

## Salida Verbose y Depuracion

### Modo Verbose Integrado

Habilita el modo verbose para ver informacion detallada de la ejecucion ReAct:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->withVerbose(true, 3)  // Nivel 3 = detallado
    ->build();
```

Niveles de verbosidad:
- **Nivel 1 (minimal)**: Indicadores basicos de pasos
- **Nivel 2 (normal)**: Detalles de pasos con nombres de herramientas
- **Nivel 3 (detailed)**: Detalles completos incluyendo argumentos, resultados y tiempos

### ReActVerboseFormatter

Para formateo personalizado, usa la clase `ReActVerboseFormatter`:

```php
use AgentPHP\Debug\ReActVerboseFormatter;

// Crear formateador con el estilo preferido
$formatter = ReActVerboseFormatter::detailed();  // o ::compact() o ::structured()

$agent->onLoopStart(fn($input, $max) => $formatter->logLoopStart($input, $max));
$agent->onStepStart(fn($step) => $formatter->logStepStart($step));
$agent->onThought(fn($step, $thought, $resp) => $formatter->logThought($step, $thought, $resp));
$agent->onAction(fn($step, $resp) => $formatter->logAction($step, $resp, true));
$agent->onObservation(fn($step, $results) => $formatter->logObservation($step, $results, true));
$agent->onFinal(fn($final, $resp) => $formatter->logFinalAnswer($final, $resp));
$agent->onLoopEnd(fn($steps, $resp) => $formatter->logLoopSummary($steps, $resp));
```

Estilos de formato:
- **compact**: Salida minima, adecuada para logs de produccion
- **detailed**: Salida rica con tiempos y tokens
- **structured**: Caracteres de dibujo de cajas para jerarquia visual

### Acceder a Estadisticas

Despues de la ejecucion, obtener estadisticas del loop:

```php
$response = $agent->chat('Tu pregunta');

$stats = $agent->getReActStatistics();
// Retorna:
// [
//     'total_steps' => 4,
//     'steps_by_type' => ['thought' => 0, 'action' => 2, 'observation' => 2, 'final' => 1],
//     'total_tool_calls' => 2,
//     'total_duration_ms' => 1234.56,
//     'tokens' => ['input' => 500, 'output' => 200, 'total' => 700],
//     'reached_max_steps' => false,
// ]
```

### Seguimiento de Tiempos y Tokens por Paso

Cada `ReActStep` ahora incluye informacion de tiempo y tokens:

```php
foreach ($agent->getReActSteps() as $step) {
    echo "Paso {$step->getStepNumber()}: {$step->getType()}\n";

    // Info de tiempo
    if ($step->getDurationMs()) {
        echo "  Duracion: {$step->getDurationMs()}ms\n";
    }

    // Uso de tokens
    if ($step->getTotalTokens()) {
        echo "  Tokens: {$step->getInputTokens()} entrada, {$step->getOutputTokens()} salida\n";
    }

    // Representacion detallada en string
    echo $step->toDetailedString() . "\n";
}
```
