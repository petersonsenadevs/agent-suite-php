<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\ReActStep;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReActStep value object.
 */
class ReActStepTest extends TestCase
{
    public function testCreateThoughtStep(): void
    {
        $step = ReActStep::thought(1, 'I need to search for information about PHP');

        $this->assertEquals(1, $step->getStepNumber());
        $this->assertEquals(ReActStep::TYPE_THOUGHT, $step->getType());
        $this->assertEquals('I need to search for information about PHP', $step->getThought());
        $this->assertTrue($step->isThought());
        $this->assertFalse($step->isAction());
        $this->assertFalse($step->isObservation());
        $this->assertFalse($step->isFinal());
    }

    public function testCreateActionStep(): void
    {
        $toolCall = $this->createMock(ToolCall::class);
        $toolCall->method('getName')->willReturn('search');
        $toolCall->method('toArray')->willReturn([
            'id' => 'call_123',
            'name' => 'search',
            'arguments' => ['query' => 'PHP'],
        ]);

        $step = ReActStep::action(2, [$toolCall], 'Let me search for this');

        $this->assertEquals(2, $step->getStepNumber());
        $this->assertEquals(ReActStep::TYPE_ACTION, $step->getType());
        $this->assertEquals('Let me search for this', $step->getThought());
        $this->assertCount(1, $step->getActions());
        $this->assertFalse($step->isThought());
        $this->assertTrue($step->isAction());
        $this->assertFalse($step->isFinal());
    }

    public function testCreateObservationStep(): void
    {
        $result = $this->createMock(ToolResult::class);
        $result->method('toArray')->willReturn([
            'tool_name' => 'search',
            'success' => true,
            'result' => 'PHP is a programming language',
        ]);

        $step = ReActStep::observation(3, [$result]);

        $this->assertEquals(3, $step->getStepNumber());
        $this->assertEquals(ReActStep::TYPE_OBSERVATION, $step->getType());
        $this->assertCount(1, $step->getObservations());
        $this->assertNull($step->getThought());
        $this->assertTrue($step->isObservation());
        $this->assertFalse($step->isFinal());
    }

    public function testCreateFinalStep(): void
    {
        $step = ReActStep::final(
            4,
            'PHP is a server-side scripting language.',
            'I now have enough information to answer',
            false
        );

        $this->assertEquals(4, $step->getStepNumber());
        $this->assertEquals(ReActStep::TYPE_FINAL, $step->getType());
        $this->assertEquals('PHP is a server-side scripting language.', $step->getAnswer());
        $this->assertEquals('I now have enough information to answer', $step->getThought());
        $this->assertTrue($step->isFinal());
        $this->assertFalse($step->reachedMaxSteps());
    }

    public function testFinalStepWithMaxStepsReached(): void
    {
        $step = ReActStep::final(
            5,
            'Partial answer due to step limit',
            null,
            true
        );

        $this->assertTrue($step->reachedMaxSteps());
        $this->assertTrue($step->getMetadataValue('reached_max_steps'));
    }

    public function testToArray(): void
    {
        $step = ReActStep::thought(1, 'Thinking about the problem');

        $array = $step->toArray();

        $this->assertEquals(1, $array['step_number']);
        $this->assertEquals('thought', $array['type']);
        $this->assertEquals('Thinking about the problem', $array['thought']);
        $this->assertFalse($array['is_final']);
    }

    public function testJsonSerialize(): void
    {
        $step = ReActStep::thought(1, 'Test thought');

        $json = json_encode($step);
        $data = json_decode($json, true);

        $this->assertEquals(1, $data['step_number']);
        $this->assertEquals('thought', $data['type']);
    }

    public function testToString(): void
    {
        $thoughtStep = ReActStep::thought(1, 'Thinking...');
        $this->assertStringContainsString('[Step 1] Thought:', (string) $thoughtStep);

        $finalStep = ReActStep::final(2, 'The answer is 42');
        $this->assertStringContainsString('[Step 2] Final:', (string) $finalStep);
    }

    public function testMetadata(): void
    {
        $step = ReActStep::thought(1, 'Test', ['custom_key' => 'custom_value']);

        $this->assertEquals('custom_value', $step->getMetadataValue('custom_key'));
        $this->assertNull($step->getMetadataValue('non_existent'));
        $this->assertEquals('default', $step->getMetadataValue('non_existent', 'default'));
    }
}
