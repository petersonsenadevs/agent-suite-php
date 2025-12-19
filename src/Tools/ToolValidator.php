<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Contracts\ToolInterface;
use AgentPHP\Exceptions\ValidationException;

/**
 * Validates tool arguments against JSON Schema.
 *
 * Provides validation for tool parameters to ensure they match
 * the expected schema before execution.
 *
 * @package AgentPHP\Tools
 */
class ToolValidator
{
    /**
     * @var array Validation errors from the last validation
     */
    private array $errors = [];

    /**
     * Validates arguments against a tool's parameter schema.
     *
     * @param ToolInterface $tool      The tool to validate against
     * @param array         $arguments The arguments to validate
     *
     * @return bool True if valid
     *
     * @throws ValidationException If validation fails
     */
    public function validate(ToolInterface $tool, array $arguments): bool
    {
        $this->errors = [];
        $schema = $tool->getParameters();

        if (empty($schema)) {
            return true;
        }

        $this->validateAgainstSchema($arguments, $schema, '');

        if (!empty($this->errors)) {
            throw new ValidationException(
                sprintf(
                    'Validation failed for tool "%s": %s',
                    $tool->getName(),
                    implode('; ', $this->errors)
                )
            );
        }

        return true;
    }

    /**
     * Validates arguments against a schema without throwing.
     *
     * @param ToolInterface $tool      The tool to validate against
     * @param array         $arguments The arguments to validate
     *
     * @return bool True if valid
     */
    public function isValid(ToolInterface $tool, array $arguments): bool
    {
        try {
            return $this->validate($tool, $arguments);
        } catch (ValidationException $e) {
            return false;
        }
    }

    /**
     * Gets the validation errors from the last validation.
     *
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Validates arguments directly against a schema array.
     *
     * @param array  $arguments The arguments to validate
     * @param array  $schema    The JSON schema
     * @param string $path      Current path for error messages
     *
     * @return bool
     */
    public function validateAgainstSchema(array $arguments, array $schema, string $path = ''): bool
    {
        // Validate required fields
        if (isset($schema['required'])) {
            foreach ($schema['required'] as $required) {
                if (!array_key_exists($required, $arguments)) {
                    $fieldPath = $path ? "{$path}.{$required}" : $required;
                    $this->errors[] = "Missing required field: {$fieldPath}";
                }
            }
        }

        // Validate properties
        if (isset($schema['properties'])) {
            foreach ($arguments as $key => $value) {
                $fieldPath = $path ? "{$path}.{$key}" : $key;

                if (isset($schema['properties'][$key])) {
                    $this->validateValue($value, $schema['properties'][$key], $fieldPath);
                } elseif (isset($schema['additionalProperties']) && $schema['additionalProperties'] === false) {
                    $this->errors[] = "Unknown field: {$fieldPath}";
                }
            }
        }

        return empty($this->errors);
    }

    /**
     * Validates a single value against its schema.
     *
     * @param mixed  $value  The value to validate
     * @param array  $schema The schema for this value
     * @param string $path   Current path for error messages
     */
    private function validateValue($value, array $schema, string $path): void
    {
        // Handle nullable
        if ($value === null) {
            if (isset($schema['nullable']) && $schema['nullable'] === true) {
                return;
            }
            // Check if null is in type array
            if (isset($schema['type']) && is_array($schema['type']) && in_array('null', $schema['type'], true)) {
                return;
            }
        }

        // Validate type
        if (isset($schema['type'])) {
            $this->validateType($value, $schema['type'], $path);
        }

        // Validate enum
        if (isset($schema['enum'])) {
            if (!in_array($value, $schema['enum'], true)) {
                $this->errors[] = sprintf(
                    'Field "%s" must be one of: %s',
                    $path,
                    implode(', ', array_map(fn($v) => json_encode($v), $schema['enum']))
                );
            }
        }

        // Validate string constraints
        if (is_string($value)) {
            $this->validateStringConstraints($value, $schema, $path);
        }

        // Validate number constraints
        if (is_numeric($value)) {
            $this->validateNumberConstraints($value, $schema, $path);
        }

        // Validate array constraints
        if (is_array($value) && $this->isSequentialArray($value)) {
            $this->validateArrayConstraints($value, $schema, $path);
        }

        // Validate nested object
        if (is_array($value) && !$this->isSequentialArray($value)) {
            if (isset($schema['properties']) || isset($schema['required'])) {
                $this->validateAgainstSchema($value, $schema, $path);
            }
        }
    }

    /**
     * Validates value type.
     *
     * @param mixed        $value The value
     * @param string|array $type  The expected type(s)
     * @param string       $path  Current path
     */
    private function validateType($value, $type, string $path): void
    {
        $types = is_array($type) ? $type : [$type];
        $actualType = $this->getJsonType($value);

        foreach ($types as $expectedType) {
            if ($this->matchesType($value, $expectedType)) {
                return;
            }
        }

        $this->errors[] = sprintf(
            'Field "%s" expected type %s, got %s',
            $path,
            implode('|', $types),
            $actualType
        );
    }

    /**
     * Checks if a value matches a JSON Schema type.
     *
     * @param mixed  $value The value
     * @param string $type  The type
     *
     * @return bool
     */
    private function matchesType($value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && $this->isSequentialArray($value),
            'object' => is_array($value) && !$this->isSequentialArray($value),
            'null' => $value === null,
            default => true,
        };
    }

    /**
     * Gets the JSON type of a value.
     *
     * @param mixed $value The value
     *
     * @return string
     */
    private function getJsonType($value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return 'boolean';
        }
        if (is_int($value)) {
            return 'integer';
        }
        if (is_float($value)) {
            return 'number';
        }
        if (is_string($value)) {
            return 'string';
        }
        if (is_array($value)) {
            return $this->isSequentialArray($value) ? 'array' : 'object';
        }

        return 'unknown';
    }

    /**
     * Checks if an array is sequential (list) vs associative (object).
     *
     * @param array $array The array
     *
     * @return bool
     */
    private function isSequentialArray(array $array): bool
    {
        if (empty($array)) {
            return true;
        }

        return array_keys($array) === range(0, count($array) - 1);
    }

    /**
     * Validates string-specific constraints.
     *
     * @param string $value  The string value
     * @param array  $schema The schema
     * @param string $path   Current path
     */
    private function validateStringConstraints(string $value, array $schema, string $path): void
    {
        if (isset($schema['minLength']) && strlen($value) < $schema['minLength']) {
            $this->errors[] = sprintf(
                'Field "%s" must be at least %d characters',
                $path,
                $schema['minLength']
            );
        }

        if (isset($schema['maxLength']) && strlen($value) > $schema['maxLength']) {
            $this->errors[] = sprintf(
                'Field "%s" must be at most %d characters',
                $path,
                $schema['maxLength']
            );
        }

        if (isset($schema['pattern'])) {
            $pattern = $schema['pattern'];
            // Add delimiters if not present
            if ($pattern[0] !== '/') {
                $pattern = '/' . $pattern . '/';
            }
            if (!preg_match($pattern, $value)) {
                $this->errors[] = sprintf(
                    'Field "%s" must match pattern: %s',
                    $path,
                    $schema['pattern']
                );
            }
        }

        if (isset($schema['format'])) {
            $this->validateFormat($value, $schema['format'], $path);
        }
    }

    /**
     * Validates number-specific constraints.
     *
     * @param int|float $value  The numeric value
     * @param array     $schema The schema
     * @param string    $path   Current path
     */
    private function validateNumberConstraints($value, array $schema, string $path): void
    {
        if (isset($schema['minimum']) && $value < $schema['minimum']) {
            $this->errors[] = sprintf(
                'Field "%s" must be at least %s',
                $path,
                $schema['minimum']
            );
        }

        if (isset($schema['maximum']) && $value > $schema['maximum']) {
            $this->errors[] = sprintf(
                'Field "%s" must be at most %s',
                $path,
                $schema['maximum']
            );
        }

        if (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) {
            $this->errors[] = sprintf(
                'Field "%s" must be greater than %s',
                $path,
                $schema['exclusiveMinimum']
            );
        }

        if (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum']) {
            $this->errors[] = sprintf(
                'Field "%s" must be less than %s',
                $path,
                $schema['exclusiveMaximum']
            );
        }

        if (isset($schema['multipleOf']) && fmod((float) $value, $schema['multipleOf']) !== 0.0) {
            $this->errors[] = sprintf(
                'Field "%s" must be a multiple of %s',
                $path,
                $schema['multipleOf']
            );
        }
    }

    /**
     * Validates array-specific constraints.
     *
     * @param array  $value  The array value
     * @param array  $schema The schema
     * @param string $path   Current path
     */
    private function validateArrayConstraints(array $value, array $schema, string $path): void
    {
        if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
            $this->errors[] = sprintf(
                'Field "%s" must have at least %d items',
                $path,
                $schema['minItems']
            );
        }

        if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
            $this->errors[] = sprintf(
                'Field "%s" must have at most %d items',
                $path,
                $schema['maxItems']
            );
        }

        if (isset($schema['uniqueItems']) && $schema['uniqueItems']) {
            $serialized = array_map('serialize', $value);
            if (count($serialized) !== count(array_unique($serialized))) {
                $this->errors[] = sprintf(
                    'Field "%s" must contain unique items',
                    $path
                );
            }
        }

        // Validate items
        if (isset($schema['items'])) {
            foreach ($value as $index => $item) {
                $itemPath = "{$path}[{$index}]";
                $this->validateValue($item, $schema['items'], $itemPath);
            }
        }
    }

    /**
     * Validates string format.
     *
     * @param string $value  The string value
     * @param string $format The format
     * @param string $path   Current path
     */
    private function validateFormat(string $value, string $format, string $path): void
    {
        $valid = match ($format) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'uri', 'url' => filter_var($value, FILTER_VALIDATE_URL) !== false,
            'date' => $this->isValidDate($value, 'Y-m-d'),
            'date-time' => $this->isValidDateTime($value),
            'time' => $this->isValidDate($value, 'H:i:s'),
            'uuid' => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1,
            'ipv4' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'ipv6' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            default => true, // Unknown formats pass
        };

        if (!$valid) {
            $this->errors[] = sprintf(
                'Field "%s" must be a valid %s',
                $path,
                $format
            );
        }
    }

    /**
     * Checks if a string is a valid date.
     *
     * @param string $value  The value
     * @param string $format The date format
     *
     * @return bool
     */
    private function isValidDate(string $value, string $format): bool
    {
        $date = \DateTime::createFromFormat($format, $value);

        return $date && $date->format($format) === $value;
    }

    /**
     * Checks if a string is a valid ISO 8601 datetime.
     *
     * @param string $value The value
     *
     * @return bool
     */
    private function isValidDateTime(string $value): bool
    {
        try {
            new \DateTime($value);

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
