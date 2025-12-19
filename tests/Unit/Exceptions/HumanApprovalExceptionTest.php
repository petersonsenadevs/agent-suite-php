<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\HumanApprovalException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for HumanApprovalException.
 */
class HumanApprovalExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(HumanApprovalException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new HumanApprovalException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new HumanApprovalException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(HumanApprovalException::CODE_APPROVAL, $exception->getCode());
        $this->assertNull($exception->getRequestId());
        $this->assertNull($exception->getToolName());
        $this->assertNull($exception->getRejectionReason());
    }

    public function testConstructorWithAllParameters(): void
    {
        $exception = new HumanApprovalException(
            'Test',
            HumanApprovalException::CODE_REJECTED,
            null,
            [],
            'req-123',
            'send_email',
            'Not authorized'
        );

        $this->assertEquals('req-123', $exception->getRequestId());
        $this->assertEquals('send_email', $exception->getToolName());
        $this->assertEquals('Not authorized', $exception->getRejectionReason());
    }

    public function testRequired(): void
    {
        $exception = HumanApprovalException::required('req-123', 'send_email', ['to' => 'user@example.com']);

        $this->assertStringContainsString('Human approval required', $exception->getMessage());
        $this->assertStringContainsString('send_email', $exception->getMessage());
        $this->assertEquals(HumanApprovalException::CODE_REQUIRED, $exception->getCode());
        $this->assertEquals('req-123', $exception->getRequestId());
        $this->assertEquals('send_email', $exception->getToolName());
        $this->assertEquals(['to' => 'user@example.com'], $exception->getContextValue('arguments'));
    }

    public function testRejected(): void
    {
        $exception = HumanApprovalException::rejected('req-123', 'delete_file', 'Too dangerous');

        $this->assertStringContainsString('rejected', $exception->getMessage());
        $this->assertStringContainsString('delete_file', $exception->getMessage());
        $this->assertStringContainsString('Too dangerous', $exception->getMessage());
        $this->assertEquals(HumanApprovalException::CODE_REJECTED, $exception->getCode());
        $this->assertEquals('req-123', $exception->getRequestId());
        $this->assertEquals('delete_file', $exception->getToolName());
        $this->assertEquals('Too dangerous', $exception->getRejectionReason());
    }

    public function testRejectedWithoutReason(): void
    {
        $exception = HumanApprovalException::rejected('req-123', 'delete_file');

        $this->assertStringContainsString('rejected', $exception->getMessage());
        $this->assertNull($exception->getRejectionReason());
    }

    public function testPending(): void
    {
        $exception = HumanApprovalException::pending('req-123', 'modify_data');

        $this->assertStringContainsString('pending', $exception->getMessage());
        $this->assertStringContainsString('modify_data', $exception->getMessage());
        $this->assertEquals(HumanApprovalException::CODE_PENDING, $exception->getCode());
        $this->assertEquals('req-123', $exception->getRequestId());
        $this->assertEquals('modify_data', $exception->getToolName());
    }

    public function testExpired(): void
    {
        $exception = HumanApprovalException::expired('req-123', 'send_notification', 300);

        $this->assertStringContainsString('expired', $exception->getMessage());
        $this->assertStringContainsString('send_notification', $exception->getMessage());
        $this->assertStringContainsString('300 seconds', $exception->getMessage());
        $this->assertEquals(HumanApprovalException::CODE_EXPIRED, $exception->getCode());
        $this->assertEquals('req-123', $exception->getRequestId());
        $this->assertEquals('send_notification', $exception->getToolName());
    }

    public function testWasRejected(): void
    {
        $rejected = HumanApprovalException::rejected('req-123', 'tool', 'reason');
        $this->assertTrue($rejected->wasRejected());

        $pending = HumanApprovalException::pending('req-123', 'tool');
        $this->assertFalse($pending->wasRejected());
    }

    public function testIsPending(): void
    {
        $pending = HumanApprovalException::pending('req-123', 'tool');
        $this->assertTrue($pending->isPending());

        $rejected = HumanApprovalException::rejected('req-123', 'tool');
        $this->assertFalse($rejected->isPending());
    }

    public function testToArrayIncludesApprovalData(): void
    {
        $exception = new HumanApprovalException(
            'Test',
            HumanApprovalException::CODE_REJECTED,
            null,
            [],
            'req-123',
            'send_email',
            'Not authorized'
        );

        $array = $exception->toArray();

        $this->assertEquals('req-123', $array['request_id']);
        $this->assertEquals('send_email', $array['tool_name']);
        $this->assertEquals('Not authorized', $array['rejection_reason']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(7000, HumanApprovalException::CODE_APPROVAL);
        $this->assertEquals(7001, HumanApprovalException::CODE_REQUIRED);
        $this->assertEquals(7002, HumanApprovalException::CODE_REJECTED);
        $this->assertEquals(7003, HumanApprovalException::CODE_PENDING);
        $this->assertEquals(7004, HumanApprovalException::CODE_EXPIRED);
    }
}
