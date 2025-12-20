<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Response;

use AgentPHP\Core\Response;
use AgentPHP\Formatting\Response\OpenAIResponseParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Response\OpenAIResponseParser
 * @covers \AgentPHP\Formatting\Response\AbstractResponseParser
 */
class OpenAIResponseParserTest extends TestCase
{
    private OpenAIResponseParser $parser;

    protected function setUp(): void
    {
        $this->parser = new OpenAIResponseParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('openai', $this->parser->getProviderName());
    }

    public function testParseResponse(): void
    {
        $data = [
            'id' => 'chatcmpl-123',
            'model' => 'gpt-4',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello, world!',
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
            ],
        ];

        $result = $this->parser->parseResponse($data);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame('Hello, world!', $result->getContent());
        $this->assertSame('gpt-4', $result->getModel());
        $this->assertSame(Response::FINISH_STOP, $result->getFinishReason());
    }

    public function testParseResponseWithToolCalls(): void
    {
        $data = [
            'id' => 'chatcmpl-456',
            'model' => 'gpt-4',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_abc',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'get_weather',
                                    'arguments' => '{"location":"NYC"}',
                                ],
                            ],
                        ],
                    ],
                    'finish_reason' => 'tool_calls',
                ],
            ],
        ];

        $result = $this->parser->parseResponse($data);

        $this->assertTrue($result->hasToolCalls());
        $this->assertCount(1, $result->getToolCalls());
        $this->assertSame('get_weather', $result->getToolCalls()[0]->getName());
        $this->assertSame(Response::FINISH_TOOL_CALLS, $result->getFinishReason());
    }

    public function testParseMessage(): void
    {
        $data = [
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Test message',
                    ],
                ],
            ],
        ];

        $result = $this->parser->parseMessage($data);

        $this->assertSame('Test message', $result->getContent());
        $this->assertSame('assistant', $result->getRole());
    }

    public function testParseUsage(): void
    {
        $data = [
            'usage' => [
                'prompt_tokens' => 100,
                'completion_tokens' => 50,
                'prompt_tokens_details' => [
                    'cached_tokens' => 25,
                ],
            ],
        ];

        $result = $this->parser->parseUsage($data);

        $this->assertNotNull($result);
        $this->assertSame(100, $result->getPromptTokens());
        $this->assertSame(50, $result->getCompletionTokens());
        $this->assertSame(25, $result->getCachedTokens());
    }

    public function testParseUsageWithoutData(): void
    {
        $result = $this->parser->parseUsage([]);

        $this->assertNull($result);
    }

    public function testParseMetadata(): void
    {
        $data = [
            'id' => 'chatcmpl-123',
            'created' => 1234567890,
            'system_fingerprint' => 'fp_abc123',
        ];

        $result = $this->parser->parseMetadata($data);

        $this->assertSame('chatcmpl-123', $result->get('id'));
        $this->assertSame(1234567890, $result->get('created'));
        $this->assertSame('fp_abc123', $result->get('system_fingerprint'));
    }

    public function testMapFinishReason(): void
    {
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('stop'));
        $this->assertSame(Response::FINISH_TOOL_CALLS, $this->parser->mapFinishReason('tool_calls'));
        $this->assertSame(Response::FINISH_TOOL_CALLS, $this->parser->mapFinishReason('function_call'));
        $this->assertSame(Response::FINISH_LENGTH, $this->parser->mapFinishReason('length'));
        $this->assertSame(Response::FINISH_CONTENT_FILTER, $this->parser->mapFinishReason('content_filter'));
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('unknown'));
    }

    public function testParseError(): void
    {
        $data = [
            'error' => [
                'message' => 'Invalid API key',
                'code' => 'invalid_api_key',
                'type' => 'authentication_error',
            ],
        ];

        $result = $this->parser->parseError($data);

        $this->assertSame('Invalid API key', $result['message']);
        $this->assertSame('invalid_api_key', $result['code']);
        $this->assertArrayHasKey('details', $result);
    }
}
