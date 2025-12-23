<?php

declare(strict_types=1);

/**
 * Ejemplo 05: AgentTeam - Equipos de Agentes Colaborativos
 *
 * Este ejemplo demuestra como usar AgentTeam para crear equipos
 * de agentes que colaboran en tareas complejas.
 *
 * Casos de uso:
 * - Discusiones grupales con multiples perspectivas
 * - Sistemas de votacion
 * - Construccion de consenso
 * - Colaboracion secuencial
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\AgentTeam;

echo "=== AgentTeam - Equipos de Agentes Colaborativos ===\n\n";

$openaiKey = requireEnv('OPENAI_API_KEY');

// ============================================================================
// SECCION 1: Crear un Equipo de Expertos
// ============================================================================

echo "--- Creando Equipo de Expertos ---\n\n";

// Experto Tecnico
$tecnico = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('tecnico')
    ->withSystemPrompt(
        'Eres un experto tecnico senior con 15 anos de experiencia en desarrollo de software. ' .
        'Tu enfoque es la viabilidad tecnica, arquitectura, y mejores practicas de codigo.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(300)
    ->build();

// Experto en Negocios
$negocios = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('negocios')
    ->withSystemPrompt(
        'Eres un consultor de negocios con MBA y experiencia en startups tecnologicas. ' .
        'Te enfocas en ROI, tiempo al mercado, costos y oportunidades de negocio.'
    )
    ->withTemperature(0.6)
    ->withMaxTokens(300)
    ->build();

// Experto en UX
$ux = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('ux')
    ->withSystemPrompt(
        'Eres un disenador UX/UI senior especializado en experiencia de usuario. ' .
        'Tu enfoque es la usabilidad, accesibilidad y satisfaccion del usuario final.'
    )
    ->withTemperature(0.6)
    ->withMaxTokens(300)
    ->build();

// Experto en Seguridad
$seguridad = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('seguridad')
    ->withSystemPrompt(
        'Eres un especialista en ciberseguridad y proteccion de datos. ' .
        'Tu enfoque son las vulnerabilidades, cumplimiento normativo y mejores practicas de seguridad.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(300)
    ->build();

// Crear el equipo
$equipo = AgentTeam::create('equipo-producto')
    ->addAgent($tecnico, 'Lider Tecnico')
    ->addAgent($negocios, 'Estratega de Negocios')
    ->addAgent($ux, 'Disenador UX')
    ->addAgent($seguridad, 'Especialista en Seguridad')
    ->setLeader('tecnico')
    ->setMaxDiscussionRounds(3);

echo "Equipo creado: " . $equipo->getName() . "\n";
echo "Miembros: " . implode(', ', $equipo->getMemberNames()) . "\n";
echo "Lider: tecnico\n\n";

// ============================================================================
// SECCION 2: Discusion Grupal
// ============================================================================

echo "--- Discusion Grupal ---\n\n";

$tema = 'Deberiamos migrar nuestra aplicacion monolitica a microservicios?';

echo "Tema de discusion: \"{$tema}\"\n\n";

// Configurar callbacks para ver el progreso
$equipo->on('on_discussion_round', function (int $round, array $responses) {
    echo "=== Ronda {$round} ===\n";
    foreach ($responses as $nombre => $data) {
        $contenido = substr($data['content'], 0, 150);
        echo "[{$nombre} ({$data['role']})]: {$contenido}...\n\n";
    }
});

$resultadoDiscusion = $equipo->discuss($tema, 2);

echo "\n=== Resumen de la Discusion ===\n";
echo $resultadoDiscusion['summary'] . "\n\n";

// ============================================================================
// SECCION 3: Sistema de Votacion
// ============================================================================

echo "--- Sistema de Votacion ---\n\n";

$preguntaVotacion = 'Debemos priorizar la refactorizacion del codigo legacy antes de agregar nuevas funcionalidades?';

echo "Pregunta para votacion: \"{$preguntaVotacion}\"\n\n";

$resultadoVotacion = $equipo->vote($preguntaVotacion, ['SI', 'NO', 'DEPENDE']);

echo "=== Votos ===\n";
foreach ($resultadoVotacion['votes'] as $nombre => $voto) {
    echo "[{$nombre}]: {$voto['vote']}\n";
    echo "  Razon: " . substr($voto['content'], 0, 100) . "...\n\n";
}

echo "=== Resultado ===\n";
echo "Conteo: ";
foreach ($resultadoVotacion['tally'] as $opcion => $count) {
    echo "{$opcion}={$count} ";
}
echo "\n";
echo "Resultado: {$resultadoVotacion['result']}\n";
echo "Unanime: " . ($resultadoVotacion['unanimous'] ? 'Si' : 'No') . "\n\n";

// ============================================================================
// SECCION 4: Construccion de Consenso
// ============================================================================

echo "--- Construccion de Consenso ---\n\n";

$temaConsenso = 'Cual deberia ser nuestra estrategia para implementar autenticacion de dos factores?';

echo "Tema para consenso: \"{$temaConsenso}\"\n\n";

$consenso = $equipo->consensus($temaConsenso);

echo "=== Consenso del Equipo ===\n";
echo $consenso->getContent() . "\n\n";

// ============================================================================
// SECCION 5: Colaboracion Secuencial
// ============================================================================

echo "--- Colaboracion Secuencial ---\n\n";

$tarea = 'Disenar una funcionalidad de notificaciones push para nuestra aplicacion movil.';

echo "Tarea: \"{$tarea}\"\n\n";

$colaboracion = $equipo->collaborate($tarea, ['tecnico', 'ux', 'seguridad', 'negocios']);

echo "=== Contribuciones del Equipo ===\n";
foreach ($colaboracion['contributions'] as $nombre => $data) {
    echo "\n--- {$nombre} ({$data['role']}) ---\n";
    echo substr($data['content'], 0, 200) . "...\n";
}

echo "\n=== Resultado Final (Sintetizado por el Lider) ===\n";
echo $colaboracion['final']->getContent() . "\n\n";

// ============================================================================
// SECCION 6: Preguntar a Todo el Equipo
// ============================================================================

echo "--- Preguntar a Todo el Equipo ---\n\n";

$pregunta = 'Cual es el mayor riesgo en nuestro proyecto actual?';

echo "Pregunta: \"{$pregunta}\"\n\n";

$respuestas = $equipo->askAll($pregunta);

echo "=== Respuestas del Equipo ===\n";
foreach ($respuestas as $nombre => $response) {
    echo "\n--- {$nombre} ---\n";
    echo $response->getContent() . "\n";
}

// ============================================================================
// SECCION 7: Equipo con Contexto Compartido
// ============================================================================

echo "\n--- Equipo con Contexto Compartido ---\n\n";

// Agregar contexto del proyecto
$equipo->setSharedContext([
    'proyecto' => 'E-commerce Platform',
    'fase' => 'MVP',
    'presupuesto' => '50000 USD',
    'deadline' => '3 meses',
    'stack' => 'PHP/Laravel + React',
]);

$preguntaContexto = 'Dado el contexto del proyecto, que funcionalidades debemos priorizar?';

echo "Contexto compartido establecido.\n";
echo "Pregunta: \"{$preguntaContexto}\"\n\n";

$consensoContexto = $equipo->consensus($preguntaContexto);

echo "=== Consenso con Contexto ===\n";
echo $consensoContexto->getContent() . "\n\n";

// ============================================================================
// SECCION 8: Estadisticas del Equipo
// ============================================================================

echo "--- Estadisticas del Equipo ---\n\n";

echo "Nombre: " . $equipo->getName() . "\n";
echo "Miembros: " . $equipo->count() . "\n";
echo "Discusiones realizadas: " . count($equipo->getDiscussionHistory()) . "\n";

$info = $equipo->toArray();
echo "\nInformacion del equipo:\n";
echo json_encode($info, JSON_PRETTY_PRINT) . "\n";

echo "\n=== Fin del Ejemplo AgentTeam ===\n";
