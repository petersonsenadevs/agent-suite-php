<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use Exception;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AgentException.
 */
class AgentExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(AgentException::class));
    }

    public function testExtendsException(): void
    {
        $exception = new AgentException('Test');
        $this->assertInstanceOf(Exception::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new AgentException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(AgentException::CODE_GENERIC, $exception->getCode());
        $this->assertNull($exception->getPrevious());
        $this->assertEquals([], $exception->getContext());
    }

    public function testConstructorWithAllParameters(): void
    {
        $previous = new Exception('Previous');
        $context = ['key' => 'value'];
        $exception = new AgentException('Test', 1234, $previous, $context);

        $this->assertEquals('Test', $exception->getMessage());
        $this->assertEquals(1234, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
        $this->assertEquals($context, $exception->getContext());
    }

    public function testGetContext(): void
    {
        $context = ['key1' => 'value1', 'key2' => 'value2'];
        $exception = new AgentException('Test', 1000, null, $context);

        $this->assertEquals($context, $exception->getContext());
    }

    public function testSetContext(): void
    {
        $exception = new AgentException('Test');
        $context = ['key' => 'value'];

        $result = $exception->setContext($context);

        $this->assertSame($exception, $result);
        $this->assertEquals($context, $exception->getContext());
    }

    public function testAddContext(): void
    {
        $exception = new AgentException('Test', 1000, null, ['initial' => 'value']);

        $result = $exception->addContext('new_key', 'new_value');

        $this->assertSame($exception, $result);
        $this->assertEquals([
            'initial' => 'value',
            'new_key' => 'new_value',
        ], $exception->getContext());
    }

    public function testHasContext(): void
    {
        $exception = new AgentException('Test', 1000, null, ['exists' => 'value']);

        $this->assertTrue($exception->hasContext('exists'));
        $this->assertFalse($exception->hasContext('not_exists'));
    }

    public function testGetContextValue(): void
    {
        $exception = new AgentException('Test', 1000, null, ['key' => 'value']);

        $this->assertEquals('value', $exception->getContextValue('key'));
        $this->assertNull($exception->getContextValue('not_exists'));
        $this->assertEquals('default', $exception->getContextValue('not_exists', 'default'));
    }

    public function testWithContext(): void
    {
        $context = ['key' => 'value'];
        $exception = AgentException::withContext('Test message', $context);

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals($context, $exception->getContext());
        $this->assertEquals(AgentException::CODE_GENERIC, $exception->getCode());
    }

    public function testWithContextAndPrevious(): void
    {
        $previous = new Exception('Previous');
        $exception = AgentException::withContext('Test', ['key' => 'value'], $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testToArray(): void
    {
        $exception = new AgentException('Test message', 1234, null, ['key' => 'value']);

        $array = $exception->toArray();

        $this->assertEquals(AgentException::class, $array['type']);
        $this->assertEquals('Test message', $array['message']);
        $this->assertEquals(1234, $array['code']);
        $this->assertArrayHasKey('file', $array);
        $this->assertArrayHasKey('line', $array);
        $this->assertEquals(['key' => 'value'], $array['context']);
        $this->assertNull($array['previous']);
    }

    public function testToArrayWithPrevious(): void
    {
        $previous = new Exception('Previous message', 999);
        $exception = new AgentException('Test', 1000, $previous);

        $array = $exception->toArray();

        $this->assertNotNull($array['previous']);
        $this->assertEquals(Exception::class, $array['previous']['type']);
        $this->assertEquals('Previous message', $array['previous']['message']);
        $this->assertEquals(999, $array['previous']['code']);
    }

    public function testDefaultErrorCode(): void
    {
        $this->assertEquals(1000, AgentException::CODE_GENERIC);
    }
}
