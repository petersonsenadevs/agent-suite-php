<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Exceptions\TimeoutException;

/**
 * Callback-based approval handler for async workflows.
 *
 * This handler uses callbacks to resolve approval requests,
 * making it suitable for async or event-driven architectures.
 *
 * @package AgentPHP\HumanLoop
 */
class CallbackApprovalHandler implements HumanLoopInterface
{
    /**
     * @var int Default timeout in seconds
     */
    private int $timeout = 300;

    /**
     * @var callable|null Approval callback
     */
    private $onApprovalCallback = null;

    /**
     * @var callable|null Rejection callback
     */
    private $onRejectionCallback = null;

    /**
     * @var callable|null Request callback (called when approval is needed)
     */
    private $onRequestCallback = null;

    /**
     * @var callable|null Resolution callback (determines approval/rejection)
     */
    private $resolverCallback = null;

    /**
     * @var ApprovalStoreInterface Storage for pending requests
     */
    private ApprovalStoreInterface $store;

    /**
     * @var TimeoutHandler Timeout handler
     */
    private TimeoutHandler $timeoutHandler;

    /**
     * @var bool Whether to block until resolution
     */
    private bool $blocking = true;

    /**
     * @var int Polling interval in milliseconds
     */
    private int $pollIntervalMs = 100;

    /**
     * Creates a new CallbackApprovalHandler instance.
     *
     * @param ApprovalStoreInterface|null $store          Optional storage backend
     * @param TimeoutHandler|null         $timeoutHandler Optional timeout handler
     * @param int                         $timeout        Default timeout in seconds
     */
    public function __construct(
        ?ApprovalStoreInterface $store = null,
        ?TimeoutHandler $timeoutHandler = null,
        int $timeout = 300
    ) {
        $this->store = $store ?? new InMemoryApprovalStore();
        $this->timeoutHandler = $timeoutHandler ?? new TimeoutHandler();
        $this->timeout = max(1, $timeout);
    }

    /**
     * Creates a non-blocking handler.
     *
     * @param callable $onRequest Callback when approval is requested
     *
     * @return self
     */
    public static function nonBlocking(callable $onRequest): self
    {
        $handler = new self();
        $handler->blocking = false;
        $handler->onRequestCallback = $onRequest;

        return $handler;
    }

    /**
     * Creates a blocking handler with a resolver.
     *
     * @param callable $resolver Function(ApprovalRequest): ?bool
     *
     * @return self
     */
    public static function withResolver(callable $resolver): self
    {
        $handler = new self();
        $handler->resolverCallback = $resolver;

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

        // Store the request
        $this->store->save($request);

        // Trigger request callback
        if ($this->onRequestCallback !== null) {
            ($this->onRequestCallback)($request);
        }

        // Non-blocking mode: throw exception to pause execution
        if (!$this->blocking) {
            throw HumanApprovalException::pending(
                $request->getId(),
                $request->hasToolCall() ? $request->getToolCall()->getName() : 'unknown'
            );
        }

        // Blocking mode: wait for resolution
        return $this->waitForResolution($request);
    }

    /**
     * Resolves a pending request as approved.
     *
     * @param string $requestId The request ID
     *
     * @return bool True if resolved, false if not found
     */
    public function resolveApproved(string $requestId): bool
    {
        $request = $this->store->get($requestId);

        if ($request === null) {
            return false;
        }

        $approved = $request->approve();
        $this->store->save($approved);

        if ($this->onApprovalCallback !== null) {
            ($this->onApprovalCallback)($approved);
        }

        return true;
    }

    /**
     * Resolves a pending request as rejected.
     *
     * @param string      $requestId The request ID
     * @param string|null $reason    Optional rejection reason
     *
     * @return bool True if resolved, false if not found
     */
    public function resolveRejected(string $requestId, ?string $reason = null): bool
    {
        $request = $this->store->get($requestId);

        if ($request === null) {
            return false;
        }

        $rejected = $request->reject();
        if ($reason !== null) {
            $rejected = $rejected->withMetadata(['rejection_reason' => $reason]);
        }

        $this->store->save($rejected);

        if ($this->onRejectionCallback !== null) {
            ($this->onRejectionCallback)($rejected, $reason);
        }

        return true;
    }

    /**
     * Gets the result of a resolved request.
     *
     * @param string $requestId The request ID
     *
     * @return bool|null True if approved, false if rejected, null if pending/not found
     */
    public function getResult(string $requestId): ?bool
    {
        $request = $this->store->get($requestId);

        if ($request === null) {
            return null;
        }

        if ($request->isApproved()) {
            return true;
        }

        if ($request->isRejected()) {
            return false;
        }

        return null; // Still pending
    }

    /**
     * Checks if a request has been resolved.
     *
     * @param string $requestId The request ID
     *
     * @return bool
     */
    public function isResolved(string $requestId): bool
    {
        $request = $this->store->get($requestId);

        if ($request === null) {
            return false;
        }

        return !$request->isPending();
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
     * Sets the callback for when approval is requested.
     *
     * @param callable $callback Function(ApprovalRequest): void
     *
     * @return self
     */
    public function onRequest(callable $callback): self
    {
        $this->onRequestCallback = $callback;

        return $this;
    }

    /**
     * Sets the resolver callback.
     *
     * @param callable $callback Function(ApprovalRequest): ?bool
     *
     * @return self
     */
    public function setResolver(callable $callback): self
    {
        $this->resolverCallback = $callback;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function setTimeout(int $seconds): void
    {
        $this->timeout = max(1, $seconds);
    }

    /**
     * Gets the timeout.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Sets whether to block until resolution.
     *
     * @param bool $blocking Whether to block
     *
     * @return self
     */
    public function setBlocking(bool $blocking): self
    {
        $this->blocking = $blocking;

        return $this;
    }

    /**
     * Checks if handler is blocking.
     *
     * @return bool
     */
    public function isBlocking(): bool
    {
        return $this->blocking;
    }

    /**
     * Sets the polling interval.
     *
     * @param int $milliseconds Interval in milliseconds
     *
     * @return self
     */
    public function setPollInterval(int $milliseconds): self
    {
        $this->pollIntervalMs = max(10, $milliseconds);

        return $this;
    }

    /**
     * Gets the store.
     *
     * @return ApprovalStoreInterface
     */
    public function getStore(): ApprovalStoreInterface
    {
        return $this->store;
    }

    /**
     * Gets all pending requests.
     *
     * @return ApprovalRequest[]
     */
    public function getPendingRequests(): array
    {
        return array_filter(
            $this->store->all(),
            fn(ApprovalRequest $r) => $r->isPending()
        );
    }

    /**
     * Processes expired requests.
     *
     * @return array Results of processing
     */
    public function processExpired(): array
    {
        return $this->timeoutHandler->processExpiredRequests($this->store);
    }

    /**
     * Waits for a request to be resolved.
     *
     * @param ApprovalRequest $request The request to wait for
     *
     * @return bool True if approved, false if rejected
     *
     * @throws TimeoutException If request times out
     */
    private function waitForResolution(ApprovalRequest $request): bool
    {
        $startTime = microtime(true);
        $timeoutSeconds = $request->getTimeout() ?: $this->timeout;

        while (true) {
            $elapsed = microtime(true) - $startTime;

            if ($elapsed >= $timeoutSeconds) {
                $this->store->remove($request->getId());
                throw TimeoutException::approvalTimeout($request->getId(), $timeoutSeconds);
            }

            // Check if resolved externally
            $stored = $this->store->get($request->getId());
            if ($stored !== null) {
                if ($stored->isApproved()) {
                    $this->store->remove($request->getId());
                    return true;
                }
                if ($stored->isRejected()) {
                    $this->store->remove($request->getId());
                    return false;
                }
            }

            // Use resolver callback if available
            if ($this->resolverCallback !== null) {
                $result = ($this->resolverCallback)($request);

                if ($result === true) {
                    $this->resolveApproved($request->getId());
                    $this->store->remove($request->getId());
                    return true;
                }

                if ($result === false) {
                    $this->resolveRejected($request->getId());
                    $this->store->remove($request->getId());
                    return false;
                }
            }

            usleep($this->pollIntervalMs * 1000);
        }
    }
}
