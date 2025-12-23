<?php

/**
 * Rutas API para AgentPHP en Laravel
 *
 * Añade estas rutas a tu routes/api.php
 */

use App\Http\Controllers\AgentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Agent API Routes
|--------------------------------------------------------------------------
|
| Rutas para interactuar con el agente de IA.
|
*/

Route::prefix('agent')->group(function () {

    // Chat simple
    // POST /api/agent/chat
    // Body: { "message": "Hola" }
    Route::post('/chat', [AgentController::class, 'chat'])
        ->name('agent.chat');

    // Chat con streaming (SSE)
    // GET /api/agent/stream?message=Hola
    Route::get('/stream', [AgentController::class, 'chatStream'])
        ->name('agent.stream');

    // Chat con herramientas
    // POST /api/agent/tools
    // Body: { "message": "Calcula 25*4" }
    Route::post('/tools', [AgentController::class, 'chatWithTools'])
        ->name('agent.tools');

    // Chat con modo ReAct
    // POST /api/agent/react
    // Body: { "message": "Investiga sobre PHP" }
    Route::post('/react', [AgentController::class, 'chatReact'])
        ->name('agent.react');

    // Chat con gestión de tareas
    // POST /api/agent/tasks
    // Body: { "message": "Crea un proyecto..." }
    Route::post('/tasks', [AgentController::class, 'chatWithTasks'])
        ->name('agent.tasks');

    // Obtener historial
    // GET /api/agent/history
    Route::get('/history', [AgentController::class, 'getHistory'])
        ->name('agent.history');
});

/*
|--------------------------------------------------------------------------
| Ejemplo de uso con middleware de autenticación
|--------------------------------------------------------------------------
*/

// Route::middleware(['auth:sanctum'])->prefix('agent')->group(function () {
//     Route::post('/chat', [AgentController::class, 'chat']);
//     Route::get('/stream', [AgentController::class, 'chatStream']);
// });

/*
|--------------------------------------------------------------------------
| Ollama API Routes (Local LLM)
|--------------------------------------------------------------------------
|
| Rutas para interactuar con Ollama (modelos locales).
| No requiere API key - Ollama debe estar corriendo localmente.
|
*/

use App\Http\Controllers\OllamaController;

Route::prefix('ollama')->group(function () {

    // Estado de Ollama
    // GET /api/ollama/status
    Route::get('/status', [OllamaController::class, 'status'])
        ->name('ollama.status');

    // Listar modelos
    // GET /api/ollama/models
    Route::get('/models', [OllamaController::class, 'models'])
        ->name('ollama.models');

    // Info de modelo
    // GET /api/ollama/models/{model}
    Route::get('/models/{model}', [OllamaController::class, 'showModel'])
        ->name('ollama.models.show');

    // Chat con Ollama
    // POST /api/ollama/chat
    // Body: { "message": "Hola", "model": "llama3.1" }
    Route::post('/chat', [OllamaController::class, 'chat'])
        ->name('ollama.chat');

    // Generar embeddings
    // POST /api/ollama/embeddings
    // Body: { "text": "Texto a embeder", "model": "nomic-embed-text" }
    Route::post('/embeddings', [OllamaController::class, 'embeddings'])
        ->name('ollama.embeddings');

    // Descargar modelo
    // POST /api/ollama/models/pull
    // Body: { "model": "llama3.1" }
    Route::post('/models/pull', [OllamaController::class, 'pullModel'])
        ->name('ollama.models.pull');
});

/*
|--------------------------------------------------------------------------
| Groq API Routes (Ultra-fast LLM)
|--------------------------------------------------------------------------
|
| Rutas para interactuar con Groq (inferencia ultra-rápida).
| Requiere API key de https://console.groq.com/
|
*/

use App\Http\Controllers\GroqController;

Route::prefix('groq')->group(function () {

    // Listar modelos disponibles
    // GET /api/groq/models
    Route::get('/models', [GroqController::class, 'models'])
        ->name('groq.models');

    // Chat con Groq
    // POST /api/groq/chat
    // Body: { "message": "Hola", "model": "llama-3.1-70b-versatile" }
    Route::post('/chat', [GroqController::class, 'chat'])
        ->name('groq.chat');

    // Chat con streaming (SSE)
    // GET /api/groq/stream?message=Hola&model=llama-3.1-8b-instant
    Route::get('/stream', [GroqController::class, 'stream'])
        ->name('groq.stream');

    // Benchmark de modelos
    // POST /api/groq/benchmark
    // Body: { "message": "Test", "models": ["llama-3.1-8b-instant", "llama-3.1-70b-versatile"] }
    Route::post('/benchmark', [GroqController::class, 'benchmark'])
        ->name('groq.benchmark');
});
