<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Exceptions\TimeoutException;

/**
 * Manages approval workflows for human-in-the-loop operations.
 *
 * This class implements the HumanLoopInterface and provides a flexible
 * approval system with callbacks, timeout handling, and request storage.
 *
 * @package AgentPHP\HumanLoop
 */
class ApprovalHandler implements HumanLoopInterface
{
    /**
     * @var int Default timeout in seconds
     */
    private int $timeout = 300;

    /**
     * @var callable|null Callback for approval events
     */
    private $onApprovalCallback = null;

    /**
     * @var callable|null Callback for rejection events
     */
    private $onRejectionCallback = null;

    /**
     * @var callable|null Callback for timeout events
     */
    private $onTimeoutCallback = null;

    /**
     * @var callable|null Custom approval resolver
     */
    private $approvalResolver = null;

    /**
     * @var ApprovalStoreInterface|null Storage for pending requests
     */
    private ?ApprovalStoreInterface $store = null;

    /**
     * @var array Pending approval requests (in-memory fallback)
     */
    private array $pendingRequests = [];

    /**
     * @var bool Whether to auto-approve requests (for testing)
     */
    private bool $autoApprove = false;

    /**
     * @var bool Whether to auto-reject requests (for testing)
     */
    private bool $autoReject = false;

    /**
     * Creates a new ApprovalHandler instance.
     *
     * @param ApprovalStoreInterface|null $store   Optional storage backend
     * @param int                         $timeout Default timeout in seconds
     */
    public function __construct(?ApprovalStoreInterface $store = null, int $timeout = 300)
    {
        $this->store = $store;
        $this->timeout = max(1, $timeout);
    }

    /**
     * Creates a handler with in-memory storage.
     *
     * @param int $timeout Default timeout in seconds
     *
     * @return self
     */
    public static function create(int $timeout = 300): self
    {
        return new self(new InMemoryApprovalStore(), $timeout);
    }

    /**
     * Creates a handler with auto-approval (for testing).
     *
     * @return self
     */
    public static function autoApprove(): self
    {
        $handler = new self();
        $handler->autoApprove = true;

        return $handler;
    }

    /**
     * Creates a handler with auto-rejection (for testing).
     *
     * @return self
     */
    public static function autoReject(): self
    {
        $handler = new self();
        $handler->autoReject = true;

        return $handler;
    }

    /**
     * {@inheritdoc}
     */
    public function requestApproval($request): bool
    {
        if (!$request instanceof ApprovalRequest) {
            throw new \InvalidArgumentException(
                'Request must be an instance of ApprovalRequest'
            );
        }

        // Auto-approve mode (for testing)
        if ($this->autoApprove) {
            $this->handleApproval($request);
            return true;
        }

        // Auto-reject mode (for testing)
        if ($this->autoReject) {
            $this->handleRejection($request, 'Auto-rejected');
            return false;
        }

        // Store the pending request
        $this->storePendingRequest($request);

        // Use custom resolver if available
        if ($this->approvalResolver !== null) {
            return $this->resolveWithCustomResolver($request);
        }

        // Default: throw exception to pause execution
        throw HumanApprovalException::required(
            $request->getId(),
            $request->hasToolCall() ? $request->getToolCall()->getName() : 'unknown',
            $request->hasToolCall() ? $request->getToolCall()->getArguments() : []
        );
    }

    /**
     * Approves a pending request by ID.
     *
     * @param string $requestId The request ID to approve
     *
     * @return ApprovalRequest|null The approved request or null if not found
     */
    public function approve(string $requestId): ?ApprovalRequest
    {
        $request = $this->getPendingRequest($requestId);

        if ($request === null) {
            return null;
        }

        if ($request->isExpired()) {
            $this->handleTimeout($request);
            return null;
        }

        $approved = $request->approve();
        $this->removePendingRequest($requestId);
        $this->handleApproval($approved);

        return $approved;
    }

    /**
     * Rejects a pending request by ID.
     *
     * @param string      $requestId The request ID to reject
     * @param string|null $reason    Optional rejection reason
     *
     * @return ApprovalRequest|null The rejected request or null if not found
     */
    public function reject(string $requestId, ?string $reason = null): ?ApprovalRequest
    {
        $request = $this->getPendingRequest($requestId);

        if ($request === null) {
            return null;
        }

        $rejected = $request->reject();
        if ($reason !== null) {
            $rejected = $rejected->withMetadata(['rejection_reason' => $reason]);
        }

        $this->removePendingRequest($requestId);
        $this->handleRejection($rejected, $reason);

        return $rejected;
    }

    /**
     * {@inheritdoc}
     */
    public function onApproval(callable $callback): void
    {
        $this->onApprovalCallback = $callback;
    }

    /**
     * {@inheritdoc}
     */
    public function onRejection(callable $callback): void
    {
        $this->onRejectionCallback = $callback;
    }

    /**
     * Registers a callback for timeout events.
     *
     * @param callable $callback The callback function
     *
     * @return void
     */
    public function onTimeout(callable $callback): void
    {
        $this->onTimeoutCallback = $callback;
    }

    /**
     * {@inheritdoc}
     */
    public function setTimeout(int $seconds): void
    {
        $this->timeout = max(1, $seconds);
    }

    /**
     * Gets the current timeout setting.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Sets a custom approval resolver.
     *
     * The resolver receives the ApprovalRequest and should return a boolean.
     *
     * @param callable $resolver Function(ApprovalRequest): bool
     *
     * @return self
     */
    public function setApprovalResolver(callable $resolver): self
    {
        $this->approvalResolver = $resolver;

        return $this;
    }

    /**
     * Sets the approval store.
     *
     * @param ApprovalStoreInterface $store The store to use
     *
     * @return self
     */
    public function setStore(ApprovalStoreInterface $store): self
    {
        $this->store = $store;

        return $this;
    }

    /**
     * Gets all pending requests.
     *
     * @return ApprovalRequest[]
     */
    public function getPendingRequests(): array
    {
        if ($this->store !== null) {
            return $this->store->all();
        }

        return array_values($this->pendingRequests);
    }

    /**
     * Gets a pending request by ID.
     *
     * @param string $requestId The request ID
     *
     * @return ApprovalRequest|null
     */
    public function getPendingRequest(string $requestId): ?ApprovalRequest
    {
        if ($this->store !== null) {
            return $this->store->get($requestId);
        }

        return $this->pendingRequests[$requestId] ?? null;
    }

    /**
     * Checks if a request is pending.
     *
     * @param string $requestId The request ID
     *
     * @return bool
     */
    public function hasPendingRequest(string $requestId): bool
    {
        return $this->getPendingRequest($requestId) !== null;
    }

    /**
     * Gets the count of pending requests.
     *
     * @return int
     */
    public function getPendingCount(): int
    {
        if ($this->store !== null) {
            return $this->store->count();
        }

        return count($this->pendingRequests);
    }

    /**
     * Processes expired requests.
     *
     * @return int Number of expired requests processed
     */
    public function processExpired(): int
    {
        $expired = 0;
        $requests = $this->getPendingRequests();

        foreach ($requests as $request) {
            if ($request->isExpired()) {
                $this->handleTimeout($request);
                $this->removePendingRequest($request->getId());
                $expired++;
            }
        }

        return $expired;
    }

    /**
     * Clears all pending requests.
     *
     * @return self
     */
    public function clearPending(): self
    {
        if ($this->store !== null) {
            $this->store->clear();
        }

        $this->pendingRequests = [];

        return $this;
    }

    /**
     * Stores a pending request.
     *
     * @param ApprovalRequest $request The request to store
     *
     * @return void
     */
    private function storePendingRequest(ApprovalRequest $request): void
    {
        if ($this->store !== null) {
            $this->store->save($request);
            return;
        }

        $this->pendingRequests[$request->getId()] = $request;
    }

    /**
     * Removes a pending request.
     *
     * @param string $requestId The request ID to remove
     *
     * @return void
     */
    private function removePendingRequest(string $requestId): void
    {
        if ($this->store !== null) {
            $this->store->remove($requestId);
            return;
        }

        unset($this->pendingRequests[$requestId]);
    }

    /**
     * Resolves approval using the custom resolver.
     *
     * @param ApprovalRequest $request The request to resolve
     *
     * @return bool
     */
    private function resolveWithCustomResolver(ApprovalRequest $request): bool
    {
        $startTime = time();

        while (!$request->isExpired()) {
            $result = ($this->approvalResolver)($request);

            if ($result === true) {
                $this->handleApproval($request->approve());
                $this->removePendingRequest($request->getId());
                return true;
            }

            if ($result === false) {
                $this->handleRejection($request->reject());
                $this->removePendingRequest($request->getId());
                return false;
            }

            // null means "still pending", continue waiting
            if ((time() - $startTime) >= $this->timeout) {
                break;
            }

            usleep(100000); // 100ms sleep
        }

        $this->handleTimeout($request);
        $this->removePendingRequest($request->getId());

        throw TimeoutException::approvalTimeout($request->getId(), $this->timeout);
    }

    /**
     * Handles an approval event.
     *
     * @param ApprovalRequest $request The approved request
     *
     * @return void
     */
    private function handleApproval(ApprovalRequest $request): void
    {
        if ($this->onApprovalCallback !== null) {
            ($this->onApprovalCallback)($request);
        }
    }

    /**
     * Handles a rejection event.
     *
     * @param ApprovalRequest $request The rejected request
     * @param string|null     $reason  Optional rejection reason
     *
     * @return void
     */
    private function handleRejection(ApprovalRequest $request, ?string $reason = null): void
    {
        if ($this->onRejectionCallback !== null) {
            ($this->onRejectionCallback)($request, $reason);
        }
    }

    /**
     * Handles a timeout event.
     *
     * @param ApprovalRequest $request The timed-out request
     *
     * @return void
     */
    private function handleTimeout(ApprovalRequest $request): void
    {
        if ($this->onTimeoutCallback !== null) {
            ($this->onTimeoutCallback)($request);
        }
    }
}
