<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when a tool execution encounters an error.
 *
 * This exception is used for errors related to:
 * - Tool not found
 * - Tool execution failures
 * - Invalid tool parameters
 * - Tool registration errors
 *
 * @package AgentPHP\Exceptions
 */
class ToolException extends AgentException
{
    /**
     * Error code for tool-related errors.
     */
    public const CODE_TOOL = 3000;

    /**
     * Error code for tool not found.
     */
    public const CODE_NOT_FOUND = 3001;

    /**
     * Error code for tool execution failure.
     */
    public const CODE_EXECUTION = 3002;

    /**
     * Error code for invalid tool parameters.
     */
    public const CODE_INVALID_PARAMETERS = 3003;

    /**
     * Error code for duplicate tool registration.
     */
    public const CODE_DUPLICATE = 3004;

    /**
     * The tool name that caused the error.
     *
     * @var string|null
     */
    protected $toolName;

    /**
     * Creates a new ToolException instance.
     *
     * @param string         $message  The exception message
     * @param int            $code     The exception code
     * @param Throwable|null $previous The previous throwable
     * @param array          $context  Additional context data
     * @param string|null    $toolName The tool name
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_TOOL,
        ?Throwable $previous = null,
        array $context = [],
        ?string $toolName = null
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->toolName = $toolName;
    }

    /**
     * Gets the tool name.
     *
     * @return string|null
     */
    public function getToolName(): ?string
    {
        return $this->toolName;
    }

    /**
     * Creates an exception for tool not found.
     *
     * @param string $toolName The tool name that was not found
     *
     * @return static
     */
    public static function notFound(string $toolName): self
    {
        return new static(
            "Tool not found: {$toolName}",
            self::CODE_NOT_FOUND,
            null,
            ['tool' => $toolName],
            $toolName
        );
    }

    /**
     * Creates an exception for tool execution failure.
     *
     * @param string         $toolName The tool name
     * @param string         $reason   The failure reason
     * @param Throwable|null $previous The previous throwable
     *
     * @return static
     */
    public static function executionFailed(
        string $toolName,
        string $reason,
        ?Throwable $previous = null
    ): self {
        return new static(
            "Tool execution failed for '{$toolName}': {$reason}",
            self::CODE_EXECUTION,
            $previous,
            ['tool' => $toolName, 'reason' => $reason],
            $toolName
        );
    }

    /**
     * Creates an exception for invalid tool parameters.
     *
     * @param string $toolName The tool name
     * @param array  $errors   The validation errors
     *
     * @return static
     */
    public static function invalidParameters(string $toolName, array $errors = []): self
    {
        return new static(
            "Invalid parameters for tool: {$toolName}",
            self::CODE_INVALID_PARAMETERS,
            null,
            ['tool' => $toolName, 'errors' => $errors],
            $toolName
        );
    }

    /**
     * Creates an exception for duplicate tool registration.
     *
     * @param string $toolName The duplicate tool name
     *
     * @return static
     */
    public static function duplicate(string $toolName): self
    {
        return new static(
            "Tool already registered: {$toolName}",
            self::CODE_DUPLICATE,
            null,
            ['tool' => $toolName],
            $toolName
        );
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['tool_name'] = $this->toolName;

        return $data;
    }
}
