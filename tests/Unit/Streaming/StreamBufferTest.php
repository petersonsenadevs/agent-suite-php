<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming;

use AgentPHP\Streaming\StreamBuffer;
use OverflowException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StreamBuffer.
 *
 * @covers \AgentPHP\Streaming\StreamBuffer
 */
class StreamBufferTest extends TestCase
{
    public function testClassExists(): void
    {
        $this->assertTrue(class_exists(StreamBuffer::class));
    }

    public function testConstructorDefaults(): void
    {
        $buffer = new StreamBuffer();

        $this->assertEquals(1048576, $buffer->getMaxSize());
        $this->assertTrue($buffer->isEmpty());
        $this->assertEquals(0, $buffer->size());
    }

    public function testConstructorWithCustomMaxSize(): void
    {
        $buffer = new StreamBuffer(1024);

        $this->assertEquals(1024, $buffer->getMaxSize());
    }

    public function testAppend(): void
    {
        $buffer = new StreamBuffer();

        $result = $buffer->append('hello');

        $this->assertSame($buffer, $result);
        $this->assertEquals('hello', $buffer->peek());
        $this->assertEquals(5, $buffer->size());
    }

    public function testAppendMultiple(): void
    {
        $buffer = new StreamBuffer();

        $buffer->append('hello');
        $buffer->append(' ');
        $buffer->append('world');

        $this->assertEquals('hello world', $buffer->peek());
    }

    public function testAppendThrowsOnOverflow(): void
    {
        $buffer = new StreamBuffer(10);
        $buffer->append('12345');

        $this->expectException(OverflowException::class);
        $this->expectExceptionMessage('Buffer overflow');

        $buffer->append('678901'); // Would exceed 10 bytes
    }

    public function testGetCompleteLines(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("line1\nline2\nline3");

        $lines = $buffer->getCompleteLines();

        $this->assertEquals(['line1', 'line2'], $lines);
        $this->assertEquals('line3', $buffer->peek());
    }

    public function testGetCompleteLinesWithTrailingNewline(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("line1\nline2\n");

        $lines = $buffer->getCompleteLines();

        $this->assertEquals(['line1', 'line2'], $lines);
        $this->assertEquals('', $buffer->peek());
    }

    public function testGetCompleteLinesEmpty(): void
    {
        $buffer = new StreamBuffer();

        $lines = $buffer->getCompleteLines();

        $this->assertEquals([], $lines);
    }

    public function testGetCompleteLinesWindowsLineEndings(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("line1\r\nline2\r\n");

        $lines = $buffer->getCompleteLines();

        $this->assertEquals(['line1', 'line2'], $lines);
    }

    public function testGetCompleteLinesCarriageReturn(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("line1\rline2\r");

        $lines = $buffer->getCompleteLines();

        $this->assertEquals(['line1', 'line2'], $lines);
    }

    public function testLines(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("a\nb\nc\n");

        $lines = [];
        foreach ($buffer->lines() as $line) {
            $lines[] = $line;
        }

        $this->assertEquals(['a', 'b', 'c'], $lines);
    }

    public function testFlush(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('content');

        $flushed = $buffer->flush();

        $this->assertEquals('content', $flushed);
        $this->assertTrue($buffer->isEmpty());
    }

    public function testPeek(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('test');

        $peeked = $buffer->peek();

        $this->assertEquals('test', $peeked);
        $this->assertEquals('test', $buffer->peek()); // Still there
        $this->assertFalse($buffer->isEmpty());
    }

    public function testClear(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('content');

        $result = $buffer->clear();

        $this->assertSame($buffer, $result);
        $this->assertTrue($buffer->isEmpty());
    }

    public function testSize(): void
    {
        $buffer = new StreamBuffer();

        $this->assertEquals(0, $buffer->size());

        $buffer->append('hello');
        $this->assertEquals(5, $buffer->size());

        $buffer->append(' world');
        $this->assertEquals(11, $buffer->size());
    }

    public function testIsEmpty(): void
    {
        $buffer = new StreamBuffer();

        $this->assertTrue($buffer->isEmpty());

        $buffer->append('a');
        $this->assertFalse($buffer->isEmpty());

        $buffer->clear();
        $this->assertTrue($buffer->isEmpty());
    }

    public function testHasData(): void
    {
        $buffer = new StreamBuffer();

        $this->assertFalse($buffer->hasData());

        $buffer->append('a');
        $this->assertTrue($buffer->hasData());
    }

    public function testSetMaxSize(): void
    {
        $buffer = new StreamBuffer(100);

        $result = $buffer->setMaxSize(200);

        $this->assertSame($buffer, $result);
        $this->assertEquals(200, $buffer->getMaxSize());
    }

    public function testHasCompleteLine(): void
    {
        $buffer = new StreamBuffer();

        $buffer->append('no newline');
        $this->assertFalse($buffer->hasCompleteLine());

        $buffer->append("\n");
        $this->assertTrue($buffer->hasCompleteLine());
    }

    public function testGetLine(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("first\nsecond\nthird");

        $line1 = $buffer->getLine();
        $this->assertEquals('first', $line1);

        $line2 = $buffer->getLine();
        $this->assertEquals('second', $line2);

        $line3 = $buffer->getLine();
        $this->assertNull($line3); // No complete line left
    }

    public function testGetLineNoCompleteLine(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('incomplete');

        $line = $buffer->getLine();

        $this->assertNull($line);
        $this->assertEquals('incomplete', $buffer->peek());
    }

    public function testPrepend(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('world');

        $result = $buffer->prepend('hello ');

        $this->assertSame($buffer, $result);
        $this->assertEquals('hello world', $buffer->peek());
    }

    public function testPrependThrowsOnOverflow(): void
    {
        $buffer = new StreamBuffer(10);
        $buffer->append('12345');

        $this->expectException(OverflowException::class);

        $buffer->prepend('678901');
    }

    public function testRead(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('hello world');

        $read = $buffer->read(5);

        $this->assertEquals('hello', $read);
        $this->assertEquals(' world', $buffer->peek());
    }

    public function testReadZeroOrNegative(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('test');

        $this->assertEquals('', $buffer->read(0));
        $this->assertEquals('', $buffer->read(-1));
        $this->assertEquals('test', $buffer->peek());
    }

    public function testStartsWith(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('hello world');

        $this->assertTrue($buffer->startsWith('hello'));
        $this->assertTrue($buffer->startsWith(''));
        $this->assertFalse($buffer->startsWith('world'));
    }

    public function testEndsWith(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('hello world');

        $this->assertTrue($buffer->endsWith('world'));
        $this->assertTrue($buffer->endsWith(''));
        $this->assertFalse($buffer->endsWith('hello'));
    }

    public function testContains(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('hello world');

        $this->assertTrue($buffer->contains('lo wo'));
        $this->assertTrue($buffer->contains('hello'));
        $this->assertFalse($buffer->contains('foo'));
    }

    public function testFromString(): void
    {
        $buffer = StreamBuffer::fromString('initial data');

        $this->assertEquals('initial data', $buffer->peek());
    }

    public function testFromStringWithMaxSize(): void
    {
        $buffer = StreamBuffer::fromString('data', 100);

        $this->assertEquals(100, $buffer->getMaxSize());
    }

    public function testRemainingCapacity(): void
    {
        $buffer = new StreamBuffer(100);

        $this->assertEquals(100, $buffer->remainingCapacity());

        $buffer->append('12345');
        $this->assertEquals(95, $buffer->remainingCapacity());
    }

    public function testIsFull(): void
    {
        $buffer = new StreamBuffer(5);

        $this->assertFalse($buffer->isFull());

        $buffer->append('12345');
        $this->assertTrue($buffer->isFull());
    }

    public function testSplitAt(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('hello world');

        [$before, $after] = $buffer->splitAt(5);

        $this->assertEquals('hello', $before);
        $this->assertEquals(' world', $after);
        // Buffer unchanged
        $this->assertEquals('hello world', $buffer->peek());
    }

    public function testToString(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append('test content');

        $this->assertEquals('test content', (string) $buffer);
    }

    public function testEmptyBufferToString(): void
    {
        $buffer = new StreamBuffer();

        $this->assertEquals('', (string) $buffer);
    }

    public function testComplexScenario(): void
    {
        $buffer = new StreamBuffer();

        // Simulate receiving data in chunks
        $buffer->append("data: {\"content\":\"hel");
        $this->assertFalse($buffer->hasCompleteLine());

        $buffer->append("lo\"}\n");
        $this->assertTrue($buffer->hasCompleteLine());

        $line = $buffer->getLine();
        $this->assertEquals('data: {"content":"hello"}', $line);

        $buffer->append("data: {\"content\":\"world\"}\n");
        $buffer->append("\n");

        $lines = $buffer->getCompleteLines();
        $this->assertEquals(['data: {"content":"world"}', ''], $lines);
    }

    public function testMultipleGetCompleteLinesCall(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("line1\nline2\n");

        $lines1 = $buffer->getCompleteLines();
        $this->assertEquals(['line1', 'line2'], $lines1);

        $lines2 = $buffer->getCompleteLines();
        $this->assertEquals([], $lines2);
    }

    public function testBufferWithOnlyNewlines(): void
    {
        $buffer = new StreamBuffer();
        $buffer->append("\n\n\n");

        $lines = $buffer->getCompleteLines();

        $this->assertEquals(['', '', ''], $lines);
    }
}
