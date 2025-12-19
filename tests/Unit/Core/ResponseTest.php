<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Message;
use AgentPHP\Core\Metadata;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Response
 */
class ResponseTest extends TestCase
{
    public function testCreateResponse(): void
    {
        $message = Message::assistant('Hello, world!');
        $response = new Response($message);

        $this->assertSame($message, $response->getMessage());
        $this->assertSame('Hello, world!', $response->getContent());
        $this->assertNull($response->getUsage());
        $this->assertEmpty($response->getToolCalls());
        $this->assertSame(Response::FINISH_STOP, $response->getFinishReason());
        $this->assertNull($response->getModel());
    }

    public function testCreateResponseWithAllParameters(): void
    {
        $message = Message::assistant('Response content');
        $usage = new Usage(100, 50);
        $toolCall = new ToolCall('call_123', 'search', ['query' => 'test']);
        $metadata = new Metadata(['request_id' => 'req_abc']);

        $response = new Response(
            $message,
            $usage,
            [$toolCall],
            Response::FINISH_TOOL_CALLS,
            'gpt-4',
            $metadata
        );

        $this->assertSame($message, $response->getMessage());
        $this->assertSame($usage, $response->getUsage());
        $this->assertCount(1, $response->getToolCalls());
        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertSame('gpt-4', $response->getModel());
        $this->assertSame('req_abc', $response->getMetadataValue('request_id'));
    }

    public function testHasToolCalls(): void
    {
        $message = Message::assistant('');
        $toolCall = new ToolCall('call_123', 'search', []);

        $withoutTools = new Response($message);
        $withTools = new Response($message, null, [$toolCall]);

        $this->assertFalse($withoutTools->hasToolCalls());
        $this->assertTrue($withTools->hasToolCalls());
    }

    public function testGetToolCalls(): void
    {
        $message = Message::assistant('');
        $toolCall1 = new ToolCall('call_1', 'tool1', []);
        $toolCall2 = new ToolCall('call_2', 'tool2', []);

        $response = new Response($message, null, [$toolCall1, $toolCall2]);

        $this->assertCount(2, $response->getToolCalls());
        $this->assertSame(2, $response->getToolCallCount());
    }

    public function testGetFirstToolCall(): void
    {
        $message = Message::assistant('');
        $toolCall1 = new ToolCall('call_1', 'first', []);
        $toolCall2 = new ToolCall('call_2', 'second', []);

        $response = new Response($message, null, [$toolCall1, $toolCall2]);
        $empty = new Response($message);

        $this->assertSame($toolCall1, $response->getFirstToolCall());
        $this->assertNull($empty->getFirstToolCall());
    }

    public function testGetToolCallById(): void
    {
        $message = Message::assistant('');
        $toolCall1 = new ToolCall('call_1', 'tool1', []);
        $toolCall2 = new ToolCall('call_2', 'tool2', []);

        $response = new Response($message, null, [$toolCall1, $toolCall2]);

        $this->assertSame($toolCall2, $response->getToolCallById('call_2'));
        $this->assertNull($response->getToolCallById('call_nonexistent'));
    }

    public function testIsComplete(): void
    {
        $message = Message::assistant('');

        $stopResponse = new Response($message, null, [], Response::FINISH_STOP);
        $toolResponse = new Response($message, null, [], Response::FINISH_TOOL_CALLS);
        $lengthResponse = new Response($message, null, [], Response::FINISH_LENGTH);

        $this->assertTrue($stopResponse->isComplete());
        $this->assertTrue($toolResponse->isComplete());
        $this->assertFalse($lengthResponse->isComplete());
    }

    public function testIsTruncated(): void
    {
        $message = Message::assistant('');

        $stopResponse = new Response($message, null, [], Response::FINISH_STOP);
        $lengthResponse = new Response($message, null, [], Response::FINISH_LENGTH);

        $this->assertFalse($stopResponse->isTruncated());
        $this->assertTrue($lengthResponse->isTruncated());
    }

    public function testRequiresToolExecution(): void
    {
        $message = Message::assistant('');
        $toolCall = new ToolCall('call_1', 'tool', []);

        $noTools = new Response($message);
        $hasToolCalls = new Response($message, null, [$toolCall]);
        $finishReasonTools = new Response($message, null, [], Response::FINISH_TOOL_CALLS);

        $this->assertFalse($noTools->requiresToolExecution());
        $this->assertTrue($hasToolCalls->requiresToolExecution());
        $this->assertTrue($finishReasonTools->requiresToolExecution());
    }

    public function testWithMessage(): void
    {
        $original = Message::assistant('Original');
        $response = new Response($original, null, [], Response::FINISH_STOP, 'gpt-4');

        $newMessage = Message::assistant('Modified');
        $newResponse = $response->withMessage($newMessage);

        $this->assertSame('Original', $response->getContent());
        $this->assertSame('Modified', $newResponse->getContent());
        $this->assertSame('gpt-4', $newResponse->getModel());
    }

    public function testWithMetadata(): void
    {
        $message = Message::assistant('');
        $response = new Response($message, null, [], Response::FINISH_STOP, null, new Metadata(['a' => 1]));

        $newResponse = $response->withMetadata(['b' => 2]);

        $this->assertNull($response->getMetadataValue('b'));
        $this->assertSame(1, $newResponse->getMetadataValue('a'));
        $this->assertSame(2, $newResponse->getMetadataValue('b'));
    }

    public function testToArray(): void
    {
        $message = Message::assistant('Hello');
        $usage = new Usage(10, 5);
        $toolCall = new ToolCall('call_1', 'search', ['q' => 'test']);

        $response = new Response(
            $message,
            $usage,
            [$toolCall],
            Response::FINISH_TOOL_CALLS,
            'gpt-4',
            new Metadata(['key' => 'value'])
        );

        $array = $response->toArray();

        $this->assertArrayHasKey('message', $array);
        $this->assertArrayHasKey('usage', $array);
        $this->assertArrayHasKey('tool_calls', $array);
        $this->assertArrayHasKey('finish_reason', $array);
        $this->assertArrayHasKey('model', $array);
        $this->assertArrayHasKey('metadata', $array);

        $this->assertSame('tool_calls', $array['finish_reason']);
        $this->assertSame('gpt-4', $array['model']);
    }

    public function testToArrayMinimal(): void
    {
        $message = Message::assistant('Hello');
        $response = new Response($message);

        $array = $response->toArray();

        $this->assertArrayHasKey('message', $array);
        $this->assertArrayHasKey('finish_reason', $array);
        $this->assertArrayNotHasKey('usage', $array);
        $this->assertArrayNotHasKey('tool_calls', $array);
        $this->assertArrayNotHasKey('model', $array);
        $this->assertArrayNotHasKey('metadata', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'message' => [
                'role' => 'assistant',
                'content' => 'Hello there',
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 5,
            ],
            'tool_calls' => [
                [
                    'id' => 'call_1',
                    'type' => 'function',
                    'function' => [
                        'name' => 'search',
                        'arguments' => ['q' => 'test'],
                    ],
                ],
            ],
            'finish_reason' => 'tool_calls',
            'model' => 'gpt-4',
            'metadata' => ['key' => 'value'],
        ];

        $response = Response::fromArray($data);

        $this->assertSame('Hello there', $response->getContent());
        $this->assertSame(10, $response->getUsage()->getPromptTokens());
        $this->assertTrue($response->hasToolCalls());
        $this->assertSame('tool_calls', $response->getFinishReason());
        $this->assertSame('gpt-4', $response->getModel());
        $this->assertSame('value', $response->getMetadataValue('key'));
    }

    public function testFromArrayWithContentDirectly(): void
    {
        $data = [
            'content' => 'Direct content',
            'finish_reason' => 'stop',
        ];

        $response = Response::fromArray($data);

        $this->assertSame('Direct content', $response->getContent());
    }

    public function testText(): void
    {
        $response = Response::text('Simple response', 'gpt-4');

        $this->assertSame('Simple response', $response->getContent());
        $this->assertSame('gpt-4', $response->getModel());
        $this->assertSame(Response::FINISH_STOP, $response->getFinishReason());
        $this->assertFalse($response->hasToolCalls());
    }

    public function testWithTools(): void
    {
        $toolCall = new ToolCall('call_1', 'tool', []);

        $response = Response::withTools([$toolCall], 'Optional content', 'gpt-4');

        $this->assertSame('Optional content', $response->getContent());
        $this->assertTrue($response->hasToolCalls());
        $this->assertSame(Response::FINISH_TOOL_CALLS, $response->getFinishReason());
        $this->assertSame('gpt-4', $response->getModel());
    }

    public function testJsonSerialize(): void
    {
        $message = Message::assistant('Hello');
        $response = new Response($message, null, [], Response::FINISH_STOP, 'gpt-4');

        $json = json_encode($response);
        $decoded = json_decode($json, true);

        $this->assertSame('Hello', $decoded['message']['content']);
        $this->assertSame('stop', $decoded['finish_reason']);
        $this->assertSame('gpt-4', $decoded['model']);
    }
}
