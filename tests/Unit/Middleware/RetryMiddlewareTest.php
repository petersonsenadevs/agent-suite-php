<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\Middleware\RetryMiddleware;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\RetryMiddleware
 */
class RetryMiddlewareTest extends TestCase
{
    public function testConstruction(): void
    {
        $middleware = new RetryMiddleware();

        $this->assertSame(3, $middleware->getMaxRetries());
        $this->assertSame(1000, $middleware->getInitialDelayMs());
        $this->assertSame(2.0, $middleware->getMultiplier());
    }

    public function testConstructionWithCustomValues(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 5,
            initialDelayMs: 500,
            multiplier: 3.0
        );

        $this->assertSame(5, $middleware->getMaxRetries());
        $this->assertSame(500, $middleware->getInitialDelayMs());
        $this->assertSame(3.0, $middleware->getMultiplier());
    }

    public function testWithDefaults(): void
    {
        $middleware = RetryMiddleware::withDefaults(5);

        $this->assertSame(5, $middleware->getMaxRetries());
    }

    public function testSuccessfulRequestNoRetry(): void
    {
        $middleware = new RetryMiddleware(maxRetries: 3);
        $request = Request::fromString('Hello');

        $attempts = 0;
        $response = $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            return Response::text('Success');
        });

        $this->assertSame(1, $attempts);
        $this->assertSame('Success', $response->getContent());
    }

    public function testRetriesOnRateLimitException(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 3,
            initialDelayMs: 1, // Very short for testing
            useJitter: false
        );
        $request = Request::fromString('Hello');

        $attempts = 0;
        $response = $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts < 3) {
                throw RateLimitException::appLimit(60, 60, 1);
            }

            return Response::text('Success after retry');
        });

        $this->assertSame(3, $attempts);
        $this->assertSame('Success after retry', $response->getContent());
    }

    public function testRetriesOnTimeoutException(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 1,
            useJitter: false
        );
        $request = Request::fromString('Hello');

        $attempts = 0;
        $response = $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts < 2) {
                throw new TimeoutException('Timeout');
            }

            return Response::text('Success');
        });

        $this->assertSame(2, $attempts);
    }

    public function testRetriesOnProviderException(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 1,
            useJitter: false
        );
        $request = Request::fromString('Hello');

        $attempts = 0;
        $response = $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts < 2) {
                throw new ProviderException('Server error', 500);
            }

            return Response::text('Success');
        });

        $this->assertSame(2, $attempts);
    }

    public function testDoesNotRetryNonRetryableException(): void
    {
        $middleware = new RetryMiddleware(maxRetries: 3);
        $request = Request::fromString('Hello');

        $attempts = 0;

        $this->expectException(InvalidArgumentException::class);

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            throw new InvalidArgumentException('Not retryable');
        });

        $this->assertSame(1, $attempts);
    }

    public function testMaxRetriesExceeded(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 1,
            useJitter: false
        );
        $request = Request::fromString('Hello');

        $attempts = 0;

        $this->expectException(RateLimitException::class);

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            throw RateLimitException::appLimit(60, 60, 1);
        });

        // After the exception, verify attempts
        $this->assertSame(3, $attempts); // Initial + 2 retries
    }

    public function testOnRetryCallback(): void
    {
        $retryEvents = [];

        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 1,
            useJitter: false
        );
        $middleware->onRetry(function ($request, $exception, $attempt, $delay) use (&$retryEvents) {
            $retryEvents[] = [
                'attempt' => $attempt,
                'delay' => $delay,
                'exception_class' => get_class($exception),
            ];
        });

        $request = Request::fromString('Hello');
        $attempts = 0;

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts <= 2) {
                throw new TimeoutException('Timeout');
            }

            return Response::text('Success');
        });

        $this->assertCount(2, $retryEvents);
        $this->assertSame(1, $retryEvents[0]['attempt']);
        $this->assertSame(2, $retryEvents[1]['attempt']);
    }

    public function testAddRetryable(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 1,
            useJitter: false,
            retryableExceptions: []
        );
        $middleware->addRetryable(LogicException::class);

        $request = Request::fromString('Hello');
        $attempts = 0;

        $response = $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts < 2) {
                throw new LogicException('Logic error');
            }

            return Response::text('Success');
        });

        $this->assertSame(2, $attempts);
    }

    public function testRemoveRetryable(): void
    {
        $middleware = new RetryMiddleware(maxRetries: 3);
        $middleware->removeRetryable(TimeoutException::class);

        $request = Request::fromString('Hello');

        $this->expectException(TimeoutException::class);

        $middleware->process($request, function ($r) {
            throw new TimeoutException('Timeout');
        });
    }

    public function testExponentialBackoff(): void
    {
        // We can't easily test actual timing, but we can verify the callback receives increasing delays
        $delays = [];

        $middleware = new RetryMiddleware(
            maxRetries: 3,
            initialDelayMs: 100,
            multiplier: 2.0,
            useJitter: false
        );
        $middleware->onRetry(function ($request, $exception, $attempt, $delay) use (&$delays) {
            $delays[] = $delay;
        });

        $request = Request::fromString('Hello');
        $attempts = 0;

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts <= 3) {
                throw new TimeoutException('Timeout');
            }

            return Response::text('Success');
        });

        // Delays should be: 100, 200, 400
        $this->assertSame(100, $delays[0]);
        $this->assertSame(200, $delays[1]);
        $this->assertSame(400, $delays[2]);
    }

    public function testMaxDelayIsCapped(): void
    {
        $delays = [];

        $middleware = new RetryMiddleware(
            maxRetries: 5,
            initialDelayMs: 1000,
            multiplier: 10.0,
            maxDelayMs: 5000,
            useJitter: false
        );
        $middleware->onRetry(function ($request, $exception, $attempt, $delay) use (&$delays) {
            $delays[] = $delay;
        });

        $request = Request::fromString('Hello');
        $attempts = 0;

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts <= 3) {
                throw new TimeoutException('Timeout');
            }

            return Response::text('Success');
        });

        // All delays should be capped at 5000
        foreach ($delays as $delay) {
            $this->assertLessThanOrEqual(5000, $delay);
        }
    }

    public function testUsesRetryAfterFromRateLimitException(): void
    {
        $delays = [];

        $middleware = new RetryMiddleware(
            maxRetries: 2,
            initialDelayMs: 100,
            useJitter: false
        );
        $middleware->onRetry(function ($request, $exception, $attempt, $delay) use (&$delays) {
            $delays[] = $delay;
        });

        $request = Request::fromString('Hello');
        $attempts = 0;

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            if ($attempts < 2) {
                throw RateLimitException::providerLimit('openai', 5); // retry_after = 5 seconds
            }

            return Response::text('Success');
        });

        // Should use retry_after (5 seconds = 5000ms) instead of exponential backoff
        $this->assertSame(5000, $delays[0]);
    }

    public function testZeroMaxRetriesNoRetry(): void
    {
        $middleware = new RetryMiddleware(maxRetries: 0);
        $request = Request::fromString('Hello');

        $attempts = 0;

        $this->expectException(TimeoutException::class);

        $middleware->process($request, function ($r) use (&$attempts) {
            ++$attempts;

            throw new TimeoutException('Timeout');
        });

        $this->assertSame(1, $attempts);
    }

    public function testFluentApi(): void
    {
        $middleware = new RetryMiddleware();

        $result = $middleware
            ->onRetry(fn () => null)
            ->addRetryable(LogicException::class)
            ->removeRetryable(ProviderException::class);

        $this->assertSame($middleware, $result);
    }

    public function testMinimumValuesAreEnforced(): void
    {
        $middleware = new RetryMiddleware(
            maxRetries: -5,
            initialDelayMs: -100,
            multiplier: 0.5
        );

        $this->assertSame(0, $middleware->getMaxRetries());
        $this->assertSame(0, $middleware->getInitialDelayMs());
        $this->assertSame(1.0, $middleware->getMultiplier());
    }
}
