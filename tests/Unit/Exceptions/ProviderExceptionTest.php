<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ProviderException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProviderException.
 */
class ProviderExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(ProviderException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new ProviderException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new ProviderException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(ProviderException::CODE_PROVIDER, $exception->getCode());
        $this->assertNull($exception->getProviderName());
        $this->assertNull($exception->getStatusCode());
    }

    public function testConstructorWithAllParameters(): void
    {
        $exception = new ProviderException(
            'Test',
            ProviderException::CODE_AUTHENTICATION,
            null,
            ['key' => 'value'],
            'openai',
            401
        );

        $this->assertEquals('openai', $exception->getProviderName());
        $this->assertEquals(401, $exception->getStatusCode());
    }

    public function testAuthenticationFailed(): void
    {
        $exception = ProviderException::authenticationFailed('openai');

        $this->assertStringContainsString('Authentication failed', $exception->getMessage());
        $this->assertStringContainsString('openai', $exception->getMessage());
        $this->assertEquals(ProviderException::CODE_AUTHENTICATION, $exception->getCode());
        $this->assertEquals('openai', $exception->getProviderName());
        $this->assertEquals(401, $exception->getStatusCode());
    }

    public function testAuthenticationFailedWithCustomMessage(): void
    {
        $exception = ProviderException::authenticationFailed('openai', 'Custom auth error');

        $this->assertEquals('Custom auth error', $exception->getMessage());
    }

    public function testInvalidResponse(): void
    {
        $response = ['error' => 'bad request'];
        $exception = ProviderException::invalidResponse('anthropic', '', $response);

        $this->assertStringContainsString('Invalid response', $exception->getMessage());
        $this->assertEquals(ProviderException::CODE_INVALID_RESPONSE, $exception->getCode());
        $this->assertEquals('anthropic', $exception->getProviderName());
        $this->assertEquals($response, $exception->getContextValue('response'));
    }

    public function testConnectionFailed(): void
    {
        $exception = ProviderException::connectionFailed('google');

        $this->assertStringContainsString('Failed to connect', $exception->getMessage());
        $this->assertEquals(ProviderException::CODE_CONNECTION, $exception->getCode());
        $this->assertEquals('google', $exception->getProviderName());
    }

    public function testUnsupportedOperation(): void
    {
        $exception = ProviderException::unsupportedOperation('google', 'streaming');

        $this->assertStringContainsString('does not support', $exception->getMessage());
        $this->assertStringContainsString('streaming', $exception->getMessage());
        $this->assertEquals(ProviderException::CODE_UNSUPPORTED, $exception->getCode());
        $this->assertEquals('google', $exception->getProviderName());
    }

    public function testToArrayIncludesProviderData(): void
    {
        $exception = new ProviderException(
            'Test',
            ProviderException::CODE_PROVIDER,
            null,
            [],
            'openai',
            500
        );

        $array = $exception->toArray();

        $this->assertEquals('openai', $array['provider_name']);
        $this->assertEquals(500, $array['status_code']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(2000, ProviderException::CODE_PROVIDER);
        $this->assertEquals(2001, ProviderException::CODE_AUTHENTICATION);
        $this->assertEquals(2002, ProviderException::CODE_INVALID_RESPONSE);
        $this->assertEquals(2003, ProviderException::CODE_CONNECTION);
        $this->assertEquals(2004, ProviderException::CODE_UNSUPPORTED);
    }
}
