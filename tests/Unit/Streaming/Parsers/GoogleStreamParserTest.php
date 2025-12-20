<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming\Parsers;

use AgentPHP\Core\StreamChunk;
use AgentPHP\Streaming\Parsers\GoogleStreamParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Streaming\Parsers\GoogleStreamParser
 * @covers \AgentPHP\Streaming\Parsers\AbstractStreamParser
 */
class GoogleStreamParserTest extends TestCase
{
    private GoogleStreamParser $parser;

    protected function setUp(): void
    {
        $this->parser = new GoogleStreamParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('google', $this->parser->getProviderName());
    }

    public function testGetDoneSignal(): void
    {
        $this->assertSame('[DONE]', $this->parser->getDoneSignal());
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
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Hello from Gemini'],
                            ],
                        ],
                        'index' => 0,
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame('Hello from Gemini', $result->getContent());
    }

    public function testParseEventFunctionCall(): void
    {
        $event = [
            'data' => json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'functionCall' => [
                                        'name' => 'get_weather',
                                        'args' => ['location' => 'NYC'],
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

    public function testParseEventWithFinishReason(): void
    {
        $event = [
            'data' => json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Final response'],
                            ],
                        ],
                        'finishReason' => 'STOP',
                        'index' => 0,
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 20,
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_MESSAGE_STOP, $result->getType());
        $this->assertNotNull($result->getUsage());
    }

    public function testParseEventArrayFormat(): void
    {
        // Google sometimes sends responses as arrays
        $event = [
            'data' => json_encode([
                [
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => 'Array response'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame('Array response', $result->getContent());
    }

    public function testParseEventError(): void
    {
        $event = [
            'data' => json_encode([
                'error' => [
                    'message' => 'Quota exceeded',
                    'code' => 429,
                ],
            ]),
        ];

        $result = $this->parser->parseEvent($event);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertTrue($result->isError());
    }

    public function testIsEndOfStream(): void
    {
        // Google uses finishReason in the response, not a special done signal
        $eventWithFinish = [
            'data' => json_encode([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => ['parts' => []],
                    ],
                ],
            ]),
        ];

        $this->assertTrue($this->parser->isEndOfStream($eventWithFinish));

        $eventWithoutFinish = [
            'data' => json_encode([
                'candidates' => [
                    [
                        'content' => ['parts' => [['text' => 'streaming...']]],
                    ],
                ],
            ]),
        ];

        $this->assertFalse($this->parser->isEndOfStream($eventWithoutFinish));
    }

    public function testParseToolCallDelta(): void
    {
        $data = [
            'name' => 'search',
            'args' => ['query' => 'php'],
        ];

        $result = $this->parser->parseToolCallDelta($data, 0);

        $this->assertInstanceOf(StreamChunk::class, $result);
        $this->assertSame(StreamChunk::TYPE_TOOL_CALL_DELTA, $result->getType());
    }
}
