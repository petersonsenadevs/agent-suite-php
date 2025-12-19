<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Memory;

use AgentPHP\Core\Message;
use AgentPHP\Memory\TokenCounter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Memory\TokenCounter
 */
class TokenCounterTest extends TestCase
{
    private TokenCounter $counter;

    protected function setUp(): void
    {
        $this->counter = new TokenCounter();
    }

    public function testCountEmptyString(): void
    {
        $this->assertSame(0, $this->counter->countString(''));
    }

    public function testCountSimpleString(): void
    {
        // "Hello world" = 11 chars, ~3 tokens at 4 chars/token
        $count = $this->counter->countString('Hello world');

        $this->assertGreaterThan(0, $count);
        $this->assertLessThan(10, $count);
    }

    public function testCountLongString(): void
    {
        $text = str_repeat('word ', 100); // 500 chars
        $count = $this->counter->countString($text);

        // 500 / 4 = 125 tokens approximately
        $this->assertGreaterThan(100, $count);
        $this->assertLessThan(150, $count);
    }

    public function testCountMessage(): void
    {
        $message = Message::user('Hello, how are you?');
        $count = $this->counter->countMessage($message);

        // Content tokens + overhead
        $this->assertGreaterThan(4, $count);
    }

    public function testCountMessageWithName(): void
    {
        $message = Message::tool('Result', 'call_123', 'my_tool');
        $count = $this->counter->countMessage($message);

        // Should include name tokens
        $this->assertGreaterThan(4, $count);
    }

    public function testCountMessages(): void
    {
        $messages = [
            Message::user('Hello'),
            Message::assistant('Hi there!'),
            Message::user('How are you?'),
        ];

        $count = $this->counter->countMessages($messages);

        $this->assertGreaterThan(10, $count);
    }

    public function testCountEmptyMessages(): void
    {
        $count = $this->counter->countMessages([]);

        $this->assertSame(0, $count);
    }

    public function testCountMessageArray(): void
    {
        $data = [
            'role' => 'user',
            'content' => 'Hello world',
            'name' => 'TestUser',
        ];

        $count = $this->counter->countMessageArray($data);

        $this->assertGreaterThan(4, $count);
    }

    public function testGetMessageCountWithinLimit(): void
    {
        $messages = [
            Message::user('First message'),
            Message::assistant('Response 1'),
            Message::user('Second message'),
            Message::assistant('Response 2'),
            Message::user('Third message'),
        ];

        // Small limit should only fit some messages
        $count = $this->counter->getMessageCountWithinLimit($messages, 50);

        $this->assertLessThanOrEqual(5, $count);
        $this->assertGreaterThanOrEqual(0, $count);
    }

    public function testGetMessageCountWithinLargeLimit(): void
    {
        $messages = [
            Message::user('Hello'),
            Message::assistant('Hi'),
        ];

        $count = $this->counter->getMessageCountWithinLimit($messages, 10000);

        $this->assertSame(2, $count);
    }

    public function testForOpenAI(): void
    {
        $counter = TokenCounter::forOpenAI();

        $this->assertSame(4.0, $counter->getCharsPerToken());
        $this->assertSame(4, $counter->getMessageOverhead());
    }

    public function testForAnthropic(): void
    {
        $counter = TokenCounter::forAnthropic();

        $this->assertSame(3.5, $counter->getCharsPerToken());
        $this->assertSame(3, $counter->getMessageOverhead());
    }

    public function testForGoogle(): void
    {
        $counter = TokenCounter::forGoogle();

        $this->assertSame(4.0, $counter->getCharsPerToken());
    }

    public function testEstimateTokensFromChars(): void
    {
        $tokens = $this->counter->estimateTokensFromChars(100);

        $this->assertSame(25, $tokens);
    }

    public function testEstimateCharsFromTokens(): void
    {
        $chars = $this->counter->estimateCharsFromTokens(25);

        $this->assertSame(100, $chars);
    }

    public function testCustomCharsPerToken(): void
    {
        $counter = new TokenCounter(2.0, 5);

        $this->assertSame(2.0, $counter->getCharsPerToken());
        $this->assertSame(5, $counter->getMessageOverhead());

        // 8 chars / 2 = 4 tokens
        $this->assertSame(4, $counter->countString('12345678'));
    }
}
