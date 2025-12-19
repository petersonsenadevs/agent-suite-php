<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Core;

use AgentPHP\Core\Metadata;
use BadMethodCallException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Core\Metadata
 */
class MetadataTest extends TestCase
{
    public function testCreateMetadata(): void
    {
        $data = ['key1' => 'value1', 'key2' => 'value2'];
        $metadata = new Metadata($data);

        $this->assertSame('value1', $metadata->get('key1'));
        $this->assertSame('value2', $metadata->get('key2'));
    }

    public function testGetWithDefault(): void
    {
        $metadata = new Metadata(['key' => 'value']);

        $this->assertSame('value', $metadata->get('key'));
        $this->assertNull($metadata->get('nonexistent'));
        $this->assertSame('default', $metadata->get('nonexistent', 'default'));
    }

    public function testHas(): void
    {
        $metadata = new Metadata(['key' => 'value']);

        $this->assertTrue($metadata->has('key'));
        $this->assertFalse($metadata->has('nonexistent'));
    }

    public function testHasWithNullValue(): void
    {
        $metadata = new Metadata(['key' => null]);

        $this->assertTrue($metadata->has('key'));
    }

    public function testAll(): void
    {
        $data = ['a' => 1, 'b' => 2];
        $metadata = new Metadata($data);

        $this->assertSame($data, $metadata->all());
    }

    public function testKeys(): void
    {
        $metadata = new Metadata(['a' => 1, 'b' => 2, 'c' => 3]);

        $this->assertSame(['a', 'b', 'c'], $metadata->keys());
    }

    public function testWith(): void
    {
        $metadata = new Metadata(['key1' => 'value1']);
        $newMetadata = $metadata->with('key2', 'value2');

        // Original unchanged
        $this->assertFalse($metadata->has('key2'));

        // New has both
        $this->assertSame('value1', $newMetadata->get('key1'));
        $this->assertSame('value2', $newMetadata->get('key2'));
    }

    public function testWithOverwrite(): void
    {
        $metadata = new Metadata(['key' => 'original']);
        $newMetadata = $metadata->with('key', 'updated');

        $this->assertSame('original', $metadata->get('key'));
        $this->assertSame('updated', $newMetadata->get('key'));
    }

    public function testWithout(): void
    {
        $metadata = new Metadata(['a' => 1, 'b' => 2]);
        $newMetadata = $metadata->without('a');

        // Original unchanged
        $this->assertTrue($metadata->has('a'));

        // New doesn't have 'a'
        $this->assertFalse($newMetadata->has('a'));
        $this->assertTrue($newMetadata->has('b'));
    }

    public function testMergeWithMetadata(): void
    {
        $metadata1 = new Metadata(['a' => 1, 'b' => 2]);
        $metadata2 = new Metadata(['b' => 3, 'c' => 4]);

        $merged = $metadata1->merge($metadata2);

        $this->assertSame(1, $merged->get('a'));
        $this->assertSame(3, $merged->get('b')); // Overwritten
        $this->assertSame(4, $merged->get('c'));
    }

    public function testMergeWithArray(): void
    {
        $metadata = new Metadata(['a' => 1]);
        $merged = $metadata->merge(['b' => 2]);

        $this->assertSame(1, $merged->get('a'));
        $this->assertSame(2, $merged->get('b'));
    }

    public function testIsEmpty(): void
    {
        $empty = new Metadata([]);
        $notEmpty = new Metadata(['key' => 'value']);

        $this->assertTrue($empty->isEmpty());
        $this->assertFalse($notEmpty->isEmpty());
    }

    public function testToArray(): void
    {
        $data = ['a' => 1, 'b' => 2];
        $metadata = new Metadata($data);

        $this->assertSame($data, $metadata->toArray());
    }

    public function testFromArray(): void
    {
        $data = ['key' => 'value'];
        $metadata = Metadata::fromArray($data);

        $this->assertInstanceOf(Metadata::class, $metadata);
        $this->assertSame('value', $metadata->get('key'));
    }

    public function testEmpty(): void
    {
        $metadata = Metadata::empty();

        $this->assertInstanceOf(Metadata::class, $metadata);
        $this->assertTrue($metadata->isEmpty());
    }

    public function testArrayAccessGet(): void
    {
        $metadata = new Metadata(['key' => 'value']);

        $this->assertSame('value', $metadata['key']);
        $this->assertNull($metadata['nonexistent']);
    }

    public function testArrayAccessExists(): void
    {
        $metadata = new Metadata(['key' => 'value']);

        $this->assertTrue(isset($metadata['key']));
        $this->assertFalse(isset($metadata['nonexistent']));
    }

    public function testArrayAccessSetThrowsException(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Metadata is immutable');

        $metadata = new Metadata([]);
        $metadata['key'] = 'value';
    }

    public function testArrayAccessUnsetThrowsException(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Metadata is immutable');

        $metadata = new Metadata(['key' => 'value']);
        unset($metadata['key']);
    }

    public function testCount(): void
    {
        $metadata = new Metadata(['a' => 1, 'b' => 2, 'c' => 3]);

        $this->assertCount(3, $metadata);
    }

    public function testIterable(): void
    {
        $data = ['a' => 1, 'b' => 2];
        $metadata = new Metadata($data);

        $result = [];
        foreach ($metadata as $key => $value) {
            $result[$key] = $value;
        }

        $this->assertSame($data, $result);
    }

    public function testJsonSerialize(): void
    {
        $data = ['key' => 'value', 'number' => 42];
        $metadata = new Metadata($data);

        $json = json_encode($metadata);
        $decoded = json_decode($json, true);

        $this->assertSame($data, $decoded);
    }
}
