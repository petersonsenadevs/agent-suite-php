<?php

declare(strict_types=1);

/**
 * Ollama Model Management Example
 *
 * This example shows how to manage Ollama models:
 * - List available models
 * - Show model information
 * - Pull (download) models
 *
 * Prerequisites:
 * 1. Install Ollama: https://ollama.ai/
 * 2. Start Ollama: ollama serve
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Providers\OllamaProvider;

// Create provider
$provider = OllamaProvider::create();

if (!$provider->isAvailable()) {
    echo "Error: Ollama is not running.\n";
    echo "Please start Ollama with: ollama serve\n";
    exit(1);
}

echo "=== Ollama Model Management ===\n\n";

// List all available models
echo "--- Available Models ---\n\n";
$models = $provider->listModels();

if (empty($models)) {
    echo "No models installed.\n";
    echo "Pull a model with: ollama pull llama3.1\n\n";
} else {
    foreach ($models as $model) {
        $name = $model['name'] ?? 'Unknown';
        $size = isset($model['size']) ? round($model['size'] / 1e9, 2) . ' GB' : 'Unknown';
        $modified = $model['modified_at'] ?? 'Unknown';

        echo "Model: {$name}\n";
        echo "  Size: {$size}\n";
        echo "  Modified: {$modified}\n\n";
    }
}

// Show detailed information about a specific model
if (!empty($models)) {
    $firstModel = $models[0]['name'] ?? 'llama3.1';
    $modelName = explode(':', $firstModel)[0]; // Remove tag if present

    echo "--- Model Details: {$modelName} ---\n\n";

    try {
        $info = $provider->showModel($modelName);

        if (isset($info['modelfile'])) {
            echo "Modelfile:\n";
            echo "  " . substr($info['modelfile'], 0, 200) . "...\n\n";
        }

        if (isset($info['parameters'])) {
            echo "Parameters:\n";
            echo "  " . $info['parameters'] . "\n\n";
        }

        if (isset($info['template'])) {
            echo "Template:\n";
            echo "  " . substr($info['template'], 0, 100) . "...\n\n";
        }

        if (isset($info['details'])) {
            echo "Details:\n";
            foreach ($info['details'] as $key => $value) {
                if (is_string($value) || is_numeric($value)) {
                    echo "  {$key}: {$value}\n";
                }
            }
        }
    } catch (\Throwable $e) {
        echo "Could not get model details: " . $e->getMessage() . "\n";
    }
}

echo "\n--- Pulling Models ---\n\n";
echo "To pull a new model, use:\n";
echo "  \$provider->pullModel('llama3.1');\n\n";

echo "Popular models:\n";
echo "  - llama3.1 (8B) - General purpose, good balance\n";
echo "  - llama3.1:70b - Larger, more capable\n";
echo "  - mistral - Fast and efficient\n";
echo "  - mixtral - Mixture of experts\n";
echo "  - codellama - Optimized for code\n";
echo "  - llava - Multimodal (vision)\n";
echo "  - nomic-embed-text - Embeddings\n";

// Uncomment to actually pull a model (may take a while)
// echo "\nPulling mistral...\n";
// $result = $provider->pullModel('mistral');
// print_r($result);
