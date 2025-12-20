<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Message;
use AgentPHP\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Message
 */
class MessageTest extends TestCase
{
    public static function validRolesProvider(): array
    {
        return [
            'user' => [Message::ROLE_USER],
            'assistant' => [Message::ROLE_ASSISTANT],
            'system' => [Message::ROLE_SYSTEM],
            'tool' => [Message::ROLE_TOOL],
        ];
    }

    public function testCreateUserMessage(): void
    {
        $message = Message::user('Hello, world!');

        $this->assertSame(Message::ROLE_USER, $message->getRole());
        $this->assertSame('Hello, world!', $message->getContent());
        $this->assertTrue($message->isUser());
        $this->assertFalse($message->isAssistant());
        $this->assertFalse($message->isSystem());
        $this->assertFalse($message->isTool());
    }

    public function testCreateAssistantMessage(): void
    {
        $message = Message::assistant('I can help you with that.');

        $this->assertSame(Message::ROLE_ASSISTANT, $message->getRole());
        $this->assertSame('I can help you with that.', $message->getContent());
        $this->assertTrue($message->isAssistant());
        $this->assertFalse($message->isUser());
    }

    public function testCreateSystemMessage(): void
    {
        $message = Message::system('You are a helpful assistant.');

        $this->assertSame(Message::ROLE_SYSTEM, $message->getRole());
        $this->assertSame('You are a helpful assistant.', $message->getContent());
        $this->assertTrue($message->isSystem());
    }

    public function testCreateToolMessage(): void
    {
        $message = Message::tool(
            'Search results: item1, item2',
            'call_123',
            'search'
        );

        $this->assertSame(Message::ROLE_TOOL, $message->getRole());
        $this->assertSame('Search results: item1, item2', $message->getContent());
        $this->assertSame('call_123', $message->getToolCallId());
        $this->assertSame('search', $message->getName());
        $this->assertTrue($message->isTool());
    }

    public function testCreateMessageWithMetadata(): void
    {
        $metadata = ['timestamp' => time(), 'source' => 'test'];
        $message = Message::user('Hello', $metadata);

        $this->assertSame($metadata, $message->getMetadata());
        $this->assertSame(time(), $message->getMetadataValue('timestamp'));
        $this->assertSame('test', $message->getMetadataValue('source'));
        $this->assertNull($message->getMetadataValue('nonexistent'));
        $this->assertSame('default', $message->getMetadataValue('nonexistent', 'default'));
    }

    public function testInvalidRoleThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Invalid message role');

        new Message('invalid_role', 'content');
    }

    public function testToArray(): void
    {
        $message = Message::tool(
            'Result data',
            'call_456',
            'calculator',
            ['computed' => true]
        );

        $array = $message->toArray();

        $this->assertSame('tool', $array['role']);
        $this->assertSame('Result data', $array['content']);
        $this->assertSame('call_456', $array['tool_call_id']);
        $this->assertSame('calculator', $array['name']);
        $this->assertSame(['computed' => true], $array['metadata']);
    }

    public function testToArrayMinimal(): void
    {
        $message = Message::user('Hello');

        $array = $message->toArray();

        $this->assertArrayHasKey('role', $array);
        $this->assertArrayHasKey('content', $array);
        $this->assertArrayNotHasKey('name', $array);
        $this->assertArrayNotHasKey('tool_call_id', $array);
        $this->assertArrayNotHasKey('metadata', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'role' => 'assistant',
            'content' => 'Hello there!',
            'metadata' => ['key' => 'value'],
        ];

        $message = Message::fromArray($data);

        $this->assertSame('assistant', $message->getRole());
        $this->assertSame('Hello there!', $message->getContent());
        $this->assertSame(['key' => 'value'], $message->getMetadata());
    }

    public function testFromArrayWithToolCall(): void
    {
        $data = [
            'role' => 'tool',
            'content' => 'Tool output',
            'tool_call_id' => 'call_789',
            'name' => 'my_tool',
        ];

        $message = Message::fromArray($data);

        $this->assertTrue($message->isTool());
        $this->assertSame('call_789', $message->getToolCallId());
        $this->assertSame('my_tool', $message->getName());
    }

    public function testFromArrayMissingRoleThrowsException(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Message role is required');

        Message::fromArray(['content' => 'Hello']);
    }

    public function testFromArrayMissingContentDefaultsToEmpty(): void
    {
        // Content is optional (defaults to empty string) for assistant messages with tool calls
        $message = Message::fromArray(['role' => 'assistant']);

        $this->assertSame('', $message->getContent());
    }

    public function testWithMetadata(): void
    {
        $original = Message::user('Hello', ['key1' => 'value1']);
        $modified = $original->withMetadata(['key2' => 'value2']);

        // Original unchanged
        $this->assertSame(['key1' => 'value1'], $original->getMetadata());

        // New message has merged metadata
        $this->assertSame('value1', $modified->getMetadataValue('key1'));
        $this->assertSame('value2', $modified->getMetadataValue('key2'));
    }

    public function testJsonSerialize(): void
    {
        $message = Message::user('Hello');

        $json = json_encode($message);
        $decoded = json_decode($json, true);

        $this->assertSame('user', $decoded['role']);
        $this->assertSame('Hello', $decoded['content']);
    }

    public function testConstructorWithAllParameters(): void
    {
        $message = new Message(
            'assistant',
            'Content here',
            'assistant_name',
            null,
            ['custom' => 'data']
        );

        $this->assertSame('assistant', $message->getRole());
        $this->assertSame('Content here', $message->getContent());
        $this->assertSame('assistant_name', $message->getName());
        $this->assertNull($message->getToolCallId());
        $this->assertSame(['custom' => 'data'], $message->getMetadata());
    }

    /**
     * @dataProvider validRolesProvider
     */
    public function testValidRoles(string $role): void
    {
        $message = new Message($role, 'content');

        $this->assertSame($role, $message->getRole());
    }
}
