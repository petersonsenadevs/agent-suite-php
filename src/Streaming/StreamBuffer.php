<?php

declare(strict_types=1);

namespace AgentPHP\Streaming;

/**
 * Buffer for managing streaming data chunks.
 *
 * StreamBuffer handles the buffering of incoming stream data, splitting it
 * into complete lines for processing. It handles partial data that may arrive
 * across multiple reads and supports various line ending formats.
 *
 * @package AgentPHP\Streaming
 */
class StreamBuffer
{
    /**
     * @var string The internal buffer
     */
    private string $buffer = '';

    /**
     * @var int Maximum buffer size in bytes (default 1MB)
     */
    private int $maxSize;

    /**
     * @var string The line separator pattern
     */
    private string $lineSeparator;

    /**
     * Creates a new StreamBuffer instance.
     *
     * @param int    $maxSize       Maximum buffer size in bytes
     * @param string $lineSeparator Line separator pattern (regex)
     */
    public function __construct(int $maxSize = 1048576, string $lineSeparator = '/\r\n|\r|\n/')
    {
        $this->maxSize = $maxSize;
        $this->lineSeparator = $lineSeparator;
    }

    /**
     * Appends data to the buffer.
     *
     * @param string $data The data to append
     *
     * @return self
     *
     * @throws \OverflowException If buffer would exceed maximum size
     */
    public function append(string $data): self
    {
        $newSize = strlen($this->buffer) + strlen($data);

        if ($newSize > $this->maxSize) {
            throw new \OverflowException(
                sprintf(
                    'Buffer overflow: adding %d bytes would exceed maximum size of %d bytes',
                    strlen($data),
                    $this->maxSize
                )
            );
        }

        $this->buffer .= $data;
        return $this;
    }

    /**
     * Gets all complete lines from the buffer.
     *
     * Complete lines are removed from the buffer. Any partial line
     * (data without a trailing line separator) remains in the buffer.
     *
     * @return array Array of complete lines (without line separators)
     */
    public function getCompleteLines(): array
    {
        if ($this->buffer === '') {
            return [];
        }

        // Split by line separators
        $parts = preg_split($this->lineSeparator, $this->buffer);

        if ($parts === false) {
            return [];
        }

        // The last part may be incomplete (no trailing newline)
        $lastPart = array_pop($parts);
        $this->buffer = $lastPart ?? '';

        return $parts;
    }

    /**
     * Gets complete lines as a generator.
     *
     * @return \Generator
     */
    public function lines(): \Generator
    {
        foreach ($this->getCompleteLines() as $line) {
            yield $line;
        }
    }

    /**
     * Gets and removes all data from the buffer.
     *
     * @return string The buffer contents
     */
    public function flush(): string
    {
        $data = $this->buffer;
        $this->buffer = '';
        return $data;
    }

    /**
     * Gets the current buffer contents without clearing.
     *
     * @return string
     */
    public function peek(): string
    {
        return $this->buffer;
    }

    /**
     * Clears the buffer.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->buffer = '';
        return $this;
    }

    /**
     * Gets the current buffer size.
     *
     * @return int
     */
    public function size(): int
    {
        return strlen($this->buffer);
    }

    /**
     * Checks if the buffer is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->buffer === '';
    }

    /**
     * Checks if the buffer has any data.
     *
     * @return bool
     */
    public function hasData(): bool
    {
        return $this->buffer !== '';
    }

    /**
     * Gets the maximum buffer size.
     *
     * @return int
     */
    public function getMaxSize(): int
    {
        return $this->maxSize;
    }

    /**
     * Sets the maximum buffer size.
     *
     * @param int $maxSize The new maximum size
     *
     * @return self
     */
    public function setMaxSize(int $maxSize): self
    {
        $this->maxSize = $maxSize;
        return $this;
    }

    /**
     * Checks if the buffer contains a complete line.
     *
     * @return bool
     */
    public function hasCompleteLine(): bool
    {
        return preg_match($this->lineSeparator, $this->buffer) === 1;
    }

    /**
     * Gets the next complete line from the buffer.
     *
     * @return string|null The next line or null if no complete line
     */
    public function getLine(): ?string
    {
        if (!$this->hasCompleteLine()) {
            return null;
        }

        // Find the first line separator
        if (preg_match($this->lineSeparator, $this->buffer, $matches, PREG_OFFSET_CAPTURE)) {
            $separatorPos = $matches[0][1];
            $separatorLen = strlen($matches[0][0]);

            $line = substr($this->buffer, 0, $separatorPos);
            $this->buffer = substr($this->buffer, $separatorPos + $separatorLen);

            return $line;
        }

        return null;
    }

    /**
     * Prepends data to the buffer.
     *
     * @param string $data The data to prepend
     *
     * @return self
     *
     * @throws \OverflowException If buffer would exceed maximum size
     */
    public function prepend(string $data): self
    {
        $newSize = strlen($this->buffer) + strlen($data);

        if ($newSize > $this->maxSize) {
            throw new \OverflowException(
                sprintf(
                    'Buffer overflow: prepending %d bytes would exceed maximum size of %d bytes',
                    strlen($data),
                    $this->maxSize
                )
            );
        }

        $this->buffer = $data . $this->buffer;
        return $this;
    }

    /**
     * Reads a specific number of bytes from the buffer.
     *
     * @param int $length Number of bytes to read
     *
     * @return string The read data
     */
    public function read(int $length): string
    {
        if ($length <= 0) {
            return '';
        }

        $data = substr($this->buffer, 0, $length);
        $this->buffer = substr($this->buffer, $length);

        return $data;
    }

    /**
     * Checks if the buffer starts with a specific string.
     *
     * @param string $prefix The prefix to check
     *
     * @return bool
     */
    public function startsWith(string $prefix): bool
    {
        return strpos($this->buffer, $prefix) === 0;
    }

    /**
     * Checks if the buffer ends with a specific string.
     *
     * @param string $suffix The suffix to check
     *
     * @return bool
     */
    public function endsWith(string $suffix): bool
    {
        $suffixLen = strlen($suffix);

        if ($suffixLen === 0) {
            return true;
        }

        return substr($this->buffer, -$suffixLen) === $suffix;
    }

    /**
     * Checks if the buffer contains a specific string.
     *
     * @param string $needle The string to search for
     *
     * @return bool
     */
    public function contains(string $needle): bool
    {
        return strpos($this->buffer, $needle) !== false;
    }

    /**
     * Creates a buffer from a string.
     *
     * @param string $data The initial data
     * @param int    $maxSize Maximum buffer size
     *
     * @return self
     */
    public static function fromString(string $data, int $maxSize = 1048576): self
    {
        $buffer = new self($maxSize);
        $buffer->append($data);
        return $buffer;
    }

    /**
     * Gets the remaining space in the buffer.
     *
     * @return int
     */
    public function remainingCapacity(): int
    {
        return $this->maxSize - strlen($this->buffer);
    }

    /**
     * Checks if the buffer is at capacity.
     *
     * @return bool
     */
    public function isFull(): bool
    {
        return strlen($this->buffer) >= $this->maxSize;
    }

    /**
     * Splits the buffer at a specific position.
     *
     * @param int $position The position to split at
     *
     * @return array [before, after]
     */
    public function splitAt(int $position): array
    {
        $before = substr($this->buffer, 0, $position);
        $after = substr($this->buffer, $position);

        return [$before, $after];
    }

    /**
     * Converts the buffer to a string.
     *
     * @return string
     */
    public function __toString(): string
    {
        return $this->buffer;
    }
}
