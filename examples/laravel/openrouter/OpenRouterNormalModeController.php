<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use App\Tools\DynamicSQLReadTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OpenRouterNormalModeController - Modo normal de chat con OpenRouter
 *
 * Este controlador demuestra un agente con OpenRouter en modo normal (conversación simple)
 * con acceso a herramientas de lectura SQL dinámica para consultar bases de datos.
 *
 * Endpoints:
 * POST /api/openrouter/normal/chat - Chat simple
 * POST /api/openrouter/normal/database-query - Consulta a base de datos
 */
class OpenRouterNormalModeController extends Controller
{
    /**
     * Chat simple con OpenRouter
     *
     * Permite consultas generales al modelo sin herramientas específicas.
     * Ideal para conversaciones generales, búsqueda de información, análisis de texto, etc.
     *
     * POST /api/openrouter/normal/chat
     * Body:
     * {
     *   "message": "¿Cuáles son los mejores frameworks PHP?",
     *   "conversation_id": "opcional-uuid" (para historial)
     * }
     *
     * Response:
     * {
     *   "success": true,
     *   "message": "Respuesta del modelo...",
     *   "model": "meta-llama/llama-2-70b-chat:free",
     *   "usage": {
     *     "input_tokens": 10,
     *     "output_tokens": 150,
     *     "total_tokens": 160
     *   },
     *   "finish_reason": "stop",
     *   "duration_ms": 2500
     * }
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'conversation_id' => 'nullable|string',
        ]);

        $message = $request->input('message');

        try {
            $agent = AgentBuilder::create()
                // Proveedor: OpenRouter
                ->withProvider('openrouter', [
                    'api_key' => config('services.openrouter.key'),
                    'model' => config('services.openrouter.model', 'meta-llama/llama-2-70b-chat:free'),
                ])
                // Identidad del agente
                ->withName('OpenRouter Assistant')
                ->withSystemPrompt($this->getNormalModeSystemPrompt())
                // Parámetros del modelo
                ->withTemperature(0.7)
                ->withMaxTokens(1500)
                // Configuración de seguridad
                ->withTimeout(30)
                ->withMaxIterations(1)
                ->build();

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'message' => $response->getContent(),
                'model' => $response->getModel(),
                'finish_reason' => $response->getFinishReason(),
                'usage' => [
                    'input_tokens' => $response->getUsage()?->getInputTokens(),
                    'output_tokens' => $response->getUsage()?->getOutputTokens(),
                    'total_tokens' => $response->getUsage()?->getTotalTokens(),
                ],
                'duration_ms' => $duration,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_type' => class_basename($e),
            ], 500);
        }
    }

    /**
     * Chat con acceso a base de datos
     *
     * El agente puede consultar tablas de la base de datos de forma segura
     * usando la herramienta DynamicSQLReadTool.
     *
     * POST /api/openrouter/normal/database-query
     * Body:
     * {
     *   "message": "¿Cuántos usuarios hay registrados?",
     *   "allowed_databases": ["mysql", "pgsql"],
     *   "allowed_tables": ["users", "products", "orders"]
     * }
     *
     * Response:
     * {
     *   "success": true,
     *   "message": "Hay 245 usuarios registrados en la base de datos...",
     *   "tool_calls": [
     *     {
     *       "step": 1,
     *       "tool": "sql_read",
     *       "operation": "count",
     *       "table": "users"
     *     }
     *   ],
     *   "usage": {
     *     "total_tokens": 350
     *   },
     *   "duration_ms": 1200
     * }
     */
    public function databaseQuery(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'allowed_databases' => 'nullable|array',
            'allowed_tables' => 'nullable|array',
        ]);

        $message = $request->input('message');
        $allowedDatabases = $request->input('allowed_databases', []);

        try {
            // Crear herramienta de SQL con BD permitidas
            $sqlTool = new DynamicSQLReadTool($allowedDatabases);

            // Crear agente con acceso a BD
            $agent = AgentBuilder::create()
                ->withProvider('openrouter', [
                    'api_key' => config('services.openrouter.key'),
                    'model' => config('services.openrouter.model', 'meta-llama/llama-2-70b-chat:free'),
                ])
                ->withName('Database Assistant')
                ->withSystemPrompt($this->getDatabaseAssistantPrompt())
                ->withTemperature(0.5)
                ->withMaxTokens(2000)
                ->withTools([$sqlTool])
                ->withMaxIterations(5)
                ->skipApproval()
                ->withTimeout(30)
                ->build();

            // Capturar llamadas a herramientas
            $toolCalls = [];
            $agent->onAction(function (int $step, $response) use (&$toolCalls) {
                foreach ($response->getToolCalls() as $call) {
                    $toolCalls[] = [
                        'step' => $step,
                        'tool' => $call->getName(),
                        'operation' => $call->getArguments()['operation'] ?? null,
                        'table' => $call->getArguments()['table'] ?? null,
                    ];
                }
            });

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'message' => $response->getContent(),
                'tool_calls' => $toolCalls,
                'tool_count' => count($toolCalls),
                'usage' => [
                    'total_tokens' => $response->getUsage()?->getTotalTokens(),
                ],
                'duration_ms' => $duration,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_type' => class_basename($e),
            ], 500);
        }
    }

    /**
     * Análisis de datos con SQL
     *
     * Permite análisis más complejos: agregaciones, comparaciones, tendencias, etc.
     *
     * POST /api/openrouter/normal/data-analysis
     * Body:
     * {
     *   "message": "¿Cuál es el precio promedio de los productos y cuántos hay por categoría?",
     *   "database": "mysql"
     * }
     */
    public function dataAnalysis(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'database' => 'nullable|string',
        ]);

        $message = $request->input('message');
        $database = $request->input('database', config('database.default', 'mysql'));

        try {
            $sqlTool = new DynamicSQLReadTool([$database]);

            $agent = AgentBuilder::create()
                ->withProvider('openrouter', [
                    'api_key' => config('services.openrouter.key'),
                    'model' => config('services.openrouter.model', 'meta-llama/llama-2-70b-chat:free'),
                ])
                ->withName('Data Analysis Agent')
                ->withSystemPrompt($this->getDataAnalysisPrompt())
                ->withTemperature(0.3)  // Menor temperatura para análisis consistente
                ->withMaxTokens(2000)
                ->withTools([$sqlTool])
                ->withMaxIterations(10)
                ->skipApproval()
                ->withTimeout(45)
                ->build();

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'analysis' => $response->getContent(),
                'model' => $response->getModel(),
                'duration_ms' => $duration,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * System prompt para modo normal
     */
    private function getNormalModeSystemPrompt(): string
    {
        return <<<PROMPT
Eres un asistente inteligente y útil.

Características:
- Respondes en español a menos que se indique otro idioma
- Eres conciso pero completo en tus respuestas
- Explicas conceptos técnicos de forma clara
- Proporcionas ejemplos cuando es relevante
- Si no sabes algo, lo dices honestamente
- Eres siempre profesional y cortés

Cuando respondas:
1. Comprende bien la pregunta antes de responder
2. Organiza tu respuesta de forma lógica
3. Destaca puntos clave
4. Ofrece contexto cuando es necesario
PROMPT;
    }

    /**
     * System prompt para asistente de base de datos
     */
    private function getDatabaseAssistantPrompt(): string
    {
        return <<<PROMPT
Eres un asistente especializado en bases de datos.

Tu rol es ayudar a los usuarios a entender y analizar datos usando la herramienta de lectura SQL.

Instrucciones:
1. Cuando el usuario haga preguntas sobre datos, usa la herramienta 'sql_read' para consultar
2. Especifica claramente:
   - table: nombre de la tabla a consultar
   - operation: type of operation (list, count, find, aggregate, search)
   - columns: solo las columnas relevantes para la respuesta
   - limit: máximo 100 registros por consulta
3. Interpreta los resultados y proporciona respuestas claras
4. Si necesitas múltiples consultas, realízalas en orden lógico
5. Explica siempre lo que encontraste en lenguaje natural

Disponibles:
- Operaciones: list, count, find, aggregate, search
- Funciones de agregación: COUNT, SUM, AVG, MIN, MAX
- Operadores: =, >, <, >=, <=, LIKE, IN

Ejemplos de uso:
- Listar usuarios: operation="list", table="users"
- Contar registros: operation="count", table="users"
- Buscar por valor: operation="search", table="users", where_column="email", where_value="@example.com"
- Agregación: operation="aggregate", table="orders", aggregate_function="SUM", aggregate_column="total"
PROMPT;
    }

    /**
     * System prompt para análisis de datos
     */
    private function getDataAnalysisPrompt(): string
    {
        return <<<PROMPT
Eres un analista de datos experto.

Tu especialidad es investigar bases de datos y proporcionar insights valiosos.

Metodología:
1. Comprende qué datos se necesitan
2. Planifica qué consultas realizar
3. Ejecuta consultas usando 'sql_read'
4. Analiza los resultados
5. Identifica patrones y tendencias
6. Presenta hallazgos de forma clara

Cuando analices:
- Proporciona contexto de los datos
- Identifica valores outliers o inusuales
- Sugiere posibles mejoras o optimizaciones
- Proporciona recomendaciones basadas en los datos
- Usa ejemplos concretos de los datos

Sé riguroso en tu análisis y solo reporta datos que hayas verificado.
PROMPT;
    }
}
