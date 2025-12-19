<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ValidationException;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolValidator
 */
class ToolValidatorTest extends TestCase
{
    private ToolValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ToolValidator();
    }

    private function createToolWithSchema(array $schema): ToolInterface
    {
        return new class($schema) extends AbstractTool {
            public function __construct(array $schema)
            {
                $this->name = 'test_tool';
                $this->description = 'Test tool';
                $this->parameters = $schema;
            }

            protected function handle(array $arguments)
            {
                return null;
            }
        };
    }

    public function testValidateValidArguments(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string'],
            ],
            'required' => ['query'],
        ]);

        $result = $this->validator->validate($tool, ['query' => 'test']);

        $this->assertTrue($result);
    }

    public function testValidateEmptySchema(): void
    {
        $tool = $this->createToolWithSchema([]);

        $result = $this->validator->validate($tool, ['anything' => 'goes']);

        $this->assertTrue($result);
    }

    public function testValidateMissingRequiredField(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string'],
            ],
            'required' => ['query'],
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Missing required field');

        $this->validator->validate($tool, []);
    }

    public function testValidateInvalidType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'count' => ['type' => 'integer'],
            ],
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('expected type integer');

        $this->validator->validate($tool, ['count' => 'not an int']);
    }

    public function testValidateStringType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['name' => 'John']));
    }

    public function testValidateIntegerType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'age' => ['type' => 'integer'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['age' => 25]));
    }

    public function testValidateNumberType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'price' => ['type' => 'number'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['price' => 19.99]));
        $this->assertTrue($this->validator->validate($tool, ['price' => 20]));
    }

    public function testValidateBooleanType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'active' => ['type' => 'boolean'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['active' => true]));
        $this->assertTrue($this->validator->validate($tool, ['active' => false]));
    }

    public function testValidateArrayType(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['tags' => ['a', 'b', 'c']]));
    }

    public function testValidateEnum(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'status' => [
                    'type' => 'string',
                    'enum' => ['active', 'inactive', 'pending'],
                ],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['status' => 'active']));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be one of');

        $this->validator->validate($tool, ['status' => 'invalid']);
    }

    public function testValidateMinLength(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'password' => ['type' => 'string', 'minLength' => 8],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['password' => 'longpassword']));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at least 8 characters');

        $this->validator->validate($tool, ['password' => 'short']);
    }

    public function testValidateMaxLength(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string', 'maxLength' => 5],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['code' => 'ABC']));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at most 5 characters');

        $this->validator->validate($tool, ['code' => 'TOOLONG']);
    }

    public function testValidateMinimum(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'age' => ['type' => 'integer', 'minimum' => 18],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['age' => 21]));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at least 18');

        $this->validator->validate($tool, ['age' => 16]);
    }

    public function testValidateMaximum(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'quantity' => ['type' => 'integer', 'maximum' => 100],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['quantity' => 50]));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at most 100');

        $this->validator->validate($tool, ['quantity' => 150]);
    }

    public function testValidatePattern(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'zipcode' => ['type' => 'string', 'pattern' => '^\d{5}$'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['zipcode' => '12345']));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must match pattern');

        $this->validator->validate($tool, ['zipcode' => 'invalid']);
    }

    public function testValidateMinItems(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'items' => ['type' => 'array', 'minItems' => 2],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['items' => [1, 2, 3]]));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at least 2 items');

        $this->validator->validate($tool, ['items' => [1]]);
    }

    public function testValidateNestedObject(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'user' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'age' => ['type' => 'integer'],
                    ],
                    'required' => ['name'],
                ],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, [
            'user' => ['name' => 'John', 'age' => 30],
        ]));

        $this->expectException(ValidationException::class);

        $this->validator->validate($tool, [
            'user' => ['age' => 30], // Missing required 'name'
        ]);
    }

    public function testValidateEmailFormat(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'email' => ['type' => 'string', 'format' => 'email'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['email' => 'test@example.com']));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('valid email');

        $this->validator->validate($tool, ['email' => 'invalid-email']);
    }

    public function testValidateUriFormat(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'website' => ['type' => 'string', 'format' => 'uri'],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['website' => 'https://example.com']));
    }

    public function testIsValid(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
            'required' => ['name'],
        ]);

        $this->assertTrue($this->validator->isValid($tool, ['name' => 'test']));
        $this->assertFalse($this->validator->isValid($tool, []));
    }

    public function testGetErrors(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
            ],
            'required' => ['name'],
        ]);

        $this->validator->isValid($tool, []);

        $errors = $this->validator->getErrors();

        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Missing required field', $errors[0]);
    }

    public function testValidateNullableField(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'nickname' => ['type' => 'string', 'nullable' => true],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['nickname' => null]));
        $this->assertTrue($this->validator->validate($tool, ['nickname' => 'Nick']));
    }

    public function testValidateArrayItems(): void
    {
        $tool = $this->createToolWithSchema([
            'type' => 'object',
            'properties' => [
                'numbers' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                ],
            ],
        ]);

        $this->assertTrue($this->validator->validate($tool, ['numbers' => [1, 2, 3]]));

        $this->expectException(ValidationException::class);

        $this->validator->validate($tool, ['numbers' => [1, 'two', 3]]);
    }
}
