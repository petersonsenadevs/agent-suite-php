<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\HumanLoop;

use AgentPHP\HumanLoop\ApprovalPolicy;
use AgentPHP\HumanLoop\ApprovalRequest;
use AgentPHP\Tools\ToolCall;
use InvalidArgumentException;

use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\HumanLoop\ApprovalPolicy
 */
class ApprovalPolicyTest extends TestCase
{
    public function testConstruction(): void
    {
        $policy = new ApprovalPolicy();

        $this->assertSame(ApprovalPolicy::MODE_BLOCKLIST, $policy->getMode());
    }

    public function testConstructionWithMode(): void
    {
        $policy = new ApprovalPolicy(ApprovalPolicy::MODE_ALL);

        $this->assertSame(ApprovalPolicy::MODE_ALL, $policy->getMode());
    }

    public function testRequireAll(): void
    {
        $policy = ApprovalPolicy::requireAll();

        $this->assertSame(ApprovalPolicy::MODE_ALL, $policy->getMode());

        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $this->assertTrue($policy->requiresApproval($toolCall));
    }

    public function testRequireNone(): void
    {
        $policy = ApprovalPolicy::requireNone();

        $this->assertSame(ApprovalPolicy::MODE_NONE, $policy->getMode());

        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $this->assertFalse($policy->requiresApproval($toolCall));
    }

    public function testBlocklist(): void
    {
        $policy = ApprovalPolicy::blocklist(['dangerous_tool', 'delete_file']);

        $dangerous = new ToolCall('call_1', 'dangerous_tool', []);
        $safe = new ToolCall('call_2', 'safe_tool', []);

        $this->assertTrue($policy->requiresApproval($dangerous));
        $this->assertFalse($policy->requiresApproval($safe));
    }

    public function testAllowlist(): void
    {
        $policy = ApprovalPolicy::allowlist(['safe_tool', 'read_file']);

        $safe = new ToolCall('call_1', 'safe_tool', []);
        $other = new ToolCall('call_2', 'other_tool', []);

        $this->assertFalse($policy->requiresApproval($safe));
        $this->assertTrue($policy->requiresApproval($other));
    }

    public function testBlock(): void
    {
        $policy = new ApprovalPolicy();

        $result = $policy->block('dangerous_tool');

        $this->assertSame($policy, $result);
        $this->assertTrue($policy->isBlocked('dangerous_tool'));
    }

    public function testBlockMany(): void
    {
        $policy = new ApprovalPolicy();
        $policy->blockMany(['tool1', 'tool2', 'tool3']);

        $this->assertTrue($policy->isBlocked('tool1'));
        $this->assertTrue($policy->isBlocked('tool2'));
        $this->assertTrue($policy->isBlocked('tool3'));
    }

    public function testUnblock(): void
    {
        $policy = ApprovalPolicy::blocklist(['tool1', 'tool2']);

        $policy->unblock('tool1');

        $this->assertFalse($policy->isBlocked('tool1'));
        $this->assertTrue($policy->isBlocked('tool2'));
    }

    public function testAllow(): void
    {
        $policy = new ApprovalPolicy(ApprovalPolicy::MODE_ALLOWLIST);

        $result = $policy->allow('safe_tool');

        $this->assertSame($policy, $result);
        $this->assertTrue($policy->isAllowed('safe_tool'));
    }

    public function testAllowMany(): void
    {
        $policy = new ApprovalPolicy(ApprovalPolicy::MODE_ALLOWLIST);
        $policy->allowMany(['tool1', 'tool2', 'tool3']);

        $this->assertTrue($policy->isAllowed('tool1'));
        $this->assertTrue($policy->isAllowed('tool2'));
        $this->assertTrue($policy->isAllowed('tool3'));
    }

    public function testDisallow(): void
    {
        $policy = ApprovalPolicy::allowlist(['tool1', 'tool2']);

        $policy->disallow('tool1');

        $this->assertFalse($policy->isAllowed('tool1'));
        $this->assertTrue($policy->isAllowed('tool2'));
    }

    public function testAddRule(): void
    {
        $policy = new ApprovalPolicy();
        $policy->addRule(function (ToolCall $toolCall) {
            // Require approval for any tool with 'delete' in the name
            if (strpos($toolCall->getName(), 'delete') !== false) {
                return true;
            }
            // Continue to next rule
        });

        $delete = new ToolCall('call_1', 'delete_user', []);
        $create = new ToolCall('call_2', 'create_user', []);

        $this->assertTrue($policy->requiresApproval($delete));
        $this->assertFalse($policy->requiresApproval($create));
    }

    public function testClearRules(): void
    {
        $policy = new ApprovalPolicy();
        $policy->addRule(fn ($tc) => true);
        $policy->addRule(fn ($tc) => true);

        $policy->clearRules();

        $toolCall = new ToolCall('call_1', 'any_tool', []);
        $this->assertFalse($policy->requiresApproval($toolCall));
    }

    public function testSetCustomChecker(): void
    {
        $policy = new ApprovalPolicy();
        $policy->setCustomChecker(function (ToolCall $toolCall) {
            return $toolCall->getName() === 'needs_approval';
        });

        $needs = new ToolCall('call_1', 'needs_approval', []);
        $safe = new ToolCall('call_2', 'safe', []);

        $this->assertTrue($policy->requiresApproval($needs));
        $this->assertFalse($policy->requiresApproval($safe));
    }

    public function testSetMode(): void
    {
        $policy = new ApprovalPolicy();

        $result = $policy->setMode(ApprovalPolicy::MODE_ALL);

        $this->assertSame($policy, $result);
        $this->assertSame(ApprovalPolicy::MODE_ALL, $policy->getMode());
    }

    public function testSetInvalidModeThrowsException(): void
    {
        $policy = new ApprovalPolicy();

        $this->expectException(InvalidArgumentException::class);
        $this->expectException(InvalidArgumentException::class);

        $policy->setMode('invalid_mode');
    }

    public function testSetDefaultTimeout(): void
    {
        $policy = new ApprovalPolicy();

        $result = $policy->setDefaultTimeout(600);

        $this->assertSame($policy, $result);
        $this->assertSame(600, $policy->getDefaultTimeout());
    }

    public function testSetToolTimeout(): void
    {
        $policy = new ApprovalPolicy();

        $policy->setToolTimeout('important_tool', 900);

        $this->assertSame(900, $policy->getTimeoutForTool('important_tool'));
        $this->assertSame(300, $policy->getTimeoutForTool('other_tool'));
    }

    public function testGetBlockedTools(): void
    {
        $policy = ApprovalPolicy::blocklist(['tool1', 'tool2']);

        $blocked = $policy->getBlockedTools();

        $this->assertCount(2, $blocked);
        $this->assertContains('tool1', $blocked);
        $this->assertContains('tool2', $blocked);
    }

    public function testGetAllowedTools(): void
    {
        $policy = ApprovalPolicy::allowlist(['tool1', 'tool2']);

        $allowed = $policy->getAllowedTools();

        $this->assertCount(2, $allowed);
        $this->assertContains('tool1', $allowed);
        $this->assertContains('tool2', $allowed);
    }

    public function testWildcardPatternMatching(): void
    {
        $policy = ApprovalPolicy::blocklist(['file_*', '*_delete']);

        $this->assertTrue($policy->isBlocked('file_read'));
        $this->assertTrue($policy->isBlocked('file_write'));
        $this->assertTrue($policy->isBlocked('user_delete'));
        $this->assertTrue($policy->isBlocked('record_delete'));
        $this->assertFalse($policy->isBlocked('other_tool'));
    }

    public function testRequiresApprovalForTool(): void
    {
        $policy = ApprovalPolicy::blocklist(['dangerous_tool']);

        $this->assertTrue($policy->requiresApprovalForTool('dangerous_tool'));
        $this->assertFalse($policy->requiresApprovalForTool('safe_tool'));
    }

    public function testCreateApprovalRequest(): void
    {
        $policy = new ApprovalPolicy();
        $policy->setToolTimeout('special_tool', 600);

        $toolCall = new ToolCall('call_1', 'special_tool', ['arg' => 'value']);
        $request = $policy->createApprovalRequest($toolCall, ['extra' => 'data']);

        $this->assertInstanceOf(ApprovalRequest::class, $request);
        $this->assertSame(ApprovalRequest::TYPE_TOOL_EXECUTION, $request->getType());
        $this->assertSame(600, $request->getTimeout());
        $this->assertSame('data', $request->getMetadataValue('extra'));
    }

    public function testRulesEvaluatedInOrder(): void
    {
        $policy = new ApprovalPolicy();

        // First rule: approve tools starting with 'safe_'
        $policy->addRule(function (ToolCall $tc) {
            if (strpos($tc->getName(), 'safe_') === 0) {
                return false;
            }
        });

        // Second rule: block tools starting with 'safe_danger'
        $policy->addRule(function (ToolCall $tc) {
            if (strpos($tc->getName(), 'safe_danger') === 0) {
                return true;
            }
        });

        // First rule wins because it's evaluated first
        $tool = new ToolCall('call_1', 'safe_danger_tool', []);
        $this->assertFalse($policy->requiresApproval($tool));
    }
}
