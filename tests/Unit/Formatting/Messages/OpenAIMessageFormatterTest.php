<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Messages;

use AgentPHP\Core\Message;
use AgentPHP\Formatting\Messages\OpenAIMessageFormatter;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Messages\OpenAIMessageFormatter
 * @covers \AgentPHP\Formatting\Messages\AbstractMessageFormatter
 */
class OpenAIMessageFormatterTest extends TestCase
{
    private OpenAIMessageFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new OpenAIMessageFormatter();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('openai', $this->formatter->getProviderName());
    }

    public function testFormatUserMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'user',
            'content' => 'Hello, world!',
        ]);

        $this->assertSame([
            'role' => 'user',
            'content' => 'Hello, world!',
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

    public function testFormatSystemMessage(): void
    {
        $result = $this->formatter->formatMessage([
            'role' => 'system',
            'content' => 'You are a helpful assistant.',
        ]);

        $this->assertSame([
            'role' => 'system',
            'content' => 'You are a helpful assistant.',
        ], $result);
    }

    public function testFormatMessageWithMessageObject(): void
    {
        $message = Message::user('Hello from Message object');

        $result = $this->formatter->formatMessage($message);

        $this->assertSame('user', $result['role']);
        $this->assertSame('Hello from Message object', $result['content']);
    }

    public function testFormatToolResultMessage(): void
    {
        $result = $this->formatter->formatToolResultMessage(
            'call_123',
            'get_weather',
            ['temperature' => 72, 'conditions' => 'sunny']
        );

        $this->assertSame([
            'role' => 'tool',
            'tool_call_id' => 'call_123',
            'name' => 'get_weather',
            'content' => '{"temperature":72,"conditions":"sunny"}',
        ], $result);
    }

    public function testFormatToolResultMessageWithString(): void
    {
        $result = $this->formatter->formatToolResultMessage(
            'call_456',
            'search',
            'Found 10 results'
        );

        $this->assertSame([
            'role' => 'tool',
            'tool_call_id' => 'call_456',
            'name' => 'search',
            'content' => 'Found 10 results',
        ], $result);
    }

    public function testFormatMessageWithToolCalls(): void
    {
        $toolCall = new ToolCall('call_789', 'calculate', ['expression' => '2+2']);

        $result = $this->formatter->formatMessage([
            'role' => 'assistant',
            'content' => '',
            'tool_calls' => [$toolCall],
        ]);

        $this->assertSame('assistant', $result['role']);
        $this->assertArrayHasKey('tool_calls', $result);
        $this->assertCount(1, $result['tool_calls']);
        $this->assertSame('call_789', $result['tool_calls'][0]['id']);
        $this->assertSame('function', $result['tool_calls'][0]['type']);
    }

    public function testMapRole(): void
    {
        $this->assertSame('user', $this->formatter->mapRole('user'));
        $this->assertSame('assistant', $this->formatter->mapRole('assistant'));
        $this->assertSame('system', $this->formatter->mapRole('system'));
        $this->assertSame('tool', $this->formatter->mapRole('tool'));
    }

    public function testExtractSystemMessage(): void
    {
        $messages = [
            ['role' => 'system', 'content' => 'You are a helpful assistant.'],
            ['role' => 'user', 'content' => 'Hello!'],
            ['role' => 'assistant', 'content' => 'Hi there!'],
        ];

        $result = $this->formatter->extractSystemMessage($messages);

        $this->assertSame('You are a helpful assistant.', $result['system']);
        $this->assertCount(2, $result['messages']);
        $this->assertSame('user', $result['messages'][0]['role']);
    }

    public function testExtractSystemMessageWithNoSystem(): void
    {
        $messages = [
            ['role' => 'user', 'content' => 'Hello!'],
        ];

        $result = $this->formatter->extractSystemMessage($messages);

        $this->assertNull($result['system']);
        $this->assertCount(1, $result['messages']);
    }

    public function testFormatMessages(): void
    {
        $messages = [
            ['role' => 'user', 'content' => 'First'],
            ['role' => 'assistant', 'content' => 'Second'],
        ];

        $result = $this->formatter->formatMessages($messages);

        $this->assertCount(2, $result);
        $this->assertSame('First', $result[0]['content']);
        $this->assertSame('Second', $result[1]['content']);
    }
}
