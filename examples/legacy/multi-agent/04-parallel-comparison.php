<?php

declare(strict_types=1);

/**
 * Ejemplo 04: MultiAgentOrchestrator - Ejecucion Paralela
 *
 * Este ejemplo demuestra como usar la estrategia PARALLEL para
 * ejecutar multiples agentes simultaneamente con la misma entrada.
 *
 * Casos de uso:
 * - Comparacion de respuestas entre modelos
 * - Obtencion de multiples perspectivas
 * - Sistemas de votacion/consenso
 * - Testing A/B de prompts
 * - Redundancia y validacion cruzada
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;

echo "=== MultiAgentOrchestrator - Ejecucion Paralela ===\n\n";

$openaiKey = requireEnv('OPENAI_API_KEY');
$anthropicKey = getenv('ANTHROPIC_API_KEY');
$googleKey = getenv('GOOGLE_API_KEY');

// ============================================================================
// SECCION 1: Comparacion de Modelos OpenAI
// ============================================================================

echo "--- Comparacion de Modelos OpenAI ---\n\n";

// GPT-4o-mini
$gpt4oMini = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('gpt-4o-mini')
    ->withSystemPrompt('Responde de forma concisa en 2-3 oraciones.')
    ->withTemperature(0.7)
    ->withMaxTokens(150)
    ->build();

// GPT-4o (si tienes acceso)
$gpt4o = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o')
    ->withName('gpt-4o')
    ->withSystemPrompt('Responde de forma concisa en 2-3 oraciones.')
    ->withTemperature(0.7)
    ->withMaxTokens(150)
    ->build();

// GPT-3.5-turbo
$gpt35 = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-3.5-turbo')
    ->withName('gpt-3.5-turbo')
    ->withSystemPrompt('Responde de forma concisa en 2-3 oraciones.')
    ->withTemperature(0.7)
    ->withMaxTokens(150)
    ->build();

$comparadorOpenAI = MultiAgentOrchestrator::create('comparador-openai');

$comparadorOpenAI->registerMany([
    'gpt-4o-mini' => $gpt4oMini,
    'gpt-4o' => $gpt4o,
    'gpt-3.5-turbo' => $gpt35,
]);

$comparadorOpenAI->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$pregunta = '¿Cual es la diferencia entre machine learning y deep learning?';

echo "Pregunta: \"{$pregunta}\"\n\n";

$startTime = microtime(true);
$responses = $comparadorOpenAI->chatParallel($pregunta);
$totalTime = round((microtime(true) - $startTime) * 1000);

echo "=== Respuestas de Modelos OpenAI ===\n\n";

foreach ($responses as $modelo => $response) {
    echo "--- {$modelo} ---\n";
    echo $response->getContent() . "\n\n";
}

echo "Tiempo total de ejecucion: {$totalTime}ms\n\n";

// ============================================================================
// SECCION 2: Comparacion Multi-Proveedor
// ============================================================================

echo "--- Comparacion Multi-Proveedor ---\n\n";

$comparadorMulti = MultiAgentOrchestrator::create('comparador-multi');

// Siempre agregar OpenAI
$comparadorMulti->register($gpt4oMini, 'OpenAI-GPT4o-mini');

// Agregar Anthropic si esta disponible
if ($anthropicKey) {
    $claude = AgentBuilder::create()
        ->withAnthropic($anthropicKey, 'claude-3-haiku-20240307')
        ->withName('claude-3-haiku')
        ->withSystemPrompt('Responde de forma concisa en 2-3 oraciones.')
        ->withTemperature(0.7)
        ->withMaxTokens(150)
        ->build();

    $comparadorMulti->register($claude, 'Anthropic-Claude');
    echo "Anthropic Claude agregado\n";
} else {
    echo "Anthropic no disponible (ANTHROPIC_API_KEY no configurada)\n";
}

// Agregar Google si esta disponible
if ($googleKey) {
    $gemini = AgentBuilder::create()
        ->withGoogle($googleKey, 'gemini-2.5-flash')
        ->withName('gemini-flash')
        ->withSystemPrompt('Responde de forma concisa en 2-3 oraciones.')
        ->withTemperature(0.7)
        ->withMaxTokens(150)
        ->build();

    $comparadorMulti->register($gemini, 'Google-Gemini');
    echo "Google Gemini agregado\n";
} else {
    echo "Google no disponible (GOOGLE_API_KEY no configurada)\n";
}

$comparadorMulti->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

echo "\nProveedores registrados: " . implode(', ', $comparadorMulti->getAgentNames()) . "\n\n";

$preguntaMulti = 'Explica el concepto de computacion cuantica en terminos simples.';

echo "Pregunta: \"{$preguntaMulti}\"\n\n";

$responsesMulti = $comparadorMulti->chatParallel($preguntaMulti);

echo "=== Respuestas por Proveedor ===\n\n";

foreach ($responsesMulti as $proveedor => $response) {
    echo "--- {$proveedor} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 3: Multiples Perspectivas
// ============================================================================

echo "--- Multiples Perspectivas sobre un Tema ---\n\n";

// Perspectiva Tecnica
$tecnico = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('tecnico')
    ->withSystemPrompt(
        'Eres un experto tecnico. Responde desde una perspectiva tecnica ' .
        'enfocandote en aspectos de implementacion y tecnologia. 2-3 oraciones.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(150)
    ->build();

// Perspectiva de Negocios
$negocios = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('negocios')
    ->withSystemPrompt(
        'Eres un consultor de negocios. Responde desde una perspectiva empresarial ' .
        'enfocandote en ROI, oportunidades de mercado y estrategia. 2-3 oraciones.'
    )
    ->withTemperature(0.6)
    ->withMaxTokens(150)
    ->build();

// Perspectiva Etica
$etico = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('etico')
    ->withSystemPrompt(
        'Eres un especialista en etica tecnologica. Responde considerando ' .
        'implicaciones eticas, sociales y de privacidad. 2-3 oraciones.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(150)
    ->build();

// Perspectiva Usuario Final
$usuario = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('usuario')
    ->withSystemPrompt(
        'Eres un defensor del usuario final. Responde considerando ' .
        'usabilidad, experiencia de usuario y beneficios practicos. 2-3 oraciones.'
    )
    ->withTemperature(0.6)
    ->withMaxTokens(150)
    ->build();

$perspectivas = MultiAgentOrchestrator::create('perspectivas');

$perspectivas->registerMany([
    'tecnico' => $tecnico,
    'negocios' => $negocios,
    'etico' => $etico,
    'usuario' => $usuario,
]);

$perspectivas->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$tema = '¿Deberian las empresas implementar sistemas de IA para toma de decisiones automatizada?';

echo "Tema: \"{$tema}\"\n\n";

$responsesPerspectivas = $perspectivas->chatParallel($tema);

echo "=== Perspectivas Multiples ===\n\n";

foreach ($responsesPerspectivas as $perspectiva => $response) {
    echo "--- Perspectiva {$perspectiva} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 4: Sistema de Votacion/Consenso
// ============================================================================

echo "--- Sistema de Votacion ---\n\n";

// Crear multiples agentes con el mismo proposito
$votantes = [];
for ($i = 1; $i <= 5; $i++) {
    $votantes["votante{$i}"] = AgentBuilder::create()
        ->withOpenAI($openaiKey, 'gpt-4o-mini')
        ->withName("votante{$i}")
        ->withSystemPrompt(
            'Responde SOLO con "SI" o "NO" seguido de una breve justificacion de 1 oracion. ' .
            'Formato: "SI/NO: [justificacion]"'
        )
        ->withTemperature(0.8) // Alta temperatura para diversidad
        ->withMaxTokens(50)
        ->build();
}

$sistemaVotacion = MultiAgentOrchestrator::create('votacion');
$sistemaVotacion->registerMany($votantes);
$sistemaVotacion->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$preguntaVotacion = '¿Es Python el mejor lenguaje para comenzar a programar?';

echo "Pregunta para votacion: \"{$preguntaVotacion}\"\n\n";

$votos = $sistemaVotacion->chatParallel($preguntaVotacion);

echo "=== Votos ===\n\n";

$conteoSi = 0;
$conteoNo = 0;

foreach ($votos as $votante => $response) {
    $voto = strtoupper(substr($response->getContent(), 0, 2));
    echo "--- {$votante} ---\n";
    echo $response->getContent() . "\n";

    if (str_starts_with($voto, 'SI')) {
        $conteoSi++;
    } else {
        $conteoNo++;
    }
    echo "\n";
}

echo "=== Resultado de la Votacion ===\n";
echo "SI: {$conteoSi} votos\n";
echo "NO: {$conteoNo} votos\n";
echo "Resultado: " . ($conteoSi > $conteoNo ? 'APROBADO' : 'RECHAZADO') . "\n\n";

// ============================================================================
// SECCION 5: Testing A/B de Prompts
// ============================================================================

echo "--- Testing A/B de Prompts ---\n\n";

// Version A: Prompt formal
$promptA = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('prompt-formal')
    ->withSystemPrompt(
        'Eres un asistente profesional. Utiliza un tono formal y empresarial. ' .
        'Evita expresiones coloquiales. Responde en 2-3 oraciones.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(150)
    ->build();

// Version B: Prompt casual
$promptB = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('prompt-casual')
    ->withSystemPrompt(
        'Eres un asistente amigable y casual. Usa un tono conversacional ' .
        'como si hablaras con un amigo. Responde en 2-3 oraciones.'
    )
    ->withTemperature(0.7)
    ->withMaxTokens(150)
    ->build();

// Version C: Prompt tecnico
$promptC = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withName('prompt-tecnico')
    ->withSystemPrompt(
        'Eres un experto tecnico. Usa terminologia precisa y proporciona ' .
        'detalles tecnicos cuando sea relevante. Responde en 2-3 oraciones.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(150)
    ->build();

$testingAB = MultiAgentOrchestrator::create('testing-ab');

$testingAB->registerMany([
    'A-Formal' => $promptA,
    'B-Casual' => $promptB,
    'C-Tecnico' => $promptC,
]);

$testingAB->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

$consultaTest = '¿Como puedo mejorar el rendimiento de mi sitio web?';

echo "Consulta de prueba: \"{$consultaTest}\"\n\n";

$responsesTest = $testingAB->chatParallel($consultaTest);

echo "=== Comparacion de Variantes de Prompt ===\n\n";

foreach ($responsesTest as $variante => $response) {
    echo "--- Variante {$variante} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 6: Metricas de Rendimiento
// ============================================================================

echo "--- Metricas de Rendimiento ---\n\n";

$orchestradorMetricas = MultiAgentOrchestrator::create('metricas');

$orchestradorMetricas->registerMany([
    'agente1' => $gpt4oMini,
    'agente2' => $gpt35,
]);

$orchestradorMetricas->setStrategy(MultiAgentOrchestrator::STRATEGY_PARALLEL);

// Ejecutar multiples consultas y medir
$consultas = [
    '¿Que es una API REST?',
    '¿Como funciona Docker?',
    '¿Que es Kubernetes?',
];

echo "Ejecutando {$consultasCount} consultas en paralelo...\n\n";

$tiempos = [];
$tokens = [];

foreach ($consultas as $index => $consulta) {
    $start = microtime(true);
    $responses = $orchestradorMetricas->chatParallel($consulta);
    $tiempo = round((microtime(true) - $start) * 1000);
    $tiempos[] = $tiempo;

    echo "Consulta " . ($index + 1) . ": {$tiempo}ms\n";

    foreach ($responses as $agente => $response) {
        if ($usage = $response->getUsage()) {
            $tokens[$agente] = ($tokens[$agente] ?? 0) + $usage->getTotalTokens();
        }
    }
}

echo "\n=== Resumen de Metricas ===\n";
echo "Tiempo promedio: " . round(array_sum($tiempos) / count($tiempos)) . "ms\n";
echo "Tiempo maximo: " . max($tiempos) . "ms\n";
echo "Tiempo minimo: " . min($tiempos) . "ms\n";

if (!empty($tokens)) {
    echo "\nTokens por agente:\n";
    foreach ($tokens as $agente => $totalTokens) {
        echo "  - {$agente}: {$totalTokens} tokens\n";
    }
}

echo "\n=== Fin del Ejemplo de Ejecucion Paralela ===\n";
