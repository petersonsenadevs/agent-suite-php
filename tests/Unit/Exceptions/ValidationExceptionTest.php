<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Exceptions;

use AgentPHP\Exceptions\AgentException;
use AgentPHP\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ValidationException.
 */
class ValidationExceptionTest extends TestCase
{
    public function testExceptionExists(): void
    {
        $this->assertTrue(class_exists(ValidationException::class));
    }

    public function testExtendsAgentException(): void
    {
        $exception = new ValidationException('Test');
        $this->assertInstanceOf(AgentException::class, $exception);
    }

    public function testConstructorWithDefaultValues(): void
    {
        $exception = new ValidationException('Test message');

        $this->assertEquals('Test message', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_VALIDATION, $exception->getCode());
        $this->assertNull($exception->getField());
        $this->assertEquals([], $exception->getErrors());
    }

    public function testConstructorWithAllParameters(): void
    {
        $errors = ['field1' => ['Error 1', 'Error 2']];
        $exception = new ValidationException(
            'Test',
            ValidationException::CODE_REQUIRED,
            null,
            [],
            'field1',
            $errors
        );

        $this->assertEquals('field1', $exception->getField());
        $this->assertEquals($errors, $exception->getErrors());
    }

    public function testRequired(): void
    {
        $exception = ValidationException::required('username');

        $this->assertStringContainsString('Required field', $exception->getMessage());
        $this->assertStringContainsString('username', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_REQUIRED, $exception->getCode());
        $this->assertEquals('username', $exception->getField());
        $this->assertArrayHasKey('username', $exception->getErrors());
    }

    public function testInvalidType(): void
    {
        $exception = ValidationException::invalidType('age', 'integer', 'string');

        $this->assertStringContainsString('Invalid type', $exception->getMessage());
        $this->assertStringContainsString('age', $exception->getMessage());
        $this->assertStringContainsString('integer', $exception->getMessage());
        $this->assertStringContainsString('string', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_INVALID_TYPE, $exception->getCode());
        $this->assertEquals('age', $exception->getField());
    }

    public function testInvalidFormat(): void
    {
        $exception = ValidationException::invalidFormat('email', 'email address');

        $this->assertStringContainsString('Invalid format', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_INVALID_FORMAT, $exception->getCode());
        $this->assertEquals('email', $exception->getField());
    }

    public function testOutOfRangeWithMinAndMax(): void
    {
        $exception = ValidationException::outOfRange('age', 150, 0, 120);

        $this->assertStringContainsString('out of range', $exception->getMessage());
        $this->assertStringContainsString('0 to 120', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_OUT_OF_RANGE, $exception->getCode());
        $this->assertEquals('age', $exception->getField());
    }

    public function testOutOfRangeWithMinOnly(): void
    {
        $exception = ValidationException::outOfRange('count', -5, 0);

        $this->assertStringContainsString('at least 0', $exception->getMessage());
    }

    public function testOutOfRangeWithMaxOnly(): void
    {
        $exception = ValidationException::outOfRange('count', 150, null, 100);

        $this->assertStringContainsString('at most 100', $exception->getMessage());
    }

    public function testWithErrors(): void
    {
        $errors = [
            'username' => ['Username is required.'],
            'email' => ['Invalid email format.', 'Email already exists.'],
        ];

        $exception = ValidationException::withErrors($errors);

        $this->assertStringContainsString('2 field(s)', $exception->getMessage());
        $this->assertEquals(ValidationException::CODE_VALIDATION, $exception->getCode());
        $this->assertNull($exception->getField());
        $this->assertEquals($errors, $exception->getErrors());
    }

    public function testToArrayIncludesValidationData(): void
    {
        $errors = ['field' => ['Error']];
        $exception = new ValidationException(
            'Test',
            ValidationException::CODE_VALIDATION,
            null,
            [],
            'field',
            $errors
        );

        $array = $exception->toArray();

        $this->assertEquals('field', $array['field']);
        $this->assertEquals($errors, $array['errors']);
    }

    public function testErrorCodes(): void
    {
        $this->assertEquals(4000, ValidationException::CODE_VALIDATION);
        $this->assertEquals(4001, ValidationException::CODE_REQUIRED);
        $this->assertEquals(4002, ValidationException::CODE_INVALID_TYPE);
        $this->assertEquals(4003, ValidationException::CODE_INVALID_FORMAT);
        $this->assertEquals(4004, ValidationException::CODE_OUT_OF_RANGE);
    }
}
