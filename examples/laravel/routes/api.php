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
