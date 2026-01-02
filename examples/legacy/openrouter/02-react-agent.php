<?php

declare(strict_types=1);

/**
 * Ejemplo 2: Agente ReAct con OpenRouter
 *
 * Este ejemplo demuestra un agente que sigue el patrón ReAct:
 * 1. Piensa sobre el problema
 * 2. Ejecuta acciones (herramientas)
 * 3. Observa resultados
 * 4. Itera hasta resolver
 *
 * El agente se crea con AgentBuilder y puede:
 * - Ejecutar herramientas automáticamente
 * - Registrar callbacks para monitorear el progreso
 * - Limitar iteraciones máximas
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

// ============================================================================
// Definir Herramientas
// ============================================================================

/**
 * Herramienta para buscar información
 */
class SearchTool extends AbstractTool
{
    public function getName(): string
    {
        return 'search';
    }

    public function getDescription(): string
    {
        return 'Busca información en la web';
    }

    public function getParameters(): array
    {
        return [
            'query' => [
                'type' => 'string',
                'description' => 'Término de búsqueda',
            ],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $query = $arguments['query'] ?? '';

        // Respuestas simuladas
        $responses = [
            'capital de españa' => 'Madrid es la capital de España. Ubicada en el centro del país, es la ciudad más grande con aproximadamente 3.2 millones de habitantes.',
            'población madrid' => 'Madrid tiene aproximadamente 3.2 millones de habitantes en la ciudad. El área metropolitana tiene aproximadamente 6.7 millones.',
            'clima madrid' => 'El clima de Madrid es continental: inviernos fríos (0-10°C) y veranos calurosos (20-35°C). Pocos días de lluvia.',
        ];

        foreach ($responses as $key => $value) {
            if (str_contains(strtolower($query), str_replace(' de ', '', $key))) {
                return [
                    'query' => $query,
                    'result' => $value,
                ];
            }
        }

        return [
            'query' => $query,
            'result' => "No se encontró información específica sobre '{$query}'",
        ];
    }
}

/**
 * Herramienta para cálculos matemáticos
 */
class CalculatorTool extends AbstractTool
{
    public function getName(): string
    {
        return 'calculate';
    }

    public function getDescription(): string
    {
        return 'Calcula expresiones matemáticas';
    }

    public function getParameters(): array
    {
        return [
            'expression' => [
                'type' => 'string',
                'description' => 'Expresión matemática (ej: 2+3*4)',
            ],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $expr = $arguments['expression'] ?? '0';

        try {
            $result = eval("return {$expr};");
            return [
                'expression' => $expr,
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            return [
                'expression' => $expr,
                'error' => 'Expresión inválida',
            ];
        }
    }
}

/**
 * Herramienta para obtener información de ubicaciones
 */
class LocationTool extends AbstractTool
{
    public function getName(): string
    {
        return 'get_location_info';
    }

    public function getDescription(): string
    {
        return 'Obtiene información sobre una ubicación geográfica';
    }

    public function getParameters(): array
    {
        return [
            'location' => [
                'type' => 'string',
                'description' => 'Ciudad o país',
            ],
            'info_type' => [
                'type' => 'string',
                'enum' => ['weather', 'population', 'area'],
                'description' => 'Tipo de información',
            ],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $location = $arguments['location'] ?? '';
        $infoType = $arguments['info_type'] ?? 'general';

        $data = [
            'madrid' => [
                'weather' => 'Templado, inviernos fríos, veranos cálidos',
                'population' => '3.2 millones',
                'area' => '604.3 km²',
            ],
            'barcelona' => [
                'weather' => 'Mediterráneo, templado todo el año',
                'population' => '1.6 millones',
                'area' => '101.9 km²',
            ],
        ];

        $loc = strtolower($location);
        if (isset($data[$loc][$infoType])) {
            return [
                'location' => $location,
                'type' => $infoType,
                'information' => $data[$loc][$infoType],
            ];
        }

        return [
            'location' => $location,
            'error' => "No se encontró información de '{$infoType}' para '{$location}'",
        ];
    }
}

// ============================================================================
// Configuración
// ============================================================================

// API key se proporciona directamente en la configuración del provider (línea 211)

echo "🚀 Creando Agente ReAct con OpenRouter...\n";
echo "═════════════════════════════════════════════════\n\n";

// ============================================================================
// Construir Agente con ReAct usando AgentBuilder
// ============================================================================
$agent = AgentBuilder::create()
    // Proveedor OpenRouter
    ->withProvider('openrouter', [
        'api_key' => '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',
        'model' => 'xiaomi/mimo-v2-flash:free',
    ])
    // Identidad del agente
    ->withName('OpenRouter ReAct Agent')
    ->withSystemPrompt(
        'Eres un asistente inteligente que responde preguntas usando herramientas. '
        . 'Piensa cuidadosamente antes de actuar. Usa las herramientas disponibles '
        . 'para obtener información precisa. Proporciona respuestas completas y bien razonadas.'
    )
    // Configuración del modelo
    ->withTemperature(0.7)
    ->withMaxTokens(1000)
    // Registrar herramientas
    ->withTools([
        new SearchTool(),
        new CalculatorTool(),
        new LocationTool(),
    ])
    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withRequiredThought(false)
    ->withThoughtPrompt(
        'Piensa paso a paso sobre cómo resolver el problema antes de actuar.'
    )->withDebugMode(true)
    // Otras configuraciones
    ->withMaxIterations(10)
    ->skipApproval()  // Auto-ejecutar tools sin aprobación
    ->build();

echo "✅ Agente creado exitosamente\n";
echo "📊 Configuración:\n";
echo "   • Modo: ReAct (Reasoning + Acting)\n";
echo "   • Pasos máximos: 5\n";
echo "   • Herramientas: 3 disponibles\n";
echo "   • Modelo: Anthropic Claude 3 Sonnet\n\n";

// ============================================================================
// Tareas para el Agente
// ============================================================================

$tasks = [
    '¿Cuál es la capital de España y cuál es su población?',
    'Calcula 15 * (3 + 2) y luego búscame información sobre la ubicación resultante',
    'Dame información sobre el clima de Barcelona',
];

// ============================================================================
// Ejecutar Tareas
// ============================================================================

foreach ($tasks as $index => $task) {
    $taskNum = $index + 1;

    echo "────────────────────────────────────────────────────\n";
    echo "📋 Tarea {$taskNum}: {$task}\n";
    echo "────────────────────────────────────────────────────\n\n";

    try {
        // Ejecutar tarea
        $response = $agent->chat($task);

        // Mostrar respuesta
        echo "🤖 Respuesta del Agente:\n";
        echo "─────────────────────\n";
        echo $response->getContent() . "\n";
        echo "─────────────────────\n\n";

        // Mostrar información de la respuesta
        if ($response->getUsage()) {
            $usage = $response->getUsage();
            echo "📊 Estadísticas:\n";
            echo "   • Tokens del prompt: " . $usage->getPromptTokens() . "\n";
            echo "   • Tokens de completación: " . $usage->getCompletionTokens() . "\n";
            echo "   • Total: " . $usage->getTotalTokens() . "\n";
        }

        echo "   • Estado: " . ($response->isComplete() ? 'Completado' : 'Incompleto') . "\n";
        echo "   • Razón: " . $response->getFinishReason() . "\n\n";

    } catch (\Exception $e) {
        echo "❌ Error: " . $e->getMessage() . "\n\n";
    }
}

echo "═════════════════════════════════════════════════\n";
echo "✅ Demostración completada!\n";
