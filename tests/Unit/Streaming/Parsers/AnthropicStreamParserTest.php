<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming\Parsers;

use AgentPHP\Core\StreamChunk;
use AgentPHP\Streaming\Parsers\AnthropicStreamParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Streaming\Parsers\AnthropicStreamParser
 * @covers \AgentPHP\Streaming\Parsers\AbstractStreamParser
 */
class AnthropicStreamParserTest extends TestCase
{
    private AnthropicStreamParser $parser;

    protected function setUp(): void
    {
        $this->parser = new AnthropicStreamParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('anthropic', $this->parser->getProviderName());
    }

    public function testGetDoneSignal(): void
    {
        $this->assertSame('message_stop', $this->parser->getDoneSignal());
    }

    public function testIsEndOfStream(): void
    {
        $this->assertTrue($this->parser->isEndOfStream(['event' => 'message_stop']));
        $this->assertFalse($this->parser->isEndOfStream(['event' => 'content_block_delta']));
    }

    public function testParseEventMessageStart(): void
    {
        $event = [
            'event' => 'message_start',
            'data' => json_encode([
                'message' => [
                    'id' => 'msg_123',
                    'model' => 'claude-3-sonnet',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_MESSAGE_START, $result->getType());
        $this->assertSame('claude-3-sonnet', $result->getModel());
    }

    public function testParseEventContentBlockStart(): void
    {
        $event = [
            'event' => 'content_block_start',
            'data' => json_encode([
                'index' => 0,
                'content_block' => [
                    'type' => 'text',
                    'text' => '',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_CONTENT_BLOCK_START, $result->getType());
    }

    public function testParseEventContentBlockDelta(): void
    {
        $event = [
            'event' => 'content_block_delta',
            'data' => json_encode([
                'index' => 0,
                'delta' => [
                    'type' => 'text_delta',
                    'text' => 'Hello, ',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_CONTENT, $result->getType());
        $this->assertSame('Hello, ', $result->getContent());
    }

    public function testParseEventToolUseBlockStart(): void
    {
        $event = [
            'event' => 'content_block_start',
            'data' => json_encode([
                'index' => 1,
                'content_block' => [
                    'type' => 'tool_use',
                    'id' => 'toolu_123',
                    'name' => 'get_weather',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }

    public function testParseEventInputJsonDelta(): void
    {
        $event = [
            'event' => 'content_block_delta',
            'data' => json_encode([
                'index' => 1,
                'delta' => [
                    'type' => 'input_json_delta',
                    'partial_json' => '{"location":"',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }

    public function testParseEventMessageDelta(): void
    {
        $event = [
            'event' => 'message_delta',
            'data' => json_encode([
                'delta' => [
                    'stop_reason' => 'end_turn',
                ],
                'usage' => [
                    'input_tokens' => 10,
                    'output_tokens' => 20,
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_MESSAGE_STOP, $result->getType());
        $this->assertNotNull($result->getUsage());
    }

    public function testParseEventMessageStop(): void
    {
        $event = [
            'event' => 'message_stop',
            'data' => json_encode([]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertTrue($result->isDone());
    }

    public function testParseEventPing(): void
    {
        $event = [
            'event' => 'ping',
            'data' => json_encode([]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertNull($result);
    }

    public function testParseEventError(): void
    {
        $event = [
            'event' => 'error',
            'data' => json_encode([
                'error' => [
                    'message' => 'Overloaded',
                    'type' => 'overloaded_error',
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertTrue($result->isError());
    }

    public function testParseToolCallDelta(): void
    {
        $data = [
            'id' => 'toolu_abc',
            'name' => 'search',
            'partial_json' => '{"query":"php"}',
        ];

        $result = $this->parser->parseToolCallDelta($data, 0);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }
}
