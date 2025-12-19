<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Framework\Laravel;

use AgentPHP\Framework\Laravel\Facades\Agent;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @covers \AgentPHP\Framework\Laravel\Facades\Agent
 */
class FacadeTest extends TestCase
{
    public function testFacadeAccessor(): void
    {
        $reflection = new ReflectionClass(Agent::class);
        $method = $reflection->getMethod('getFacadeAccessor');
        $method->setAccessible(true);

        $accessor = $method->invoke(null);

        $this->assertSame('agent', $accessor);
    }

    public function testFacadeExtendsBaseFacade(): void
    {
        $this->assertTrue(
            is_subclass_of(Agent::class, \Illuminate\Support\Facades\Facade::class)
        );
    }

    public function testFacadeHasDocBlocks(): void
    {
        $reflection = new ReflectionClass(Agent::class);
        $docComment = $reflection->getDocComment();

        // Check that important methods are documented
        $this->assertStringContainsString('@method static Response chat', $docComment);
        $this->assertStringContainsString('@method static StreamInterface chatStream', $docComment);
        $this->assertStringContainsString('@method static', $docComment);
    }
}
