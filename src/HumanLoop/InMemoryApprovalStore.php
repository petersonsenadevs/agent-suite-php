<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

/**
 * In-memory implementation of ApprovalStoreInterface.
 *
 * Stores approval requests in memory. Suitable for single-request
 * scenarios or testing. For production use with multiple requests
 * or processes, use a persistent storage implementation.
 *
 * @package AgentPHP\HumanLoop
 */
class InMemoryApprovalStore implements ApprovalStoreInterface
{
    /**
     * @var ApprovalRequest[] Stored requests indexed by ID
     */
    private array $requests = [];

    /**
     * {@inheritdoc}
     */
    public function save(ApprovalRequest $request): void
    {
        $this->requests[$request->getId()] = $request;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $requestId): ?ApprovalRequest
    {
        return $this->requests[$requestId] ?? null;
    }

    /**
     * {@inheritdoc}
     */
    public function remove(string $requestId): bool
    {
        if (!isset($this->requests[$requestId])) {
            return false;
        }

        unset($this->requests[$requestId]);
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function has(string $requestId): bool
    {
        return isset($this->requests[$requestId]);
    }

    /**
     * {@inheritdoc}
     */
    public function all(): array
    {
        return array_values($this->requests);
    }

    /**
     * {@inheritdoc}
     */
    public function getExpired(): array
    {
        return array_values(array_filter(
            $this->requests,
            fn(ApprovalRequest $request) => $request->isExpired()
        ));
    }

    /**
     * {@inheritdoc}
     */
    public function count(): int
    {
        return count($this->requests);
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        $this->requests = [];
    }

    /**
     * Gets requests by type.
     *
     * @param string $type The request type
     *
     * @return ApprovalRequest[]
     */
    public function getByType(string $type): array
    {
        return array_values(array_filter(
            $this->requests,
            fn(ApprovalRequest $request) => $request->getType() === $type
        ));
    }

    /**
     * Gets requests by status.
     *
     * @param string $status The request status
     *
     * @return ApprovalRequest[]
     */
    public function getByStatus(string $status): array
    {
        return array_values(array_filter(
            $this->requests,
            fn(ApprovalRequest $request) => $request->getStatus() === $status
        ));
    }

    /**
     * Gets pending (non-expired) requests.
     *
     * @return ApprovalRequest[]
     */
    public function getPending(): array
    {
        return array_values(array_filter(
            $this->requests,
            fn(ApprovalRequest $request) => $request->isPending() && !$request->isExpired()
        ));
    }
}
