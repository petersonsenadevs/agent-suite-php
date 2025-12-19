<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ToolException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ToolException.
 */
class ToolExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(ToolException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new ToolException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new ToolException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(ToolException::CODE_TOOL, $exception->getCode());
        $this->assertNull($exception->getToolName());
    }

    public function testConstructorWithToolName(): void
    {
        $exception = new ToolException(
            'Test',
            ToolException::CODE_TOOL,
            null,
            [],
            'search_tool'
        );

        $this->assertEquals('search_tool', $exception->getToolName());
    }

    public function testNotFound(): void
    {
        $exception = ToolException::notFound('search_tool');

        $this->assertStringContainsString('Tool not found', $exception->getMessage());
        $this->assertStringContainsString('search_tool', $exception->getMessage());
        $this->assertEquals(ToolException::CODE_NOT_FOUND, $exception->getCode());
        $this->assertEquals('search_tool', $exception->getToolName());
    }

    public function testExecutionFailed(): void
    {
        $exception = ToolException::executionFailed('calculator', 'Division by zero');

        $this->assertStringContainsString('execution failed', $exception->getMessage());
        $this->assertStringContainsString('calculator', $exception->getMessage());
        $this->assertStringContainsString('Division by zero', $exception->getMessage());
        $this->assertEquals(ToolException::CODE_EXECUTION, $exception->getCode());
        $this->assertEquals('calculator', $exception->getToolName());
    }

    public function testInvalidParameters(): void
    {
        $errors = ['query' => 'Required field is missing'];
        $exception = ToolException::invalidParameters('search', $errors);

        $this->assertStringContainsString('Invalid parameters', $exception->getMessage());
        $this->assertEquals(ToolException::CODE_INVALID_PARAMETERS, $exception->getCode());
        $this->assertEquals('search', $exception->getToolName());
        $this->assertEquals($errors, $exception->getContextValue('errors'));
    }

    public function testDuplicate(): void
    {
        $exception = ToolException::duplicate('calculator');

        $this->assertStringContainsString('already registered', $exception->getMessage());
        $this->assertEquals(ToolException::CODE_DUPLICATE, $exception->getCode());
        $this->assertEquals('calculator', $exception->getToolName());
    }

    public function testToArrayIncludesToolName(): void
    {
        $exception = new ToolException(
            'Test',
            ToolException::CODE_TOOL,
            null,
            [],
            'my_tool'
        );

        $array = $exception->toArray();

        $this->assertEquals('my_tool', $array['tool_name']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(3000, ToolException::CODE_TOOL);
        $this->assertEquals(3001, ToolException::CODE_NOT_FOUND);
        $this->assertEquals(3002, ToolException::CODE_EXECUTION);
        $this->assertEquals(3003, ToolException::CODE_INVALID_PARAMETERS);
        $this->assertEquals(3004, ToolException::CODE_DUPLICATE);
    }
}
