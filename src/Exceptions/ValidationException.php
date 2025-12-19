<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when input validation fails.
 *
 * This exception is used for errors related to:
 * - Invalid message format
 * - Invalid configuration
 * - Schema validation failures
 * - Parameter type mismatches
 *
 * @package AgentPHP\Exceptions
 */
class ValidationException extends AgentException
{
    /**
     * Error code for validation errors.
     */
    public const CODE_VALIDATION = 4000;

    /**
     * Error code for required field missing.
     */
    public const CODE_REQUIRED = 4001;

    /**
     * Error code for invalid type.
     */
    public const CODE_INVALID_TYPE = 4002;

    /**
     * Error code for invalid format.
     */
    public const CODE_INVALID_FORMAT = 4003;

    /**
     * Error code for value out of range.
     */
    public const CODE_OUT_OF_RANGE = 4004;

    /**
     * The field that failed validation.
     *
     * @var string|null
     */
    protected $field;

    /**
     * The validation errors.
     *
     * @var array<string, array<string>>
     */
    protected $errors = [];

    /**
     * Creates a new ValidationException instance.
     *
     * @param string         $message  The exception message
     * @param int            $code     The exception code
     * @param Throwable|null $previous The previous throwable
     * @param array          $context  Additional context data
     * @param string|null    $field    The field that failed validation
     * @param array          $errors   The validation errors
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_VALIDATION,
        ?Throwable $previous = null,
        array $context = [],
        ?string $field = null,
        array $errors = []
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->field = $field;
        $this->errors = $errors;
    }

    /**
     * Gets the field that failed validation.
     *
     * @return string|null
     */
    public function getField(): ?string
    {
        return $this->field;
    }

    /**
     * Gets the validation errors.
     *
     * @return array<string, array<string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Creates an exception for a required field missing.
     *
     * @param string $field The missing field name
     *
     * @return static
     */
    public static function required(string $field): self
    {
        return new static(
            "Required field is missing: {$field}",
            self::CODE_REQUIRED,
            null,
            ['field' => $field],
            $field,
            [$field => ['This field is required.']]
        );
    }

    /**
     * Creates an exception for an invalid type.
     *
     * @param string $field    The field name
     * @param string $expected The expected type
     * @param string $actual   The actual type received
     *
     * @return static
     */
    public static function invalidType(string $field, string $expected, string $actual): self
    {
        return new static(
            "Invalid type for field '{$field}': expected {$expected}, got {$actual}",
            self::CODE_INVALID_TYPE,
            null,
            ['field' => $field, 'expected' => $expected, 'actual' => $actual],
            $field,
            [$field => ["Expected {$expected}, got {$actual}."]]
        );
    }

    /**
     * Creates an exception for an invalid format.
     *
     * @param string $field  The field name
     * @param string $format The expected format
     *
     * @return static
     */
    public static function invalidFormat(string $field, string $format): self
    {
        return new static(
            "Invalid format for field '{$field}': expected {$format}",
            self::CODE_INVALID_FORMAT,
            null,
            ['field' => $field, 'format' => $format],
            $field,
            [$field => ["Invalid format, expected {$format}."]]
        );
    }

    /**
     * Creates an exception for a value out of range.
     *
     * @param string     $field The field name
     * @param mixed      $value The actual value
     * @param mixed|null $min   The minimum allowed value
     * @param mixed|null $max   The maximum allowed value
     *
     * @return static
     */
    public static function outOfRange(string $field, $value, $min = null, $max = null): self
    {
        $range = '';
        if ($min !== null && $max !== null) {
            $range = "{$min} to {$max}";
        } elseif ($min !== null) {
            $range = "at least {$min}";
        } elseif ($max !== null) {
            $range = "at most {$max}";
        }

        return new static(
            "Value for field '{$field}' is out of range: {$value} (expected {$range})",
            self::CODE_OUT_OF_RANGE,
            null,
            ['field' => $field, 'value' => $value, 'min' => $min, 'max' => $max],
            $field,
            [$field => ["Value must be {$range}."]]
        );
    }

    /**
     * Creates an exception with multiple validation errors.
     *
     * @param array<string, array<string>> $errors The validation errors
     *
     * @return static
     */
    public static function withErrors(array $errors): self
    {
        $fieldCount = count($errors);
        $message = "Validation failed for {$fieldCount} field(s)";

        return new static(
            $message,
            self::CODE_VALIDATION,
            null,
            ['errors' => $errors],
            null,
            $errors
        );
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['field'] = $this->field;
        $data['errors'] = $this->errors;

        return $data;
    }
}
