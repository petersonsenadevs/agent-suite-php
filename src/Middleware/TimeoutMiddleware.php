<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Exceptions\TimeoutException;

/**
 * Middleware for enforcing request timeouts.
 *
 * Monitors request duration and throws TimeoutException
 * if the configured timeout is exceeded.
 *
 * Note: This middleware works best with async operations.
 * For HTTP timeouts, configure the HTTP client directly.
 */
class TimeoutMiddleware implements MiddlewareInterface
{
    /** @var int Timeout in seconds */
    private int $timeoutSeconds;

    /** @var callable|null Timeout callback */
    private $onTimeout;

    /**
     * Creates a new TimeoutMiddleware instance.
     *
     * @param int $timeoutSeconds Timeout in seconds
     */
    public function __construct(int $timeoutSeconds = 30)
    {
        $this->timeoutSeconds = max(1, $timeoutSeconds);
    }

    /**
     * Creates a middleware with the specified timeout.
     *
     * @param int $seconds Timeout in seconds
     */
    public static function seconds(int $seconds): self
    {
        return new self($seconds);
    }

    /**
     * Creates a middleware with timeout in minutes.
     *
     * @param int $minutes Timeout in minutes
     */
    public static function minutes(int $minutes): self
    {
        return new self($minutes * 60);
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        $startTime = microtime(true);

        // Store original timeout for restoration
        $originalTimeout = ini_get('max_execution_time');

        // Set alarm for timeout (Unix only)
        $hasAlarm = function_exists('pcntl_alarm');
        $hasSignal = function_exists('pcntl_signal');

        if ($hasAlarm && $hasSignal) {
            $this->setupTimeoutHandler($request);
            pcntl_alarm($this->timeoutSeconds);
        }

        try {
            $response = $next($request);

            // Check if we exceeded the timeout
            $elapsed = microtime(true) - $startTime;

            if ($elapsed > $this->timeoutSeconds) {
                $this->handleTimeout($request, $elapsed);
            }

            return $response;
        } finally {
            // Reset alarm
            if ($hasAlarm) {
                pcntl_alarm(0);
            }
        }
    }

    /**
     * Sets the timeout callback.
     *
     * @param callable $callback Function(Request, elapsed)
     */
    public function onTimeout(callable $callback): self
    {
        $this->onTimeout = $callback;

        return $this;
    }

    /**
     * Gets the timeout in seconds.
     */
    public function getTimeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    /**
     * Sets the timeout in seconds.
     *
     * @param int $seconds Timeout in seconds
     */
    public function setTimeoutSeconds(int $seconds): self
    {
        $this->timeoutSeconds = max(1, $seconds);

        return $this;
    }

    /**
     * Exports middleware configuration for serialization.
     *
     * @return array Configuration array
     */
    public function toArray(): array
    {
        return [
            'type' => 'timeout',
            'timeout_seconds' => $this->timeoutSeconds,
        ];
    }

    /**
     * Sets up the timeout signal handler.
     *
     * @param Request $request The request
     */
    private function setupTimeoutHandler(Request $request): void
    {
        pcntl_signal(SIGALRM, function () use ($request) {
            $this->handleTimeout($request, $this->timeoutSeconds);
        });
    }

    /**
     * Handles a timeout.
     *
     * @param Request $request The request
     * @param float $elapsed Time elapsed in seconds
     *
     * @throws TimeoutException
     */
    private function handleTimeout(Request $request, float $elapsed): void
    {
        if ($this->onTimeout !== null) {
            ($this->onTimeout)($request, $elapsed);
        }

        throw new TimeoutException(
            sprintf('Request timed out after %.2f seconds (limit: %d)', $elapsed, $this->timeoutSeconds),
            TimeoutException::CODE_REQUEST,
            null,
            [
                'timeout' => $this->timeoutSeconds,
                'elapsed' => $elapsed,
                'provider' => $request->getProvider(),
                'model' => $request->getModel(),
            ],
            $this->timeoutSeconds
        );
    }
}
