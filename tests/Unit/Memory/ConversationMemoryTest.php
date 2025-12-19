<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Memory;

use AgentPHP\Core\Message;
use AgentPHP\Memory\ConversationMemory;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Memory\ConversationMemory
 */
class ConversationMemoryTest extends TestCase
{
    private ConversationMemory $memory;

    protected function setUp(): void
    {
        $this->memory = new ConversationMemory();
    }

    public function testSetSystemMessage(): void
    {
        $this->memory->setSystemMessage('You are a helpful assistant.');

        $this->assertTrue($this->memory->hasSystemMessage());
        $this->assertSame('You are a helpful assistant.', $this->memory->getSystemMessage()->getContent());
    }

    public function testSetSystemMessageWithMessageObject(): void
    {
        $message = Message::system('System prompt');

        $this->memory->setSystemMessage($message);

        $this->assertSame($message, $this->memory->getSystemMessage());
    }

    public function testClearSystemMessage(): void
    {
        $this->memory->setSystemMessage('Test');
        $this->memory->clearSystemMessage();

        $this->assertFalse($this->memory->hasSystemMessage());
        $this->assertNull($this->memory->getSystemMessage());
    }

    public function testAddMessage(): void
    {
        $this->memory->add(Message::user('Hello'));

        $this->assertSame(1, $this->memory->getMessageCount());
    }

    public function testAddUserMessage(): void
    {
        $this->memory->addUserMessage('Hello', ['source' => 'test']);

        $messages = $this->memory->getMessagesWithoutSystem();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isUser());
        $this->assertSame('test', $messages[0]->getMetadataValue('source'));
    }

    public function testAddAssistantMessage(): void
    {
        $this->memory->addAssistantMessage('Hi there!');

        $messages = $this->memory->getMessagesWithoutSystem();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isAssistant());
    }

    public function testAddToolMessage(): void
    {
        $this->memory->addToolMessage('Result', 'call_123', 'search');

        $messages = $this->memory->getMessagesWithoutSystem();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isTool());
    }

    public function testGetMessagesIncludesSystemMessage(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $messages = $this->memory->getMessages();

        $this->assertCount(2, $messages);
        $this->assertTrue($messages[0]->isSystem());
        $this->assertTrue($messages[1]->isUser());
    }

    public function testGetMessagesWithoutSystem(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $messages = $this->memory->getMessagesWithoutSystem();

        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isUser());
    }

    public function testGetLastN(): void
    {
        $this->memory->addUserMessage('1');
        $this->memory->addAssistantMessage('2');
        $this->memory->addUserMessage('3');

        $last2 = $this->memory->getLastN(2);

        $this->assertCount(2, $last2);
        $this->assertSame('2', $last2[0]->getContent());
    }

    public function testGetLastNWithSystem(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('1');
        $this->memory->addUserMessage('2');
        $this->memory->addUserMessage('3');

        $messages = $this->memory->getLastNWithSystem(2);

        $this->assertCount(3, $messages);
        $this->assertTrue($messages[0]->isSystem());
    }

    public function testClear(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $this->memory->clear();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertFalse($this->memory->hasSystemMessage());
    }

    public function testClearConversation(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $this->memory->clearConversation();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertTrue($this->memory->hasSystemMessage());
    }

    public function testGetTokenCount(): void
    {
        $this->memory->setSystemMessage('System message');
        $this->memory->addUserMessage('User message');

        $count = $this->memory->getTokenCount();

        $this->assertGreaterThan(0, $count);
    }

    public function testGetSystemMessageTokenCount(): void
    {
        $this->assertSame(0, $this->memory->getSystemMessageTokenCount());

        $this->memory->setSystemMessage('System message here');

        $this->assertGreaterThan(0, $this->memory->getSystemMessageTokenCount());
    }

    public function testGetConversationTokenCount(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('Hello world');

        $convTokens = $this->memory->getConversationTokenCount();
        $totalTokens = $this->memory->getTokenCount();

        $this->assertLessThan($totalTokens, $convTokens);
    }

    public function testGetMessageCount(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        // Message count excludes system message
        $this->assertSame(1, $this->memory->getMessageCount());
    }

    public function testGetTotalMessageCount(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        // Total includes system message
        $this->assertSame(2, $this->memory->getTotalMessageCount());
    }

    public function testIsEmpty(): void
    {
        $this->assertTrue($this->memory->isEmpty());

        $this->memory->addUserMessage('Hello');

        $this->assertFalse($this->memory->isEmpty());
    }

    public function testGetLastMessage(): void
    {
        $this->assertNull($this->memory->getLastMessage());

        $this->memory->addUserMessage('First');
        $this->memory->addAssistantMessage('Last');

        $this->assertSame('Last', $this->memory->getLastMessage()->getContent());
    }

    public function testGetLastUserMessage(): void
    {
        $this->assertNull($this->memory->getLastUserMessage());

        $this->memory->addUserMessage('User 1');
        $this->memory->addAssistantMessage('Assistant');
        $this->memory->addUserMessage('User 2');

        $this->assertSame('User 2', $this->memory->getLastUserMessage()->getContent());
    }

    public function testGetLastAssistantMessage(): void
    {
        $this->assertNull($this->memory->getLastAssistantMessage());

        $this->memory->addAssistantMessage('Assistant 1');
        $this->memory->addUserMessage('User');
        $this->memory->addAssistantMessage('Assistant 2');

        $this->assertSame('Assistant 2', $this->memory->getLastAssistantMessage()->getContent());
    }

    public function testToArray(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $array = $this->memory->toArray();

        $this->assertArrayHasKey('system_message', $array);
        $this->assertArrayHasKey('messages', $array);
        $this->assertCount(1, $array['messages']);
    }

    public function testFromArray(): void
    {
        $data = [
            'system_message' => ['role' => 'system', 'content' => 'System'],
            'messages' => [
                ['role' => 'user', 'content' => 'Hello'],
            ],
        ];

        $memory = ConversationMemory::fromArray($data);

        $this->assertTrue($memory->hasSystemMessage());
        $this->assertSame(1, $memory->getMessageCount());
    }

    public function testJsonSerialize(): void
    {
        $this->memory->addUserMessage('Hello');

        $json = json_encode($this->memory);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('messages', $decoded);
    }

    public function testMessageOrder(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('1');
        $this->memory->addAssistantMessage('2');
        $this->memory->addUserMessage('3');

        $messages = $this->memory->getMessages();

        $this->assertSame('System', $messages[0]->getContent());
        $this->assertSame('1', $messages[1]->getContent());
        $this->assertSame('2', $messages[2]->getContent());
        $this->assertSame('3', $messages[3]->getContent());
    }
}
