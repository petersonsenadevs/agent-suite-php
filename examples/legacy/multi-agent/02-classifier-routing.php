<?php

declare(strict_types=1);

/**
 * Ejemplo 02: MultiAgentOrchestrator - Enrutamiento por Clasificacion
 *
 * Este ejemplo demuestra como usar la estrategia CLASSIFIER para
 * enrutar solicitudes a agentes especializados basandose en el
 * contenido del mensaje.
 *
 * Casos de uso:
 * - Soporte al cliente con diferentes departamentos
 * - Chatbots multiproposito
 * - Sistemas de tickets automatizados
 *
 * @package AgentPHP\Examples\MultiAgent
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\MultiAgentOrchestrator;

echo "=== MultiAgentOrchestrator - Enrutamiento por Clasificacion ===\n\n";

$apiKey = requireEnv('OPENAI_API_KEY');

// ============================================================================
// SECCION 1: Crear Agentes Especializados
// ============================================================================

echo "--- Creando Agentes Especializados ---\n\n";

// Agente de Ventas
$agenteVentas = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('ventas')
    ->withSystemPrompt(
        'Eres un experto agente de ventas amable y persuasivo. ' .
        'Ayudas a los clientes a encontrar productos, respondes sobre precios, ' .
        'descuentos y promociones. Siempre intentas cerrar la venta de forma natural. ' .
        'Responde de forma concisa (2-3 oraciones).'
    )
    ->withTemperature(0.7)
    ->withMaxTokens(150)
    ->build();

// Agente de Soporte Tecnico
$agenteSoporte = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('soporte')
    ->withSystemPrompt(
        'Eres un experto en soporte tecnico paciente y detallado. ' .
        'Ayudas a resolver problemas tecnicos, errores y bugs. ' .
        'Guias paso a paso y pides informacion especifica cuando es necesario. ' .
        'Responde de forma concisa (2-3 oraciones).'
    )
    ->withTemperature(0.3)
    ->withMaxTokens(200)
    ->build();

// Agente de Facturacion
$agenteFacturacion = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('facturacion')
    ->withSystemPrompt(
        'Eres un especialista en facturacion y pagos. ' .
        'Ayudas con consultas sobre facturas, pagos, reembolsos y metodos de pago. ' .
        'Eres preciso con numeros y fechas. ' .
        'Responde de forma concisa (2-3 oraciones).'
    )
    ->withTemperature(0.2)
    ->withMaxTokens(150)
    ->build();

// Agente General (fallback)
$agenteGeneral = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withName('general')
    ->withSystemPrompt(
        'Eres un asistente general amigable. ' .
        'Ayudas con consultas generales y rediriges a especialistas si es necesario. ' .
        'Responde de forma concisa (2-3 oraciones).'
    )
    ->withTemperature(0.5)
    ->withMaxTokens(150)
    ->build();

echo "Agentes creados: ventas, soporte, facturacion, general\n\n";

// ============================================================================
// SECCION 2: Configurar Orquestador con Clasificador Simple
// ============================================================================

echo "--- Configurando Orquestador con Clasificador ---\n\n";

$orchestrator = MultiAgentOrchestrator::create('soporte-router');

// Registrar agentes con sus clasificaciones
$orchestrator->register($agenteVentas, 'ventas', ['ventas', 'precio', 'compra']);
$orchestrator->register($agenteSoporte, 'soporte', ['soporte', 'tecnico', 'error']);
$orchestrator->register($agenteFacturacion, 'facturacion', ['facturacion', 'pago', 'factura']);
$orchestrator->register($agenteGeneral, 'general', ['general']);

// Establecer agente por defecto
$orchestrator->setDefaultAgent('general');

// Establecer estrategia de clasificacion
$orchestrator->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

// ============================================================================
// SECCION 3: Clasificador Basado en Palabras Clave
// ============================================================================

echo "--- Clasificador por Palabras Clave ---\n\n";

// Clasificador simple basado en palabras clave
$orchestrator->setClassifier(function (string $input): string {
    $input = strtolower($input);

    // Palabras clave para ventas
    $ventasKeywords = [
        'precio', 'comprar', 'producto', 'catalogo', 'descuento',
        'promocion', 'oferta', 'costo', 'cuanto cuesta', 'disponible',
        'stock', 'envio', 'delivery'
    ];

    // Palabras clave para soporte
    $soporteKeywords = [
        'error', 'problema', 'no funciona', 'bug', 'falla', 'ayuda',
        'como', 'configurar', 'instalar', 'actualizar', 'lento',
        'no carga', 'se trabo', 'pantalla', 'tecnico'
    ];

    // Palabras clave para facturacion
    $facturacionKeywords = [
        'factura', 'pago', 'cobro', 'reembolso', 'devolucion',
        'tarjeta', 'transferencia', 'recibo', 'comprobante',
        'cargo', 'debito', 'credito', 'cuota'
    ];

    // Buscar coincidencias
    foreach ($ventasKeywords as $keyword) {
        if (strpos($input, $keyword) !== false) {
            return 'ventas';
        }
    }

    foreach ($soporteKeywords as $keyword) {
        if (strpos($input, $keyword) !== false) {
            return 'soporte';
        }
    }

    foreach ($facturacionKeywords as $keyword) {
        if (strpos($input, $keyword) !== false) {
            return 'facturacion';
        }
    }

    return 'general';
});

// ============================================================================
// SECCION 4: Probar el Clasificador
// ============================================================================

echo "--- Probando Clasificacion ---\n\n";

$consultas = [
    // Ventas
    '¿Cual es el precio de la suscripcion premium?' => 'ventas',
    '¿Tienen algun descuento por volumen?' => 'ventas',
    'Quiero comprar 5 licencias' => 'ventas',

    // Soporte
    'La aplicacion no funciona en mi telefono' => 'soporte',
    'Tengo un error al iniciar sesion' => 'soporte',
    'Como puedo configurar las notificaciones?' => 'soporte',

    // Facturacion
    'Necesito una factura de mi ultima compra' => 'facturacion',
    'El pago no se proceso correctamente' => 'facturacion',
    'Quiero solicitar un reembolso' => 'facturacion',

    // General
    'Hola, ¿como estan?' => 'general',
    '¿Cual es el horario de atencion?' => 'general',
];

foreach ($consultas as $consulta => $categoriaEsperada) {
    echo "Consulta: \"{$consulta}\"\n";
    echo "Categoria esperada: {$categoriaEsperada}\n";

    $response = $orchestrator->chat($consulta);

    echo "Respuesta: " . $response->getContent() . "\n";
    echo "---\n\n";

    // Reset para la siguiente consulta
    $orchestrator->resetAll();
}

// ============================================================================
// SECCION 5: Clasificador Avanzado con LLM
// ============================================================================

echo "--- Clasificador Avanzado con LLM ---\n\n";

// Crear un agente clasificador dedicado
$clasificadorLLM = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o-mini')
    ->withSystemPrompt(
        'Eres un clasificador de intenciones. ' .
        'Analiza el mensaje del usuario y responde SOLO con una de estas categorias: ' .
        'ventas, soporte, facturacion, general. ' .
        'No expliques, solo responde con la categoria.'
    )
    ->withTemperature(0.0)
    ->withMaxTokens(10)
    ->build();

// Crear nuevo orquestador con clasificador LLM
$orchestrator2 = MultiAgentOrchestrator::create('soporte-router-llm');

$orchestrator2->register($agenteVentas, 'ventas', ['ventas']);
$orchestrator2->register($agenteSoporte, 'soporte', ['soporte']);
$orchestrator2->register($agenteFacturacion, 'facturacion', ['facturacion']);
$orchestrator2->register($agenteGeneral, 'general', ['general']);

$orchestrator2->setDefaultAgent('general');
$orchestrator2->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

// Clasificador usando LLM
$orchestrator2->setClassifier(function (string $input) use ($clasificadorLLM): string {
    $response = $clasificadorLLM->chat($input);
    $clasificacion = trim(strtolower($response->getContent()));

    // Validar que sea una categoria valida
    $categoriasValidas = ['ventas', 'soporte', 'facturacion', 'general'];
    if (in_array($clasificacion, $categoriasValidas)) {
        return $clasificacion;
    }

    return 'general';
});

// Probar consulta ambigua
echo "Probando consulta ambigua con clasificador LLM:\n\n";

$consultaAmbigua = 'Mi pedido no ha llegado y quiero saber si puedo obtener un reembolso';
echo "Consulta: \"{$consultaAmbigua}\"\n";

$response2 = $orchestrator2->chat($consultaAmbigua);
echo "Respuesta: " . $response2->getContent() . "\n\n";

// ============================================================================
// SECCION 6: Callbacks para Monitoreo
// ============================================================================

echo "--- Monitoreo con Callbacks ---\n\n";

$orchestrator3 = MultiAgentOrchestrator::create('soporte-monitoreado');

$orchestrator3->registerMany([
    'ventas' => $agenteVentas,
    'soporte' => $agenteSoporte,
    'facturacion' => $agenteFacturacion,
    'general' => $agenteGeneral,
]);

$orchestrator3->setDefaultAgent('general');
$orchestrator3->setStrategy(MultiAgentOrchestrator::STRATEGY_CLASSIFIER);

// Reutilizar el clasificador simple
$orchestrator3->setClassifier(function (string $input): string {
    $input = strtolower($input);

    if (strpos($input, 'precio') !== false || strpos($input, 'comprar') !== false) {
        return 'ventas';
    }
    if (strpos($input, 'error') !== false || strpos($input, 'problema') !== false) {
        return 'soporte';
    }
    if (strpos($input, 'factura') !== false || strpos($input, 'pago') !== false) {
        return 'facturacion';
    }
    return 'general';
});

// Agregar callbacks
$orchestrator3->on('before_route', function (string $input, array $options) {
    echo "[BEFORE_ROUTE] Procesando: \"" . substr($input, 0, 50) . "...\"\n";
});

$orchestrator3->on('after_route', function (string $input, $response, string $agentName) {
    echo "[AFTER_ROUTE] Atendido por: {$agentName}\n";
});

// Probar con callbacks
$response3 = $orchestrator3->chat('Tengo un error con mi cuenta');
echo "Respuesta final: " . $response3->getContent() . "\n\n";

// ============================================================================
// SECCION 7: Estadisticas de Clasificacion
// ============================================================================

echo "--- Estadisticas de Clasificacion ---\n\n";

// Simular multiples consultas para estadisticas
$consultasSimuladas = [
    '¿Cuanto cuesta?',
    'No puedo iniciar sesion',
    'Necesito mi factura',
    '¿Que servicios ofrecen?',
    'El sistema esta muy lento',
    'Quiero un descuento',
];

foreach ($consultasSimuladas as $consulta) {
    $orchestrator3->chat($consulta);
}

$stats = $orchestrator3->getStatistics();

echo "Distribucion de solicitudes:\n";
foreach ($stats['agents'] as $nombre => $agentStats) {
    $porcentaje = ($agentStats['requests'] / $stats['total_requests']) * 100;
    echo sprintf("  - %s: %d (%.1f%%)\n", $nombre, $agentStats['requests'], $porcentaje);
}

echo "\n=== Fin del Ejemplo de Clasificacion ===\n";
