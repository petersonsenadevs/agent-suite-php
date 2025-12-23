<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Providers\OllamaProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller for Ollama-based AI interactions.
 *
 * Ollama allows running LLMs locally without requiring an API key.
 * This controller provides endpoints for chat, embeddings, and model management.
 */
class OllamaController extends Controller
{
    /**
     * The Ollama provider instance.
     */
    protected OllamaProvider $provider;

    /**
     * Create a new controller instance.
     */
    public function __construct()
    {
        $model = config('agent.providers.ollama.model', 'llama3.1');
        $baseUrl = config('agent.providers.ollama.base_url', 'http://localhost:11434');

        $this->provider = OllamaProvider::create($model, $baseUrl);
    }

    /**
     * Check if Ollama is available.
     *
     * GET /api/ollama/status
     */
    public function status(): JsonResponse
    {
        $available = $this->provider->isAvailable();

        return response()->json([
            'available' => $available,
            'message' => $available
                ? 'Ollama is running and ready'
                : 'Ollama is not available. Please start it with: ollama serve',
        ], $available ? 200 : 503);
    }

    /**
     * List available models.
     *
     * GET /api/ollama/models
     */
    public function models(): JsonResponse
    {
        if (!$this->provider->isAvailable()) {
            return response()->json([
                'error' => 'Ollama is not available',
            ], 503);
        }

        $models = $this->provider->listModels();

        return response()->json([
            'models' => $models,
            'count' => count($models),
        ]);
    }

    /**
     * Get information about a specific model.
     *
     * GET /api/ollama/models/{model}
     */
    public function showModel(string $model): JsonResponse
    {
        if (!$this->provider->isAvailable()) {
            return response()->json([
                'error' => 'Ollama is not available',
            ], 503);
        }

        try {
            $info = $this->provider->showModel($model);

            return response()->json($info);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Model not found: ' . $model,
                'message' => $e->getMessage(),
            ], 404);
        }
    }

    /**
     * Chat with Ollama.
     *
     * POST /api/ollama/chat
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
            'max_tokens' => 'nullable|integer|min:1|max:4000',
        ]);

        if (!$this->provider->isAvailable()) {
            return response()->json([
                'error' => 'Ollama is not available',
            ], 503);
        }

        $model = $request->input('model', config('agent.providers.ollama.model', 'llama3.1'));
        $baseUrl = config('agent.providers.ollama.base_url', 'http://localhost:11434');

        $builder = AgentBuilder::create()
            ->withOllama($model, $baseUrl)
            ->withTemperature($request->input('temperature', 0.7))
            ->withMaxTokens($request->input('max_tokens', 1000));

        if ($request->has('system_prompt')) {
            $builder->withSystemPrompt($request->input('system_prompt'));
        }

        $agent = $builder->build();

        $response = $agent->chat($request->input('message'));

        return response()->json([
            'content' => $response->getContent(),
            'model' => $response->getModel(),
            'usage' => $response->getUsage()?->toArray(),
            'finish_reason' => $response->getFinishReason(),
        ]);
    }

    /**
     * Generate embeddings.
     *
     * POST /api/ollama/embeddings
     *
     * @param Request $request
     *   - text: string (required) - Text to embed
     *   - model: string (optional) - Model to use for embeddings
     */
    public function embeddings(Request $request): JsonResponse
    {
        $request->validate([
            'text' => 'required|string|max:10000',
            'model' => 'nullable|string',
        ]);

        if (!$this->provider->isAvailable()) {
            return response()->json([
                'error' => 'Ollama is not available',
            ], 503);
        }

        $model = $request->input('model', 'nomic-embed-text');
        $embedding = $this->provider->embeddings($request->input('text'), $model);

        return response()->json([
            'embedding' => $embedding,
            'dimensions' => count($embedding),
            'model' => $model,
        ]);
    }

    /**
     * Pull (download) a model.
     *
     * POST /api/ollama/models/pull
     *
     * @param Request $request
     *   - model: string (required) - Model name to pull
     */
    public function pullModel(Request $request): JsonResponse
    {
        $request->validate([
            'model' => 'required|string',
        ]);

        if (!$this->provider->isAvailable()) {
            return response()->json([
                'error' => 'Ollama is not available',
            ], 503);
        }

        try {
            $result = $this->provider->pullModel($request->input('model'));

            return response()->json([
                'message' => 'Model pull initiated',
                'model' => $request->input('model'),
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Failed to pull model',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
