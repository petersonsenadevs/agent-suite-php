<?php

/**
 * Configuración de AgentPHP para Laravel
 *
 * Copia este archivo a config/agent.php
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Proveedor por defecto
    |--------------------------------------------------------------------------
    |
    | El proveedor LLM que se usará por defecto.
    | Opciones: 'openai', 'anthropic', 'google', 'google_interactions', 'ollama', 'groq'
    |
    */
    'default' => env('AGENT_PROVIDER', 'openai'),

    /*
    |--------------------------------------------------------------------------
    | Configuración de proveedores
    |--------------------------------------------------------------------------
    */
    'providers' => [

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'base_url' => env('OPENAI_BASE_URL'),  // Para Azure o proxies
        ],

        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-3-5-sonnet-20241022'),
        ],

        'google' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => env('GOOGLE_MODEL', 'gemini-1.5-flash'),
        ],

        'google_interactions' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => env('GOOGLE_INTERACTIONS_MODEL', 'gemini-2.0-flash'),
        ],

        'ollama' => [
            'model' => env('OLLAMA_MODEL', 'llama3.1'),
            'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        ],

        'groq' => [
            'api_key' => env('GROQ_API_KEY'),
            'model' => env('GROQ_MODEL', 'llama-3.1-70b-versatile'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración del agente
    |--------------------------------------------------------------------------
    */
    'agent' => [
        'name' => env('AGENT_NAME', 'Assistant'),
        'temperature' => (float) env('AGENT_TEMPERATURE', 0.7),
        'max_tokens' => (int) env('AGENT_MAX_TOKENS', 1000),
        'max_iterations' => (int) env('AGENT_MAX_ITERATIONS', 10),

        // System prompt por defecto
        'system_prompt' => env('AGENT_SYSTEM_PROMPT', 'Eres un asistente útil y profesional.'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de memoria
    |--------------------------------------------------------------------------
    */
    'memory' => [
        // Tipo: 'conversation' (completa) o 'sliding' (ventana deslizante)
        'type' => env('AGENT_MEMORY_TYPE', 'sliding'),

        // Máximo de tokens para memoria sliding
        'max_tokens' => (int) env('AGENT_MEMORY_MAX_TOKENS', 4000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de middleware
    |--------------------------------------------------------------------------
    */
    'middleware' => [

        'retry' => [
            'enabled' => (bool) env('AGENT_RETRY_ENABLED', true),
            'max_attempts' => (int) env('AGENT_RETRY_MAX_ATTEMPTS', 3),
            'delay_ms' => (int) env('AGENT_RETRY_DELAY_MS', 1000),
            'multiplier' => (float) env('AGENT_RETRY_MULTIPLIER', 2.0),
        ],

        'timeout' => [
            'enabled' => (bool) env('AGENT_TIMEOUT_ENABLED', true),
            'seconds' => (int) env('AGENT_TIMEOUT_SECONDS', 30),
        ],

        'rate_limit' => [
            'enabled' => (bool) env('AGENT_RATE_LIMIT_ENABLED', false),
            'max_requests' => (int) env('AGENT_RATE_LIMIT_MAX', 60),
            'window_seconds' => (int) env('AGENT_RATE_LIMIT_WINDOW', 60),
        ],

        'cache' => [
            'enabled' => (bool) env('AGENT_CACHE_ENABLED', false),
            'ttl' => (int) env('AGENT_CACHE_TTL', 3600),
        ],

        'logging' => [
            'enabled' => (bool) env('AGENT_LOGGING_ENABLED', true),
            'level' => env('AGENT_LOGGING_LEVEL', 'debug'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de ReAct
    |--------------------------------------------------------------------------
    */
    'react' => [
        'enabled' => (bool) env('AGENT_REACT_ENABLED', false),
        'max_steps' => (int) env('AGENT_REACT_MAX_STEPS', 5),
        'required_thought' => (bool) env('AGENT_REACT_REQUIRED_THOUGHT', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de aprobación
    |--------------------------------------------------------------------------
    */
    'approval' => [
        // 'auto' = auto-aprobar, 'skip' = saltar, 'require' = requerir
        'mode' => env('AGENT_APPROVAL_MODE', 'skip'),

        // Timeout para aprobaciones en segundos
        'timeout' => (int) env('AGENT_APPROVAL_TIMEOUT', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Modo debug/verbose
    |--------------------------------------------------------------------------
    */
    'debug' => [
        'enabled' => (bool) env('AGENT_DEBUG_ENABLED', false),
        'level' => (int) env('AGENT_DEBUG_LEVEL', 2),  // 1=min, 2=normal, 3=detailed
    ],
];
