<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when an LLM provider encounters an error.
 *
 * This exception is used for errors related to:
 * - API communication failures
 * - Authentication errors
 * - Invalid responses from providers
 * - Provider-specific errors
 *
 * @package AgentPHP\Exceptions
 */
class ProviderException extends AgentException
{
    /**
     * Error code for provider-related errors.
     */
    public const CODE_PROVIDER = 2000;

    /**
     * Error code for authentication failures.
     */
    public const CODE_AUTHENTICATION = 2001;

    /**
     * Error code for invalid API responses.
     */
    public const CODE_INVALID_RESPONSE = 2002;

    /**
     * Error code for connection failures.
     */
    public const CODE_CONNECTION = 2003;

    /**
     * Error code for unsupported operations.
     */
    public const CODE_UNSUPPORTED = 2004;

    /**
     * The provider name that caused the error.
     *
     * @var string|null
     */
    protected $providerName;

    /**
     * The HTTP status code from the provider response.
     *
     * @var int|null
     */
    protected $statusCode;

    /**
     * Creates a new ProviderException instance.
     *
     * @param string         $message      The exception message
     * @param int            $code         The exception code
     * @param Throwable|null $previous     The previous throwable
     * @param array          $context      Additional context data
     * @param string|null    $providerName The provider name
     * @param int|null       $statusCode   The HTTP status code
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_PROVIDER,
        ?Throwable $previous = null,
        array $context = [],
        ?string $providerName = null,
        ?int $statusCode = null
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->providerName = $providerName;
        $this->statusCode = $statusCode;
    }

    /**
     * Gets the provider name.
     *
     * @return string|null
     */
    public function getProviderName(): ?string
    {
        return $this->providerName;
    }

    /**
     * Gets the HTTP status code.
     *
     * @return int|null
     */
    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * Creates an exception for authentication failure.
     *
     * @param string         $providerName The provider name
     * @param string         $message      Optional custom message
     * @param Throwable|null $previous     The previous throwable
     *
     * @return static
     */
    public static function authenticationFailed(
        string $providerName,
        string $message = '',
        ?Throwable $previous = null
    ): self {
        $msg = $message ?: "Authentication failed for provider: {$providerName}";

        return new static(
            $msg,
            self::CODE_AUTHENTICATION,
            $previous,
            ['provider' => $providerName],
            $providerName,
            401
        );
    }

    /**
     * Creates an exception for invalid API response.
     *
     * @param string         $providerName The provider name
     * @param string         $message      Optional custom message
     * @param array          $response     The invalid response data
     * @param Throwable|null $previous     The previous throwable
     *
     * @return static
     */
    public static function invalidResponse(
        string $providerName,
        string $message = '',
        array $response = [],
        ?Throwable $previous = null
    ): self {
        $msg = $message ?: "Invalid response from provider: {$providerName}";

        return new static(
            $msg,
            self::CODE_INVALID_RESPONSE,
            $previous,
            ['provider' => $providerName, 'response' => $response],
            $providerName
        );
    }

    /**
     * Creates an exception for connection failure.
     *
     * @param string         $providerName The provider name
     * @param string         $message      Optional custom message
     * @param Throwable|null $previous     The previous throwable
     *
     * @return static
     */
    public static function connectionFailed(
        string $providerName,
        string $message = '',
        ?Throwable $previous = null
    ): self {
        $msg = $message ?: "Failed to connect to provider: {$providerName}";

        return new static(
            $msg,
            self::CODE_CONNECTION,
            $previous,
            ['provider' => $providerName],
            $providerName
        );
    }

    /**
     * Creates an exception for unsupported operation.
     *
     * @param string $providerName The provider name
     * @param string $operation    The unsupported operation
     *
     * @return static
     */
    public static function unsupportedOperation(
        string $providerName,
        string $operation
    ): self {
        return new static(
            "Provider '{$providerName}' does not support operation: {$operation}",
            self::CODE_UNSUPPORTED,
            null,
            ['provider' => $providerName, 'operation' => $operation],
            $providerName
        );
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['provider_name'] = $this->providerName;
        $data['status_code'] = $this->statusCode;

        return $data;
    }
}
