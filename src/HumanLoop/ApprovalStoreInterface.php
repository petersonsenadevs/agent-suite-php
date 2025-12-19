<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

/**
 * Interface for approval request storage.
 *
 * Implementations of this interface provide persistence for
 * pending approval requests.
 *
 * @package AgentPHP\HumanLoop
 */
interface ApprovalStoreInterface
{
    /**
     * Saves an approval request.
     *
     * @param ApprovalRequest $request The request to save
     *
     * @return void
     */
    public function save(ApprovalRequest $request): void;

    /**
     * Gets an approval request by ID.
     *
     * @param string $requestId The request ID
     *
     * @return ApprovalRequest|null The request or null if not found
     */
    public function get(string $requestId): ?ApprovalRequest;

    /**
     * Removes an approval request.
     *
     * @param string $requestId The request ID to remove
     *
     * @return bool True if removed, false if not found
     */
    public function remove(string $requestId): bool;

    /**
     * Checks if a request exists.
     *
     * @param string $requestId The request ID
     *
     * @return bool
     */
    public function has(string $requestId): bool;

    /**
     * Gets all pending requests.
     *
     * @return ApprovalRequest[]
     */
    public function all(): array;

    /**
     * Gets all expired requests.
     *
     * @return ApprovalRequest[]
     */
    public function getExpired(): array;

    /**
     * Gets the count of stored requests.
     *
     * @return int
     */
    public function count(): int;

    /**
     * Clears all stored requests.
     *
     * @return void
     */
    public function clear(): void;
}
