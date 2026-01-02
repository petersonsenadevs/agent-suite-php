<?php

declare(strict_types=1);

/**
 * Ejemplo 4: Agente ReAct con Custom Thought Prompt
 *
 * Este ejemplo muestra cómo personalizar el prompt de pensamiento
 * (thought prompt) para controlar exactamente cómo razona el agente.
 *
 * El thoughtPrompt es el sistema prompt inyectado para guiar
 * la fase de razonamiento del patrón ReAct.
 *
 * Permite:
 * - Controlar el estilo de razonamiento
 * - Establecer guidelines específicos
 * - Optimizar para casos de uso particulares
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

// Herramienta de análisis
class AnalysisTool extends AbstractTool
{
    public function getName(): string
    {
        return 'analyze_data';
    }

    public function getDescription(): string
    {
        return 'Analiza datos y proporciona insights';
    }

    public function getParameters(): array
    {
        return [
            'data_type' => [
                'type' => 'string',
                'enum' => ['sales', 'customer', 'performance'],
            ],
            'analysis_type' => [
                'type' => 'string',
                'enum' => ['summary', 'trends', 'anomalies'],
            ],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $dataType = $arguments['data_type'] ?? 'sales';
        $analysisType = $arguments['analysis_type'] ?? 'summary';

        $results = [
            'sales_summary' => 'Ventas totales Q1: $50,000. Crecimiento YoY: 15%',
            'sales_trends' => 'Tendencia creciente en marzo, con 25% más ventas vs febrero',
            'customer_summary' => 'Total clientes: 1,250. CAC: $40. CLV: $2,000',
            'customer_anomalies' => 'Anomalía: Aumento de 30% en cancelaciones en últimos 7 días',
            'performance_summary' => 'Eficiencia operativa: 94%. Disponibilidad: 99.8%',
            'performance_trends' => 'Mejora consistente en latencia, reducción de 15% en última semana',
        ];

        $key = $dataType . '_' . $analysisType;
        return [
            'data_type' => $dataType,
            'analysis_type' => $analysisType,
            'result' => $results[$key] ?? 'Análisis completado',
        ];
    }
}

// ============================================================================
// Configuración
// ============================================================================

$apiKey = $_ENV['OPENROUTER_API_KEY'] ?? getenv('OPENROUTER_API_KEY');

if (!$apiKey) {
    echo "❌ Error: OPENROUTER_API_KEY no configurada\n";
    exit(1);
}

echo "🚀 Agente ReAct con Custom Thought Prompt\n";
echo "═════════════════════════════════════════════════════════\n\n";

// ============================================================================
// Ejemplo 1: Pensamiento Estructurado (Step-by-Step)
// ============================================================================

echo "📌 Ejemplo 1: Pensamiento Estructurado (Step-by-Step)\n";
echo "─────────────────────────────────────────────────────────\n\n";

$structuredThoughtPrompt = <<<'PROMPT'
Sigue EXACTAMENTE estos pasos para razonar:

1. ANÁLISIS INICIAL
   - Identifica qué información tienes
   - Identifica qué información necesitas
   - Enumera el problema en partes pequeñas

2. PLANIFICACIÓN
   - ¿Qué herramientas necesitas?
   - ¿En qué orden las usarás?
   - ¿Cuáles son los pasos intermedios?

3. VERIFICACIÓN
   - Verifica tu plan tiene sentido
   - Revisa si hay información que falta
   - Ajusta el plan si es necesario

4. EJECUCIÓN
   - Ejecuta las herramientas en orden
   - Después de cada resultado, evalúa qué hacer siguiente

5. SÍNTESIS
   - Combina todos los datos obtenidos
   - Presenta la respuesta clara y concisa
   - Explica tu razonamiento

Sé RIGUROSO. Sigue cada paso en orden. No saltes pasos.
PROMPT;

$agent1 = AgentBuilder::create()
    // Proveedor OpenRouter
    ->withProvider('openrouter', [
        'api_key' => $apiKey,
        'model' => 'anthropic/claude-3-sonnet',
    ])
    ->withName('Structured Thinker Agent')
    ->withSystemPrompt('Eres un analista de datos experto.')
    // Custom thought prompt para pensamiento estructurado
    ->withThoughtPrompt($structuredThoughtPrompt)
    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withRequiredThought(true)  // Requiere pensamiento antes de actuar
    // Herramientas
    ->withTools([new AnalysisTool()])
    ->skipApproval()
    ->build();

echo "✅ Agente 1 creado con pensamiento estructurado\n\n";

$task1 = 'Analiza las ventas de Q1 y busca tendencias. Luego identifica cualquier anomalía en datos de clientes.';
echo "📋 Tarea: {$task1}\n";
echo "─────────────────────\n\n";

try {
    $response1 = $agent1->chat($task1);
    echo "🤖 Respuesta (Pensamiento Estructurado):\n";
    echo $response1->getContent() . "\n\n";
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n\n";
}

// ============================================================================
// Ejemplo 2: Pensamiento Crítico (Critical Thinking)
// ============================================================================

echo "\n═════════════════════════════════════════════════════════\n\n";
echo "📌 Ejemplo 2: Pensamiento Crítico (Critical Thinking)\n";
echo "─────────────────────────────────────────────────────────\n\n";

$criticalThoughtPrompt = <<<'PROMPT'
Razona de manera CRÍTICA y RIGUROSA:

ANTES de actuar, pregúntate:
✓ ¿Es esta realmente la mejor herramienta?
✓ ¿Hay suposiciones ocultas?
✓ ¿Qué información podría estar faltando?
✓ ¿Hay casos extremos o excepciones?

DURANTE la ejecución:
✓ Cuestiona cada resultado
✓ Verifica si el resultado tiene sentido
✓ Identifica datos inconsistentes
✓ Busca patrones sospechosos

DESPUÉS de actuar:
✓ ¿Las conclusiones están justificadas?
✓ ¿Hay explicaciones alternativas?
✓ ¿Cuál es la confianza en tu análisis (alta/media/baja)?

Sé escéptico. Busca evidencia. No aceptes conclusiones fáciles.
PROMPT;

$agent2 = AgentBuilder::create()
    // Proveedor OpenRouter con modelo más potente
    ->withProvider('openrouter', [
        'api_key' => $apiKey,
        'model' => 'anthropic/claude-3-opus',
    ])
    ->withName('Critical Thinker Agent')
    ->withSystemPrompt(
        'Eres un investigador que duda de todo. '
        . 'Aplica pensamiento crítico a cada conclusión.'
    )
    // Custom thought prompt para pensamiento crítico
    ->withThoughtPrompt($criticalThoughtPrompt)
    // Configuración ReAct
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->withRequiredThought(true)
    // Herramientas
    ->withTools([new AnalysisTool()])
    ->skipApproval()
    ->build();

echo "✅ Agente 2 creado con pensamiento crítico\n\n";

$task2 = 'Hubo un aumento del 30% en cancelaciones. ¿Cuáles podrían ser las causas reales?';
echo "📋 Tarea: {$task2}\n";
echo "─────────────────────\n\n";

try {
    $response2 = $agent2->chat($task2);
    echo "🤖 Respuesta (Pensamiento Crítico):\n";
    echo $response2->getContent() . "\n\n";
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n\n";
}

// ============================================================================
// Ejemplo 3: Pensamiento Minimalista (Minimal Reasoning)
// ============================================================================

echo "\n═════════════════════════════════════════════════════════\n\n";
echo "📌 Ejemplo 3: Pensamiento Minimalista (Rápido y Directo)\n";
echo "─────────────────────────────────────────────────────────\n\n";

$minimalThoughtPrompt = <<<'PROMPT'
Razona de forma RÁPIDA y DIRECTA:

Para cada pregunta:
1. Identifica la herramienta necesaria (máximo 5 segundos)
2. Úsala sin vacilación
3. Obtén el resultado
4. Sintetiza la respuesta

NO pierdas tiempo en:
- Análisis profundos innecesarios
- Validaciones excesivas
- Alternativas que no pedí

Sé directo. Sé rápido. Sé preciso.
PROMPT;

$agent3 = AgentBuilder::create()
    ->withProvider('openrouter', [
        'api_key' => $apiKey,
        'model' => 'openai/gpt-4-turbo',
    ])
    ->withName('Fast Thinker Agent')
    ->withSystemPrompt('Eres una máquina de respuestas rápidas y precisas.')
    // Custom thought prompt minimalista
    ->withThoughtPrompt($minimalThoughtPrompt)
    // Configuración ReAct con menos pasos
    ->withReActMode(true)
    ->withMaxReasoningSteps(2)  // Menos pasos para más velocidad
    ->withRequiredThought(true)
    // Herramientas
    ->withTools([new AnalysisTool()])
    ->skipApproval()
    ->build();

echo "✅ Agente 3 creado con pensamiento minimalista\n\n";

$task3 = 'Resumen de desempeño del sistema.';
echo "📋 Tarea: {$task3}\n";
echo "─────────────────────\n\n";

try {
    $response3 = $agent3->chat($task3);
    echo "🤖 Respuesta (Pensamiento Rápido):\n";
    echo $response3->getContent() . "\n\n";
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n\n";
}

// ============================================================================
// Resumen
// ============================================================================

echo "═════════════════════════════════════════════════════════\n\n";
echo "📚 Resumen de Estrategias de Pensamiento\n";
echo "─────────────────────────────────────────────────────────\n\n";

echo "✓ Estructurado: Ideal para análisis complejos, reportes\n";
echo "✓ Crítico: Ideal para investigación, verificación, auditoría\n";
echo "✓ Minimalista: Ideal para queries rápidas, respuestas inmediatas\n\n";

echo "Puedes mezclar estrategias combinando:\n";
echo "  - withThoughtPrompt()       # Controlar el razonamiento\n";
echo "  - withThoughtModel()        # Cambiar modelo para pensar\n";
echo "  - withThoughtTemperature()  # Ajustar creatividad del pensamiento\n\n";

echo "═════════════════════════════════════════════════════════\n";
echo "✅ Demostración completada!\n";
