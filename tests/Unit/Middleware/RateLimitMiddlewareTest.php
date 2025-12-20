<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\RateLimitException;
use AgentPHP\Middleware\RateLimitMiddleware;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\RateLimitMiddleware
 */
class RateLimitMiddlewareTest extends TestCase
{
    public function testConstruction(): void
    {
        $middleware = new RateLimitMiddleware();

        $this->assertSame(60, $middleware->getMaxRequests());
        $this->assertSame(60, $middleware->getWindowSeconds());
    }

    public function testConstructionWithCustomValues(): void
    {
        $middleware = new RateLimitMiddleware(
            maxRequests: 100,
            windowSeconds: 120
        );

        $this->assertSame(100, $middleware->getMaxRequests());
        $this->assertSame(120, $middleware->getWindowSeconds());
    }

    public function testPerMinute(): void
    {
        $middleware = RateLimitMiddleware::perMinute(30);

        $this->assertSame(30, $middleware->getMaxRequests());
        $this->assertSame(60, $middleware->getWindowSeconds());
    }

    public function testPerSecond(): void
    {
        $middleware = RateLimitMiddleware::perSecond(5);

        $this->assertSame(5, $middleware->getMaxRequests());
        $this->assertSame(1, $middleware->getWindowSeconds());
    }

    public function testPerHour(): void
    {
        $middleware = RateLimitMiddleware::perHour(1000);

        $this->assertSame(1000, $middleware->getMaxRequests());
        $this->assertSame(3600, $middleware->getWindowSeconds());
    }

    public function testRequestsWithinLimit(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 3, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        // Should allow 3 requests
        for ($i = 0; $i < 3; ++$i) {
            $result = $middleware->process($request, fn ($r) => $response);
            $this->assertSame('Response', $result->getContent());
        }
    }

    public function testExceedingLimitThrowsException(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 2, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        // Allow 2 requests
        $middleware->process($request, fn ($r) => $response);
        $middleware->process($request, fn ($r) => $response);

        // 3rd request should throw
        $this->expectException(RateLimitException::class);
        $middleware->process($request, fn ($r) => $response);
    }

    public function testDifferentKeysHaveSeparateLimits(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 60);

        $request1 = Request::fromString('Hello')->withProvider('openai')->withModel('gpt-4');
        $request2 = Request::fromString('Hello')->withProvider('anthropic')->withModel('claude');
        $response = Response::text('Response');

        // Each key should have its own limit
        $middleware->process($request1, fn ($r) => $response);
        $middleware->process($request2, fn ($r) => $response);

        // Second request to same key should fail
        $this->expectException(RateLimitException::class);
        $middleware->process($request1, fn ($r) => $response);
    }

    public function testCustomKeyGenerator(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 60);
        $middleware->setKeyGenerator(fn (Request $r) => 'global');

        $request1 = Request::fromString('Hello')->withProvider('openai');
        $request2 = Request::fromString('Hello')->withProvider('anthropic');
        $response = Response::text('Response');

        // First request succeeds
        $middleware->process($request1, fn ($r) => $response);

        // Second request should fail (same key due to custom generator)
        $this->expectException(RateLimitException::class);
        $middleware->process($request2, fn ($r) => $response);
    }

    public function testGetRemaining(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 3, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        $this->assertSame(3, $middleware->getRemaining('test:default'));

        $middleware->process($request, fn ($r) => $response);
        $this->assertSame(2, $middleware->getRemaining('test:default'));

        $middleware->process($request, fn ($r) => $response);
        $this->assertSame(1, $middleware->getRemaining('test:default'));
    }

    public function testReset(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        $middleware->process($request, fn ($r) => $response);

        // Reset the key
        $result = $middleware->reset('test:default');
        $this->assertSame($middleware, $result);

        // Should be able to make request again
        $middleware->process($request, fn ($r) => $response);
        $this->assertTrue(true); // If we got here, reset worked
    }

    public function testResetAll(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 60);

        $request1 = Request::fromString('Hello')->withProvider('openai');
        $request2 = Request::fromString('Hello')->withProvider('anthropic');
        $response = Response::text('Response');

        $middleware->process($request1, fn ($r) => $response);
        $middleware->process($request2, fn ($r) => $response);

        $result = $middleware->resetAll();
        $this->assertSame($middleware, $result);

        // Both should work again
        $middleware->process($request1, fn ($r) => $response);
        $middleware->process($request2, fn ($r) => $response);
        $this->assertTrue(true);
    }

    public function testGetAllCounts(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 10, windowSeconds: 60);

        $request1 = Request::fromString('Hello')->withProvider('openai')->withModel('gpt-4');
        $request2 = Request::fromString('Hello')->withProvider('anthropic')->withModel('claude');
        $response = Response::text('Response');

        $middleware->process($request1, fn ($r) => $response);
        $middleware->process($request1, fn ($r) => $response);
        $middleware->process($request2, fn ($r) => $response);

        $counts = $middleware->getAllCounts();

        $this->assertSame(2, $counts['openai:gpt-4']);
        $this->assertSame(1, $counts['anthropic:claude']);
    }

    public function testSetWaitOnLimit(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 1);

        $result = $middleware->setWaitOnLimit(true);
        $this->assertSame($middleware, $result);

        // Note: Actually testing wait behavior is difficult without mocking time
        // The setWaitOnLimit method stores the value for use in process()
    }

    public function testExceptionContainsRetryAfter(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 1, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        $middleware->process($request, fn ($r) => $response);

        try {
            $middleware->process($request, fn ($r) => $response);
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertGreaterThan(0, $e->getRetryAfter());
            $this->assertLessThanOrEqual(60, $e->getRetryAfter());
        }
    }

    public function testMinimumValuesAreEnforced(): void
    {
        $middleware = new RateLimitMiddleware(
            maxRequests: -5,
            windowSeconds: -10
        );

        $this->assertSame(1, $middleware->getMaxRequests());
        $this->assertSame(1, $middleware->getWindowSeconds());
    }

    public function testDefaultKeyUsedWhenNoProviderOrModel(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 10, windowSeconds: 60);

        $request = Request::fromString('Hello');
        $response = Response::text('Response');

        $middleware->process($request, fn ($r) => $response);

        $counts = $middleware->getAllCounts();
        $this->assertArrayHasKey('default:default', $counts);
        $this->assertSame(1, $counts['default:default']);
    }

    public function testFluentApi(): void
    {
        $middleware = new RateLimitMiddleware();

        $result = $middleware
            ->setKeyGenerator(fn ($r) => 'test')
            ->setWaitOnLimit(true)
            ->reset('test')
            ->resetAll();

        $this->assertSame($middleware, $result);
    }

    public function testRateLimitExceptionHasCorrectDetails(): void
    {
        $middleware = new RateLimitMiddleware(maxRequests: 2, windowSeconds: 60);

        $request = Request::fromString('Hello')->withProvider('test');
        $response = Response::text('Response');

        $middleware->process($request, fn ($r) => $response);
        $middleware->process($request, fn ($r) => $response);

        try {
            $middleware->process($request, fn ($r) => $response);
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(2, $e->getLimit());
            $this->assertSame(2, $e->getCurrent());
            $this->assertTrue($e->shouldRetry());
        }
    }
}
