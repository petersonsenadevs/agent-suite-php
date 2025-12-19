<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\MemoryInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for MemoryInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class MemoryInterfaceTest extends TestCase
{
    /**
     * @var ReflectionClass
     */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(MemoryInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(MemoryInterface::class));
    }

    public function testIsInterface(): void
    {
        $this->assertTrue($this->reflection->isInterface());
    }

    public function testHasAddMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('add'));

        $method = $this->reflection->getMethod('add');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('void', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('message', $parameters[0]->getName());
    }

    public function testHasGetMessagesMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getMessages'));

        $method = $this->reflection->getMethod('getMessages');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('array', $method->getReturnType()->getName());
    }

    public function testHasClearMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('clear'));

        $method = $this->reflection->getMethod('clear');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('void', $method->getReturnType()->getName());
    }

    public function testHasGetTokenCountMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getTokenCount'));

        $method = $this->reflection->getMethod('getTokenCount');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('int', $method->getReturnType()->getName());
    }

    public function testMethodCount(): void
    {
        $methods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertCount(4, $methods);
    }
}
