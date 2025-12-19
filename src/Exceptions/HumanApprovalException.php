<?php

declare(strict_types=1);

namespace AgentPHP\Exceptions;

use Throwable;

/**
 * Exception thrown when human approval is required for an operation.
 *
 * This exception is used for:
 * - Pausing execution for human review
 * - Indicating approval was rejected
 * - Signaling pending approval requests
 *
 * @package AgentPHP\Exceptions
 */
class HumanApprovalException extends AgentException
{
    /**
     * Error code for human approval errors.
     */
    public const CODE_APPROVAL = 7000;

    /**
     * Error code for approval required.
     */
    public const CODE_REQUIRED = 7001;

    /**
     * Error code for approval rejected.
     */
    public const CODE_REJECTED = 7002;

    /**
     * Error code for approval pending.
     */
    public const CODE_PENDING = 7003;

    /**
     * Error code for approval expired.
     */
    public const CODE_EXPIRED = 7004;

    /**
     * The approval request ID.
     *
     * @var string|null
     */
    protected $requestId;

    /**
     * The tool name requiring approval.
     *
     * @var string|null
     */
    protected $toolName;

    /**
     * The rejection reason.
     *
     * @var string|null
     */
    protected $rejectionReason;

    /**
     * Creates a new HumanApprovalException instance.
     *
     * @param string         $message         The exception message
     * @param int            $code            The exception code
     * @param Throwable|null $previous        The previous throwable
     * @param array          $context         Additional context data
     * @param string|null    $requestId       The approval request ID
     * @param string|null    $toolName        The tool name
     * @param string|null    $rejectionReason The rejection reason
     */
    public function __construct(
        string $message = '',
        int $code = self::CODE_APPROVAL,
        ?Throwable $previous = null,
        array $context = [],
        ?string $requestId = null,
        ?string $toolName = null,
        ?string $rejectionReason = null
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->requestId = $requestId;
        $this->toolName = $toolName;
        $this->rejectionReason = $rejectionReason;
    }

    /**
     * Gets the approval request ID.
     *
     * @return string|null
     */
    public function getRequestId(): ?string
    {
        return $this->requestId;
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
     * Gets the rejection reason.
     *
     * @return string|null
     */
    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    /**
     * Checks if the approval was rejected.
     *
     * @return bool
     */
    public function wasRejected(): bool
    {
        return $this->getCode() === self::CODE_REJECTED;
    }

    /**
     * Checks if the approval is pending.
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return $this->getCode() === self::CODE_PENDING;
    }

    /**
     * Creates an exception for approval required.
     *
     * @param string      $requestId The approval request ID
     * @param string      $toolName  The tool name
     * @param array       $arguments The tool arguments
     *
     * @return static
     */
    public static function required(
        string $requestId,
        string $toolName,
        array $arguments = []
    ): self {
        return new static(
            "Human approval required for tool: {$toolName}",
            self::CODE_REQUIRED,
            null,
            ['tool' => $toolName, 'arguments' => $arguments],
            $requestId,
            $toolName
        );
    }

    /**
     * Creates an exception for approval rejected.
     *
     * @param string      $requestId The approval request ID
     * @param string      $toolName  The tool name
     * @param string|null $reason    The rejection reason
     *
     * @return static
     */
    public static function rejected(
        string $requestId,
        string $toolName,
        ?string $reason = null
    ): self {
        $message = "Human approval rejected for tool: {$toolName}";
        if ($reason !== null) {
            $message .= ". Reason: {$reason}";
        }

        return new static(
            $message,
            self::CODE_REJECTED,
            null,
            ['tool' => $toolName, 'reason' => $reason],
            $requestId,
            $toolName,
            $reason
        );
    }

    /**
     * Creates an exception for approval pending.
     *
     * @param string $requestId The approval request ID
     * @param string $toolName  The tool name
     *
     * @return static
     */
    public static function pending(string $requestId, string $toolName): self
    {
        return new static(
            "Approval pending for tool: {$toolName}",
            self::CODE_PENDING,
            null,
            ['tool' => $toolName],
            $requestId,
            $toolName
        );
    }

    /**
     * Creates an exception for approval expired.
     *
     * @param string $requestId The approval request ID
     * @param string $toolName  The tool name
     * @param int    $timeout   The timeout duration in seconds
     *
     * @return static
     */
    public static function expired(
        string $requestId,
        string $toolName,
        int $timeout
    ): self {
        return new static(
            "Approval request expired for tool: {$toolName} after {$timeout} seconds",
            self::CODE_EXPIRED,
            null,
            ['tool' => $toolName, 'timeout' => $timeout],
            $requestId,
            $toolName
        );
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['request_id'] = $this->requestId;
        $data['tool_name'] = $this->toolName;
        $data['rejection_reason'] = $this->rejectionReason;

        return $data;
    }
}
