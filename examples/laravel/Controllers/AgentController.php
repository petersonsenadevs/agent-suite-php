<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\TodoMiddleware;
use AgentPHP\Middleware\Todo\ArrayOutput;
use AgentPHP\Tools\Todo\TodoWriteTool;
use AgentPHP\Tools\File\FileReadTool;
use AgentPHP\Tools\File\FileWriteTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AgentController - Controlador completo para AgentPHP
 *
 * Este controlador muestra cómo integrar AgentPHP en Laravel con:
 * - Chat simple
 * - Chat con streaming (SSE)
 * - Chat con herramientas
 * - Modo ReAct
 * - Gestión de conversaciones
 */
class AgentController extends Controller
{
    /**
     * Chat simple - Respuesta completa
     *
     * POST /api/chat
     * Body: { "message": "Hola, ¿cómo estás?" }
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
            'conversation_id' => 'nullable|string',
        ]);

        // Crear agente básico
        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: config('services.openai.model', 'gpt-4o-mini')
            )
            ->withSystemPrompt('Eres un asistente útil. Responde en español.')
            ->withTemperature(0.7)
            ->withMaxTokens(1000)
            ->build();

        // Enviar mensaje
        $response = $agent->chat($request->input('message'));

        return response()->json([
            'success' => true,
            'message' => $response->getContent(),
            'usage' => [
                'input_tokens' => $response->getUsage()?->getInputTokens(),
                'output_tokens' => $response->getUsage()?->getOutputTokens(),
                'total_tokens' => $response->getUsage()?->getTotalTokens(),
            ],
            'model' => $response->getModel(),
            'finish_reason' => $response->getFinishReason(),
        ]);
    }

    /**
     * Chat con streaming - Server-Sent Events
     *
     * GET /api/chat/stream?message=...
     *
     * El cliente debe usar EventSource:
     * const source = new EventSource('/api/chat/stream?message=...');
     * source.onmessage = (e) => console.log(JSON.parse(e.data));
     */
    public function chatStream(Request $request): StreamedResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
        ]);

        $message = $request->input('message');

        return response()->stream(function () use ($message) {
            // Crear agente
            $agent = AgentBuilder::create()
                ->withOpenAI(
                    apiKey: config('services.openai.key'),
                    model: config('services.openai.model', 'gpt-4o-mini')
                )
                ->withSystemPrompt('Eres un asistente útil.')
                ->withStreaming(true)
                ->build();

            // Obtener stream
            $stream = $agent->chatStream($message);

            // Enviar chunks como SSE
            foreach ($stream->getChunks() as $chunk) {
                if ($chunk->hasContent()) {
                    $data = json_encode([
                        'type' => 'content',
                        'content' => $chunk->getContent(),
                    ]);
                    echo "data: {$data}\n\n";
                    ob_flush();
                    flush();
                }

                if ($chunk->isDone()) {
                    $data = json_encode([
                        'type' => 'done',
                        'finish_reason' => $chunk->getFinishReason(),
                    ]);
                    echo "data: {$data}\n\n";
                    ob_flush();
                    flush();
                }
            }

        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Chat con herramientas
     *
     * POST /api/chat/tools
     * Body: { "message": "¿Cuánto es 25 * 4?" }
     */
    public function chatWithTools(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
        ]);

        // Crear tools
        $tools = $this->createTools();

        // Crear agente con tools
        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: 'gpt-4o-mini'
            )
            ->withSystemPrompt('Eres un asistente con acceso a herramientas. Úsalas cuando sea necesario.')
            ->withTools($tools)
            ->withMaxIterations(5)
            ->skipApproval()
            ->build();

        // Capturar tool calls
        $toolCalls = [];
        $agent->onAction(function (int $step, Response $response) use (&$toolCalls) {
            foreach ($response->getToolCalls() as $call) {
                $toolCalls[] = [
                    'step' => $step,
                    'tool' => $call->getName(),
                    'arguments' => $call->getArguments(),
                ];
            }
        });

        $response = $agent->chat($request->input('message'));

        return response()->json([
            'success' => true,
            'message' => $response->getContent(),
            'tool_calls' => $toolCalls,
            'usage' => [
                'total_tokens' => $response->getUsage()?->getTotalTokens(),
            ],
        ]);
    }

    /**
     * Chat con modo ReAct
     *
     * POST /api/chat/react
     * Body: { "message": "Investiga sobre PHP y calcula..." }
     */
    public function chatReact(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
        ]);

        $tools = $this->createTools();

        // Crear agente ReAct
        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: 'gpt-4o-mini'
            )
            ->withSystemPrompt('Eres un agente analítico. Razona paso a paso antes de actuar.')
            ->withTools($tools)
            ->withReActMode(true)
            ->withMaxReasoningSteps(5)
            ->withRequiredThought(true)
            ->skipApproval()
            ->build();

        // Capturar pasos
        $steps = [];

        $agent->onThought(function (int $step, ?string $thought) use (&$steps) {
            if ($thought) {
                $steps[] = ['step' => $step, 'type' => 'thought', 'content' => $thought];
            }
        });

        $agent->onAction(function (int $step, Response $response) use (&$steps) {
            $actions = [];
            foreach ($response->getToolCalls() as $call) {
                $actions[] = $call->getName();
            }
            $steps[] = ['step' => $step, 'type' => 'action', 'tools' => $actions];
        });

        $agent->onObservation(function (int $step, array $results) use (&$steps) {
            $observations = [];
            foreach ($results as $result) {
                $observations[] = $result->isSuccess() ? 'success' : 'failure';
            }
            $steps[] = ['step' => $step, 'type' => 'observation', 'results' => $observations];
        });

        $response = $agent->chat($request->input('message'));

        return response()->json([
            'success' => true,
            'message' => $response->getContent(),
            'reasoning_steps' => $steps,
            'total_steps' => count($agent->getReActSteps()),
        ]);
    }

    /**
     * Chat con TodoMiddleware
     *
     * POST /api/chat/tasks
     * Body: { "message": "Crea un proyecto PHP con..." }
     */
    public function chatWithTasks(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:4000',
        ]);

        // Crear TodoMiddleware con ArrayOutput para capturar los todos
        $todoOutput = new ArrayOutput();
        $todoMiddleware = new TodoMiddleware($todoOutput, autoRender: false);
        $todoWriteTool = new TodoWriteTool($todoMiddleware);

        // Crear agente
        $agent = AgentBuilder::create()
            ->withOpenAI(
                apiKey: config('services.openai.key'),
                model: 'gpt-4o-mini'
            )
            ->withSystemPrompt(<<<PROMPT
Eres un asistente que gestiona tareas de forma sistemática.

Cuando recibas una tarea compleja:
1. Usa TodoWrite para crear una lista de subtareas
2. Actualiza el estado de cada tarea mientras trabajas
3. Marca las tareas como completadas cuando termines

Para cada todo:
- content: descripción imperativa ("Crear archivo")
- activeForm: forma continua ("Creando archivo")
- status: "pending", "in_progress", "completed"
PROMPT)
            ->withTools([$todoWriteTool])
            ->withMaxIterations(10)
            ->skipApproval()
            ->build();

        $response = $agent->chat($request->input('message'));

        return response()->json([
            'success' => true,
            'message' => $response->getContent(),
            'tasks' => $todoMiddleware->toArray(),
            'task_summary' => $todoMiddleware->getManager()->countByStatus(),
        ]);
    }

    /**
     * Obtener historial de conversación
     *
     * GET /api/chat/history
     */
    public function getHistory(Request $request): JsonResponse
    {
        // En producción, cargarías esto de la base de datos
        // Este es un ejemplo simplificado

        return response()->json([
            'success' => true,
            'history' => [],
            'message' => 'Implementa persistencia de historial según tus necesidades',
        ]);
    }

    /**
     * Crear herramientas de ejemplo
     */
    private function createTools(): array
    {
        return [
            new CalculatorTool(),
            new WeatherTool(),
            new SearchTool(),
        ];
    }
}

// ============================================================================
// TOOLS DE EJEMPLO (en producción, estarían en archivos separados)
// ============================================================================

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Realiza cálculos matemáticos';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('expression', 'Expresión matemática (ej: 2+2, 10*5)', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        $expr = $arguments['expression'];

        if (preg_match('/^[\d\s\+\-\*\/\.\(\)]+$/', $expr)) {
            $result = eval("return $expr;");
            return ['expression' => $expr, 'result' => $result];
        }

        return ['error' => 'Expresión inválida'];
    }
}

class WeatherTool extends AbstractTool
{
    protected string $name = 'weather';
    protected string $description = 'Obtiene el clima de una ciudad';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('city', 'Nombre de la ciudad', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        // En producción, llamarías a una API real
        return [
            'city' => $arguments['city'],
            'temperature' => rand(15, 30),
            'condition' => ['soleado', 'nublado', 'lluvioso'][rand(0, 2)],
        ];
    }
}

class SearchTool extends AbstractTool
{
    protected string $name = 'search';
    protected string $description = 'Busca información';

    public function getParameters(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('query', 'Término de búsqueda', required: true)
            ->build();
    }

    protected function handle(array $arguments): array
    {
        // En producción, usarías una API de búsqueda real
        return [
            'query' => $arguments['query'],
            'results' => ["Resultado 1 para: " . $arguments['query']],
        ];
    }
}
