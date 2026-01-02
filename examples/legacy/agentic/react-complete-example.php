<?php

declare(strict_types=1);

/**
 * Ejemplo Completo: Agente ReAct con Todos los Callbacks
 *
 * Este ejemplo demuestra el patron ReAct (Reasoning + Acting) completo con:
 * - Todos los callbacks disponibles (onThought, onAction, onObservation, onFinal)
 * - Callbacks de loop (onLoopStart, onStepComplete, onLoopEnd)
 * - Herramientas de busqueda y calculo
 * - Estadisticas detalladas de ejecucion
 * - Visualizacion paso a paso del razonamiento
 *
 * Run: php examples/legacy/agentic/react-complete-example.php
 *
 * @package AgentPHP\Examples\ReAct
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\Response;
use AgentPHP\Core\ReActStep;
use AgentPHP\Tools\AbstractTool;

// =============================================================================
// CONFIGURACION
// =============================================================================

$config = [
    'api_key' => $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY'),
    'model' => 'gpt-4o',
    'max_steps' => 5,
];

if (empty($config['api_key'])) {
    echo "\033[31mError: OPENAI_API_KEY no configurado\033[0m\n";
    exit(1);
}

// =============================================================================
// HERRAMIENTAS PARA EL AGENTE REACT
// =============================================================================

class WikiSearchTool extends AbstractTool
{
    protected string $name = 'wiki_search';
    protected string $description = 'Busca informacion en Wikipedia sobre un tema especifico. Util para obtener datos, hechos y cifras.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
                'description' => 'Termino de busqueda',
            ],
        ],
        'required' => ['query'],
    ];

    // Datos simulados de Wikipedia
    private array $knowledgeBase = [
        'francia' => [
            'poblacion' => '67.75 millones (2023)',
            'pib' => '2.78 billones USD (2023)',
            'capital' => 'Paris',
            'idioma' => 'Frances',
            'moneda' => 'Euro',
        ],
        'alemania' => [
            'poblacion' => '84.4 millones (2023)',
            'pib' => '4.07 billones USD (2023)',
            'capital' => 'Berlin',
            'idioma' => 'Aleman',
            'moneda' => 'Euro',
        ],
        'espana' => [
            'poblacion' => '47.42 millones (2023)',
            'pib' => '1.58 billones USD (2023)',
            'capital' => 'Madrid',
            'idioma' => 'Espanol',
            'moneda' => 'Euro',
        ],
        'japon' => [
            'poblacion' => '125.1 millones (2023)',
            'pib' => '4.23 billones USD (2023)',
            'capital' => 'Tokio',
            'idioma' => 'Japones',
            'moneda' => 'Yen',
        ],
        'estados unidos' => [
            'poblacion' => '331.9 millones (2023)',
            'pib' => '25.46 billones USD (2023)',
            'capital' => 'Washington D.C.',
            'idioma' => 'Ingles',
            'moneda' => 'Dolar estadounidense',
        ],
    ];

    public function handle(array $arguments): mixed
    {
        usleep(200000); // Simular latencia de API

        $query = strtolower($arguments['query']);

        foreach ($this->knowledgeBase as $topic => $data) {
            if (str_contains($query, $topic)) {
                return [
                    'query' => $arguments['query'],
                    'found' => true,
                    'source' => 'Wikipedia',
                    'data' => $data,
                ];
            }
        }

        return [
            'query' => $arguments['query'],
            'found' => false,
            'message' => "No se encontro informacion sobre: {$arguments['query']}",
        ];
    }
}

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos. Soporta operaciones basicas, porcentajes y comparaciones.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresion matematica a evaluar (ej: "100 * 0.15" para 15%)',
            ],
        ],
        'required' => ['expression'],
    ];

    public function handle(array $arguments): mixed
    {
        $expression = $arguments['expression'];

        // Sanitizar la expresion (solo permitir numeros y operadores basicos)
        $sanitized = preg_replace('/[^0-9+\-*\/().\s]/', '', $expression);

        if (empty($sanitized)) {
            return ['error' => 'Expresion invalida'];
        }

        try {
            $result = eval("return $sanitized;");
            return [
                'expression' => $expression,
                'result' => $result,
                'formatted' => is_float($result) ? number_format($result, 2) : $result,
            ];
        } catch (Throwable $e) {
            return ['error' => 'Error en calculo: ' . $e->getMessage()];
        }
    }
}

class CompareTool extends AbstractTool
{
    protected string $name = 'compare';
    protected string $description = 'Compara dos valores numericos y calcula la diferencia porcentual';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'value_a' => [
                'type' => 'number',
                'description' => 'Primer valor',
            ],
            'value_b' => [
                'type' => 'number',
                'description' => 'Segundo valor',
            ],
            'label_a' => [
                'type' => 'string',
                'description' => 'Etiqueta para el primer valor',
            ],
            'label_b' => [
                'type' => 'string',
                'description' => 'Etiqueta para el segundo valor',
            ],
        ],
        'required' => ['value_a', 'value_b'],
    ];

    public function handle(array $arguments): mixed
    {
        $a = $arguments['value_a'];
        $b = $arguments['value_b'];
        $labelA = $arguments['label_a'] ?? 'Valor A';
        $labelB = $arguments['label_b'] ?? 'Valor B';

        $difference = $b - $a;
        $percentDiff = $a != 0 ? (($b - $a) / $a) * 100 : 0;
        $larger = $a > $b ? $labelA : $labelB;

        return [
            $labelA => $a,
            $labelB => $b,
            'difference' => $difference,
            'percent_difference' => round($percentDiff, 2) . '%',
            'larger' => $larger,
            'summary' => "$labelB es " . abs(round($percentDiff, 2)) . "% " .
                        ($percentDiff >= 0 ? 'mayor' : 'menor') . " que $labelA",
        ];
    }
}

// =============================================================================
// UTILIDADES DE VISUALIZACION
// =============================================================================

function printHeader(): void
{
    echo "\033[2J\033[H";
    echo "\033[1;35m";
    echo "╔══════════════════════════════════════════════════════════════════════════════╗\n";
    echo "║                                                                              ║\n";
    echo "║     ██████╗ ███████╗ █████╗  ██████╗████████╗                                ║\n";
    echo "║     ██╔══██╗██╔════╝██╔══██╗██╔════╝╚══██╔══╝                                ║\n";
    echo "║     ██████╔╝█████╗  ███████║██║        ██║                                   ║\n";
    echo "║     ██╔══██╗██╔══╝  ██╔══██║██║        ██║                                   ║\n";
    echo "║     ██║  ██║███████╗██║  ██║╚██████╗   ██║                                   ║\n";
    echo "║     ╚═╝  ╚═╝╚══════╝╚═╝  ╚═╝ ╚═════╝   ╚═╝                                   ║\n";
    echo "║                                                                              ║\n";
    echo "║              Reasoning + Acting Agent Demo                                   ║\n";
    echo "║                                                                              ║\n";
    echo "╚══════════════════════════════════════════════════════════════════════════════╝\n";
    echo "\033[0m\n";
}

function printStepBox(string $title, string $content, string $color = '36'): void
{
    $lines = explode("\n", wordwrap($content, 70));
    $maxLen = max(array_map('strlen', $lines));
    $width = max($maxLen, strlen($title)) + 4;

    echo "\n\033[1;{$color}m┌" . str_repeat('─', $width) . "┐\033[0m\n";
    echo "\033[1;{$color}m│ " . str_pad($title, $width - 2) . " │\033[0m\n";
    echo "\033[1;{$color}m├" . str_repeat('─', $width) . "┤\033[0m\n";

    foreach ($lines as $line) {
        echo "\033[{$color}m│ " . str_pad($line, $width - 2) . " │\033[0m\n";
    }

    echo "\033[1;{$color}m└" . str_repeat('─', $width) . "┘\033[0m\n";
}

// =============================================================================
// CREAR AGENTE REACT
// =============================================================================

printHeader();

echo "\033[1;37mCreando agente ReAct...\033[0m\n\n";

$agent = AgentBuilder::create()
    ->withOpenAI($config['api_key'], $config['model'])
    ->withName('InvestigadorReAct')
    ->withSystemPrompt(
        'Eres un agente de investigacion llama REBELIN que usa razonamiento paso a paso. ' .
        'Antes de cada accion, piensa cuidadosamente que informacion necesitas. ' .
        'Usa las herramientas disponibles para buscar datos y hacer calculos. ' .
        'Cuando tengas suficiente informacion, proporciona una respuesta completa.'
    )->withDebugMode(enabled: true)
    ->withRequiredThought(true)
    ->withTools([
        new WikiSearchTool(),
        new CalculatorTool(),
        new CompareTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps($config['max_steps'])
    ->withTemperature(0.3)
    ->build();

echo "\033[32m✓\033[0m Agente creado\n";
echo "   Modelo: {$config['model']}\n";
echo "   Max pasos: {$config['max_steps']}\n";
echo "   Herramientas: wiki_search, calculator, compare\n\n";

// =============================================================================
// CONFIGURAR TODOS LOS CALLBACKS
// =============================================================================

$stepCount = 0;
$totalTokens = 0;
$startTime = 0;

// Callback: Inicio del loop
$agent->onLoopStart(function (string $input, int $maxSteps) use (&$stepCount, &$startTime) {
    $stepCount = 0;
    $startTime = microtime(true);

    echo "\n\033[1;33m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
    echo "\033[1;33m║                  INICIANDO LOOP REACT                            ║\033[0m\n";
    echo "\033[1;33m╚══════════════════════════════════════════════════════════════════╝\033[0m\n";
    echo "\n\033[90mInput: \"{$input}\"\033[0m\n";
    echo "\033[90mMax pasos permitidos: {$maxSteps}\033[0m\n";
});

// Callback: Pensamiento
$agent->onThought(function (int $step, ?string $thought, ?Response $response = null) use (&$stepCount, &$totalTokens) {
    $stepCount = $step;

    if ($response && $response->getUsage()) {
        $totalTokens += $response->getUsage()->getTotalTokens();
    }

    if ($thought) {
        printStepBox("💭 PENSAMIENTO (Paso $step)", $thought, '36');
    }
});

// Callback: Accion
$agent->onAction(function (int $step, Response $response) use (&$totalTokens) {
    if ($response->getUsage()) {
        $totalTokens += $response->getUsage()->getTotalTokens();
    }

    $tools = $response->getToolCalls();
    $toolList = [];

    foreach ($tools as $call) {
        $args = json_encode($call->getArguments(), JSON_UNESCAPED_UNICODE);
        $toolList[] = "{$call->getName()}({$args})";
    }

    $content = implode("\n", $toolList);
    printStepBox("🔧 ACCION (Paso $step)", $content, '33');
});

// Callback: Observacion
$agent->onObservation(function (int $step, array $results) {
    $observations = [];

    foreach ($results as $result) {
        $toolName = $result->getToolCallId() ?? 'unknown';
        $data = $result->getContent();

        if (is_array($data)) {
            $data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        // Truncar si es muy largo
        if (strlen($data) > 300) {
            $data = substr($data, 0, 297) . '...';
        }

        $observations[] = "Resultado:\n{$data}";
    }

    $content = implode("\n\n", $observations);
    printStepBox("👁 OBSERVACION (Paso $step)", $content, '32');
});

// Callback: Respuesta final
$agent->onFinal(function (ReActStep $finalStep, ?Response $response = null) use (&$totalTokens) {
    if ($response && $response->getUsage()) {
        $totalTokens += $response->getUsage()->getTotalTokens();
    }

    $answer = $finalStep->getAnswer() ?? 'Sin respuesta';
    printStepBox("✅ RESPUESTA FINAL (Paso {$finalStep->getStepNumber()})", $answer, '32');

    if ($finalStep->reachedMaxSteps()) {
        echo "\n\033[33m⚠ Se alcanzo el maximo de pasos de razonamiento\033[0m\n";
    }
});

// Callback: Paso completado
$agent->onStepComplete(function (ReActStep $step, ?Response $response) {
    $type = strtoupper($step->getType());
    $duration = $step->getDurationMs() ? round($step->getDurationMs(), 2) . 'ms' : 'N/A';
    $tokens = $step->getTotalTokens() ?? 'N/A';

    echo "\033[90m  [Paso {$step->getStepNumber()}] Tipo: {$type} | Duracion: {$duration} | Tokens: {$tokens}\033[0m\n";
});

// Callback: Fin del loop
$agent->onLoopEnd(function (array $steps, Response $response) use (&$stepCount, &$totalTokens, &$startTime) {
    $elapsed = round((microtime(true) - $startTime) * 1000, 2);

    echo "\n\033[1;34m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
    echo "\033[1;34m║                     LOOP COMPLETADO                              ║\033[0m\n";
    echo "\033[1;34m╚══════════════════════════════════════════════════════════════════╝\033[0m\n";
    echo "\n\033[1;37mEstadisticas:\033[0m\n";
    echo "   Total de pasos:    {$stepCount}\n";
    echo "   Tokens totales:    {$totalTokens}\n";
    echo "   Duracion total:    {$elapsed}ms\n";

    // Contar tipos de pasos
    $types = ['thought' => 0, 'action' => 0, 'observation' => 0, 'final' => 0];
    foreach ($steps as $step) {
        $types[$step->getType()]++;
    }

    echo "\n\033[1;37mDesglose por tipo:\033[0m\n";
    echo "   💭 Pensamientos:   {$types['thought']}\n";
    echo "   🔧 Acciones:       {$types['action']}\n";
    echo "   👁 Observaciones:  {$types['observation']}\n";
    echo "   ✅ Final:          {$types['final']}\n";
});

// =============================================================================
// LOOP INTERACTIVO
// =============================================================================

echo "\033[1;33mComandos:\033[0m\n";
echo "   /steps  - Ver pasos del ultimo razonamiento\n";
echo "   /stats  - Ver estadisticas detalladas\n";
echo "   /reset  - Reiniciar conversacion\n";
echo "   /exit   - Salir\n";

echo "\n\033[1;32mEjemplos de preguntas que requieren razonamiento:\033[0m\n";
echo "   - \"Compara el PIB de Francia y Alemania\"\n";
echo "   - \"Cual es el 15% del PIB de Estados Unidos?\"\n";
echo "   - \"Que pais tiene mayor poblacion, Espana o Japon?\"\n";

echo "\n\033[1;32m¡Listo! Escribe tu pregunta:\033[0m\n\n";

while (true) {
    echo "\033[1;36mTu:\033[0m ";
    $input = trim(fgets(STDIN) ?: '');

    if (empty($input)) {
        continue;
    }

    // Comandos
    if (str_starts_with($input, '/')) {
        switch (strtolower($input)) {
            case '/exit':
            case '/quit':
                echo "\n\033[1;32m¡Hasta luego!\033[0m\n\n";
                exit(0);

            case '/steps':
                $steps = $agent->getReActSteps();
                if (empty($steps)) {
                    echo "\n\033[33mNo hay pasos registrados aun.\033[0m\n\n";
                } else {
                    echo "\n\033[1;34mPasos del ultimo razonamiento:\033[0m\n";
                    foreach ($steps as $step) {
                        $icon = match ($step->getType()) {
                            'thought' => '💭',
                            'action' => '🔧',
                            'observation' => '👁',
                            'final' => '✅',
                            default => '📦',
                        };
                        echo "   {$icon} Paso {$step->getStepNumber()}: {$step->getType()}\n";
                    }
                    echo "\n";
                }
                continue 2;

            case '/stats':
                $stats = $agent->getReActStatistics();
                echo "\n\033[1;34mEstadisticas ReAct:\033[0m\n";
                echo "   Total pasos:      {$stats['total_steps']}\n";
                echo "   Tool calls:       {$stats['total_tool_calls']}\n";
                echo "   Duracion total:   " . round($stats['total_duration_ms'], 2) . "ms\n";
                echo "   Tokens entrada:   {$stats['tokens']['input']}\n";
                echo "   Tokens salida:    {$stats['tokens']['output']}\n";
                echo "   Max steps alcanzado: " . ($stats['reached_max_steps'] ? 'Si' : 'No') . "\n";
                echo "\n";
                continue 2;

            case '/reset':
                $agent->reset();
                echo "\n\033[32m✓ Conversacion reiniciada\033[0m\n\n";
                continue 2;

            default:
                echo "\n\033[33mComando no reconocido.\033[0m\n\n";
                continue 2;
        }
    }

    // Procesar pregunta con ReAct
    try {
        $response = $agent->chat($input);
        echo "\n";

    } catch (Throwable $e) {
        echo "\n\033[31mError: {$e->getMessage()}\033[0m\n\n";
    }
}
