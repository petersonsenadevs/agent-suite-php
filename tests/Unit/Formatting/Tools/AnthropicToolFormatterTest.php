<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Tools;

use AgentPHP\Formatting\Tools\AnthropicToolFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Tools\AnthropicToolFormatter
 * @covers \AgentPHP\Formatting\Tools\AbstractToolFormatter
 */
class AnthropicToolFormatterTest extends TestCase
{
    private AnthropicToolFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new AnthropicToolFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('anthropic', $this->formatter->getProviderName());
    }

    public function testFormatToolFromArray(): void
    {
        $tool = [
            'name' => 'get_weather',
            'description' => 'Get weather information',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'location' => ['type' => 'string'],
                ],
            ],
        ];

        $result = $this->formatter->formatTool($tool);

        // Anthropic uses input_schema instead of parameters
        $this->assertSame('get_weather', $result['name']);
        $this->assertSame('Get weather information', $result['description']);
        $this->assertArrayHasKey('input_schema', $result);
        $this->assertArrayNotHasKey('type', $result); // No 'function' wrapper
    }

    public function testFormatToolAlreadyFormatted(): void
    {
        $tool = [
            'name' => 'search',
            'description' => 'Search',
            'input_schema' => ['type' => 'object', 'properties' => []],
        ];

        $result = $this->formatter->formatTool($tool);

        $this->assertSame($tool, $result);
    }

    public function testFormatToolChoice(): void
    {
        $this->assertSame(['type' => 'auto'], $this->formatter->formatToolChoice('auto'));
        $this->assertSame(['type' => 'any'], $this->formatter->formatToolChoice('any'));
        $this->assertSame(['type' => 'none'], $this->formatter->formatToolChoice('none'));
    }

    public function testFormatToolChoiceSpecificTool(): void
    {
        $result = $this->formatter->formatToolChoice('get_weather');

        $this->assertSame([
            'type' => 'tool',
            'name' => 'get_weather',
        ], $result);
    }

    public function testParseToolCall(): void
    {
        $data = [
            'id' => 'toolu_123',
            'type' => 'tool_use',
            'name' => 'get_weather',
            'input' => ['location' => 'NYC'],
        ];

        $result = $this->formatter->parseToolCall($data);

        $this->assertInstanceOf(ToolCall::class, $result);
        $this->assertSame('toolu_123', $result->getId());
        $this->assertSame('get_weather', $result->getName());
        $this->assertSame(['location' => 'NYC'], $result->getArguments());
    }

    public function testParseToolCalls(): void
    {
        $data = [
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'Let me check that.',
                ],
                [
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'tool_a',
                    'input' => [],
                ],
                [
                    'type' => 'tool_use',
                    'id' => 'toolu_2',
                    'name' => 'tool_b',
                    'input' => ['key' => 'value'],
                ],
            ],
        ];

        $result = $this->formatter->parseToolCalls($data);

        $this->assertCount(2, $result);
        $this->assertSame('tool_a', $result[0]->getName());
        $this->assertSame('tool_b', $result[1]->getName());
        $this->assertSame(['key' => 'value'], $result[1]->getArguments());
    }

    public function testParseToolCallsEmpty(): void
    {
        $data = [
            'content' => [
                ['type' => 'text', 'text' => 'Just text response'],
            ],
        ];

        $result = $this->formatter->parseToolCalls($data);

        $this->assertEmpty($result);
    }

    public function testFormatToolCallForMessage(): void
    {
        $toolCall = new ToolCall('toolu_abc', 'calculator', ['expr' => '2+2']);

        $result = $this->formatter->formatToolCallForMessage($toolCall);

        $this->assertSame('toolu_abc', $result['id']);
        $this->assertSame('tool_use', $result['type']);
        $this->assertSame('calculator', $result['name']);
        $this->assertSame(['expr' => '2+2'], $result['input']);
    }
}
