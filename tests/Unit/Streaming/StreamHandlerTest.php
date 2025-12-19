<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Streaming;

use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\StreamResponse;
use AgentPHP\Streaming\SSEParser;
use AgentPHP\Streaming\StreamBuffer;
use AgentPHP\Streaming\StreamHandler;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StreamHandler.
 *
 * @covers \AgentPHP\Streaming\StreamHandler
 */
class StreamHandlerTest extends TestCase
{
    public function testClassExists(): void
    {
        $this->assertTrue(class_exists(StreamHandler::class));
    }

    public function testProviderConstants(): void
    {
        $this->assertEquals('openai', StreamHandler::PROVIDER_OPENAI);
        $this->assertEquals('anthropic', StreamHandler::PROVIDER_ANTHROPIC);
        $this->assertEquals('google', StreamHandler::PROVIDER_GOOGLE);
    }

    public function testConstructorDefaults(): void
    {
        $handler = new StreamHandler();

        $this->assertEquals(StreamHandler::PROVIDER_OPENAI, $handler->getProvider());
        $this->assertInstanceOf(SSEParser::class, $handler->getSSEParser());
        $this->assertInstanceOf(StreamBuffer::class, $handler->getBuffer());
    }

    public function testConstructorWithProvider(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);

        $this->assertEquals(StreamHandler::PROVIDER_ANTHROPIC, $handler->getProvider());
    }

    public function testConstructorWithDependencies(): void
    {
        $parser = new SSEParser();
        $buffer = new StreamBuffer();

        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE, $parser, $buffer);

        $this->assertSame($parser, $handler->getSSEParser());
        $this->assertSame($buffer, $handler->getBuffer());
    }

    public function testForProvider(): void
    {
        $handler = StreamHandler::forProvider(StreamHandler::PROVIDER_ANTHROPIC);

        $this->assertInstanceOf(StreamHandler::class, $handler);
        $this->assertEquals(StreamHandler::PROVIDER_ANTHROPIC, $handler->getProvider());
    }

    public function testSetProvider(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);

        $result = $handler->setProvider(StreamHandler::PROVIDER_GOOGLE);

        $this->assertSame($handler, $result);
        $this->assertEquals(StreamHandler::PROVIDER_GOOGLE, $handler->getProvider());
    }

    public function testOnChunk(): void
    {
        $handler = new StreamHandler();

        $result = $handler->onChunk(function () {});

        $this->assertSame($handler, $result);
    }

    public function testOnComplete(): void
    {
        $handler = new StreamHandler();

        $result = $handler->onComplete(function () {});

        $this->assertSame($handler, $result);
    }

    public function testOnError(): void
    {
        $handler = new StreamHandler();

        $result = $handler->onError(function () {});

        $this->assertSame($handler, $result);
    }

    public function testHandleStringReturnsStreamResponse(): void
    {
        $handler = new StreamHandler();
        $data = "data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n";

        $response = $handler->handleString($data);

        $this->assertInstanceOf(StreamResponse::class, $response);
    }

    public function testHandleLinesReturnsStreamResponse(): void
    {
        $handler = new StreamHandler();
        $lines = [
            'data: {"choices":[{"delta":{"content":"Hello"}}]}',
            '',
        ];

        $response = $handler->handleLines($lines);

        $this->assertInstanceOf(StreamResponse::class, $response);
    }

    public function testParseOpenAIContentChunk(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Hello\"}}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $contentChunks = array_filter($chunks, fn($c) => $c->hasContent());
        $this->assertNotEmpty($contentChunks);

        $firstContent = reset($contentChunks);
        $this->assertEquals('Hello', $firstContent->getContent());
    }

    public function testParseOpenAIDoneSignal(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: [DONE]\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $doneChunk = end($chunks);
        $this->assertTrue($doneChunk->isDone());
    }

    public function testParseOpenAIFinishReason(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {\"choices\":[{\"index\":0,\"delta\":{\"content\":\"\"},\"finish_reason\":\"stop\"}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $lastChunk = end($chunks);
        $this->assertEquals('stop', $lastChunk->getFinishReason());
    }

    public function testParseOpenAIToolCallDelta(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {\"choices\":[{\"index\":0,\"delta\":{\"tool_calls\":[{\"index\":0,\"id\":\"call_123\",\"function\":{\"name\":\"search\",\"arguments\":\"\"}}]}}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $toolChunks = array_filter($chunks, fn($c) => $c->isToolCallDelta());
        $this->assertNotEmpty($toolChunks);
    }

    public function testParseOpenAIError(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {\"error\":{\"message\":\"Rate limit exceeded\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $errorChunk = reset($chunks);
        $this->assertTrue($errorChunk->isError());
        $this->assertStringContainsString('Rate limit', $errorChunk->getContent());
    }

    public function testParseAnthropicMessageStart(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: message_start\ndata: {\"message\":{\"id\":\"msg_123\",\"model\":\"claude-3\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $startChunk = reset($chunks);
        $this->assertTrue($startChunk->isMessageStart());
        $this->assertEquals('claude-3', $startChunk->getModel());
    }

    public function testParseAnthropicContentBlockDelta(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: content_block_delta\ndata: {\"index\":0,\"delta\":{\"type\":\"text_delta\",\"text\":\"Hello\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $contentChunk = reset($chunks);
        $this->assertEquals('Hello', $contentChunk->getContent());
    }

    public function testParseAnthropicToolUse(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: content_block_start\ndata: {\"index\":0,\"content_block\":{\"type\":\"tool_use\",\"id\":\"toolu_123\",\"name\":\"search\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $toolChunk = reset($chunks);
        $this->assertTrue($toolChunk->isToolCallDelta());
    }

    public function testParseAnthropicInputJsonDelta(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: content_block_delta\ndata: {\"index\":0,\"delta\":{\"type\":\"input_json_delta\",\"partial_json\":\"{\\\"query\\\":\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $toolChunk = reset($chunks);
        $this->assertTrue($toolChunk->isToolCallDelta());
    }

    public function testParseAnthropicMessageDelta(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: message_delta\ndata: {\"delta\":{\"stop_reason\":\"end_turn\"},\"usage\":{\"input_tokens\":10,\"output_tokens\":20}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $deltaChunk = reset($chunks);
        $this->assertTrue($deltaChunk->isMessageStop());
        $this->assertEquals('end_turn', $deltaChunk->getFinishReason());
    }

    public function testParseAnthropicMessageStop(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: message_stop\ndata: {}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $stopChunk = reset($chunks);
        $this->assertTrue($stopChunk->isDone());
    }

    public function testParseAnthropicPingIgnored(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_ANTHROPIC);
        $data = "event: ping\ndata: {}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertEmpty($chunks);
    }

    public function testParseGoogleContent(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"text\":\"Hello\"}]}}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $contentChunk = reset($chunks);
        $this->assertEquals('Hello', $contentChunk->getContent());
    }

    public function testParseGoogleFinishReason(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"text\":\"\"}]},\"finishReason\":\"STOP\"}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $stopChunk = reset($chunks);
        $this->assertEquals(Response::FINISH_STOP, $stopChunk->getFinishReason());
    }

    public function testParseGoogleFunctionCall(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"functionCall\":{\"name\":\"search\",\"args\":{\"query\":\"test\"}}}]}}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $toolChunk = reset($chunks);
        $this->assertTrue($toolChunk->isToolCallDelta());
    }

    public function testParseGoogleUsageMetadata(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"text\":\"Done\"}]},\"finishReason\":\"STOP\"}],\"usageMetadata\":{\"promptTokenCount\":10,\"candidatesTokenCount\":5}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $chunk = reset($chunks);
        $this->assertNotNull($chunk->getUsage());
        $this->assertEquals(10, $chunk->getUsage()->getPromptTokens());
    }

    public function testParseGoogleError(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"error\":{\"message\":\"API error\"}}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $errorChunk = reset($chunks);
        $this->assertTrue($errorChunk->isError());
    }

    public function testParseGoogleMaxTokensFinishReason(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"text\":\"\"}]},\"finishReason\":\"MAX_TOKENS\"}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $stopChunk = reset($chunks);
        $this->assertEquals(Response::FINISH_LENGTH, $stopChunk->getFinishReason());
    }

    public function testParseGoogleSafetyFinishReason(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_GOOGLE);
        $data = "data: {\"candidates\":[{\"index\":0,\"content\":{\"parts\":[{\"text\":\"\"}]},\"finishReason\":\"SAFETY\"}]}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertNotEmpty($chunks);
        $stopChunk = reset($chunks);
        $this->assertEquals(Response::FINISH_CONTENT_FILTER, $stopChunk->getFinishReason());
    }

    public function testMultipleChunks(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n"
              . "data: {\"choices\":[{\"delta\":{\"content\":\" \"}}]}\n\n"
              . "data: {\"choices\":[{\"delta\":{\"content\":\"World\"}}]}\n\n"
              . "data: [DONE]\n\n";

        $response = $handler->handleString($data);
        $fullResponse = $response->getFullResponse();

        $this->assertEquals('Hello World', $fullResponse->getContent());
    }

    public function testEmptyDataIgnored(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: \n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertEmpty($chunks);
    }

    public function testInvalidJsonIgnored(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);
        $data = "data: {invalid json}\n\n";

        $response = $handler->handleString($data);
        $chunks = $response->collect();

        $this->assertEmpty($chunks);
    }

    public function testHandlerCallbacksArePropagated(): void
    {
        $handler = new StreamHandler(StreamHandler::PROVIDER_OPENAI);

        $chunkCount = 0;
        $handler->onChunk(function () use (&$chunkCount) {
            $chunkCount++;
        });

        $data = "data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n"
              . "data: {\"choices\":[{\"delta\":{\"content\":\" World\"}}]}\n\n"
              . "data: [DONE]\n\n";

        $response = $handler->handleString($data);

        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->assertGreaterThan(0, $chunkCount);
    }
}
