<?php

declare(strict_types=1);

/**
 * ReAct Interactive Demo
 *
 * Ejemplo interactivo que muestra el modo ReAct en acción.
 * Podrás ver cómo el agente:
 * 1. PIENSA - Razona sobre qué hacer
 * 2. ACTÚA - Usa herramientas
 * 3. OBSERVA - Analiza resultados
 * 4. RESPONDE - Da la respuesta final
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\Response;
use AgentPHP\Core\ReActStep;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

// ============================================================================
// TOOLS DE EJEMPLO
// ============================================================================

/**
 * Tool para buscar información
 */
class SearchTool extends AbstractTool
{
    protected string $name = 'search';
    protected string $description = 'Busca información sobre un tema. Útil para obtener datos actuales.';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('query', 'Término de búsqueda', required: true)
            ->addEnum('type', 'Tipo de búsqueda', ['web', 'news', 'images'], required: false)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $query = $arguments['query'];
        $type = $arguments['type'] ?? 'web';

        // Simulación de resultados
        $results = [
            'php' => [
                'PHP es un lenguaje de programación del lado del servidor',
                'Versión actual: PHP 8.3',
                'Usado en más del 75% de sitios web',
            ],
            'laravel' => [
                'Laravel es un framework PHP moderno',
                'Creado por Taylor Otwell en 2011',
                'Versión actual: Laravel 11',
            ],
            'react' => [
                'React es una biblioteca JavaScript para UI',
                'Creada por Facebook/Meta',
                'Usa Virtual DOM para rendimiento',
            ],
        ];

        $key = strtolower($query);
        foreach ($results as $term => $data) {
            if (strpos($key, $term) !== false) {
                return [
                    'query' => $query,
                    'type' => $type,
                    'results' => $data,
                    'count' => count($data),
                ];
            }
        }

        return [
            'query' => $query,
            'type' => $type,
            'results' => ["Información general sobre: $query"],
            'count' => 1,
        ];
    }
}

/**
 * Tool para calcular
 */
class MathTool extends AbstractTool
{
    protected string $name = 'calculate';
    protected string $description = 'Realiza cálculos matemáticos. Soporta +, -, *, /, sqrt, pow.';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('expression', 'Expresión matemática (ej: 2+2, sqrt(16), pow(2,3))', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $expr = $arguments['expression'];

        // Manejar funciones especiales
        if (preg_match('/sqrt\((\d+(?:\.\d+)?)\)/', $expr, $m)) {
            return ['expression' => $expr, 'result' => sqrt((float)$m[1])];
        }
        if (preg_match('/pow\((\d+(?:\.\d+)?),\s*(\d+(?:\.\d+)?)\)/', $expr, $m)) {
            return ['expression' => $expr, 'result' => pow((float)$m[1], (float)$m[2])];
        }

        // Expresiones simples
        if (preg_match('/^[\d\s\+\-\*\/\.\(\)]+$/', $expr)) {
            $result = eval("return $expr;");
            return ['expression' => $expr, 'result' => $result];
        }

        return ['expression' => $expr, 'error' => 'Expresión no válida'];
    }
}

/**
 * Tool para obtener el clima
 */
class WeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Obtiene el clima actual de una ciudad.';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('city', 'Nombre de la ciudad', required: true)
            ->addEnum('units', 'Unidades', ['celsius', 'fahrenheit'], required: false)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $city = $arguments['city'];
        $units = $arguments['units'] ?? 'celsius';

        // Datos simulados
        $cities = [
            'madrid' => ['temp' => 22, 'condition' => 'soleado', 'humidity' => 45],
            'barcelona' => ['temp' => 24, 'condition' => 'parcialmente nublado', 'humidity' => 60],
            'paris' => ['temp' => 18, 'condition' => 'nublado', 'humidity' => 70],
            'london' => ['temp' => 15, 'condition' => 'lluvioso', 'humidity' => 85],
            'new york' => ['temp' => 20, 'condition' => 'despejado', 'humidity' => 55],
            'tokyo' => ['temp' => 26, 'condition' => 'húmedo', 'humidity' => 75],
        ];

        $key = strtolower($city);
        $data = $cities[$key] ?? ['temp' => rand(10, 30), 'condition' => 'variable', 'humidity' => rand(40, 80)];

        $temp = $data['temp'];
        if ($units === 'fahrenheit') {
            $temp = round($temp * 9/5 + 32);
        }

        return [
            'city' => $city,
            'temperature' => $temp,
            'units' => $units,
            'condition' => $data['condition'],
            'humidity' => $data['humidity'] . '%',
        ];
    }
}

// ============================================================================
// HELPER PARA MOSTRAR PASOS
// ============================================================================

function printBox(string $title, string $content, string $color = '0'): void
{
    $width = 70;
    $lines = explode("\n", wordwrap($content, $width - 4));

    echo "\033[{$color}m";
    echo "┌─ $title " . str_repeat('─', $width - strlen($title) - 4) . "┐\n";
    foreach ($lines as $line) {
        echo "│ " . str_pad($line, $width - 2) . "│\n";
    }
    echo "└" . str_repeat('─', $width) . "┘\n";
    echo "\033[0m";
}

function printStep(int $step, string $type, string $content): void
{
    $colors = [
        'thought' => '33',      // Amarillo
        'action' => '36',       // Cyan
        'observation' => '32',  // Verde
        'final' => '35',        // Magenta
    ];

    $icons = [
        'thought' => '💭',
        'action' => '⚡',
        'observation' => '👁️',
        'final' => '✅',
    ];

    $color = $colors[$type] ?? '0';
    $icon = $icons[$type] ?? '•';

    echo "\n\033[{$color}m";
    echo "╭─────────────────────────────────────────────────────────────────╮\n";
    echo "│ {$icon} Paso $step: " . strtoupper($type) . str_repeat(' ', 50 - strlen($type)) . "│\n";
    echo "╰─────────────────────────────────────────────────────────────────╯\n";
    echo "\033[0m";

    $lines = explode("\n", wordwrap($content, 65));
    foreach ($lines as $line) {
        echo "  $line\n";
    }
}

// ============================================================================
// CREAR AGENTE REACT
// ============================================================================

echo "\n";
echo "╔═══════════════════════════════════════════════════════════════════╗\n";
echo "║              🧠 ReAct Interactive Demo                            ║\n";
echo "║         Razonamiento + Acción en Tiempo Real                      ║\n";
echo "╚═══════════════════════════════════════════════════════════════════╝\n";
echo "\n";

$apiKey = requireEnv('OPENAI_API_KEY');

// Crear agente ReAct
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('ReActAgent')
    ->withSystemPrompt(<<<PROMPT
Eres un asistente analítico que sigue el patrón ReAct (Reasoning + Acting).

Para cada pregunta:
1. PIENSA: Analiza qué información necesitas
2. ACTÚA: Usa las herramientas disponibles
3. OBSERVA: Analiza los resultados
4. REPITE si necesitas más información
5. RESPONDE: Da una respuesta completa

Herramientas disponibles:
- search: Buscar información
- calculate: Hacer cálculos matemáticos
- weather: Obtener el clima de una ciudad

Sé metódico y explica tu razonamiento.
PROMPT)
    ->withTools([
        new SearchTool(),
        new MathTool(),
        new WeatherTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withRequiredThought(true)
    ->build();

// ============================================================================
// CALLBACKS PARA VISUALIZACIÓN
// ============================================================================

$stepCount = 0;

// Cuando el agente piensa
$agent->onThought(function (int $step, ?string $thought) use (&$stepCount) {
    $stepCount = $step;
    if ($thought) {
        printStep($step, 'thought', $thought);
    }
});

// Cuando decide actuar
$agent->onAction(function (int $step, Response $response) {
    $toolCalls = $response->getToolCalls();
    $actions = [];
    foreach ($toolCalls as $call) {
        $args = json_encode($call->getArguments(), JSON_UNESCAPED_UNICODE);
        $actions[] = "• {$call->getName()}($args)";
    }
    printStep($step, 'action', implode("\n", $actions));
});

// Cuando observa resultados
$agent->onObservation(function (int $step, array $results) {
    $observations = [];
    foreach ($results as $result) {
        $data = $result->getResult();
        if (is_array($data)) {
            $data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }
        $observations[] = $data;
    }
    printStep($step, 'observation', implode("\n---\n", $observations));
});

// Respuesta final
$agent->onFinal(function (ReActStep $finalStep) {
    $answer = $finalStep->getAnswer();
    if ($answer) {
        printStep($finalStep->getStepNumber(), 'final', $answer);
    }

    if ($finalStep->reachedMaxSteps()) {
        echo "\n⚠️  Se alcanzó el máximo de pasos de razonamiento\n";
    }
});

// ============================================================================
// PREGUNTAS DE EJEMPLO
// ============================================================================

$questions = [
    "¿Cuál es el clima en Madrid y París? ¿Cuál ciudad está más caliente?",
    "Busca información sobre PHP y calcula cuánto es 8 elevado a 3",
    "¿Qué tiempo hace en Tokyo? Convierte la temperatura a Fahrenheit.",
];

echo "Preguntas disponibles:\n";
foreach ($questions as $i => $q) {
    echo "  " . ($i + 1) . ". $q\n";
}
echo "\n";

// Usar la primera pregunta por defecto
$selectedQuestion = $questions[0];

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "📝 PREGUNTA: $selectedQuestion\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

// Ejecutar
$startTime = microtime(true);
$response = $agent->chat($selectedQuestion);
$duration = round((microtime(true) - $startTime) * 1000);

// ============================================================================
// RESUMEN
// ============================================================================

echo "\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "📊 RESUMEN\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$steps = $agent->getReActSteps();
echo "Pasos de razonamiento: " . count($steps) . "\n";
echo "Tiempo total: {$duration}ms\n";

$usage = $response->getUsage();
if ($usage) {
    echo "Tokens: {$usage->getTotalTokens()} (in: {$usage->getInputTokens()}, out: {$usage->getOutputTokens()})\n";
}

// Mostrar los pasos resumidos
echo "\nFlujo de ejecución:\n";
foreach ($steps as $i => $step) {
    $type = $step->getType();
    $icon = match($type) {
        'thought' => '💭',
        'action' => '⚡',
        'observation' => '👁️',
        'final' => '✅',
        default => '•'
    };
    echo "  $icon Paso " . ($i + 1) . ": $type\n";
}

echo "\n✓ Demo completado\n";
