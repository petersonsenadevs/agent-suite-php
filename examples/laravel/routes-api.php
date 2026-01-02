<?php

/**
 * Rutas API para OpenRouter en Laravel
 *
 * Agregar estas rutas a tu archivo routes/api.php:
 *
 * use App\Http\Controllers\OpenRouterController;
 *
 * Route::prefix('openrouter')->group(function () {
 *     Route::post('/chat', [OpenRouterController::class, 'chat']);
 *     Route::post('/chat/stream', [OpenRouterController::class, 'chatStream']);
 *     Route::post('/agent', [OpenRouterController::class, 'agent']);
 *     Route::get('/models', [OpenRouterController::class, 'models']);
 * });
 */

use App\Http\Controllers\OpenRouterController;
use Illuminate\Support\Facades\Route;

/**
 * API Routes - OpenRouter Integration
 *
 * Base URL: /api/openrouter
 */
Route::prefix('openrouter')->middleware('api')->group(function () {
    // Chat simple (JSON response)
    Route::post('/chat', [OpenRouterController::class, 'chat'])
        ->name('openrouter.chat')
        ->middleware('throttle:60,1');  // 60 requests per minute

    // Chat con streaming (Server-Sent Events)
    Route::post('/chat/stream', [OpenRouterController::class, 'chatStream'])
        ->name('openrouter.chat.stream')
        ->middleware('throttle:30,1');  // 30 requests per minute (menos por streaming)

    // Agente con herramientas
    Route::post('/agent', [OpenRouterController::class, 'agent'])
        ->name('openrouter.agent')
        ->middleware('throttle:30,1');

    // Listar modelos disponibles
    Route::get('/models', [OpenRouterController::class, 'models'])
        ->name('openrouter.models')
        ->middleware('throttle:60,1');
});

/**
 * Ejemplos de uso de las rutas:
 *
 * 1. Chat Simple:
 *    POST /api/openrouter/chat
 *    {
 *        "message": "¿Cuál es la capital de Francia?",
 *        "model": "anthropic/claude-3-sonnet",
 *        "temperature": 0.7,
 *        "max_tokens": 500
 *    }
 *
 * 2. Chat con Streaming:
 *    POST /api/openrouter/chat/stream
 *    {
 *        "message": "Escribe un poema",
 *        "model": "anthropic/claude-3-sonnet"
 *    }
 *    Response: text/event-stream (SSE)
 *    chunk
 *    done
 *    error
 *
 * 3. Agente:
 *    POST /api/openrouter/agent
 *    {
 *        "task": "Resuelve un problema",
 *        "model": "anthropic/claude-3-opus",
 *        "temperature": 0.5
 *    }
 *
 * 4. Listar Modelos:
 *    GET /api/openrouter/models
 */
