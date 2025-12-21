<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\ProviderInterface;
use AgentPHP\Contracts\StreamInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for ProviderInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class ProviderInterfaceTest extends TestCase
{
    /** @var ReflectionClass */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(ProviderInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(ProviderInterface::class));
    }

    public function testIsInterface(): void
    {
        $this->assertTrue($this->reflection->isInterface());
    }

    public function testHasGetNameMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getName'));

        $method = $this->reflection->getMethod('getName');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('string', $method->getReturnType()->getName());
    }

    public function testHasChatMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('chat'));

        $method = $this->reflection->getMethod('chat');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(2, $method->getNumberOfParameters());

        $parameters = $method->getParameters();
        $this->assertEquals('messages', $parameters[0]->getName());
        $this->assertEquals('array', $parameters[0]->getType()->getName());
        $this->assertEquals('options', $parameters[1]->getName());
        $this->assertEquals('array', $parameters[1]->getType()->getName());
        $this->assertTrue($parameters[1]->isDefaultValueAvailable());
        $this->assertEquals([], $parameters[1]->getDefaultValue());
    }

    public function testHasChatStreamMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('chatStream'));

        $method = $this->reflection->getMethod('chatStream');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(2, $method->getNumberOfParameters());
        $this->assertEquals(StreamInterface::class, $method->getReturnType()->getName());
    }

    public function testHasSupportsToolsMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('supportsTools'));

        $method = $this->reflection->getMethod('supportsTools');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('bool', $method->getReturnType()->getName());
    }

    public function testHasSupportsFunctionCallingMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('supportsFunctionCalling'));

        $method = $this->reflection->getMethod('supportsFunctionCalling');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('bool', $method->getReturnType()->getName());
    }

    public function testMethodCount(): void
    {
        $methods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertCount(6, $methods); // getName, getModel, chat, chatStream, supportsTools, supportsFunctionCalling
    }

    public function testGetModelMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getModel'));
        $method = $this->reflection->getMethod('getModel');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('string', $method->getReturnType()->getName());
    }
}
