<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

/**
 * Fluent builder for creating JSON Schema tool parameter definitions.
 *
 * Provides a convenient API for constructing JSON Schema objects
 * that define tool parameters.
 *
 * @package AgentPHP\Tools
 */
class ToolSchemaBuilder
{
    /**
     * @var array The schema being built
     */
    private array $schema = [
        'type' => 'object',
        'properties' => [],
    ];

    /**
     * @var array Required property names
     */
    private array $required = [];

    /**
     * Creates a new ToolSchemaBuilder.
     *
     * @return self
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * Adds a string property.
     *
     * @param string      $name        Property name
     * @param string      $description Property description
     * @param bool        $required    Whether the property is required
     * @param string|null $default     Default value
     *
     * @return self
     */
    public function addString(
        string $name,
        string $description,
        bool $required = false,
        ?string $default = null
    ): self {
        $property = [
            'type' => 'string',
            'description' => $description,
        ];

        if ($default !== null) {
            $property['default'] = $default;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds a string property with enum values.
     *
     * @param string   $name        Property name
     * @param string   $description Property description
     * @param string[] $enum        Allowed values
     * @param bool     $required    Whether the property is required
     *
     * @return self
     */
    public function addEnum(
        string $name,
        string $description,
        array $enum,
        bool $required = false
    ): self {
        $property = [
            'type' => 'string',
            'description' => $description,
            'enum' => $enum,
        ];

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds an integer property.
     *
     * @param string   $name        Property name
     * @param string   $description Property description
     * @param bool     $required    Whether the property is required
     * @param int|null $minimum     Minimum value
     * @param int|null $maximum     Maximum value
     * @param int|null $default     Default value
     *
     * @return self
     */
    public function addInteger(
        string $name,
        string $description,
        bool $required = false,
        ?int $minimum = null,
        ?int $maximum = null,
        ?int $default = null
    ): self {
        $property = [
            'type' => 'integer',
            'description' => $description,
        ];

        if ($minimum !== null) {
            $property['minimum'] = $minimum;
        }
        if ($maximum !== null) {
            $property['maximum'] = $maximum;
        }
        if ($default !== null) {
            $property['default'] = $default;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds a number (float) property.
     *
     * @param string     $name        Property name
     * @param string     $description Property description
     * @param bool       $required    Whether the property is required
     * @param float|null $minimum     Minimum value
     * @param float|null $maximum     Maximum value
     * @param float|null $default     Default value
     *
     * @return self
     */
    public function addNumber(
        string $name,
        string $description,
        bool $required = false,
        ?float $minimum = null,
        ?float $maximum = null,
        ?float $default = null
    ): self {
        $property = [
            'type' => 'number',
            'description' => $description,
        ];

        if ($minimum !== null) {
            $property['minimum'] = $minimum;
        }
        if ($maximum !== null) {
            $property['maximum'] = $maximum;
        }
        if ($default !== null) {
            $property['default'] = $default;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds a boolean property.
     *
     * @param string    $name        Property name
     * @param string    $description Property description
     * @param bool      $required    Whether the property is required
     * @param bool|null $default     Default value
     *
     * @return self
     */
    public function addBoolean(
        string $name,
        string $description,
        bool $required = false,
        ?bool $default = null
    ): self {
        $property = [
            'type' => 'boolean',
            'description' => $description,
        ];

        if ($default !== null) {
            $property['default'] = $default;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds an array property.
     *
     * @param string     $name        Property name
     * @param string     $description Property description
     * @param array      $items       Schema for array items
     * @param bool       $required    Whether the property is required
     * @param int|null   $minItems    Minimum number of items
     * @param int|null   $maxItems    Maximum number of items
     *
     * @return self
     */
    public function addArray(
        string $name,
        string $description,
        array $items,
        bool $required = false,
        ?int $minItems = null,
        ?int $maxItems = null
    ): self {
        $property = [
            'type' => 'array',
            'description' => $description,
            'items' => $items,
        ];

        if ($minItems !== null) {
            $property['minItems'] = $minItems;
        }
        if ($maxItems !== null) {
            $property['maxItems'] = $maxItems;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds a string array property.
     *
     * @param string   $name        Property name
     * @param string   $description Property description
     * @param bool     $required    Whether the property is required
     * @param int|null $minItems    Minimum number of items
     * @param int|null $maxItems    Maximum number of items
     *
     * @return self
     */
    public function addStringArray(
        string $name,
        string $description,
        bool $required = false,
        ?int $minItems = null,
        ?int $maxItems = null
    ): self {
        return $this->addArray(
            $name,
            $description,
            ['type' => 'string'],
            $required,
            $minItems,
            $maxItems
        );
    }

    /**
     * Adds an object property.
     *
     * @param string $name        Property name
     * @param string $description Property description
     * @param array  $properties  Object properties schema
     * @param array  $required_   Required properties within the object
     * @param bool   $required    Whether this object property is required
     *
     * @return self
     */
    public function addObject(
        string $name,
        string $description,
        array $properties,
        array $required_ = [],
        bool $required = false
    ): self {
        $property = [
            'type' => 'object',
            'description' => $description,
            'properties' => $properties,
        ];

        if (!empty($required_)) {
            $property['required'] = $required_;
        }

        return $this->addProperty($name, $property, $required);
    }

    /**
     * Adds a nested object using another builder.
     *
     * @param string            $name        Property name
     * @param string            $description Property description
     * @param ToolSchemaBuilder $builder     The nested schema builder
     * @param bool              $required    Whether the property is required
     *
     * @return self
     */
    public function addNestedObject(
        string $name,
        string $description,
        ToolSchemaBuilder $builder,
        bool $required = false
    ): self {
        $nestedSchema = $builder->build();
        $nestedSchema['description'] = $description;

        return $this->addProperty($name, $nestedSchema, $required);
    }

    /**
     * Adds a raw property definition.
     *
     * @param string $name     Property name
     * @param array  $schema   Property schema
     * @param bool   $required Whether the property is required
     *
     * @return self
     */
    public function addProperty(string $name, array $schema, bool $required = false): self
    {
        $this->schema['properties'][$name] = $schema;

        if ($required && !in_array($name, $this->required, true)) {
            $this->required[] = $name;
        }

        return $this;
    }

    /**
     * Sets whether additional properties are allowed.
     *
     * @param bool $allowed Whether additional properties are allowed
     *
     * @return self
     */
    public function additionalProperties(bool $allowed): self
    {
        $this->schema['additionalProperties'] = $allowed;

        return $this;
    }

    /**
     * Builds and returns the schema.
     *
     * @return array
     */
    public function build(): array
    {
        $schema = $this->schema;

        if (!empty($this->required)) {
            $schema['required'] = $this->required;
        }

        return $schema;
    }

    /**
     * Resets the builder to start fresh.
     *
     * @return self
     */
    public function reset(): self
    {
        $this->schema = [
            'type' => 'object',
            'properties' => [],
        ];
        $this->required = [];

        return $this;
    }

    /**
     * Creates a string item schema for arrays.
     *
     * @param string|null $description Item description
     *
     * @return array
     */
    public static function stringItem(?string $description = null): array
    {
        $item = ['type' => 'string'];
        if ($description !== null) {
            $item['description'] = $description;
        }

        return $item;
    }

    /**
     * Creates an integer item schema for arrays.
     *
     * @param string|null $description Item description
     *
     * @return array
     */
    public static function integerItem(?string $description = null): array
    {
        $item = ['type' => 'integer'];
        if ($description !== null) {
            $item['description'] = $description;
        }

        return $item;
    }

    /**
     * Creates a number item schema for arrays.
     *
     * @param string|null $description Item description
     *
     * @return array
     */
    public static function numberItem(?string $description = null): array
    {
        $item = ['type' => 'number'];
        if ($description !== null) {
            $item['description'] = $description;
        }

        return $item;
    }

    /**
     * Creates an object item schema for arrays.
     *
     * @param array       $properties  Object properties
     * @param array       $required    Required properties
     * @param string|null $description Item description
     *
     * @return array
     */
    public static function objectItem(
        array $properties,
        array $required = [],
        ?string $description = null
    ): array {
        $item = [
            'type' => 'object',
            'properties' => $properties,
        ];

        if (!empty($required)) {
            $item['required'] = $required;
        }
        if ($description !== null) {
            $item['description'] = $description;
        }

        return $item;
    }
}
