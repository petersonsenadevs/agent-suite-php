<?php

declare(strict_types=1);

/**
 * Ejemplo 3: Streaming con OpenRouter usando Server-Sent Events (SSE)
 *
 * Este ejemplo demuestra cómo usar OpenRouter con streaming para obtener
 * respuestas en tiempo real usando Server-Sent Events.
 *
 * Ventajas del streaming:
 * - Respuestas en tiempo real (más rápido para el usuario)
 * - Usa menos memoria (no carga toda la respuesta a la vez)
 * - Mejor UX (el usuario ve el contenido mientras se genera)
 * - Ideal para dashboards, chat en vivo, etc.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\Message;
use AgentPHP\Providers\ProviderFactory;

// Configuración
$apiKey = $_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY');

if (!$apiKey) {
    echo "❌ Error: OPENROUTER_API_KEY no está configurada\n";
    exit(1);
}

// Crear proveedor OpenRouter
$provider = ProviderFactory::openai(
    $apiKey,
    'gpt-4o'  // Modelo GPT-4o optimizado para streaming
);

echo "🚀 Iniciando Chat con Streaming...\n";
echo "📊 Modelo: " . $provider->getModel() . "\n";
echo "🔄 Modo: Streaming (Server-Sent Events)\n\n";

// Mensaje para el agente
$messages = [
    Message::system('Eres un poeta. Escribe un poema sobre la naturaleza en 5 versos.'),
    Message::user('Crea un poema hermoso sobre los bosques de 1000 caracteres.'),
];

echo "📝 Enviando mensaje en modo streaming...\n";
echo "────────────────────────────────────────────────────\n\n";

try {
    // Usar chatStream en lugar de chat
    $stream = $provider->chatStream($messages, [
        'temperature' => 0.9,
        'max_tokens' => 1000,
    ]);

    // Variables para acumular datos
    $fullContent = '';
    $totalTokens = 0;
    $startTime = microtime(true);

    // Iterar sobre el stream
    foreach ($stream as $chunk) {
        // Mostrar el contenido mientras llega
        echo $chunk->getContent();
        flush();  // Asegurar que se muestre inmediatamente

        // Acumular contenido
        $fullContent .= $chunk->getContent();

        // Obtener tokens si están disponibles
        if ($chunk->getUsage()) {
            $totalTokens = $chunk->getUsage()->getTotalTokens();
        }
    }

    $endTime = microtime(true);
    $duration = round($endTime - $startTime, 2);

    echo "\n\n────────────────────────────────────────────────────\n\n";
    echo "✅ Stream completado\n";
    echo "📊 Estadísticas:\n";
    echo "   • Caracteres: " . strlen($fullContent) . "\n";
    echo "   • Tiempo: {$duration}s\n";
    if ($totalTokens > 0) {
        echo "   • Tokens totales: {$totalTokens}\n";
    }

} catch (\Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n✅ Streaming completado exitosamente!\n";
