<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Framework\Symfony;

use AgentPHP\Framework\Symfony\AgentBundle;
use AgentPHP\Framework\Symfony\DependencyInjection\AgentExtension;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Framework\Symfony\AgentBundle
 */
class AgentBundleTest extends TestCase
{
    public function testBundleInstantiation(): void
    {
        $bundle = new AgentBundle();

        $this->assertInstanceOf(AgentBundle::class, $bundle);
    }

    public function testGetContainerExtension(): void
    {
        $bundle = new AgentBundle();

        $extension = $bundle->getContainerExtension();

        $this->assertInstanceOf(AgentExtension::class, $extension);
    }

    public function testGetContainerExtensionReturnsSameInstance(): void
    {
        $bundle = new AgentBundle();

        $extension1 = $bundle->getContainerExtension();
        $extension2 = $bundle->getContainerExtension();

        $this->assertSame($extension1, $extension2);
    }

    public function testGetPath(): void
    {
        $bundle = new AgentBundle();

        $path = $bundle->getPath();

        $this->assertStringContainsString('Framework', $path);
        $this->assertStringContainsString('Symfony', $path);
    }
}
