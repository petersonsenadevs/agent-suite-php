<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Exceptions\TimeoutException;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\HumanLoop\CallbackApprovalHandler;
use AgentPHP\HumanLoop\InMemoryApprovalStore;
use AgentPHP\HumanLoop\TimeoutHandler;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\CallbackApprovalHandler
 */
class CallbackApprovalHandlerTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $handler = new CallbackApprovalHandler();

        $this->assertInstanceOf(HumanLoopInterface::class, $handler);
    }

    public function testConstruction(): void
    {
        $handler = new CallbackApprovalHandler();

        $this->assertTrue($handler->isBlocking());
        $this->assertSame(300, $handler->getTimeout());
    }

    public function testNonBlocking(): void
    {
        $requestReceived = null;
        $handler = CallbackApprovalHandler::nonBlocking(function ($request) use (&$requestReceived) {
            $requestReceived = $request;
        });

        $request = ApprovalRequest::custom('Test');

        $this->expectException(HumanApprovalException::class);

        try {
            $handler->requestApproval($request);
        } finally {
            $this->assertNotNull($requestReceived);
            $this->assertFalse($handler->isBlocking());
        }
    }

    public function testWithResolver(): void
    {
        $handler = CallbackApprovalHandler::withResolver(function ($request) {
            return true; // Always approve
        });

        $request = ApprovalRequest::custom('Test', [], 5);
        $result = $handler->requestApproval($request);

        $this->assertTrue($result);
    }

    public function testWithResolverReject(): void
    {
        $handler = CallbackApprovalHandler::withResolver(function ($request) {
            return false; // Always reject
        });

        $request = ApprovalRequest::custom('Test', [], 5);
        $result = $handler->requestApproval($request);

        $this->assertFalse($result);
    }

    public function testResolveApproved(): void
    {
        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        $result = $handler->resolveApproved($request->getId());

        $this->assertTrue($result);
        $this->assertTrue($handler->getResult($request->getId()));
    }

    public function testResolveRejected(): void
    {
        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        $result = $handler->resolveRejected($request->getId(), 'Not allowed');

        $this->assertTrue($result);
        $this->assertFalse($handler->getResult($request->getId()));
    }

    public function testResolveNonExistent(): void
    {
        $handler = new CallbackApprovalHandler();

        $this->assertFalse($handler->resolveApproved('nonexistent'));
        $this->assertFalse($handler->resolveRejected('nonexistent'));
    }

    public function testGetResult(): void
    {
        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        // Initially pending
        $this->assertNull($handler->getResult($request->getId()));

        // After approval
        $handler->resolveApproved($request->getId());
        $this->assertTrue($handler->getResult($request->getId()));
    }

    public function testIsResolved(): void
    {
        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        $this->assertFalse($handler->isResolved($request->getId()));

        $handler->resolveApproved($request->getId());
        $this->assertTrue($handler->isResolved($request->getId()));
    }

    public function testOnApprovalCallback(): void
    {
        $callbackInvoked = false;
        $callbackRequest = null;

        $handler = CallbackApprovalHandler::withResolver(fn ($r) => true);
        $handler->onApproval(function ($request) use (&$callbackInvoked, &$callbackRequest) {
            $callbackInvoked = true;
            $callbackRequest = $request;
        });

        $request = ApprovalRequest::custom('Test', [], 5);
        $handler->requestApproval($request);

        $this->assertTrue($callbackInvoked);
        $this->assertTrue($callbackRequest->isApproved());
    }

    public function testOnRejectionCallback(): void
    {
        $callbackInvoked = false;
        $callbackReason = null;

        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);
        $handler->onRejection(function ($request, $reason) use (&$callbackInvoked, &$callbackReason) {
            $callbackInvoked = true;
            $callbackReason = $reason;
        });

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        $handler->resolveRejected($request->getId(), 'Test reason');

        $this->assertTrue($callbackInvoked);
        $this->assertSame('Test reason', $callbackReason);
    }

    public function testOnRequestCallback(): void
    {
        $callbackInvoked = false;

        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);
        $handler->onRequest(function ($request) use (&$callbackInvoked) {
            $callbackInvoked = true;
        });

        $request = ApprovalRequest::custom('Test');

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
            // Expected
        }

        $this->assertTrue($callbackInvoked);
    }

    public function testSetResolver(): void
    {
        $handler = new CallbackApprovalHandler(null, null, 5);

        $result = $handler->setResolver(fn ($r) => true);

        $this->assertSame($handler, $result);

        $request = ApprovalRequest::custom('Test', [], 5);
        $this->assertTrue($handler->requestApproval($request));
    }

    public function testSetTimeout(): void
    {
        $handler = new CallbackApprovalHandler();

        $handler->setTimeout(600);

        $this->assertSame(600, $handler->getTimeout());
    }

    public function testSetBlocking(): void
    {
        $handler = new CallbackApprovalHandler();

        $result = $handler->setBlocking(false);

        $this->assertSame($handler, $result);
        $this->assertFalse($handler->isBlocking());
    }

    public function testSetPollInterval(): void
    {
        $handler = new CallbackApprovalHandler();

        $result = $handler->setPollInterval(200);

        $this->assertSame($handler, $result);
    }

    public function testGetStore(): void
    {
        $store = new InMemoryApprovalStore();
        $handler = new CallbackApprovalHandler($store);

        $this->assertSame($store, $handler->getStore());
    }

    public function testGetPendingRequests(): void
    {
        $handler = new CallbackApprovalHandler();
        $handler->setBlocking(false);

        $request1 = ApprovalRequest::custom('Test 1');
        $request2 = ApprovalRequest::custom('Test 2');

        try {
            $handler->requestApproval($request1);
        } catch (HumanApprovalException $e) {
        }

        try {
            $handler->requestApproval($request2);
        } catch (HumanApprovalException $e) {
        }

        $pending = $handler->getPendingRequests();

        $this->assertCount(2, $pending);
    }

    public function testProcessExpired(): void
    {
        $timeoutHandler = TimeoutHandler::rejectOnTimeout();
        $handler = new CallbackApprovalHandler(null, $timeoutHandler);
        $handler->setBlocking(false);

        $request = ApprovalRequest::custom('Test', [], 1);

        try {
            $handler->requestApproval($request);
        } catch (HumanApprovalException $e) {
        }

        sleep(2);

        $results = $handler->processExpired();

        $this->assertCount(1, $results);
    }

    public function testInvalidRequestTypeThrowsException(): void
    {
        $handler = new CallbackApprovalHandler();

        $this->expectException(InvalidArgumentException::class);

        $handler->requestApproval('not an ApprovalRequest');
    }

    public function testBlockingTimeout(): void
    {
        $handler = new CallbackApprovalHandler(null, null, 1);
        $handler->setResolver(fn ($r) => null); // Never resolve

        $request = ApprovalRequest::custom('Test', [], 1);

        $this->expectException(TimeoutException::class);

        $handler->requestApproval($request);
    }
}
