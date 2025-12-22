<?php

declare(strict_types=1);

/**
 * Ejemplo 01: MultiAgentOrchestrator - Round Robin Basico
 *
 * Este ejemplo demuestra el uso basico del orquestador con
 * la estrategia round-robin que distribuye solicitudes
 * secuencialmente entre los agentes registrados.
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;

echo "=== MultiAgentOrchestrator - Round Robin Basico ===\n\n";

// ============================================================================
// SECCION 1: Crear Agentes con Diferentes Personalidades
// ============================================================================

$apiKey = requireEnv('OPENAI_API_KEY');

// Agente optimista
$agenteOptimista = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('optimista')
    ->withSystemPrompt(
        'Eres un asistente extremadamente optimista y positivo. ' .
        'Siempre ves el lado bueno de las cosas. ' .
        'Responde de forma breve (1-2 oraciones).'
    )
    ->withTemperature(0.8)
    ->withMaxTokens(100)
    ->build();

// Agente realista
$agenteRealista = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('realista')
    ->withSystemPrompt(
        'Eres un asistente muy realista y practico. ' .
        'Das respuestas equilibradas sin exagerar. ' .
        'Responde de forma breve (1-2 oraciones).'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(100)
    ->build();

// Agente pesimista
$agentePesimista = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('pesimista')
    ->withSystemPrompt(
        'Eres un asistente cauteloso que siempre considera los riesgos. ' .
        'Adviertes sobre posibles problemas. ' .
        'Responde de forma breve (1-2 oraciones).'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(100)
    ->build();

// ============================================================================
// SECCION 2: Crear y Configurar el Orquestador
// ============================================================================

echo "--- Creando Orquestador ---\n\n";

// Metodo 1: Usando create() y register()
$orchestrator = MultiAgentOrchestrator::create('round-robin-demo');

$orchestrator->register($agenteOptimista, 'optimista');
$orchestrator->register($agenteRealista, 'realista');
$orchestrator->register($agentePesimista, 'pesimista');

// Establecer estrategia (round_robin es la por defecto)
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_ROUND_ROBIN);

echo "Agentes registrados: " . implode(', ', $orchestrator->getAgentNames()) . "\n";
echo "Estrategia: " . $orchestrator->getStrategy() . "\n";
echo "Total agentes: " . $orchestrator->count() . "\n\n";

// ============================================================================
// SECCION 3: Demostrar Round Robin
// ============================================================================

echo "--- Demostracion Round Robin ---\n\n";

$preguntas = [
    '¿Que opinas de aprender a programar?',
    '¿Es buena idea emprender un negocio?',
    '¿Deberia invertir en criptomonedas?',
    '¿Que piensas del trabajo remoto?',
    '¿Vale la pena estudiar una maestria?',
    '¿Es buena idea cambiar de carrera?',
];

foreach ($preguntas as $index => $pregunta) {
    $numeroSolicitud = $index + 1;
    $agenteEsperado = match ($index % 3) {
        0 => 'optimista',
        1 => 'realista',
        2 => 'pesimista',
    };

    echo "Solicitud #{$numeroSolicitud}\n";
    echo "Pregunta: {$pregunta}\n";
    echo "Agente esperado: {$agenteEsperado}\n";

    $response = $orchestrator->chat($pregunta);

    echo "Respuesta: " . $response->getContent() . "\n";
    echo "---\n\n";
}

// ============================================================================
// SECCION 4: Ver Historial
// ============================================================================

echo "--- Historial de Ejecucion ---\n\n";

$history = $orchestrator->getHistory();
echo "Total entradas en historial: " . count($history) . "\n\n";

foreach ($history as $index => $entry) {
    echo "Entrada #" . ($index + 1) . ":\n";
    echo "  Agente: {$entry['agent']}\n";
    echo "  Input: " . substr($entry['input'], 0, 50) . "...\n";
    echo "  Timestamp: " . date('Y-m-d H:i:s', $entry['timestamp']) . "\n";
}

// ============================================================================
// SECCION 5: Estadisticas
// ============================================================================

echo "\n--- Estadisticas ---\n\n";

$stats = $orchestrator->getStatistics();

echo "Total agentes: {$stats['total_agents']}\n";
echo "Total solicitudes: {$stats['total_requests']}\n\n";

echo "Solicitudes por agente:\n";
foreach ($stats['agents'] as $nombre => $agentStats) {
    echo "  - {$nombre}: {$agentStats['requests']} solicitudes\n";
}

// ============================================================================
// SECCION 6: Metodo Alternativo - registerMany
// ============================================================================

echo "\n--- Metodo Alternativo: registerMany ---\n\n";

$orchestrator2 = MultiAgentOrchestrator::create('round-robin-demo-2');

$orchestrator2->registerMany([
    'optimista' => $agenteOptimista,
    'realista' => $agenteRealista,
    'pesimista' => $agentePesimista,
]);

echo "Agentes registrados con registerMany: " . implode(', ', $orchestrator2->getAgentNames()) . "\n";

// ============================================================================
// SECCION 7: Reset y Limpieza
// ============================================================================

echo "\n--- Reset ---\n\n";

// Limpiar solo historial
$orchestrator->clearHistory();
echo "Historial limpiado. Entradas: " . count($orchestrator->getHistory()) . "\n";

// Reset completo (incluyendo agentes)
$orchestrator->resetAll();
echo "Reset completo realizado.\n";

echo "\n=== Fin del Ejemplo Round Robin ===\n";
