<?php

declare(strict_types=1);

/**
 * Ejemplo 06: AgentWorkflow - Flujos de Trabajo con Agentes
 *
 * Este ejemplo demuestra como usar AgentWorkflow para crear
 * flujos de trabajo complejos con condiciones y ramificaciones.
 *
 * Casos de uso:
 * - Pipelines de procesamiento de datos
 * - Flujos de atencion al cliente
 * - Procesos de aprobacion
 * - Cadenas de razonamiento
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentWorkflow;
use AgentPHP\Core\Response;

echo "=== AgentWorkflow - Flujos de Trabajo con Agentes ===\n\n";

$openaiKey = requireEnv('OPENAI_API_KEY');

// ============================================================================
// SECCION 1: Workflow Lineal Simple
// ============================================================================

echo "--- Workflow Lineal Simple ---\n\n";

// Crear agentes para el workflow
$analizador = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('analizador')
    ->withSystemPrompt(
        'Eres un analizador de texto. Tu tarea es analizar el texto proporcionado ' .
        'e identificar los puntos clave, temas principales y sentimiento general.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(300)
    ->build();

$resumidor = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('resumidor')
    ->withSystemPrompt(
        'Eres un resumidor experto. Toma el analisis proporcionado y crea ' .
        'un resumen ejecutivo conciso de no mas de 3 oraciones.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(150)
    ->build();

$traductor = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('traductor')
    ->withSystemPrompt(
        'Eres un traductor profesional. Traduce el texto al ingles ' .
        'manteniendo el tono y significado original.'
    )
    ->withTemperature(0.2)
    ->withMaxTokens(200)
    ->build();

// Crear workflow lineal
$workflowLineal = AgentWorkflow::create('procesamiento-texto')
    ->step('analizar', $analizador, 'resumir')
    ->step('resumir', $resumidor, 'traducir')
    ->step('traducir', $traductor);

// Configurar callbacks
$workflowLineal->on('on_step_complete', function (string $step, Response $response, float $duration) {
    echo "[Paso: {$step}] Completado en " . round($duration * 1000) . "ms\n";
    echo "Resultado: " . substr($response->getContent(), 0, 100) . "...\n\n";
});

$textoEntrada = "La inteligencia artificial esta transformando rapidamente el panorama empresarial. " .
    "Las empresas que adoptan IA tempranamente estan viendo mejoras significativas en eficiencia " .
    "y reduccion de costos. Sin embargo, tambien surgen preocupaciones sobre el impacto en el empleo " .
    "y la necesidad de regulaciones eticas.";

echo "Texto de entrada:\n\"{$textoEntrada}\"\n\n";
echo "Ejecutando workflow lineal...\n\n";

$resultado = $workflowLineal->execute($textoEntrada);

echo "=== Resultado Final ===\n";
echo "Estado: {$resultado->getStatus()}\n";
echo "Pasos ejecutados: {$resultado->getStepCount()}\n";
echo "Duracion total: " . round($resultado->getTotalDuration() * 1000) . "ms\n\n";
echo "Contenido final:\n{$resultado->getFinalContent()}\n\n";

// ============================================================================
// SECCION 2: Workflow con Condiciones
// ============================================================================

echo "--- Workflow con Condiciones ---\n\n";

// Crear agentes especializados
$clasificador = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('clasificador')
    ->withSystemPrompt(
        'Clasificas solicitudes de soporte. Responde SOLO con una de estas categorias: ' .
        'TECNICO, FACTURACION, VENTAS, GENERAL. Luego proporciona una breve explicacion.'
    )
    ->withTemperature(0.2)
    ->withMaxTokens(100)
    ->build();

$soporteTecnico = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('soporte-tecnico')
    ->withSystemPrompt(
        'Eres un experto en soporte tecnico. Proporciona soluciones detalladas ' .
        'para problemas tecnicos de software y hardware.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(300)
    ->build();

$soporteFacturacion = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('soporte-facturacion')
    ->withSystemPrompt(
        'Eres un especialista en facturacion y pagos. Ayudas con ' .
        'consultas sobre facturas, pagos y suscripciones.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(300)
    ->build();

$soporteVentas = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('soporte-ventas')
    ->withSystemPrompt(
        'Eres un representante de ventas. Ayudas con informacion de productos, ' .
        'precios y proceso de compra.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(300)
    ->build();

$soporteGeneral = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('soporte-general')
    ->withSystemPrompt(
        'Eres un agente de soporte general. Ayudas con consultas ' .
        'que no encajan en categorias especificas.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(300)
    ->build();

$finalizador = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('finalizador')
    ->withSystemPrompt(
        'Formateas la respuesta final para el cliente. Agrega un saludo cordial ' .
        'al inicio y una despedida al final. Mantén la respuesta profesional.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(400)
    ->build();

// Crear workflow con condiciones
$workflowSoporte = AgentWorkflow::create('soporte-cliente')
    ->step('clasificar', $clasificador)
    ->step('tecnico', $soporteTecnico, 'finalizar')
    ->step('facturacion', $soporteFacturacion, 'finalizar')
    ->step('ventas', $soporteVentas, 'finalizar')
    ->step('general', $soporteGeneral, 'finalizar')
    ->step('finalizar', $finalizador)
    ->startWith('clasificar')
    // Condiciones basadas en la clasificacion
    ->whenContains('clasificar', ['TECNICO'], 'tecnico', 'check_facturacion')
    ->whenContains('clasificar', ['FACTURACION'], 'facturacion', 'check_ventas')
    ->whenContains('clasificar', ['VENTAS'], 'ventas', 'general');

// Usar condicion personalizada como alternativa
$workflowSoporte->when(
    'clasificar',
    function (Response $response) {
        $content = strtoupper($response->getContent() ?? '');
        if (str_contains($content, 'TECNICO')) {
            return true;
        }
        return false;
    },
    'tecnico'
);

// Configurar callback
$workflowSoporte->on('on_step_start', function (string $step, int $stepNum) {
    echo "[Paso {$stepNum}] Iniciando: {$step}\n";
});

// Probar con diferentes solicitudes
$solicitudes = [
    'Mi aplicacion se congela cuando intento exportar archivos PDF.',
    'No puedo ver mi ultima factura en el portal.',
    'Cuanto cuesta el plan empresarial?',
];

foreach ($solicitudes as $index => $solicitud) {
    echo "\n=== Solicitud " . ($index + 1) . " ===\n";
    echo "Cliente: \"{$solicitud}\"\n\n";

    $resultado = $workflowSoporte->execute($solicitud);

    echo "\nRespuesta:\n{$resultado->getFinalContent()}\n";
    echo "\nPasos: " . implode(' -> ', array_map(
        fn($s) => $s->getStepName(),
        $resultado->getStepResults()
    )) . "\n";
}

// ============================================================================
// SECCION 3: Workflow con Contexto Compartido
// ============================================================================

echo "\n\n--- Workflow con Contexto Compartido ---\n\n";

$investigador = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('investigador')
    ->withSystemPrompt(
        'Investigas y recopilas informacion sobre temas dados. ' .
        'Proporciona datos, estadisticas y hechos relevantes.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(400)
    ->build();

$analista = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('analista')
    ->withSystemPrompt(
        'Analizas informacion y extraes insights. ' .
        'Identificas patrones, tendencias y conclusiones.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(400)
    ->build();

$redactor = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('redactor')
    ->withSystemPrompt(
        'Redactas informes ejecutivos basados en analisis. ' .
        'Tu estilo es profesional, claro y orientado a la accion.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(500)
    ->build();

$workflowInforme = AgentWorkflow::create('generacion-informe')
    ->step('investigar', $investigador, 'analizar',
        'Investiga sobre el tema dado. Considera el contexto de la industria y audiencia.')
    ->step('analizar', $analista, 'redactar',
        'Analiza la investigacion anterior. Identifica los 3 insights mas importantes.')
    ->step('redactar', $redactor, null,
        'Redacta un informe ejecutivo basado en el analisis. Incluye recomendaciones.')
    ->setSharedContext([
        'industria' => 'Tecnologia',
        'audiencia' => 'Ejecutivos C-Level',
        'formato' => 'Informe ejecutivo de 1 pagina',
    ]);

$temaInforme = 'Tendencias de Inteligencia Artificial en 2024';

echo "Tema: \"{$temaInforme}\"\n";
echo "Contexto: Industria={$workflowInforme->getSharedContext()['industria']}, " .
     "Audiencia={$workflowInforme->getSharedContext()['audiencia']}\n\n";

$resultado = $workflowInforme->execute($temaInforme);

echo "=== Informe Generado ===\n";
echo $resultado->getFinalContent() . "\n\n";

// ============================================================================
// SECCION 4: Workflow con Callbacks Detallados
// ============================================================================

echo "--- Workflow con Monitoreo Detallado ---\n\n";

$workflowMonitoreado = AgentWorkflow::create('monitoreado')
    ->step('paso1', $analizador, 'paso2')
    ->step('paso2', $resumidor);

$workflowMonitoreado->on('on_workflow_start', function (string $input, array $steps) {
    echo ">>> Workflow iniciado\n";
    echo "    Input: " . substr($input, 0, 50) . "...\n";
    echo "    Pasos definidos: " . implode(', ', array_keys($steps)) . "\n\n";
});

$workflowMonitoreado->on('on_step_start', function (string $step, int $num) {
    echo ">>> Paso {$num} ({$step}) iniciando...\n";
});

$workflowMonitoreado->on('on_step_complete', function (string $step, Response $response, float $duration) {
    $tokens = $response->getUsage()?->getTotalTokens() ?? 'N/A';
    echo ">>> Paso {$step} completado\n";
    echo "    Duracion: " . round($duration * 1000) . "ms\n";
    echo "    Tokens: {$tokens}\n\n";
});

$workflowMonitoreado->on('on_workflow_complete', function ($result) {
    echo ">>> Workflow completado\n";
    echo "    Estado: {$result->getStatus()}\n";
    echo "    Pasos ejecutados: {$result->getStepCount()}\n";
    echo "    Duracion total: " . round($result->getTotalDuration() * 1000) . "ms\n\n";
});

$resultado = $workflowMonitoreado->execute(
    'El cambio climatico representa uno de los mayores desafios de nuestra era.'
);

echo "Resultado final: " . substr($resultado->getFinalContent(), 0, 150) . "...\n\n";

// ============================================================================
// SECCION 5: Informacion del Workflow
// ============================================================================

echo "--- Informacion del Workflow ---\n\n";

echo "Workflow: {$workflowLineal->getName()}\n";
echo "Pasos: " . implode(', ', $workflowLineal->getStepNames()) . "\n";
echo "Total pasos: {$workflowLineal->count()}\n";
echo "Ejecuciones historicas: " . count($workflowLineal->getExecutionHistory()) . "\n\n";

$info = $workflowLineal->toArray();
echo "Configuracion:\n";
echo json_encode($info, JSON_PRETTY_PRINT) . "\n";

echo "\n=== Fin del Ejemplo AgentWorkflow ===\n";
