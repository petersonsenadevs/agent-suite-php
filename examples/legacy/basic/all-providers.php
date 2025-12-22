<?php

declare(strict_types=1);

/**
 * All Providers Example - AgentPHP SDK
 *
 * This comprehensive example demonstrates how to use different LLM providers
 * with the AgentPHP SDK. Each provider has its own configuration options
 * and capabilities.
 *
 * Supported Providers:
 * - OpenAI (GPT-4, GPT-4o, GPT-3.5, etc.)
 * - Anthropic (Claude 3 Opus, Sonnet, Haiku)
 * - Google (Gemini Pro, Gemini Flash)
 * - Google Interactions API (Gemini 2.5 with advanced features)
 *
 * @package AgentPHP\Examples
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\ProviderConfig;
use AgentPHP\Providers\ProviderFactory;

echo "=== AgentPHP SDK - All Providers Example ===\n\n";

// ============================================================================
// SECTION 1: OpenAI Provider
// ============================================================================

echo "--- Section 1: OpenAI Provider ---\n\n";

/**
 * Method 1: Using withOpenAI() helper method
 *
 * This is the simplest way to configure OpenAI. The method accepts:
 * - $apiKey: Your OpenAI API key
 * - $model: The model to use (default: 'gpt-4')
 * - $baseUrl: Optional custom base URL for proxies or Azure
 *
 * Available models:
 * - 'gpt-4o' - Most capable, multimodal
 * - 'gpt-4o-mini' - Fast and affordable
 * - 'gpt-4-turbo' - GPT-4 Turbo with vision
 * - 'gpt-4' - Standard GPT-4
 * - 'gpt-3.5-turbo' - Fast and cost-effective
 */
$openaiAgent = AgentBuilder::create()
    ->withOpenAI(
        apiKey: requireEnv('OPENAI_API_KEY'),
        model: 'gpt-4o-mini',               // Fast and affordable model
        baseUrl: null                        // Optional: custom base URL
    )
    ->withSystemPrompt('You are a helpful assistant. Keep responses brief.')
    ->withTemperature(0.7)                   // Controls creativity (0.0 - 2.0)
    ->withMaxTokens(500)                     // Maximum response length
    ->build();

echo "OpenAI Agent created with model: gpt-4o-mini\n";

// Test the OpenAI agent
$response = $openaiAgent->chat('What is PHP? Answer in one sentence.');
echo "Response: " . $response->getContent() . "\n\n";


// ============================================================================
// SECTION 2: Anthropic Provider (Claude)
// ============================================================================

echo "--- Section 2: Anthropic Provider (Claude) ---\n\n";

/**
 * Method 2: Using withAnthropic() helper method
 *
 * Anthropic provides the Claude family of models, known for:
 * - Strong reasoning capabilities
 * - Helpful, harmless, and honest responses
 * - Large context windows (up to 200K tokens)
 *
 * Available models:
 * - 'claude-3-opus-20240229' - Most capable, complex tasks
 * - 'claude-3-sonnet-20240229' - Balanced performance/speed
 * - 'claude-3-haiku-20240307' - Fast and efficient
 * - 'claude-3-5-sonnet-20241022' - Latest Sonnet with improvements
 */

// Check if Anthropic API key is available
$anthropicKey = getenv('ANTHROPIC_API_KEY');

if ($anthropicKey) {
    $anthropicAgent = AgentBuilder::create()
        ->withAnthropic(
            apiKey: $anthropicKey,
            model: 'claude-3-haiku-20240307',  // Fast and efficient
            baseUrl: null                       // Optional: custom base URL
        )
        ->withSystemPrompt('You are Claude, a helpful AI assistant. Be concise.')
        ->withTemperature(0.5)
        ->withMaxTokens(500)
        ->build();

    echo "Anthropic Agent created with model: claude-3-haiku-20240307\n";

    // Test the Anthropic agent
    $response = $anthropicAgent->chat('What makes Claude different? One sentence.');
    echo "Response: " . $response->getContent() . "\n\n";
} else {
    echo "Skipping Anthropic example (ANTHROPIC_API_KEY not set)\n\n";
}


// ============================================================================
// SECTION 3: Google Provider (Gemini)
// ============================================================================

echo "--- Section 3: Google Provider (Gemini) ---\n\n";

/**
 * Method 3: Using withGoogle() helper method
 *
 * Google's Gemini models offer:
 * - Multimodal capabilities (text, image, video, audio)
 * - Long context (up to 2M tokens with 1.5 Pro)
 * - Fast inference with Flash models
 *
 * Available models:
 * - 'gemini-pro' - Balanced performance
 * - 'gemini-1.5-pro' - Advanced with 2M context
 * - 'gemini-1.5-flash' - Fast and efficient
 * - 'gemini-2.0-flash-exp' - Experimental fast model
 */

$googleKey = getenv('GOOGLE_API_KEY');

if ($googleKey) {
    $googleAgent = AgentBuilder::create()
        ->withGoogle(
            apiKey: $googleKey,
            model: 'gemini-2.5-flash',         // Fast and efficient
            baseUrl: null                       // Optional: custom base URL
        )
        ->withSystemPrompt('You are Gemini, a helpful AI. Respond briefly.')
        ->withTemperature(0.7)
        ->withMaxTokens(500)
        ->build();

    echo "Google Agent created with model: gemini-1.5-flash\n";

    // Test the Google agent
    $response = $googleAgent->chat('What is Gemini good at? One sentence.');
    echo "Response: " . $response->getContent() . "\n\n";
} else {
    echo "Skipping Google example (GOOGLE_API_KEY not set)\n\n";
}


// ============================================================================
// SECTION 4: Google Interactions API (Advanced)
// ============================================================================

echo "--- Section 4: Google Interactions API ---\n\n";

/**
 * Method 4: Using withGoogleInteractions() for advanced features
 *
 * The Interactions API is Google's unified API that supports:
 * - Stateful conversations
 * - Built-in tools (Google Search, Code Execution, URL Context)
 * - Agents (like Deep Research)
 * - MCP (Model Context Protocol)
 *
 * This is ideal for complex agentic applications.
 */

if ($googleKey) {
    $googleInteractionsAgent = AgentBuilder::create()
        ->withGoogleInteractions(
            apiKey: $googleKey,
            model: 'gemini-2.5-flash'          // Latest Gemini model
        )
        ->withSystemPrompt('You are an advanced AI assistant using the Interactions API.')
        ->withTemperature(0.7)
        ->withMaxTokens(500)
        ->build();

    echo "Google Interactions Agent created with model: gemini-2.5-flash\n";

    // Test the agent
    $response = $googleInteractionsAgent->chat('What can the Interactions API do? One sentence.');
    echo "Response: " . $response->getContent() . "\n\n";
} else {
    echo "Skipping Google Interactions example (GOOGLE_API_KEY not set)\n\n";
}


// ============================================================================
// SECTION 5: Generic Provider Factory
// ============================================================================

echo "--- Section 5: Generic Provider Factory ---\n\n";

/**
 * Method 5: Using withProvider() with ProviderFactory
 *
 * This method allows you to create providers dynamically based on
 * configuration. Useful for:
 * - Loading provider config from environment/database
 * - Switching providers at runtime
 * - Building provider-agnostic applications
 */

// Provider configuration as an array (could come from config file)
$providerConfig = [
    'api_key' => requireEnv('OPENAI_API_KEY'),
    'model' => 'gpt-4o-mini',
    'temperature' => 0.7,
    'max_tokens' => 500,
];

$factoryAgent = AgentBuilder::create()
    ->withProvider('openai', $providerConfig)
    ->withSystemPrompt('You are an assistant created via the provider factory.')
    ->build();

echo "Factory Agent created with provider: openai\n";

$response = $factoryAgent->chat('Say hello in one sentence.');
echo "Response: " . $response->getContent() . "\n\n";


// ============================================================================
// SECTION 6: Custom Provider Instance
// ============================================================================

echo "--- Section 6: Custom Provider Instance ---\n\n";

/**
 * Method 6: Using withCustomProvider() for full control
 *
 * Create the provider instance manually and pass it to the builder.
 * This gives you complete control over provider configuration.
 *
 * Useful for:
 * - Custom provider implementations
 * - Complex configuration scenarios
 * - Testing with mock providers
 */

use AgentPHP\Providers\OpenAIProvider;

// Create provider configuration
$customConfig = ProviderConfig::forOpenAI(
    requireEnv('OPENAI_API_KEY'),
    'gpt-4o-mini'
);

// Customize the configuration
$customConfig = $customConfig
    ->withTemperature(0.5)
    ->withMaxTokens(300);

// Create provider instance
$customProvider = new OpenAIProvider($customConfig);

// Use the custom provider
$customAgent = AgentBuilder::create()
    ->withCustomProvider($customProvider)
    ->withSystemPrompt('You are a custom-configured assistant.')
    ->build();

echo "Custom Provider Agent created\n";

$response = $customAgent->chat('What is your purpose? One sentence.');
echo "Response: " . $response->getContent() . "\n\n";


// ============================================================================
// SECTION 7: Provider Comparison Function
// ============================================================================

echo "--- Section 7: Multi-Provider Comparison ---\n\n";

/**
 * Example function that queries multiple providers with the same prompt
 * and compares their responses.
 *
 * This is useful for:
 * - Evaluating model performance
 * - A/B testing responses
 * - Fallback strategies
 */

function compareProviders(string $prompt, array $agents): array
{
    $results = [];

    foreach ($agents as $name => $agent) {
        $startTime = microtime(true);

        try {
            $response = $agent->chat($prompt);
            $duration = round((microtime(true) - $startTime) * 1000);

            $results[$name] = [
                'success' => true,
                'response' => $response->getContent(),
                'duration_ms' => $duration,
                'tokens' => $response->getUsage()?->getTotalTokens(),
            ];
        } catch (\Throwable $e) {
            $results[$name] = [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    return $results;
}

// Create agents for comparison
$comparisonAgents = [
    'OpenAI' => AgentBuilder::create()
        ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
        ->withSystemPrompt('Be concise.')
        ->withMaxTokens(100)
        ->build(),
];

// Add other providers if keys are available
if ($anthropicKey) {
    $comparisonAgents['Anthropic'] = AgentBuilder::create()
        ->withAnthropic($anthropicKey, 'claude-3-haiku-20240307')
        ->withSystemPrompt('Be concise.')
        ->withMaxTokens(100)
        ->build();
}

if ($googleKey) {
    $comparisonAgents['Google'] = AgentBuilder::create()
        ->withGoogle($googleKey, 'gemini-2.5-flash')
        ->withSystemPrompt('Be concise.')
        ->withMaxTokens(100)
        ->build();
}

// Compare responses
$testPrompt = 'What is the meaning of life? One sentence only.';
echo "Test prompt: \"$testPrompt\"\n\n";

$results = compareProviders($testPrompt, $comparisonAgents);

foreach ($results as $provider => $result) {
    echo "[$provider]\n";
    if ($result['success']) {
        echo "  Response: " . $result['response'] . "\n";
        echo "  Duration: " . $result['duration_ms'] . "ms\n";
        if ($result['tokens']) {
            echo "  Tokens: " . $result['tokens'] . "\n";
        }
    } else {
        echo "  Error: " . $result['error'] . "\n";
    }
    echo "\n";
}


// ============================================================================
// SECTION 8: Provider with Azure OpenAI
// ============================================================================

echo "--- Section 8: Azure OpenAI (Custom Base URL) ---\n\n";

/**
 * Azure OpenAI uses a custom base URL format.
 * This example shows how to configure it.
 *
 * Azure URL format:
 * https://{resource-name}.openai.azure.com/openai/deployments/{deployment-name}
 */

$azureEndpoint = getenv('AZURE_OPENAI_ENDPOINT');
$azureKey = getenv('AZURE_OPENAI_KEY');

if ($azureEndpoint && $azureKey) {
    $azureAgent = AgentBuilder::create()
        ->withOpenAI(
            apiKey: $azureKey,
            model: 'gpt-4',                    // Deployment name in Azure
            baseUrl: $azureEndpoint            // Azure endpoint URL
        )
        ->withSystemPrompt('You are an Azure-hosted assistant.')
        ->build();

    echo "Azure OpenAI Agent created\n";

    $response = $azureAgent->chat('Hello from Azure!');
    echo "Response: " . $response->getContent() . "\n\n";
} else {
    echo "Skipping Azure example (AZURE_OPENAI_ENDPOINT or AZURE_OPENAI_KEY not set)\n\n";
}


// ============================================================================
// SUMMARY
// ============================================================================

echo "=== Summary ===\n\n";
echo "This example demonstrated:\n";
echo "1. withOpenAI() - Simple OpenAI configuration\n";
echo "2. withAnthropic() - Anthropic Claude configuration\n";
echo "3. withGoogle() - Google Gemini configuration\n";
echo "4. withGoogleInteractions() - Google Interactions API\n";
echo "5. withProvider() - Generic provider factory\n";
echo "6. withCustomProvider() - Custom provider instances\n";
echo "7. Multi-provider comparison\n";
echo "8. Azure OpenAI with custom base URL\n\n";

echo "Available Provider Methods in AgentBuilder:\n";
echo "- withOpenAI(\$apiKey, \$model, \$baseUrl)\n";
echo "- withAnthropic(\$apiKey, \$model, \$baseUrl)\n";
echo "- withGoogle(\$apiKey, \$model, \$baseUrl)\n";
echo "- withGoogleInteractions(\$apiKey, \$model)\n";
echo "- withProvider(\$name, \$config)\n";
echo "- withCustomProvider(\$provider)\n";
