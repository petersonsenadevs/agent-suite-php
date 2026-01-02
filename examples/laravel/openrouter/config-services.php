<?php

/**
 * Configuración de servicios para OpenRouter
 *
 * Agregar esta configuración a config/services.php
 */

return [
    // ... otros servicios ...

    // ========================================================================
    // OpenRouter - Proveedor de modelos LLM
    // ========================================================================
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'meta-llama/llama-2-70b-chat:free'),
    ],

    // ========================================================================
    // Configuración alternativa con múltiples modelos
    // ========================================================================
    // Descomentar si quieres usar esta estructura más compleja:
    /*
    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),

        // Modelos disponibles y sus características
        'models' => [
            // Modelos de propósito general (libres/económicos)
            'llama-2-70b' => [
                'name' => 'meta-llama/llama-2-70b-chat:free',
                'provider' => 'Meta',
                'context' => 4096,
                'cost' => 'free',
                'use_case' => 'General purpose, good for normal mode',
            ],

            // Modelos especializados
            'neural-chat' => [
                'name' => 'intel/neural-chat-7b:free',
                'provider' => 'Intel',
                'context' => 4096,
                'cost' => 'free',
                'use_case' => 'Conversational, optimized for chat',
            ],

            'mistral-7b' => [
                'name' => 'mistralai/mistral-7b-instruct:free',
                'provider' => 'Mistral',
                'context' => 8192,
                'cost' => 'free',
                'use_case' => 'General purpose, good reasoning',
            ],

            'openchat' => [
                'name' => 'openchat/openchat-7b:free',
                'provider' => 'OpenChat',
                'context' => 8192,
                'cost' => 'free',
                'use_case' => 'Fast and efficient',
            ],

            // Modelos premium
            'claude-3-sonnet' => [
                'name' => 'anthropic/claude-3-sonnet:beta',
                'provider' => 'Anthropic',
                'context' => 200000,
                'cost' => 'paid',
                'use_case' => 'High quality, best for ReAct',
            ],

            'gpt-4' => [
                'name' => 'openai/gpt-4',
                'provider' => 'OpenAI',
                'context' => 128000,
                'cost' => 'paid',
                'use_case' => 'Highest quality, complex reasoning',
            ],
        ],

        // Modelo por defecto
        'default_model' => env('OPENROUTER_MODEL', 'meta-llama/llama-2-70b-chat:free'),

        // Configuración de timeout y retry
        'timeout' => 30000,  // 30 segundos
        'retry_attempts' => 3,
        'retry_delay' => 1000,  // 1 segundo

        // Rate limiting
        'rate_limit' => [
            'requests' => 100,
            'window' => 60,  // 100 requests per 60 seconds
        ],
    ],
    */
];
