<?php

declare(strict_types=1);

/**
 * Ejemplo 3: Agente ReAct con Modelo Separado para Pensar
 *
 * Este ejemplo demuestra cómo usar un modelo diferente (más barato o especializado)
 * para la fase de "pensamiento" (razonamiento) del patrón ReAct, mientras que
 * el modelo principal se usa para ejecutar acciones.
 *
 * Ventajas:
 * - Ahorro de costos (modelo más barato para pensar)
 * - Especialización (modelos optimizados para diferentes tareas)
 * - Mejor rendimiento (elegir el mejor modelo para cada fase)
 *
 * Ejemplo:
 * - Pensar con: GPT-4o-mini (barato, bueno para razonamiento)
 * - Actuar con: Claude 3 Opus (caro, mejor para herramientas)
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\ProviderFactory;
use AgentPHP\Tools\AbstractTool;

// Herramienta simple para el ejemplo
class WeatherTool extends AbstractTool
{
    public function getName(): string
    {
        return 'get_weather';
    }

    public function getDescription(): string
    {
        return 'Obtiene información del clima para una ciudad';
    }

    public function getParameters(): array
    {
        return [
            'city' => [
                'type' => 'string',
                'description' => 'Nombre de la ciudad',
            ],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $city = $arguments['city'] ?? 'Unknown';

        $weatherData = [
            'madrid' => [
                'temperature' => '18°C',
                'condition' => 'Parcialmente nublado',
                'humidity' => '60%',
            ],
            'barcelona' => [
                'temperature' => '22°C',
                'condition' => 'Soleado',
                'humidity' => '65%',
            ],
            'parís' => [
                'temperature' => '15°C',
                'condition' => 'Lluvioso',
                'humidity' => '75%',
            ],
        ];

        $city_lower = strtolower($city);
        if (isset($weatherData[$city_lower])) {
            return [
                'city' => $city,
                'data' => $weatherData[$city_lower],
            ];
        }

        return [
            'city' => $city,
            'data' => [
                'temperature' => '20°C',
                'condition' => 'Desconocido',
                'humidity' => 'N/A',
            ],
        ];
    }
}

// ============================================================================
// Configuración
// ============================================================================

$apiKey = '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';
echo getenv('OPENROUTER_API_KEY');
if (!$apiKey) {
    echo "❌ Error: OPENROUTER_API_KEY no configurada\n";
    exit(1);
}

echo "🚀 Agente ReAct con Modelo Separado para Pensamiento\n";
echo "═════════════════════════════════════════════════════════\n\n";

// ============================================================================
// Opción 1: Usar mismo proveedor con modelo diferente
// ============================================================================

echo "📌 Opción 1: Mismo Proveedor, Modelo Diferente para Pensar\n";
echo "─────────────────────────────────────────────────────────\n\n";

$agent1 = AgentBuilder::create()
    // Proveedor OpenRouter con modelo principal
    ->withProvider('openrouter', [
        'api_key' => $apiKey,
        'model' => 'xiaomi/mimo-v2-flash:free',
    ])
    // Nombre y descripción
    ->withName('Expert Agent with Cheap Thinking')
    // Modelo diferente PARA PENSAR (mismo proveedor OpenRouter)
    ->withThoughtModel(
        'xiaomi/mimo-v2-flash:free',     // Modelo más barato para pensar
        temperature: 0.7,
        maxTokens: 500             // Menos tokens para pensar (ahorro)
    )
    // Sistema prompt
    ->withSystemPrompt(
        'Eres un asistente experto. Piensa estratégicamente y luego actúa.'
    )
    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(3)
    // Herramientas
    ->withTools([new WeatherTool()])
    ->skipApproval()
    ->build();

echo "✅ Agente 1 creado\n";
echo "   • Modelo para acciones: openai/gpt-4-turbo\n";
echo "   • Modelo para pensar: openai/gpt-4o-mini (más barato)\n";
echo "   • Ahorro: ~90% en costos de pensamiento\n\n";

// Ejecutar una tarea
$task1 = '¿Qué clima hace en Madrid y Barcelona? Compara ambos.';
echo "📋 Tarea: {$task1}\n";
echo "─────────────────────\n\n";

try {
    $response1 = $agent1->chat($task1);
    echo "🤖 Respuesta:\n";
    echo $response1->getContent() . "\n\n";
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n\n";
}

// ============================================================================
// Opción 2: Proveedores diferentes para pensar y actuar
// ============================================================================

echo "\n═════════════════════════════════════════════════════════\n\n";
echo "📌 Opción 2: Proveedores Diferentes para Pensar y Actuar\n";
echo "─────────────────────────────────────────────────────────\n\n";

// Opción 2: Usar OpenAI para pensar y OpenRouter para actuar
$agent2 = AgentBuilder::create()
    // Proveedor OpenRouter con modelo principal para acciones
    ->withProvider('openrouter', [
        'api_key' => $apiKey,
        'model' => 'xiaomi/mimo-v2-flash:free',
    ])
    // Nombre
    ->withName('Hybrid Agent - OpenAI Thinking')
    // Proveedor DIFERENTE para pensar (OpenAI - muy bueno para razonamiento)
    ->withThoughtOpenRouter(
        apiKey:  $apiKey,
        model: 'xiaomi/mimo-v2-flash:free',     // GPT-4o-mini es excelente para pensar rápido y económico
        temperature: 0.5
    )
    // Sistema prompt
    ->withSystemPrompt(
        'Eres un asistente especializado en análisis profundo. '
        . 'Usa razonamiento detallado antes de ejecutar acciones.'
    )
    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(3)
    // Herramientas
    ->withTools([new WeatherTool()])
    ->skipApproval()
    ->build();

echo "✅ Agente 2 creado\n";
echo "   • Modelo para acciones: Anthropic Claude 3 Opus (vía OpenRouter)\n";
echo "   • Modelo para pensar: OpenAI GPT-4o-mini\n";
echo "   • Ventaja: Mejor razonamiento de OpenAI + potencia de Claude\n\n";

// Ejecutar una tarea
$task2 = 'Dime el clima de París y recomienda si es buen día para pasear.';
echo "📋 Tarea: {$task2}\n";
echo "─────────────────────\n\n";

try {
    $response2 = $agent2->chat($task2);
    echo "🤖 Respuesta:\n";
    echo $response2->getContent() . "\n\n";
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "   (Nota: Este ejemplo requiere ANTHROPIC_API_KEY)\n\n";
}

// ============================================================================
// Información de Costos
// ============================================================================

echo "\n═════════════════════════════════════════════════════════\n\n";
echo "💰 Comparación de Costos (Estimado)\n";
echo "─────────────────────────────────────────────────────────\n\n";

echo "SIN separación de modelos (Opción A):\n";
echo "  1. Pensar con GPT-4 Turbo:  500 tokens × $0.01 = $5.00\n";
echo "  2. Actuar con GPT-4 Turbo:  500 tokens × $0.01 = $5.00\n";
echo "  ✓ Total: $10.00 por ciclo\n\n";

echo "CON separación de modelos (Opción 1 - Mismo Proveedor):\n";
echo "  1. Pensar con GPT-4o-mini:  500 tokens × $0.00015 = $0.075\n";
echo "  2. Actuar con GPT-4 Turbo:  500 tokens × $0.01 = $5.00\n";
echo "  ✓ Total: $5.075 por ciclo (AHORRO: 49%)\n\n";

echo "CON separación de modelos (Opción 2 - Proveedores Diferentes):\n";
echo "  1. Pensar con Claude 3 Haiku: 500 tokens × $0.00025 = $0.125\n";
echo "  2. Actuar con Claude 3 Opus:  500 tokens × $0.015 = $7.50\n";
echo "  ✓ Total: $7.625 por ciclo (AHORRO: 24%)\n\n";

echo "═════════════════════════════════════════════════════════\n";
echo "✅ Demostración completada!\n";
