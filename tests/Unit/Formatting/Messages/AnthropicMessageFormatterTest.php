<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Formatting\Messages\AnthropicMessageFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Messages\AnthropicMessageFormatter
 * @covers \AgentPHP\Formatting\Messages\AbstractMessageFormatter
 */
class AnthropicMessageFormatterTest extends TestCase
{
    private AnthropicMessageFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new AnthropicMessageFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('anthropic', $this->formatter->getProviderName());
    }

    public function testFormatUserMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'user',
            'content' => 'Hello, Claude!',
        ]);

        $this->assertSame([
            'role' => 'user',
            'content' => 'Hello, Claude!',
        ], $result);
    }

    public function testFormatAssistantMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'assistant',
            'content' => 'Hello!',
        ]);

        $this->assertSame([
            'role' => 'assistant',
            'content' => 'Hello!',
        ], $result);
    }

    public function testMapRoleConvertsToolToUser(): void
    {
        // Anthropic uses 'user' role with tool_result content blocks for tool responses
        $this->assertSame('user', $this->formatter->mapRole('tool'));
        $this->assertSame('user', $this->formatter->mapRole('user'));
        $this->assertSame('assistant', $this->formatter->mapRole('assistant'));
    }

    public function testFormatToolResultMessage(): void
    {
        $result = $this->formatter->formatToolResultMessage(
            'toolu_123',
            'get_weather',
            ['temperature' => 72]
        );

        $this->assertSame('user', $result['role']);
        $this->assertIsArray($result['content']);
        $this->assertCount(1, $result['content']);
        $this->assertSame('tool_result', $result['content'][0]['type']);
        $this->assertSame('toolu_123', $result['content'][0]['tool_use_id']);
    }

    public function testFormatMessageWithToolCalls(): void
    {
        $toolCall = new ToolCall('toolu_456', 'search', ['query' => 'PHP']);

        $result = $this->formatter->formatMessage([
            'role' => 'assistant',
            'content' => 'Let me search for that.',
            'tool_calls' => [$toolCall],
        ]);

        $this->assertSame('assistant', $result['role']);
        $this->assertIsArray($result['content']);

        // Should have text block + tool_use block
        $types = array_column($result['content'], 'type');
        $this->assertContains('text', $types);
        $this->assertContains('tool_use', $types);
    }

    public function testFormatToolMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'tool',
            'tool_call_id' => 'toolu_789',
            'content' => 'Result data',
        ]);

        $this->assertSame('user', $result['role']);
        $this->assertIsArray($result['content']);
        $this->assertSame('tool_result', $result['content'][0]['type']);
        $this->assertSame('toolu_789', $result['content'][0]['tool_use_id']);
    }

    public function testExtractSystemMessage(): void
    {
        $messages = [
            ['role' => 'system', 'content' => 'You are Claude.'],
            ['role' => 'user', 'content' => 'Hello!'],
        ];

        $result = $this->formatter->extractSystemMessage($messages);

        $this->assertSame('You are Claude.', $result['system']);
        $this->assertCount(1, $result['messages']);
    }
}
