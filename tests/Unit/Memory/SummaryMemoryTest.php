<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Memory;

use AgentPHP\Core\Message;
use AgentPHP\Memory\SummaryMemory;
use AgentPHP\Memory\TokenCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Memory\SummaryMemory
 */
class SummaryMemoryTest extends TestCase
{
    private SummaryMemory $memory;

    protected function setUp(): void
    {
        $this->memory = new SummaryMemory(500, 2);
    }

    public function testConstruction(): void
    {
        $memory = new SummaryMemory(1000, 4);

        $this->assertTrue($memory->isEmpty());
        $this->assertFalse($memory->hasSummary());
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

    public function testSetSummary(): void
    {
        $this->memory->setSummary('User asked about weather.');

        $this->assertTrue($this->memory->hasSummary());
        $this->assertSame('User asked about weather.', $this->memory->getSummary());
    }

    public function testGetSummaryReturnsNull(): void
    {
        $this->assertNull($this->memory->getSummary());
    }

    public function testAddMessage(): void
    {
        $this->memory->add(Message::user('Hello'));

        $this->assertSame(1, $this->memory->getMessageCount());
    }

    public function testAddUserMessage(): void
    {
        $this->memory->addUserMessage('Hello');

        $messages = $this->memory->getRecentMessages();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isUser());
    }

    public function testAddAssistantMessage(): void
    {
        $this->memory->addAssistantMessage('Hi there!');

        $messages = $this->memory->getRecentMessages();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->isAssistant());
    }

    public function testGetMessagesIncludesSystemAndSummary(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->setSummary('Previous summary');
        $this->memory->addUserMessage('Hello');

        $messages = $this->memory->getMessages();

        $this->assertCount(3, $messages);
        $this->assertTrue($messages[0]->isSystem());
        $this->assertTrue($messages[1]->isSystem()); // Summary is system message
        $this->assertTrue($messages[2]->isUser());
    }

    public function testGetRecentMessages(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->setSummary('Summary');
        $this->memory->addUserMessage('Hello');
        $this->memory->addAssistantMessage('Hi');

        $recent = $this->memory->getRecentMessages();

        $this->assertCount(2, $recent);
        $this->assertSame('Hello', $recent[0]->getContent());
        $this->assertSame('Hi', $recent[1]->getContent());
    }

    public function testClear(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->setSummary('Summary');
        $this->memory->addUserMessage('Hello');

        $this->memory->clear();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertNull($this->memory->getSystemMessage());
        $this->assertFalse($this->memory->hasSummary());
    }

    public function testClearConversation(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->setSummary('Summary');
        $this->memory->addUserMessage('Hello');

        $this->memory->clearConversation();

        $this->assertTrue($this->memory->isEmpty());
        $this->assertNotNull($this->memory->getSystemMessage());
        $this->assertFalse($this->memory->hasSummary());
    }

    public function testGetTokenCount(): void
    {
        $this->memory->setSystemMessage('System message');
        $this->memory->addUserMessage('Hello world');

        $this->assertGreaterThan(0, $this->memory->getTokenCount());
    }

    public function testGetTokenCountIncludesSummary(): void
    {
        $this->memory->addUserMessage('Hello');
        $beforeSummary = $this->memory->getTokenCount();

        $this->memory->setSummary('This is a summary of previous conversation.');
        $afterSummary = $this->memory->getTokenCount();

        $this->assertGreaterThan($beforeSummary, $afterSummary);
    }

    public function testGetRecentTokenCount(): void
    {
        $this->memory->addUserMessage('Hello world');

        $recentTokens = $this->memory->getRecentTokenCount();

        $this->assertGreaterThan(0, $recentTokens);
    }

    public function testIsEmpty(): void
    {
        $this->assertTrue($this->memory->isEmpty());

        $this->memory->addUserMessage('Hello');
        $this->assertFalse($this->memory->isEmpty());

        $this->memory->clear();
        $this->memory->setSummary('Summary');
        $this->assertFalse($this->memory->isEmpty());
    }

    public function testSetSummarizer(): void
    {
        $called = false;
        $this->memory->setSummarizer(function (array $messages) use (&$called) {
            $called = true;

            return 'Summarized';
        });

        // Summarizer is set but not called until needed
        $this->assertFalse($called);
    }

    public function testForceSummarizeWithoutSummarizer(): void
    {
        $this->memory->addUserMessage('Hello');
        $this->memory->addAssistantMessage('Hi');
        $this->memory->addUserMessage('How are you?');

        $result = $this->memory->forceSummarize();

        $this->assertFalse($result);
    }

    public function testForceSummarizeWithSummarizer(): void
    {
        $this->memory = new SummaryMemory(500, 2);

        $this->memory->setSummarizer(function (array $messages) {
            return 'Summary of ' . count($messages) . ' messages';
        });

        $this->memory->addUserMessage('Message 1');
        $this->memory->addAssistantMessage('Response 1');
        $this->memory->addUserMessage('Message 2');
        $this->memory->addAssistantMessage('Response 2');
        $this->memory->addUserMessage('Message 3');

        $result = $this->memory->forceSummarize();

        $this->assertTrue($result);
        $this->assertTrue($this->memory->hasSummary());
        $this->assertSame(2, $this->memory->getMessageCount());
    }

    public function testForceSummarizeWithTooFewMessages(): void
    {
        $this->memory->setSummarizer(fn ($messages) => 'Summary');
        $this->memory->addUserMessage('Only one');

        $result = $this->memory->forceSummarize();

        $this->assertFalse($result);
    }

    public function testAutoSummarizeOnTokenLimit(): void
    {
        // Create memory with small token limit
        $memory = new SummaryMemory(100, 2);

        $summarized = false;
        $memory->setSummarizer(function (array $messages) use (&$summarized) {
            $summarized = true;

            return 'Summary';
        });

        // Add messages until token limit triggers summarization
        for ($i = 0; $i < 10; ++$i) {
            $memory->addUserMessage("This is a longer message number {$i} with more content");
        }

        // Should have triggered summarization
        $this->assertTrue($summarized);
    }

    public function testSummaryIncludesPreviousSummary(): void
    {
        $receivedMessages = [];

        $this->memory = new SummaryMemory(100, 2);
        $this->memory->setSummarizer(function (array $messages) use (&$receivedMessages) {
            $receivedMessages = $messages;

            return 'New summary';
        });

        // First batch
        $this->memory->setSummary('Old summary');
        $this->memory->addUserMessage('Message 1');
        $this->memory->addAssistantMessage('Response 1');
        $this->memory->addUserMessage('Message 2');
        $this->memory->addAssistantMessage('Response 2');
        $this->memory->addUserMessage('Message 3');

        $this->memory->forceSummarize();

        // First message should be the old summary
        $this->assertNotEmpty($receivedMessages);
        $this->assertStringContainsString('Old summary', $receivedMessages[0]->getContent());
    }

    public function testSetMaxRecentTokens(): void
    {
        $result = $this->memory->setMaxRecentTokens(1000);

        $this->assertSame($this->memory, $result);
    }

    public function testSetKeepRecentCount(): void
    {
        $result = $this->memory->setKeepRecentCount(5);

        $this->assertSame($this->memory, $result);
    }

    public function testToArray(): void
    {
        $this->memory->setSystemMessage('System');
        $this->memory->setSummary('Summary text');
        $this->memory->addUserMessage('Hello');

        $array = $this->memory->toArray();

        $this->assertArrayHasKey('max_recent_tokens', $array);
        $this->assertArrayHasKey('keep_recent_count', $array);
        $this->assertArrayHasKey('recent_messages', $array);
        $this->assertArrayHasKey('system_message', $array);
        $this->assertArrayHasKey('summary', $array);
        $this->assertSame('Summary text', $array['summary']);
    }

    public function testFromArray(): void
    {
        $data = [
            'max_recent_tokens' => 1000,
            'keep_recent_count' => 3,
            'system_message' => ['role' => 'system', 'content' => 'System'],
            'summary' => 'Previous summary',
            'recent_messages' => [
                ['role' => 'user', 'content' => 'Hello'],
                ['role' => 'assistant', 'content' => 'Hi'],
            ],
        ];

        $memory = SummaryMemory::fromArray($data);

        $this->assertNotNull($memory->getSystemMessage());
        $this->assertTrue($memory->hasSummary());
        $this->assertSame('Previous summary', $memory->getSummary());
        $this->assertSame(2, $memory->getMessageCount());
    }

    public function testFromArrayWithDefaults(): void
    {
        $memory = SummaryMemory::fromArray([]);

        $this->assertFalse($memory->hasSummary());
        $this->assertNull($memory->getSystemMessage());
        $this->assertTrue($memory->isEmpty());
    }

    public function testJsonSerialize(): void
    {
        $this->memory->addUserMessage('Hello');

        $json = json_encode($this->memory);
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('recent_messages', $decoded);
        $this->assertArrayHasKey('max_recent_tokens', $decoded);
    }

    public function testCustomTokenCounter(): void
    {
        $counter = TokenCounter::forAnthropic();
        $memory = new SummaryMemory(500, 2, $counter);

        $memory->addUserMessage('Hello world');

        $this->assertGreaterThan(0, $memory->getTokenCount());
    }

    public function testFluentInterface(): void
    {
        $result = $this->memory
            ->setSystemMessage('System')
            ->setSummary('Summary')
            ->addUserMessage('Hello')
            ->addAssistantMessage('Hi')
            ->setMaxRecentTokens(1000)
            ->setKeepRecentCount(5)
            ->clearConversation();

        $this->assertSame($this->memory, $result);
    }

    public function testGetMessageCount(): void
    {
        $this->assertSame(0, $this->memory->getMessageCount());

        $this->memory->addUserMessage('One');
        $this->assertSame(1, $this->memory->getMessageCount());

        $this->memory->addAssistantMessage('Two');
        $this->assertSame(2, $this->memory->getMessageCount());
    }

    public function testSummarizationPreservesRecentMessages(): void
    {
        $this->memory = new SummaryMemory(500, 2);
        $this->memory->setSummarizer(fn ($messages) => 'Summary');

        $this->memory->addUserMessage('Old 1');
        $this->memory->addAssistantMessage('Old 2');
        $this->memory->addUserMessage('Recent 1');
        $this->memory->addAssistantMessage('Recent 2');
        $this->memory->addUserMessage('Recent 3');

        $this->memory->forceSummarize();

        $recent = $this->memory->getRecentMessages();
        $this->assertCount(2, $recent);
        $this->assertSame('Recent 2', $recent[0]->getContent());
        $this->assertSame('Recent 3', $recent[1]->getContent());
    }
}
