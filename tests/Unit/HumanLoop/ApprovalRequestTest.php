<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\Core\Message;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\ApprovalRequest
 */
class ApprovalRequestTest extends TestCase
{
    public function testCreateApprovalRequest(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_TOOL_EXECUTION,
            'Test description'
        );

        $this->assertSame('apr_123', $request->getId());
        $this->assertSame(ApprovalRequest::TYPE_TOOL_EXECUTION, $request->getType());
        $this->assertSame('Test description', $request->getDescription());
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->getStatus());
        $this->assertTrue($request->isPending());
    }

    public function testForToolExecution(): void
    {
        $toolCall = new ToolCall('call_123', 'delete_file', ['path' => '/tmp/file.txt']);
        $context = Message::user('Please delete this file');

        $request = ApprovalRequest::forToolExecution($toolCall, $context, 600);

        $this->assertSame(ApprovalRequest::TYPE_TOOL_EXECUTION, $request->getType());
        $this->assertStringContainsString('delete_file', $request->getDescription());
        $this->assertTrue($request->hasToolCall());
        $this->assertSame($toolCall, $request->getToolCall());
        $this->assertTrue($request->hasContext());
        $this->assertSame($context, $request->getContext());
        $this->assertSame(600, $request->getTimeout());
    }

    public function testForMessageSend(): void
    {
        $message = Message::assistant('Important message to send');

        $request = ApprovalRequest::forMessageSend($message, 120);

        $this->assertSame(ApprovalRequest::TYPE_MESSAGE_SEND, $request->getType());
        $this->assertSame($message, $request->getContext());
        $this->assertSame(120, $request->getTimeout());
        $this->assertFalse($request->hasToolCall());
    }

    public function testCustomRequest(): void
    {
        $request = ApprovalRequest::custom(
            'Custom operation requiring approval',
            ['custom_key' => 'custom_value'],
            180
        );

        $this->assertSame(ApprovalRequest::TYPE_CUSTOM, $request->getType());
        $this->assertSame('Custom operation requiring approval', $request->getDescription());
        $this->assertSame('custom_value', $request->getMetadataValue('custom_key'));
        $this->assertSame(180, $request->getTimeout());
    }

    public function testApprove(): void
    {
        $request = new ApprovalRequest('apr_123', ApprovalRequest::TYPE_CUSTOM, 'Test');

        $approved = $request->approve();

        // Original unchanged
        $this->assertTrue($request->isPending());

        // New is approved
        $this->assertTrue($approved->isApproved());
        $this->assertFalse($approved->isPending());
        $this->assertFalse($approved->isRejected());
    }

    public function testReject(): void
    {
        $request = new ApprovalRequest('apr_123', ApprovalRequest::TYPE_CUSTOM, 'Test');

        $rejected = $request->reject();

        $this->assertTrue($rejected->isRejected());
        $this->assertFalse($rejected->isPending());
        $this->assertFalse($rejected->isApproved());
    }

    public function testTimeout(): void
    {
        $request = new ApprovalRequest('apr_123', ApprovalRequest::TYPE_CUSTOM, 'Test');

        $timedOut = $request->timeout();

        $this->assertTrue($timedOut->isTimedOut());
        $this->assertFalse($timedOut->isPending());
    }

    public function testGetExpiresAt(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test',
            null,
            null,
            [],
            60
        );

        $expiresAt = $request->getExpiresAt();
        $createdAt = $request->getCreatedAt();

        $diff = $expiresAt->getTimestamp() - $createdAt->getTimestamp();
        $this->assertSame(60, $diff);
    }

    public function testGetRemainingTime(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test',
            null,
            null,
            [],
            300
        );

        $remaining = $request->getRemainingTime();

        // Should be close to 300, allow for test execution time
        $this->assertGreaterThan(295, $remaining);
        $this->assertLessThanOrEqual(300, $remaining);
    }

    public function testIsExpired(): void
    {
        // Create with 1 second timeout
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test',
            null,
            null,
            [],
            1
        );

        $this->assertFalse($request->isExpired());

        // We can't easily test true case without sleep
        // But we can verify the logic works
    }

    public function testMetadata(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test',
            null,
            null,
            ['key1' => 'value1', 'key2' => 'value2']
        );

        $this->assertSame(['key1' => 'value1', 'key2' => 'value2'], $request->getMetadata());
        $this->assertSame('value1', $request->getMetadataValue('key1'));
        $this->assertNull($request->getMetadataValue('nonexistent'));
        $this->assertSame('default', $request->getMetadataValue('nonexistent', 'default'));
    }

    public function testWithMetadata(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test',
            null,
            null,
            ['key1' => 'value1']
        );

        $updated = $request->withMetadata(['key2' => 'value2']);

        // Original unchanged
        $this->assertNull($request->getMetadataValue('key2'));

        // New has both
        $this->assertSame('value1', $updated->getMetadataValue('key1'));
        $this->assertSame('value2', $updated->getMetadataValue('key2'));
    }

    public function testToArray(): void
    {
        $toolCall = new ToolCall('call_123', 'tool', []);
        $context = Message::user('Context');

        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_TOOL_EXECUTION,
            'Test description',
            $toolCall,
            $context,
            ['meta' => 'data'],
            120
        );

        $array = $request->toArray();

        $this->assertSame('apr_123', $array['id']);
        $this->assertSame(ApprovalRequest::TYPE_TOOL_EXECUTION, $array['type']);
        $this->assertSame('Test description', $array['description']);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $array['status']);
        $this->assertSame(120, $array['timeout']);
        $this->assertArrayHasKey('created_at', $array);
        $this->assertArrayHasKey('expires_at', $array);
        $this->assertArrayHasKey('tool_call', $array);
        $this->assertArrayHasKey('context', $array);
        $this->assertArrayHasKey('metadata', $array);
    }

    public function testToArrayMinimal(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test'
        );

        $array = $request->toArray();

        $this->assertArrayNotHasKey('tool_call', $array);
        $this->assertArrayNotHasKey('context', $array);
        $this->assertArrayNotHasKey('metadata', $array);
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 'apr_456',
            'type' => ApprovalRequest::TYPE_TOOL_EXECUTION,
            'description' => 'Restored request',
            'tool_call' => [
                'id' => 'call_123',
                'name' => 'tool',
                'arguments' => [],
            ],
            'context' => [
                'role' => 'user',
                'content' => 'Context message',
            ],
            'metadata' => ['key' => 'value'],
            'timeout' => 600,
            'status' => ApprovalRequest::STATUS_APPROVED,
            'created_at' => '2024-01-15T10:00:00+00:00',
        ];

        $request = ApprovalRequest::fromArray($data);

        $this->assertSame('apr_456', $request->getId());
        $this->assertSame(ApprovalRequest::TYPE_TOOL_EXECUTION, $request->getType());
        $this->assertSame('Restored request', $request->getDescription());
        $this->assertTrue($request->hasToolCall());
        $this->assertTrue($request->hasContext());
        $this->assertSame('value', $request->getMetadataValue('key'));
        $this->assertSame(600, $request->getTimeout());
        $this->assertTrue($request->isApproved());
    }

    public function testFromArrayMinimal(): void
    {
        $data = [
            'id' => 'apr_789',
            'type' => ApprovalRequest::TYPE_CUSTOM,
            'description' => 'Simple request',
        ];

        $request = ApprovalRequest::fromArray($data);

        $this->assertSame('apr_789', $request->getId());
        $this->assertFalse($request->hasToolCall());
        $this->assertFalse($request->hasContext());
        $this->assertTrue($request->isPending());
    }

    public function testJsonSerialize(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test'
        );

        $json = json_encode($request);
        $decoded = json_decode($json, true);

        $this->assertSame('apr_123', $decoded['id']);
        $this->assertSame(ApprovalRequest::TYPE_CUSTOM, $decoded['type']);
        $this->assertSame('Test', $decoded['description']);
    }

    public function testIdGeneration(): void
    {
        $request1 = ApprovalRequest::custom('Test 1');
        $request2 = ApprovalRequest::custom('Test 2');

        // IDs should be different
        $this->assertNotSame($request1->getId(), $request2->getId());

        // IDs should start with prefix
        $this->assertStringStartsWith('apr_', $request1->getId());
        $this->assertStringStartsWith('apr_', $request2->getId());
    }

    public function testDefaultTimeout(): void
    {
        $request = new ApprovalRequest(
            'apr_123',
            ApprovalRequest::TYPE_CUSTOM,
            'Test'
        );

        $this->assertSame(300, $request->getTimeout());
    }
}
