<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\RateLimitException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RateLimitException.
 */
class RateLimitExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(RateLimitException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new RateLimitException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new RateLimitException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(RateLimitException::CODE_RATE_LIMIT, $exception->getCode());
        $this->assertNull($exception->getRetryAfter());
        $this->assertNull($exception->getLimit());
        $this->assertNull($exception->getCurrent());
    }

    public function testConstructorWithAllParameters(): void
    {
        $exception = new RateLimitException(
            'Test',
            RateLimitException::CODE_PROVIDER_LIMIT,
            null,
            [],
            60,
            100,
            150
        );

        $this->assertEquals(60, $exception->getRetryAfter());
        $this->assertEquals(100, $exception->getLimit());
        $this->assertEquals(150, $exception->getCurrent());
    }

    public function testProviderLimit(): void
    {
        $exception = RateLimitException::providerLimit('openai', 30);

        $this->assertStringContainsString('Rate limit exceeded', $exception->getMessage());
        $this->assertStringContainsString('openai', $exception->getMessage());
        $this->assertStringContainsString('30 seconds', $exception->getMessage());
        $this->assertEquals(RateLimitException::CODE_PROVIDER_LIMIT, $exception->getCode());
        $this->assertEquals(30, $exception->getRetryAfter());
    }

    public function testProviderLimitWithoutRetryAfter(): void
    {
        $exception = RateLimitException::providerLimit('anthropic');

        $this->assertStringContainsString('Rate limit exceeded', $exception->getMessage());
        $this->assertNull($exception->getRetryAfter());
    }

    public function testAppLimit(): void
    {
        $exception = RateLimitException::appLimit(100, 150, 60);

        $this->assertStringContainsString('Application rate limit', $exception->getMessage());
        $this->assertStringContainsString('150/100', $exception->getMessage());
        $this->assertEquals(RateLimitException::CODE_APP_LIMIT, $exception->getCode());
        $this->assertEquals(60, $exception->getRetryAfter());
        $this->assertEquals(100, $exception->getLimit());
        $this->assertEquals(150, $exception->getCurrent());
    }

    public function testTokenLimit(): void
    {
        $exception = RateLimitException::tokenLimit(4096, 5000);

        $this->assertStringContainsString('Token limit exceeded', $exception->getMessage());
        $this->assertStringContainsString('5000', $exception->getMessage());
        $this->assertStringContainsString('4096', $exception->getMessage());
        $this->assertEquals(RateLimitException::CODE_TOKEN_LIMIT, $exception->getCode());
        $this->assertEquals(4096, $exception->getLimit());
        $this->assertEquals(5000, $exception->getCurrent());
    }

    public function testShouldRetry(): void
    {
        $exception1 = new RateLimitException('Test', 5000, null, [], 30);
        $this->assertTrue($exception1->shouldRetry());

        $exception2 = new RateLimitException('Test', 5000, null, [], 0);
        $this->assertFalse($exception2->shouldRetry());

        $exception3 = new RateLimitException('Test', 5000, null, [], null);
        $this->assertFalse($exception3->shouldRetry());
    }

    public function testToArrayIncludesRateLimitData(): void
    {
        $exception = new RateLimitException(
            'Test',
            RateLimitException::CODE_RATE_LIMIT,
            null,
            [],
            60,
            100,
            150
        );

        $array = $exception->toArray();

        $this->assertEquals(60, $array['retry_after']);
        $this->assertEquals(100, $array['limit']);
        $this->assertEquals(150, $array['current']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(5000, RateLimitException::CODE_RATE_LIMIT);
        $this->assertEquals(5001, RateLimitException::CODE_PROVIDER_LIMIT);
        $this->assertEquals(5002, RateLimitException::CODE_APP_LIMIT);
        $this->assertEquals(5003, RateLimitException::CODE_TOKEN_LIMIT);
    }
}
