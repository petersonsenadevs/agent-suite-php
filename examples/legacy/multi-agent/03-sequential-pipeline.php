<?php

declare(strict_types=1);

/**
 * Ejemplo 03: MultiAgentOrchestrator - Pipeline Secuencial
 *
 * Este ejemplo demuestra como usar la estrategia SEQUENTIAL para
 * crear pipelines de procesamiento donde la salida de un agente
 * se convierte en la entrada del siguiente.
 *
 * Casos de uso:
 * - Procesamiento de texto en etapas
 * - Traduccion y localizacion
 * - Analisis y resumen de documentos
 * - Refinamiento iterativo de contenido
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;

echo "=== MultiAgentOrchestrator - Pipeline Secuencial ===\n\n";

$apiKey = requireEnv('OPENAI_API_KEY');

// ============================================================================
// SECCION 1: Pipeline de Analisis y Resumen
// ============================================================================

echo "--- Pipeline de Analisis y Resumen ---\n\n";

// Paso 1: Extractor de Puntos Clave
$extractor = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('extractor')
    ->withSystemPrompt(
        'Eres un analizador de texto experto. ' .
        'Tu tarea es extraer los 5 puntos clave mas importantes del texto proporcionado. ' .
        'Presenta cada punto en una linea comenzando con "- ". ' .
        'Solo extrae informacion, no agregues opiniones.'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(300)
    ->build();

// Paso 2: Resumidor
$resumidor = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('resumidor')
    ->withSystemPrompt(
        'Eres un experto en crear resumenes ejecutivos. ' .
        'Toma los puntos clave proporcionados y crea un resumen coherente en exactamente 3 oraciones. ' .
        'El resumen debe capturar la esencia principal del contenido original.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(150)
    ->build();

// Paso 3: Traductor
$traductor = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('traductor')
    ->withSystemPrompt(
        'Eres un traductor profesional al ingles. ' .
        'Traduce el texto proporcionado al ingles manteniendo el tono y significado original. ' .
        'Solo proporciona la traduccion, sin explicaciones adicionales.'
    )
    ->withTemperature(0.2)
    ->withMaxTokens(200)
    ->build();

// Crear pipeline
$pipelineResumen = MultiAgentOrchestrator::create('pipeline-resumen');

$pipelineResumen->registerMany([
    'extractor' => $extractor,
    'resumidor' => $resumidor,
    'traductor' => $traductor,
]);

$pipelineResumen->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

// Texto de ejemplo
$textoOriginal = <<<TEXT
La inteligencia artificial (IA) esta transformando rapidamente la forma en que las empresas operan
y compiten en el mercado global. Segun un estudio reciente de McKinsey, las organizaciones que
adoptan IA reportan un aumento promedio del 20% en su productividad. Sin embargo, la implementacion
de IA no esta exenta de desafios: la falta de talento especializado, los costos iniciales elevados
y las preocupaciones sobre la etica y privacidad son obstaculos comunes.

Las industrias que mas se benefician actualmente de la IA incluyen la salud, donde los algoritmos
de aprendizaje automatico ayudan en el diagnostico temprano de enfermedades; las finanzas, con
sistemas de deteccion de fraude mas precisos; y el comercio electronico, a traves de recomendaciones
personalizadas. Los expertos predicen que para 2030, la IA contribuira con mas de 15 billones de
dolares a la economia global.
TEXT;

echo "Texto original:\n{$textoOriginal}\n\n";
echo "Procesando a traves del pipeline...\n\n";

$responses = $pipelineResumen->chatSequential($textoOriginal);

echo "=== Resultados del Pipeline ===\n\n";

foreach ($responses as $etapa => $response) {
    echo "--- Etapa: {$etapa} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 2: Pipeline de Mejora de Contenido
// ============================================================================

echo "--- Pipeline de Mejora de Contenido ---\n\n";

// Paso 1: Verificador de Gramatica
$gramatica = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('gramatica')
    ->withSystemPrompt(
        'Eres un corrector gramatical experto. ' .
        'Corrige errores de ortografia, gramatica y puntuacion. ' .
        'Devuelve el texto corregido sin explicaciones.'
    )
    ->withTemperature(0.1)
    ->withMaxTokens(500)
    ->build();

// Paso 2: Mejorador de Estilo
$estilo = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('estilo')
    ->withSystemPrompt(
        'Eres un editor de estilo profesional. ' .
        'Mejora la fluidez y claridad del texto sin cambiar su significado. ' .
        'Devuelve el texto mejorado sin explicaciones.'
    )
    ->withTemperature(0.4)
    ->withMaxTokens(500)
    ->build();

// Paso 3: Optimizador SEO
$seo = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('seo')
    ->withSystemPrompt(
        'Eres un especialista en SEO. ' .
        'Optimiza el texto para motores de busqueda manteniendo la legibilidad. ' .
        'Agrega palabras clave naturalmente. Devuelve el texto optimizado.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(600)
    ->build();

$pipelineContenido = MultiAgentOrchestrator::create('pipeline-contenido');

$pipelineContenido->registerMany([
    'gramatica' => $gramatica,
    'estilo' => $estilo,
    'seo' => $seo,
]);

$pipelineContenido->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

$textoConErrores = <<<TEXT
el marketin digital es muy inportante para las enpresas hoy en dia. las redes sociales
permiten a las conpanias conectar con sus clientes de forma directa. es necesario tener
una estratejia clara para tener exito en el mundo dijital.
TEXT;

echo "Texto original con errores:\n{$textoConErrores}\n\n";

$responsesContenido = $pipelineContenido->chatSequential($textoConErrores);

echo "=== Evolucion del Contenido ===\n\n";

foreach ($responsesContenido as $etapa => $response) {
    echo "--- Despues de {$etapa} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 3: Pipeline con Callbacks de Progreso
// ============================================================================

echo "--- Pipeline con Monitoreo de Progreso ---\n\n";

$pipelineMonitoreado = MultiAgentOrchestrator::create('pipeline-monitoreado');

$pipelineMonitoreado->registerMany([
    'paso1' => $extractor,
    'paso2' => $resumidor,
    'paso3' => $traductor,
]);

$pipelineMonitoreado->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

// Agregar callbacks para monitorear progreso
$pipelineMonitoreado->on('before_route', function (string $input, array $options) {
    $preview = substr($input, 0, 50);
    echo "[INICIO] Procesando entrada: \"{$preview}...\"\n";
});

$pipelineMonitoreado->on('after_route', function (string $input, $response, string $agentName) {
    $outputPreview = substr($response->getContent(), 0, 50);
    echo "[COMPLETADO] {$agentName} -> \"{$outputPreview}...\"\n";
});

echo "Ejecutando pipeline con monitoreo:\n\n";

// Nota: chatSequential no dispara los callbacks por agente individual
// Este es un ejemplo ilustrativo
$responseMonitoreado = $pipelineMonitoreado->chatSequential('La tecnologia blockchain esta revolucionando las finanzas globales.');

// ============================================================================
// SECCION 4: Pipeline de Analisis de Sentimiento Multi-Etapa
// ============================================================================

echo "\n--- Pipeline de Analisis de Sentimiento ---\n\n";

// Paso 1: Detector de Sentimiento
$sentimiento = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('sentimiento')
    ->withSystemPrompt(
        'Analiza el sentimiento del texto y clasifcalo como POSITIVO, NEGATIVO o NEUTRAL. ' .
        'Responde en formato: "SENTIMIENTO: [clasificacion]\nJUSTIFICACION: [breve explicacion]"'
    )
    ->withTemperature(0.1)
    ->withMaxTokens(100)
    ->build();

// Paso 2: Extractor de Emociones
$emociones = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('emociones')
    ->withSystemPrompt(
        'Basandote en el analisis anterior, identifica las emociones especificas presentes. ' .
        'Lista las emociones detectadas (alegria, tristeza, enojo, miedo, sorpresa, etc.) ' .
        'con su intensidad (alta, media, baja).'
    )
    ->withTemperature(0.2)
    ->withMaxTokens(150)
    ->build();

// Paso 3: Recomendador de Respuesta
$recomendador = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('recomendador')
    ->withSystemPrompt(
        'Basandote en el analisis de sentimiento y emociones, recomienda como responder ' .
        'a este mensaje de forma apropiada. Da 2-3 sugerencias especificas.'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(200)
    ->build();

$pipelineSentimiento = MultiAgentOrchestrator::create('pipeline-sentimiento');

$pipelineSentimiento->registerMany([
    'sentimiento' => $sentimiento,
    'emociones' => $emociones,
    'recomendador' => $recomendador,
]);

$pipelineSentimiento->setStrategy(MultiAgentOrchestrator::STRATEGY_SEQUENTIAL);

$mensajeCliente = "Estoy muy frustrado porque mi pedido llego danado despues de esperar 2 semanas. " .
    "Es la segunda vez que me pasa esto y estoy considerando seriamente cambiarme a la competencia.";

echo "Mensaje del cliente:\n\"{$mensajeCliente}\"\n\n";

$analysisSentimiento = $pipelineSentimiento->chatSequential($mensajeCliente);

echo "=== Analisis Completo ===\n\n";

foreach ($analysisSentimiento as $etapa => $response) {
    echo "--- {$etapa} ---\n";
    echo $response->getContent() . "\n\n";
}

// ============================================================================
// SECCION 5: Obtener Solo el Resultado Final
// ============================================================================

echo "--- Obtener Solo Resultado Final ---\n\n";

$responsesFinal = $pipelineResumen->chatSequential($textoOriginal);

// Obtener solo el ultimo resultado
$resultadoFinal = end($responsesFinal);

echo "Resultado final del pipeline:\n";
echo $resultadoFinal->getContent() . "\n\n";

echo "=== Fin del Ejemplo de Pipeline Secuencial ===\n";
