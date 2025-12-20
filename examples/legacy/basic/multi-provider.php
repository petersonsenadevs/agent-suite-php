<?php

declare(strict_types=1);

/**
 * Multi-Provider Agent Example
 *
 * This example shows how to switch between different providers.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\ProviderFactory;

// Get API keys (from .env or environment)
$openaiKey = requireEnv('OPENAI_API_KEY');
$googleKey = env('GOOGLE_API_KEY'); // Optional

// Create agents with different providers
$openaiAgent = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant. Always mention you are powered by OpenAI.')
    ->build();

// Compare responses
$question = 'What makes you unique as an AI?';

echo "Question: {$question}\n\n";

echo "--- OpenAI Response ---\n";
$response = $openaiAgent->chat($question);
echo $response->getContent() . "\n\n";

// Google agent (if API key is available)
if ($googleKey) {
    $googleAgent = AgentBuilder::create()
        ->withGoogle($googleKey, 'gemini-1.5-flash')
        ->withSystemPrompt('You are a helpful assistant. Always mention you are powered by Google.')
        ->build();

    echo "--- Google Response ---\n";
    $response = $googleAgent->chat($question);
    echo $response->getContent() . "\n\n";
} else {
    echo "--- Google Response ---\n";
    echo "(Skipped - GOOGLE_API_KEY not set)\n\n";
}

// Using ProviderFactory directly
echo "--- Using ProviderFactory ---\n";
$provider = ProviderFactory::create('openai', [
    'api_key' => $openaiKey,
    'model' => 'gpt-4o-mini',
]);

$agent = AgentBuilder::create()
    ->withProvider($provider)
    ->build();

$response = $agent->chat('Hello!');
echo "Agent: " . $response->getContent() . "\n";
