<?php

declare(strict_types=1);

namespace App\Providers;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\CacheMiddleware;
use AgentPHP\Middleware\LoggingMiddleware;
use AgentPHP\Middleware\RateLimitMiddleware;
use AgentPHP\Middleware\RetryMiddleware;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Agent Middleware Service Provider Example
 *
 * Shows how to configure agents with middleware in Laravel.
 */
class AgentMiddlewareServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Basic agent without middleware
        $this->app->singleton('agent.basic', function ($app) {
            return AgentBuilder::create()
                ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                ->build();
        });

        // Agent with logging middleware
        $this->app->singleton('agent.logged', function ($app) {
            return AgentBuilder::create()
                ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                ->withMiddleware(new LoggingMiddleware(
                    $app->make(LoggerInterface::class)
                ))
                ->build();
        });

        // Agent with caching
        $this->app->singleton('agent.cached', function ($app) {
            return AgentBuilder::create()
                ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                ->withMiddleware(new CacheMiddleware(
                    cache: $app->make(CacheInterface::class),
                    ttl: 3600 // 1 hour cache
                ))
                ->build();
        });

        // Agent with rate limiting
        $this->app->singleton('agent.rate_limited', function ($app) {
            return AgentBuilder::create()
                ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                ->withMiddleware(new RateLimitMiddleware(
                    maxRequests: 100,
                    windowSeconds: 60
                ))
                ->build();
        });

        // Production-ready agent with all middleware
        $this->app->singleton('agent.production', function ($app) {
            return AgentBuilder::create()
                ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                // Middleware executed in order
                ->withMiddleware(new LoggingMiddleware(
                    $app->make(LoggerInterface::class)
                ))
                ->withMiddleware(new RateLimitMiddleware(100, 60))
                ->withMiddleware(new RetryMiddleware(
                    maxRetries: 3,
                    delayMs: 1000
                ))
                ->withMiddleware(new CacheMiddleware(
                    $app->make(CacheInterface::class),
                    300 // 5 minutes
                ))
                ->build();
        });

        // Bind default agent
        $this->app->singleton(Agent::class, function ($app) {
            return $app->make('agent.production');
        });
    }
}

// Usage in controller:
//
// class ChatController extends Controller
// {
//     public function __construct(
//         private Agent $agent  // Injects 'agent.production'
//     ) {}
//
//     // Or get a specific agent:
//     public function cached()
//     {
//         $agent = app('agent.cached');
//         return $agent->chat('Hello');
//     }
// }
