<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Contracts\StreamInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Response;
use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\StreamResponse;
use AgentPHP\Core\Usage;
use AgentPHP\Exceptions\ProviderException;
use AgentPHP\Tools\ToolCall;
use Generator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StreamResponse.
 *
 * @covers \AgentPHP\Core\StreamResponse
 */
class StreamResponseTest extends TestCase
{
    public function testClassExists(): void
    {
        $this->assertTrue(class_exists(StreamResponse::class));
    }

    public function testImplementsStreamInterface(): void
    {
        $response = StreamResponse::empty();
        $this->assertInstanceOf(StreamInterface::class, $response);
    }

    public function testFromGenerator(): void
    {
        $generator = (function () {
            yield StreamChunk::content('Hello');
            yield StreamChunk::content(' World');
        })();

        $response = StreamResponse::fromGenerator($generator);

        $this->assertInstanceOf(StreamResponse::class, $response);
    }

    public function testFromArray(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::content(' World'),
        ];

        $response = StreamResponse::fromArray($chunks);

        $this->assertInstanceOf(StreamResponse::class, $response);
    }

    public function testEmpty(): void
    {
        $response = StreamResponse::empty();

        $chunks = [];
        foreach ($response->getChunks() as $chunk) {
            $chunks[] = $chunk;
        }

        $this->assertEmpty($chunks);
    }

    public function testGetChunksYieldsAllChunks(): void
    {
        $expectedChunks = [
            StreamChunk::content('Hello'),
            StreamChunk::content(' '),
            StreamChunk::content('World'),
        ];

        $response = StreamResponse::fromArray($expectedChunks);

        $actualChunks = [];
        foreach ($response->getChunks() as $chunk) {
            $actualChunks[] = $chunk;
        }

        $this->assertCount(3, $actualChunks);
        $this->assertEquals('Hello', $actualChunks[0]->getContent());
        $this->assertEquals(' ', $actualChunks[1]->getContent());
        $this->assertEquals('World', $actualChunks[2]->getContent());
    }

    public function testGetChunksReturnsGenerator(): void
    {
        $response = StreamResponse::fromArray([StreamChunk::content('test')]);

        $this->assertInstanceOf(Generator::class, $response->getChunks());
    }

    public function testOnChunkCallback(): void
    {
        $chunks = [
            StreamChunk::content('A'),
            StreamChunk::content('B'),
            StreamChunk::content('C'),
        ];

        $response = StreamResponse::fromArray($chunks);

        $receivedChunks = [];
        $response->onChunk(function ($chunk) use (&$receivedChunks) {
            $receivedChunks[] = $chunk->getContent();
        });

        foreach ($response->getChunks() as $chunk) {
            // Consume chunks
        }

        $this->assertEquals(['A', 'B', 'C'], $receivedChunks);
    }

    public function testMultipleOnChunkCallbacks(): void
    {
        $chunks = [StreamChunk::content('test')];
        $response = StreamResponse::fromArray($chunks);

        $callback1Called = false;
        $callback2Called = false;

        $response
            ->onChunk(function () use (&$callback1Called) {
                $callback1Called = true;
            })
            ->onChunk(function () use (&$callback2Called) {
                $callback2Called = true;
            });

        foreach ($response->getChunks() as $chunk) {
            // Consume chunks
        }

        $this->assertTrue($callback1Called);
        $this->assertTrue($callback2Called);
    }

    public function testOnCompleteCallback(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::done('stop'),
        ];

        $response = StreamResponse::fromArray($chunks);

        $completedResponse = null;
        $response->onComplete(function ($resp) use (&$completedResponse) {
            $completedResponse = $resp;
        });

        foreach ($response->getChunks() as $chunk) {
            // Consume chunks
        }

        $this->assertInstanceOf(Response::class, $completedResponse);
    }

    public function testOnErrorCallback(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::error('Connection lost'),
        ];

        $response = StreamResponse::fromArray($chunks);

        $errorChunk = null;
        $response->onError(function ($chunk) use (&$errorChunk) {
            $errorChunk = $chunk;
        });

        foreach ($response->getChunks() as $chunk) {
            // Consume chunks
        }

        $this->assertNotNull($errorChunk);
        $this->assertTrue($errorChunk->isError());
    }

    public function testGetFullResponse(): void
    {
        $chunks = [
            StreamChunk::messageStart('gpt-4'),
            StreamChunk::content('Hello'),
            StreamChunk::content(' World'),
            StreamChunk::messageStop('stop', new Usage(10, 5)),
        ];

        $response = StreamResponse::fromArray($chunks);

        $fullResponse = $response->getFullResponse();

        $this->assertInstanceOf(Response::class, $fullResponse);
        $this->assertEquals('Hello World', $fullResponse->getContent());
        $this->assertEquals('gpt-4', $fullResponse->getModel());
        $this->assertNotNull($fullResponse->getUsage());
        $this->assertEquals(10, $fullResponse->getUsage()->getPromptTokens());
    }

    public function testGetFullResponseConsumesStream(): void
    {
        $chunks = [StreamChunk::content('test')];
        $response = StreamResponse::fromArray($chunks);

        $response->getFullResponse();

        $this->assertTrue($response->isConsumed());
    }

    public function testGetAccumulatedContent(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::content(' '),
            StreamChunk::content('World'),
        ];

        $response = StreamResponse::fromArray($chunks);

        // Must consume to accumulate
        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->assertEquals('Hello World', $response->getAccumulatedContent());
    }

    public function testGetAccumulatedToolCalls(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['q' => 'test']);
        $chunks = [
            StreamChunk::content('I will search for that'),
            StreamChunk::toolCall($toolCall),
        ];

        $response = StreamResponse::fromArray($chunks);

        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $toolCalls = $response->getAccumulatedToolCalls();
        $this->assertCount(1, $toolCalls);
        $this->assertEquals('call_123', $toolCalls[0]->getId());
    }

    public function testToolCallDeltasAreMerged(): void
    {
        $chunks = [
            StreamChunk::toolCallDelta(['index' => 0, 'id' => 'call_', 'function' => ['name' => 'sear']]),
            StreamChunk::toolCallDelta(['index' => 0, 'function' => ['name' => 'ch']]),
            StreamChunk::toolCallDelta(['index' => 0, 'function' => ['arguments' => '{"q":']]),
            StreamChunk::toolCallDelta(['index' => 0, 'function' => ['arguments' => '"test"}']]),
            StreamChunk::done('tool_calls'),
        ];

        $response = StreamResponse::fromArray($chunks);
        $fullResponse = $response->getFullResponse();

        $toolCalls = $fullResponse->getToolCalls();
        $this->assertCount(1, $toolCalls);
        $this->assertEquals('search', $toolCalls[0]->getName());
        $this->assertEquals(['q' => 'test'], $toolCalls[0]->getArguments());
    }

    public function testIsConsumed(): void
    {
        $response = StreamResponse::fromArray([StreamChunk::content('test')]);

        $this->assertFalse($response->isConsumed());

        foreach ($response->getChunks() as $chunk) {
            // Consume
        }

        $this->assertTrue($response->isConsumed());
    }

    public function testCannotConsumeStreamTwice(): void
    {
        $response = StreamResponse::fromArray([StreamChunk::content('test')]);

        // First consumption
        foreach ($response->getChunks() as $chunk) {
            // Consume
        }

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('already been consumed');

        // Second consumption should fail
        foreach ($response->getChunks() as $chunk) {
            // Should throw
        }
    }

    public function testGetModel(): void
    {
        $chunks = [
            StreamChunk::messageStart('claude-3-sonnet'),
            StreamChunk::content('Hello'),
        ];

        $response = StreamResponse::fromArray($chunks);

        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->assertEquals('claude-3-sonnet', $response->getModel());
    }

    public function testGetFinishReason(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::messageStop('length'),
        ];

        $response = StreamResponse::fromArray($chunks);

        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->assertEquals('length', $response->getFinishReason());
    }

    public function testGetUsage(): void
    {
        $usage = new Usage(100, 50);
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::messageStop('stop', $usage),
        ];

        $response = StreamResponse::fromArray($chunks);

        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->assertSame($usage, $response->getUsage());
    }

    public function testIteratorInterface(): void
    {
        $chunks = [
            StreamChunk::content('A'),
            StreamChunk::content('B'),
        ];

        $response = StreamResponse::fromArray($chunks);
        $response->rewind();

        $this->assertTrue($response->valid());
        $this->assertEquals(0, $response->key());
        $this->assertEquals('A', $response->current()->getContent());

        $response->next();

        $this->assertTrue($response->valid());
        $this->assertEquals(1, $response->key());
        $this->assertEquals('B', $response->current()->getContent());

        $response->next();

        $this->assertFalse($response->valid());
    }

    public function testCannotRewindConsumedStream(): void
    {
        $response = StreamResponse::fromArray([StreamChunk::content('test')]);

        // Consume via getChunks
        foreach ($response->getChunks() as $chunk) {
            // Process
        }

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Cannot rewind');

        $response->rewind();
    }

    public function testCollect(): void
    {
        $expectedChunks = [
            StreamChunk::content('A'),
            StreamChunk::content('B'),
        ];

        $response = StreamResponse::fromArray($expectedChunks);

        $collected = $response->collect();

        $this->assertCount(2, $collected);
        $this->assertEquals('A', $collected[0]->getContent());
        $this->assertEquals('B', $collected[1]->getContent());
    }

    public function testToString(): void
    {
        $chunks = [
            StreamChunk::content('Hello'),
            StreamChunk::content(' World'),
        ];

        $response = StreamResponse::fromArray($chunks);

        $this->assertEquals('Hello World', (string) $response);
    }

    public function testFullResponseWithToolCallsHasCorrectFinishReason(): void
    {
        $toolCall = new ToolCall('call_123', 'search', []);
        $chunks = [
            StreamChunk::content('Let me search'),
            StreamChunk::toolCall($toolCall),
            StreamChunk::done(),
        ];

        $response = StreamResponse::fromArray($chunks);
        $fullResponse = $response->getFullResponse();

        $this->assertEquals(Response::FINISH_TOOL_CALLS, $fullResponse->getFinishReason());
        $this->assertTrue($fullResponse->hasToolCalls());
    }

    public function testDoneChunkStopsIteration(): void
    {
        $generator = (function () {
            yield StreamChunk::content('Before');
            yield StreamChunk::done();
            yield StreamChunk::content('After'); // Should not be reached
        })();

        $response = new StreamResponse($generator);

        $chunks = [];
        foreach ($response->getChunks() as $chunk) {
            $chunks[] = $chunk;
        }

        $this->assertCount(2, $chunks);
        $this->assertEquals('Before', $chunks[0]->getContent());
        $this->assertTrue($chunks[1]->isDone());
    }

    public function testOnChunkReturnsStreamInterface(): void
    {
        $response = StreamResponse::empty();

        $result = $response->onChunk(function () {});

        $this->assertInstanceOf(StreamInterface::class, $result);
    }

    public function testOnCompleteReturnsSelf(): void
    {
        $response = StreamResponse::empty();

        $result = $response->onComplete(function () {});

        $this->assertSame($response, $result);
    }

    public function testOnErrorReturnsSelf(): void
    {
        $response = StreamResponse::empty();

        $result = $response->onError(function () {});

        $this->assertSame($response, $result);
    }

    public function testFullResponseHasCorrectMessage(): void
    {
        $chunks = [
            StreamChunk::content('Test message'),
        ];

        $response = StreamResponse::fromArray($chunks);
        $fullResponse = $response->getFullResponse();

        $message = $fullResponse->getMessage();
        $this->assertInstanceOf(Message::class, $message);
        $this->assertTrue($message->isAssistant());
        $this->assertEquals('Test message', $message->getContent());
    }
}
