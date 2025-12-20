<?php

declare(strict_types=1);

/**
 * Cache Middleware Example
 *
 * This example shows how to cache agent responses to reduce API calls.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Middleware\CacheMiddleware;
use Psr\SimpleCache\CacheInterface;

/**
 * Simple In-Memory Cache implementation.
 */
class InMemoryCache implements CacheInterface
{
    private array $cache = [];
    private array $ttl = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->has($key)) {
            return $default;
        }

        return $this->cache[$key];
    }

    public function set(string $key, mixed $value, null|int|\DateInterval $ttl = null): bool
    {
        $this->cache[$key] = $value;

        if ($ttl !== null) {
            $seconds = $ttl instanceof \DateInterval
                ? $ttl->s + ($ttl->i * 60) + ($ttl->h * 3600)
                : $ttl;
            $this->ttl[$key] = time() + $seconds;
        }

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->cache[$key], $this->ttl[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->cache = [];
        $this->ttl = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    public function setMultiple(iterable $values, null|int|\DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        if (!isset($this->cache[$key])) {
            return false;
        }

        if (isset($this->ttl[$key]) && time() > $this->ttl[$key]) {
            $this->delete($key);

            return false;
        }

        return true;
    }
}

// Create cache instance
$cache = new InMemoryCache();

// Create agent with cache middleware
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt('You are a helpful assistant.')
    ->withMiddleware(new CacheMiddleware(
        cache: $cache,
        ttl: 300  // Cache for 5 minutes
    ))
    ->build();

echo "=== Cache Middleware Demo ===\n\n";

// First request - will hit the API
$start = microtime(true);
$response = $agent->chat('What is the capital of Japan?');
$elapsed = round((microtime(true) - $start) * 1000);
echo "First request ({$elapsed}ms): " . $response->getContent() . "\n\n";

// Same question - will be served from cache
$start = microtime(true);
$response = $agent->chat('What is the capital of Japan?');
$elapsed = round((microtime(true) - $start) * 1000);
echo "Cached request ({$elapsed}ms): " . $response->getContent() . "\n\n";

// Different question - will hit the API
$start = microtime(true);
$response = $agent->chat('What is the capital of France?');
$elapsed = round((microtime(true) - $start) * 1000);
echo "New request ({$elapsed}ms): " . $response->getContent() . "\n\n";

echo "Notice how the cached request is much faster!\n";
