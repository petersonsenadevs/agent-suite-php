<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\InMemoryApprovalStore;
use AgentPHP\HumanLoop\TimeoutHandler;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\TimeoutHandler
 */
class TimeoutHandlerTest extends TestCase
{
    public function testConstruction(): void
    {
        $handler = new TimeoutHandler();

        $this->assertSame(TimeoutHandler::ACTION_THROW, $handler->getDefaultAction());
    }

    public function testConstructionWithAction(): void
    {
        $handler = new TimeoutHandler(TimeoutHandler::ACTION_REJECT);

        $this->assertSame(TimeoutHandler::ACTION_REJECT, $handler->getDefaultAction());
    }

    public function testRejectOnTimeout(): void
    {
        $handler = TimeoutHandler::rejectOnTimeout();

        $this->assertSame(TimeoutHandler::ACTION_REJECT, $handler->getDefaultAction());
    }

    public function testApproveOnTimeout(): void
    {
        $handler = TimeoutHandler::approveOnTimeout();

        $this->assertSame(TimeoutHandler::ACTION_APPROVE, $handler->getDefaultAction());
    }

    public function testThrowOnTimeout(): void
    {
        $handler = TimeoutHandler::throwOnTimeout();

        $this->assertSame(TimeoutHandler::ACTION_THROW, $handler->getDefaultAction());
    }

    public function testHandleTimeoutWithReject(): void
    {
        $handler = TimeoutHandler::rejectOnTimeout();
        $request = ApprovalRequest::custom('Test', [], 1);

        $result = $handler->handleTimeout($request);

        $this->assertTrue($result->isRejected());
        $this->assertTrue($result->getMetadataValue('timeout_rejected'));
    }

    public function testHandleTimeoutWithApprove(): void
    {
        $handler = TimeoutHandler::approveOnTimeout();
        $request = ApprovalRequest::custom('Test', [], 1);

        $result = $handler->handleTimeout($request);

        $this->assertTrue($result->isApproved());
    }

    public function testHandleTimeoutWithThrow(): void
    {
        $handler = TimeoutHandler::throwOnTimeout();
        $request = ApprovalRequest::custom('Test', [], 1);

        $this->expectException(TimeoutException::class);

        $handler->handleTimeout($request);
    }

    public function testOnTimeoutCallback(): void
    {
        $callbackInvoked = false;
        $callbackRequest = null;

        $handler = TimeoutHandler::rejectOnTimeout();
        $handler->onTimeout(function ($request) use (&$callbackInvoked, &$callbackRequest) {
            $callbackInvoked = true;
            $callbackRequest = $request;
        });

        $request = ApprovalRequest::custom('Test', [], 1);
        $handler->handleTimeout($request);

        $this->assertTrue($callbackInvoked);
        $this->assertNotNull($callbackRequest);
    }

    public function testSetCustomHandler(): void
    {
        $handler = new TimeoutHandler();
        $handler->setCustomHandler(function ($request) {
            return $request->approve()->withMetadata(['custom' => true]);
        });

        $request = ApprovalRequest::custom('Test', [], 1);
        $result = $handler->handleTimeout($request);

        $this->assertTrue($result->isApproved());
        $this->assertTrue($result->getMetadataValue('custom'));
    }

    public function testSetActionForType(): void
    {
        $handler = TimeoutHandler::throwOnTimeout();
        $handler->setActionForType(ApprovalRequest::TYPE_TOOL_EXECUTION, TimeoutHandler::ACTION_REJECT);

        $this->assertSame(
            TimeoutHandler::ACTION_REJECT,
            $handler->getActionForType(ApprovalRequest::TYPE_TOOL_EXECUTION)
        );
        $this->assertSame(
            TimeoutHandler::ACTION_THROW,
            $handler->getActionForType(ApprovalRequest::TYPE_CUSTOM)
        );
    }

    public function testSetDefaultAction(): void
    {
        $handler = new TimeoutHandler();

        $result = $handler->setDefaultAction(TimeoutHandler::ACTION_APPROVE);

        $this->assertSame($handler, $result);
        $this->assertSame(TimeoutHandler::ACTION_APPROVE, $handler->getDefaultAction());
    }

    public function testSetInvalidActionThrowsException(): void
    {
        $handler = new TimeoutHandler();

        $this->expectException(InvalidArgumentException::class);

        $handler->setDefaultAction('invalid_action');
    }

    public function testProcessExpiredRequests(): void
    {
        $handler = TimeoutHandler::rejectOnTimeout();
        $store = new InMemoryApprovalStore();

        // Add expired request
        $request = ApprovalRequest::custom('Test', [], 1);
        $store->save($request);
        sleep(2);

        $results = $handler->processExpiredRequests($store);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['request']->isRejected());
        $this->assertSame(TimeoutHandler::ACTION_REJECT, $results[0]['action']);
    }

    public function testProcessExpiredRequestsWithThrow(): void
    {
        $handler = TimeoutHandler::throwOnTimeout();
        $store = new InMemoryApprovalStore();

        $request = ApprovalRequest::custom('Test', [], 1);
        $store->save($request);
        sleep(2);

        $results = $handler->processExpiredRequests($store);

        $this->assertCount(1, $results);
        $this->assertFalse($results[0]['success']);
        $this->assertInstanceOf(TimeoutException::class, $results[0]['exception']);
    }

    public function testSetCheckInterval(): void
    {
        $handler = new TimeoutHandler();

        $result = $handler->setCheckInterval(500);

        $this->assertSame($handler, $result);
        $this->assertSame(500, $handler->getCheckInterval());
    }

    public function testSetCheckIntervalMinimum(): void
    {
        $handler = new TimeoutHandler();
        $handler->setCheckInterval(5);

        $this->assertSame(10, $handler->getCheckInterval());
    }

    public function testIsTimedOut(): void
    {
        $handler = new TimeoutHandler();

        $request = ApprovalRequest::custom('Test', [], 1);
        $this->assertFalse($handler->isTimedOut($request));

        sleep(2);
        $this->assertTrue($handler->isTimedOut($request));
    }

    public function testGetRemainingTime(): void
    {
        $handler = new TimeoutHandler();
        $request = ApprovalRequest::custom('Test', [], 10);

        $remaining = $handler->getRemainingTime($request);

        $this->assertGreaterThan(0, $remaining);
        $this->assertLessThanOrEqual(10, $remaining);
    }

    public function testCallbackActionTriggersCallback(): void
    {
        $callbackInvoked = false;

        $handler = new TimeoutHandler(TimeoutHandler::ACTION_CALLBACK);
        $handler->onTimeout(function ($request) use (&$callbackInvoked) {
            $callbackInvoked = true;
        });

        $request = ApprovalRequest::custom('Test', [], 1);
        $result = $handler->handleTimeout($request);

        $this->assertTrue($callbackInvoked);
        $this->assertTrue($result->isTimedOut());
    }
}
