<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Response;

use AgentPHP\Core\Response;
use AgentPHP\Formatting\Response\GoogleResponseParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Response\GoogleResponseParser
 * @covers \AgentPHP\Formatting\Response\AbstractResponseParser
 */
class GoogleResponseParserTest extends TestCase
{
    private GoogleResponseParser $parser;

    protected function setUp(): void
    {
        $this->parser = new GoogleResponseParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('google', $this->parser->getProviderName());
    }

    public function testParseResponse(): void
    {
        $data = [
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => [
                            ['text' => 'Hello from Gemini!'],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 10,
                'candidatesTokenCount' => 20,
            ],
        ];

        $result = $this->parser->parseResponse($data, 'gemini-pro');

        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame('Hello from Gemini!', $result->getContent());
        $this->assertSame('gemini-pro', $result->getModel());
        $this->assertSame(Response::FINISH_STOP, $result->getFinishReason());
    }

    public function testParseResponseWithToolCalls(): void
    {
        $data = [
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => [
                            [
                                'functionCall' => [
                                    'name' => 'get_weather',
                                    'args' => ['location' => 'NYC'],
                                ],
                            ],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
        ];

        $result = $this->parser->parseResponse($data);

        $this->assertTrue($result->hasToolCalls());
        $this->assertCount(1, $result->getToolCalls());
        $this->assertSame('get_weather', $result->getToolCalls()[0]->getName());
    }

    public function testParseMessage(): void
    {
        $data = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Part 1 '],
                            ['text' => 'Part 2'],
                        ],
                    ],
                ],
            ],
        ];

        $result = $this->parser->parseMessage($data);

        $this->assertSame('Part 1 Part 2', $result->getContent());
    }

    public function testParseUsage(): void
    {
        $data = [
            'usageMetadata' => [
                'promptTokenCount' => 100,
                'candidatesTokenCount' => 50,
                'cachedContentTokenCount' => 25,
            ],
        ];

        $result = $this->parser->parseUsage($data);

        $this->assertNotNull($result);
        $this->assertSame(100, $result->getPromptTokens());
        $this->assertSame(50, $result->getCompletionTokens());
        $this->assertSame(25, $result->getCachedTokens());
    }

    public function testParseMetadata(): void
    {
        $data = [
            'candidates' => [
                [
                    'safetyRatings' => [
                        ['category' => 'HARM_CATEGORY_HARASSMENT', 'probability' => 'NEGLIGIBLE'],
                    ],
                    'citationMetadata' => null,
                ],
            ],
        ];

        $result = $this->parser->parseMetadata($data);

        $this->assertNotNull($result->get('safety_ratings'));
    }

    public function testMapFinishReason(): void
    {
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('STOP'));
        $this->assertSame(Response::FINISH_TOOL_CALLS, $this->parser->mapFinishReason('TOOL_CALL'));
        $this->assertSame(Response::FINISH_TOOL_CALLS, $this->parser->mapFinishReason('FUNCTION_CALL'));
        $this->assertSame(Response::FINISH_LENGTH, $this->parser->mapFinishReason('MAX_TOKENS'));
        $this->assertSame(Response::FINISH_CONTENT_FILTER, $this->parser->mapFinishReason('SAFETY'));
        $this->assertSame(Response::FINISH_CONTENT_FILTER, $this->parser->mapFinishReason('RECITATION'));
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('OTHER'));
    }
}
