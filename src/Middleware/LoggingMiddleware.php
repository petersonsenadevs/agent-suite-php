<?php

declare(strict_types=1);

namespace AgentPHP\Middleware;

use AgentPHP\Contracts\MiddlewareInterface;
use AgentPHP\Core\Request;
use AgentPHP\Core\Response;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Throwable;

/**
 * Middleware for logging requests and responses.
 *
 * Logs request details before processing and response details after,
 * with configurable log levels and data sanitization.
 */
class LoggingMiddleware implements MiddlewareInterface
{
    /** @var LoggerInterface The logger instance */
    private LoggerInterface $logger;

    /** @var string Log level for requests */
    private string $requestLevel;

    /** @var string Log level for responses */
    private string $responseLevel;

    /** @var string Log level for errors */
    private string $errorLevel;

    /** @var bool Whether to log message content */
    private bool $logContent;

    /** @var array Keys to sanitize (replace with ***) */
    private array $sensitiveKeys;

    /**
     * Creates a new LoggingMiddleware instance.
     *
     * @param LoggerInterface $logger The logger instance
     * @param string $requestLevel Log level for requests
     * @param string $responseLevel Log level for responses
     * @param string $errorLevel Log level for errors
     * @param bool $logContent Whether to log message content
     * @param array $sensitiveKeys Keys to sanitize
     */
    public function __construct(
        LoggerInterface $logger,
        string $requestLevel = LogLevel::DEBUG,
        string $responseLevel = LogLevel::DEBUG,
        string $errorLevel = LogLevel::ERROR,
        bool $logContent = true,
        array $sensitiveKeys = ['api_key', 'apiKey', 'authorization', 'password', 'secret', 'token']
    ) {
        $this->logger = $logger;
        $this->requestLevel = $requestLevel;
        $this->responseLevel = $responseLevel;
        $this->errorLevel = $errorLevel;
        $this->logContent = $logContent;
        $this->sensitiveKeys = $sensitiveKeys;
    }

    /**
     * {@inheritdoc}
     */
    public function process($request, callable $next)
    {
        $startTime = microtime(true);
        $requestId = $this->generateRequestId();

        // Log request
        $this->logRequest($request, $requestId);

        try {
            // Process request
            $response = $next($request);

            // Log response
            $duration = microtime(true) - $startTime;
            $this->logResponse($response, $requestId, $duration);

            return $response;
        } catch (Throwable $e) {
            // Log error
            $duration = microtime(true) - $startTime;
            $this->logError($e, $requestId, $duration);

            throw $e;
        }
    }

    /**
     * Sets whether to log content.
     *
     * @param bool $logContent Whether to log content
     */
    public function setLogContent(bool $logContent): self
    {
        $this->logContent = $logContent;

        return $this;
    }

    /**
     * Adds a sensitive key to sanitize.
     *
     * @param string $key The key to add
     */
    public function addSensitiveKey(string $key): self
    {
        $this->sensitiveKeys[] = $key;

        return $this;
    }

    /**
     * Exports middleware configuration for serialization.
     *
     * @return array Configuration array
     */
    public function toArray(): array
    {
        return [
            'type' => 'logging',
            'request_level' => $this->requestLevel,
            'response_level' => $this->responseLevel,
            'error_level' => $this->errorLevel,
            'log_content' => $this->logContent,
            'sensitive_keys' => $this->sensitiveKeys,
        ];
    }

    /**
     * Logs the request.
     *
     * @param Request $request The request
     * @param string $requestId The request ID
     */
    private function logRequest(Request $request, string $requestId): void
    {
        $context = [
            'request_id' => $requestId,
            'provider' => $request->getProvider(),
            'model' => $request->getModel(),
            'message_count' => count($request->getMessages()),
            'has_tools' => $request->hasTools(),
        ];

        if ($this->logContent) {
            $context['options'] = $this->sanitize($request->getOptions());
        }

        $this->logger->log($this->requestLevel, 'LLM request started', $context);
    }

    /**
     * Logs the response.
     *
     * @param Response $response The response
     * @param string $requestId The request ID
     * @param float $duration Request duration in seconds
     */
    private function logResponse(Response $response, string $requestId, float $duration): void
    {
        $context = [
            'request_id' => $requestId,
            'duration_ms' => round($duration * 1000, 2),
            'model' => $response->getModel(),
            'finish_reason' => $response->getFinishReason(),
            'has_tool_calls' => $response->hasToolCalls(),
            'tool_call_count' => $response->getToolCallCount(),
        ];

        $usage = $response->getUsage();

        if ($usage !== null) {
            $context['usage'] = [
                'prompt_tokens' => $usage->getPromptTokens(),
                'completion_tokens' => $usage->getCompletionTokens(),
                'total_tokens' => $usage->getTotalTokens(),
            ];
        }

        if ($this->logContent) {
            $context['content_length'] = strlen($response->getContent());
        }

        $this->logger->log($this->responseLevel, 'LLM request completed', $context);
    }

    /**
     * Logs an error.
     *
     * @param Throwable $error The error
     * @param string $requestId The request ID
     * @param float $duration Request duration in seconds
     */
    private function logError(Throwable $error, string $requestId, float $duration): void
    {
        $context = [
            'request_id' => $requestId,
            'duration_ms' => round($duration * 1000, 2),
            'error_class' => get_class($error),
            'error_message' => $error->getMessage(),
            'error_code' => $error->getCode(),
        ];

        $this->logger->log($this->errorLevel, 'LLM request failed', $context);
    }

    /**
     * Generates a unique request ID.
     */
    private function generateRequestId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * Sanitizes sensitive data from an array.
     *
     * @param array $data The data to sanitize
     *
     * @return array Sanitized data
     */
    private function sanitize(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey($key)) {
                $result[$key] = '***REDACTED***';
            } elseif (is_array($value)) {
                $result[$key] = $this->sanitize($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Checks if a key is sensitive.
     *
     * @param string $key The key to check
     */
    private function isSensitiveKey(string $key): bool
    {
        $lowerKey = strtolower($key);

        foreach ($this->sensitiveKeys as $sensitive) {
            if (stripos($lowerKey, strtolower($sensitive)) !== false) {
                return true;
            }
        }

        return false;
    }
}
