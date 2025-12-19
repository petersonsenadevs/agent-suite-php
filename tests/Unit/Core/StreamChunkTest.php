<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\StreamChunk;
use AgentPHP\Core\Usage;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StreamChunk.
 *
 * @covers \AgentPHP\Core\StreamChunk
 */
class StreamChunkTest extends TestCase
{
    public function testClassExists(): void
    {
        $this->assertTrue(class_exists(StreamChunk::class));
    }

    public function testTypeConstants(): void
    {
        $this->assertEquals('content', StreamChunk::TYPE_CONTENT);
        $this->assertEquals('tool_call', StreamChunk::TYPE_TOOL_CALL);
        $this->assertEquals('tool_call_delta', StreamChunk::TYPE_TOOL_CALL_DELTA);
        $this->assertEquals('message_start', StreamChunk::TYPE_MESSAGE_START);
        $this->assertEquals('message_stop', StreamChunk::TYPE_MESSAGE_STOP);
        $this->assertEquals('content_block_start', StreamChunk::TYPE_CONTENT_BLOCK_START);
        $this->assertEquals('content_block_stop', StreamChunk::TYPE_CONTENT_BLOCK_STOP);
        $this->assertEquals('error', StreamChunk::TYPE_ERROR);
        $this->assertEquals('done', StreamChunk::TYPE_DONE);
    }

    public function testConstructorWithDefaults(): void
    {
        $chunk = new StreamChunk();

        $this->assertEquals(StreamChunk::TYPE_CONTENT, $chunk->getType());
        $this->assertEquals('', $chunk->getContent());
        $this->assertNull($chunk->getIndex());
        $this->assertNull($chunk->getFinishReason());
        $this->assertNull($chunk->getToolCall());
        $this->assertEquals([], $chunk->getToolCallDelta());
        $this->assertNull($chunk->getModel());
        $this->assertNull($chunk->getUsage());
        $this->assertEquals([], $chunk->getMetadata());
    }

    public function testConstructorWithAllParameters(): void
    {
        $toolCall = new ToolCall('call_123', 'test_tool', ['arg' => 'value']);
        $usage = new Usage(10, 20);
        $metadata = ['key' => 'value'];
        $toolCallDelta = ['index' => 0, 'id' => 'call_456'];

        $chunk = new StreamChunk(
            StreamChunk::TYPE_TOOL_CALL,
            'content text',
            5,
            'stop',
            $toolCall,
            $toolCallDelta,
            'gpt-4',
            $usage,
            $metadata
        );

        $this->assertEquals(StreamChunk::TYPE_TOOL_CALL, $chunk->getType());
        $this->assertEquals('content text', $chunk->getContent());
        $this->assertEquals(5, $chunk->getIndex());
        $this->assertEquals('stop', $chunk->getFinishReason());
        $this->assertSame($toolCall, $chunk->getToolCall());
        $this->assertEquals($toolCallDelta, $chunk->getToolCallDelta());
        $this->assertEquals('gpt-4', $chunk->getModel());
        $this->assertSame($usage, $chunk->getUsage());
        $this->assertEquals($metadata, $chunk->getMetadata());
    }

    public function testContentFactoryMethod(): void
    {
        $chunk = StreamChunk::content('Hello', 0, ['meta' => 'data']);

        $this->assertEquals(StreamChunk::TYPE_CONTENT, $chunk->getType());
        $this->assertEquals('Hello', $chunk->getContent());
        $this->assertEquals(0, $chunk->getIndex());
        $this->assertEquals(['meta' => 'data'], $chunk->getMetadata());
    }

    public function testToolCallFactoryMethod(): void
    {
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);
        $chunk = StreamChunk::toolCall($toolCall, 1);

        $this->assertEquals(StreamChunk::TYPE_TOOL_CALL, $chunk->getType());
        $this->assertEquals('', $chunk->getContent());
        $this->assertEquals(1, $chunk->getIndex());
        $this->assertSame($toolCall, $chunk->getToolCall());
    }

    public function testToolCallDeltaFactoryMethod(): void
    {
        $delta = ['index' => 0, 'id' => 'call_123', 'function' => ['name' => 'search']];
        $chunk = StreamChunk::toolCallDelta($delta, 2);

        $this->assertEquals(StreamChunk::TYPE_TOOL_CALL_DELTA, $chunk->getType());
        $this->assertEquals(2, $chunk->getIndex());
        $this->assertEquals($delta, $chunk->getToolCallDelta());
    }

    public function testMessageStartFactoryMethod(): void
    {
        $chunk = StreamChunk::messageStart('claude-3', ['id' => 'msg_123']);

        $this->assertEquals(StreamChunk::TYPE_MESSAGE_START, $chunk->getType());
        $this->assertEquals('claude-3', $chunk->getModel());
        $this->assertEquals(0, $chunk->getIndex());
        $this->assertEquals(['id' => 'msg_123'], $chunk->getMetadata());
    }

    public function testMessageStopFactoryMethod(): void
    {
        $usage = new Usage(100, 50);
        $chunk = StreamChunk::messageStop('stop', $usage, ['key' => 'val']);

        $this->assertEquals(StreamChunk::TYPE_MESSAGE_STOP, $chunk->getType());
        $this->assertEquals('stop', $chunk->getFinishReason());
        $this->assertSame($usage, $chunk->getUsage());
        $this->assertEquals(['key' => 'val'], $chunk->getMetadata());
    }

    public function testDoneFactoryMethod(): void
    {
        $usage = new Usage(50, 25);
        $chunk = StreamChunk::done('end_turn', $usage);

        $this->assertEquals(StreamChunk::TYPE_DONE, $chunk->getType());
        $this->assertEquals('end_turn', $chunk->getFinishReason());
        $this->assertSame($usage, $chunk->getUsage());
    }

    public function testErrorFactoryMethod(): void
    {
        $chunk = StreamChunk::error('Connection lost', ['code' => 500]);

        $this->assertEquals(StreamChunk::TYPE_ERROR, $chunk->getType());
        $this->assertEquals('Connection lost', $chunk->getContent());
        $this->assertEquals(['code' => 500], $chunk->getMetadata());
    }

    public function testGetText(): void
    {
        $chunk = StreamChunk::content('Hello world');

        $this->assertEquals('Hello world', $chunk->getText());
        $this->assertEquals($chunk->getContent(), $chunk->getText());
    }

    public function testGetMetadataValue(): void
    {
        $chunk = new StreamChunk(
            StreamChunk::TYPE_CONTENT,
            '',
            null,
            null,
            null,
            [],
            null,
            null,
            ['key1' => 'value1', 'key2' => 'value2']
        );

        $this->assertEquals('value1', $chunk->getMetadataValue('key1'));
        $this->assertEquals('value2', $chunk->getMetadataValue('key2'));
        $this->assertNull($chunk->getMetadataValue('missing'));
        $this->assertEquals('default', $chunk->getMetadataValue('missing', 'default'));
    }

    public function testIsContent(): void
    {
        $chunk = StreamChunk::content('text');
        $this->assertTrue($chunk->isContent());
        $this->assertFalse($chunk->isToolCall());
        $this->assertFalse($chunk->isError());
    }

    public function testIsToolCall(): void
    {
        $toolCall = new ToolCall('id', 'name', []);
        $chunk = StreamChunk::toolCall($toolCall);

        $this->assertTrue($chunk->isToolCall());
        $this->assertFalse($chunk->isContent());
    }

    public function testIsToolCallDelta(): void
    {
        $chunk = StreamChunk::toolCallDelta(['index' => 0]);

        $this->assertTrue($chunk->isToolCallDelta());
        $this->assertFalse($chunk->isToolCall());
    }

    public function testIsMessageStart(): void
    {
        $chunk = StreamChunk::messageStart('model');

        $this->assertTrue($chunk->isMessageStart());
        $this->assertFalse($chunk->isMessageStop());
    }

    public function testIsMessageStop(): void
    {
        $chunk = StreamChunk::messageStop('stop');

        $this->assertTrue($chunk->isMessageStop());
        $this->assertFalse($chunk->isMessageStart());
    }

    public function testIsDone(): void
    {
        $chunk = StreamChunk::done();

        $this->assertTrue($chunk->isDone());
        $this->assertFalse($chunk->isContent());
    }

    public function testIsError(): void
    {
        $chunk = StreamChunk::error('Error message');

        $this->assertTrue($chunk->isError());
        $this->assertFalse($chunk->isContent());
    }

    public function testHasContent(): void
    {
        $chunkWithContent = StreamChunk::content('Hello');
        $chunkWithoutContent = StreamChunk::content('');

        $this->assertTrue($chunkWithContent->hasContent());
        $this->assertFalse($chunkWithoutContent->hasContent());
    }

    public function testHasToolCall(): void
    {
        $toolCall = new ToolCall('id', 'name', []);
        $chunkWith = StreamChunk::toolCall($toolCall);
        $chunkWithout = StreamChunk::content('text');

        $this->assertTrue($chunkWith->hasToolCall());
        $this->assertFalse($chunkWithout->hasToolCall());
    }

    public function testHasToolCallDelta(): void
    {
        $chunkWith = StreamChunk::toolCallDelta(['index' => 0]);
        $chunkWithout = StreamChunk::content('text');

        $this->assertTrue($chunkWith->hasToolCallDelta());
        $this->assertFalse($chunkWithout->hasToolCallDelta());
    }

    public function testIsFinal(): void
    {
        $doneChunk = StreamChunk::done();
        $stopChunk = StreamChunk::messageStop('stop');
        $errorChunk = StreamChunk::error('error');
        $finishReasonChunk = new StreamChunk(
            StreamChunk::TYPE_CONTENT,
            'text',
            null,
            'stop'
        );
        $normalChunk = StreamChunk::content('text');

        $this->assertTrue($doneChunk->isFinal());
        $this->assertTrue($stopChunk->isFinal());
        $this->assertTrue($errorChunk->isFinal());
        $this->assertTrue($finishReasonChunk->isFinal());
        $this->assertFalse($normalChunk->isFinal());
    }

    public function testToArray(): void
    {
        $chunk = StreamChunk::content('Hello', 0, ['key' => 'value']);

        $array = $chunk->toArray();

        $this->assertEquals(StreamChunk::TYPE_CONTENT, $array['type']);
        $this->assertEquals('Hello', $array['content']);
        $this->assertEquals(0, $array['index']);
        $this->assertEquals(['key' => 'value'], $array['metadata']);
    }

    public function testToArrayWithAllFields(): void
    {
        $toolCall = new ToolCall('call_123', 'test', ['arg' => 'val']);
        $usage = new Usage(10, 20);
        $toolCallDelta = ['index' => 0, 'id' => 'id'];

        $chunk = new StreamChunk(
            StreamChunk::TYPE_TOOL_CALL,
            'content',
            1,
            'tool_calls',
            $toolCall,
            $toolCallDelta,
            'gpt-4',
            $usage,
            ['meta' => 'data']
        );

        $array = $chunk->toArray();

        $this->assertEquals(StreamChunk::TYPE_TOOL_CALL, $array['type']);
        $this->assertEquals('content', $array['content']);
        $this->assertEquals(1, $array['index']);
        $this->assertEquals('tool_calls', $array['finish_reason']);
        $this->assertArrayHasKey('tool_call', $array);
        $this->assertEquals($toolCallDelta, $array['tool_call_delta']);
        $this->assertEquals('gpt-4', $array['model']);
        $this->assertArrayHasKey('usage', $array);
        $this->assertEquals(['meta' => 'data'], $array['metadata']);
    }

    public function testToArrayOmitsNullFields(): void
    {
        $chunk = StreamChunk::content('text');

        $array = $chunk->toArray();

        $this->assertArrayNotHasKey('index', $array);
        $this->assertArrayNotHasKey('finish_reason', $array);
        $this->assertArrayNotHasKey('tool_call', $array);
        $this->assertArrayNotHasKey('tool_call_delta', $array);
        $this->assertArrayNotHasKey('model', $array);
        $this->assertArrayNotHasKey('usage', $array);
        $this->assertArrayNotHasKey('metadata', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'type' => StreamChunk::TYPE_CONTENT,
            'content' => 'Hello world',
            'index' => 0,
            'metadata' => ['key' => 'value'],
        ];

        $chunk = StreamChunk::fromArray($data);

        $this->assertEquals(StreamChunk::TYPE_CONTENT, $chunk->getType());
        $this->assertEquals('Hello world', $chunk->getContent());
        $this->assertEquals(0, $chunk->getIndex());
        $this->assertEquals(['key' => 'value'], $chunk->getMetadata());
    }

    public function testFromArrayWithToolCall(): void
    {
        $data = [
            'type' => StreamChunk::TYPE_TOOL_CALL,
            'content' => '',
            'tool_call' => [
                'id' => 'call_123',
                'function' => [
                    'name' => 'search',
                    'arguments' => ['query' => 'test'],
                ],
            ],
        ];

        $chunk = StreamChunk::fromArray($data);

        $this->assertTrue($chunk->hasToolCall());
        $this->assertEquals('call_123', $chunk->getToolCall()->getId());
        $this->assertEquals('search', $chunk->getToolCall()->getName());
    }

    public function testFromArrayWithUsage(): void
    {
        $data = [
            'type' => StreamChunk::TYPE_MESSAGE_STOP,
            'content' => '',
            'finish_reason' => 'stop',
            'usage' => [
                'prompt_tokens' => 100,
                'completion_tokens' => 50,
            ],
        ];

        $chunk = StreamChunk::fromArray($data);

        $this->assertNotNull($chunk->getUsage());
        $this->assertEquals(100, $chunk->getUsage()->getPromptTokens());
        $this->assertEquals(50, $chunk->getUsage()->getCompletionTokens());
    }

    public function testFromArrayWithDefaults(): void
    {
        $chunk = StreamChunk::fromArray([]);

        $this->assertEquals(StreamChunk::TYPE_CONTENT, $chunk->getType());
        $this->assertEquals('', $chunk->getContent());
    }

    public function testJsonSerialize(): void
    {
        $chunk = StreamChunk::content('test', 0);

        $json = json_encode($chunk);
        $decoded = json_decode($json, true);

        $this->assertEquals('content', $decoded['type']);
        $this->assertEquals('test', $decoded['content']);
        $this->assertEquals(0, $decoded['index']);
    }

    public function testRoundTrip(): void
    {
        $original = new StreamChunk(
            StreamChunk::TYPE_CONTENT,
            'Hello',
            5,
            null,
            null,
            [],
            'gpt-4',
            null,
            ['key' => 'value']
        );

        $array = $original->toArray();
        $restored = StreamChunk::fromArray($array);

        $this->assertEquals($original->getType(), $restored->getType());
        $this->assertEquals($original->getContent(), $restored->getContent());
        $this->assertEquals($original->getIndex(), $restored->getIndex());
        $this->assertEquals($original->getModel(), $restored->getModel());
        $this->assertEquals($original->getMetadata(), $restored->getMetadata());
    }
}
