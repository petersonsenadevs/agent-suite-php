<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Exceptions\TimeoutException;
use Throwable;

/**
 * Middleware for automatic retry with exponential backoff.
 *
 * Retries failed requests based on configurable rules,
 * with exponential backoff and jitter for rate limiting.
 */
class RetryMiddleware implements MiddlewareInterface
{
    /** @var int Maximum number of retry attempts */
    private int $maxRetries;

    /** @var int Initial delay in milliseconds */
    private int $initialDelayMs;

    /** @var float Multiplier for exponential backoff */
    private float $multiplier;

    /** @var int Maximum delay in milliseconds */
    private int $maxDelayMs;

    /** @var bool Whether to add jitter to delays */
    private bool $useJitter;

    /** @var array Exception classes that should trigger retry */
    private array $retryableExceptions;

    /** @var callable|null Callback for retry events */
    private $onRetry;

    /**
     * Creates a new RetryMiddleware instance.
     *
     * @param int $maxRetries Maximum retry attempts
     * @param int $initialDelayMs Initial delay in milliseconds
     * @param float $multiplier Backoff multiplier
     * @param int $maxDelayMs Maximum delay in milliseconds
     * @param bool $useJitter Whether to use jitter
     * @param array $retryableExceptions Exception classes to retry
     */
    public function __construct(
        int $maxRetries = 3,
        int $initialDelayMs = 1000,
        float $multiplier = 2.0,
        int $maxDelayMs = 30000,
        bool $useJitter = true,
        array $retryableExceptions = []
    ) {
        $this->maxRetries = max(0, $maxRetries);
        $this->initialDelayMs = max(0, $initialDelayMs);
        $this->multiplier = max(1.0, $multiplier);
        $this->maxDelayMs = max($initialDelayMs, $maxDelayMs);
        $this->useJitter = $useJitter;

        $this->retryableExceptions = $retryableExceptions ?: [
            RateLimitException::class,
            TimeoutException::class,
            ProviderException::class,
        ];
    }

    /**
     * Creates a middleware with default settings.
     *
     * @param int $maxRetries Maximum retries
     */
    public static function withDefaults(int $maxRetries = 3): self
    {
        return new self($maxRetries);
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        $attempt = 0;
        $lastException = null;

        while ($attempt <= $this->maxRetries) {
            try {
                return $next($request);
            } catch (Throwable $e) {
                $lastException = $e;

                if (!$this->shouldRetry($e, $attempt)) {
                    throw $e;
                }

                ++$attempt;

                if ($attempt <= $this->maxRetries) {
                    $delay = $this->calculateDelay($e, $attempt);
                    $this->notifyRetry($request, $e, $attempt, $delay);
                    $this->sleep($delay);
                }
            }
        }

        throw $lastException;
    }

    /**
     * Sets the retry callback.
     *
     * @param callable $callback The callback (Request, Throwable, attempt, delay)
     */
    public function onRetry(callable $callback): self
    {
        $this->onRetry = $callback;

        return $this;
    }

    /**
     * Adds an exception class to the retryable list.
     *
     * @param string $exceptionClass The exception class
     */
    public function addRetryable(string $exceptionClass): self
    {
        if (!in_array($exceptionClass, $this->retryableExceptions, true)) {
            $this->retryableExceptions[] = $exceptionClass;
        }

        return $this;
    }

    /**
     * Removes an exception class from the retryable list.
     *
     * @param string $exceptionClass The exception class
     */
    public function removeRetryable(string $exceptionClass): self
    {
        $this->retryableExceptions = array_filter(
            $this->retryableExceptions,
            fn ($class) => $class !== $exceptionClass
        );

        return $this;
    }

    /**
     * Gets the maximum retries.
     */
    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    /**
     * Gets the initial delay.
     */
    public function getInitialDelayMs(): int
    {
        return $this->initialDelayMs;
    }

    /**
     * Gets the multiplier.
     */
    public function getMultiplier(): float
    {
        return $this->multiplier;
    }

    /**
     * Exports middleware configuration for serialization.
     *
     * @return array Configuration array
     */
    public function toArray(): array
    {
        return [
            'type' => 'retry',
            'max_retries' => $this->maxRetries,
            'initial_delay_ms' => $this->initialDelayMs,
            'multiplier' => $this->multiplier,
            'max_delay_ms' => $this->maxDelayMs,
            'use_jitter' => $this->useJitter,
            'retryable_exceptions' => $this->retryableExceptions,
        ];
    }

    /**
     * Determines if an exception should trigger a retry.
     *
     * @param Throwable $exception The exception
     * @param int $attempt Current attempt number
     */
    private function shouldRetry(Throwable $exception, int $attempt): bool
    {
        // No more retries available
        if ($attempt >= $this->maxRetries) {
            return false;
        }

        // Check if exception type is retryable
        foreach ($this->retryableExceptions as $retryableClass) {
            if ($exception instanceof $retryableClass) {
                // Rate limit exceptions should always be retried if they have retry-after
                if ($exception instanceof RateLimitException) {
                    return $exception->shouldRetry();
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Calculates the delay before the next retry.
     *
     * @param Throwable $exception The exception
     * @param int $attempt Attempt number (1-based)
     *
     * @return int Delay in milliseconds
     */
    private function calculateDelay(Throwable $exception, int $attempt): int
    {
        // Use Retry-After header if available
        if ($exception instanceof RateLimitException) {
            $retryAfter = $exception->getRetryAfter();

            if ($retryAfter !== null) {
                return min($retryAfter * 1000, $this->maxDelayMs);
            }
        }

        // Calculate exponential backoff
        $delay = (int) ($this->initialDelayMs * pow($this->multiplier, $attempt - 1));
        $delay = min($delay, $this->maxDelayMs);

        // Add jitter
        if ($this->useJitter) {
            $jitter = random_int(0, (int) ($delay * 0.25));
            $delay += $jitter;
        }

        return $delay;
    }

    /**
     * Notifies about a retry attempt.
     *
     * @param Request $request The request
     * @param Throwable $exception The exception
     * @param int $attempt Attempt number
     * @param int $delay Delay in milliseconds
     */
    private function notifyRetry(Request $request, Throwable $exception, int $attempt, int $delay): void
    {
        if ($this->onRetry !== null) {
            ($this->onRetry)($request, $exception, $attempt, $delay);
        }
    }

    /**
     * Sleeps for the specified duration.
     *
     * @param int $milliseconds Sleep duration in milliseconds
     */
    private function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
