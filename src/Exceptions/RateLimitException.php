<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when a rate limit is exceeded.
 *
 * This exception is used for errors related to:
 * - API rate limits from LLM providers
 * - Application-level rate limiting
 * - Request throttling
 *
 * @package AgentPHP\Exceptions
 */
class RateLimitException extends AgentException
{
    /**
     * Error code for rate limit errors.
     */
    public const CODE_RATE_LIMIT = 5000;

    /**
     * Error code for provider rate limit.
     */
    public const CODE_PROVIDER_LIMIT = 5001;

    /**
     * Error code for application rate limit.
     */
    public const CODE_APP_LIMIT = 5002;

    /**
     * Error code for token limit exceeded.
     */
    public const CODE_TOKEN_LIMIT = 5003;

    /**
     * The number of seconds to wait before retrying.
     *
     * @var int|null
     */
    protected $retryAfter;

    /**
     * The limit that was exceeded.
     *
     * @var int|null
     */
    protected $limit;

    /**
     * The current usage count.
     *
     * @var int|null
     */
    protected $current;

    /**
     * Creates a new RateLimitException instance.
     *
     * @param string         $message    The exception message
     * @param int            $code       The exception code
     * @param Throwable|null $previous   The previous throwable
     * @param array          $context    Additional context data
     * @param int|null       $retryAfter Seconds to wait before retrying
     * @param int|null       $limit      The rate limit
     * @param int|null       $current    The current usage
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_RATE_LIMIT,
        ?Throwable $previous = null,
        array $context = [],
        ?int $retryAfter = null,
        ?int $limit = null,
        ?int $current = null
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->retryAfter = $retryAfter;
        $this->limit = $limit;
        $this->current = $current;
    }

    /**
     * Gets the number of seconds to wait before retrying.
     *
     * @return int|null
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /**
     * Gets the rate limit.
     *
     * @return int|null
     */
    public function getLimit(): ?int
    {
        return $this->limit;
    }

    /**
     * Gets the current usage count.
     *
     * @return int|null
     */
    public function getCurrent(): ?int
    {
        return $this->current;
    }

    /**
     * Creates an exception for provider rate limit.
     *
     * @param string   $providerName The provider name
     * @param int|null $retryAfter   Seconds to wait before retrying
     *
     * @return static
     */
    public static function providerLimit(string $providerName, ?int $retryAfter = null): self
    {
        $message = "Rate limit exceeded for provider: {$providerName}";
        if ($retryAfter !== null) {
            $message .= ". Retry after {$retryAfter} seconds.";
        }

        return new static(
            $message,
            self::CODE_PROVIDER_LIMIT,
            null,
            ['provider' => $providerName],
            $retryAfter
        );
    }

    /**
     * Creates an exception for application rate limit.
     *
     * @param int      $limit      The rate limit
     * @param int      $current    The current usage
     * @param int|null $retryAfter Seconds to wait before retrying
     *
     * @return static
     */
    public static function appLimit(int $limit, int $current, ?int $retryAfter = null): self
    {
        $message = "Application rate limit exceeded: {$current}/{$limit} requests";
        if ($retryAfter !== null) {
            $message .= ". Retry after {$retryAfter} seconds.";
        }

        return new static(
            $message,
            self::CODE_APP_LIMIT,
            null,
            ['limit' => $limit, 'current' => $current],
            $retryAfter,
            $limit,
            $current
        );
    }

    /**
     * Creates an exception for token limit exceeded.
     *
     * @param int $limit  The token limit
     * @param int $tokens The requested tokens
     *
     * @return static
     */
    public static function tokenLimit(int $limit, int $tokens): self
    {
        return new static(
            "Token limit exceeded: {$tokens} tokens requested, limit is {$limit}",
            self::CODE_TOKEN_LIMIT,
            null,
            ['limit' => $limit, 'requested' => $tokens],
            null,
            $limit,
            $tokens
        );
    }

    /**
     * Checks if the operation should be retried.
     *
     * @return bool
     */
    public function shouldRetry(): bool
    {
        return $this->retryAfter !== null && $this->retryAfter > 0;
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['retry_after'] = $this->retryAfter;
        $data['limit'] = $this->limit;
        $data['current'] = $this->current;

        return $data;
    }
}
