<?php

declare(strict_types=1);

namespace AgentPHP\Contracts;

/**
 * Interface for human-in-the-loop approval handlers.
 *
 * This interface defines the contract for managing human approval workflows.
 * It allows tools to request approval before execution and provides hooks
 * for approval/rejection callbacks.
 *
 * @package AgentPHP\Contracts
 */
interface HumanLoopInterface
{
    /**
     * Requests human approval for an operation.
     *
     * This method initiates an approval request and can either:
     * - Block until approval/rejection is received
     * - Return immediately and use callbacks for async handling
     *
     * @param mixed $request The approval request object (AgentPHP\HumanLoop\ApprovalRequest)
     *
     * @return bool True if approved, false if rejected
     *
     * @throws \AgentPHP\Exceptions\TimeoutException If the approval times out
     * @throws \AgentPHP\Exceptions\HumanApprovalException If the approval process fails
     */
    public function requestApproval($request): bool;

    /**
     * Registers a callback to be called when an approval is granted.
     *
     * The callback receives the ApprovalRequest as its argument.
     *
     * Example:
     * ```php
     * $handler->onApproval(function ($request) {
     *     $this->logger->info('Approved', ['request' => $request]);
     * });
     * ```
     *
     * @param callable $callback The callback function to register
     *
     * @return void
     */
    public function onApproval(callable $callback): void;

    /**
     * Registers a callback to be called when an approval is rejected.
     *
     * The callback receives the ApprovalRequest and optionally a rejection reason.
     *
     * Example:
     * ```php
     * $handler->onRejection(function ($request, $reason) {
     *     $this->logger->warning('Rejected', [
     *         'request' => $request,
     *         'reason' => $reason
     *     ]);
     * });
     * ```
     *
     * @param callable $callback The callback function to register
     *
     * @return void
     */
    public function onRejection(callable $callback): void;

    /**
     * Sets the timeout for approval requests.
     *
     * After this duration, pending approval requests will be automatically
     * rejected and a TimeoutException will be thrown.
     *
     * @param int $seconds The timeout in seconds
     *
     * @return void
     */
    public function setTimeout(int $seconds): void;
}
