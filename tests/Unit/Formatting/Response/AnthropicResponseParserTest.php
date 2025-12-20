<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Formatting\Response;

use AgentPHP\Core\Response;
use AgentPHP\Formatting\Response\AnthropicResponseParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Formatting\Response\AnthropicResponseParser
 * @covers \AgentPHP\Formatting\Response\AbstractResponseParser
 */
class AnthropicResponseParserTest extends TestCase
{
    private AnthropicResponseParser $parser;

    protected function setUp(): void
    {
        $this->parser = new AnthropicResponseParser();
    }

    public function testGetProviderName(): void
    {
        $this->assertSame('anthropic', $this->parser->getProviderName());
    }

    public function testParseResponse(): void
    {
        $data = [
            'id' => 'msg_123',
            'type' => 'message',
            'model' => 'claude-3-sonnet-20240229',
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'Hello from Claude!',
                ],
            ],
            'stop_reason' => 'end_turn',
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
            ],
        ];

        $result = $this->parser->parseResponse($data);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame('Hello from Claude!', $result->getContent());
        $this->assertSame('claude-3-sonnet-20240229', $result->getModel());
        $this->assertSame(Response::FINISH_STOP, $result->getFinishReason());
    }

    public function testParseResponseWithToolCalls(): void
    {
        $data = [
            'id' => 'msg_456',
            'model' => 'claude-3-sonnet',
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'Let me check that for you.',
                ],
                [
                    'type' => 'tool_use',
                    'id' => 'toolu_abc',
                    'name' => 'get_weather',
                    'input' => ['location' => 'NYC'],
                ],
            ],
            'stop_reason' => 'tool_use',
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
            'content' => [
                ['type' => 'text', 'text' => 'First part. '],
                ['type' => 'text', 'text' => 'Second part.'],
            ],
        ];

        $result = $this->parser->parseMessage($data);

        $this->assertSame('First part. Second part.', $result->getContent());
    }

    public function testParseUsage(): void
    {
        $data = [
            'usage' => [
                'input_tokens' => 100,
                'output_tokens' => 50,
                'cache_read_input_tokens' => 25,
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
            'id' => 'msg_123',
            'type' => 'message',
        ];

        $result = $this->parser->parseMetadata($data);

        $this->assertSame('msg_123', $result->get('id'));
        $this->assertSame('message', $result->get('type'));
    }

    public function testMapFinishReason(): void
    {
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('end_turn'));
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('stop_sequence'));
        $this->assertSame(Response::FINISH_TOOL_CALLS, $this->parser->mapFinishReason('tool_use'));
        $this->assertSame(Response::FINISH_LENGTH, $this->parser->mapFinishReason('max_tokens'));
        $this->assertSame(Response::FINISH_STOP, $this->parser->mapFinishReason('unknown'));
    }
}
