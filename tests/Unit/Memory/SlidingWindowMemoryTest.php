<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Memory;

use AgentPHP\Core\Message;
use AgentPHP\Memory\SlidingWindowMemory;
use AgentPHP\Memory\TokenCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Memory\SlidingWindowMemory
 */
class SlidingWindowMemoryTest extends TestCase
{
    private SlidingWindowMemory $memory;

    protected function setUp(): void
    {
        $this->memory = new SlidingWindowMemory(1000, 200);
    }

    public function testConstruction(): void
    {
        $this->assertSame(1000, $this->memory->getMaxTokens());
        $this->assertSame(200, $this->memory->getReservedTokens());
        $this->assertSame(800, $this->memory->getEffectiveLimit());
    }

    public function testForContextSize(): void
    {
        $memory = SlidingWindowMemory::forContextSize(4000, 0.75, 'openai');

        $this->assertSame(3000, $memory->getMaxTokens());
        $this->assertSame(600, $memory->getReservedTokens());
    }

    public function testForContextSizeWithAnthropic(): void
    {
        $memory = SlidingWindowMemory::forContextSize(100000, 0.8, 'anthropic');

        $this->assertSame(80000, $memory->getMaxTokens());
    }

    public function testSetSystemMessage(): void
    {
        $this->memory->setSystemMessage('You are a helpful assistant.');

        $this->assertNotNull($this->memory->getSystemMessage());
        $this->assertSame('You are a helpful assistant.', $this->memory->getSystemMessage()->getContent());
    }

    public function testSetSystemMessageWithMessageObject(): void
    {
        $message = Message::system('System prompt');

        $this->memory->setSystemMessage($message);

        $this->assertSame($message, $this->memory->getSystemMessage());
    }

    public function testAddMessage(): void
    {
        $this->memory->add(Message::user('Hello'));

        $this->assertSame(1, $this->memory->getMessageCount());
    }

    public function testAddUserMessage(): void
    {
        $this->memory->addUserMessage('Hello');

        $messages = $this->memory->getMessages();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isUser());
    }

    public function testAddAssistantMessage(): void
    {
        $this->memory->addAssistantMessage('Hi there!');

        $messages = $this->memory->getMessages();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isAssistant());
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

    public function testClear(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $this->memory->clear();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertNull($this->memory->getSystemMessage());
    }

    public function testClearConversation(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('User');

        $this->memory->clearConversation();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertNotNull($this->memory->getSystemMessage());
    }

    public function testGetTokenCount(): void
    {
        $this->memory->addUserMessage('Hello world');

        $this->assertGreaterThan(0, $this->memory->getTokenCount());
    }

    public function testGetAvailableTokens(): void
    {
        $available = $this->memory->getAvailableTokens();

        // Should be close to effective limit when empty
        $this->assertLessThanOrEqual(800, $available);
        $this->assertGreaterThan(700, $available);
    }

    public function testGetAvailableTokensDecreases(): void
    {
        $before = $this->memory->getAvailableTokens();

        $this->memory->addUserMessage('This is a test message with some content.');

        $after = $this->memory->getAvailableTokens();

        $this->assertLessThan($before, $after);
    }

    public function testSetMaxTokens(): void
    {
        $this->memory->setMaxTokens(2000);

        $this->assertSame(2000, $this->memory->getMaxTokens());
        $this->assertSame(1800, $this->memory->getEffectiveLimit());
    }

    public function testSetReservedTokens(): void
    {
        $this->memory->setReservedTokens(300);

        $this->assertSame(300, $this->memory->getReservedTokens());
        $this->assertSame(700, $this->memory->getEffectiveLimit());
    }

    public function testGetUsageRatio(): void
    {
        $this->assertSame(0.0, $this->memory->getUsageRatio());

        $this->memory->addUserMessage('Hello');

        $this->assertGreaterThan(0.0, $this->memory->getUsageRatio());
        $this->assertLessThan(1.0, $this->memory->getUsageRatio());
    }

    public function testIsNearCapacity(): void
    {
        $this->assertFalse($this->memory->isNearCapacity());

        // Fill up memory
        $smallMemory = new SlidingWindowMemory(100, 10);

        for ($i = 0; $i < 50; $i++) {
            $smallMemory->addUserMessage("Message {$i} with some content");
        }

        // Should be near capacity or have trimmed
        $this->assertTrue($smallMemory->getUsageRatio() <= 1.0);
    }

    public function testTrimmingOccursWhenOverLimit(): void
    {
        $smallMemory = new SlidingWindowMemory(200, 50);

        // Add many messages
        for ($i = 0; $i < 20; $i++) {
            $smallMemory->addUserMessage("This is message number {$i}");
        }

        // Should have trimmed to stay within limit
        $this->assertLessThanOrEqual(150, $smallMemory->getTokenCount());
    }

    public function testSystemMessagePreservedDuringTrimming(): void
    {
        $smallMemory = new SlidingWindowMemory(200, 50);
        $smallMemory->setSystemMessage('Important system context');

        // Add many messages
        for ($i = 0; $i < 20; $i++) {
            $smallMemory->addUserMessage("Message {$i}");
        }

        // System message should still be present
        $this->assertNotNull($smallMemory->getSystemMessage());
        $this->assertSame('Important system context', $smallMemory->getSystemMessage()->getContent());
    }

    public function testIsEmpty(): void
    {
        $this->assertTrue($this->memory->isEmpty());

        $this->memory->addUserMessage('Hello');

        $this->assertFalse($this->memory->isEmpty());
    }

    public function testToArray(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->addUserMessage('Hello');

        $array = $this->memory->toArray();

        $this->assertArrayHasKey('max_tokens', $array);
        $this->assertArrayHasKey('reserved_tokens', $array);
        $this->assertArrayHasKey('memory', $array);
        $this->assertSame(1000, $array['max_tokens']);
        $this->assertSame(200, $array['reserved_tokens']);
    }

    public function testFromArray(): void
    {
        $data = [
            'max_tokens' => 2000,
            'reserved_tokens' => 400,
            'memory' => [
                'system_message' => ['role' => 'system', 'content' => 'System'],
                'messages' => [
                    ['role' => 'user', 'content' => 'Hello'],
                ],
            ],
        ];

        $memory = SlidingWindowMemory::fromArray($data);

        $this->assertSame(2000, $memory->getMaxTokens());
        $this->assertSame(400, $memory->getReservedTokens());
        $this->assertNotNull($memory->getSystemMessage());
        $this->assertSame(1, $memory->getMessageCount());
    }

    public function testFromArrayWithDefaults(): void
    {
        $memory = SlidingWindowMemory::fromArray([]);

        $this->assertSame(4000, $memory->getMaxTokens());
        $this->assertSame(500, $memory->getReservedTokens());
    }

    public function testJsonSerialize(): void
    {
        $this->memory->addUserMessage('Hello');

        $json = json_encode($this->memory);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('max_tokens', $decoded);
        $this->assertArrayHasKey('reserved_tokens', $decoded);
        $this->assertArrayHasKey('memory', $decoded);
    }

    public function testCustomTokenCounter(): void
    {
        $counter = TokenCounter::forAnthropic();
        $memory = new SlidingWindowMemory(1000, 200, $counter);

        $memory->addUserMessage('Hello world');

        // Should work with custom counter
        $this->assertGreaterThan(0, $memory->getTokenCount());
    }

    public function testFluentInterface(): void
    {
        $result = $this->memory
            ->setSystemMessage('System')
            ->addUserMessage('Hello')
            ->addAssistantMessage('Hi')
            ->setMaxTokens(2000)
            ->setReservedTokens(300)
            ->clearConversation();

        $this->assertSame($this->memory, $result);
    }

    public function testGetAvailableTokensNeverNegative(): void
    {
        // Set a very small limit
        $smallMemory = new SlidingWindowMemory(50, 40);

        // Available should still be >= 0
        $this->assertGreaterThanOrEqual(0, $smallMemory->getAvailableTokens());

        // Add messages that would exceed
        $smallMemory->addUserMessage('Test message');

        $this->assertGreaterThanOrEqual(0, $smallMemory->getAvailableTokens());
    }

    public function testEffectiveLimitCalculation(): void
    {
        $memory = new SlidingWindowMemory(1000, 250);

        $this->assertSame(750, $memory->getEffectiveLimit());

        $memory->setMaxTokens(500);
        $this->assertSame(250, $memory->getEffectiveLimit());

        $memory->setReservedTokens(100);
        $this->assertSame(400, $memory->getEffectiveLimit());
    }
}
