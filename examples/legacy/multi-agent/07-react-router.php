<?php

declare(strict_types=1);

/**
 * Ejemplo 07: MultiAgentOrchestrator con ReAct Router
 *
 * Este ejemplo demuestra como usar un agente ReAct como router
 * inteligente para dirigir solicitudes a los agentes apropiados.
 *
 * Casos de uso:
 * - Enrutamiento inteligente basado en contexto
 * - Sistemas de soporte multi-departamento
 * - Asistentes virtuales con especializaciones
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;

echo "=== MultiAgentOrchestrator con ReAct Router ===\n\n";

$openaiKey = requireEnv('GOOGLE_API_KEY');

// ============================================================================
// SECCION 1: Crear Agentes Especializados
// ============================================================================

echo "--- Creando Agentes Especializados ---\n\n";

// Agente de Desarrollo
$desarrollador = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('desarrollador')
    ->withSystemPrompt(
        'Eres un desarrollador de software experto. Ayudas con preguntas sobre ' .
        'programacion, debugging, arquitectura de software, y mejores practicas de codigo. ' .
        'Proporcionas ejemplos de codigo cuando es util.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(500)
    ->build();

// Agente de DevOps
$devops = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('devops')
    ->withSystemPrompt(
        'Eres un ingeniero DevOps senior. Ayudas con preguntas sobre ' .
        'CI/CD, Docker, Kubernetes, cloud computing, infraestructura, y automatizacion. ' .
        'Das comandos y configuraciones especificas.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(500)
    ->build();

// Agente de Base de Datos
$dba = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('dba')
    ->withSystemPrompt(
        'Eres un administrador de bases de datos experto. Ayudas con ' .
        'SQL, optimizacion de queries, diseno de esquemas, y administracion de ' .
        'bases de datos como MySQL, PostgreSQL, MongoDB.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(500)
    ->build();

// Agente de Seguridad
$seguridad = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('seguridad')
    ->withSystemPrompt(
        'Eres un especialista en ciberseguridad. Ayudas con ' .
        'vulnerabilidades, mejores practicas de seguridad, autenticacion, ' .
        'encriptacion, y cumplimiento normativo.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(500)
    ->build();

// Agente General (fallback)
$general = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('general')
    ->withSystemPrompt(
        'Eres un asistente tecnico general. Ayudas con preguntas que ' .
        'no encajan en categorias especificas de desarrollo, devops, bases de datos o seguridad.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(400)
    ->build();

echo "Agentes creados: desarrollador, devops, dba, seguridad, general\n\n";

// ============================================================================
// SECCION 2: Crear Router ReAct
// ============================================================================

echo "--- Creando Router ReAct ---\n\n";

// El router es un agente ReAct que decide a cual agente enviar la solicitud
$router = AgentBuilder::create()
    ->withGoogle($openaiKey, 'gemini-2.5-flash')
    ->withName('router')
    ->withSystemPrompt(
        'Eres un router inteligente. Tu unica tarea es determinar cual agente especializado ' .
        'debe manejar una solicitud. Los agentes disponibles son:\n\n' .
        '- desarrollador: Preguntas de programacion, codigo, debugging, arquitectura\n' .
        '- devops: CI/CD, Docker, Kubernetes, cloud, infraestructura\n' .
        '- dba: SQL, bases de datos, queries, esquemas\n' .
        '- seguridad: Vulnerabilidades, autenticacion, encriptacion, compliance\n' .
        '- general: Todo lo demas\n\n' .
        'Responde SOLO con el nombre del agente, sin explicacion adicional.'
    )
    ->withTemperature(0.1)
    ->withMaxTokens(50)
    ->withReActMode(true)
    ->withThoughtModel('gpt-4o-mini', 0.2)
    ->withMaxReasoningSteps(2)
    ->build();

echo "Router ReAct creado con modelo de pensamiento separado\n\n";

// ============================================================================
// SECCION 3: Configurar Orquestador
// ============================================================================

echo "--- Configurando Orquestador ---\n\n";

$orchestrator = MultiAgentOrchestrator::create('tech-support')
    ->register($desarrollador, 'desarrollador', ['codigo', 'programacion', 'debug'])
    ->register($devops, 'devops', ['docker', 'kubernetes', 'ci/cd', 'cloud'])
    ->register($dba, 'dba', ['sql', 'database', 'query', 'mysql', 'postgresql'])
    ->register($seguridad, 'seguridad', ['security', 'vulnerabilidad', 'auth'])
    ->register($general, 'general', [])
    ->setDefaultAgent('general')
    ->withReActRouter($router);

// Configurar callbacks
$orchestrator->on('before_route', function (string $input) {
    echo "[Router] Analizando solicitud...\n";
});

$orchestrator->on('after_route', function (string $input, $response, string $agentName) {
    echo "[Router] Solicitud manejada por: {$agentName}\n\n";
});

echo "Orquestador configurado con estrategia REACT_ROUTER\n";
echo "Agentes registrados: " . implode(', ', $orchestrator->getAgentNames()) . "\n\n";

// ============================================================================
// SECCION 4: Probar Enrutamiento Inteligente
// ============================================================================

echo "--- Probando Enrutamiento Inteligente ---\n\n";

$consultas = [
    'Como puedo optimizar un query SQL que tarda mucho en ejecutarse?',
    'Necesito configurar un pipeline de CI/CD con GitHub Actions',
    'Como implemento autenticacion JWT en mi API REST?',
    'Tengo un bug en mi funcion de ordenamiento en Python',
    'Cual es la diferencia entre microservicios y monolito?',
];

foreach ($consultas as $index => $consulta) {
    echo "=== Consulta " . ($index + 1) . " ===\n";
    echo "Usuario: \"{$consulta}\"\n\n";

    $response = $orchestrator->chat($consulta);

    echo "Respuesta:\n";
    echo $response->getContent() . "\n";
    echo str_repeat('-', 60) . "\n\n";
}

// ============================================================================
// SECCION 5: Contexto Compartido con Router
// ============================================================================

echo "--- Contexto Compartido ---\n\n";

$orchestrator->setSharedContext([
    'proyecto' => 'E-commerce Laravel',
    'ambiente' => 'Produccion',
    'urgencia' => 'Alta',
]);

$consultaContexto = 'Estamos viendo errores 500 en checkout, como debugueo esto?';

echo "Contexto establecido: proyecto=E-commerce Laravel, ambiente=Produccion\n";
echo "Consulta: \"{$consultaContexto}\"\n\n";

$response = $orchestrator->chatWithContext($consultaContexto, [
    'logs_disponibles' => true,
]);

echo "Respuesta:\n";
echo $response->getContent() . "\n\n";

// ============================================================================
// SECCION 6: Handoff con Historial
// ============================================================================

echo "--- Handoff con Historial ---\n\n";

// Primero una consulta al desarrollador
echo "1. Consulta inicial al desarrollador...\n";
$response1 = $orchestrator->chat('Como estructuro los controladores en Laravel?');
echo "Desarrollador: " . substr($response1->getContent(), 0, 200) . "...\n\n";

// Luego handoff al agente de seguridad con contexto
echo "2. Handoff a seguridad con historial...\n";
$response2 = $orchestrator->handoffWithHistory(
    'desarrollador',
    'seguridad',
    'Ahora necesito asegurar estos controladores contra ataques CSRF',
    true,
    5
);
echo "Seguridad: " . $response2->getContent() . "\n\n";

// ============================================================================
// SECCION 7: Broadcast y Supervisor
// ============================================================================

echo "--- Broadcast con Supervisor ---\n\n";

// Crear un supervisor que agregue respuestas
$supervisor = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('supervisor')
    ->withSystemPrompt(
        'Eres un arquitecto de software senior. Tu tarea es sintetizar ' .
        'las respuestas de multiples expertos en una recomendacion unificada.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(600)
    ->build();

$preguntaCompleja = 'Necesitamos migrar nuestra aplicacion a la nube. Que consideraciones debemos tener?';

echo "Pregunta: \"{$preguntaCompleja}\"\n\n";

// Usar subset de agentes relevantes
$subOrchestrator = MultiAgentOrchestrator::create('cloud-migration')
    ->register($devops, 'devops')
    ->register($dba, 'dba')
    ->register($seguridad, 'seguridad');

$respuestaUnificada = $subOrchestrator->withSupervisor($preguntaCompleja, $supervisor);

echo "=== Respuesta Unificada del Supervisor ===\n";
echo $respuestaUnificada->getContent() . "\n\n";

// ============================================================================
// SECCION 8: Estadisticas
// ============================================================================

echo "--- Estadisticas del Orquestador ---\n\n";

$stats = $orchestrator->getStatistics();

echo "Total de agentes: {$stats['total_agents']}\n";
echo "Total de solicitudes: {$stats['total_requests']}\n";
echo "\nSolicitudes por agente:\n";
foreach ($stats['agents'] as $nombre => $info) {
    echo "  - {$nombre}: {$info['requests']} solicitudes\n";
}

echo "\n=== Fin del Ejemplo ReAct Router ===\n";
