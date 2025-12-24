<?php

declare(strict_types=1);

/**
 * Ejemplo 03: Tracing Interactivo por Terminal
 *
 * Este ejemplo crea un agente interactivo que puedes usar desde la terminal
 * para probar el sistema de trazabilidad. Muestra en tiempo real:
 * - Cuándo se crean los spans
 * - Qué datos se capturan
 * - Cómo se envían al backend (HTTP o consola)
 *
 * Run: php examples/legacy/tracing/03-interactive-tracing.php
 *
 * @package AgentPHP\Examples\Tracing
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\Response;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\Exporters\ConsoleExporter;
use AgentPHP\Tracing\Exporters\JsonExporter;
use AgentPHP\Tracing\Exporters\HttpExporter;

// =============================================================================
// CONFIGURACIÓN
// =============================================================================


$config = [
    // Provider settings
    'provider' => 'openai',
    'api_key' => $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: 'your-api-key-here',
    'model' => 'gpt-4',

    // Dashboard settings (required for auto-registration)
    'dashboard_url' => $_ENV['AGENTPHP_DASHBOARD_URL'] ?? getenv('AGENTPHP_DASHBOARD_URL') ?: 'http://localhost:4000',
    'dashboard_api_key' => $_ENV['AGENTPHP_API_KEY'] ?? getenv('AGENTPHP_API_KEY') ?: 'aphp_sk_your_api_key_here',

    // Agent settings
    'agent_name' => 'TestInteractivo2',  
    'project' => 'e-commerce-support',
    'environment' => 'development',
    'version' => '2.1.0',
    'description' => 'Customer support agent with knowledge base, order management, and refund processing.',

    // Tracing mode: 'console', 'json', 'http', 'all'
    'tracing_mode' => $_ENV['TRACING_MODE'] ?? getenv('TRACING_MODE') ?: 'console',
];

// =============================================================================
// HERRAMIENTAS DE EJEMPLO
// =============================================================================

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza operaciones matemáticas básicas';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'operation' => [
                'type' => 'string',
                'enum' => ['add', 'subtract', 'multiply', 'divide'],
                'description' => 'La operación a realizar',
            ],
            'a' => [
                'type' => 'number',
                'description' => 'Primer número',
            ],
            'b' => [
                'type' => 'number',
                'description' => 'Segundo número',
            ],
        ],
        'required' => ['operation', 'a', 'b'],
    ];

    public function handle(array $arguments): mixed
    {
        $a = $arguments['a'];
        $b = $arguments['b'];

        $result = match ($arguments['operation']) {
            'add' => $a + $b,
            'subtract' => $a - $b,
            'multiply' => $a * $b,
            'divide' => $b != 0 ? $a / $b : 'Error: División por cero',
            default => 'Operación no soportada',
        };

        return [
            'operation' => $arguments['operation'],
            'a' => $a,
            'b' => $b,
            'result' => $result,
        ];
    }
}

class WeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Obtiene el clima actual de una ciudad';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'city' => [
                'type' => 'string',
                'description' => 'Nombre de la ciudad',
            ],
        ],
        'required' => ['city'],
    ];

    public function handle(array $arguments): mixed
    {
        // Simular delay de API
        usleep(100000);

        $weatherData = [
            'Madrid' => ['temp' => 18, 'condition' => 'Soleado', 'humidity' => 45],
            'London' => ['temp' => 12, 'condition' => 'Nublado', 'humidity' => 75],
            'Tokyo' => ['temp' => 22, 'condition' => 'Parcialmente nublado', 'humidity' => 60],
            'New York' => ['temp' => 15, 'condition' => 'Lluvioso', 'humidity' => 80],
            'Paris' => ['temp' => 14, 'condition' => 'Despejado', 'humidity' => 55],
            'Berlin' => ['temp' => 10, 'condition' => 'Frío', 'humidity' => 65],
        ];

        $city = $arguments['city'];
        $data = $weatherData[$city] ?? [
            'temp' => rand(5, 30),
            'condition' => 'Desconocido',
            'humidity' => rand(30, 90),
        ];

        return [
            'city' => $city,
            'temperature' => $data['temp'] . '°C',
            'condition' => $data['condition'],
            'humidity' => $data['humidity'] . '%',
            'timestamp' => date('Y-m-d H:i:s'),
        ];
    }
}

class DateTimeTool extends AbstractTool
{
    protected string $name = 'datetime';
    protected string $description = 'Obtiene la fecha y hora actual';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'timezone' => [
                'type' => 'string',
                'description' => 'Zona horaria (ej: America/New_York, Europe/Madrid)',
                'default' => 'UTC',
            ],
            'format' => [
                'type' => 'string',
                'description' => 'Formato de salida',
                'enum' => ['full', 'date', 'time', 'iso8601'],
                'default' => 'full',
            ],
        ],
        'required' => [],
    ];

    public function handle(array $arguments): mixed
    {
        $timezone = $arguments['timezone'] ?? 'UTC';
        $format = $arguments['format'] ?? 'full';

        try {
            $tz = new DateTimeZone($timezone);
            $dt = new DateTime('now', $tz);
        } catch (Exception $e) {
            return ['error' => 'Zona horaria inválida: ' . $timezone];
        }

        $formatString = match ($format) {
            'date' => 'Y-m-d',
            'time' => 'H:i:s',
            'iso8601' => 'c',
            default => 'l, d F Y H:i:s T',
        };

        return [
            'datetime' => $dt->format($formatString),
            'timezone' => $timezone,
            'format' => $format,
        ];
    }
}

// =============================================================================
// CUSTOM CONSOLE EXPORTER CON MÁS DETALLE
// =============================================================================

class VerboseConsoleExporter extends ConsoleExporter
{
    private bool $showPayload;

    public function __construct(bool $showPayload = true)
    {
        parent::__construct(self::FORMAT_DETAILED, true);
        $this->showPayload = $showPayload;
    }

    public function export(Span $span): void
    {
        echo "\n";
        echo "\033[1;36m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
        echo "\033[1;36m║                    SPAN EXPORTADO                                 ║\033[0m\n";
        echo "\033[1;36m╚══════════════════════════════════════════════════════════════════╝\033[0m\n";

        $this->printSpanDetails($span);

        if ($this->showPayload) {
            $this->printPayload($span);
        }

        echo "\n";
    }

    public function exportBatch(array $spans): void
    {
        echo "\n";
        echo "\033[1;35m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
        echo "\033[1;35m║               BATCH DE " . str_pad(count($spans) . " SPANS", 20) . "                        ║\033[0m\n";
        echo "\033[1;35m╚══════════════════════════════════════════════════════════════════╝\033[0m\n";

        foreach ($spans as $i => $span) {
            echo "\n\033[1;33m--- Span " . ($i + 1) . "/" . count($spans) . " ---\033[0m\n";
            $this->printSpanDetails($span);
        }

        echo "\n";
    }

    private function printSpanDetails(Span $span): void
    {
        $context = $span->getContext();
        $status = $span->getStatus();
        $statusColor = $status === Span::STATUS_OK ? '32' : ($status === Span::STATUS_ERROR ? '31' : '33');

        echo "\033[1;37mNombre:\033[0m      {$span->getName()}\n";
        echo "\033[1;37mTipo:\033[0m        {$span->getKind()}\n";
        echo "\033[1;37mTrace ID:\033[0m    {$context->getTraceId()}\n";
        echo "\033[1;37mSpan ID:\033[0m     {$context->getSpanId()}\n";

        if ($context->getParentSpanId()) {
            echo "\033[1;37mParent ID:\033[0m   {$context->getParentSpanId()}\n";
        }

        echo "\033[1;37mEstado:\033[0m      \033[{$statusColor}m{$status}\033[0m\n";
        echo "\033[1;37mDuración:\033[0m    " . round($span->getDurationMs(), 2) . "ms\n";

        // Mostrar atributos importantes
        $attrs = $span->getAttributes();
        if (!empty($attrs)) {
            echo "\n\033[1;34mAtributos:\033[0m\n";
            foreach ($attrs as $key => $value) {
                $displayValue = is_array($value) ? json_encode($value) : $value;
                if (strlen((string)$displayValue) > 80) {
                    $displayValue = substr((string)$displayValue, 0, 77) . '...';
                }
                echo "  \033[36m{$key}:\033[0m {$displayValue}\n";
            }
        }

        // Mostrar eventos
        $events = $span->getEvents();
        if (!empty($events)) {
            echo "\n\033[1;34mEventos:\033[0m\n";
            foreach ($events as $event) {
                echo "  \033[33m[{$event['name']}]\033[0m @ " . date('H:i:s', (int)$event['timestamp']) . "\n";
            }
        }

        // Mostrar info LLM si existe
        if ($span->getProvider() || $span->getModel()) {
            echo "\n\033[1;34mLLM Info:\033[0m\n";
            if ($span->getProvider()) {
                echo "  Provider: {$span->getProvider()}\n";
            }
            if ($span->getModel()) {
                echo "  Model: {$span->getModel()}\n";
            }
            $inputTokens = $span->getAttribute('llm.input_tokens');
            $outputTokens = $span->getAttribute('llm.output_tokens');
            if ($inputTokens || $outputTokens) {
                echo "  Tokens: {$inputTokens} in / {$outputTokens} out\n";
            }
        }
    }

    private function printPayload(Span $span): void
    {
        echo "\n\033[1;34mPayload JSON (lo que se enviaría al backend):\033[0m\n";

        $payload = [
            'id' => $span->getContext()->getSpanId(),
            'trace_id' => $span->getContext()->getTraceId(),
            'parent_span_id' => $span->getContext()->getParentSpanId(),
            'name' => $span->getName(),
            'kind' => $span->getKind(),
            'start_time_ns' => (int)($span->getStartTime() * 1e9),
            'end_time_ns' => (int)(($span->getEndTime() ?? microtime(true)) * 1e9),
            'status' => $span->getStatus(),
            'attributes' => $span->getAttributes(),
        ];

        if ($span->getProvider() || $span->getModel()) {
            $payload['llm'] = [
                'provider' => $span->getProvider(),
                'model' => $span->getModel(),
                'input_tokens' => $span->getAttribute('llm.input_tokens'),
                'output_tokens' => $span->getAttribute('llm.output_tokens'),
            ];
        }

        echo "\033[90m" . json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\033[0m\n";
    }
}

// =============================================================================
// FUNCIONES DE UTILIDAD
// =============================================================================

function printHeader(): void
{
    echo "\033[2J\033[H"; // Limpiar pantalla
    echo "\033[1;32m";
    echo "╔══════════════════════════════════════════════════════════════════════════════╗\n";
    echo "║                                                                              ║\n";
    echo "║   █████╗  ██████╗ ███████╗███╗   ██╗████████╗██████╗ ██╗  ██╗██████╗         ║\n";
    echo "║  ██╔══██╗██╔════╝ ██╔════╝████╗  ██║╚══██╔══╝██╔══██╗██║  ██║██╔══██╗        ║\n";
    echo "║  ███████║██║  ███╗█████╗  ██╔██╗ ██║   ██║   ██████╔╝███████║██████╔╝        ║\n";
    echo "║  ██╔══██║██║   ██║██╔══╝  ██║╚██╗██║   ██║   ██╔═══╝ ██╔══██║██╔═══╝         ║\n";
    echo "║  ██║  ██║╚██████╔╝███████╗██║ ╚████║   ██║   ██║     ██║  ██║██║             ║\n";
    echo "║  ╚═╝  ╚═╝ ╚═════╝ ╚══════╝╚═╝  ╚═══╝   ╚═╝   ╚═╝     ╚═╝  ╚═╝╚═╝             ║\n";
    echo "║                                                                              ║\n";
    echo "║                    Interactive Tracing Demo                                  ║\n";
    echo "║                                                                              ║\n";
    echo "╚══════════════════════════════════════════════════════════════════════════════╝\n";
    echo "\033[0m\n";
}

function printHelp(): void
{
    echo "\n\033[1;33mComandos disponibles:\033[0m\n";
    echo "  \033[36m/help\033[0m      - Muestra esta ayuda\n";
    echo "  \033[36m/stats\033[0m     - Muestra estadísticas del tracer\n";
    echo "  \033[36m/session\033[0m   - Muestra info de la sesión actual (trace_id compartido)\n";
    echo "  \033[36m/last\033[0m      - Muestra la última traza completada\n";
    echo "  \033[36m/flush\033[0m     - Fuerza el envío de trazas pendientes\n";
    echo "  \033[36m/reset\033[0m     - Reinicia la conversación (nueva sesión)\n";
    echo "  \033[36m/mode\033[0m      - Cambia el modo de visualización de tracing\n";
    echo "  \033[36m/exit\033[0m      - Salir (cierra sesión y envía trazas)\n";
    echo "\n\033[1;33mSobre las sesiones:\033[0m\n";
    echo "  Todos los mensajes de una sesión comparten el mismo trace_id.\n";
    echo "  En el dashboard, aparecerán agrupados bajo una misma traza.\n";
    echo "\n\033[1;33mEjemplos de preguntas:\033[0m\n";
    echo "  - \"¿Cuánto es 125 * 48?\"\n";
    echo "  - \"¿Qué clima hace en Madrid?\"\n";
    echo "  - \"¿Qué hora es en Tokyo?\"\n";
    echo "  - \"Calcula 100/4 y dime el clima en Paris\"\n";
    echo "\n";
}

function printStats(Tracer $tracer): void
{
    $stats = $tracer->getStats();

    echo "\n\033[1;34m╔════════════════════════════════════╗\033[0m\n";
    echo "\033[1;34m║        Estadísticas del Tracer     ║\033[0m\n";
    echo "\033[1;34m╚════════════════════════════════════╝\033[0m\n";
    echo "  Servicio:         {$stats['service_name']}\n";
    echo "  Habilitado:       " . ($stats['enabled'] ? "\033[32mSí\033[0m" : "\033[31mNo\033[0m") . "\n";
    echo "  Spans activos:    {$stats['active_spans']}\n";
    echo "  Spans pendientes: {$stats['pending_spans']}\n";
    echo "  Exportadores:     {$stats['exporters']}\n";
    echo "\n";
}

function printLastTrace(Tracer $tracer): void
{
    $lastTrace = $tracer->getLastTrace();

    if ($lastTrace === null) {
        echo "\n\033[33mNo hay trazas completadas aún.\033[0m\n\n";
        return;
    }

    echo "\n\033[1;34m╔════════════════════════════════════╗\033[0m\n";
    echo "\033[1;34m║          Última Traza              ║\033[0m\n";
    echo "\033[1;34m╚════════════════════════════════════╝\033[0m\n";
    echo "  Nombre:     {$lastTrace->getName()}\n";
    echo "  Trace ID:   {$lastTrace->getContext()->getTraceId()}\n";
    echo "  Duración:   " . round($lastTrace->getDurationMs(), 2) . "ms\n";
    echo "  Estado:     {$lastTrace->getStatus()}\n";

    $children = $lastTrace->getChildren();
    if (!empty($children)) {
        echo "  Hijos:      " . count($children) . " spans\n";
        echo "\n  \033[1;33mÁrbol de spans:\033[0m\n";
        printSpanTree($lastTrace, '  ');
    }
    echo "\n";
}

function printSpanTree(Span $span, string $indent = ''): void
{
    $icon = match ($span->getKind()) {
        Span::KIND_AGENT => '🤖',
        Span::KIND_LLM => '🧠',
        Span::KIND_TOOL => '🔧',
        Span::KIND_INTERNAL => '⚙️',
        default => '📦',
    };

    $status = $span->getStatus() === Span::STATUS_OK ? "\033[32m✓\033[0m" : "\033[31m✗\033[0m";
    $duration = round($span->getDurationMs(), 2);

    echo "{$indent}├─ {$status} {$icon} [{$span->getKind()}] {$span->getName()} ({$duration}ms)\n";

    foreach ($span->getChildren() as $child) {
        printSpanTree($child, $indent . '│  ');
    }
}

// =============================================================================
// CONFIGURAR TRACER
// =============================================================================

printHeader();

echo "\033[1;37mConfigurando sistema de trazabilidad...\033[0m\n\n";

// =============================================================================
// CREAR AGENTE
// =============================================================================

if (empty($config['api_key'])) {
    echo "\033[31m╔════════════════════════════════════════════════════════════════╗\033[0m\n";
    echo "\033[31m║  ERROR: OPENAI_API_KEY no configurado                          ║\033[0m\n";
    echo "\033[31m║                                                                 ║\033[0m\n";
    echo "\033[31m║  Configura la variable de entorno:                             ║\033[0m\n";
    echo "\033[31m║    export OPENAI_API_KEY=tu-api-key                            ║\033[0m\n";
    echo "\033[31m╚════════════════════════════════════════════════════════════════╝\033[0m\n";
    exit(1);
}

echo "\033[1;37mCreando agente con herramientas...\033[0m\n";

$agent = AgentBuilder::create()
    ->withOpenAI($config['api_key'], $config['model'])
    ->withName($config['agent_name'])
    ->withSystemPrompt(
        'Eres un asistente interactivo útil. Puedes realizar cálculos matemáticos, ' .
        'consultar el clima de ciudades y obtener la fecha/hora en diferentes zonas horarias. ' .
        'Responde siempre en español de forma concisa y amigable.'
    )
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
        new DateTimeTool(),
    ])
    ->withTemperature(0.7)
    ->withMaxTokens(500)
    ->withTracing(
        $config['dashboard_url'],
        $config['dashboard_api_key'],
        [
            'project' => $config['project'],
            'environment' => $config['environment'],
            'version' => $config['version'],
            'description' => $config['description'],
            'tags' => ['interactive', 'demo', 'tracing-test'],
        ]
    )
    ->build();

echo "\033[32m✓ Agente creado exitosamente\033[0m\n";
echo "  Nombre: {$config['agent_name']}\n";
echo "  Modelo: {$config['model']}\n";
echo "  Herramientas: calculator, weather, datetime\n";

// =============================================================================
// CONFIGURAR EXPORTADORES DE TRACING
// =============================================================================

// Obtener el tracer global
$tracer = Tracer::getInstance();

// Verificar cuántos exportadores hay después del build()
// Si el DashboardClient falló en registrar, habrá 0 exportadores
$stats = $tracer->getStats();
echo "\n\033[1;34mVerificando tracing...\033[0m\n";
echo "  Exportadores configurados por build(): {$stats['exporters']}\n";

// Si no hay exportadores (registro al dashboard falló), agregar HttpExporter manualmente
if ($stats['exporters'] === 0) {
    echo "\033[33m  ⚠ Registro al dashboard falló o no hay exportadores.\033[0m\n";
    echo "\033[33m  Configurando HttpExporter manualmente...\033[0m\n";

    $httpExporter = new HttpExporter([
        'endpoint' => rtrim($config['dashboard_url'], '/') . '/api/v1/traces/ingest',
        'api_key' => $config['dashboard_api_key'],
        'agent_id' => $config['agent_name'],
        'batch_size' => 10,
        'timeout' => 30,
        'global_tags' => [
            'project' => $config['project'],
            'environment' => $config['environment'],
            'version' => $config['version'],
        ],
    ]);
    $tracer->addExporter($httpExporter);
    echo "\033[32m  ✓ HttpExporter agregado\033[0m\n";
} else {
    echo "\033[32m  ✓ HttpExporter ya configurado por DashboardClient\033[0m\n";
}

// Agregar exportador de consola según el modo
$tracingMode = strtolower($config['tracing_mode'] ?? 'console');
echo "\nModo de visualización local: \033[1;36m{$tracingMode}\033[0m\n";

switch ($tracingMode) {
    case 'json':
        $jsonPath = __DIR__ . '/interactive-traces.jsonl';
        echo "  Archivo de trazas: {$jsonPath}\n";
        $tracer->addExporter(new JsonExporter($jsonPath, true, true));
        $tracer->addExporter(new VerboseConsoleExporter(false));
        break;

    case 'verbose':
        // Mostrar payload JSON completo en consola
        $tracer->addExporter(new VerboseConsoleExporter(true));
        break;

    case 'console':
    default:
        // Solo mostrar resumen en consola (sin payload JSON)
        $tracer->addExporter(new VerboseConsoleExporter(false));
        break;
}

$tracer->setGlobalAttributes([
    'app.name' => 'interactive-tracing-demo',
    'app.version' => '1.0.0',
    'environment' => $config['environment'],
    'session.id' => uniqid('session_'),
]);

$stats = $tracer->getStats();
echo "\n\033[1;34mTracing listo:\033[0m\n";
echo "  Dashboard: {$config['dashboard_url']}\n";
echo "  Proyecto: {$config['project']}\n";
echo "  Ambiente: {$config['environment']}\n";
echo "  Total exportadores: {$stats['exporters']}\n";

// =============================================================================
// CALLBACKS ADICIONALES PARA VISIBILIDAD
// =============================================================================

$agent->beforeChat(function (string $input, array $options) use ($tracer) {
    echo "\n\033[1;35m[TRACE] Iniciando chat span...\033[0m\n";
});

$agent->beforeTool(function (ToolCall $toolCall) {
    echo "\033[1;33m[TRACE] Ejecutando herramienta: {$toolCall->getName()}\033[0m\n";
    $args = json_encode($toolCall->getArguments());
    echo "\033[33m        Argumentos: {$args}\033[0m\n";
});

$agent->afterTool(function (ToolCall $toolCall, ToolResult $result) {
    $status = $result->isSuccess() ? "\033[32m✓\033[0m" : "\033[31m✗\033[0m";
    echo "\033[1;33m[TRACE] Herramienta completada: {$toolCall->getName()} {$status}\033[0m\n";
});

$agent->afterChat(function (string $input, Response $response) use ($tracer) {
    $usage = $response->getUsage();
    if ($usage) {
        $in = $usage->getPromptTokens();
        $out = $usage->getCompletionTokens();
        echo "\033[1;35m[TRACE] Chat completado - Tokens: {$in} in / {$out} out\033[0m\n";
    }
});

// =============================================================================
// INICIAR SESIÓN DE CONVERSACIÓN
// =============================================================================

// Obtener el AgentTracer para manejar la sesión
$agentTracer = $agent->getAgentTracer();

if ($agentTracer !== null) {
    // Iniciar una sesión de conversación
    // Todos los chats en esta sesión tendrán el mismo trace_id
    $sessionId = $agentTracer->startSession();
    echo "\n\033[1;32m✓ Sesión de tracing iniciada:\033[0m {$sessionId}\n";
    echo "\033[90m  Todos los mensajes de esta conversación se agruparán bajo el mismo trace_id\033[0m\n";
} else {
    echo "\n\033[33m⚠ AgentTracer no disponible - trazas individuales por chat\033[0m\n";
}

// =============================================================================
// LOOP INTERACTIVO
// =============================================================================

echo "\n";
printHelp();

echo "\033[1;32m¡Listo! Escribe tu mensaje (o /help para ayuda):\033[0m\n\n";

$conversationCount = 0;

while (true) {
    echo "\033[1;36mTú:\033[0m ";
    $input = trim(fgets(STDIN) ?: '');

    if (empty($input)) {
        continue;
    }

    // Comandos especiales
    if (str_starts_with($input, '/')) {
        $command = strtolower($input);

        switch ($command) {
            case '/exit':
            case '/quit':
            case '/q':
                echo "\n\033[1;33mCerrando sesión y enviando trazas...\033[0m\n";
                // Cerrar la sesión de conversación
                if ($agentTracer !== null) {
                    $agentTracer->endSession();
                }
                $tracer->shutdown();
                echo "\033[1;32m¡Hasta luego!\033[0m\n\n";
                exit(0);

            case '/help':
            case '/h':
                printHelp();
                continue 2;

            case '/stats':
                printStats($tracer);
                if ($agentTracer !== null && $agentTracer->hasActiveSession()) {
                    echo "  Sesión activa: {$agentTracer->getSessionId()}\n";
                    echo "  Chats en sesión: {$conversationCount}\n\n";
                }
                continue 2;

            case '/last':
                printLastTrace($tracer);
                continue 2;

            case '/flush':
                echo "\n\033[1;33mForzando flush de trazas...\033[0m\n";
                $tracer->flush();
                echo "\033[32m✓ Trazas enviadas\033[0m\n\n";
                continue 2;

            case '/reset':
                // Cerrar sesión actual e iniciar nueva
                if ($agentTracer !== null) {
                    $agentTracer->endSession();
                    $sessionId = $agentTracer->startSession();
                    echo "\n\033[32m✓ Nueva sesión iniciada:\033[0m {$sessionId}\n";
                }
                $agent->reset();
                $conversationCount = 0;
                echo "\033[32m✓ Conversación reiniciada\033[0m\n\n";
                continue 2;

            case '/session':
                if ($agentTracer !== null && $agentTracer->hasActiveSession()) {
                    $span = $agentTracer->getSessionSpan();
                    echo "\n\033[1;34mSesión actual:\033[0m\n";
                    echo "  ID: {$agentTracer->getSessionId()}\n";
                    echo "  Trace ID: {$span->getContext()->getTraceId()}\n";
                    echo "  Chats: {$conversationCount}\n\n";
                } else {
                    echo "\n\033[33mNo hay sesión activa\033[0m\n\n";
                }
                continue 2;

            case '/mode':
                echo "\n\033[33mModos disponibles: console, json, http, all\033[0m\n";
                echo "\033[33mReinicia el script con TRACING_MODE=<modo> para cambiar\033[0m\n\n";
                continue 2;

            default:
                echo "\033[31mComando no reconocido. Usa /help para ver comandos disponibles.\033[0m\n\n";
                continue 2;
        }
    }

    // Procesar mensaje normal
    $conversationCount++;

    echo "\n";

    try {
        $response = $agent->chat($input);

        echo "\n\033[1;32mAsistente:\033[0m {$response->getContent()}\n";

        // Flush después de cada chat para ver trazas en tiempo real
        $tracer->flush();

    } catch (Throwable $e) {
        echo "\n\033[31mError: {$e->getMessage()}\033[0m\n";
    }

    echo "\n";
}
