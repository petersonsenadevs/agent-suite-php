<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use ArrayAccess;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;
use ArrayIterator;

/**
 * Represents response metadata from an LLM provider.
 *
 * This immutable value object provides a flexible container for
 * provider-specific metadata such as model version, request ID, etc.
 *
 * @package AgentPHP\Core
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 */
class Metadata implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @var array The metadata values
     */
    private array $data;

    /**
     * Creates a new Metadata instance.
     *
     * @param array $data The metadata values
     */
    public function __construct(array $data = [])
    {
        $this->data = $data;
    }

    /**
     * Gets a metadata value.
     *
     * @param string $key     The key to get
     * @param mixed  $default Default value if key doesn't exist
     *
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * Checks if a key exists.
     *
     * @param string $key The key to check
     *
     * @return bool
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /**
     * Gets all metadata as an array.
     *
     * @return array
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * Gets the metadata keys.
     *
     * @return array
     */
    public function keys(): array
    {
        return array_keys($this->data);
    }

    /**
     * Creates a new Metadata with an additional value.
     *
     * @param string $key   The key to set
     * @param mixed  $value The value to set
     *
     * @return self
     */
    public function with(string $key, $value): self
    {
        $data = $this->data;
        $data[$key] = $value;

        return new self($data);
    }

    /**
     * Creates a new Metadata without a key.
     *
     * @param string $key The key to remove
     *
     * @return self
     */
    public function without(string $key): self
    {
        $data = $this->data;
        unset($data[$key]);

        return new self($data);
    }

    /**
     * Merges with another Metadata or array.
     *
     * @param Metadata|array $other The metadata to merge
     *
     * @return self
     */
    public function merge($other): self
    {
        $otherData = $other instanceof self ? $other->all() : $other;

        return new self(array_merge($this->data, $otherData));
    }

    /**
     * Checks if the metadata is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->data);
    }

    /**
     * Converts the metadata to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Creates Metadata from an array.
     *
     * @param array $data The array data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Creates an empty Metadata instance.
     *
     * @return self
     */
    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @inheritDoc
     */
    public function offsetExists($offset): bool
    {
        return $this->has($offset);
    }

    /**
     * @inheritDoc
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->get($offset);
    }

    /**
     * @inheritDoc
     *
     * @throws \BadMethodCallException Metadata is immutable
     */
    public function offsetSet($offset, $value): void
    {
        throw new \BadMethodCallException('Metadata is immutable. Use with() method instead.');
    }

    /**
     * @inheritDoc
     *
     * @throws \BadMethodCallException Metadata is immutable
     */
    public function offsetUnset($offset): void
    {
        throw new \BadMethodCallException('Metadata is immutable. Use without() method instead.');
    }

    /**
     * @inheritDoc
     */
    public function count(): int
    {
        return count($this->data);
    }

    /**
     * @inheritDoc
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Serializes the metadata to JSON.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }
}
