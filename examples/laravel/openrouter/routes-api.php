<?php

/**
 * Rutas para ejemplos de OpenRouter con AgentPHP
 *
 * Agregar estas rutas a routes/api.php:
 *
 *   // OpenRouter Normal Mode
 *   Route::prefix('openrouter/normal')->group(function () {
 *       Route::post('/chat', [OpenRouterNormalModeController::class, 'chat']);
 *       Route::post('/database-query', [OpenRouterNormalModeController::class, 'databaseQuery']);
 *       Route::post('/data-analysis', [OpenRouterNormalModeController::class, 'dataAnalysis']);
 *   });
 *
 *   // OpenRouter ReAct Mode
 *   Route::prefix('openrouter/react')->group(function () {
 *       Route::post('/database-query', [OpenRouterReActModeController::class, 'databaseQuery']);
 *       Route::post('/analysis', [OpenRouterReActModeController::class, 'analysis']);
 *       Route::post('/reasoning', [OpenRouterReActModeController::class, 'reasoning']);
 *   });
 */

use App\Http\Controllers\OpenRouterNormalModeController;
use App\Http\Controllers\OpenRouterReActModeController;
use Illuminate\Support\Facades\Route;

// ============================================================================
// Modo Normal - OpenRouter
// ============================================================================

Route::prefix('openrouter/normal')->group(function () {
    /**
     * Chat simple
     * POST /api/openrouter/normal/chat
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/normal/chat \
     *   -H "Content-Type: application/json" \
     *   -d '{"message": "¿Cuáles son los mejores frameworks PHP?"}'
     */
    Route::post('/chat', [OpenRouterNormalModeController::class, 'chat']);

    /**
     * Consulta a base de datos
     * POST /api/openrouter/normal/database-query
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/normal/database-query \
     *   -H "Content-Type: application/json" \
     *   -d '{
     *     "message": "¿Cuántos usuarios hay registrados?",
     *     "allowed_databases": ["mysql"]
     *   }'
     */
    Route::post('/database-query', [OpenRouterNormalModeController::class, 'databaseQuery']);

    /**
     * Análisis de datos
     * POST /api/openrouter/normal/data-analysis
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/normal/data-analysis \
     *   -H "Content-Type: application/json" \
     *   -d '{
     *     "message": "¿Cuál es el precio promedio de los productos?",
     *     "database": "mysql"
     *   }'
     */
    Route::post('/data-analysis', [OpenRouterNormalModeController::class, 'dataAnalysis']);
});

// ============================================================================
// Modo ReAct - OpenRouter
// ============================================================================

Route::prefix('openrouter/react')->group(function () {
    /**
     * Consulta a BD con razonamiento
     * POST /api/openrouter/react/database-query
     *
     * El agente razona antes de actuar y muestra todos los pasos.
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/react/database-query \
     *   -H "Content-Type: application/json" \
     *   -d '{
     *     "message": "¿Cuáles son los top 5 productos más vendidos?",
     *     "database": "mysql",
     *     "verbose": true
     *   }'
     */
    Route::post('/database-query', [OpenRouterReActModeController::class, 'databaseQuery']);

    /**
     * Análisis complejo
     * POST /api/openrouter/react/analysis
     *
     * Para preguntas que requieren múltiples pasos de investigación.
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/react/analysis \
     *   -H "Content-Type: application/json" \
     *   -d '{
     *     "message": "Analiza las ventas del último trimestre comparadas con el anterior",
     *     "database": "mysql"
     *   }'
     */
    Route::post('/analysis', [OpenRouterReActModeController::class, 'analysis']);

    /**
     * Ver proceso completo de razonamiento
     * POST /api/openrouter/react/reasoning
     *
     * Endpoint útil para debugging y entender cómo el agente toma decisiones.
     * Muestra cada pensamiento, acción y observación.
     *
     * Ejemplo:
     * curl -X POST http://localhost:8000/api/openrouter/react/reasoning \
     *   -H "Content-Type: application/json" \
     *   -d '{
     *     "message": "¿Cuál es el cliente que más ha gastado?",
     *     "database": "mysql",
     *     "show_details": true
     *   }'
     */
    Route::post('/reasoning', [OpenRouterReActModeController::class, 'reasoning']);
});
