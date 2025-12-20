<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use App\Tools\DatabaseQueryTool;
use App\Tools\SendNotificationTool;
use App\Tools\WeatherTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tools Controller Example
 *
 * Shows how to use tools with agents in Laravel.
 */
class ToolsController extends Controller
{
    private Agent $agent;

    public function __construct()
    {
        // Create agent with tools
        $this->agent = AgentBuilder::create()
            ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
            ->withSystemPrompt(
                'You are a helpful assistant with access to database, weather, and notification tools. ' .
                'Use these tools to help users with their requests.'
            )
            ->withTools([
                new DatabaseQueryTool(),
                new WeatherTool(),
                new SendNotificationTool(),
            ])
            ->build();
    }

    /**
     * Chat with tool access.
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
        ]);

        $response = $this->agent->chat($request->input('message'));

        return response()->json([
            'message' => $response->getContent(),
            'tools_used' => $response->hasToolCalls()
                ? array_map(fn($tc) => $tc->getName(), $response->getToolCalls())
                : [],
        ]);
    }

    /**
     * Execute a specific tool directly.
     */
    public function executeTool(Request $request, string $toolName): JsonResponse
    {
        $request->validate([
            'arguments' => 'required|array',
        ]);

        try {
            $result = $this->agent->executeTool(
                $toolName,
                $request->input('arguments')
            );

            return response()->json([
                'success' => $result->isSuccess(),
                'output' => $result->getOutput(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * List available tools.
     */
    public function listTools(): JsonResponse
    {
        $tools = $this->agent->getTools();

        $toolList = [];
        foreach ($tools->all() as $tool) {
            $toolList[] = [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'parameters' => $tool->getParameters(),
            ];
        }

        return response()->json(['tools' => $toolList]);
    }
}

// Routes:
// Route::post('/agent/chat', [ToolsController::class, 'chat']);
// Route::post('/agent/tools/{toolName}', [ToolsController::class, 'executeTool']);
// Route::get('/agent/tools', [ToolsController::class, 'listTools']);
