<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ToolException;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolRegistry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolRegistry
 */
class ToolRegistryTest extends TestCase
{
    public function testRegisterTool(): void
    {
        $registry = new ToolRegistry();
        $tool = $this->createMockTool('search');

        $result = $registry->register($tool);

        $this->assertSame($registry, $result);
        $this->assertTrue($registry->has('search'));
        $this->assertCount(1, $registry);
    }

    public function testRegisterDuplicateThrows(): void
    {
        $registry = new ToolRegistry();
        $tool1 = $this->createMockTool('search');
        $tool2 = $this->createMockTool('search');

        $registry->register($tool1);

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('already registered');

        $registry->register($tool2);
    }

    public function testRegisterMany(): void
    {
        $registry = new ToolRegistry();
        $tools = [
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
            $this->createMockTool('tool3'),
        ];

        $registry->registerMany($tools);

        $this->assertCount(3, $registry);
        $this->assertTrue($registry->has('tool1'));
        $this->assertTrue($registry->has('tool2'));
        $this->assertTrue($registry->has('tool3'));
    }

    public function testSet(): void
    {
        $registry = new ToolRegistry();
        $tool1 = $this->createMockTool('search');
        $tool2 = $this->createMockTool('search');

        $registry->set($tool1);
        $registry->set($tool2); // Should not throw

        $this->assertCount(1, $registry);
    }

    public function testGetTool(): void
    {
        $registry = new ToolRegistry();
        $tool = $this->createMockTool('search');
        $registry->register($tool);

        $retrieved = $registry->get('search');

        $this->assertSame($tool, $retrieved);
    }

    public function testGetNonExistentThrows(): void
    {
        $registry = new ToolRegistry();

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('not registered');

        $registry->get('nonexistent');
    }

    public function testHas(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('exists'));

        $this->assertTrue($registry->has('exists'));
        $this->assertFalse($registry->has('not_exists'));
    }

    public function testRemove(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('tool'));

        $registry->remove('tool');

        $this->assertFalse($registry->has('tool'));
    }

    public function testClear(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
        ]);

        $registry->clear();

        $this->assertCount(0, $registry);
        $this->assertTrue($registry->isEmpty());
    }

    public function testAll(): void
    {
        $registry = new ToolRegistry();
        $tools = [
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
        ];
        $registry->registerMany($tools);

        $all = $registry->all();

        $this->assertCount(2, $all);
        $this->assertContainsOnlyInstancesOf(ToolInterface::class, $all);
    }

    public function testNames(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('alpha'),
            $this->createMockTool('beta'),
        ]);

        $names = $registry->names();

        $this->assertContains('alpha', $names);
        $this->assertContains('beta', $names);
    }

    public function testGetRequiringApproval(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('safe', false),
            $this->createMockTool('dangerous1', true),
            $this->createMockTool('dangerous2', true),
        ]);

        $requiring = $registry->getRequiringApproval();

        $this->assertCount(2, $requiring);
    }

    public function testGetNotRequiringApproval(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('safe1', false),
            $this->createMockTool('safe2', false),
            $this->createMockTool('dangerous', true),
        ]);

        $notRequiring = $registry->getNotRequiringApproval();

        $this->assertCount(2, $notRequiring);
    }

    public function testToDefinitions(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('search'));

        $definitions = $registry->toDefinitions('openai');

        $this->assertCount(1, $definitions);
        $this->assertSame('function', $definitions[0]['type']);
    }

    public function testToOpenAIFormat(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('tool'));

        $format = $registry->toOpenAIFormat();

        $this->assertArrayHasKey('function', $format[0]);
    }

    public function testToAnthropicFormat(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('tool'));

        $format = $registry->toAnthropicFormat();

        $this->assertArrayHasKey('input_schema', $format[0]);
    }

    public function testToGoogleFormat(): void
    {
        $registry = new ToolRegistry();
        $registry->register($this->createMockTool('tool'));

        $format = $registry->toGoogleFormat();

        $this->assertArrayHasKey('name', $format[0]);
    }

    public function testFilter(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('tool1', false),
            $this->createMockTool('tool2', true),
            $this->createMockTool('tool3', false),
        ]);

        $filtered = $registry->filter(fn ($tool) => !$tool->requiresApproval());

        $this->assertCount(2, $filtered);
        $this->assertFalse($filtered->has('tool2'));
    }

    public function testMap(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
        ]);

        $names = $registry->map(fn ($tool) => $tool->getName());

        $this->assertSame(['tool1', 'tool2'], $names);
    }

    public function testMerge(): void
    {
        $registry1 = new ToolRegistry();
        $registry1->register($this->createMockTool('tool1'));

        $registry2 = new ToolRegistry();
        $registry2->register($this->createMockTool('tool2'));

        $registry1->merge($registry2);

        $this->assertCount(2, $registry1);
        $this->assertTrue($registry1->has('tool2'));
    }

    public function testMergeWithOverride(): void
    {
        $registry1 = new ToolRegistry();
        $registry1->register($this->createMockTool('tool'));

        $registry2 = new ToolRegistry();
        $registry2->register($this->createMockTool('tool'));

        // Without override should throw
        $this->expectException(ToolException::class);
        $registry1->merge($registry2, false);
    }

    public function testMergeWithOverrideEnabled(): void
    {
        $registry1 = new ToolRegistry();
        $registry1->register($this->createMockTool('tool'));

        $registry2 = new ToolRegistry();
        $registry2->register($this->createMockTool('tool'));

        $registry1->merge($registry2, true);

        $this->assertCount(1, $registry1);
    }

    public function testCount(): void
    {
        $registry = new ToolRegistry();

        $this->assertCount(0, $registry);

        $registry->register($this->createMockTool('tool'));

        $this->assertCount(1, $registry);
    }

    public function testIsEmpty(): void
    {
        $registry = new ToolRegistry();

        $this->assertTrue($registry->isEmpty());

        $registry->register($this->createMockTool('tool'));

        $this->assertFalse($registry->isEmpty());
    }

    public function testIterable(): void
    {
        $registry = new ToolRegistry();
        $registry->registerMany([
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
        ]);

        $count = 0;
        foreach ($registry as $name => $tool) {
            $this->assertIsString($name);
            $this->assertInstanceOf(ToolInterface::class, $tool);
            ++$count;
        }

        $this->assertSame(2, $count);
    }

    public function testFromArray(): void
    {
        $tools = [
            $this->createMockTool('tool1'),
            $this->createMockTool('tool2'),
        ];

        $registry = ToolRegistry::fromArray($tools);

        $this->assertCount(2, $registry);
        $this->assertTrue($registry->has('tool1'));
        $this->assertTrue($registry->has('tool2'));
    }

    private function createMockTool(string $name, bool $requiresApproval = false): ToolInterface
    {
        return new class($name, $requiresApproval) extends AbstractTool {
            public function __construct(string $name, bool $requiresApproval)
            {
                $this->name = $name;
                $this->description = "Description for {$name}";
                $this->requiresApproval = $requiresApproval;
            }

            protected function handle(array $arguments)
            {
                return 'result';
            }
        };
    }
}
