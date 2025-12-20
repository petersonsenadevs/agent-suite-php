<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\Middleware\TimeoutMiddleware;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Middleware\TimeoutMiddleware
 */
class TimeoutMiddlewareTest extends TestCase
{
    public function testConstruction(): void
    {
        $middleware = new TimeoutMiddleware();

        $this->assertSame(30, $middleware->getTimeoutSeconds());
    }

    public function testConstructionWithCustomTimeout(): void
    {
        $middleware = new TimeoutMiddleware(60);

        $this->assertSame(60, $middleware->getTimeoutSeconds());
    }

    public function testSeconds(): void
    {
        $middleware = TimeoutMiddleware::seconds(45);

        $this->assertSame(45, $middleware->getTimeoutSeconds());
    }

    public function testMinutes(): void
    {
        $middleware = TimeoutMiddleware::minutes(2);

        $this->assertSame(120, $middleware->getTimeoutSeconds());
    }

    public function testMinimumTimeoutIsOne(): void
    {
        $middleware = new TimeoutMiddleware(0);
        $this->assertSame(1, $middleware->getTimeoutSeconds());

        $middleware = new TimeoutMiddleware(-10);
        $this->assertSame(1, $middleware->getTimeoutSeconds());
    }

    public function testSuccessfulRequestWithinTimeout(): void
    {
        $middleware = TimeoutMiddleware::seconds(5);

        $request = Request::fromString('Hello');
        $response = $middleware->process($request, function ($r) {
            return Response::text('Response');
        });

        $this->assertSame('Response', $response->getContent());
    }

    public function testTimeoutDetectedAfterExecution(): void
    {
        $middleware = TimeoutMiddleware::seconds(1);
        $middleware->setTimeoutSeconds(1);

        $request = Request::fromString('Hello')
            ->withProvider('test')
            ->withModel('model');

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('timed out');

        $middleware->process($request, function ($r) {
            // Simulate slow operation
            sleep(2);

            return Response::text('Response');
        });
    }

    public function testOnTimeoutCallback(): void
    {
        $callbackInvoked = false;
        $callbackRequest = null;
        $callbackElapsed = null;

        $middleware = TimeoutMiddleware::seconds(1);
        $middleware->onTimeout(function ($request, $elapsed) use (&$callbackInvoked, &$callbackRequest, &$callbackElapsed) {
            $callbackInvoked = true;
            $callbackRequest = $request;
            $callbackElapsed = $elapsed;
        });

        $request = Request::fromString('Hello');

        try {
            $middleware->process($request, function ($r) {
                sleep(2);

                return Response::text('Response');
            });
        } catch (TimeoutException $e) {
            // Expected
        }

        $this->assertTrue($callbackInvoked);
        $this->assertSame($request, $callbackRequest);
        $this->assertGreaterThanOrEqual(1, $callbackElapsed);
    }

    public function testTimeoutExceptionContainsDetails(): void
    {
        $middleware = TimeoutMiddleware::seconds(1);

        $request = Request::fromString('Hello')
            ->withProvider('openai')
            ->withModel('gpt-4');

        try {
            $middleware->process($request, function ($r) {
                sleep(2);

                return Response::text('Response');
            });
            $this->fail('Expected TimeoutException');
        } catch (TimeoutException $e) {
            $context = $e->getContext();

            $this->assertSame(1, $context['timeout']);
            $this->assertGreaterThanOrEqual(1, $context['elapsed']);
            $this->assertSame('openai', $context['provider']);
            $this->assertSame('gpt-4', $context['model']);
            $this->assertSame(1, $e->getTimeout());
        }
    }

    public function testSetTimeoutSeconds(): void
    {
        $middleware = new TimeoutMiddleware();

        $result = $middleware->setTimeoutSeconds(90);

        $this->assertSame($middleware, $result);
        $this->assertSame(90, $middleware->getTimeoutSeconds());
    }

    public function testSetTimeoutSecondsMinimum(): void
    {
        $middleware = new TimeoutMiddleware();
        $middleware->setTimeoutSeconds(-5);

        $this->assertSame(1, $middleware->getTimeoutSeconds());
    }

    public function testOnTimeoutReturnsMiddleware(): void
    {
        $middleware = new TimeoutMiddleware();

        $result = $middleware->onTimeout(fn ($r, $e) => null);

        $this->assertSame($middleware, $result);
    }

    public function testFluentApi(): void
    {
        $middleware = TimeoutMiddleware::seconds(30)
            ->setTimeoutSeconds(60)
            ->onTimeout(fn ($r, $e) => null);

        $this->assertSame(60, $middleware->getTimeoutSeconds());
    }

    public function testNoTimeoutForFastRequests(): void
    {
        $middleware = TimeoutMiddleware::seconds(10);

        $request = Request::fromString('Hello');
        $response = $middleware->process($request, function ($r) {
            // Fast operation
            return Response::text('Fast response');
        });

        $this->assertSame('Fast response', $response->getContent());
    }

    public function testMultipleRequestsWithSameMiddleware(): void
    {
        $middleware = TimeoutMiddleware::seconds(5);

        $request1 = Request::fromString('First');
        $request2 = Request::fromString('Second');

        $response1 = $middleware->process($request1, fn ($r) => Response::text('Response 1'));
        $response2 = $middleware->process($request2, fn ($r) => Response::text('Response 2'));

        $this->assertSame('Response 1', $response1->getContent());
        $this->assertSame('Response 2', $response2->getContent());
    }

    public function testExceptionFromHandlerIsNotCaughtAsTimeout(): void
    {
        $middleware = TimeoutMiddleware::seconds(30);

        $request = Request::fromString('Hello');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Test error');

        $middleware->process($request, function ($r) {
            throw new InvalidArgumentException('Test error');
        });
    }

    public function testTimeoutExceptionCode(): void
    {
        $middleware = TimeoutMiddleware::seconds(1);

        $request = Request::fromString('Hello');

        try {
            $middleware->process($request, function ($r) {
                sleep(2);

                return Response::text('Response');
            });
            $this->fail('Expected TimeoutException');
        } catch (TimeoutException $e) {
            $this->assertSame(TimeoutException::CODE_REQUEST, $e->getCode());
        }
    }
}
