<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\TimeoutException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TimeoutException.
 */
class TimeoutExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(TimeoutException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new TimeoutException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new TimeoutException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(TimeoutException::CODE_TIMEOUT, $exception->getCode());
        $this->assertNull($exception->getTimeout());
        $this->assertNull($exception->getOperation());
    }

    public function testConstructorWithAllParameters(): void
    {
        $exception = new TimeoutException(
            'Test',
            TimeoutException::CODE_REQUEST,
            null,
            [],
            30,
            'request'
        );

        $this->assertEquals(30, $exception->getTimeout());
        $this->assertEquals('request', $exception->getOperation());
    }

    public function testRequestTimeout(): void
    {
        $exception = TimeoutException::requestTimeout(30, '/api/chat');

        $this->assertStringContainsString('Request timed out', $exception->getMessage());
        $this->assertStringContainsString('30 seconds', $exception->getMessage());
        $this->assertStringContainsString('/api/chat', $exception->getMessage());
        $this->assertEquals(TimeoutException::CODE_REQUEST, $exception->getCode());
        $this->assertEquals(30, $exception->getTimeout());
        $this->assertEquals('request', $exception->getOperation());
    }

    public function testRequestTimeoutWithoutEndpoint(): void
    {
        $exception = TimeoutException::requestTimeout(30);

        $this->assertStringContainsString('Request timed out', $exception->getMessage());
        $this->assertStringNotContainsString('endpoint', $exception->getMessage());
    }

    public function testConnectionTimeout(): void
    {
        $exception = TimeoutException::connectionTimeout(10, 'api.openai.com');

        $this->assertStringContainsString('Connection timed out', $exception->getMessage());
        $this->assertStringContainsString('api.openai.com', $exception->getMessage());
        $this->assertEquals(TimeoutException::CODE_CONNECTION, $exception->getCode());
        $this->assertEquals(10, $exception->getTimeout());
        $this->assertEquals('connection', $exception->getOperation());
    }

    public function testToolTimeout(): void
    {
        $exception = TimeoutException::toolTimeout('search_tool', 60);

        $this->assertStringContainsString('search_tool', $exception->getMessage());
        $this->assertStringContainsString('60 seconds', $exception->getMessage());
        $this->assertEquals(TimeoutException::CODE_TOOL, $exception->getCode());
        $this->assertEquals(60, $exception->getTimeout());
        $this->assertEquals('tool_execution', $exception->getOperation());
    }

    public function testApprovalTimeout(): void
    {
        $exception = TimeoutException::approvalTimeout('req-123', 300);

        $this->assertStringContainsString('req-123', $exception->getMessage());
        $this->assertStringContainsString('300 seconds', $exception->getMessage());
        $this->assertEquals(TimeoutException::CODE_APPROVAL, $exception->getCode());
        $this->assertEquals(300, $exception->getTimeout());
        $this->assertEquals('approval', $exception->getOperation());
    }

    public function testToArrayIncludesTimeoutData(): void
    {
        $exception = new TimeoutException(
            'Test',
            TimeoutException::CODE_TIMEOUT,
            null,
            [],
            30,
            'request'
        );

        $array = $exception->toArray();

        $this->assertEquals(30, $array['timeout']);
        $this->assertEquals('request', $array['operation']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(6000, TimeoutException::CODE_TIMEOUT);
        $this->assertEquals(6001, TimeoutException::CODE_REQUEST);
        $this->assertEquals(6002, TimeoutException::CODE_CONNECTION);
        $this->assertEquals(6003, TimeoutException::CODE_TOOL);
        $this->assertEquals(6004, TimeoutException::CODE_APPROVAL);
    }
}
