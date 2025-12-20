<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolResult;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * @covers \AgentPHP\Tools\AbstractTool
 */
class AbstractToolTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $tool = $this->createTestTool();

        $this->assertInstanceOf(ToolInterface::class, $tool);
    }

    public function testGetName(): void
    {
        $tool = $this->createTestTool();

        $this->assertSame('test_tool', $tool->getName());
    }

    public function testGetDescription(): void
    {
        $tool = $this->createTestTool();

        $this->assertSame('A test tool', $tool->getDescription());
    }

    public function testGetParameters(): void
    {
        $tool = $this->createTestTool();

        $params = $tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('query', $params['properties']);
        $this->assertContains('query', $params['required']);
    }

    public function testRequiresApproval(): void
    {
        $normalTool = $this->createTestTool();
        $approvalTool = $this->createApprovalTool();

        $this->assertFalse($normalTool->requiresApproval());
        $this->assertTrue($approvalTool->requiresApproval());
    }

    public function testExecuteSuccess(): void
    {
        $tool = $this->createTestTool();

        $result = $tool->execute(['query' => 'test search', '__tool_call_id' => 'call_123']);

        $this->assertInstanceOf(ToolResult::class, $result);
        $this->assertTrue($result->isSuccess());
        $this->assertSame('test_tool', $result->getToolName());
        $this->assertSame('call_123', $result->getToolCallId());
        $this->assertIsArray($result->getResult());
        $this->assertSame('test search', $result->getResult()['query']);
    }

    public function testExecuteFailure(): void
    {
        $tool = $this->createFailingTool();

        $result = $tool->execute(['__tool_call_id' => 'call_456']);

        $this->assertInstanceOf(ToolResult::class, $result);
        $this->assertTrue($result->isFailure());
        $this->assertSame('failing_tool', $result->getToolName());
        $this->assertSame('Simulated failure', $result->getError());
    }

    public function testExecuteGeneratesCallIdIfMissing(): void
    {
        $tool = $this->createTestTool();

        $result = $tool->execute(['query' => 'test']);

        $this->assertStringStartsWith('call_', $result->getToolCallId());
    }

    public function testToFunctionDefinition(): void
    {
        $tool = $this->createTestTool();

        $definition = $tool->toFunctionDefinition();

        $this->assertSame('test_tool', $definition['name']);
        $this->assertSame('A test tool', $definition['description']);
        $this->assertArrayHasKey('parameters', $definition);
    }

    public function testToFunctionDefinitionEmptyParams(): void
    {
        $tool = new class() extends AbstractTool {
            protected string $name = 'no_params';

            protected string $description = 'No parameters';

            protected function handle(array $arguments)
            {
            }
        };

        $definition = $tool->toFunctionDefinition();

        $this->assertSame('object', $definition['parameters']['type']);
        $this->assertInstanceOf(stdClass::class, $definition['parameters']['properties']);
    }

    public function testToOpenAIFormat(): void
    {
        $tool = $this->createTestTool();

        $format = $tool->toOpenAIFormat();

        $this->assertSame('function', $format['type']);
        $this->assertArrayHasKey('function', $format);
        $this->assertSame('test_tool', $format['function']['name']);
    }

    public function testToAnthropicFormat(): void
    {
        $tool = $this->createTestTool();

        $format = $tool->toAnthropicFormat();

        $this->assertSame('test_tool', $format['name']);
        $this->assertSame('A test tool', $format['description']);
        $this->assertArrayHasKey('input_schema', $format);
    }

    public function testToGoogleFormat(): void
    {
        $tool = $this->createTestTool();

        $format = $tool->toGoogleFormat();

        $this->assertSame('test_tool', $format['name']);
        $this->assertSame('A test tool', $format['description']);
        $this->assertArrayHasKey('parameters', $format);
    }

    public function testToProviderFormat(): void
    {
        $tool = $this->createTestTool();

        $openai = $tool->toProviderFormat('openai');
        $anthropic = $tool->toProviderFormat('anthropic');
        $google = $tool->toProviderFormat('google');

        $this->assertArrayHasKey('function', $openai);
        $this->assertArrayHasKey('input_schema', $anthropic);
        $this->assertArrayHasKey('parameters', $google);
    }

    public function testToProviderFormatUnknownProvider(): void
    {
        $tool = $this->createTestTool();

        $this->expectException(\AgentPHP\Exceptions\ToolException::class);
        $this->expectExceptionMessage('Unknown provider');

        $tool->toProviderFormat('unknown');
    }

    public function testGetRequiredParameters(): void
    {
        $tool = $this->createTestTool();

        $required = $tool->getRequiredParameters();

        $this->assertSame(['query'], $required);
    }

    public function testGetProperties(): void
    {
        $tool = $this->createTestTool();

        $properties = $tool->getProperties();

        $this->assertArrayHasKey('query', $properties);
        $this->assertArrayHasKey('limit', $properties);
    }

    public function testIsParameterRequired(): void
    {
        $tool = $this->createTestTool();

        $this->assertTrue($tool->isParameterRequired('query'));
        $this->assertFalse($tool->isParameterRequired('limit'));
    }

    private function createTestTool(): AbstractTool
    {
        return new class() extends AbstractTool {
            protected string $name = 'test_tool';

            protected string $description = 'A test tool';

            protected array $parameters = [
                'type' => 'object',
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'description' => 'The search query',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'Max results',
                        'default' => 10,
                    ],
                ],
                'required' => ['query'],
            ];

            protected bool $requiresApproval = false;

            protected function handle(array $arguments)
            {
                return ['results' => ['item1', 'item2'], 'query' => $arguments['query']];
            }
        };
    }

    private function createApprovalTool(): AbstractTool
    {
        return new class() extends AbstractTool {
            protected string $name = 'dangerous_tool';

            protected string $description = 'A dangerous tool';

            protected bool $requiresApproval = true;

            protected function handle(array $arguments)
            {
                return 'executed';
            }
        };
    }

    private function createFailingTool(): AbstractTool
    {
        return new class() extends AbstractTool {
            protected string $name = 'failing_tool';

            protected string $description = 'A tool that fails';

            protected function handle(array $arguments)
            {
                throw new RuntimeException('Simulated failure');
            }
        };
    }
}
