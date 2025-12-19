<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Core\Message;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolResult
 */
class ToolResultTest extends TestCase
{
    public function testCreateSuccessResult(): void
    {
        $result = ToolResult::success('search', 'call_123', ['items' => [1, 2, 3]]);

        $this->assertSame('search', $result->getToolName());
        $this->assertSame('call_123', $result->getToolCallId());
        $this->assertSame(['items' => [1, 2, 3]], $result->getResult());
        $this->assertTrue($result->isSuccess());
        $this->assertFalse($result->isFailure());
        $this->assertNull($result->getError());
    }

    public function testCreateFailureResult(): void
    {
        $result = ToolResult::failure('search', 'call_123', 'Network error');

        $this->assertSame('search', $result->getToolName());
        $this->assertSame('call_123', $result->getToolCallId());
        $this->assertNull($result->getResult());
        $this->assertFalse($result->isSuccess());
        $this->assertTrue($result->isFailure());
        $this->assertSame('Network error', $result->getError());
    }

    public function testFromToolCall(): void
    {
        $toolCall = new ToolCall('call_456', 'calculator', ['a' => 1, 'b' => 2]);
        $result = ToolResult::fromToolCall($toolCall, 3);

        $this->assertSame('calculator', $result->getToolName());
        $this->assertSame('call_456', $result->getToolCallId());
        $this->assertSame(3, $result->getResult());
        $this->assertTrue($result->isSuccess());
    }

    public function testFailureFromToolCall(): void
    {
        $toolCall = new ToolCall('call_456', 'calculator', []);
        $result = ToolResult::failureFromToolCall($toolCall, 'Division by zero');

        $this->assertSame('calculator', $result->getToolName());
        $this->assertSame('call_456', $result->getToolCallId());
        $this->assertTrue($result->isFailure());
        $this->assertSame('Division by zero', $result->getError());
    }

    public function testGetResultAsStringWithString(): void
    {
        $result = ToolResult::success('tool', 'call_1', 'Hello world');

        $this->assertSame('Hello world', $result->getResultAsString());
    }

    public function testGetResultAsStringWithNumber(): void
    {
        $result = ToolResult::success('tool', 'call_1', 42);

        $this->assertSame('42', $result->getResultAsString());
    }

    public function testGetResultAsStringWithArray(): void
    {
        $result = ToolResult::success('tool', 'call_1', ['key' => 'value']);

        $this->assertSame('{"key":"value"}', $result->getResultAsString());
    }

    public function testGetResultAsStringWithNull(): void
    {
        $result = ToolResult::failure('tool', 'call_1', 'Error');

        $this->assertSame('', $result->getResultAsString());
    }

    public function testGetResultAsStringWithBoolean(): void
    {
        $result = ToolResult::success('tool', 'call_1', true);

        $this->assertSame('1', $result->getResultAsString());
    }

    public function testMetadata(): void
    {
        $result = ToolResult::success(
            'tool',
            'call_1',
            'data',
            ['execution_time' => 150, 'cached' => true]
        );

        $this->assertSame(['execution_time' => 150, 'cached' => true], $result->getMetadata());
        $this->assertSame(150, $result->getMetadataValue('execution_time'));
        $this->assertTrue($result->getMetadataValue('cached'));
        $this->assertNull($result->getMetadataValue('nonexistent'));
        $this->assertSame('default', $result->getMetadataValue('nonexistent', 'default'));
    }

    public function testToArray(): void
    {
        $result = ToolResult::success('search', 'call_123', ['data' => 'value'], ['meta' => 1]);

        $array = $result->toArray();

        $this->assertSame('search', $array['tool_name']);
        $this->assertSame('call_123', $array['tool_call_id']);
        $this->assertTrue($array['success']);
        $this->assertSame(['data' => 'value'], $array['result']);
        $this->assertSame(['meta' => 1], $array['metadata']);
        $this->assertArrayNotHasKey('error', $array);
    }

    public function testToArrayFailure(): void
    {
        $result = ToolResult::failure('search', 'call_123', 'Error message');

        $array = $result->toArray();

        $this->assertFalse($array['success']);
        $this->assertSame('Error message', $array['error']);
        $this->assertArrayNotHasKey('result', $array);
    }

    public function testToMessage(): void
    {
        $result = ToolResult::success('search', 'call_123', 'Search results here');

        $message = $result->toMessage();

        $this->assertInstanceOf(Message::class, $message);
        $this->assertTrue($message->isTool());
        $this->assertSame('Search results here', $message->getContent());
        $this->assertSame('call_123', $message->getToolCallId());
        $this->assertSame('search', $message->getName());
    }

    public function testToMessageWithArrayResult(): void
    {
        $result = ToolResult::success('api', 'call_456', ['status' => 'ok', 'count' => 5]);

        $message = $result->toMessage();

        $this->assertSame('{"status":"ok","count":5}', $message->getContent());
    }

    public function testToMessageFailure(): void
    {
        $result = ToolResult::failure('search', 'call_123', 'Something went wrong');

        $message = $result->toMessage();

        $this->assertSame('Error: Something went wrong', $message->getContent());
    }

    public function testFromArray(): void
    {
        $data = [
            'tool_name' => 'search',
            'tool_call_id' => 'call_123',
            'result' => ['items' => []],
            'success' => true,
            'metadata' => ['key' => 'value'],
        ];

        $result = ToolResult::fromArray($data);

        $this->assertSame('search', $result->getToolName());
        $this->assertSame('call_123', $result->getToolCallId());
        $this->assertSame(['items' => []], $result->getResult());
        $this->assertTrue($result->isSuccess());
        $this->assertSame('value', $result->getMetadataValue('key'));
    }

    public function testFromArrayFailure(): void
    {
        $data = [
            'tool_name' => 'search',
            'tool_call_id' => 'call_123',
            'success' => false,
            'error' => 'Failed',
        ];

        $result = ToolResult::fromArray($data);

        $this->assertTrue($result->isFailure());
        $this->assertSame('Failed', $result->getError());
    }

    public function testJsonSerialize(): void
    {
        $result = ToolResult::success('tool', 'call_1', 'data');

        $json = json_encode($result);
        $decoded = json_decode($json, true);

        $this->assertSame('tool', $decoded['tool_name']);
        $this->assertSame('call_1', $decoded['tool_call_id']);
        $this->assertTrue($decoded['success']);
    }

    public function testConstructorDirectly(): void
    {
        $result = new ToolResult(
            'myTool',
            'call_abc',
            'result data',
            true,
            null,
            ['custom' => 'meta']
        );

        $this->assertSame('myTool', $result->getToolName());
        $this->assertSame('call_abc', $result->getToolCallId());
        $this->assertSame('result data', $result->getResult());
        $this->assertTrue($result->isSuccess());
        $this->assertSame('meta', $result->getMetadataValue('custom'));
    }
}
