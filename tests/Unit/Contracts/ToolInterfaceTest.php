<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\ToolInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for ToolInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class ToolInterfaceTest extends TestCase
{
    /**
     * @var ReflectionClass
     */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(ToolInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(ToolInterface::class));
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

    public function testHasGetDescriptionMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getDescription'));

        $method = $this->reflection->getMethod('getDescription');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('string', $method->getReturnType()->getName());
    }

    public function testHasGetParametersMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getParameters'));

        $method = $this->reflection->getMethod('getParameters');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('array', $method->getReturnType()->getName());
    }

    public function testHasExecuteMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('execute'));

        $method = $this->reflection->getMethod('execute');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());

        $parameters = $method->getParameters();
        $this->assertEquals('arguments', $parameters[0]->getName());
        $this->assertEquals('array', $parameters[0]->getType()->getName());
    }

    public function testHasRequiresApprovalMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('requiresApproval'));

        $method = $this->reflection->getMethod('requiresApproval');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals('bool', $method->getReturnType()->getName());
    }

    public function testMethodCount(): void
    {
        $methods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertCount(5, $methods);
    }
}
