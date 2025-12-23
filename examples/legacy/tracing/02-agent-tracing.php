<?php

declare(strict_types=1);

/**
 * Ejemplo 02: Tracing con Agent
 *
 * Este ejemplo demuestra como usar el sistema de trazabilidad
 * integrado con AgentBuilder para ver todas las operaciones
 * del agente incluyendo llamadas LLM, herramientas y ReAct.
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

echo "=== Tracing Integrado con Agent ===\n\n";

$openaiKey = requireEnv('OPENAI_API_KEY');

// ============================================================================
// SECCION 1: Configurar Tracer Global
// ============================================================================

echo "--- Configurando Sistema de Trazabilidad ---\n\n";

$tracer = Tracer::getInstance('agent-php-demo');

// Usar formato arbol para ver la jerarquia
$tracer->addExporter(new ConsoleExporter(
    ConsoleExporter::FORMAT_TREE,
    true
));

// Tambien guardar en JSON para analisis posterior
$tracer->addExporter(new JsonExporter(
    __DIR__ . '/agent-traces.jsonl',
    true,
    true // Pretty print para debug
));

$tracer->setGlobalAttributes([
    'app.name' => 'agent-tracing-demo',
    'app.version' => '1.0.0',
    'environment' => 'development',
]);

echo "Tracer configurado.\n\n";

// ============================================================================
// SECCION 2: Crear Herramientas con Tracing
// ============================================================================

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza calculos matematicos basicos.';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'operation' => [
                'type' => 'string',
                'enum' => ['add', 'subtract', 'multiply', 'divide'],
                'description' => 'La operacion a realizar',
            ],
            'a' => [
                'type' => 'number',
                'description' => 'Primer numero',
            ],
            'b' => [
                'type' => 'number',
                'description' => 'Segundo numero',
            ],
        ],
        'required' => ['operation', 'a', 'b'],
    ];

    protected function handle(array $arguments): string
    {
        $tracer = Tracer::getInstance();
        $span = $tracer->startSpan('calculator.compute', Span::KIND_INTERNAL);
        $span->setAttributes([
            'calculator.operation' => $arguments['operation'],
            'calculator.a' => $arguments['a'],
            'calculator.b' => $arguments['b'],
        ]);

        try {
            $a = $arguments['a'];
            $b = $arguments['b'];

            $result = match ($arguments['operation']) {
                'add' => $a + $b,
                'subtract' => $a - $b,
                'multiply' => $a * $b,
                'divide' => $b != 0 ? $a / $b : 'Error: Division by zero',
                default => 'Operacion no soportada',
            };

            $span->setAttribute('calculator.result', $result);
            $span->setStatus(Span::STATUS_OK);

            return json_encode([
                'operation' => $arguments['operation'],
                'a' => $a,
                'b' => $b,
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            $span->recordException($e);
            throw $e;
        } finally {
            $tracer->endSpan($span);
        }
    }
}

class WeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Obtiene el clima actual de una ciudad.';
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

    protected function handle(array $arguments): string
    {
        $tracer = Tracer::getInstance();
        $span = $tracer->startSpan('weather.fetch', Span::KIND_INTERNAL);
        $span->setAttribute('weather.city', $arguments['city']);

        try {
            // Simular llamada a API de clima
            usleep(100000); // 100ms

            $weatherData = [
                'Madrid' => ['temp' => 22, 'condition' => 'Soleado', 'humidity' => 45],
                'London' => ['temp' => 15, 'condition' => 'Nublado', 'humidity' => 75],
                'Tokyo' => ['temp' => 28, 'condition' => 'Despejado', 'humidity' => 60],
                'New York' => ['temp' => 18, 'condition' => 'Parcialmente nublado', 'humidity' => 55],
            ];

            $city = $arguments['city'];
            $data = $weatherData[$city] ?? [
                'temp' => rand(10, 30),
                'condition' => 'Desconocido',
                'humidity' => rand(30, 80),
            ];

            $span->setAttributes([
                'weather.temperature' => $data['temp'],
                'weather.condition' => $data['condition'],
            ]);
            $span->setStatus(Span::STATUS_OK);

            return json_encode([
                'city' => $city,
                'temperature' => $data['temp'] . '°C',
                'condition' => $data['condition'],
                'humidity' => $data['humidity'] . '%',
            ]);
        } finally {
            $tracer->endSpan($span);
        }
    }
}

// ============================================================================
// SECCION 3: Crear Agent con Tracing Habilitado
// ============================================================================

echo "--- Creando Agent con Tracing ---\n\n";

$agent = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('asistente-demo')
    ->withSystemPrompt(
        'Eres un asistente util que puede realizar calculos matematicos y consultar el clima. ' .
        'Usa las herramientas disponibles cuando sea necesario.'
    )
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
    ])
    ->withTemperature(0.7)
    ->withMaxTokens(500)
    ->withTracing(true)
    ->build();

// Configurar callbacks para agregar mas informacion al trace
$agent->beforeChat(function (string $input, array $options) use ($tracer) {
    $tracer->addEvent('chat.input_received', [
        'input_length' => strlen($input),
    ]);
});

$agent->afterChat(function (string $input, Response $response) use ($tracer) {
    $usage = $response->getUsage();
    if ($usage) {
        $tracer->setAttribute('llm.total_tokens', $usage->getTotalTokens());
    }
});

$agent->beforeTool(function (ToolCall $toolCall) use ($tracer) {
    $tracer->addEvent('tool.invoked', [
        'tool.name' => $toolCall->getName(),
    ]);
});

$agent->afterTool(function (ToolCall $toolCall, ToolResult $result) use ($tracer) {
    $tracer->addEvent('tool.completed', [
        'tool.name' => $toolCall->getName(),
        'tool.success' => $result->isSuccess(),
    ]);
});

echo "Agent creado con tracing habilitado.\n\n";

// ============================================================================
// SECCION 4: Ejecutar Chat Simple con Trace
// ============================================================================

echo "=== Chat Simple ===\n\n";

$rootSpan = $tracer->startTrace('chat-simple', Span::KIND_AGENT);
$rootSpan->setAttribute('agent.name', 'asistente-demo');

$prompt1 = "Hola, como estas?";
echo "Usuario: {$prompt1}\n\n";

$response1 = $agent->chat($prompt1);

echo "Asistente: {$response1->getContent()}\n\n";

$tracer->endSpan($rootSpan);
$tracer->flush();

echo "\n--- Trace del Chat Simple ---\n";

// ============================================================================
// SECCION 5: Chat con Uso de Herramientas
// ============================================================================

echo "\n=== Chat con Herramientas ===\n\n";

$agent->reset();

$toolSpan = $tracer->startTrace('chat-with-tools', Span::KIND_AGENT);
$toolSpan->setAttribute('agent.name', 'asistente-demo');
$toolSpan->setAttribute('tools.available', 2);

$prompt2 = "Cuanto es 125 multiplicado por 48?";
echo "Usuario: {$prompt2}\n\n";

$response2 = $agent->chat($prompt2);

echo "Asistente: {$response2->getContent()}\n";

if ($response2->hasToolCalls()) {
    $toolSpan->setAttribute('tools.called', count($response2->getToolCalls()));
}

$usage2 = $response2->getUsage();
if ($usage2) {
    $toolSpan->setLLMAttributes(
        'openai',
        'gpt-4o-mini',
        $usage2->getInputTokens(),
        $usage2->getOutputTokens()
    );
}

$tracer->endSpan($toolSpan);
$tracer->flush();

echo "\n--- Trace del Chat con Herramientas ---\n";

// ============================================================================
// SECCION 6: Chat con Multiples Herramientas
// ============================================================================

echo "\n=== Chat con Multiples Consultas ===\n\n";

$agent->reset();

$multiSpan = $tracer->startTrace('chat-multi-query', Span::KIND_AGENT);
$multiSpan->setAttribute('agent.name', 'asistente-demo');

$prompt3 = "Cual es el clima en Madrid y cuanto es 100 dividido entre 4?";
echo "Usuario: {$prompt3}\n\n";

$response3 = $agent->chat($prompt3);

echo "Asistente: {$response3->getContent()}\n";

$tracer->endSpan($multiSpan);
$tracer->flush();

echo "\n--- Trace del Chat Multi-Query ---\n";

// ============================================================================
// SECCION 7: Chat con Modo ReAct
// ============================================================================

echo "\n=== Chat con Modo ReAct ===\n\n";

$reactAgent = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('react-agent')
    ->withSystemPrompt(
        'Eres un asistente analitico. Piensa paso a paso antes de responder.'
    )
    ->withTools([
        new CalculatorTool(),
        new WeatherTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(3)
    ->withTracing(true)
    ->build();

// Agregar callbacks de ReAct para tracing
$reactAgent->onThought(function (int $step, ?string $thought) use ($tracer) {
    if ($thought) {
        $span = $tracer->startSpan("react.thought.{$step}", Span::KIND_INTERNAL);
        $span->setAttribute('react.step', $step);
        $span->setAttribute('react.type', 'thought');
        $span->setAttribute('thought.length', strlen($thought));
        $tracer->endSpan($span);
    }
});

$reactAgent->onAction(function (int $step, Response $response) use ($tracer) {
    $span = $tracer->startSpan("react.action.{$step}", Span::KIND_INTERNAL);
    $span->setAttribute('react.step', $step);
    $span->setAttribute('react.type', 'action');
    $span->setAttribute('tools.count', count($response->getToolCalls()));
    $tracer->endSpan($span);
});

$reactAgent->onObservation(function (int $step, array $results) use ($tracer) {
    $span = $tracer->startSpan("react.observation.{$step}", Span::KIND_INTERNAL);
    $span->setAttribute('react.step', $step);
    $span->setAttribute('react.type', 'observation');
    $span->setAttribute('results.count', count($results));
    $tracer->endSpan($span);
});

$reactSpan = $tracer->startTrace('chat-react-mode', Span::KIND_AGENT);
$reactSpan->setAttribute('agent.name', 'react-agent');
$reactSpan->setAttribute('react.enabled', true);
$reactSpan->setAttribute('react.max_steps', 3);

$prompt4 = "Si el clima en Tokyo es de 28 grados y quiero convertirlo a Fahrenheit, cual seria la temperatura? Usa la formula: F = C * 9/5 + 32";
echo "Usuario: {$prompt4}\n\n";

$response4 = $reactAgent->chat($prompt4);

echo "Asistente: {$response4->getContent()}\n";

// Agregar estadisticas de ReAct al span
$reactStats = $reactAgent->getReActStatistics();
if ($reactStats) {
    $reactSpan->setAttributes([
        'react.total_steps' => $reactStats['total_steps'] ?? 0,
        'react.thought_count' => $reactStats['thought_count'] ?? 0,
        'react.action_count' => $reactStats['action_count'] ?? 0,
    ]);
}

$tracer->endSpan($reactSpan);
$tracer->flush();

echo "\n--- Trace del Chat ReAct ---\n";

// ============================================================================
// SECCION 8: Ver Resumen de Trazas
// ============================================================================

echo "\n=== Resumen de Trazabilidad ===\n\n";

$stats = $tracer->getStats();
echo "Servicio: {$stats['service_name']}\n";
echo "Exportadores activos: {$stats['exporters']}\n";

$lastTrace = $tracer->getLastTrace();
if ($lastTrace) {
    echo "\nUltima traza:\n";
    echo "  Nombre: {$lastTrace->getName()}\n";
    echo "  Trace ID: {$lastTrace->getContext()->getTraceId()}\n";
    echo "  Duracion: " . round($lastTrace->getDurationMs(), 2) . "ms\n";
    echo "  Estado: {$lastTrace->getStatus()}\n";

    $children = $lastTrace->getChildren();
    if (!empty($children)) {
        echo "  Spans hijos: " . count($children) . "\n";
    }
}

// ============================================================================
// Cleanup
// ============================================================================

echo "\n--- Finalizando ---\n\n";

$tracer->shutdown();

echo "Trazas exportadas a:\n";
echo "  - Consola (formato arbol)\n";
echo "  - " . __DIR__ . "/agent-traces.jsonl\n";

echo "\n=== Fin del Ejemplo de Agent Tracing ===\n";
