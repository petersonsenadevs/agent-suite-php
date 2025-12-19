<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Exceptions\RateLimitException;

/**
 * Middleware for rate limiting requests.
 *
 * Implements a sliding window rate limiter to prevent
 * exceeding application-level rate limits.
 *
 * @package AgentPHP\Middleware
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    /**
     * @var int Maximum requests allowed in window
     */
    private int $maxRequests;

    /**
     * @var int Window size in seconds
     */
    private int $windowSeconds;

    /**
     * @var array Request timestamps per key
     */
    private array $requests = [];

    /**
     * @var callable|null Key generator function
     */
    private $keyGenerator = null;

    /**
     * @var bool Whether to wait instead of throwing
     */
    private bool $waitOnLimit;

    /**
     * Creates a new RateLimitMiddleware instance.
     *
     * @param int  $maxRequests   Maximum requests per window
     * @param int  $windowSeconds Window size in seconds
     * @param bool $waitOnLimit   Whether to wait when rate limited
     */
    public function __construct(
        int $maxRequests = 60,
        int $windowSeconds = 60,
        bool $waitOnLimit = false
    ) {
        $this->maxRequests = max(1, $maxRequests);
        $this->windowSeconds = max(1, $windowSeconds);
        $this->waitOnLimit = $waitOnLimit;
    }

    /**
     * Creates a rate limiter for requests per minute.
     *
     * @param int $requestsPerMinute Max requests per minute
     *
     * @return self
     */
    public static function perMinute(int $requestsPerMinute): self
    {
        return new self($requestsPerMinute, 60);
    }

    /**
     * Creates a rate limiter for requests per second.
     *
     * @param int $requestsPerSecond Max requests per second
     *
     * @return self
     */
    public static function perSecond(int $requestsPerSecond): self
    {
        return new self($requestsPerSecond, 1);
    }

    /**
     * Creates a rate limiter for requests per hour.
     *
     * @param int $requestsPerHour Max requests per hour
     *
     * @return self
     */
    public static function perHour(int $requestsPerHour): self
    {
        return new self($requestsPerHour, 3600);
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        $key = $this->getKey($request);

        $this->cleanupOldRequests($key);

        $currentCount = $this->getCurrentCount($key);

        if ($currentCount >= $this->maxRequests) {
            $retryAfter = $this->getRetryAfter($key);

            if ($this->waitOnLimit && $retryAfter > 0) {
                sleep($retryAfter);
                $this->cleanupOldRequests($key);
            } else {
                throw RateLimitException::appLimit(
                    $this->maxRequests,
                    $currentCount,
                    $retryAfter
                );
            }
        }

        $this->recordRequest($key);

        return $next($request);
    }

    /**
     * Gets the rate limit key for a request.
     *
     * @param Request $request The request
     *
     * @return string The key
     */
    private function getKey(Request $request): string
    {
        if ($this->keyGenerator !== null) {
            return ($this->keyGenerator)($request);
        }

        // Default: use provider + model as key
        return sprintf(
            '%s:%s',
            $request->getProvider() ?? 'default',
            $request->getModel() ?? 'default'
        );
    }

    /**
     * Cleans up old requests outside the window.
     *
     * @param string $key The rate limit key
     *
     * @return void
     */
    private function cleanupOldRequests(string $key): void
    {
        $cutoff = microtime(true) - $this->windowSeconds;

        if (!isset($this->requests[$key])) {
            $this->requests[$key] = [];
            return;
        }

        $this->requests[$key] = array_filter(
            $this->requests[$key],
            fn($timestamp) => $timestamp > $cutoff
        );
    }

    /**
     * Gets the current request count for a key.
     *
     * @param string $key The rate limit key
     *
     * @return int
     */
    private function getCurrentCount(string $key): int
    {
        return count($this->requests[$key] ?? []);
    }

    /**
     * Records a request.
     *
     * @param string $key The rate limit key
     *
     * @return void
     */
    private function recordRequest(string $key): void
    {
        if (!isset($this->requests[$key])) {
            $this->requests[$key] = [];
        }

        $this->requests[$key][] = microtime(true);
    }

    /**
     * Gets the seconds until a slot is available.
     *
     * @param string $key The rate limit key
     *
     * @return int Seconds to wait
     */
    private function getRetryAfter(string $key): int
    {
        if (empty($this->requests[$key])) {
            return 0;
        }

        $oldestRequest = min($this->requests[$key]);
        $availableAt = $oldestRequest + $this->windowSeconds;
        $waitTime = $availableAt - microtime(true);

        return max(1, (int) ceil($waitTime));
    }

    /**
     * Sets a custom key generator.
     *
     * @param callable $generator Function(Request): string
     *
     * @return self
     */
    public function setKeyGenerator(callable $generator): self
    {
        $this->keyGenerator = $generator;

        return $this;
    }

    /**
     * Sets whether to wait when rate limited.
     *
     * @param bool $wait Whether to wait
     *
     * @return self
     */
    public function setWaitOnLimit(bool $wait): self
    {
        $this->waitOnLimit = $wait;

        return $this;
    }

    /**
     * Gets the remaining requests for a key.
     *
     * @param string $key The rate limit key
     *
     * @return int Remaining requests
     */
    public function getRemaining(string $key): int
    {
        $this->cleanupOldRequests($key);

        return max(0, $this->maxRequests - $this->getCurrentCount($key));
    }

    /**
     * Resets the rate limit for a key.
     *
     * @param string $key The rate limit key
     *
     * @return self
     */
    public function reset(string $key): self
    {
        unset($this->requests[$key]);

        return $this;
    }

    /**
     * Resets all rate limits.
     *
     * @return self
     */
    public function resetAll(): self
    {
        $this->requests = [];

        return $this;
    }

    /**
     * Gets the maximum requests.
     *
     * @return int
     */
    public function getMaxRequests(): int
    {
        return $this->maxRequests;
    }

    /**
     * Gets the window size in seconds.
     *
     * @return int
     */
    public function getWindowSeconds(): int
    {
        return $this->windowSeconds;
    }

    /**
     * Gets all current request counts.
     *
     * @return array<string, int>
     */
    public function getAllCounts(): array
    {
        $counts = [];

        foreach ($this->requests as $key => $timestamps) {
            $this->cleanupOldRequests($key);
            $counts[$key] = count($this->requests[$key] ?? []);
        }

        return $counts;
    }
}
