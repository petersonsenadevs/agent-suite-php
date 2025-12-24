# Ejemplos de AgentPHP SDK

Esta guia describe todos los ejemplos disponibles en el SDK, organizados por categoria.

## Estructura de Ejemplos

```
examples/
├── legacy/                    # Ejemplos standalone (PHP puro)
│   ├── basic/                 # Agentes basicos
│   ├── tools/                 # Herramientas
│   ├── streaming/             # Streaming
│   ├── middleware/            # Middleware
│   ├── agentic/               # ReAct y agentes avanzados
│   ├── multi-agent/           # Orquestacion multi-agente
│   ├── human-loop/            # Aprobacion humana
│   ├── tracing/               # Trazabilidad
│   └── dashboard/             # Integracion dashboard
├── laravel/                   # Ejemplos para Laravel
└── todo-agent.php             # Ejemplo completo de agente TODO
```

---

## Ejemplos Basicos

### 1. Agente OpenAI Simple

**Archivo:** `examples/legacy/basic/openai-agent.php`

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI($_ENV['OPENAI_API_KEY'], 'gpt-4o')
    ->withSystemPrompt('Eres un asistente amable.')
    ->build();

$response = $agent->chat('Hola, como estas?');
echo $response->getContent();
```

### 2. Multiples Proveedores

**Archivo:** `examples/legacy/basic/all-providers.php`

Demuestra como usar diferentes proveedores LLM:

- OpenAI (GPT-4, GPT-3.5)
- Anthropic (Claude 3)
- Google (Gemini)
- Ollama (local)
- Groq (alta velocidad)

```php
// OpenAI
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->build();

// Anthropic
$agent = AgentBuilder::create()
    ->withAnthropic($apiKey, 'claude-3-sonnet-20240229')
    ->build();

// Google
$agent = AgentBuilder::create()
    ->withGoogle($apiKey, 'gemini-1.5-pro')
    ->build();

// Ollama (local)
$agent = AgentBuilder::create()
    ->withOllama('llama3', 'http://localhost:11434')
    ->build();

// Groq
$agent = AgentBuilder::create()
    ->withGroq($apiKey, 'llama-3.1-70b-versatile')
    ->build();
```

### 3. Google Interactions (Estado)

**Archivo:** `examples/legacy/basic/google-interactions-agent.php`

API de Google con conversaciones con estado:

```php
$agent = AgentBuilder::create()
    ->withGoogleInteractions($apiKey, 'gemini-2.0-flash')
    ->build();

// Habilitar modo con estado
$provider = $agent->getProvider();
$provider->withStatefulMode(true);

// La conversacion mantiene contexto automaticamente
$agent->chat('Mi nombre es Carlos');
$agent->chat('Como me llamo?'); // Recuerda el nombre
```

### 4. AgentBuilder Completo

**Archivo:** `examples/legacy/basic/agent-builder-complete.php`

Todas las opciones de configuracion:

```php
$agent = AgentBuilder::create()
    // Proveedor
    ->withOpenAI($apiKey, 'gpt-4o')

    // Configuracion basica
    ->withName('AsistenteCompleto')
    ->withSystemPrompt('Eres un experto en PHP.')
    ->withTemperature(0.7)
    ->withMaxTokens(2000)
    ->withMaxIterations(10)
    ->withTimeout(60)

    // Herramientas
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
    ])

    // Memoria
    ->withSlidingWindowMemory(8000)

    // Middleware
    ->withLogging($logger)
    ->withRetry(3, 1000, 2.0)
    ->withRateLimit(60, 60)

    // Debug
    ->withVerbose(true, 2)

    // Construir
    ->build();
```

---

## Ejemplos de Herramientas

### 1. Herramientas Basicas

**Archivo:** `examples/legacy/tools/basic-tools.php`

```php
class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresion a calcular'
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
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new CalculatorTool()])
    ->build();

$response = $agent->chat('Cuanto es 15 * 8 + 32?');
```

### 2. Herramienta de Base de Datos

**Archivo:** `examples/legacy/tools/database-tool.php`

```php
class DatabaseQueryTool extends AbstractTool
{
    protected string $name = 'database_query';
    protected string $description = 'Ejecuta consultas SQL de solo lectura';

    protected function handle(array $arguments): mixed
    {
        $pdo = new PDO($this->dsn);
        $stmt = $pdo->query($arguments['query']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
```

### 3. Herramienta de API

**Archivo:** `examples/legacy/tools/api-tool.php`

```php
class WeatherApiTool extends AbstractTool
{
    protected string $name = 'get_weather';
    protected string $description = 'Obtiene el clima actual de una ciudad';

    protected function handle(array $arguments): mixed
    {
        $city = $arguments['city'];
        $response = file_get_contents(
            "https://api.weather.com/v1/current?city={$city}"
        );
        return json_decode($response, true);
    }
}
```

### 4. Herramientas de Archivos

**Archivo:** `examples/legacy/tools/file-tools.php`

```php
class ReadFileTool extends AbstractTool
{
    protected string $name = 'read_file';
    protected string $description = 'Lee el contenido de un archivo';

    protected function handle(array $arguments): mixed
    {
        $path = $arguments['path'];
        if (!file_exists($path)) {
            throw new \Exception("Archivo no encontrado: $path");
        }
        return file_get_contents($path);
    }
}

class WriteFileTool extends AbstractTool
{
    protected string $name = 'write_file';
    protected string $description = 'Escribe contenido a un archivo';

    protected function handle(array $arguments): mixed
    {
        file_put_contents($arguments['path'], $arguments['content']);
        return ['success' => true, 'path' => $arguments['path']];
    }
}
```

---

## Ejemplos de Streaming

### 1. Streaming en CLI

**Archivo:** `examples/legacy/streaming/cli-streaming.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->build();

$stream = $agent->chatStream('Cuentame una historia larga');

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo $chunk->getContent();
        flush();
    }
}

// Obtener respuesta final con usage
$response = $stream->getResponse();
echo "\nTokens: " . $response->getUsage()->getTotalTokens();
```

### 2. Streaming SSE (Server-Sent Events)

**Archivo:** `examples/legacy/streaming/sse-streaming.php`

```php
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');

$stream = $agent->chatStream($input);

foreach ($stream->getChunks() as $chunk) {
    if ($chunk->hasContent()) {
        echo "data: " . json_encode([
            'content' => $chunk->getContent()
        ]) . "\n\n";
        ob_flush();
        flush();
    }
}

echo "data: [DONE]\n\n";
```

### 3. Streaming AJAX

**Archivo:** `examples/legacy/streaming/ajax-streaming.php`

Ejemplo completo con frontend JavaScript para streaming via AJAX.

---

## Ejemplos de Middleware

### 1. Retry con Backoff

**Archivo:** `examples/legacy/middleware/retry-middleware.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withRetry(
        3,      // Intentos maximos
        1000,   // Delay inicial (ms)
        2.0     // Multiplicador exponencial
    )
    ->build();
```

### 2. Rate Limiting

**Archivo:** `examples/legacy/middleware/rate-limit-middleware.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withRateLimit(
        60,  // Requests maximos
        60   // Ventana en segundos
    )
    ->build();
```

### 3. Cache

**Archivo:** `examples/legacy/middleware/cache-middleware.php`

```php
use Psr\SimpleCache\CacheInterface;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withCache($psr16Cache, 3600) // TTL 1 hora
    ->build();
```

### 4. Logging

**Archivo:** `examples/legacy/middleware/logging-middleware.php`

```php
use Psr\Log\LoggerInterface;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withLogging($psr3Logger, 'debug')
    ->build();
```

---

## Ejemplos de Agentes ReAct

### 1. ReAct Basico

**Archivo:** `examples/legacy/agentic/react-agent.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool(), new CalculatorTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Callbacks para observar el razonamiento
$agent->onThought(function ($step, $thought) {
    echo "PENSANDO: $thought\n";
});

$agent->onAction(function ($step, $response) {
    foreach ($response->getToolCalls() as $call) {
        echo "ACCION: {$call->getName()}\n";
    }
});

$agent->onObservation(function ($step, $results) {
    echo "OBSERVACION: " . count($results) . " resultados\n";
});

$agent->onFinal(function ($step) {
    echo "RESPUESTA FINAL\n";
});

$response = $agent->chat('Busca el PIB de Francia y calcula el 15%');
```

### 2. ReAct Interactivo

**Archivo:** `examples/legacy/agentic/react-interactive.php`

Loop interactivo de terminal con agente ReAct.

### 3. ReAct con Verbose

**Archivo:** `examples/legacy/agentic/react-verbose-agent.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([...])
    ->withReActMode(true)
    ->withVerbose(true, 3) // Nivel 3 = detallado
    ->build();
```

### 4. Thought Provider Separado

**Archivo:** `examples/legacy/agentic/thought-provider.php`

Usar un modelo diferente (mas barato) para razonamiento:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withReActMode(true)
    ->withThoughtProvider(
        OpenAIProvider::create($apiKey, 'gpt-4o-mini')
    )
    ->build();
```

### 5. ReAct Completo con Todos los Callbacks

**Archivo:** `examples/legacy/agentic/react-complete-example.php`

Ejemplo completo con todos los callbacks disponibles:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WikiSearchTool(), new CalculatorTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Callback inicio del loop
$agent->onLoopStart(function (string $input, int $maxSteps) {
    echo "Iniciando con max $maxSteps pasos\n";
});

// Callback de pensamiento
$agent->onThought(function (int $step, ?string $thought, ?Response $response) {
    echo "Paso $step - Pensando: $thought\n";
});

// Callback de accion
$agent->onAction(function (int $step, Response $response) {
    foreach ($response->getToolCalls() as $call) {
        echo "Paso $step - Usando: {$call->getName()}\n";
    }
});

// Callback de observacion
$agent->onObservation(function (int $step, array $results) {
    echo "Paso $step - Observando " . count($results) . " resultados\n";
});

// Callback de respuesta final
$agent->onFinal(function (ReActStep $step, ?Response $response) {
    echo "Respuesta final en paso {$step->getStepNumber()}\n";
    if ($step->reachedMaxSteps()) {
        echo "Se alcanzo el maximo de pasos\n";
    }
});

// Callback paso completado
$agent->onStepComplete(function (ReActStep $step, ?Response $response) {
    $duration = $step->getDurationMs();
    echo "Paso {$step->getStepNumber()} completado en {$duration}ms\n";
});

// Callback fin del loop
$agent->onLoopEnd(function (array $steps, Response $response) {
    echo "Loop completado con " . count($steps) . " pasos\n";
});

$response = $agent->chat('Compara el PIB de Francia y Alemania');

// Obtener estadisticas
$stats = $agent->getReActStatistics();
print_r($stats);
```

---

## Ejemplos Multi-Agente

### 1. Round Robin

**Archivo:** `examples/legacy/multi-agent/01-basic-round-robin.php`

```php
$orchestrator = MultiAgentOrchestrator::create('balancer')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN);

$orchestrator->registerMany([
    'agent1' => $agent1,
    'agent2' => $agent2,
    'agent3' => $agent3,
]);

// Distribuye solicitudes secuencialmente
$orchestrator->chat('Mensaje 1'); // -> agent1
$orchestrator->chat('Mensaje 2'); // -> agent2
$orchestrator->chat('Mensaje 3'); // -> agent3
$orchestrator->chat('Mensaje 4'); // -> agent1
```

### 2. Clasificador Inteligente

**Archivo:** `examples/legacy/multi-agent/02-classifier-routing.php`

```php
$orchestrator = MultiAgentOrchestrator::create('router')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

$orchestrator->setClassifier(function (string $input): string {
    $input = strtolower($input);

    if (str_contains($input, 'precio') || str_contains($input, 'comprar')) {
        return 'ventas';
    }
    if (str_contains($input, 'error') || str_contains($input, 'ayuda')) {
        return 'soporte';
    }
    return 'general';
});

$orchestrator->register($agentVentas, 'ventas', ['ventas']);
$orchestrator->register($agentSoporte, 'soporte', ['soporte']);
$orchestrator->register($agentGeneral, 'general', ['general']);
```

### 3. Pipeline Secuencial

**Archivo:** `examples/legacy/multi-agent/03-sequential-pipeline.php`

```php
$orchestrator = MultiAgentOrchestrator::create('pipeline')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

$orchestrator->registerMany([
    'analizador' => $agentAnaliza,
    'resumidor' => $agentResume,
    'traductor' => $agentTraduce,
]);

// Cada agente procesa la salida del anterior
$responses = $orchestrator->chatSequential($textoLargo);
$resultadoFinal = end($responses)->getContent();
```

### 4. Comparacion Paralela

**Archivo:** `examples/legacy/multi-agent/04-parallel-comparison.php`

```php
$orchestrator = MultiAgentOrchestrator::create('comparador')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$orchestrator->registerMany([
    'gpt4' => $agentGPT4,
    'claude' => $agentClaude,
    'gemini' => $agentGemini,
]);

// Todos procesan la misma entrada simultaneamente
$responses = $orchestrator->chatParallel('Explica la teoria de la relatividad');

foreach ($responses as $model => $response) {
    echo "=== $model ===\n";
    echo $response->getContent() . "\n\n";
}
```

### 5. Equipo de Agentes

**Archivo:** `examples/legacy/multi-agent/05-agent-team.php`

Colaboracion entre agentes especializados.

### 6. Workflow de Agentes

**Archivo:** `examples/legacy/multi-agent/06-agent-workflow.php`

Flujo de trabajo con handoffs entre agentes.

### 7. Sistema Completo de Soporte al Cliente

**Archivo:** `examples/legacy/multi-agent/08-complete-customer-support.php`

Sistema completo de soporte con clasificador inteligente:

```php
// Crear agentes especializados
$salesAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('agente-ventas')
    ->withTools([new ProductSearchTool(), new PriceCheckTool()])
    ->build();

$supportAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('agente-soporte')
    ->withTools([new DiagnosticTool(), new TicketTool()])
    ->build();

$generalAgent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('agente-general')
    ->build();

// Crear orquestador con clasificador
$orchestrator = MultiAgentOrchestrator::create('customer-support')
    ->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

$orchestrator->register($salesAgent, 'ventas', ['ventas', 'precio']);
$orchestrator->register($supportAgent, 'soporte', ['error', 'problema']);
$orchestrator->register($generalAgent, 'general', ['general']);

// Clasificador inteligente
$orchestrator->setClassifier(function (string $input): string {
    $input = strtolower($input);

    $salesKeywords = ['precio', 'comprar', 'producto', 'oferta'];
    $supportKeywords = ['error', 'problema', 'no funciona', 'ayuda'];

    foreach ($salesKeywords as $keyword) {
        if (str_contains($input, $keyword)) return 'ventas';
    }
    foreach ($supportKeywords as $keyword) {
        if (str_contains($input, $keyword)) return 'soporte';
    }

    return 'general';
});

// Callbacks para monitoreo
$orchestrator->on('after_route', function ($input, $response, $agentName) {
    echo "Enrutado a: $agentName\n";
});

// Usar el sistema
$response = $orchestrator->chat('Quiero ver laptops'); // -> ventas
$response = $orchestrator->chat('Mi app no funciona'); // -> soporte
$response = $orchestrator->chat('Cual es el horario?'); // -> general
```

---

## Ejemplos de Human Loop

### 1. Aprobacion Basica

**Archivo:** `examples/legacy/human-loop/basic-approval.php`

```php
use AgentPHP\HumanLoop\ConsoleApprovalHandler;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new DangerousTool()])
    ->withHumanApproval(new ConsoleApprovalHandler())
    ->build();

// El agente pedira aprobacion antes de ejecutar herramientas
$response = $agent->chat('Ejecuta la accion peligrosa');
```

### 2. Aprobacion por Politicas

**Archivo:** `examples/legacy/human-loop/policy-based-approval.php`

```php
$handler = new PolicyBasedApprovalHandler([
    'calculator' => ApprovalPolicy::AUTO_APPROVE,
    'delete_file' => ApprovalPolicy::ALWAYS_ASK,
    'send_email' => ApprovalPolicy::ASK_FIRST_TIME,
]);

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([...])
    ->withHumanApproval($handler)
    ->build();
```

### 3. Aprobacion con Timeout

**Archivo:** `examples/legacy/human-loop/timeout-approval.php`

---

## Ejemplos de Tracing

### 1. Tracing Basico

**Archivo:** `examples/legacy/tracing/01-basic-tracing.php`

```php
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\Exporters\ConsoleExporter;

$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter());

// Crear span manual
$span = $tracer->startTrace('mi-operacion', Span::KIND_INTERNAL);
$span->setAttribute('custom', 'value');

// Tu logica...

$tracer->endSpan($span);
$tracer->flush();
```

### 2. Tracing con Agente

**Archivo:** `examples/legacy/tracing/02-agent-tracing.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTracing(
        'http://localhost:4000',
        'aphp_sk_api_key'
    )
    ->build();

// Las trazas se capturan automaticamente
$agent->chat('Hola');
```

### 3. Tracing Interactivo con Sesiones

**Archivo:** `examples/legacy/tracing/03-interactive-tracing.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTracing($dashboardUrl, $apiKey)
    ->build();

$tracer = Tracer::getInstance();
$tracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

$agentTracer = $agent->getAgentTracer();

// Iniciar sesion
$agentTracer->startSession();

while (true) {
    $input = readline("Tu: ");
    if ($input === '/exit') break;

    $response = $agent->chat($input);
    echo "Agent: " . $response->getContent() . "\n";

    $tracer->flush();
}

// Cerrar sesion
$agentTracer->endSession();
```

### 4. Dashboard Completo

**Archivo:** `examples/legacy/dashboard/full-agent-example.php`

Ejemplo completo con integracion al dashboard, herramientas, y sesiones.

---

## Ejemplos de Debug

### 1. Modo Verbose

**Archivo:** `examples/legacy/debug/verbose-mode.php`

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withVerbose(true, 3) // Nivel 3 = maximo detalle
    ->withDebugMode(true)
    ->build();
```

Niveles de verbose:
- **1 (minimal)**: Indicadores basicos
- **2 (normal)**: Detalles de operaciones
- **3 (detailed)**: Todo incluyendo payloads

---

## Ejemplos Laravel

Los ejemplos de Laravel estan en `examples/laravel/`:

### Controllers

- `AgentController.php` - Controller basico
- `ChatController.php` - Controller de chat
- `StreamingController.php` - Streaming SSE
- `ToolsController.php` - Uso de herramientas
- `ApprovalController.php` - Human loop
- `OllamaController.php` - Ollama
- `GroqController.php` - Groq

### Services

- `AgentService.php` - Servicio de agente

### Config

- `config/agent.php` - Configuracion publicable

### Rutas

- `routes/api.php` - Rutas de ejemplo

---

## Como Ejecutar los Ejemplos

### 1. Configurar Variables de Entorno

```bash
cp .env.example .env

# Editar .env con tus API keys
OPENAI_API_KEY=sk-...
ANTHROPIC_API_KEY=sk-ant-...
GOOGLE_API_KEY=...
```

### 2. Instalar Dependencias

```bash
composer install
```

### 3. Ejecutar un Ejemplo

```bash
php examples/legacy/basic/openai-agent.php
```

---

## Ver Tambien

- [Guia de Inicio Rapido](../guides/QUICK_START.md)
- [Guia de Tracing](../guides/TRACING.md)
- [API de Core](../api/CORE.md)
- [API de Tools](../api/TOOLS.md)
