<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Exceptions\ValidationException;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolCall
 */
class ToolCallTest extends TestCase
{
    public function testCreateToolCall(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);

        $this->assertSame('call_123', $toolCall->getId());
        $this->assertSame('search', $toolCall->getName());
        $this->assertSame(['query' => 'test'], $toolCall->getArguments());
        $this->assertSame('function', $toolCall->getType());
    }

    public function testCreateToolCallWithCustomType(): void
    {
        $toolCall = new ToolCall('call_123', 'search', [], 'tool_use');

        $this->assertSame('tool_use', $toolCall->getType());
    }

    public function testEmptyIdThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tool call ID cannot be empty');

        new ToolCall('', 'search');
    }

    public function testEmptyNameThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tool name cannot be empty');

        new ToolCall('call_123', '');
    }

    public function testGetArgument(): void
    {
        $toolCall = new ToolCall('call_123', 'search', [
            'query' => 'test',
            'limit' => 10,
        ]);

        $this->assertSame('test', $toolCall->getArgument('query'));
        $this->assertSame(10, $toolCall->getArgument('limit'));
        $this->assertNull($toolCall->getArgument('nonexistent'));
        $this->assertSame('default', $toolCall->getArgument('nonexistent', 'default'));
    }

    public function testHasArgument(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);

        $this->assertTrue($toolCall->hasArgument('query'));
        $this->assertFalse($toolCall->hasArgument('limit'));
    }

    public function testToArray(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);

        $array = $toolCall->toArray();

        $this->assertSame('call_123', $array['id']);
        $this->assertSame('function', $array['type']);
        $this->assertSame('search', $array['function']['name']);
        $this->assertSame(['query' => 'test'], $array['function']['arguments']);
    }

    public function testToOpenAIFormat(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);

        $openai = $toolCall->toOpenAIFormat();

        $this->assertSame('call_123', $openai['id']);
        $this->assertSame('function', $openai['type']);
        $this->assertSame('search', $openai['function']['name']);
        $this->assertSame('{"query":"test"}', $openai['function']['arguments']);
    }

    public function testToAnthropicFormat(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);

        $anthropic = $toolCall->toAnthropicFormat();

        $this->assertSame('call_123', $anthropic['id']);
        $this->assertSame('tool_use', $anthropic['type']);
        $this->assertSame('search', $anthropic['name']);
        $this->assertSame(['query' => 'test'], $anthropic['input']);
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 'call_123',
            'name' => 'search',
            'arguments' => ['query' => 'test'],
            'type' => 'function',
        ];

        $toolCall = ToolCall::fromArray($data);

        $this->assertSame('call_123', $toolCall->getId());
        $this->assertSame('search', $toolCall->getName());
        $this->assertSame(['query' => 'test'], $toolCall->getArguments());
    }

    public function testFromArrayWithNestedFunction(): void
    {
        $data = [
            'id' => 'call_123',
            'type' => 'function',
            'function' => [
                'name' => 'search',
                'arguments' => '{"query":"test"}',
            ],
        ];

        $toolCall = ToolCall::fromArray($data);

        $this->assertSame('call_123', $toolCall->getId());
        $this->assertSame('search', $toolCall->getName());
        $this->assertSame(['query' => 'test'], $toolCall->getArguments());
    }

    public function testFromArrayMissingIdThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tool call ID is required');

        ToolCall::fromArray(['name' => 'search']);
    }

    public function testFromArrayMissingNameThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tool name is required');

        ToolCall::fromArray(['id' => 'call_123']);
    }

    public function testFromOpenAIFormat(): void
    {
        $data = [
            'id' => 'call_abc123',
            'type' => 'function',
            'function' => [
                'name' => 'get_weather',
                'arguments' => '{"location":"London","unit":"celsius"}',
            ],
        ];

        $toolCall = ToolCall::fromOpenAIFormat($data);

        $this->assertSame('call_abc123', $toolCall->getId());
        $this->assertSame('get_weather', $toolCall->getName());
        $this->assertSame('London', $toolCall->getArgument('location'));
        $this->assertSame('celsius', $toolCall->getArgument('unit'));
    }

    public function testFromOpenAIFormatEmptyArguments(): void
    {
        $data = [
            'id' => 'call_abc123',
            'type' => 'function',
            'function' => [
                'name' => 'no_args_tool',
                'arguments' => '{}',
            ],
        ];

        $toolCall = ToolCall::fromOpenAIFormat($data);

        $this->assertSame([], $toolCall->getArguments());
    }

    public function testFromAnthropicFormat(): void
    {
        $data = [
            'id' => 'toolu_xyz789',
            'type' => 'tool_use',
            'name' => 'search',
            'input' => [
                'query' => 'Claude AI',
                'max_results' => 5,
            ],
        ];

        $toolCall = ToolCall::fromAnthropicFormat($data);

        $this->assertSame('toolu_xyz789', $toolCall->getId());
        $this->assertSame('search', $toolCall->getName());
        $this->assertSame('Claude AI', $toolCall->getArgument('query'));
        $this->assertSame(5, $toolCall->getArgument('max_results'));
        $this->assertSame('tool_use', $toolCall->getType());
    }

    public function testFromAnthropicFormatNoInput(): void
    {
        $data = [
            'id' => 'toolu_xyz789',
            'type' => 'tool_use',
            'name' => 'simple_tool',
        ];

        $toolCall = ToolCall::fromAnthropicFormat($data);

        $this->assertSame([], $toolCall->getArguments());
    }

    public function testJsonSerialize(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['q' => 'test']);

        $json = json_encode($toolCall);
        $decoded = json_decode($json, true);

        $this->assertSame('call_123', $decoded['id']);
        $this->assertSame('search', $decoded['function']['name']);
    }

    public function testDefaultEmptyArguments(): void
    {
        $toolCall = new ToolCall('call_123', 'no_args');

        $this->assertSame([], $toolCall->getArguments());
    }
}
