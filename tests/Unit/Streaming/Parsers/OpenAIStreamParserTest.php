<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming\Parsers;

use AgentPHP\Core\StreamChunk;
use AgentPHP\Streaming\Parsers\OpenAIStreamParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Streaming\Parsers\OpenAIStreamParser
 * @covers \AgentPHP\Streaming\Parsers\AbstractStreamParser
 */
class OpenAIStreamParserTest extends TestCase
{
    private OpenAIStreamParser $parser;

    protected function setUp(): void
    {
        $this->parser = new OpenAIStreamParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('openai', $this->parser->getProviderName());
    }

    public function testGetDoneSignal(): void
    {
        $this->assertSame('[DONE]', $this->parser->getDoneSignal());
    }

    public function testIsEndOfStream(): void
    {
        $this->assertTrue($this->parser->isEndOfStream(['data' => '[DONE]']));
        $this->assertFalse($this->parser->isEndOfStream(['data' => '{}']));
        $this->assertFalse($this->parser->isEndOfStream(['data' => '']));
    }

    public function testParseEventDone(): void
    {
        $event = ['data' => '[DONE]'];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertTrue($result->isDone());
    }

    public function testParseEventEmpty(): void
    {
        $this->assertNull($this->parser->parseEvent(['data' => '']));
        $this->assertNull($this->parser->parseEvent(['data' => null]));
    }

    public function testParseEventContent(): void
    {
        $event = [
            'data' => json_encode([
                'choices' => [
                    [
                        'delta' => ['content' => 'Hello'],
                        'index' => 0,
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame('Hello', $result->getContent());
        $this->assertSame(StreamChunk::TYPE_CONTENT, $result->getType());
    }

    public function testParseEventMessageStart(): void
    {
        $event = [
            'data' => json_encode([
                'model' => 'gpt-4',
                'choices' => [
                    [
                        'delta' => ['role' => 'assistant'],
                        'index' => 0,
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_MESSAGE_START, $result->getType());
    }

    public function testParseEventMessageStop(): void
    {
        $event = [
            'data' => json_encode([
                'model' => 'gpt-4',
                'choices' => [
                    [
                        'delta' => ['content' => ''],
                        'index' => 0,
                        'finish_reason' => 'stop',
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_MESSAGE_STOP, $result->getType());
    }

    public function testParseEventToolCall(): void
    {
        $event = [
            'data' => json_encode([
                'choices' => [
                    [
                        'delta' => [
                            'tool_calls' => [
                                [
                                    'index' => 0,
                                    'id' => 'call_123',
                                    'function' => [
                                        'name' => 'get_weather',
                                        'arguments' => '{"loc',
                                    ],
                                ],
                            ],
                        ],
                        'index' => 0,
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }

    public function testParseEventError(): void
    {
        $event = [
            'data' => json_encode([
                'error' => [
                    'message' => 'Rate limit exceeded',
                    'type' => 'rate_limit_error',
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
            'index' => 0,
            'id' => 'call_abc',
            'function' => [
                'name' => 'search',
                'arguments' => '{}',
            ],
        ];

        $result = $this->parser->parseToolCallDelta($data, 1);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }
}
