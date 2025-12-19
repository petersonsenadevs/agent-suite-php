<?php

declare(strict_types=1);

namespace AgentPHP\HumanLoop;

use AgentPHP\Tools\ToolCall;

/**
 * Defines policies for when approval is required.
 *
 * ApprovalPolicy provides a flexible rule system for determining
 * which operations require human approval.
 *
 * @package AgentPHP\HumanLoop
 */
class ApprovalPolicy
{
    /**
     * Policy mode constants.
     */
    public const MODE_ALLOWLIST = 'allowlist';
    public const MODE_BLOCKLIST = 'blocklist';
    public const MODE_ALL = 'all';
    public const MODE_NONE = 'none';

    /**
     * @var string Current policy mode
     */
    private string $mode = self::MODE_BLOCKLIST;

    /**
     * @var array Tools that require approval (blocklist mode)
     */
    private array $blockedTools = [];

    /**
     * @var array Tools that don't require approval (allowlist mode)
     */
    private array $allowedTools = [];

    /**
     * @var array Custom rules for determining approval
     */
    private array $rules = [];

    /**
     * @var int Default timeout for approval requests
     */
    private int $defaultTimeout = 300;

    /**
     * @var array Per-tool timeout overrides
     */
    private array $toolTimeouts = [];

    /**
     * @var callable|null Custom approval checker
     */
    private $customChecker = null;

    /**
     * Creates a new ApprovalPolicy instance.
     *
     * @param string $mode The policy mode
     */
    public function __construct(string $mode = self::MODE_BLOCKLIST)
    {
        $this->mode = $mode;
    }

    /**
     * Creates a policy that requires approval for all operations.
     *
     * @return self
     */
    public static function requireAll(): self
    {
        return new self(self::MODE_ALL);
    }

    /**
     * Creates a policy that requires no approvals.
     *
     * @return self
     */
    public static function requireNone(): self
    {
        return new self(self::MODE_NONE);
    }

    /**
     * Creates a policy with a blocklist of tools requiring approval.
     *
     * @param array $tools Tools that require approval
     *
     * @return self
     */
    public static function blocklist(array $tools): self
    {
        $policy = new self(self::MODE_BLOCKLIST);
        $policy->blockedTools = $tools;

        return $policy;
    }

    /**
     * Creates a policy with an allowlist of tools not requiring approval.
     *
     * @param array $tools Tools that don't require approval
     *
     * @return self
     */
    public static function allowlist(array $tools): self
    {
        $policy = new self(self::MODE_ALLOWLIST);
        $policy->allowedTools = $tools;

        return $policy;
    }

    /**
     * Checks if approval is required for a tool call.
     *
     * @param ToolCall $toolCall The tool call to check
     *
     * @return bool True if approval is required
     */
    public function requiresApproval(ToolCall $toolCall): bool
    {
        // Use custom checker if set
        if ($this->customChecker !== null) {
            return ($this->customChecker)($toolCall);
        }

        // Check custom rules first
        foreach ($this->rules as $rule) {
            $result = $rule($toolCall);
            if ($result !== null) {
                return $result;
            }
        }

        // Apply mode-based logic
        switch ($this->mode) {
            case self::MODE_ALL:
                return true;

            case self::MODE_NONE:
                return false;

            case self::MODE_BLOCKLIST:
                return $this->isBlocked($toolCall->getName());

            case self::MODE_ALLOWLIST:
                return !$this->isAllowed($toolCall->getName());

            default:
                return false;
        }
    }

    /**
     * Checks if approval is required for a tool by name.
     *
     * @param string $toolName The tool name
     * @param array  $arguments Optional arguments for rule evaluation
     *
     * @return bool
     */
    public function requiresApprovalForTool(string $toolName, array $arguments = []): bool
    {
        $toolCall = new ToolCall(
            'policy_check_' . uniqid(),
            $toolName,
            $arguments
        );

        return $this->requiresApproval($toolCall);
    }

    /**
     * Adds a tool to the blocklist.
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function block(string $toolName): self
    {
        if (!in_array($toolName, $this->blockedTools, true)) {
            $this->blockedTools[] = $toolName;
        }

        return $this;
    }

    /**
     * Adds multiple tools to the blocklist.
     *
     * @param array $toolNames The tool names
     *
     * @return self
     */
    public function blockMany(array $toolNames): self
    {
        foreach ($toolNames as $name) {
            $this->block($name);
        }

        return $this;
    }

    /**
     * Removes a tool from the blocklist.
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function unblock(string $toolName): self
    {
        $this->blockedTools = array_values(array_filter(
            $this->blockedTools,
            fn($name) => $name !== $toolName
        ));

        return $this;
    }

    /**
     * Adds a tool to the allowlist.
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function allow(string $toolName): self
    {
        if (!in_array($toolName, $this->allowedTools, true)) {
            $this->allowedTools[] = $toolName;
        }

        return $this;
    }

    /**
     * Adds multiple tools to the allowlist.
     *
     * @param array $toolNames The tool names
     *
     * @return self
     */
    public function allowMany(array $toolNames): self
    {
        foreach ($toolNames as $name) {
            $this->allow($name);
        }

        return $this;
    }

    /**
     * Removes a tool from the allowlist.
     *
     * @param string $toolName The tool name
     *
     * @return self
     */
    public function disallow(string $toolName): self
    {
        $this->allowedTools = array_values(array_filter(
            $this->allowedTools,
            fn($name) => $name !== $toolName
        ));

        return $this;
    }

    /**
     * Adds a custom rule for approval checking.
     *
     * Rules are evaluated in order. Return true to require approval,
     * false to not require, or null to continue to next rule.
     *
     * @param callable $rule Function(ToolCall): ?bool
     *
     * @return self
     */
    public function addRule(callable $rule): self
    {
        $this->rules[] = $rule;

        return $this;
    }

    /**
     * Clears all custom rules.
     *
     * @return self
     */
    public function clearRules(): self
    {
        $this->rules = [];

        return $this;
    }

    /**
     * Sets a custom approval checker.
     *
     * @param callable $checker Function(ToolCall): bool
     *
     * @return self
     */
    public function setCustomChecker(callable $checker): self
    {
        $this->customChecker = $checker;

        return $this;
    }

    /**
     * Sets the policy mode.
     *
     * @param string $mode The policy mode
     *
     * @return self
     */
    public function setMode(string $mode): self
    {
        $validModes = [
            self::MODE_ALLOWLIST,
            self::MODE_BLOCKLIST,
            self::MODE_ALL,
            self::MODE_NONE,
        ];

        if (!in_array($mode, $validModes, true)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid policy mode: %s', $mode)
            );
        }

        $this->mode = $mode;

        return $this;
    }

    /**
     * Gets the current policy mode.
     *
     * @return string
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Sets the default timeout.
     *
     * @param int $seconds Timeout in seconds
     *
     * @return self
     */
    public function setDefaultTimeout(int $seconds): self
    {
        $this->defaultTimeout = max(1, $seconds);

        return $this;
    }

    /**
     * Gets the default timeout.
     *
     * @return int
     */
    public function getDefaultTimeout(): int
    {
        return $this->defaultTimeout;
    }

    /**
     * Sets timeout for a specific tool.
     *
     * @param string $toolName The tool name
     * @param int    $seconds  Timeout in seconds
     *
     * @return self
     */
    public function setToolTimeout(string $toolName, int $seconds): self
    {
        $this->toolTimeouts[$toolName] = max(1, $seconds);

        return $this;
    }

    /**
     * Gets timeout for a tool.
     *
     * @param string $toolName The tool name
     *
     * @return int
     */
    public function getTimeoutForTool(string $toolName): int
    {
        return $this->toolTimeouts[$toolName] ?? $this->defaultTimeout;
    }

    /**
     * Gets the blocklist.
     *
     * @return array
     */
    public function getBlockedTools(): array
    {
        return $this->blockedTools;
    }

    /**
     * Gets the allowlist.
     *
     * @return array
     */
    public function getAllowedTools(): array
    {
        return $this->allowedTools;
    }

    /**
     * Checks if a tool is blocked.
     *
     * @param string $toolName The tool name
     *
     * @return bool
     */
    public function isBlocked(string $toolName): bool
    {
        foreach ($this->blockedTools as $blocked) {
            if ($this->matchesPattern($toolName, $blocked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks if a tool is allowed.
     *
     * @param string $toolName The tool name
     *
     * @return bool
     */
    public function isAllowed(string $toolName): bool
    {
        foreach ($this->allowedTools as $allowed) {
            if ($this->matchesPattern($toolName, $allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Creates an approval request for a tool call.
     *
     * @param ToolCall $toolCall The tool call
     * @param array    $metadata Additional metadata
     *
     * @return ApprovalRequest
     */
    public function createApprovalRequest(ToolCall $toolCall, array $metadata = []): ApprovalRequest
    {
        $timeout = $this->getTimeoutForTool($toolCall->getName());

        return ApprovalRequest::forToolExecution(
            $toolCall,
            null,
            $timeout,
            $metadata
        );
    }

    /**
     * Matches a tool name against a pattern.
     *
     * Supports wildcard patterns (e.g., "file_*", "*_delete").
     *
     * @param string $toolName The tool name
     * @param string $pattern  The pattern to match
     *
     * @return bool
     */
    private function matchesPattern(string $toolName, string $pattern): bool
    {
        // Exact match
        if ($toolName === $pattern) {
            return true;
        }

        // Wildcard match
        if (strpos($pattern, '*') !== false) {
            // Split pattern by wildcard, quote each part, then join with .*
            $parts = explode('*', $pattern);
            $quotedParts = array_map(fn($part) => preg_quote($part, '/'), $parts);
            $regex = '/^' . implode('.*', $quotedParts) . '$/';
            return (bool) preg_match($regex, $toolName);
        }

        return false;
    }
}
