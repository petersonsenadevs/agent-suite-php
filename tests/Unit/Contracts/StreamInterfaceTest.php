<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Contracts;

use AgentPHP\Contracts\StreamInterface;
use Generator;
use Iterator;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for StreamInterface.
 *
 * Verifies that the interface defines all required methods with correct signatures.
 */
class StreamInterfaceTest extends TestCase
{
    /**
     * @var ReflectionClass
     */
    private $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(StreamInterface::class);
    }

    public function testInterfaceExists(): void
    {
        $this->assertTrue(interface_exists(StreamInterface::class));
    }

    public function testIsInterface(): void
    {
        $this->assertTrue($this->reflection->isInterface());
    }

    public function testExtendsIterator(): void
    {
        $this->assertTrue($this->reflection->isSubclassOf(Iterator::class));
    }

    public function testHasGetChunksMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getChunks'));

        $method = $this->reflection->getMethod('getChunks');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
        $this->assertEquals(Generator::class, $method->getReturnType()->getName());
    }

    public function testHasOnChunkMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('onChunk'));

        $method = $this->reflection->getMethod('onChunk');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(1, $method->getNumberOfParameters());
        $this->assertEquals('self', $method->getReturnType()->getName());

        $parameters = $method->getParameters();
        $this->assertEquals('callback', $parameters[0]->getName());
        $this->assertEquals('callable', $parameters[0]->getType()->getName());
    }

    public function testHasGetFullResponseMethod(): void
    {
        $this->assertTrue($this->reflection->hasMethod('getFullResponse'));

        $method = $this->reflection->getMethod('getFullResponse');
        $this->assertTrue($method->isPublic());
        $this->assertEquals(0, $method->getNumberOfParameters());
    }

    public function testOwnMethodCount(): void
    {
        // StreamInterface declares 3 methods, but also inherits 5 from Iterator
        $allMethods = $this->reflection->getMethods(ReflectionMethod::IS_PUBLIC);

        // Filter to only methods declared in StreamInterface
        $ownMethods = array_filter($allMethods, function (ReflectionMethod $method) {
            return $method->getDeclaringClass()->getName() === StreamInterface::class;
        });

        $this->assertCount(3, $ownMethods);
    }

    public function testInheritsIteratorMethods(): void
    {
        // Iterator methods should be available
        $this->assertTrue($this->reflection->hasMethod('current'));
        $this->assertTrue($this->reflection->hasMethod('next'));
        $this->assertTrue($this->reflection->hasMethod('key'));
        $this->assertTrue($this->reflection->hasMethod('valid'));
        $this->assertTrue($this->reflection->hasMethod('rewind'));
    }
}
