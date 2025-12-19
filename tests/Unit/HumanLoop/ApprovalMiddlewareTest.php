<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Message;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\HumanLoop\ApprovalHandler;
use AgentPHP\HumanLoop\ApprovalMiddleware;
use AgentPHP\HumanLoop\ApprovalPolicy;
use AgentPHP\Tools\ToolCall;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\ApprovalMiddleware
 */
class ApprovalMiddlewareTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $middleware = ApprovalMiddleware::create();

        $this->assertInstanceOf(MiddlewareInterface::class, $middleware);
    }

    public function testCreate(): void
    {
        $middleware = ApprovalMiddleware::create(['dangerous_tool']);

        $this->assertInstanceOf(ApprovalMiddleware::class, $middleware);
        $this->assertTrue($middleware->getPolicy()->isBlocked('dangerous_tool'));
    }

    public function testRequireAll(): void
    {
        $middleware = ApprovalMiddleware::requireAll();

        $this->assertSame(ApprovalPolicy::MODE_ALL, $middleware->getPolicy()->getMode());
    }

    public function testTesting(): void
    {
        $middleware = ApprovalMiddleware::testing();

        // Testing mode auto-approves
        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $response = Response::withTools([$toolCall]);

        $result = $middleware->process($request, fn($r) => $response);

        // Should pass through (auto-approved)
        $this->assertCount(1, $result->getToolCalls());
    }

    public function testProcessWithoutToolCalls(): void
    {
        $middleware = ApprovalMiddleware::requireAll();

        $request = Request::fromString('Hello');
        $response = Response::text('Hi there');

        $result = $middleware->process($request, fn($r) => $response);

        $this->assertSame('Hi there', $result->getContent());
    }

    public function testProcessWithBlockedTool(): void
    {
        $middleware = ApprovalMiddleware::create(['dangerous_tool']);

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'dangerous_tool', []);
        $response = Response::withTools([$toolCall]);

        $this->expectException(HumanApprovalException::class);

        $middleware->process($request, fn($r) => $response);
    }

    public function testProcessWithAllowedTool(): void
    {
        $handler = ApprovalHandler::autoApprove();
        $policy = ApprovalPolicy::blocklist(['other_tool']);
        $middleware = new ApprovalMiddleware($handler, $policy);

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'safe_tool', []);
        $response = Response::withTools([$toolCall]);

        $result = $middleware->process($request, fn($r) => $response);

        $this->assertCount(1, $result->getToolCalls());
    }

    public function testProcessWithApprovedTool(): void
    {
        $handler = ApprovalHandler::autoApprove();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $response = Response::withTools([$toolCall]);

        $result = $middleware->process($request, fn($r) => $response);

        $this->assertCount(1, $result->getToolCalls());
    }

    public function testProcessWithRejectedTool(): void
    {
        $handler = ApprovalHandler::autoReject();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $response = Response::withTools([$toolCall]);

        $this->expectException(HumanApprovalException::class);

        $middleware->process($request, fn($r) => $response);
    }

    public function testProcessWithRejectedToolNoThrow(): void
    {
        $handler = ApprovalHandler::autoReject();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);
        $middleware->setThrowOnRejection(false);

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $response = Response::withTools([$toolCall]);

        $result = $middleware->process($request, fn($r) => $response);

        // Rejected tool should be filtered out
        $this->assertCount(0, $result->getToolCalls());
    }

    public function testBeforeApprovalCallback(): void
    {
        $callbackInvoked = false;
        $callbackToolCall = null;

        $handler = ApprovalHandler::autoApprove();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);
        $middleware->beforeApproval(function ($request, $toolCall) use (&$callbackInvoked, &$callbackToolCall) {
            $callbackInvoked = true;
            $callbackToolCall = $toolCall;
        });

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'test_tool', []);
        $response = Response::withTools([$toolCall]);

        $middleware->process($request, fn($r) => $response);

        $this->assertTrue($callbackInvoked);
        $this->assertSame('test_tool', $callbackToolCall->getName());
    }

    public function testAfterApprovalCallback(): void
    {
        $callbackInvoked = false;
        $callbackApproved = null;

        $handler = ApprovalHandler::autoApprove();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);
        $middleware->afterApproval(function ($request, $approved) use (&$callbackInvoked, &$callbackApproved) {
            $callbackInvoked = true;
            $callbackApproved = $approved;
        });

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'test_tool', []);
        $response = Response::withTools([$toolCall]);

        $middleware->process($request, fn($r) => $response);

        $this->assertTrue($callbackInvoked);
        $this->assertTrue($callbackApproved);
    }

    public function testOnRejectionCallback(): void
    {
        $callbackInvoked = false;
        $callbackToolCall = null;

        $handler = ApprovalHandler::autoReject();
        $policy = ApprovalPolicy::requireAll();
        $middleware = new ApprovalMiddleware($handler, $policy);
        $middleware->setThrowOnRejection(false);
        $middleware->onRejection(function ($toolCall) use (&$callbackInvoked, &$callbackToolCall) {
            $callbackInvoked = true;
            $callbackToolCall = $toolCall;
        });

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'test_tool', []);
        $response = Response::withTools([$toolCall]);

        $middleware->process($request, fn($r) => $response);

        $this->assertTrue($callbackInvoked);
        $this->assertSame('test_tool', $callbackToolCall->getName());
    }

    public function testEnable(): void
    {
        $middleware = ApprovalMiddleware::requireAll();
        $middleware->disable();

        $result = $middleware->enable();

        $this->assertSame($middleware, $result);
        $this->assertTrue($middleware->isEnabled());
    }

    public function testDisable(): void
    {
        $middleware = ApprovalMiddleware::requireAll();

        $result = $middleware->disable();

        $this->assertSame($middleware, $result);
        $this->assertFalse($middleware->isEnabled());
    }

    public function testDisabledMiddlewarePassesThrough(): void
    {
        $middleware = ApprovalMiddleware::requireAll();
        $middleware->disable();

        $request = Request::fromString('Hello');
        $toolCall = new ToolCall('call_1', 'dangerous_tool', []);
        $response = Response::withTools([$toolCall]);

        $result = $middleware->process($request, fn($r) => $response);

        // Should pass through without approval
        $this->assertCount(1, $result->getToolCalls());
    }

    public function testGetHandler(): void
    {
        $handler = ApprovalHandler::create();
        $policy = new ApprovalPolicy();
        $middleware = new ApprovalMiddleware($handler, $policy);

        $this->assertSame($handler, $middleware->getHandler());
    }

    public function testGetPolicy(): void
    {
        $handler = ApprovalHandler::create();
        $policy = new ApprovalPolicy();
        $middleware = new ApprovalMiddleware($handler, $policy);

        $this->assertSame($policy, $middleware->getPolicy());
    }

    public function testSetPolicy(): void
    {
        $middleware = ApprovalMiddleware::create();
        $newPolicy = ApprovalPolicy::requireAll();

        $result = $middleware->setPolicy($newPolicy);

        $this->assertSame($middleware, $result);
        $this->assertSame($newPolicy, $middleware->getPolicy());
    }

    public function testBlock(): void
    {
        $middleware = ApprovalMiddleware::create();

        $result = $middleware->block('dangerous_tool');

        $this->assertSame($middleware, $result);
        $this->assertTrue($middleware->getPolicy()->isBlocked('dangerous_tool'));
    }

    public function testAllow(): void
    {
        $middleware = ApprovalMiddleware::create();
        $middleware->getPolicy()->setMode(ApprovalPolicy::MODE_ALLOWLIST);

        $result = $middleware->allow('safe_tool');

        $this->assertSame($middleware, $result);
        $this->assertTrue($middleware->getPolicy()->isAllowed('safe_tool'));
    }

    public function testMultipleToolCallsPartialApproval(): void
    {
        $handler = ApprovalHandler::autoApprove();
        $policy = ApprovalPolicy::blocklist(['blocked_tool']);
        $middleware = new ApprovalMiddleware($handler, $policy);

        $request = Request::fromString('Hello');
        $approvedCall = new ToolCall('call_1', 'safe_tool', []);
        $blockedCall = new ToolCall('call_2', 'blocked_tool', []);
        $response = Response::withTools([$approvedCall, $blockedCall]);

        // Auto-approve will approve the blocked tool
        $result = $middleware->process($request, fn($r) => $response);

        // Both should be approved since we use autoApprove
        $this->assertCount(2, $result->getToolCalls());
    }
}
