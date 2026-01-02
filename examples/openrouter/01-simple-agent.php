<?php

declare(strict_types=1);

/**
 * Ejemplo 1: Agente Simple con OpenRouter usando withOpenRouter()
 *
 * Este ejemplo demuestra cómo crear un agente simple usando el método
 * helper withOpenRouter() en lugar de withProvider().
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\AgentBuilder;

// API key de OpenRouter
$apiKey = 'sk-or-v1-tu-api-key-aqui'; // Reemplaza con tu API key real

if (empty($apiKey)) {
    echo "❌ Error: Se requiere una API key de OpenRouter\n";
    echo "   Obtén tu API key en: https://openrouter.ai\n";
    exit(1);
}

echo "🚀 Creando Agente Simple con OpenRouter...\n";
echo "═════════════════════════════════════════════════\n\n";

// Crear agente usando withOpenRouter() - mucho más simple que withProvider()
$agent = AgentBuilder::create()
    ->withOpenRouter($apiKey, 'anthropic/claude-3-sonnet')
    ->withName('OpenRouter Simple Agent')
    ->withSystemPrompt('Eres un asistente inteligente y amable.')
    ->build();

echo "✅ Agente creado exitosamente\n";
echo "📊 Configuración:\n";
echo "   • Provider: OpenRouter\n";
echo "   • Modelo: Anthropic Claude 3 Sonnet\n";
echo "   • API Key configurada: Sí\n\n";

// Ejemplo de uso
try {
    echo "────────────────────────────────────────────────────\n";
    echo "📋 Pregunta: ¿Cuál es la capital de España?\n";
    echo "────────────────────────────────────────────────────\n\n";

    $response = $agent->chat('¿Cuál es la capital de España?');

    echo "🤖 Respuesta del Agente:\n";
    echo "─────────────────────\n";
    echo $response->getContent() . "\n";
    echo "─────────────────────\n\n";

    if ($response->getUsage()) {
        $usage = $response->getUsage();
        echo "📊 Estadísticas:\n";
        echo "   • Tokens del prompt: " . $usage->getPromptTokens() . "\n";
        echo "   • Tokens de completación: " . $usage->getCompletionTokens() . "\n";
        echo "   • Total: " . $usage->getTotalTokens() . "\n\n";
    }

} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}

echo "═════════════════════════════════════════════════\n";
echo "✅ Demostración completada!\n";
