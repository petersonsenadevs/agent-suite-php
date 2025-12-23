<?php

declare(strict_types=1);

/**
 * Ejemplo 01: Tracing Basico
 *
 * Este ejemplo demuestra como configurar y usar el sistema de
 * trazabilidad distribuida con diferentes exportadores.
 *
 * @package AgentPHP\Examples\Tracing
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tracing\Tracer;
use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\Exporters\ConsoleExporter;
use AgentPHP\Tracing\Exporters\JsonExporter;

echo "=== Sistema de Trazabilidad - Ejemplo Basico ===\n\n";

// ============================================================================
// SECCION 1: Configurar Tracer Global
// ============================================================================

echo "--- Configurando Tracer Global ---\n\n";

// Obtener instancia singleton del tracer
$tracer = Tracer::getInstance('mi-aplicacion-agente');

// Agregar exportador de consola con formato detallado
$tracer->addExporter(new ConsoleExporter(
    ConsoleExporter::FORMAT_DETAILED,
    true // Usar colores
));

// Agregar exportador JSON
$tracer->addExporter(new JsonExporter(
    __DIR__ . '/traces.jsonl',
    true,  // Append
    false  // Sin pretty print para JSONL
));

// Agregar atributos globales
$tracer->setGlobalAttributes([
    'environment' => 'development',
    'version' => '1.0.0',
]);

echo "Tracer configurado con exportadores: Console, JSON\n\n";

// ============================================================================
// SECCION 2: Tracing Manual
// ============================================================================

echo "--- Tracing Manual ---\n\n";

// Iniciar una traza manualmente
$rootSpan = $tracer->startTrace('proceso-principal', Span::KIND_INTERNAL, [
    'proceso.tipo' => 'ejemplo',
]);

// Simular trabajo
usleep(100000); // 100ms

// Crear span hijo
$childSpan = $tracer->startSpan('operacion-secundaria', Span::KIND_INTERNAL);
$childSpan->setAttribute('operacion.id', '12345');

// Simular trabajo del hijo
usleep(50000); // 50ms

// Agregar evento
$childSpan->addEvent('checkpoint', [
    'mensaje' => 'Operacion completada exitosamente',
]);

// Finalizar spans
$tracer->endSpan($childSpan);
$tracer->endSpan($rootSpan);

echo "Traza manual completada\n\n";

// Flush para ver resultados
$tracer->flush();

// ============================================================================
// SECCION 3: Tracing con Closure
// ============================================================================

echo "\n--- Tracing con Closure ---\n\n";

// Usar el metodo trace() para automatico start/end
$resultado = $tracer->trace(
    'calcular-fibonacci',
    function (Span $span) {
        $span->setAttribute('algoritmo', 'recursivo');

        // Calcular fibonacci
        $n = 20;
        $span->setAttribute('input.n', $n);

        $fib = function ($n) use (&$fib) {
            if ($n <= 1) return $n;
            return $fib($n - 1) + $fib($n - 2);
        };

        $resultado = $fib($n);
        $span->setAttribute('output.resultado', $resultado);

        return $resultado;
    },
    Span::KIND_INTERNAL,
    ['tipo' => 'calculo-matematico']
);

echo "Fibonacci(20) = {$resultado}\n\n";
$tracer->flush();

// ============================================================================
// SECCION 4: Tracing de Operaciones LLM
// ============================================================================

echo "\n--- Tracing de Operaciones LLM (Simulado) ---\n\n";

// Simular una llamada LLM con tracing
$llmSpan = $tracer->startTrace('llm-completion', Span::KIND_LLM);

// Simular la llamada
usleep(200000); // 200ms

// Establecer atributos LLM
$llmSpan->setLLMAttributes(
    'openai',
    'gpt-4',
    150,   // Input tokens
    250,   // Output tokens
    0.012  // Costo estimado
);

$llmSpan->addEvent('request', [
    'messages_count' => 3,
]);

$llmSpan->addEvent('response', [
    'finish_reason' => 'stop',
]);

$tracer->endSpan($llmSpan);
$tracer->flush();

echo "Simulacion LLM completada\n\n";

// ============================================================================
// SECCION 5: Tracing con Herramientas
// ============================================================================

echo "--- Tracing de Herramientas (Simulado) ---\n\n";

// Crear span para ejecucion de herramienta
$toolTrace = $tracer->startTrace('agent-chat', Span::KIND_AGENT);
$toolTrace->setAttribute('agent.name', 'agente-ejemplo');

// Simular pensamiento
$thoughtSpan = $tracer->startSpan('react-thought', Span::KIND_INTERNAL);
$thoughtSpan->setAttribute('step', 1);
usleep(50000);
$tracer->endSpan($thoughtSpan);

// Simular llamada a herramienta
$toolSpan = $tracer->startSpan('tool-execution', Span::KIND_TOOL);
$toolSpan->setAttribute('tool.name', 'calculator');
$toolSpan->setAttribute('tool.arguments', json_encode(['expression' => '2 + 2']));
usleep(30000);
$toolSpan->setAttribute('tool.result', '4');
$tracer->endSpan($toolSpan);

// Simular respuesta final
$responseSpan = $tracer->startSpan('generate-response', Span::KIND_LLM);
$responseSpan->setLLMAttributes('openai', 'gpt-4', 100, 50, 0.005);
usleep(100000);
$tracer->endSpan($responseSpan);

$tracer->endSpan($toolTrace);
$tracer->flush();

echo "Tracing de herramientas completado\n\n";

// ============================================================================
// SECCION 6: Manejo de Errores en Tracing
// ============================================================================

echo "--- Manejo de Errores ---\n\n";

$errorSpan = $tracer->startTrace('operacion-con-error', Span::KIND_INTERNAL);

try {
    // Simular un error
    throw new RuntimeException('Algo salio mal!');
} catch (Throwable $e) {
    $errorSpan->recordException($e);
    echo "Error capturado y registrado en el span\n";
}

$tracer->endSpan($errorSpan);
$tracer->flush();

// ============================================================================
// SECCION 7: Estadisticas del Tracer
// ============================================================================

echo "\n--- Estadisticas del Tracer ---\n\n";

$stats = $tracer->getStats();
echo "Servicio: {$stats['service_name']}\n";
echo "Habilitado: " . ($stats['enabled'] ? 'Si' : 'No') . "\n";
echo "Spans activos: {$stats['active_spans']}\n";
echo "Spans pendientes: {$stats['pending_spans']}\n";
echo "Exportadores: {$stats['exporters']}\n\n";

// ============================================================================
// SECCION 8: Ver Ultima Traza
// ============================================================================

echo "--- Ultima Traza Completada ---\n\n";

$lastTrace = $tracer->getLastTrace();
if ($lastTrace !== null) {
    echo "Nombre: {$lastTrace->getName()}\n";
    echo "Trace ID: {$lastTrace->getContext()->getTraceId()}\n";
    echo "Duracion: " . round($lastTrace->getDurationMs(), 2) . "ms\n";
    echo "Estado: {$lastTrace->getStatus()}\n";
}

// ============================================================================
// SECCION 9: Formato Arbol
// ============================================================================

echo "\n--- Formato Arbol ---\n\n";

// Crear nueva traza para mostrar en formato arbol
$treeTracer = new Tracer('tree-demo');
$treeTracer->addExporter(new ConsoleExporter(ConsoleExporter::FORMAT_TREE));

$root = $treeTracer->startTrace('workflow', Span::KIND_WORKFLOW);

$step1 = $treeTracer->startSpan('paso-1-analisis', Span::KIND_AGENT);
usleep(10000);
$treeTracer->endSpan($step1);

$step2 = $treeTracer->startSpan('paso-2-procesamiento', Span::KIND_AGENT);

$sub1 = $treeTracer->startSpan('sub-tarea-a', Span::KIND_LLM);
usleep(10000);
$treeTracer->endSpan($sub1);

$sub2 = $treeTracer->startSpan('sub-tarea-b', Span::KIND_TOOL);
usleep(10000);
$treeTracer->endSpan($sub2);

$treeTracer->endSpan($step2);

$step3 = $treeTracer->startSpan('paso-3-finalizacion', Span::KIND_AGENT);
usleep(10000);
$treeTracer->endSpan($step3);

$treeTracer->endSpan($root);
$treeTracer->flush();

// ============================================================================
// Cleanup
// ============================================================================

echo "\n--- Finalizando ---\n\n";

$tracer->shutdown();
$treeTracer->shutdown();

echo "Trazas exportadas a: " . __DIR__ . "/traces.jsonl\n";
echo "\n=== Fin del Ejemplo de Tracing ===\n";
