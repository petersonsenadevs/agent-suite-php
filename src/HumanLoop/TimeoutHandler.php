<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Exceptions\TimeoutException;

/**
 * Handles approval request timeouts.
 *
 * Provides functionality for monitoring and processing expired
 * approval requests, with configurable timeout behaviors.
 *
 * @package AgentPHP\HumanLoop
 */
class TimeoutHandler
{
    /**
     * Timeout action constants.
     */
    public const ACTION_REJECT = 'reject';
    public const ACTION_APPROVE = 'approve';
    public const ACTION_THROW = 'throw';
    public const ACTION_CALLBACK = 'callback';

    /**
     * @var string Default action when timeout occurs
     */
    private string $defaultAction = self::ACTION_THROW;

    /**
     * @var callable|null Callback for timeout events
     */
    private $onTimeoutCallback = null;

    /**
     * @var callable|null Custom timeout handler
     */
    private $customHandler = null;

    /**
     * @var array Per-type timeout configurations
     */
    private array $typeConfigs = [];

    /**
     * @var int Check interval in milliseconds
     */
    private int $checkIntervalMs = 1000;

    /**
     * Creates a new TimeoutHandler instance.
     *
     * @param string $defaultAction Default timeout action
     */
    public function __construct(string $defaultAction = self::ACTION_THROW)
    {
        $this->defaultAction = $defaultAction;
    }

    /**
     * Creates a handler that rejects on timeout.
     *
     * @return self
     */
    public static function rejectOnTimeout(): self
    {
        return new self(self::ACTION_REJECT);
    }

    /**
     * Creates a handler that approves on timeout.
     *
     * @return self
     */
    public static function approveOnTimeout(): self
    {
        return new self(self::ACTION_APPROVE);
    }

    /**
     * Creates a handler that throws on timeout.
     *
     * @return self
     */
    public static function throwOnTimeout(): self
    {
        return new self(self::ACTION_THROW);
    }

    /**
     * Handles a timeout for an approval request.
     *
     * @param ApprovalRequest $request The request that timed out
     *
     * @return ApprovalRequest The updated request
     *
     * @throws TimeoutException If action is throw
     */
    public function handleTimeout(ApprovalRequest $request): ApprovalRequest
    {
        // Trigger callback first
        if ($this->onTimeoutCallback !== null) {
            ($this->onTimeoutCallback)($request);
        }

        // Use custom handler if set
        if ($this->customHandler !== null) {
            return ($this->customHandler)($request);
        }

        // Get action for this request type
        $action = $this->getActionForType($request->getType());

        switch ($action) {
            case self::ACTION_APPROVE:
                return $request->approve();

            case self::ACTION_REJECT:
                return $request->reject()->withMetadata([
                    'timeout_rejected' => true,
                    'timeout_at' => time(),
                ]);

            case self::ACTION_CALLBACK:
                if ($this->onTimeoutCallback !== null) {
                    ($this->onTimeoutCallback)($request);
                }
                return $request->timeout();

            case self::ACTION_THROW:
            default:
                throw TimeoutException::approvalTimeout(
                    $request->getId(),
                    $request->getTimeout()
                );
        }
    }

    /**
     * Processes all expired requests in a store.
     *
     * @param ApprovalStoreInterface $store The store to process
     *
     * @return array Array of processed requests with results
     */
    public function processExpiredRequests(ApprovalStoreInterface $store): array
    {
        $results = [];
        $expired = $store->getExpired();

        foreach ($expired as $request) {
            try {
                $processed = $this->handleTimeout($request);
                $store->remove($request->getId());
                $results[] = [
                    'request' => $processed,
                    'action' => $this->getActionForType($request->getType()),
                    'success' => true,
                ];
            } catch (TimeoutException $e) {
                $store->remove($request->getId());
                $results[] = [
                    'request' => $request->timeout(),
                    'action' => self::ACTION_THROW,
                    'success' => false,
                    'exception' => $e,
                ];
            }
        }

        return $results;
    }

    /**
     * Waits for a request to be resolved or timeout.
     *
     * @param ApprovalRequest        $request    The request to wait for
     * @param ApprovalStoreInterface $store      The store containing the request
     * @param callable|null          $checkFn    Optional function to check for resolution
     * @param int|null               $timeoutMs  Override timeout in milliseconds
     *
     * @return ApprovalRequest The resolved request
     *
     * @throws TimeoutException If the request times out
     */
    public function waitForResolution(
        ApprovalRequest $request,
        ApprovalStoreInterface $store,
        ?callable $checkFn = null,
        ?int $timeoutMs = null
    ): ApprovalRequest {
        $startTime = microtime(true) * 1000;
        $timeout = $timeoutMs ?? ($request->getTimeout() * 1000);

        while (true) {
            $elapsed = (microtime(true) * 1000) - $startTime;

            if ($elapsed >= $timeout) {
                return $this->handleTimeout($request);
            }

            // Check if request was resolved externally
            $stored = $store->get($request->getId());
            if ($stored !== null && !$stored->isPending()) {
                return $stored;
            }

            // Use custom check function if provided
            if ($checkFn !== null) {
                $result = $checkFn($request);
                if ($result !== null) {
                    return $result;
                }
            }

            usleep($this->checkIntervalMs * 1000);
        }
    }

    /**
     * Sets the default timeout action.
     *
     * @param string $action The action to take
     *
     * @return self
     */
    public function setDefaultAction(string $action): self
    {
        $this->validateAction($action);
        $this->defaultAction = $action;

        return $this;
    }

    /**
     * Gets the default timeout action.
     *
     * @return string
     */
    public function getDefaultAction(): string
    {
        return $this->defaultAction;
    }

    /**
     * Sets timeout action for a specific request type.
     *
     * @param string $type   The request type
     * @param string $action The action to take
     *
     * @return self
     */
    public function setActionForType(string $type, string $action): self
    {
        $this->validateAction($action);
        $this->typeConfigs[$type] = $action;

        return $this;
    }

    /**
     * Gets the action for a specific request type.
     *
     * @param string $type The request type
     *
     * @return string
     */
    public function getActionForType(string $type): string
    {
        return $this->typeConfigs[$type] ?? $this->defaultAction;
    }

    /**
     * Sets the timeout callback.
     *
     * @param callable $callback The callback function
     *
     * @return self
     */
    public function onTimeout(callable $callback): self
    {
        $this->onTimeoutCallback = $callback;

        return $this;
    }

    /**
     * Sets a custom timeout handler.
     *
     * The handler receives the ApprovalRequest and should return
     * an updated ApprovalRequest.
     *
     * @param callable $handler Function(ApprovalRequest): ApprovalRequest
     *
     * @return self
     */
    public function setCustomHandler(callable $handler): self
    {
        $this->customHandler = $handler;

        return $this;
    }

    /**
     * Sets the check interval for waiting.
     *
     * @param int $milliseconds The interval in milliseconds
     *
     * @return self
     */
    public function setCheckInterval(int $milliseconds): self
    {
        $this->checkIntervalMs = max(10, $milliseconds);

        return $this;
    }

    /**
     * Gets the check interval.
     *
     * @return int
     */
    public function getCheckInterval(): int
    {
        return $this->checkIntervalMs;
    }

    /**
     * Checks if a request has timed out.
     *
     * @param ApprovalRequest $request The request to check
     *
     * @return bool
     */
    public function isTimedOut(ApprovalRequest $request): bool
    {
        return $request->isExpired();
    }

    /**
     * Gets the remaining time for a request.
     *
     * @param ApprovalRequest $request The request to check
     *
     * @return int Remaining time in seconds (0 if expired)
     */
    public function getRemainingTime(ApprovalRequest $request): int
    {
        return $request->getRemainingTime();
    }

    /**
     * Validates a timeout action.
     *
     * @param string $action The action to validate
     *
     * @throws \InvalidArgumentException If action is invalid
     */
    private function validateAction(string $action): void
    {
        $valid = [
            self::ACTION_REJECT,
            self::ACTION_APPROVE,
            self::ACTION_THROW,
            self::ACTION_CALLBACK,
        ];

        if (!in_array($action, $valid, true)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid timeout action: %s. Valid actions: %s', $action, implode(', ', $valid))
            );
        }
    }
}
