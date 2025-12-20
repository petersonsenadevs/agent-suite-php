<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Tools;

use AgentPHP\Formatting\Tools\GoogleToolFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Tools\GoogleToolFormatter
 * @covers \AgentPHP\Formatting\Tools\AbstractToolFormatter
 */
class GoogleToolFormatterTest extends TestCase
{
    private GoogleToolFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new GoogleToolFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('google', $this->formatter->getProviderName());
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

        // Google uses direct format without 'function' wrapper
        $this->assertSame('get_weather', $result['name']);
        $this->assertSame('Get weather information', $result['description']);
        $this->assertArrayHasKey('parameters', $result);
    }

    public function testFormatToolWithoutParameters(): void
    {
        $tool = [
            'name' => 'no_params',
            'description' => 'Tool without params',
        ];

        $result = $this->formatter->formatTool($tool);

        $this->assertSame('no_params', $result['name']);
        // Should not have parameters key if empty
        $this->assertArrayHasKey('parameters', $result);
    }

    public function testFormatToolChoice(): void
    {
        $this->assertSame(
            ['functionCallingConfig' => ['mode' => 'AUTO']],
            $this->formatter->formatToolChoice('auto')
        );
        $this->assertSame(
            ['functionCallingConfig' => ['mode' => 'ANY']],
            $this->formatter->formatToolChoice('any')
        );
        $this->assertSame(
            ['functionCallingConfig' => ['mode' => 'NONE']],
            $this->formatter->formatToolChoice('none')
        );
    }

    public function testFormatToolChoiceSpecificFunction(): void
    {
        $result = $this->formatter->formatToolChoice('get_weather');

        $this->assertSame([
            'functionCallingConfig' => [
                'mode' => 'ANY',
                'allowedFunctionNames' => ['get_weather'],
            ],
        ], $result);
    }

    public function testParseToolCall(): void
    {
        $data = [
            'functionCall' => [
                'name' => 'get_weather',
                'args' => ['location' => 'NYC'],
            ],
        ];

        $result = $this->formatter->parseToolCall($data);

        $this->assertInstanceOf(ToolCall::class, $result);
        $this->assertSame('get_weather', $result->getName());
        $this->assertSame(['location' => 'NYC'], $result->getArguments());
        $this->assertStringStartsWith('call_', $result->getId());
    }

    public function testParseToolCalls(): void
    {
        $data = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'functionCall' => [
                                    'name' => 'tool_a',
                                    'args' => [],
                                ],
                            ],
                            [
                                'functionCall' => [
                                    'name' => 'tool_b',
                                    'args' => ['key' => 'value'],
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
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Just a text response'],
                        ],
                    ],
                ],
            ],
        ];

        $result = $this->formatter->parseToolCalls($data);

        $this->assertEmpty($result);
    }

    public function testFormatToolCallForMessage(): void
    {
        $toolCall = new ToolCall('call_abc', 'calculator', ['expr' => '2+2']);

        $result = $this->formatter->formatToolCallForMessage($toolCall);

        $this->assertArrayHasKey('functionCall', $result);
        $this->assertSame('calculator', $result['functionCall']['name']);
        $this->assertSame(['expr' => '2+2'], $result['functionCall']['args']);
    }
}
