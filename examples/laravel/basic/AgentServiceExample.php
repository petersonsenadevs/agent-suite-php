<?php

declare(strict_types=1);

namespace App\Services;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;

/**
 * Agent Service Example
 *
 * Shows how to create a service class that manages agents.
 */
class AgentService
{
    private ?Agent $agent = null;

    public function __construct(
        private string $openAiKey,
        private string $googleKey
    ) {}

    /**
     * Get or create the default agent.
     */
    public function getAgent(): Agent
    {
        if ($this->agent === null) {
            $this->agent = AgentBuilder::create()
                ->withOpenAI($this->openAiKey, 'gpt-4o-mini')
                ->withSystemPrompt('You are a helpful assistant.')
                ->withMaxTokens(1000)
                ->build();
        }

        return $this->agent;
    }

    /**
     * Create a specialized agent.
     */
    public function createCodeAgent(): Agent
    {
        return AgentBuilder::create()
            ->withOpenAI($this->openAiKey, 'gpt-4o')
            ->withSystemPrompt(
                'You are an expert programmer. Provide clean, well-documented code. ' .
                'Always explain your solutions step by step.'
            )
            ->withTemperature(0.3)
            ->withMaxTokens(2000)
            ->build();
    }

    /**
     * Create an agent with Google Gemini.
     */
    public function createGoogleAgent(): Agent
    {
        return AgentBuilder::create()
            ->withGoogle($this->googleKey, 'gemini-1.5-flash')
            ->withSystemPrompt('You are a creative assistant.')
            ->build();
    }

    /**
     * Chat using the default agent.
     */
    public function chat(string $message): string
    {
        $response = $this->getAgent()->chat($message);

        return $response->getContent();
    }
}

// Register in AppServiceProvider.php:
//
// public function register(): void
// {
//     $this->app->singleton(AgentService::class, function ($app) {
//         return new AgentService(
//             config('services.openai.key'),
//             config('services.google.key')
//         );
//     });
// }
