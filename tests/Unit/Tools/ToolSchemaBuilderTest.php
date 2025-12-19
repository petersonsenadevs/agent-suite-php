<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools;

use AgentPHP\Tools\ToolSchemaBuilder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\ToolSchemaBuilder
 */
class ToolSchemaBuilderTest extends TestCase
{
    public function testCreate(): void
    {
        $builder = ToolSchemaBuilder::create();

        $this->assertInstanceOf(ToolSchemaBuilder::class, $builder);
    }

    public function testBuildEmptySchema(): void
    {
        $schema = ToolSchemaBuilder::create()->build();

        $this->assertSame('object', $schema['type']);
        $this->assertEmpty($schema['properties']);
        $this->assertArrayNotHasKey('required', $schema);
    }

    public function testAddString(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addString('name', 'The user name', true)
            ->build();

        $this->assertArrayHasKey('name', $schema['properties']);
        $this->assertSame('string', $schema['properties']['name']['type']);
        $this->assertSame('The user name', $schema['properties']['name']['description']);
        $this->assertContains('name', $schema['required']);
    }

    public function testAddStringWithDefault(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addString('greeting', 'Greeting message', false, 'Hello')
            ->build();

        $this->assertSame('Hello', $schema['properties']['greeting']['default']);
    }

    public function testAddEnum(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addEnum('status', 'The status', ['active', 'inactive', 'pending'], true)
            ->build();

        $this->assertSame('string', $schema['properties']['status']['type']);
        $this->assertSame(['active', 'inactive', 'pending'], $schema['properties']['status']['enum']);
        $this->assertContains('status', $schema['required']);
    }

    public function testAddInteger(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addInteger('age', 'User age', true, 0, 150, 25)
            ->build();

        $this->assertSame('integer', $schema['properties']['age']['type']);
        $this->assertSame(0, $schema['properties']['age']['minimum']);
        $this->assertSame(150, $schema['properties']['age']['maximum']);
        $this->assertSame(25, $schema['properties']['age']['default']);
    }

    public function testAddNumber(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addNumber('price', 'Item price', false, 0.0, 1000.0, 9.99)
            ->build();

        $this->assertSame('number', $schema['properties']['price']['type']);
        $this->assertSame(0.0, $schema['properties']['price']['minimum']);
        $this->assertSame(1000.0, $schema['properties']['price']['maximum']);
        $this->assertSame(9.99, $schema['properties']['price']['default']);
    }

    public function testAddBoolean(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addBoolean('active', 'Is active', false, true)
            ->build();

        $this->assertSame('boolean', $schema['properties']['active']['type']);
        $this->assertTrue($schema['properties']['active']['default']);
    }

    public function testAddArray(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addArray('tags', 'List of tags', ['type' => 'string'], true, 1, 10)
            ->build();

        $this->assertSame('array', $schema['properties']['tags']['type']);
        $this->assertSame(['type' => 'string'], $schema['properties']['tags']['items']);
        $this->assertSame(1, $schema['properties']['tags']['minItems']);
        $this->assertSame(10, $schema['properties']['tags']['maxItems']);
    }

    public function testAddStringArray(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addStringArray('keywords', 'Search keywords', true, 1, 5)
            ->build();

        $this->assertSame('array', $schema['properties']['keywords']['type']);
        $this->assertSame('string', $schema['properties']['keywords']['items']['type']);
    }

    public function testAddObject(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addObject(
                'address',
                'User address',
                [
                    'street' => ['type' => 'string'],
                    'city' => ['type' => 'string'],
                    'zip' => ['type' => 'string'],
                ],
                ['street', 'city'],
                true
            )
            ->build();

        $this->assertSame('object', $schema['properties']['address']['type']);
        $this->assertArrayHasKey('street', $schema['properties']['address']['properties']);
        $this->assertContains('street', $schema['properties']['address']['required']);
        $this->assertContains('address', $schema['required']);
    }

    public function testAddNestedObject(): void
    {
        $nestedBuilder = ToolSchemaBuilder::create()
            ->addString('name', 'Name', true)
            ->addInteger('age', 'Age');

        $schema = ToolSchemaBuilder::create()
            ->addNestedObject('person', 'Person data', $nestedBuilder, true)
            ->build();

        $this->assertSame('object', $schema['properties']['person']['type']);
        $this->assertArrayHasKey('name', $schema['properties']['person']['properties']);
        $this->assertArrayHasKey('age', $schema['properties']['person']['properties']);
    }

    public function testAddProperty(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addProperty('custom', [
                'type' => 'string',
                'pattern' => '^[A-Z]{3}$',
            ], true)
            ->build();

        $this->assertSame('^[A-Z]{3}$', $schema['properties']['custom']['pattern']);
        $this->assertContains('custom', $schema['required']);
    }

    public function testAdditionalProperties(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addString('name', 'Name')
            ->additionalProperties(false)
            ->build();

        $this->assertFalse($schema['additionalProperties']);
    }

    public function testReset(): void
    {
        $builder = ToolSchemaBuilder::create()
            ->addString('field1', 'Field 1', true)
            ->addString('field2', 'Field 2');

        $schema1 = $builder->build();
        $this->assertCount(2, $schema1['properties']);

        $builder->reset();
        $schema2 = $builder->build();

        $this->assertEmpty($schema2['properties']);
        $this->assertArrayNotHasKey('required', $schema2);
    }

    public function testFluentChaining(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addString('query', 'Search query', true)
            ->addInteger('limit', 'Max results', false, 1, 100, 10)
            ->addEnum('sort', 'Sort order', ['asc', 'desc'])
            ->addBoolean('includeDeleted', 'Include deleted items', false, false)
            ->additionalProperties(false)
            ->build();

        $this->assertCount(4, $schema['properties']);
        $this->assertContains('query', $schema['required']);
        $this->assertFalse($schema['additionalProperties']);
    }

    public function testStringItem(): void
    {
        $item = ToolSchemaBuilder::stringItem('A string item');

        $this->assertSame('string', $item['type']);
        $this->assertSame('A string item', $item['description']);
    }

    public function testIntegerItem(): void
    {
        $item = ToolSchemaBuilder::integerItem('An integer item');

        $this->assertSame('integer', $item['type']);
        $this->assertSame('An integer item', $item['description']);
    }

    public function testNumberItem(): void
    {
        $item = ToolSchemaBuilder::numberItem();

        $this->assertSame('number', $item['type']);
        $this->assertArrayNotHasKey('description', $item);
    }

    public function testObjectItem(): void
    {
        $item = ToolSchemaBuilder::objectItem(
            [
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
            ],
            ['id'],
            'Object item description'
        );

        $this->assertSame('object', $item['type']);
        $this->assertArrayHasKey('id', $item['properties']);
        $this->assertContains('id', $item['required']);
        $this->assertSame('Object item description', $item['description']);
    }

    public function testComplexSchema(): void
    {
        $schema = ToolSchemaBuilder::create()
            ->addString('apiKey', 'API key for authentication', true)
            ->addObject(
                'filters',
                'Search filters',
                [
                    'category' => ['type' => 'string'],
                    'minPrice' => ['type' => 'number'],
                    'maxPrice' => ['type' => 'number'],
                ],
                [],
                false
            )
            ->addArray(
                'products',
                'List of product IDs',
                ToolSchemaBuilder::integerItem('Product ID'),
                false,
                0,
                50
            )
            ->addEnum('outputFormat', 'Response format', ['json', 'xml', 'csv'], false)
            ->build();

        $this->assertArrayHasKey('apiKey', $schema['properties']);
        $this->assertArrayHasKey('filters', $schema['properties']);
        $this->assertArrayHasKey('products', $schema['properties']);
        $this->assertArrayHasKey('outputFormat', $schema['properties']);
        $this->assertSame(['apiKey'], $schema['required']);
    }
}
