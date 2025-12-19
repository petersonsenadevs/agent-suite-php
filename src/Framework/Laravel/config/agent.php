<?php

declare(strict_types=1);

/**
 * AgentPHP Configuration for Laravel.
 *
 * This file contains all configuration options for the AgentPHP SDK.
 * You can publish this file using:
 *
 *   php artisan vendor:publish --tag=agent-config
 *
 * After publishing, you can use env() calls for sensitive values like API keys.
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

    'default' => 'openai',

    /*
    |--------------------------------------------------------------------------
    | Agent Name
    |--------------------------------------------------------------------------
    |
    | The name of your agent. This is used for identification and logging.
    |
    */

    'name' => 'AgentPHP',

    /*
    |--------------------------------------------------------------------------
    | System Prompt
    |--------------------------------------------------------------------------
    |
    | The default system prompt that will be used for all conversations.
    | This sets the behavior and context for the AI assistant.
    |
    */

    'system_prompt' => 'You are a helpful assistant.',

    /*
    |--------------------------------------------------------------------------
    | Provider Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure the settings for each LLM provider. Add your
    | API keys and preferred models for each provider you plan to use.
    |
    | After publishing this config, use env() for sensitive values:
    |   'api_key' => env('OPENAI_API_KEY'),
    |
    */

    'providers' => [

        'openai' => [
            'api_key' => null, // Set via env('OPENAI_API_KEY') after publishing
            'model' => 'gpt-4',
            'base_url' => null,
            'organization' => null,
            'timeout' => 30,
        ],

        'anthropic' => [
            'api_key' => null, // Set via env('ANTHROPIC_API_KEY') after publishing
            'model' => 'claude-3-sonnet-20240229',
            'base_url' => null,
            'timeout' => 30,
        ],

        'google' => [
            'api_key' => null, // Set via env('GOOGLE_API_KEY') after publishing
            'model' => 'gemini-pro',
            'base_url' => null,
            'timeout' => 30,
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
        'driver' => 'conversation',
        'max_tokens' => 4000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Behavior
    |--------------------------------------------------------------------------
    |
    | Configure the agent's behavior settings.
    |
    */

    'max_iterations' => 10,
    'temperature' => 0.7,
    'max_tokens' => null,
    'timeout' => 30,
    'streaming' => false,

    /*
    |--------------------------------------------------------------------------
    | Human-in-the-Loop
    |--------------------------------------------------------------------------
    |
    | Configure human approval settings for sensitive operations.
    |
    */

    'human_loop' => [
        'enabled' => false,
        'timeout' => 300,
        'auto_approve' => false,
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
            'enabled' => false,
            'level' => 'debug',
        ],

        'retry' => [
            'enabled' => true,
            'max_retries' => 3,
            'delay' => 1000,
            'multiplier' => 2.0,
        ],

        'rate_limit' => [
            'enabled' => false,
            'max_requests' => 60,
            'window' => 60,
        ],

        'cache' => [
            'enabled' => false,
            'ttl' => 3600,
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
