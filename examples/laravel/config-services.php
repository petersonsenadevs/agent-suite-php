<?php

/**
 * Configuración de servicios para OpenRouter en Laravel
 *
 * Agregar esta sección a tu archivo config/services.php:
 */

return [
    // ... otros servicios ...

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'default_model' => env('OPENROUTER_DEFAULT_MODEL', 'anthropic/claude-3-sonnet'),
        'timeout' => env('OPENROUTER_TIMEOUT', 30),
        'max_retries' => env('OPENROUTER_MAX_RETRIES', 3),
    ],

    // ... otros servicios ...
];

/**
 * Variables de entorno (.env):
 *
 * OPENROUTER_API_KEY=sk_your_api_key_here
 * OPENROUTER_DEFAULT_MODEL=anthropic/claude-3-sonnet
 * OPENROUTER_TIMEOUT=30
 * OPENROUTER_MAX_RETRIES=3
 *
 * Obtener API Key en: https://openrouter.ai
 */
