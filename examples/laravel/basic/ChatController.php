<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\Agent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Basic Chat Controller Example
 *
 * Shows how to use the Agent in a Laravel controller.
 */
class ChatController extends Controller
{
    public function __construct(
        private Agent $agent
    ) {}

    /**
     * Simple chat endpoint.
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $response = $this->agent->chat($request->input('message'));

        return response()->json([
            'message' => $response->getContent(),
            'usage' => $response->getUsage()?->toArray(),
        ]);
    }

    /**
     * Chat with conversation history.
     */
    public function chatWithHistory(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
            'conversation_id' => 'nullable|string',
        ]);

        // In production, you'd load/save conversation from database
        $conversationId = $request->input('conversation_id', uniqid('conv_'));

        $response = $this->agent->chat($request->input('message'));

        return response()->json([
            'conversation_id' => $conversationId,
            'message' => $response->getContent(),
            'history_count' => count($this->agent->getHistory()),
        ]);
    }

    /**
     * Reset agent conversation.
     */
    public function reset(): JsonResponse
    {
        $this->agent->reset();

        return response()->json([
            'message' => 'Conversation reset successfully',
        ]);
    }
}
