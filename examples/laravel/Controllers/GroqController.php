<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\GroqProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller for Groq-based AI interactions.
 *
 * Groq provides ultra-fast inference for open-source models.
 * Supports Llama 3.1, Mixtral, Gemma, and other models.
 */
class GroqController extends Controller
{
    /**
     * Get available Groq models.
     *
     * GET /api/groq/models
     */
    public function models(): JsonResponse
    {
        $apiKey = config('agent.providers.groq.api_key');

        if (empty($apiKey)) {
            return response()->json([
                'error' => 'GROQ_API_KEY not configured',
            ], 500);
        }

        try {
            $provider = GroqProvider::create($apiKey);
            $models = $provider->listModels();

            return response()->json([
                'models' => $models,
                'recommended' => GroqProvider::getRecommendedModels(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Failed to fetch models',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Chat with Groq.
     *
     * POST /api/groq/chat
     *
     * @param Request $request
     *   - message: string (required) - The user message
     *   - model: string (optional) - Model to use
     *   - system_prompt: string (optional) - System prompt
     *   - temperature: float (optional) - Temperature (0-2)
     *   - max_tokens: int (optional) - Max tokens
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:10000',
            'model' => 'nullable|string',
            'system_prompt' => 'nullable|string|max:5000',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:1|max:32000',
        ]);

        $apiKey = config('agent.providers.groq.api_key');

        if (empty($apiKey)) {
            return response()->json([
                'error' => 'GROQ_API_KEY not configured',
            ], 500);
        }

        $model = $request->input('model', config('agent.providers.groq.model', 'llama-3.1-70b-versatile'));

        $builder = AgentBuilder::create()
            ->withGroq($apiKey, $model)
            ->withTemperature($request->input('temperature', 0.7))
            ->withMaxTokens($request->input('max_tokens', 1000));

        if ($request->has('system_prompt')) {
            $builder->withSystemPrompt($request->input('system_prompt'));
        }

        $agent = $builder->build();

        $start = microtime(true);
        $response = $agent->chat($request->input('message'));
        $elapsed = (microtime(true) - $start) * 1000;

        return response()->json([
            'content' => $response->getContent(),
            'model' => $response->getModel(),
            'usage' => $response->getUsage()?->toArray(),
            'finish_reason' => $response->getFinishReason(),
            'response_time_ms' => round($elapsed, 2),
        ]);
    }

    /**
     * Stream chat with Groq.
     *
     * GET /api/groq/stream?message=...
     *
     * Returns Server-Sent Events (SSE) stream.
     */
    public function stream(Request $request): StreamedResponse
    {
        $request->validate([
            'message' => 'required|string|max:10000',
            'model' => 'nullable|string',
            'system_prompt' => 'nullable|string|max:5000',
        ]);

        $apiKey = config('agent.providers.groq.api_key');
        $model = $request->input('model', config('agent.providers.groq.model', 'llama-3.1-8b-instant'));
        $message = $request->input('message');
        $systemPrompt = $request->input('system_prompt');

        return response()->stream(function () use ($apiKey, $model, $message, $systemPrompt) {
            $builder = AgentBuilder::create()
                ->withGroq($apiKey, $model)
                ->withStreaming(true)
                ->withMaxTokens(1000);

            if ($systemPrompt) {
                $builder->withSystemPrompt($systemPrompt);
            }

            $agent = $builder->build();
            $stream = $agent->chatStream($message);

            foreach ($stream as $chunk) {
                $content = $chunk->getContent();
                if (!empty($content)) {
                    echo "data: " . json_encode(['content' => $content]) . "\n\n";
                    ob_flush();
                    flush();
                }
            }

            echo "data: [DONE]\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Compare response times across models.
     *
     * POST /api/groq/benchmark
     *
     * @param Request $request
     *   - message: string (required) - Test message
     *   - models: array (optional) - Models to benchmark
     */
    public function benchmark(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:1000',
            'models' => 'nullable|array',
        ]);

        $apiKey = config('agent.providers.groq.api_key');

        if (empty($apiKey)) {
            return response()->json([
                'error' => 'GROQ_API_KEY not configured',
            ], 500);
        }

        $message = $request->input('message');
        $models = $request->input('models', [
            'llama-3.1-8b-instant',
            'llama-3.1-70b-versatile',
            'mixtral-8x7b-32768',
        ]);

        $results = [];

        foreach ($models as $model) {
            try {
                $agent = AgentBuilder::create()
                    ->withGroq($apiKey, $model)
                    ->withMaxTokens(100)
                    ->build();

                $start = microtime(true);
                $response = $agent->chat($message);
                $elapsed = (microtime(true) - $start) * 1000;

                $results[] = [
                    'model' => $model,
                    'response_time_ms' => round($elapsed, 2),
                    'tokens' => $response->getUsage()?->getTotalTokens(),
                    'content_preview' => substr($response->getContent(), 0, 100) . '...',
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ];
            }
        }

        // Sort by response time
        usort($results, fn($a, $b) => ($a['response_time_ms'] ?? PHP_INT_MAX) <=> ($b['response_time_ms'] ?? PHP_INT_MAX));

        return response()->json([
            'message' => $message,
            'results' => $results,
        ]);
    }
}
