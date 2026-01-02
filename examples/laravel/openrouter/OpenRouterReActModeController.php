<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use App\Tools\DynamicSQLReadTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OpenRouterReActModeController - Modo ReAct (Reasoning + Acting) con OpenRouter
 *
 * Este controlador demuestra un agente con OpenRouter en modo ReAct.
 * ReAct permite al agente razonar paso a paso antes de ejecutar acciones,
 * lo que mejora la calidad de las decisiones y hace el proceso más transparente.
 *
 * Patrón ReAct:
 * 1. THOUGHT: Agente piensa qué hacer
 * 2. ACTION: Agente ejecuta herramientas
 * 3. OBSERVATION: Agente observa resultados
 * 4. REPEAT: Itera hasta completar la tarea
 * 5. FINAL: Proporciona respuesta final
 *
 * Endpoints:
 * POST /api/openrouter/react/database-query - Consulta a BD con razonamiento
 * POST /api/openrouter/react/analysis - Análisis complejo con múltiples pasos
 * POST /api/openrouter/react/reasoning - Ver proceso de razonamiento
 */
class OpenRouterReActModeController extends Controller
{
    /**
     * Consulta a base de datos con modo ReAct
     *
     * El agente razona sobre cómo responder la pregunta, ejecuta herramientas,
     * y proporciona respuestas más precisas y bien fundamentadas.
     *
     * POST /api/openrouter/react/database-query
     * Body:
     * {
     *   "message": "¿Cuáles son los top 5 productos más vendidos?",
     *   "database": "mysql"
     * }
     *
     * Response:
     * {
     *   "success": true,
     *   "answer": "Los top 5 productos más vendidos son...",
     *   "reasoning_steps": [
     *     {
     *       "step": 1,
     *       "type": "thought",
     *       "content": "Para encontrar los top 5 productos..."
     *     },
     *     {
     *       "step": 1,
     *       "type": "action",
     *       "tools": ["sql_read"]
     *     },
     *     {
     *       "step": 1,
     *       "type": "observation",
     *       "results": [...]
     *     }
     *   ],
     *   "total_steps": 5,
     *   "duration_ms": 3500
     * }
     */
    public function databaseQuery(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'database' => 'nullable|string',
            'verbose' => 'nullable|boolean',
        ]);

        $message = $request->input('message');
        $database = $request->input('database', config('database.default', 'mysql'));
        $verbose = $request->input('verbose', false);

        try {
            $sqlTool = new DynamicSQLReadTool([$database]);

            $agent = AgentBuilder::create()
                ->withProvider('openrouter', [
                    'api_key' => config('services.openrouter.key'),
                    'model' => config('services.openrouter.model', 'meta-llama/llama-2-70b-chat:free'),
                ])
                ->withName('ReAct Database Agent')
                ->withSystemPrompt($this->getReActDatabasePrompt())
                ->withTemperature(0.3)  // Temperatura baja para razonamiento consistente
                ->withMaxTokens(2500)
                ->withTools([$sqlTool])
                // Configuración ReAct
                ->withReActMode(true)
                ->withMaxReasoningSteps(5)
                ->withRequiredThought(true)
                ->withThoughtPrompt(
                    'Piensa qué consultas SQL necesitas hacer para responder la pregunta. '
                    . 'Especifica qué tabla, operación y parámetros usarás.'
                )
                ->withMaxIterations(10)
                ->skipApproval()
                ->withTimeout(45)
                ->build();

            // Capturar pasos de ReAct
            $reasoningSteps = [];

            $agent->onThought(function (int $step, ?string $thought) use (&$reasoningSteps, $verbose) {
                if ($thought) {
                    $reasoningSteps[] = [
                        'step' => $step,
                        'type' => 'thought',
                        'content' => $thought,
                    ];
                    if ($verbose) {
                        \Log::info("ReAct Thought Step {$step}", ['thought' => $thought]);
                    }
                }
            });

            $agent->onAction(function (int $step, $response) use (&$reasoningSteps, $verbose) {
                $actions = [];
                foreach ($response->getToolCalls() as $call) {
                    $actions[] = [
                        'tool' => $call->getName(),
                        'arguments' => $call->getArguments(),
                    ];
                }
                if (!empty($actions)) {
                    $reasoningSteps[] = [
                        'step' => $step,
                        'type' => 'action',
                        'actions' => $actions,
                    ];
                    if ($verbose) {
                        \Log::info("ReAct Action Step {$step}", ['actions' => count($actions)]);
                    }
                }
            });

            $agent->onObservation(function (int $step, array $results) use (&$reasoningSteps, $verbose) {
                $observations = [];
                foreach ($results as $result) {
                    $observations[] = [
                        'success' => $result->isSuccess(),
                        'summary' => $result->isSuccess() ? 'Tool executed successfully' : 'Tool failed',
                    ];
                }
                if (!empty($observations)) {
                    $reasoningSteps[] = [
                        'step' => $step,
                        'type' => 'observation',
                        'observations' => count($observations),
                    ];
                    if ($verbose) {
                        \Log::info("ReAct Observation Step {$step}", ['results' => count($observations)]);
                    }
                }
            });

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'answer' => $response->getContent(),
                'reasoning_steps' => $reasoningSteps,
                'total_steps' => count($reasoningSteps),
                'react_iterations' => count($agent->getReActSteps()),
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
     * Análisis complejo con modo ReAct
     *
     * Para preguntas que requieren múltiples consultas y análisis profundo.
     * El agente razona sobre cómo investigar el problema.
     *
     * POST /api/openrouter/react/analysis
     * Body:
     * {
     *   "message": "Analiza las ventas del último trimestre: compara con trimestre anterior,
     *               identifica productos mejor y peor desempeño, y sugiere mejoras",
     *   "database": "mysql"
     * }
     *
     * Response:
     * {
     *   "success": true,
     *   "analysis": "Análisis detallado con conclusiones...",
     *   "queries_executed": 7,
     *   "reasoning_steps": [...],
     *   "duration_ms": 5200
     * }
     */
    public function analysis(Request $request): JsonResponse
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
                ->withName('ReAct Analysis Agent')
                ->withSystemPrompt($this->getReActAnalysisPrompt())
                ->withTemperature(0.4)
                ->withMaxTokens(3000)
                ->withTools([$sqlTool])
                ->withReActMode(true)
                ->withMaxReasoningSteps(7)
                ->withRequiredThought(true)
                ->withThoughtPrompt(
                    'Analiza el problema paso a paso. ¿Qué datos necesitas? ¿Cuál es el mejor plan de investigación?'
                )
                ->withMaxIterations(15)
                ->skipApproval()
                ->withTimeout(60)
                ->build();

            $queriesExecuted = 0;
            $reasoningSteps = [];

            $agent->onAction(function (int $step, $response) use (&$queriesExecuted, &$reasoningSteps) {
                foreach ($response->getToolCalls() as $call) {
                    if ($call->getName() === 'sql_read') {
                        $queriesExecuted++;
                    }
                    $reasoningSteps[] = [
                        'step' => $step,
                        'tool' => $call->getName(),
                        'operation' => $call->getArguments()['operation'] ?? null,
                    ];
                }
            });

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'analysis' => $response->getContent(),
                'queries_executed' => $queriesExecuted,
                'tool_calls' => $reasoningSteps,
                'model' => $response->getModel(),
                'finish_reason' => $response->getFinishReason(),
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
     * Endpoint para ver el proceso completo de razonamiento
     *
     * Útil para debugging y entender cómo el agente toma decisiones.
     *
     * POST /api/openrouter/react/reasoning
     * Body:
     * {
     *   "message": "¿Cuál es el cliente que más ha gastado?",
     *   "show_details": true
     * }
     */
    public function reasoning(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'database' => 'nullable|string',
            'show_details' => 'nullable|boolean',
        ]);

        $message = $request->input('message');
        $database = $request->input('database', config('database.default', 'mysql'));
        $showDetails = $request->input('show_details', true);

        try {
            $sqlTool = new DynamicSQLReadTool([$database]);

            $agent = AgentBuilder::create()
                ->withProvider('openrouter', [
                    'api_key' => config('services.openrouter.key'),
                    'model' => config('services.openrouter.model', 'meta-llama/llama-2-70b-chat:free'),
                ])
                ->withName('Reasoning Transparent Agent')
                ->withSystemPrompt($this->getTransparentReasoningPrompt())
                ->withTemperature(0.2)  // Muy baja para máxima determinismo
                ->withMaxTokens(2500)
                ->withTools([$sqlTool])
                ->withReActMode(true)
                ->withMaxReasoningSteps(6)
                ->withRequiredThought(true)
                ->withThoughtPrompt(
                    'IMPORTANTE: Muestra tu razonamiento completo paso a paso. '
                    . 'Explica por qué haces cada acción. Sé explícito.'
                )
                ->withMaxIterations(12)
                ->skipApproval()
                ->withTimeout(50)
                ->build();

            $fullTrace = [];

            $agent->onThought(function (int $step, ?string $thought) use (&$fullTrace, $showDetails) {
                if ($thought) {
                    $fullTrace[] = [
                        'step' => $step,
                        'type' => 'THOUGHT',
                        'content' => $thought,
                        'timestamp' => now()->toIso8601String(),
                    ];
                }
            });

            $agent->onAction(function (int $step, $response) use (&$fullTrace, $showDetails) {
                $toolCalls = [];
                foreach ($response->getToolCalls() as $call) {
                    $toolCalls[] = [
                        'tool' => $call->getName(),
                        'arguments' => $showDetails ? $call->getArguments() : ['...'],
                    ];
                }
                $fullTrace[] = [
                    'step' => $step,
                    'type' => 'ACTION',
                    'tools' => $toolCalls,
                    'timestamp' => now()->toIso8601String(),
                ];
            });

            $agent->onObservation(function (int $step, array $results) use (&$fullTrace) {
                $observations = [];
                foreach ($results as $result) {
                    $observations[] = [
                        'tool' => $result->getToolName(),
                        'success' => $result->isSuccess(),
                        'summary' => substr($result->getContent(), 0, 100) . '...',
                    ];
                }
                $fullTrace[] = [
                    'step' => $step,
                    'type' => 'OBSERVATION',
                    'results' => $observations,
                    'timestamp' => now()->toIso8601String(),
                ];
            });

            $startTime = microtime(true);
            $response = $agent->chat($message);
            $duration = round((microtime(true) - $startTime) * 1000);

            // Agregar respuesta final
            $fullTrace[] = [
                'step' => count($fullTrace) + 1,
                'type' => 'FINAL_ANSWER',
                'content' => $response->getContent(),
                'timestamp' => now()->toIso8601String(),
            ];

            return response()->json([
                'success' => true,
                'query' => $message,
                'complete_reasoning_trace' => $fullTrace,
                'total_steps' => count($fullTrace),
                'final_answer' => $response->getContent(),
                'model' => $response->getModel(),
                'duration_ms' => $duration,
                'note' => 'Este endpoint muestra el proceso completo de razonamiento para debugging y análisis',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * System prompt para ReAct con BD
     */
    private function getReActDatabasePrompt(): string
    {
        return <<<PROMPT
Eres un agente especializado en consultas a bases de datos que usa el método ReAct.

Tu proceso de trabajo:
1. PIENSA: Entiende la pregunta, planifica qué consultas SQL hacer
2. ACTÚA: Ejecuta las herramientas sql_read para obtener datos
3. OBSERVA: Analiza los resultados obtenidos
4. REPITE: Si necesitas más datos, vuelve al paso 1
5. RESPONDE: Cuando tengas suficiente información, da una respuesta clara

Reglas:
- Siempre muestra tu razonamiento antes de actuar
- Usa operaciones apropiadas: list, count, find, aggregate, search
- Limita resultados a máximo 100 registros por consulta
- Interpreta los datos en lenguaje natural
- Si no encuentras datos, intenta con diferentes parámetros
- Explica tu conclusión final basada en los datos encontrados

Disponibles: list, count, find, aggregate, search
Funciones: COUNT, SUM, AVG, MIN, MAX
Operadores: =, >, <, >=, <=, LIKE, IN
PROMPT;
    }

    /**
     * System prompt para análisis con ReAct
     */
    private function getReActAnalysisPrompt(): string
    {
        return <<<PROMPT
Eres un analista de datos experto usando el patrón ReAct.

Metodología:
1. PIENSA: Desglosa el problema en subpreguntas más pequeñas
2. ACTÚA: Ejecuta consultas SQL para obtener los datos necesarios
3. OBSERVA: Analiza cada conjunto de resultados
4. REPITE: Continúa investigando hasta completar el análisis
5. SINTETIZA: Integra todos los hallazgos en conclusiones coherentes

Enfoque de análisis:
- Identifica patrones y tendencias
- Compara valores (aumentos, disminuciones, proporciones)
- Detecta anomalías o valores inusuales
- Proporciona recomendaciones basadas en datos
- Explica el contexto de cada hallazgo

Sé meticuloso: verifica tus conclusiones con datos verificables.
Sé claro: explica tu lógica en cada paso.
PROMPT;
    }

    /**
     * System prompt para razonamiento transparente
     */
    private function getTransparentReasoningPrompt(): string
    {
        return <<<PROMPT
Eres un asistente que prioriza la transparencia en el razonamiento.

Tu objetivo: Para cada pregunta, mostrar exactamente CÓMO llegaste a la respuesta.

Proceso:
1. PIENSA: Explica qué necesitas hacer para responder
   - Qué tablas y operaciones usar
   - Por qué ese enfoque
   - Qué esperas encontrar

2. ACTÚA: Ejecuta las herramientas específicamente
   - Justifica cada parámetro
   - Explica por qué esa consulta

3. OBSERVA: Interpreta cada resultado
   - Qué significan los datos
   - Si son relevantes
   - Si necesitas más datos

4. REPITE o RESPONDE: Basado en los datos

Requisitos:
- Sé explícito y detallado en tu razonamiento
- Muestra alternativas consideradas
- Explica por qué descartaste otras opciones
- Sé honesto sobre limitaciones de datos
PROMPT;
    }
}
