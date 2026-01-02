<?php

declare(strict_types=1);

/**
 * Ejemplo 3: ReAct con Providers Diferentes para Pensar y Actuar
 *
 * Este ejemplo demuestra cómo usar OpenRouter para la fase de pensamiento
 * (reasoning) y otro provider para la fase de acción, optimizando
 * costo y velocidad.
 *
 * Configuración:
 * - Main provider: Anthropic Claude (para acciones)
 * - Thought provider: OpenRouter con modelo económico (para razonamiento)
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

// ============================================================================
// Herramientas
// ============================================================================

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

class WeatherTool extends AbstractTool
{
    public function getName(): string
    {
        return 'get_weather';
    }

    public function getDescription(): string
    {
        return 'Obtiene información del clima de una ciudad';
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
        $city = $arguments['city'] ?? '';

        $weatherData = [
            'madrid' => ['temp' => '22°C', 'condition' => 'Soleado', 'humidity' => '45%'],
            'barcelona' => ['temp' => '20°C', 'condition' => 'Nublado', 'humidity' => '65%'],
            'paris' => ['temp' => '15°C', 'condition' => 'Lluvia', 'humidity' => '80%'],
        ];

        $cityLower = strtolower($city);
        if (isset($weatherData[$cityLower])) {
            return [
                'city' => $city,
                'weather' => $weatherData[$cityLower],
            ];
        }

        return [
            'city' => $city,
            'error' => "No hay datos de clima para {$city}",
        ];
    }
}

// ============================================================================
// Configuración de APIs
// ============================================================================

// Usando variables de entorno o hardcodeadas para demo
$anthropicKey = $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ; // Tu key
$openrouterKey = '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'; // Tu key



echo "🚀 Creando Agente ReAct con Providers Diferentes\n";
echo "═════════════════════════════════════════════════\n\n";

// ============================================================================
// Construcción del Agente
// ============================================================================

$agent = AgentBuilder::create()
    // Provider Principal para ACCIONES (Claude Opus - muy capaz)
    ->withOpenAI($anthropicKey, 'claude-3-opus-20240229')

    // Provider para PENSAMIENTO (OpenRouter con modelo económico)
    // Esto permite que el agente razone con un modelo más barato
    ->withThoughtOpenRouter($openrouterKey, 'openai/gpt-4o-mini', temperature: 0.5)

    // Identidad del agente
    ->withName('Multi-Provider ReAct Agent')
    ->withSystemPrompt(
        'Eres un asistente inteligente que resuelve problemas usando herramientas. '
        . 'Piensa cuidadosamente antes de actuar y usa las herramientas disponibles.'
    )

    // Configuración del modelo
    ->withTemperature(0.7)
    ->withMaxTokens(2000)

    // Herramientas disponibles
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
    ])

    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withRequiredThought(true)
    ->withThoughtPrompt(
        'Analiza paso a paso qué herramientas necesitas para resolver la pregunta.'
    )

    // Configuración general
    ->withMaxIterations(10)
    ->skipApproval()
    ->withDebugMode(false)

    ->build();

echo "✅ Agente creado exitosamente\n";
echo "📊 Configuración:\n";
echo "   • Modo: ReAct (Reasoning + Acting)\n";
echo "   • Provider Principal: Anthropic Claude 3 Opus\n";
echo "   • Provider Pensamiento: OpenRouter (GPT-4o-mini)\n";
echo "   • Herramientas: 2 disponibles\n";
echo "   • Pasos máximos: 5\n\n";

// ============================================================================
// Ejemplo de Uso
// ============================================================================

$tasks = [
    '¿Cuál es 15 * (3 + 2) y cuál es el clima en Madrid?',
    'Calcula 100 / 4 y dime el clima de Barcelona',
];

foreach ($tasks as $index => $task) {
    $taskNum = $index + 1;

    echo "────────────────────────────────────────────────────\n";
    echo "📋 Tarea {$taskNum}: {$task}\n";
    echo "────────────────────────────────────────────────────\n\n";

    try {
        $response = $agent->chat($task);

        echo "🤖 Respuesta:\n";
        echo "─────────────────────\n";
        echo $response->getContent() . "\n";
        echo "─────────────────────\n\n";

        if ($response->getUsage()) {
            $usage = $response->getUsage();
            echo "📊 Estadísticas:\n";
            echo "   • Tokens prompt: " . $usage->getPromptTokens() . "\n";
            echo "   • Tokens completación: " . $usage->getCompletionTokens() . "\n";
            echo "   • Total: " . $usage->getTotalTokens() . "\n\n";
        }

    } catch (\Exception $e) {
        echo "❌ Error: " . $e->getMessage() . "\n\n";
    }
}

echo "═════════════════════════════════════════════════\n";
echo "✅ Demostración completada!\n";
echo "\n💡 Ventajas de este enfoque:\n";
echo "   • Ahorra costos: modelo barato para pensar\n";
echo "   • Mejor desempeño: modelo potente para actuar\n";
echo "   • Flexible: combina diferentes providers\n";
