<?php

declare(strict_types=1);

namespace App\Services;

use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\ApprovalStoreInterface;
use App\Models\ApprovalRequest as ApprovalModel;
use Illuminate\Support\Str;

/**
 * Database Approval Store
 *
 * Stores approval requests in the database for persistence.
 */
class DatabaseApprovalStore implements ApprovalStoreInterface
{
    /**
     * Store a new approval request.
     */
    public function store(ApprovalRequest $request): void
    {
        ApprovalModel::create([
            'id' => $request->getId(),
            'tool_name' => $request->getToolName(),
            'arguments' => $request->getArguments(),
            'message' => $request->getMessage(),
            'status' => 'pending',
            'expires_at' => now()->addSeconds($request->getTimeout()),
            'metadata' => $request->getMetadata(),
        ]);
    }

    /**
     * Get a request by ID.
     */
    public function get(string $id): ?ApprovalRequest
    {
        $model = ApprovalModel::find($id);

        if (!$model) {
            return null;
        }

        return new ApprovalRequest(
            id: $model->id,
            toolName: $model->tool_name,
            arguments: $model->arguments,
            message: $model->message,
            timeout: $model->expires_at->diffInSeconds(now()),
            metadata: $model->metadata ?? []
        );
    }

    /**
     * Get all pending requests.
     */
    public function getPending(): array
    {
        return ApprovalModel::where('status', 'pending')
            ->where('expires_at', '>', now())
            ->get()
            ->map(fn($m) => new ApprovalRequest(
                id: $m->id,
                toolName: $m->tool_name,
                arguments: $m->arguments,
                message: $m->message,
                timeout: $m->expires_at->diffInSeconds(now()),
                metadata: $m->metadata ?? []
            ))
            ->toArray();
    }

    /**
     * Approve a request.
     */
    public function approve(string $id): bool
    {
        $model = ApprovalModel::find($id);

        if (!$model || $model->status !== 'pending') {
            return false;
        }

        $model->update([
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        return true;
    }

    /**
     * Deny a request.
     */
    public function deny(string $id, ?string $reason = null): bool
    {
        $model = ApprovalModel::find($id);

        if (!$model || $model->status !== 'pending') {
            return false;
        }

        $model->update([
            'status' => 'denied',
            'denied_at' => now(),
            'denial_reason' => $reason,
        ]);

        return true;
    }

    /**
     * Check if a request is approved.
     */
    public function isApproved(string $id): bool
    {
        $model = ApprovalModel::find($id);

        return $model && $model->status === 'approved';
    }

    /**
     * Check if a request is denied.
     */
    public function isDenied(string $id): bool
    {
        $model = ApprovalModel::find($id);

        return $model && $model->status === 'denied';
    }

    /**
     * Check if a request is pending.
     */
    public function isPending(string $id): bool
    {
        $model = ApprovalModel::find($id);

        return $model
            && $model->status === 'pending'
            && $model->expires_at > now();
    }

    /**
     * Remove expired requests.
     */
    public function cleanup(): int
    {
        return ApprovalModel::where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }
}

// Migration: php artisan make:migration create_approval_requests_table
//
// Schema::create('approval_requests', function (Blueprint $table) {
//     $table->uuid('id')->primary();
//     $table->string('tool_name');
//     $table->json('arguments');
//     $table->text('message');
//     $table->enum('status', ['pending', 'approved', 'denied', 'expired'])->default('pending');
//     $table->timestamp('expires_at');
//     $table->foreignId('approved_by')->nullable()->constrained('users');
//     $table->timestamp('approved_at')->nullable();
//     $table->foreignId('denied_by')->nullable()->constrained('users');
//     $table->timestamp('denied_at')->nullable();
//     $table->text('denial_reason')->nullable();
//     $table->json('metadata')->nullable();
//     $table->timestamps();
// });
