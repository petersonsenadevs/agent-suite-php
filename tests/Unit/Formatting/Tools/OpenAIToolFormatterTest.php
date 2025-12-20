<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Tools;

use AgentPHP\Formatting\Tools\OpenAIToolFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Tools\OpenAIToolFormatter
 * @covers \AgentPHP\Formatting\Tools\AbstractToolFormatter
 */
class OpenAIToolFormatterTest extends TestCase
{
    private OpenAIToolFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new OpenAIToolFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('openai', $this->formatter->getProviderName());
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
                'required' => ['location'],
            ],
        ];

        $result = $this->formatter->formatTool($tool);

        $this->assertSame('function', $result['type']);
        $this->assertSame('get_weather', $result['function']['name']);
        $this->assertSame('Get weather information', $result['function']['description']);
        $this->assertArrayHasKey('parameters', $result['function']);
    }

    public function testFormatToolAlreadyFormatted(): void
    {
        $tool = [
            'type' => 'function',
            'function' => [
                'name' => 'search',
                'description' => 'Search the web',
                'parameters' => [],
            ],
        ];

        $result = $this->formatter->formatTool($tool);

        // Should return as-is
        $this->assertSame($tool, $result);
    }

    public function testFormatToolChoice(): void
    {
        $this->assertSame('auto', $this->formatter->formatToolChoice('auto'));
        $this->assertSame('none', $this->formatter->formatToolChoice('none'));
        $this->assertSame('required', $this->formatter->formatToolChoice('required'));
    }

    public function testFormatToolChoiceSpecificFunction(): void
    {
        $result = $this->formatter->formatToolChoice('get_weather');

        $this->assertSame([
            'type' => 'function',
            'function' => ['name' => 'get_weather'],
        ], $result);
    }

    public function testFormatToolChoiceArray(): void
    {
        $choice = ['type' => 'function', 'function' => ['name' => 'custom']];

        $result = $this->formatter->formatToolChoice($choice);

        $this->assertSame($choice, $result);
    }

    public function testParseToolCall(): void
    {
        $data = [
            'id' => 'call_123',
            'type' => 'function',
            'function' => [
                'name' => 'get_weather',
                'arguments' => '{"location": "NYC"}',
            ],
        ];

        $result = $this->formatter->parseToolCall($data);

        $this->assertInstanceOf(ToolCall::class, $result);
        $this->assertSame('call_123', $result->getId());
        $this->assertSame('get_weather', $result->getName());
        $this->assertSame(['location' => 'NYC'], $result->getArguments());
    }

    public function testParseToolCalls(): void
    {
        $data = [
            'choices' => [
                [
                    'message' => [
                        'tool_calls' => [
                            [
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'tool_a',
                                    'arguments' => '{}',
                                ],
                            ],
                            [
                                'id' => 'call_2',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'tool_b',
                                    'arguments' => '{}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $result = $this->formatter->parseToolCalls($data);

        $this->assertCount(2, $result);
        $this->assertSame('tool_a', $result[0]->getName());
        $this->assertSame('tool_b', $result[1]->getName());
    }

    public function testParseToolCallsEmpty(): void
    {
        $data = [
            'choices' => [
                ['message' => ['content' => 'No tools']],
            ],
        ];

        $result = $this->formatter->parseToolCalls($data);

        $this->assertEmpty($result);
    }

    public function testFormatToolCallForMessage(): void
    {
        $toolCall = new ToolCall('call_abc', 'calculator', ['expr' => '2+2']);

        $result = $this->formatter->formatToolCallForMessage($toolCall);

        $this->assertSame('call_abc', $result['id']);
        $this->assertSame('function', $result['type']);
        $this->assertSame('calculator', $result['function']['name']);
    }

    public function testFormatTools(): void
    {
        $tools = [
            ['name' => 'tool1', 'description' => 'First tool', 'parameters' => []],
            ['name' => 'tool2', 'description' => 'Second tool', 'parameters' => []],
        ];

        $result = $this->formatter->formatTools($tools);

        $this->assertCount(2, $result);
        $this->assertSame('function', $result[0]['type']);
        $this->assertSame('function', $result[1]['type']);
    }
}
