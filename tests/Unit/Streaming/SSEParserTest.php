<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming;

use AgentPHP\Streaming\SSEParser;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SSEParser.
 *
 * @covers \AgentPHP\Streaming\SSEParser
 */
class SSEParserTest extends TestCase
{
    private SSEParser $parser;

    protected function setUp(): void
    {
        $this->parser = new SSEParser();
    }

    public function testClassExists(): void
    {
        $this->assertTrue(class_exists(SSEParser::class));
    }

    public function testParseLineWithData(): void
    {
        $events = $this->parser->parseLine('data: hello world');
        $this->assertEmpty($events); // No event until empty line

        $events = $this->parser->parseLine('');
        $this->assertCount(1, $events);
        $this->assertEquals('message', $events[0]['event']);
        $this->assertEquals('hello world', $events[0]['data']);
    }

    public function testParseLineWithDataAndLeadingSpace(): void
    {
        $this->parser->parseLine('data:  hello');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals(' hello', $events[0]['data']);
    }

    public function testParseLineWithEventType(): void
    {
        $this->parser->parseLine('event: custom');
        $this->parser->parseLine('data: payload');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals('custom', $events[0]['event']);
        $this->assertEquals('payload', $events[0]['data']);
    }

    public function testParseLineWithId(): void
    {
        $this->parser->parseLine('id: 123');
        $this->parser->parseLine('data: test');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals('123', $events[0]['id']);
    }

    public function testParseLineWithRetry(): void
    {
        $this->parser->parseLine('retry: 5000');
        $this->parser->parseLine('data: test');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals(5000, $events[0]['retry']);
    }

    public function testParseLineIgnoresInvalidRetry(): void
    {
        $this->parser->parseLine('retry: not-a-number');
        $this->parser->parseLine('data: test');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertArrayNotHasKey('retry', $events[0]);
    }

    public function testParseLineIgnoresComments(): void
    {
        $events = $this->parser->parseLine(': this is a comment');
        $this->assertEmpty($events);

        $this->parser->parseLine('data: actual data');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals('actual data', $events[0]['data']);
    }

    public function testParseLineMultilineData(): void
    {
        $this->parser->parseLine('data: line 1');
        $this->parser->parseLine('data: line 2');
        $this->parser->parseLine('data: line 3');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertEquals("line 1\nline 2\nline 3", $events[0]['data']);
    }

    public function testParseLineEmptyDataField(): void
    {
        // data: with empty value followed by data: value
        // First data: sets buffer to ""
        // Second data: actual - since buffer is empty string, just appends "actual"
        $this->parser->parseLine('data:');
        $this->parser->parseLine('data: actual');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        // Empty string is treated as having content for newline purposes only when non-empty
        // So the result is just "actual" because empty string doesn't trigger newline prefix
        $this->assertEquals('actual', $events[0]['data']);
    }

    public function testParseLineFieldWithoutColon(): void
    {
        // A field without colon sets data to empty value
        // We need at least some data for an event to dispatch
        $this->parser->parseLine('data'); // No colon, treated as field with empty value
        $this->parser->parseLine('data: content');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        // Empty string doesn't trigger newline prefix, so result is just "content"
        $this->assertEquals('content', $events[0]['data']);
    }

    public function testParseLineUnknownFieldIgnored(): void
    {
        $this->parser->parseLine('unknown: value');
        $this->parser->parseLine('data: test');
        $events = $this->parser->parseLine('');

        $this->assertCount(1, $events);
        $this->assertArrayNotHasKey('unknown', $events[0]);
    }

    public function testParseMethod(): void
    {
        $data = "data: hello\n\ndata: world\n\n";
        $events = $this->parser->parse($data);

        $this->assertCount(2, $events);
        $this->assertEquals('hello', $events[0]['data']);
        $this->assertEquals('world', $events[1]['data']);
    }

    public function testParseStreamMethod(): void
    {
        $stream = "event: start\ndata: begin\n\ndata: content\n\nevent: end\ndata: finish\n\n";
        $events = $this->parser->parseStream($stream);

        $this->assertCount(3, $events);
        $this->assertEquals('start', $events[0]['event']);
        $this->assertEquals('begin', $events[0]['data']);
        $this->assertEquals('message', $events[1]['event']);
        $this->assertEquals('content', $events[1]['data']);
        $this->assertEquals('end', $events[2]['event']);
        $this->assertEquals('finish', $events[2]['data']);
    }

    public function testParseStreamResetsState(): void
    {
        // First parse with incomplete data
        $this->parser->parseLine('data: incomplete');
        // Parse stream should reset and work fresh
        $events = $this->parser->parseStream("data: fresh\n\n");

        $this->assertCount(1, $events);
        $this->assertEquals('fresh', $events[0]['data']);
    }

    public function testReset(): void
    {
        $this->parser->parseLine('data: partial');
        $this->parser->reset();
        $events = $this->parser->parseLine('');

        $this->assertEmpty($events);
    }

    public function testParseEventJson(): void
    {
        $event = ['data' => '{"key": "value"}'];
        $json = SSEParser::parseEventJson($event);

        $this->assertIsArray($json);
        $this->assertEquals('value', $json['key']);
    }

    public function testParseEventJsonWithDone(): void
    {
        $event = ['data' => '[DONE]'];
        $json = SSEParser::parseEventJson($event);

        $this->assertNull($json);
    }

    public function testParseEventJsonWithEmptyData(): void
    {
        $event = ['data' => ''];
        $json = SSEParser::parseEventJson($event);

        $this->assertNull($json);
    }

    public function testParseEventJsonWithInvalidJson(): void
    {
        $event = ['data' => '{invalid}'];
        $json = SSEParser::parseEventJson($event);

        $this->assertNull($json);
    }

    public function testExtractData(): void
    {
        $data = SSEParser::extractData('data: hello world');
        $this->assertEquals('hello world', $data);

        $data = SSEParser::extractData('data:hello');
        $this->assertEquals('hello', $data);

        $data = SSEParser::extractData('event: message');
        $this->assertNull($data);
    }

    public function testExtractEventType(): void
    {
        $type = SSEParser::extractEventType('event: custom');
        $this->assertEquals('custom', $type);

        $type = SSEParser::extractEventType('event:custom');
        $this->assertEquals('custom', $type);

        $type = SSEParser::extractEventType('data: test');
        $this->assertNull($type);
    }

    public function testIsEndOfStream(): void
    {
        $this->assertTrue(SSEParser::isEndOfStream('data: [DONE]'));
        $this->assertTrue(SSEParser::isEndOfStream('data: done'));
        $this->assertFalse(SSEParser::isEndOfStream('data: content'));
        $this->assertFalse(SSEParser::isEndOfStream('event: done'));
    }

    public function testGetLastEventId(): void
    {
        $this->parser->parseLine('id: event-1');
        $this->parser->parseLine('data: test');
        $this->parser->parseLine('');

        $this->assertEquals('event-1', $this->parser->getLastEventId());
    }

    public function testIdPersistsAcrossEvents(): void
    {
        $this->parser->parseLine('id: persistent');
        $this->parser->parseLine('data: first');
        $events1 = $this->parser->parseLine('');

        $this->parser->parseLine('data: second');
        $events2 = $this->parser->parseLine('');

        $this->assertEquals('persistent', $this->parser->getLastEventId());
    }

    public function testEmptyIdResetsIt(): void
    {
        $this->parser->parseLine('id: some-id');
        $this->parser->parseLine('data: test');
        $this->parser->parseLine('');

        $this->parser->parseLine('id:'); // Empty ID
        $this->parser->parseLine('data: test2');
        $this->parser->parseLine('');

        $this->assertNull($this->parser->getLastEventId());
    }

    public function testGetRetryInterval(): void
    {
        $this->parser->parseLine('retry: 3000');
        $this->parser->parseLine('data: test');
        $this->parser->parseLine('');

        $this->assertEquals(3000, $this->parser->getRetryInterval());
    }

    public function testRetryPersistsAcrossEvents(): void
    {
        $this->parser->parseLine('retry: 5000');
        $this->parser->parseLine('data: first');
        $this->parser->parseLine('');

        $this->parser->parseLine('data: second');
        $this->parser->parseLine('');

        $this->assertEquals(5000, $this->parser->getRetryInterval());
    }

    public function testHasPendingData(): void
    {
        $this->assertFalse($this->parser->hasPendingData());

        $this->parser->parseLine('data: incomplete');

        $this->assertTrue($this->parser->hasPendingData());
    }

    public function testAppendToBuffer(): void
    {
        $this->parser->appendToBuffer('partial');
        $this->assertTrue($this->parser->hasPendingData());
    }

    public function testFlushBuffer(): void
    {
        $this->parser->appendToBuffer('buffered');
        $flushed = $this->parser->flushBuffer();

        $this->assertEquals('buffered', $flushed);
        $this->assertFalse($this->parser->hasPendingData());
    }

    public function testHandlesWindowsLineEndings(): void
    {
        $data = "data: line1\r\n\r\ndata: line2\r\n\r\n";
        $events = $this->parser->parseStream($data);

        $this->assertCount(2, $events);
    }

    public function testHandlesMixedLineEndings(): void
    {
        $data = "data: line1\n\ndata: line2\r\n\r\ndata: line3\r\r";
        $events = $this->parser->parseStream($data);

        $this->assertCount(3, $events);
    }

    public function testNoEventDispatchedWithoutData(): void
    {
        $this->parser->parseLine('event: custom');
        $events = $this->parser->parseLine(''); // Empty line without data

        $this->assertEmpty($events);
    }

    public function testEventTypeResetsAfterDispatch(): void
    {
        $this->parser->parseLine('event: custom');
        $this->parser->parseLine('data: first');
        $events1 = $this->parser->parseLine('');

        $this->parser->parseLine('data: second');
        $events2 = $this->parser->parseLine('');

        $this->assertEquals('custom', $events1[0]['event']);
        $this->assertEquals('message', $events2[0]['event']); // Default after reset
    }

    public function testColonInDataValue(): void
    {
        $this->parser->parseLine('data: time: 12:30:45');
        $events = $this->parser->parseLine('');

        $this->assertEquals('time: 12:30:45', $events[0]['data']);
    }

    public function testJsonData(): void
    {
        $this->parser->parseLine('data: {"key": "value", "number": 42}');
        $events = $this->parser->parseLine('');

        $json = json_decode($events[0]['data'], true);
        $this->assertEquals('value', $json['key']);
        $this->assertEquals(42, $json['number']);
    }

    public function testComplexOpenAIStream(): void
    {
        $stream = "data: {\"id\":\"chatcmpl-123\",\"choices\":[{\"delta\":{\"role\":\"assistant\"}}]}\n\n"
                . "data: {\"id\":\"chatcmpl-123\",\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n"
                . "data: {\"id\":\"chatcmpl-123\",\"choices\":[{\"delta\":{\"content\":\" world\"}}]}\n\n"
                . "data: [DONE]\n\n";

        $events = $this->parser->parseStream($stream);

        $this->assertCount(4, $events);
        $this->assertStringContainsString('assistant', $events[0]['data']);
        $this->assertStringContainsString('Hello', $events[1]['data']);
        $this->assertStringContainsString('world', $events[2]['data']);
        $this->assertEquals('[DONE]', $events[3]['data']);
    }

    public function testComplexAnthropicStream(): void
    {
        $stream = "event: message_start\ndata: {\"type\":\"message_start\"}\n\n"
                . "event: content_block_delta\ndata: {\"type\":\"content_block_delta\",\"delta\":{\"text\":\"Hi\"}}\n\n"
                . "event: message_stop\ndata: {\"type\":\"message_stop\"}\n\n";

        $events = $this->parser->parseStream($stream);

        $this->assertCount(3, $events);
        $this->assertEquals('message_start', $events[0]['event']);
        $this->assertEquals('content_block_delta', $events[1]['event']);
        $this->assertEquals('message_stop', $events[2]['event']);
    }
}
