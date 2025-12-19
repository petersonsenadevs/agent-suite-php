<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\HumanLoopInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for HumanLoopInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class HumanLoopInterfaceTest extends TestCase
{
    /**
     * @var ReflectionClass
     */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(HumanLoopInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(HumanLoopInterface::class));
    }

    public function testIsInterface(): void
    {
        $this->assertTrue($this->reflection->isInterface());
    }

    public function testHasRequestApprovalMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('requestApproval'));

        $method = $this->reflection->getMethod('requestApproval');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('bool', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('request', $parameters[0]->getName());
    }

    public function testHasOnApprovalMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('onApproval'));

        $method = $this->reflection->getMethod('onApproval');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('void', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('callback', $parameters[0]->getName());
        $this->assertEquals('callable', $parameters[0]->getType()->getName());
    }

    public function testHasOnRejectionMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('onRejection'));

        $method = $this->reflection->getMethod('onRejection');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('void', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('callback', $parameters[0]->getName());
        $this->assertEquals('callable', $parameters[0]->getType()->getName());
    }

    public function testHasSetTimeoutMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('setTimeout'));

        $method = $this->reflection->getMethod('setTimeout');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('void', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('seconds', $parameters[0]->getName());
        $this->assertEquals('int', $parameters[0]->getType()->getName());
    }

    public function testMethodCount(): void
    {
        $methods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertCount(4, $methods);
    }
}
