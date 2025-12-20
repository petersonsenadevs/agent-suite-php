<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Conversation;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Memory\ConversationMemory;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Conversation
 */
class ConversationTest extends TestCase
{
    public function testCreate(): void
    {
        $conversation = Conversation::create();

        $this->assertNotEmpty($conversation->getId());
        $this->assertStringStartsWith('conv_', $conversation->getId());
        $this->assertInstanceOf(ConversationMemory::class, $conversation->getMemory());
        $this->assertTrue($conversation->isActive());
    }

    public function testWithId(): void
    {
        $conversation = Conversation::withId('custom_id');

        $this->assertSame('custom_id', $conversation->getId());
    }

    public function testAddMessage(): void
    {
        $conversation = Conversation::create();
        $message = Message::user('Hello');

        $result = $conversation->addMessage($message);

        $this->assertSame($conversation, $result);
        $this->assertSame(1, $conversation->getMessageCount());
        $this->assertNotNull($conversation->getUpdatedAt());
    }

    public function testAddUserMessage(): void
    {
        $conversation = Conversation::create();

        $conversation->addUserMessage('Hello');

        $this->assertSame(1, $conversation->getMessageCount());
        $this->assertSame(1, $conversation->getTurnCount());
    }

    public function testAddAssistantMessage(): void
    {
        $conversation = Conversation::create();

        $conversation->addAssistantMessage('Hi there!');

        $this->assertSame(1, $conversation->getMessageCount());
        $this->assertSame(0, $conversation->getTurnCount()); // Assistant messages don't count as turns
    }

    public function testAddToolMessage(): void
    {
        $conversation = Conversation::create();

        $conversation->addToolMessage('Result', 'call_1', 'search');

        $history = $conversation->getHistory();

        $this->assertCount(1, $history);
        $this->assertSame(Message::ROLE_TOOL, $history[0]->getRole());
    }

    public function testAddResponse(): void
    {
        $conversation = Conversation::create();
        $usage = new Usage(10, 20);
        $response = Response::text('Hello')->withUsage($usage);

        $conversation->addResponse($response);

        $this->assertSame(1, $conversation->getMessageCount());
        $this->assertNotNull($conversation->getTotalUsage());
        $this->assertSame(30, $conversation->getTotalUsage()->getTotalTokens());
    }

    public function testGetHistory(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->addAssistantMessage('Hi!');

        $history = $conversation->getHistory();

        $this->assertCount(2, $history);
    }

    public function testGetTokenCount(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');

        $tokenCount = $conversation->getTokenCount();

        $this->assertGreaterThan(0, $tokenCount);
    }

    public function testClear(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->setMetadataValue('key', 'value');

        $result = $conversation->clear();

        $this->assertSame($conversation, $result);
        $this->assertTrue($conversation->isEmpty());
        $this->assertSame(0, $conversation->getTurnCount());
        $this->assertNull($conversation->getTotalUsage());
        $this->assertSame('value', $conversation->getMetadataValue('key')); // Metadata preserved
    }

    public function testClearWithoutPreservingMetadata(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->setMetadataValue('key', 'value');

        $conversation->clear(false);

        $this->assertEmpty($conversation->getMetadata());
    }

    public function testReset(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->pause();
        $conversation->setMetadataValue('key', 'value');

        $result = $conversation->reset();

        $this->assertSame($conversation, $result);
        $this->assertTrue($conversation->isEmpty());
        $this->assertTrue($conversation->isActive());
        $this->assertFalse($conversation->isPaused());
        $this->assertEmpty($conversation->getMetadata());
    }

    public function testMetadata(): void
    {
        $conversation = Conversation::create();

        $conversation->setMetadata(['foo' => 'bar']);
        $conversation->setMetadataValue('baz', 'qux');

        $this->assertSame('bar', $conversation->getMetadataValue('foo'));
        $this->assertSame('qux', $conversation->getMetadataValue('baz'));
        $this->assertNull($conversation->getMetadataValue('missing'));
        $this->assertSame('default', $conversation->getMetadataValue('missing', 'default'));
        $this->assertTrue($conversation->hasMetadata('foo'));
        $this->assertFalse($conversation->hasMetadata('missing'));
    }

    public function testRemoveMetadata(): void
    {
        $conversation = Conversation::create();
        $conversation->setMetadataValue('key', 'value');

        $result = $conversation->removeMetadata('key');

        $this->assertSame($conversation, $result);
        $this->assertFalse($conversation->hasMetadata('key'));
    }

    public function testAgentName(): void
    {
        $conversation = Conversation::create();

        $result = $conversation->setAgentName('TestAgent');

        $this->assertSame($conversation, $result);
        $this->assertSame('TestAgent', $conversation->getAgentName());
    }

    public function testUsage(): void
    {
        $conversation = Conversation::create();

        $conversation->addUsage(new Usage(10, 20));
        $conversation->addUsage(new Usage(5, 15));

        $total = $conversation->getTotalUsage();

        $this->assertNotNull($total);
        $this->assertSame(15, $total->getPromptTokens());
        $this->assertSame(35, $total->getCompletionTokens());
    }

    public function testState(): void
    {
        $conversation = Conversation::create();

        $this->assertTrue($conversation->isActive());
        $this->assertFalse($conversation->isPaused());
        $this->assertFalse($conversation->isCompleted());

        $conversation->pause();
        $this->assertTrue($conversation->isPaused());
        $this->assertFalse($conversation->isActive());

        $conversation->resume();
        $this->assertFalse($conversation->isPaused());
        $this->assertTrue($conversation->isActive());

        $conversation->complete();
        $this->assertTrue($conversation->isCompleted());
        $this->assertFalse($conversation->isActive());
    }

    public function testDeactivate(): void
    {
        $conversation = Conversation::create();

        $result = $conversation->deactivate();

        $this->assertSame($conversation, $result);
        $this->assertFalse($conversation->isActive());
    }

    public function testGetState(): void
    {
        $conversation = Conversation::create();

        $state = $conversation->getState();

        $this->assertArrayHasKey('active', $state);
        $this->assertArrayHasKey('paused', $state);
        $this->assertArrayHasKey('completed', $state);
    }

    public function testGetLastMessage(): void
    {
        $conversation = Conversation::create();

        $this->assertNull($conversation->getLastMessage());

        $conversation->addUserMessage('First');
        $conversation->addAssistantMessage('Second');

        $last = $conversation->getLastMessage();

        $this->assertNotNull($last);
        $this->assertSame('Second', $last->getContent());
    }

    public function testGetLastUserMessage(): void
    {
        $conversation = Conversation::create();

        $this->assertNull($conversation->getLastUserMessage());

        $conversation->addUserMessage('Hello');
        $conversation->addAssistantMessage('Hi');
        $conversation->addUserMessage('How are you?');
        $conversation->addAssistantMessage('Good');

        $lastUser = $conversation->getLastUserMessage();

        $this->assertNotNull($lastUser);
        $this->assertSame('How are you?', $lastUser->getContent());
    }

    public function testGetLastAssistantMessage(): void
    {
        $conversation = Conversation::create();

        $this->assertNull($conversation->getLastAssistantMessage());

        $conversation->addUserMessage('Hello');
        $conversation->addAssistantMessage('Hi');
        $conversation->addUserMessage('Bye');
        $conversation->addAssistantMessage('Goodbye');

        $lastAssistant = $conversation->getLastAssistantMessage();

        $this->assertNotNull($lastAssistant);
        $this->assertSame('Goodbye', $lastAssistant->getContent());
    }

    public function testIsEmpty(): void
    {
        $conversation = Conversation::create();

        $this->assertTrue($conversation->isEmpty());

        $conversation->addUserMessage('Hello');

        $this->assertFalse($conversation->isEmpty());
    }

    public function testGetDuration(): void
    {
        $conversation = Conversation::create();
        usleep(100000); // 100ms
        $conversation->addUserMessage('Hello');

        $duration = $conversation->getDuration();

        $this->assertGreaterThanOrEqual(0, $duration);
    }

    public function testFork(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->addAssistantMessage('Hi');
        $conversation->setMetadataValue('key', 'value');
        $conversation->setAgentName('TestAgent');

        $fork = $conversation->fork();

        $this->assertNotSame($conversation->getId(), $fork->getId());
        $this->assertSame($conversation->getMessageCount(), $fork->getMessageCount());
        $this->assertSame('value', $fork->getMetadataValue('key'));
        $this->assertSame('TestAgent', $fork->getAgentName());
        $this->assertSame($conversation->getId(), $fork->getMetadataValue('forked_from'));
    }

    public function testToArray(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');
        $conversation->setAgentName('TestAgent');
        $conversation->setMetadataValue('key', 'value');

        $array = $conversation->toArray();

        $this->assertArrayHasKey('id', $array);
        $this->assertSame('TestAgent', $array['agent_name']);
        $this->assertCount(1, $array['messages']);
        $this->assertSame(['key' => 'value'], $array['metadata']);
        $this->assertArrayHasKey('started_at', $array);
        $this->assertArrayHasKey('state', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 'conv_test123',
            'agent_name' => 'TestAgent',
            'messages' => [
                ['role' => 'user', 'content' => 'Hello'],
                ['role' => 'assistant', 'content' => 'Hi'],
            ],
            'metadata' => ['key' => 'value'],
            'turn_count' => 1,
            'state' => ['active' => true, 'paused' => false, 'completed' => false],
        ];

        $conversation = Conversation::fromArray($data);

        $this->assertSame('conv_test123', $conversation->getId());
        $this->assertSame('TestAgent', $conversation->getAgentName());
        $this->assertSame(2, $conversation->getMessageCount());
        $this->assertSame('value', $conversation->getMetadataValue('key'));
        $this->assertSame(1, $conversation->getTurnCount());
    }

    public function testJsonSerialize(): void
    {
        $conversation = Conversation::create();
        $conversation->addUserMessage('Hello');

        $json = json_encode($conversation);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('id', $decoded);
        $this->assertArrayHasKey('messages', $decoded);
    }

    public function testStartedAt(): void
    {
        $conversation = Conversation::create();

        $this->assertInstanceOf(DateTimeImmutable::class, $conversation->getStartedAt());
    }
}
