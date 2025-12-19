<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\MiddlewareInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for MiddlewareInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class MiddlewareInterfaceTest extends TestCase
{
    /**
     * @var ReflectionClass
     */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(MiddlewareInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(MiddlewareInterface::class));
    }

    public function testIsInterface(): void
    {
        $this->assertTrue($this->reflection->isInterface());
    }

    public function testHasProcessMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('process'));

        $method = $this->reflection->getMethod('process');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(2, $method->getNumberOfParameters());

        $parameters = $method->getParameters();
        $this->assertEquals('request', $parameters[0]->getName());
        $this->assertEquals('next', $parameters[1]->getName());
        $this->assertTrue($parameters[1]->getType()->getName() === 'callable');
    }

    public function testMethodCount(): void
    {
        $methods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertCount(1, $methods);
    }
}
