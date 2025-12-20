<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\Agent;
use AgentPHP\Core\AgentBuilder;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\HumanLoop\ApprovalRequest;
use App\Models\ApprovalRequest as ApprovalModel;
use App\Tools\DeleteUserTool;
use App\Tools\SendNotificationTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Approval Controller Example
 *
 * Shows how to implement human-in-the-loop approval in Laravel.
 */
class ApprovalController extends Controller
{
    private Agent $agent;

    private ApprovalHandler $approvalHandler;

    public function __construct()
    {
        // Create approval handler that stores requests in database
        $this->approvalHandler = new ApprovalHandler(
            store: new DatabaseApprovalStore(),
            defaultTimeout: 3600, // 1 hour
            onApprovalRequired: function (ApprovalRequest $request) {
                // Notify admins about pending approval
                // You could send email, Slack notification, etc.
                event(new \App\Events\ApprovalRequested($request));
            }
        );

        // Create agent with tools that require approval
        $this->agent = AgentBuilder::create()
            ->withOpenAI(config('services.openai.key'), 'gpt-4o-mini')
            ->withSystemPrompt('You are an admin assistant that can manage users and send notifications.')
            ->withTools([
                new DeleteUserTool(),
                new SendNotificationTool(),
            ])
            ->withHumanLoop($this->approvalHandler)
            ->build();
    }

    /**
     * Chat endpoint that may trigger approval requests.
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
        ]);

        try {
            $response = $this->agent->chat($request->input('message'));

            return response()->json([
                'status' => 'completed',
                'message' => $response->getContent(),
            ]);
        } catch (HumanApprovalException $e) {
            return response()->json([
                'status' => 'pending_approval',
                'approval_id' => $e->getApprovalRequest()->getId(),
                'message' => 'This action requires approval',
                'tool' => $e->getApprovalRequest()->getToolName(),
                'details' => $e->getApprovalRequest()->getMessage(),
            ], 202);
        }
    }

    /**
     * List pending approvals.
     */
    public function listPending(): JsonResponse
    {
        $pending = ApprovalModel::where('status', 'pending')
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'pending' => $pending->map(fn($a) => [
                'id' => $a->id,
                'tool' => $a->tool_name,
                'message' => $a->message,
                'arguments' => $a->arguments,
                'requested_at' => $a->created_at->toIso8601String(),
                'expires_at' => $a->expires_at->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Approve a pending request.
     */
    public function approve(Request $request, string $approvalId): JsonResponse
    {
        $approval = ApprovalModel::findOrFail($approvalId);

        if ($approval->status !== 'pending') {
            return response()->json([
                'error' => 'This request has already been processed',
            ], 400);
        }

        if ($approval->expires_at < now()) {
            return response()->json([
                'error' => 'This request has expired',
            ], 400);
        }

        $approval->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        // Re-execute the tool now that it's approved
        try {
            $result = $this->agent->executeTool(
                $approval->tool_name,
                $approval->arguments
            );

            return response()->json([
                'status' => 'approved',
                'result' => $result->getOutput(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'approved',
                'error' => 'Tool execution failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Deny a pending request.
     */
    public function deny(Request $request, string $approvalId): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string',
        ]);

        $approval = ApprovalModel::findOrFail($approvalId);

        if ($approval->status !== 'pending') {
            return response()->json([
                'error' => 'This request has already been processed',
            ], 400);
        }

        $approval->update([
            'status' => 'denied',
            'denied_by' => auth()->id(),
            'denied_at' => now(),
            'denial_reason' => $request->input('reason'),
        ]);

        return response()->json([
            'status' => 'denied',
            'message' => 'Request has been denied',
        ]);
    }
}

// Routes:
// Route::post('/agent/chat', [ApprovalController::class, 'chat']);
// Route::get('/approvals/pending', [ApprovalController::class, 'listPending']);
// Route::post('/approvals/{id}/approve', [ApprovalController::class, 'approve']);
// Route::post('/approvals/{id}/deny', [ApprovalController::class, 'deny']);
