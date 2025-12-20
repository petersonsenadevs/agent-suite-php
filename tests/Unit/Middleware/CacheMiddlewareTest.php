<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Middleware;

use AgentPHP\Core\Message;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Middleware\CacheMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

/**
 * @covers \AgentPHP\Middleware\CacheMiddleware
 */
class CacheMiddlewareTest extends TestCase
{
    public function testConstruction(): void
    {
        $middleware = new CacheMiddleware();

        $this->assertTrue($middleware->isEnabled());
        $this->assertSame(3600, $middleware->getTtl());
    }

    public function testConstructionWithCustomValues(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $middleware = new CacheMiddleware($cache, 7200, 'custom:');

        $this->assertSame(7200, $middleware->getTtl());
    }

    public function testMemoryFactory(): void
    {
        $middleware = CacheMiddleware::memory(1800);

        $this->assertSame(1800, $middleware->getTtl());
    }

    public function testCacheHit(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);
        $response = Response::text('Cached response');

        // First request - cache miss
        $calls = 0;
        $result1 = $middleware->process($request, function ($r) use ($response, &$calls) {
            ++$calls;

            return $response;
        });

        // Second request - cache hit
        $result2 = $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('New response');
        });

        $this->assertSame(1, $calls);
        $this->assertSame('Cached response', $result2->getContent());
    }

    public function testCacheMiss(): void
    {
        $middleware = CacheMiddleware::memory();

        $request1 = Request::chat([Message::user('Hello')]);
        $request2 = Request::chat([Message::user('Goodbye')]);

        $calls = 0;
        $middleware->process($request1, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response 1');
        });

        $middleware->process($request2, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response 2');
        });

        $this->assertSame(2, $calls);
    }

    public function testBypassCacheWithNoCache(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')], ['no_cache' => true]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Both calls should execute (cache bypassed)
        $this->assertSame(2, $calls);
    }

    public function testBypassCacheWithTools(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')])
            ->withTools([['name' => 'search']]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Tools requests are not cached by default
        $this->assertSame(2, $calls);
    }

    public function testCacheToolsWhenExplicitlyEnabled(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')], ['cache_tools' => true])
            ->withTools([['name' => 'search']]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Cache should be used
        $this->assertSame(1, $calls);
    }

    public function testDoesNotCacheIncompleteResponse(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);
        $incompleteResponse = Response::fromArray([
            'content' => 'Partial',
            'finish_reason' => 'length', // Not complete
        ]);

        $calls = 0;
        $middleware->process($request, function ($r) use ($incompleteResponse, &$calls) {
            ++$calls;

            return $incompleteResponse;
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Complete');
        });

        // Incomplete response should not be cached
        $this->assertSame(2, $calls);
    }

    public function testDoesNotCacheToolCallResponse(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);
        $toolCallResponse = Response::fromArray([
            'content' => '',
            'tool_calls' => [
                ['id' => 'call_1', 'name' => 'search', 'arguments' => ['q' => 'test']],
            ],
        ]);

        $calls = 0;
        $middleware->process($request, function ($r) use ($toolCallResponse, &$calls) {
            ++$calls;

            return $toolCallResponse;
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Normal response');
        });

        // Tool call response should not be cached
        $this->assertSame(2, $calls);
    }

    public function testDisable(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->disable();

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $this->assertFalse($middleware->isEnabled());
        $this->assertSame(2, $calls);
    }

    public function testEnable(): void
    {
        $middleware = CacheMiddleware::memory();
        $middleware->disable();

        $result = $middleware->enable();

        $this->assertSame($middleware, $result);
        $this->assertTrue($middleware->isEnabled());
    }

    public function testClear(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $result = $middleware->clear();
        $this->assertSame($middleware, $result);

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Cache was cleared, so both calls should execute
        $this->assertSame(2, $calls);
    }

    public function testSetTtl(): void
    {
        $middleware = CacheMiddleware::memory();

        $result = $middleware->setTtl(7200);

        $this->assertSame($middleware, $result);
        $this->assertSame(7200, $middleware->getTtl());
    }

    public function testSetTtlMinimumIsZero(): void
    {
        $middleware = CacheMiddleware::memory();
        $middleware->setTtl(-100);

        $this->assertSame(0, $middleware->getTtl());
    }

    public function testSetKeyGenerator(): void
    {
        $middleware = CacheMiddleware::memory();
        $middleware->setKeyGenerator(fn (Request $r) => 'custom-key');

        $request1 = Request::chat([Message::user('Hello')]);
        $request2 = Request::chat([Message::user('Different')]);

        $calls = 0;
        $middleware->process($request1, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->process($request2, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Both requests should use same cache key
        $this->assertSame(1, $calls);
    }

    public function testGetStats(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);

        // Cache miss
        $middleware->process($request, fn ($r) => Response::text('Response'));
        // Cache hit
        $middleware->process($request, fn ($r) => Response::text('Response'));
        // Cache hit
        $middleware->process($request, fn ($r) => Response::text('Response'));

        $stats = $middleware->getStats();

        $this->assertSame(2, $stats['hits']);
        $this->assertSame(1, $stats['misses']);
        $this->assertSame(3, $stats['total']);
        $this->assertEqualsWithDelta(0.666, $stats['hit_rate'], 0.01);
    }

    public function testResetStats(): void
    {
        $middleware = CacheMiddleware::memory();

        $request = Request::chat([Message::user('Hello')]);
        $middleware->process($request, fn ($r) => Response::text('Response'));

        $result = $middleware->resetStats();
        $this->assertSame($middleware, $result);

        $stats = $middleware->getStats();
        $this->assertSame(0, $stats['hits']);
        $this->assertSame(0, $stats['misses']);
    }

    public function testStatsHitRateWithNoRequests(): void
    {
        $middleware = CacheMiddleware::memory();

        $stats = $middleware->getStats();

        $this->assertSame(0.0, $stats['hit_rate']);
    }

    public function testPsrCacheIntegration(): void
    {
        $storedData = [];

        $cache = $this->createMock(CacheInterface::class);
        $cache->method('get')
            ->willReturnCallback(function ($key) use (&$storedData) {
                return $storedData[$key] ?? null;
            });
        $cache->method('set')
            ->willReturnCallback(function ($key, $value, $ttl) use (&$storedData) {
                $storedData[$key] = $value;

                return true;
            });

        $middleware = new CacheMiddleware($cache, 3600, 'test:');

        $request = Request::chat([Message::user('Hello')]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        $this->assertSame(1, $calls);
        $this->assertNotEmpty($storedData);
    }

    public function testFluentApi(): void
    {
        $middleware = CacheMiddleware::memory();

        $result = $middleware
            ->setTtl(7200)
            ->setKeyGenerator(fn ($r) => 'key')
            ->enable()
            ->disable()
            ->clear()
            ->resetStats();

        $this->assertSame($middleware, $result);
    }

    public function testCacheKeyIncludesPrefix(): void
    {
        $storedKeys = [];

        $cache = $this->createMock(CacheInterface::class);
        $cache->method('get')->willReturn(null);
        $cache->method('set')
            ->willReturnCallback(function ($key, $value, $ttl) use (&$storedKeys) {
                $storedKeys[] = $key;

                return true;
            });

        $middleware = new CacheMiddleware($cache, 3600, 'myprefix:');

        $request = Request::chat([Message::user('Hello')]);
        $middleware->process($request, fn ($r) => Response::text('Response'));

        $this->assertNotEmpty($storedKeys);
        $this->assertStringStartsWith('myprefix:', $storedKeys[0]);
    }

    public function testMemoryCacheExpiration(): void
    {
        // Testing TTL expiration is challenging without mocking time
        // This test verifies that the structure is in place
        $middleware = CacheMiddleware::memory(1); // 1 second TTL

        $request = Request::chat([Message::user('Hello')]);

        $calls = 0;
        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // Wait for TTL to expire
        sleep(2);

        $middleware->process($request, function ($r) use (&$calls) {
            ++$calls;

            return Response::text('Response');
        });

        // After expiration, should make new call
        $this->assertSame(2, $calls);
    }
}
