<?php

declare(strict_types=1);

/**
 * Ollama Embeddings Example
 *
 * This example shows how to generate embeddings using Ollama.
 * Embeddings are useful for semantic search, similarity comparison, and RAG.
 *
 * Prerequisites:
 * 1. Install Ollama: https://ollama.ai/
 * 2. Pull an embedding model: ollama pull nomic-embed-text
 *    Or use any model that supports embeddings
 * 3. Start Ollama: ollama serve
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Providers\OllamaProvider;

// Create provider
$provider = OllamaProvider::create('nomic-embed-text');

if (!$provider->isAvailable()) {
    echo "Error: Ollama is not running.\n";
    echo "Please start Ollama with: ollama serve\n";
    exit(1);
}

echo "=== Ollama Embeddings Example ===\n\n";

// Sample texts to embed
$texts = [
    "The quick brown fox jumps over the lazy dog.",
    "A fast auburn fox leaps above a sleepy canine.",
    "Machine learning is a subset of artificial intelligence.",
    "PHP is a popular server-side programming language.",
];

echo "Generating embeddings for sample texts...\n\n";

$embeddings = [];
foreach ($texts as $i => $text) {
    $embedding = $provider->embeddings($text);
    $embeddings[] = $embedding;

    echo "Text " . ($i + 1) . ": \"" . substr($text, 0, 50) . "...\"\n";
    echo "  Embedding dimensions: " . count($embedding) . "\n";
    echo "  First 5 values: [" . implode(', ', array_map(fn($v) => round($v, 4), array_slice($embedding, 0, 5))) . "...]\n\n";
}

// Calculate cosine similarity between embeddings
function cosineSimilarity(array $a, array $b): float
{
    $dotProduct = 0;
    $normA = 0;
    $normB = 0;

    for ($i = 0; $i < count($a); $i++) {
        $dotProduct += $a[$i] * $b[$i];
        $normA += $a[$i] * $a[$i];
        $normB += $b[$i] * $b[$i];
    }

    return $dotProduct / (sqrt($normA) * sqrt($normB));
}

echo "=== Similarity Matrix ===\n\n";

// Compare all pairs
for ($i = 0; $i < count($texts); $i++) {
    for ($j = $i + 1; $j < count($texts); $j++) {
        $similarity = cosineSimilarity($embeddings[$i], $embeddings[$j]);
        echo "Text " . ($i + 1) . " vs Text " . ($j + 1) . ": " . round($similarity, 4) . "\n";
    }
}

echo "\n";
echo "Note: Higher similarity (closer to 1.0) means texts are more semantically similar.\n";
echo "Text 1 and 2 should have high similarity (same meaning, different words).\n";
