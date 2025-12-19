<?php

declare(strict_types=1);

/**
 * AgentPHP Configuration for Laravel.
 *
 * This file contains all configuration options for the AgentPHP SDK.
 * You can publish this file using:
 *
 *   php artisan vendor:publish --tag=agent-config
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Default Provider
    |--------------------------------------------------------------------------
    |
    | This option controls the default LLM provider that will be used when
    | making requests. You can set this to any of the providers defined in
    | the "providers" array below.
    |
    | Supported: "openai", "anthropic", "google"
    |
    */

    'default' => env('AGENT_PROVIDER', 'openai'),

    /*
    |--------------------------------------------------------------------------
    | Agent Name
    |--------------------------------------------------------------------------
    |
    | The name of your agent. This is used for identification and logging.
    |
    */

    'name' => env('AGENT_NAME', 'AgentPHP'),

    /*
    |--------------------------------------------------------------------------
    | System Prompt
    |--------------------------------------------------------------------------
    |
    | The default system prompt that will be used for all conversations.
    | This sets the behavior and context for the AI assistant.
    |
    */

    'system_prompt' => env('AGENT_SYSTEM_PROMPT', 'You are a helpful assistant.'),

    /*
    |--------------------------------------------------------------------------
    | Provider Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure the settings for each LLM provider. Add your
    | API keys and preferred models for each provider you plan to use.
    |
    */

    'providers' => [

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4'),
            'base_url' => env('OPENAI_BASE_URL'),
            'organization' => env('OPENAI_ORGANIZATION'),
            'timeout' => env('OPENAI_TIMEOUT', 30),
        ],

        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-3-sonnet-20240229'),
            'base_url' => env('ANTHROPIC_BASE_URL'),
            'timeout' => env('ANTHROPIC_TIMEOUT', 30),
        ],

        'google' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => env('GOOGLE_MODEL', 'gemini-pro'),
            'base_url' => env('GOOGLE_BASE_URL'),
            'timeout' => env('GOOGLE_TIMEOUT', 30),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Memory Configuration
    |--------------------------------------------------------------------------
    |
    | Configure how conversation memory is handled. The agent can use
    | different memory strategies to manage context and history.
    |
    | Supported drivers: "conversation", "sliding_window"
    |
    */

    'memory' => [
        'driver' => env('AGENT_MEMORY_DRIVER', 'conversation'),
        'max_tokens' => env('AGENT_MEMORY_MAX_TOKENS', 4000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Behavior
    |--------------------------------------------------------------------------
    |
    | Configure the agent's behavior settings.
    |
    */

    'max_iterations' => env('AGENT_MAX_ITERATIONS', 10),
    'temperature' => env('AGENT_TEMPERATURE', 0.7),
    'max_tokens' => env('AGENT_MAX_TOKENS'),
    'timeout' => env('AGENT_TIMEOUT', 30),
    'streaming' => env('AGENT_STREAMING', false),

    /*
    |--------------------------------------------------------------------------
    | Human-in-the-Loop
    |--------------------------------------------------------------------------
    |
    | Configure human approval settings for sensitive operations.
    |
    */

    'human_loop' => [
        'enabled' => env('AGENT_HUMAN_LOOP_ENABLED', false),
        'timeout' => env('AGENT_HUMAN_LOOP_TIMEOUT', 300),
        'auto_approve' => env('AGENT_HUMAN_LOOP_AUTO_APPROVE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware Configuration
    |--------------------------------------------------------------------------
    |
    | Configure built-in middleware for request processing.
    |
    */

    'middleware' => [

        'logging' => [
            'enabled' => env('AGENT_LOGGING_ENABLED', false),
            'level' => env('AGENT_LOGGING_LEVEL', 'debug'),
        ],

        'retry' => [
            'enabled' => env('AGENT_RETRY_ENABLED', true),
            'max_retries' => env('AGENT_RETRY_MAX', 3),
            'delay' => env('AGENT_RETRY_DELAY', 1000),
            'multiplier' => env('AGENT_RETRY_MULTIPLIER', 2.0),
        ],

        'rate_limit' => [
            'enabled' => env('AGENT_RATE_LIMIT_ENABLED', false),
            'max_requests' => env('AGENT_RATE_LIMIT_MAX', 60),
            'window' => env('AGENT_RATE_LIMIT_WINDOW', 60),
        ],

        'cache' => [
            'enabled' => env('AGENT_CACHE_ENABLED', false),
            'ttl' => env('AGENT_CACHE_TTL', 3600),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Registered Tools
    |--------------------------------------------------------------------------
    |
    | List the tool classes that should be automatically registered with
    | the agent. Each tool must implement ToolInterface.
    |
    | Example:
    |   'tools' => [
    |       \App\Tools\SearchTool::class,
    |       \App\Tools\CalculatorTool::class,
    |   ],
    |
    */

    'tools' => [
        // Add your tool classes here
    ],

];
