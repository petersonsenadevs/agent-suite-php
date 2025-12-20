<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Messages;

use AgentPHP\Formatting\Messages\GoogleMessageFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Messages\GoogleMessageFormatter
 * @covers \AgentPHP\Formatting\Messages\AbstractMessageFormatter
 */
class GoogleMessageFormatterTest extends TestCase
{
    private GoogleMessageFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new GoogleMessageFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('google', $this->formatter->getProviderName());
    }

    public function testFormatUserMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'user',
            'content' => 'Hello, Gemini!',
        ]);

        $this->assertSame('user', $result['role']);
        $this->assertIsArray($result['parts']);
        $this->assertCount(1, $result['parts']);
        $this->assertSame('Hello, Gemini!', $result['parts'][0]['text']);
    }

    public function testFormatAssistantMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'assistant',
            'content' => 'Hello!',
        ]);

        // Google uses 'model' instead of 'assistant'
        $this->assertSame('model', $result['role']);
        $this->assertSame('Hello!', $result['parts'][0]['text']);
    }

    public function testMapRole(): void
    {
        $this->assertSame('user', $this->formatter->mapRole('user'));
        $this->assertSame('model', $this->formatter->mapRole('assistant'));
        $this->assertSame('user', $this->formatter->mapRole('tool'));
    }

    public function testFormatToolResultMessage(): void
    {
        $result = $this->formatter->formatToolResultMessage(
            'call_123',
            'get_weather',
            ['temperature' => 72]
        );

        $this->assertSame('user', $result['role']);
        $this->assertIsArray($result['parts']);
        $this->assertArrayHasKey('functionResponse', $result['parts'][0]);
        $this->assertSame('get_weather', $result['parts'][0]['functionResponse']['name']);
    }

    public function testFormatMessageWithToolCalls(): void
    {
        $toolCall = new ToolCall('call_456', 'search', ['query' => 'PHP']);

        $result = $this->formatter->formatMessage([
            'role' => 'assistant',
            'content' => '',
            'tool_calls' => [$toolCall],
        ]);

        $this->assertSame('model', $result['role']);
        $this->assertArrayHasKey('functionCall', $result['parts'][0]);
        $this->assertSame('search', $result['parts'][0]['functionCall']['name']);
    }

    public function testExtractSystemMessageWithSupportedModel(): void
    {
        $formatter = new GoogleMessageFormatter(true);

        $messages = [
            ['role' => 'system', 'content' => 'You are Gemini.'],
            ['role' => 'user', 'content' => 'Hello!'],
        ];

        $result = $formatter->extractSystemMessage($messages);

        // System message should be extracted separately
        $this->assertSame('You are Gemini.', $result['system']);
        $this->assertCount(1, $result['messages']);
    }

    public function testExtractSystemMessageWithUnsupportedModel(): void
    {
        $formatter = new GoogleMessageFormatter(false);

        $messages = [
            ['role' => 'system', 'content' => 'You are Gemini.'],
            ['role' => 'user', 'content' => 'Hello!'],
        ];

        $result = $formatter->extractSystemMessage($messages);

        // System message should be converted to user message
        $this->assertNull($result['system']);
        $this->assertCount(3, $result['messages']); // system-as-user, acknowledgment, original user
    }

    public function testSetSupportsSystemInstruction(): void
    {
        $this->formatter->setSupportsSystemInstruction(false);

        $messages = [
            ['role' => 'system', 'content' => 'Instructions'],
            ['role' => 'user', 'content' => 'Hi'],
        ];

        $result = $this->formatter->extractSystemMessage($messages);

        $this->assertNull($result['system']);
        $this->assertCount(3, $result['messages']);
    }
}
