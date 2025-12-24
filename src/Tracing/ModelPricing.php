<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

/**
 * Model pricing calculator for LLM cost estimation.
 *
 * Calculates cost based on provider, model, and token usage.
 * Prices are in USD per 1K tokens.
 */
class ModelPricing
{
    /**
     * Pricing table: provider -> model -> [input, output] per 1K tokens
     * Last updated: December 2024
     */
    private const PRICING = [
        'openai' => [
            // GPT-4o family
            'gpt-4o' => ['input' => 0.0025, 'output' => 0.01],
            'gpt-4o-2024-11-20' => ['input' => 0.0025, 'output' => 0.01],
            'gpt-4o-2024-08-06' => ['input' => 0.0025, 'output' => 0.01],
            'gpt-4o-2024-05-13' => ['input' => 0.005, 'output' => 0.015],
            'gpt-4o-mini' => ['input' => 0.00015, 'output' => 0.0006],
            'gpt-4o-mini-2024-07-18' => ['input' => 0.00015, 'output' => 0.0006],

            // GPT-4 family
            'gpt-4-turbo' => ['input' => 0.01, 'output' => 0.03],
            'gpt-4-turbo-2024-04-09' => ['input' => 0.01, 'output' => 0.03],
            'gpt-4-turbo-preview' => ['input' => 0.01, 'output' => 0.03],
            'gpt-4-1106-preview' => ['input' => 0.01, 'output' => 0.03],
            'gpt-4' => ['input' => 0.03, 'output' => 0.06],
            'gpt-4-0613' => ['input' => 0.03, 'output' => 0.06],
            'gpt-4-32k' => ['input' => 0.06, 'output' => 0.12],

            // GPT-3.5 family
            'gpt-3.5-turbo' => ['input' => 0.0005, 'output' => 0.0015],
            'gpt-3.5-turbo-0125' => ['input' => 0.0005, 'output' => 0.0015],
            'gpt-3.5-turbo-1106' => ['input' => 0.001, 'output' => 0.002],
            'gpt-3.5-turbo-instruct' => ['input' => 0.0015, 'output' => 0.002],

            // o1 family (reasoning)
            'o1-preview' => ['input' => 0.015, 'output' => 0.06],
            'o1-preview-2024-09-12' => ['input' => 0.015, 'output' => 0.06],
            'o1-mini' => ['input' => 0.003, 'output' => 0.012],
            'o1-mini-2024-09-12' => ['input' => 0.003, 'output' => 0.012],
        ],

        'anthropic' => [
            // Claude 3.5 family
            'claude-3-5-sonnet-20241022' => ['input' => 0.003, 'output' => 0.015],
            'claude-3-5-sonnet-20240620' => ['input' => 0.003, 'output' => 0.015],
            'claude-3-5-haiku-20241022' => ['input' => 0.0008, 'output' => 0.004],

            // Claude 3 family
            'claude-3-opus-20240229' => ['input' => 0.015, 'output' => 0.075],
            'claude-3-sonnet-20240229' => ['input' => 0.003, 'output' => 0.015],
            'claude-3-haiku-20240307' => ['input' => 0.00025, 'output' => 0.00125],

            // Claude 2 family (legacy)
            'claude-2.1' => ['input' => 0.008, 'output' => 0.024],
            'claude-2.0' => ['input' => 0.008, 'output' => 0.024],
            'claude-instant-1.2' => ['input' => 0.0008, 'output' => 0.0024],
        ],

        'google' => [
            // Gemini 2.0 family
            'gemini-2.0-flash-exp' => ['input' => 0.0, 'output' => 0.0], // Free during preview
            'gemini-2.0-flash' => ['input' => 0.0001, 'output' => 0.0004],

            // Gemini 1.5 family
            'gemini-1.5-pro' => ['input' => 0.00125, 'output' => 0.005],
            'gemini-1.5-pro-latest' => ['input' => 0.00125, 'output' => 0.005],
            'gemini-1.5-flash' => ['input' => 0.000075, 'output' => 0.0003],
            'gemini-1.5-flash-latest' => ['input' => 0.000075, 'output' => 0.0003],
            'gemini-1.5-flash-8b' => ['input' => 0.0000375, 'output' => 0.00015],

            // Gemini 1.0 family (legacy)
            'gemini-pro' => ['input' => 0.0005, 'output' => 0.0015],
            'gemini-pro-vision' => ['input' => 0.0005, 'output' => 0.0015],
        ],

        'groq' => [
            // Llama 3.1 family
            'llama-3.1-405b-reasoning' => ['input' => 0.0, 'output' => 0.0], // Free during beta
            'llama-3.1-70b-versatile' => ['input' => 0.00059, 'output' => 0.00079],
            'llama-3.1-8b-instant' => ['input' => 0.00005, 'output' => 0.00008],

            // Llama 3.2 family
            'llama-3.2-90b-vision-preview' => ['input' => 0.0, 'output' => 0.0], // Preview
            'llama-3.2-11b-vision-preview' => ['input' => 0.0, 'output' => 0.0], // Preview
            'llama-3.2-3b-preview' => ['input' => 0.0, 'output' => 0.0], // Preview
            'llama-3.2-1b-preview' => ['input' => 0.0, 'output' => 0.0], // Preview

            // Mixtral
            'mixtral-8x7b-32768' => ['input' => 0.00024, 'output' => 0.00024],

            // Gemma
            'gemma2-9b-it' => ['input' => 0.0002, 'output' => 0.0002],
            'gemma-7b-it' => ['input' => 0.00007, 'output' => 0.00007],
        ],

        'ollama' => [
            // Ollama is local, no cost
            '*' => ['input' => 0.0, 'output' => 0.0],
        ],
    ];

    /**
     * Calculates the cost for a given provider, model, and token usage.
     *
     * @param string $provider The provider name (openai, anthropic, google, groq, ollama)
     * @param string $model The model name
     * @param int $inputTokens Number of input tokens
     * @param int $outputTokens Number of output tokens
     *
     * @return float Cost in USD
     */
    public static function calculate(
        string $provider,
        string $model,
        int $inputTokens,
        int $outputTokens
    ): float {
        $provider = strtolower($provider);
        $model = strtolower($model);

        // Get pricing for provider
        $providerPricing = self::PRICING[$provider] ?? null;

        if ($providerPricing === null) {
            return 0.0; // Unknown provider
        }

        // Check for wildcard pricing (like ollama)
        if (isset($providerPricing['*'])) {
            $pricing = $providerPricing['*'];
        } else {
            // Try exact match first
            $pricing = $providerPricing[$model] ?? null;

            // Try prefix matching for versioned models
            if ($pricing === null) {
                foreach ($providerPricing as $modelKey => $modelPricing) {
                    if (str_starts_with($model, $modelKey)) {
                        $pricing = $modelPricing;
                        break;
                    }
                }
            }
        }

        if ($pricing === null) {
            return 0.0; // Unknown model
        }

        // Calculate cost (pricing is per 1K tokens)
        $inputCost = ($inputTokens / 1000) * $pricing['input'];
        $outputCost = ($outputTokens / 1000) * $pricing['output'];

        return round($inputCost + $outputCost, 6);
    }

    /**
     * Gets the pricing for a specific model.
     *
     * @param string $provider The provider name
     * @param string $model The model name
     *
     * @return array|null Pricing array ['input' => float, 'output' => float] or null
     */
    public static function getPricing(string $provider, string $model): ?array
    {
        $provider = strtolower($provider);
        $model = strtolower($model);

        $providerPricing = self::PRICING[$provider] ?? null;

        if ($providerPricing === null) {
            return null;
        }

        if (isset($providerPricing['*'])) {
            return $providerPricing['*'];
        }

        return $providerPricing[$model] ?? null;
    }

    /**
     * Gets all supported providers.
     *
     * @return array List of provider names
     */
    public static function getProviders(): array
    {
        return array_keys(self::PRICING);
    }

    /**
     * Gets all models for a provider.
     *
     * @param string $provider The provider name
     *
     * @return array List of model names
     */
    public static function getModels(string $provider): array
    {
        $provider = strtolower($provider);
        $providerPricing = self::PRICING[$provider] ?? [];

        return array_keys($providerPricing);
    }
}
