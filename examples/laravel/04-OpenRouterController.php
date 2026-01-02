<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\Agent;
use AgentPHP\Core\Message;
use AgentPHP\Providers\ProviderFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\StreamedResponse;
use Symfony\Component\HttpFoundation\StreamedResponse as SymfonyStreamedResponse;

/**
 * Controlador de OpenRouter para Laravel
 *
 * Este controlador demuestra cómo integrar OpenRouter en una aplicación Laravel
 * con soporte para:
 * - Chat simple (JSON)
 * - Streaming (SSE)
 * - Agentes con herramientas
 *
 * Rutas recomendadas:
 * POST /api/chat           - Chat simple
 * POST /api/chat/stream    - Chat con streaming
 * POST /api/agent          - Agente con herramientas
 * POST /api/agent/stream   - Agente con streaming
 */
class OpenRouterController extends Controller
{
    /**
     * Chat simple con OpenRouter
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function chat(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:5000',
            'model' => 'sometimes|string|default:anthropic/claude-3-sonnet',
            'system_prompt' => 'sometimes|string|max:5000',
            'temperature' => 'sometimes|numeric|min:0|max:2',
            'max_tokens' => 'sometimes|integer|min:10|max:8000',
        ]);

        try {
            $apiKey = config('services.openrouter.key');

            if (!$apiKey) {
                return response()->json([
                    'error' => 'OpenRouter API key no configurada',
                ], 500);
            }

            // Crear proveedor
            $provider = ProviderFactory::openrouter(
                $apiKey,
                $validated['model'] ?? 'anthropic/claude-3-sonnet'
            );

            // Construir mensajes
            $messages = [];

            if ($validated['system_prompt'] ?? null) {
                $messages[] = Message::system($validated['system_prompt']);
            }

            $messages[] = Message::user($validated['message']);

            // Opciones
            $options = [];
            if (isset($validated['temperature'])) {
                $options['temperature'] = $validated['temperature'];
            }
            if (isset($validated['max_tokens'])) {
                $options['max_tokens'] = $validated['max_tokens'];
            }

            // Realizar chat
            $response = $provider->chat($messages, $options);

            return response()->json([
                'content' => $response->getContent(),
                'model' => $response->getModel(),
                'finish_reason' => $response->getFinishReason(),
                'usage' => $response->getUsage() ? [
                    'prompt_tokens' => $response->getUsage()->getPromptTokens(),
                    'completion_tokens' => $response->getUsage()->getCompletionTokens(),
                    'total_tokens' => $response->getUsage()->getTotalTokens(),
                ] : null,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Chat con streaming (SSE)
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function chatStream(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:5000',
            'model' => 'sometimes|string|default:anthropic/claude-3-sonnet',
            'system_prompt' => 'sometimes|string|max:5000',
            'temperature' => 'sometimes|numeric|min:0|max:2',
            'max_tokens' => 'sometimes|integer|min:10|max:8000',
        ]);

        return new StreamedResponse(function () use ($validated) {
            try {
                $apiKey = config('services.openrouter.key');

                if (!$apiKey) {
                    echo "event: error\n";
                    echo "data: " . json_encode(['error' => 'API key no configurada']) . "\n\n";
                    return;
                }

                // Crear proveedor
                $provider = ProviderFactory::openrouter(
                    $apiKey,
                    $validated['model'] ?? 'anthropic/claude-3-sonnet'
                );

                // Construir mensajes
                $messages = [];

                if ($validated['system_prompt'] ?? null) {
                    $messages[] = Message::system($validated['system_prompt']);
                }

                $messages[] = Message::user($validated['message']);

                // Opciones
                $options = [];
                if (isset($validated['temperature'])) {
                    $options['temperature'] = $validated['temperature'];
                }
                if (isset($validated['max_tokens'])) {
                    $options['max_tokens'] = $validated['max_tokens'];
                }

                // Stream
                $stream = $provider->chatStream($messages, $options);

                foreach ($stream as $chunk) {
                    echo "event: chunk\n";
                    echo "data: " . json_encode([
                        'content' => $chunk->getContent(),
                        'tokens' => $chunk->getUsage()?->getTotalTokens(),
                    ]) . "\n\n";
                    flush();
                }

                echo "event: done\n";
                echo "data: " . json_encode(['status' => 'completed']) . "\n\n";

            } catch (\Exception $e) {
                echo "event: error\n";
                echo "data: " . json_encode(['error' => $e->getMessage()]) . "\n\n";
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Agente con herramientas
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function agent(Request $request)
    {
        $validated = $request->validate([
            'task' => 'required|string|max:5000',
            'model' => 'sometimes|string|default:anthropic/claude-3-opus',
            'tools' => 'sometimes|array',
            'temperature' => 'sometimes|numeric|min:0|max:2',
        ]);

        try {
            $apiKey = config('services.openrouter.key');

            if (!$apiKey) {
                return response()->json([
                    'error' => 'OpenRouter API key no configurada',
                ], 500);
            }

            // Crear proveedor
            $provider = ProviderFactory::openrouter(
                $apiKey,
                $validated['model'] ?? 'anthropic/claude-3-opus'
            );

            // Crear agente (sin herramientas por ahora para simplificar)
            $agent = new Agent(
                provider: $provider,
                tools: [],
            );

            // Ejecutar tarea
            $messages = [
                Message::system('Eres un asistente inteligente y útil.'),
                Message::user($validated['task']),
            ];

            $options = [];
            if (isset($validated['temperature'])) {
                $options['temperature'] = $validated['temperature'];
            }

            $response = $provider->chat($messages, $options);

            return response()->json([
                'content' => $response->getContent(),
                'model' => $response->getModel(),
                'finish_reason' => $response->getFinishReason(),
                'has_tool_calls' => $response->hasToolCalls(),
                'usage' => $response->getUsage() ? [
                    'prompt_tokens' => $response->getUsage()->getPromptTokens(),
                    'completion_tokens' => $response->getUsage()->getCompletionTokens(),
                    'total_tokens' => $response->getUsage()->getTotalTokens(),
                ] : null,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Listar modelos disponibles en OpenRouter
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function models()
    {
        $models = [
            'openai' => [
                ['id' => 'openai/gpt-4-turbo', 'name' => 'GPT-4 Turbo', 'fastest' => false],
                ['id' => 'openai/gpt-4', 'name' => 'GPT-4', 'fastest' => false],
                ['id' => 'openai/gpt-3.5-turbo', 'name' => 'GPT-3.5 Turbo', 'fastest' => true],
            ],
            'anthropic' => [
                ['id' => 'anthropic/claude-3-opus', 'name' => 'Claude 3 Opus', 'fastest' => false],
                ['id' => 'anthropic/claude-3-sonnet', 'name' => 'Claude 3 Sonnet', 'fastest' => true],
                ['id' => 'anthropic/claude-3-haiku', 'name' => 'Claude 3 Haiku', 'fastest' => true],
            ],
            'google' => [
                ['id' => 'google/gemini-pro', 'name' => 'Gemini Pro', 'fastest' => true],
            ],
            'meta' => [
                ['id' => 'meta-llama/llama-3-70b-instruct', 'name' => 'Llama 3 70B', 'fastest' => false],
                ['id' => 'meta-llama/llama-3-8b-instruct', 'name' => 'Llama 3 8B', 'fastest' => true],
            ],
            'xiaomi' => [
                ['id' => 'xiaomi/qwen-vl-plus', 'name' => 'Qwen VL Plus', 'fastest' => true, 'multimodal' => true],
                ['id' => 'xiaomi/qwen-1.5-72b', 'name' => 'Qwen 1.5 72B', 'fastest' => false],
            ],
        ];

        return response()->json([
            'models' => $models,
            'total' => 12,
        ]);
    }
}
