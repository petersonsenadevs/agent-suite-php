<?php

declare(strict_types=1);

/**
 * Ejemplo 1: Chat básico con OpenRouter
 *
 * Este ejemplo muestra cómo realizar un chat simple usando OpenRouter
 * con diferentes modelos disponibles en la plataforma.
 *
 * Modelos disponibles en OpenRouter:
 * - "openai/gpt-4-turbo": GPT-4 Turbo
 * - "openai/gpt-4": GPT-4
 * - "anthropic/claude-3-opus": Claude 3 Opus (muy potente)
 * - "anthropic/claude-3-sonnet": Claude 3 Sonnet (rápido y eficiente)
 * - "google/gemini-pro": Google Gemini Pro
 * - "meta-llama/llama-3-70b-instruct": Llama 3 70B
 * - "mistralai/mistral-large": Mistral Large
 * - "xiaomi/qwen-vl-plus": Xiaomi Qwen (multimodal)
 *
 * Requisitos:
 * - API Key de OpenRouter (obtener en https://openrouter.ai)
 * - PHP 8.1+
 * - Composer autoload
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use AgentPHP\Core\Message;
use AgentPHP\Providers\ProviderFactory;

// 1. Crear proveedor OpenRouter
$apiKey = $_ENV['OPENROUTER_API_KEY'] ?? getenv('OPENROUTER_API_KEY');

if (!$apiKey) {
    echo "❌ Error: OPENROUTER_API_KEY no está configurada\n";
    echo "   Obtén tu API key en: https://openrouter.ai\n";
    exit(1);
}

// Crear proveedor con OpenRouter
$provider = ProviderFactory::openrouter(
    $apiKey,
    'anthropic/claude-3-sonnet'  // Modelo rápido y eficiente
);

echo "🚀 Conectando con OpenRouter...\n";
echo "📊 Modelo: " . $provider->getModel() . "\n";
echo "✅ Proveedor: " . $provider->getName() . "\n\n";

// 2. Realizar un chat simple
$messages = [
    Message::system('Eres un asistente amable y útil. Responde de manera concisa.'),
    Message::user('¿Cuál es la capital de Francia? Explica brevemente.'),
];

echo "📝 Enviando mensaje...\n\n";

try {
    $response = $provider->chat($messages, [
        'temperature' => 0.7,
        'max_tokens' => 500,
    ]);

    echo "🤖 Respuesta del modelo:\n";
    echo "────────────────────\n";
    echo $response->getContent() . "\n";
    echo "────────────────────\n\n";

    // Mostrar metadata
    $usage = $response->getUsage();
    if ($usage) {
        echo "📊 Estadísticas:\n";
        echo "   • Tokens del prompt: " . $usage->getPromptTokens() . "\n";
        echo "   • Tokens de completación: " . $usage->getCompletionTokens() . "\n";
        echo "   • Total: " . $usage->getTotalTokens() . "\n";
    }

    $metadata = $response->getMetadata();
    echo "   • ID: " . $metadata->get('id') . "\n";
    echo "   • Modelo usado: " . $metadata->get('model') . "\n";

} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n✅ Ejemplo completado exitosamente!\n";
