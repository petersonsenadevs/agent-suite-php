<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\Pipeline;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \AgentPHP\Middleware\Pipeline
 */
class PipelineTest extends TestCase
{
    public function testConstruction(): void
    {
        $pipeline = new Pipeline();

        $this->assertTrue($pipeline->isEmpty());
        $this->assertSame(0, $pipeline->count());
    }

    public function testConstructionWithMiddlewares(): void
    {
        $middleware1 = $this->createPassthroughMiddleware();
        $middleware2 = $this->createPassthroughMiddleware();

        $pipeline = new Pipeline([$middleware1, $middleware2]);

        $this->assertFalse($pipeline->isEmpty());
        $this->assertSame(2, $pipeline->count());
    }

    public function testCreate(): void
    {
        $pipeline = Pipeline::create();

        $this->assertInstanceOf(Pipeline::class, $pipeline);
        $this->assertTrue($pipeline->isEmpty());
    }

    public function testPipe(): void
    {
        $pipeline = new Pipeline();
        $middleware = $this->createPassthroughMiddleware();

        $result = $pipeline->pipe($middleware);

        $this->assertSame($pipeline, $result);
        $this->assertSame(1, $pipeline->count());
    }

    public function testThrough(): void
    {
        $pipeline = new Pipeline();
        $middleware1 = $this->createPassthroughMiddleware();
        $middleware2 = $this->createPassthroughMiddleware();

        $result = $pipeline->through([$middleware1, $middleware2]);

        $this->assertSame($pipeline, $result);
        $this->assertSame(2, $pipeline->count());
    }

    public function testPrepend(): void
    {
        $firstMiddleware = $this->createMiddlewareWithId('first');
        $secondMiddleware = $this->createMiddlewareWithId('second');

        $pipeline = new Pipeline();
        $pipeline->pipe($secondMiddleware);
        $pipeline->prepend($firstMiddleware);

        $middlewares = $pipeline->getMiddlewares();
        $this->assertSame($firstMiddleware, $middlewares[0]);
        $this->assertSame($secondMiddleware, $middlewares[1]);
    }

    public function testThen(): void
    {
        $called = false;
        $pipeline = new Pipeline();

        $result = $pipeline->then(function (Request $request) use (&$called) {
            $called = true;

            return $this->createMockResponse();
        });

        $this->assertSame($pipeline, $result);
    }

    public function testProcessWithoutCoreFails(): void
    {
        $pipeline = new Pipeline();
        $request = Request::fromString('Hello');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No core handler set');

        $pipeline->process($request);
    }

    public function testProcessWithCore(): void
    {
        $pipeline = Pipeline::create()
            ->then(function (Request $request) {
                return $this->createMockResponse('Response content');
            });

        $request = Request::fromString('Hello');
        $response = $pipeline->process($request);

        $this->assertSame('Response content', $response->getContent());
    }

    public function testProcessWithMiddleware(): void
    {
        $order = [];

        $middleware = new class($order) implements MiddlewareInterface {
            private array $order;

            public function __construct(array &$order)
            {
                $this->order = &$order;
            }

            public function process($request, callable $next)
            {
                $this->order[] = 'before';
                $response = $next($request);
                $this->order[] = 'after';

                return $response;
            }
        };

        $pipeline = Pipeline::create()
            ->pipe($middleware)
            ->then(function (Request $request) use (&$order) {
                $order[] = 'core';

                return $this->createMockResponse();
            });

        $pipeline->process(Request::fromString('Hello'));

        $this->assertSame(['before', 'core', 'after'], $order);
    }

    public function testMiddlewareOrderIsRespected(): void
    {
        $order = [];

        $middleware1 = $this->createOrderTrackingMiddleware($order, '1');
        $middleware2 = $this->createOrderTrackingMiddleware($order, '2');
        $middleware3 = $this->createOrderTrackingMiddleware($order, '3');

        $pipeline = Pipeline::create()
            ->through([$middleware1, $middleware2, $middleware3])
            ->then(function (Request $request) use (&$order) {
                $order[] = 'core';

                return $this->createMockResponse();
            });

        $pipeline->process(Request::fromString('Hello'));

        $this->assertSame([
            'before:1', 'before:2', 'before:3',
            'core',
            'after:3', 'after:2', 'after:1',
        ], $order);
    }

    public function testMiddlewareCanModifyRequest(): void
    {
        $middleware = new class() implements MiddlewareInterface {
            public function process($request, callable $next)
            {
                $modifiedRequest = $request->withProvider('modified-provider');

                return $next($modifiedRequest);
            }
        };

        $receivedProvider = null;
        $pipeline = Pipeline::create()
            ->pipe($middleware)
            ->then(function (Request $request) use (&$receivedProvider) {
                $receivedProvider = $request->getProvider();

                return $this->createMockResponse();
            });

        $pipeline->process(Request::fromString('Hello'));

        $this->assertSame('modified-provider', $receivedProvider);
    }

    public function testMiddlewareCanShortCircuit(): void
    {
        $coreCalled = false;

        $shortCircuitMiddleware = new class() implements MiddlewareInterface {
            public function process($request, callable $next)
            {
                return Response::text('Short-circuited');
            }
        };

        $pipeline = Pipeline::create()
            ->pipe($shortCircuitMiddleware)
            ->then(function (Request $request) use (&$coreCalled) {
                $coreCalled = true;

                return $this->createMockResponse();
            });

        $response = $pipeline->process(Request::fromString('Hello'));

        $this->assertFalse($coreCalled);
        $this->assertSame('Short-circuited', $response->getContent());
    }

    public function testHandle(): void
    {
        $pipeline = Pipeline::create()
            ->pipe($this->createPassthroughMiddleware());

        $request = Request::fromString('Hello');
        $response = $pipeline->handle($request, function (Request $req) {
            return $this->createMockResponse('Handled');
        });

        $this->assertSame('Handled', $response->getContent());
    }

    public function testGetMiddlewares(): void
    {
        $middleware1 = $this->createPassthroughMiddleware();
        $middleware2 = $this->createPassthroughMiddleware();

        $pipeline = new Pipeline([$middleware1, $middleware2]);

        $middlewares = $pipeline->getMiddlewares();

        $this->assertCount(2, $middlewares);
        $this->assertSame($middleware1, $middlewares[0]);
        $this->assertSame($middleware2, $middlewares[1]);
    }

    public function testCount(): void
    {
        $pipeline = new Pipeline();

        $this->assertSame(0, $pipeline->count());

        $pipeline->pipe($this->createPassthroughMiddleware());
        $this->assertSame(1, $pipeline->count());

        $pipeline->pipe($this->createPassthroughMiddleware());
        $this->assertSame(2, $pipeline->count());
    }

    public function testIsEmpty(): void
    {
        $pipeline = new Pipeline();

        $this->assertTrue($pipeline->isEmpty());

        $pipeline->pipe($this->createPassthroughMiddleware());
        $this->assertFalse($pipeline->isEmpty());
    }

    public function testClear(): void
    {
        $pipeline = Pipeline::create()
            ->pipe($this->createPassthroughMiddleware())
            ->then(fn ($r) => $this->createMockResponse());

        $result = $pipeline->clear();

        $this->assertSame($pipeline, $result);
        $this->assertTrue($pipeline->isEmpty());

        $this->expectException(RuntimeException::class);
        $pipeline->process(Request::fromString('Hello'));
    }

    public function testCopy(): void
    {
        $middleware = $this->createPassthroughMiddleware();

        $original = Pipeline::create()
            ->pipe($middleware)
            ->then(fn ($r) => $this->createMockResponse());

        $copy = $original->copy();

        $this->assertNotSame($original, $copy);
        $this->assertSame(1, $copy->count());

        $copy->pipe($this->createPassthroughMiddleware());

        $this->assertSame(1, $original->count());
        $this->assertSame(2, $copy->count());
    }

    public function testExceptionPropagatesFromCore(): void
    {
        $pipeline = Pipeline::create()
            ->then(function (Request $request) {
                throw new RuntimeException('Core error');
            });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Core error');

        $pipeline->process(Request::fromString('Hello'));
    }

    public function testExceptionPropagatesFromMiddleware(): void
    {
        $middleware = new class() implements MiddlewareInterface {
            public function process($request, callable $next)
            {
                throw new InvalidArgumentException('Middleware error');
            }
        };

        $pipeline = Pipeline::create()
            ->pipe($middleware)
            ->then(fn ($r) => $this->createMockResponse());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Middleware error');

        $pipeline->process(Request::fromString('Hello'));
    }

    public function testFluentApi(): void
    {
        $pipeline = Pipeline::create()
            ->pipe($this->createPassthroughMiddleware())
            ->through([$this->createPassthroughMiddleware()])
            ->prepend($this->createPassthroughMiddleware())
            ->then(fn ($r) => $this->createMockResponse());

        $this->assertSame(3, $pipeline->count());
    }

    private function createPassthroughMiddleware(): MiddlewareInterface
    {
        return new class() implements MiddlewareInterface {
            public function process($request, callable $next)
            {
                return $next($request);
            }
        };
    }

    private function createMiddlewareWithId(string $id): MiddlewareInterface
    {
        return new class($id) implements MiddlewareInterface {
            private string $id;

            public function __construct(string $id)
            {
                $this->id = $id;
            }

            public function process($request, callable $next)
            {
                return $next($request);
            }

            public function getId(): string
            {
                return $this->id;
            }
        };
    }

    private function createOrderTrackingMiddleware(array &$order, string $id): MiddlewareInterface
    {
        return new class($order, $id) implements MiddlewareInterface {
            private array $order;

            private string $id;

            public function __construct(array &$order, string $id)
            {
                $this->order = &$order;
                $this->id = $id;
            }

            public function process($request, callable $next)
            {
                $this->order[] = "before:{$this->id}";
                $response = $next($request);
                $this->order[] = "after:{$this->id}";

                return $response;
            }
        };
    }

    private function createMockResponse(string $content = 'Test response'): Response
    {
        return Response::text($content);
    }
}
