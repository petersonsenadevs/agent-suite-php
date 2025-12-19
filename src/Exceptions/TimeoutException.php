<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when an operation times out.
 *
 * This exception is used for errors related to:
 * - API request timeouts
 * - Tool execution timeouts
 * - Human approval timeouts
 * - Connection timeouts
 *
 * @package AgentPHP\Exceptions
 */
class TimeoutException extends AgentException
{
    /**
     * Error code for timeout errors.
     */
    public const CODE_TIMEOUT = 6000;

    /**
     * Error code for request timeout.
     */
    public const CODE_REQUEST = 6001;

    /**
     * Error code for connection timeout.
     */
    public const CODE_CONNECTION = 6002;

    /**
     * Error code for tool execution timeout.
     */
    public const CODE_TOOL = 6003;

    /**
     * Error code for approval timeout.
     */
    public const CODE_APPROVAL = 6004;

    /**
     * The timeout duration in seconds.
     *
     * @var int|null
     */
    protected $timeout;

    /**
     * The operation that timed out.
     *
     * @var string|null
     */
    protected $operation;

    /**
     * Creates a new TimeoutException instance.
     *
     * @param string         $message   The exception message
     * @param int            $code      The exception code
     * @param Throwable|null $previous  The previous throwable
     * @param array          $context   Additional context data
     * @param int|null       $timeout   The timeout duration in seconds
     * @param string|null    $operation The operation that timed out
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_TIMEOUT,
        ?Throwable $previous = null,
        array $context = [],
        ?int $timeout = null,
        ?string $operation = null
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->timeout = $timeout;
        $this->operation = $operation;
    }

    /**
     * Gets the timeout duration in seconds.
     *
     * @return int|null
     */
    public function getTimeout(): ?int
    {
        return $this->timeout;
    }

    /**
     * Gets the operation that timed out.
     *
     * @return string|null
     */
    public function getOperation(): ?string
    {
        return $this->operation;
    }

    /**
     * Creates an exception for request timeout.
     *
     * @param int            $timeout  The timeout duration in seconds
     * @param string|null    $endpoint The endpoint that timed out
     * @param Throwable|null $previous The previous throwable
     *
     * @return static
     */
    public static function requestTimeout(
        int $timeout,
        ?string $endpoint = null,
        ?Throwable $previous = null
    ): self {
        $message = "Request timed out after {$timeout} seconds";
        if ($endpoint !== null) {
            $message .= " for endpoint: {$endpoint}";
        }

        return new static(
            $message,
            self::CODE_REQUEST,
            $previous,
            ['endpoint' => $endpoint],
            $timeout,
            'request'
        );
    }

    /**
     * Creates an exception for connection timeout.
     *
     * @param int            $timeout  The timeout duration in seconds
     * @param string|null    $host     The host that timed out
     * @param Throwable|null $previous The previous throwable
     *
     * @return static
     */
    public static function connectionTimeout(
        int $timeout,
        ?string $host = null,
        ?Throwable $previous = null
    ): self {
        $message = "Connection timed out after {$timeout} seconds";
        if ($host !== null) {
            $message .= " for host: {$host}";
        }

        return new static(
            $message,
            self::CODE_CONNECTION,
            $previous,
            ['host' => $host],
            $timeout,
            'connection'
        );
    }

    /**
     * Creates an exception for tool execution timeout.
     *
     * @param string         $toolName The tool name
     * @param int            $timeout  The timeout duration in seconds
     * @param Throwable|null $previous The previous throwable
     *
     * @return static
     */
    public static function toolTimeout(
        string $toolName,
        int $timeout,
        ?Throwable $previous = null
    ): self {
        return new static(
            "Tool '{$toolName}' execution timed out after {$timeout} seconds",
            self::CODE_TOOL,
            $previous,
            ['tool' => $toolName],
            $timeout,
            'tool_execution'
        );
    }

    /**
     * Creates an exception for approval timeout.
     *
     * @param string $requestId The approval request ID
     * @param int    $timeout   The timeout duration in seconds
     *
     * @return static
     */
    public static function approvalTimeout(string $requestId, int $timeout): self
    {
        return new static(
            "Approval request '{$requestId}' timed out after {$timeout} seconds",
            self::CODE_APPROVAL,
            null,
            ['request_id' => $requestId],
            $timeout,
            'approval'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['timeout'] = $this->timeout;
        $data['operation'] = $this->operation;

        return $data;
    }
}
