<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Exception;
use Throwable;

/**
 * Base exception class for all AgentPHP SDK exceptions.
 *
 * Provides additional context support for debugging and logging purposes.
 * All SDK-specific exceptions should extend this class.
 *
 * @package AgentPHP\Exceptions
 */
class AgentException extends Exception
{
    /**
     * Default error code for agent exceptions.
     */
    public const CODE_GENERIC = 1000;

    /**
     * Additional context data for the exception.
     *
     * @var array<string, mixed>
     */
    protected $context = [];

    /**
     * Creates a new AgentException instance.
     *
     * @param string         $message  The exception message
     * @param int            $code     The exception code
     * @param Throwable|null $previous The previous throwable used for exception chaining
     * @param array          $context  Additional context data
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_GENERIC,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous);
        $this->context = $context;
    }

    /**
     * Gets the additional context data.
     *
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Sets additional context data.
     *
     * @param array<string, mixed> $context The context data to set
     *
     * @return static
     */
    public function setContext(array $context): self
    {
        $this->context = $context;

        return $this;
    }

    /**
     * Adds a single context value.
     *
     * @param string $key   The context key
     * @param mixed  $value The context value
     *
     * @return static
     */
    public function addContext(string $key, $value): self
    {
        $this->context[$key] = $value;

        return $this;
    }

    /**
     * Checks if a context key exists.
     *
     * @param string $key The context key to check
     *
     * @return bool
     */
    public function hasContext(string $key): bool
    {
        return array_key_exists($key, $this->context);
    }

    /**
     * Gets a specific context value.
     *
     * @param string $key     The context key
     * @param mixed  $default Default value if key doesn't exist
     *
     * @return mixed
     */
    public function getContextValue(string $key, $default = null)
    {
        return $this->context[$key] ?? $default;
    }

    /**
     * Creates an exception with context.
     *
     * @param string         $message  The exception message
     * @param array          $context  Additional context data
     * @param Throwable|null $previous The previous throwable
     *
     * @return static
     */
    public static function withContext(
        string $message,
        array $context = [],
        ?Throwable $previous = null
    ): self {
        return new static($message, static::CODE_GENERIC, $previous, $context);
    }

    /**
     * Converts the exception to an array representation.
     *
     * Useful for logging and serialization.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => static::class,
            'message' => $this->getMessage(),
            'code' => $this->getCode(),
            'file' => $this->getFile(),
            'line' => $this->getLine(),
            'context' => $this->context,
            'previous' => $this->getPrevious() !== null ? [
                'type' => get_class($this->getPrevious()),
                'message' => $this->getPrevious()->getMessage(),
                'code' => $this->getPrevious()->getCode(),
            ] : null,
        ];
    }
}
