<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Tools\ToolCall;

/**
 * Middleware for integrating human approval into the pipeline.
 *
 * This middleware intercepts tool calls and requests human approval
 * based on the configured policy before allowing execution.
 *
 * @package AgentPHP\HumanLoop
 */
class ApprovalMiddleware implements MiddlewareInterface
{
    /**
     * @var HumanLoopInterface The approval handler
     */
    private HumanLoopInterface $handler;

    /**
     * @var ApprovalPolicy The approval policy
     */
    private ApprovalPolicy $policy;

    /**
     * @var callable|null Pre-approval callback
     */
    private $beforeApproval = null;

    /**
     * @var callable|null Post-approval callback
     */
    private $afterApproval = null;

    /**
     * @var callable|null Rejection callback
     */
    private $onRejection = null;

    /**
     * @var bool Whether to throw on rejection
     */
    private bool $throwOnRejection = true;

    /**
     * @var bool Whether middleware is enabled
     */
    private bool $enabled = true;

    /**
     * Creates a new ApprovalMiddleware instance.
     *
     * @param HumanLoopInterface $handler The approval handler
     * @param ApprovalPolicy     $policy  The approval policy
     */
    public function __construct(HumanLoopInterface $handler, ApprovalPolicy $policy)
    {
        $this->handler = $handler;
        $this->policy = $policy;
    }

    /**
     * Creates middleware with default settings.
     *
     * @param array $blockedTools Tools requiring approval
     *
     * @return self
     */
    public static function create(array $blockedTools = []): self
    {
        return new self(
            ApprovalHandler::create(),
            ApprovalPolicy::blocklist($blockedTools)
        );
    }

    /**
     * Creates middleware that requires approval for all tools.
     *
     * @return self
     */
    public static function requireAll(): self
    {
        return new self(
            ApprovalHandler::create(),
            ApprovalPolicy::requireAll()
        );
    }

    /**
     * Creates middleware for testing (auto-approve).
     *
     * @return self
     */
    public static function testing(): self
    {
        return new self(
            ApprovalHandler::autoApprove(),
            ApprovalPolicy::requireAll()
        );
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        if (!$this->enabled) {
            return $next($request);
        }

        // Process the request through the pipeline
        $response = $next($request);

        // Check if response has tool calls that need approval
        if ($response->hasToolCalls()) {
            $response = $this->processToolCalls($request, $response);
        }

        return $response;
    }

    /**
     * Processes tool calls for approval.
     *
     * @param Request  $request  The original request
     * @param Response $response The response with tool calls
     *
     * @return Response The processed response
     */
    private function processToolCalls(Request $request, Response $response): Response
    {
        $toolCalls = $response->getToolCalls();
        $approvedCalls = [];

        foreach ($toolCalls as $toolCall) {
            if ($this->policy->requiresApproval($toolCall)) {
                $approved = $this->requestApprovalForToolCall($toolCall, $request);

                if ($approved) {
                    $approvedCalls[] = $toolCall;
                } else {
                    $this->handleRejection($toolCall);

                    if ($this->throwOnRejection) {
                        throw HumanApprovalException::rejected(
                            'middleware_' . $toolCall->getId(),
                            $toolCall->getName()
                        );
                    }
                }
            } else {
                $approvedCalls[] = $toolCall;
            }
        }

        // Return response with only approved tool calls
        if (count($approvedCalls) !== count($toolCalls)) {
            return Response::withTools($approvedCalls, $response->getContent(), $response->getModel());
        }

        return $response;
    }

    /**
     * Requests approval for a tool call.
     *
     * @param ToolCall $toolCall The tool call
     * @param Request  $request  The original request
     *
     * @return bool True if approved
     */
    private function requestApprovalForToolCall(ToolCall $toolCall, Request $request): bool
    {
        // Create approval request
        $approvalRequest = $this->policy->createApprovalRequest($toolCall, [
            'provider' => $request->getProvider(),
            'model' => $request->getModel(),
        ]);

        // Trigger before callback
        if ($this->beforeApproval !== null) {
            ($this->beforeApproval)($approvalRequest, $toolCall);
        }

        try {
            $approved = $this->handler->requestApproval($approvalRequest);

            // Trigger after callback
            if ($this->afterApproval !== null) {
                ($this->afterApproval)($approvalRequest, $approved);
            }

            return $approved;
        } catch (HumanApprovalException $e) {
            // Re-throw pending exceptions (non-blocking mode)
            if ($e->isPending()) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Handles a rejection.
     *
     * @param ToolCall $toolCall The rejected tool call
     *
     * @return void
     */
    private function handleRejection(ToolCall $toolCall): void
    {
        if ($this->onRejection !== null) {
            ($this->onRejection)($toolCall);
        }
    }

    /**
     * Sets callback for before approval.
     *
     * @param callable $callback Function(ApprovalRequest, ToolCall): void
     *
     * @return self
     */
    public function beforeApproval(callable $callback): self
    {
        $this->beforeApproval = $callback;

        return $this;
    }

    /**
     * Sets callback for after approval.
     *
     * @param callable $callback Function(ApprovalRequest, bool): void
     *
     * @return self
     */
    public function afterApproval(callable $callback): self
    {
        $this->afterApproval = $callback;

        return $this;
    }

    /**
     * Sets callback for rejection.
     *
     * @param callable $callback Function(ToolCall): void
     *
     * @return self
     */
    public function onRejection(callable $callback): self
    {
        $this->onRejection = $callback;

        return $this;
    }

    /**
     * Sets whether to throw on rejection.
     *
     * @param bool $throw Whether to throw
     *
     * @return self
     */
    public function setThrowOnRejection(bool $throw): self
    {
        $this->throwOnRejection = $throw;

        return $this;
    }

    /**
     * Enables the middleware.
     *
     * @return self
     */
    public function enable(): self
    {
        $this->enabled = true;

        return $this;
    }

    /**
     * Disables the middleware.
     *
     * @return self
     */
    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    /**
     * Checks if middleware is enabled.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Gets the handler.
     *
     * @return HumanLoopInterface
     */
    public function getHandler(): HumanLoopInterface
    {
        return $this->handler;
    }

    /**
     * Gets the policy.
     *
     * @return ApprovalPolicy
     */
    public function getPolicy(): ApprovalPolicy
    {
        return $this->policy;
    }

    /**
     * Sets the policy.
     *
     * @param ApprovalPolicy $policy The policy to set
     *
     * @return self
     */
    public function setPolicy(ApprovalPolicy $policy): self
    {
        $this->policy = $policy;

        return $this;
    }

    /**
     * Blocks a tool (adds to policy blocklist).
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function block(string $toolName): self
    {
        $this->policy->block($toolName);

        return $this;
    }

    /**
     * Allows a tool (adds to policy allowlist).
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function allow(string $toolName): self
    {
        $this->policy->allow($toolName);

        return $this;
    }
}
