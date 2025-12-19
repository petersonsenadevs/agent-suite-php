<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use Psr\SimpleCache\CacheInterface;

/**
 * Middleware for caching responses.
 *
 * Caches LLM responses to avoid redundant API calls
 * for identical requests.
 *
 * @package AgentPHP\Middleware
 */
class CacheMiddleware implements MiddlewareInterface
{
    /**
     * @var CacheInterface|null PSR-16 cache implementation
     */
    private ?CacheInterface $cache;

    /**
     * @var array In-memory cache when no PSR-16 cache is provided
     */
    private array $memoryCache = [];

    /**
     * @var int Cache TTL in seconds
     */
    private int $ttl;

    /**
     * @var string Cache key prefix
     */
    private string $prefix;

    /**
     * @var callable|null Custom key generator
     */
    private $keyGenerator = null;

    /**
     * @var bool Whether caching is enabled
     */
    private bool $enabled = true;

    /**
     * @var array Cache statistics
     */
    private array $stats = [
        'hits' => 0,
        'misses' => 0,
    ];

    /**
     * Creates a new CacheMiddleware instance.
     *
     * @param CacheInterface|null $cache  PSR-16 cache (uses memory if null)
     * @param int                 $ttl    Cache TTL in seconds
     * @param string              $prefix Cache key prefix
     */
    public function __construct(
        ?CacheInterface $cache = null,
        int $ttl = 3600,
        string $prefix = 'agentphp:'
    ) {
        $this->cache = $cache;
        $this->ttl = max(0, $ttl);
        $this->prefix = $prefix;
    }

    /**
     * Creates a middleware with memory cache.
     *
     * @param int $ttl Cache TTL in seconds
     *
     * @return self
     */
    public static function memory(int $ttl = 3600): self
    {
        return new self(null, $ttl);
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        if (!$this->enabled) {
            return $next($request);
        }

        // Check for cache-control options
        if ($this->shouldBypassCache($request)) {
            return $next($request);
        }

        $key = $this->getCacheKey($request);

        // Try to get from cache
        $cached = $this->get($key);
        if ($cached !== null) {
            $this->stats['hits']++;
            return $this->hydrateResponse($cached);
        }

        $this->stats['misses']++;

        // Execute request
        $response = $next($request);

        // Cache the response
        if ($this->shouldCache($request, $response)) {
            $this->set($key, $this->serializeResponse($response));
        }

        return $response;
    }

    /**
     * Checks if cache should be bypassed.
     *
     * @param Request $request The request
     *
     * @return bool
     */
    private function shouldBypassCache(Request $request): bool
    {
        $options = $request->getOptions();

        // Explicit no-cache option
        if (isset($options['no_cache']) && $options['no_cache']) {
            return true;
        }

        // Requests with tools are not cached by default
        if ($request->hasTools()) {
            return !($options['cache_tools'] ?? false);
        }

        return false;
    }

    /**
     * Checks if a response should be cached.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return bool
     */
    private function shouldCache(Request $request, Response $response): bool
    {
        // Don't cache incomplete responses
        if (!$response->isComplete()) {
            return false;
        }

        // Don't cache tool call responses
        if ($response->hasToolCalls()) {
            return false;
        }

        return true;
    }

    /**
     * Gets the cache key for a request.
     *
     * @param Request $request The request
     *
     * @return string
     */
    private function getCacheKey(Request $request): string
    {
        if ($this->keyGenerator !== null) {
            return $this->prefix . ($this->keyGenerator)($request);
        }

        return $this->prefix . $request->getCacheKey();
    }

    /**
     * Gets a value from cache.
     *
     * @param string $key The cache key
     *
     * @return array|null The cached data or null
     */
    private function get(string $key): ?array
    {
        if ($this->cache !== null) {
            $value = $this->cache->get($key);
            return $value !== null ? $value : null;
        }

        // Memory cache with TTL check
        if (isset($this->memoryCache[$key])) {
            $entry = $this->memoryCache[$key];
            if ($entry['expires'] > time()) {
                return $entry['data'];
            }
            unset($this->memoryCache[$key]);
        }

        return null;
    }

    /**
     * Sets a value in cache.
     *
     * @param string $key   The cache key
     * @param array  $value The value to cache
     *
     * @return void
     */
    private function set(string $key, array $value): void
    {
        if ($this->cache !== null) {
            $this->cache->set($key, $value, $this->ttl);
            return;
        }

        // Memory cache
        $this->memoryCache[$key] = [
            'data' => $value,
            'expires' => time() + $this->ttl,
        ];
    }

    /**
     * Serializes a response for caching.
     *
     * @param Response $response The response
     *
     * @return array
     */
    private function serializeResponse(Response $response): array
    {
        return $response->toArray();
    }

    /**
     * Hydrates a response from cached data.
     *
     * @param array $data The cached data
     *
     * @return Response
     */
    private function hydrateResponse(array $data): Response
    {
        return Response::fromArray($data);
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
     * Sets the TTL.
     *
     * @param int $ttl TTL in seconds
     *
     * @return self
     */
    public function setTtl(int $ttl): self
    {
        $this->ttl = max(0, $ttl);

        return $this;
    }

    /**
     * Enables caching.
     *
     * @return self
     */
    public function enable(): self
    {
        $this->enabled = true;

        return $this;
    }

    /**
     * Disables caching.
     *
     * @return self
     */
    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    /**
     * Checks if caching is enabled.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Clears the cache.
     *
     * @return self
     */
    public function clear(): self
    {
        if ($this->cache !== null) {
            $this->cache->clear();
        }

        $this->memoryCache = [];

        return $this;
    }

    /**
     * Gets cache statistics.
     *
     * @return array
     */
    public function getStats(): array
    {
        $total = $this->stats['hits'] + $this->stats['misses'];

        return [
            'hits' => $this->stats['hits'],
            'misses' => $this->stats['misses'],
            'total' => $total,
            'hit_rate' => $total > 0 ? $this->stats['hits'] / $total : 0.0,
        ];
    }

    /**
     * Resets statistics.
     *
     * @return self
     */
    public function resetStats(): self
    {
        $this->stats = ['hits' => 0, 'misses' => 0];

        return $this;
    }

    /**
     * Gets the TTL.
     *
     * @return int
     */
    public function getTtl(): int
    {
        return $this->ttl;
    }
}
