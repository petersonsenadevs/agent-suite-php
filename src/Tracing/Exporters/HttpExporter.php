<?php

declare(strict_types=1);

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

/**
 * Exports traces to an HTTP endpoint.
 *
 * Supports authentication, batching, retry logic, and fallback storage.
 * Designed for sending traces to a dashboard or collector backend.
 */
class HttpExporter implements TraceExporter
{
    /** @var string The endpoint URL */
    private string $endpoint;

    /** @var string|null API key for authentication */
    private ?string $apiKey;

    /** @var int Request timeout in seconds */
    private int $timeout;

    /** @var int Maximum spans to batch before sending */
    private int $batchSize;

    /** @var array<string, string> Additional headers */
    private array $headers = [];

    /** @var array Buffered spans */
    private array $buffer = [];

    /** @var bool Whether the exporter is shut down */
    private bool $isShutdown = false;

    /** @var int Maximum retry attempts */
    private int $maxRetries;

    /** @var int Initial retry delay in milliseconds */
    private int $retryDelayMs;

    /** @var float Retry delay multiplier */
    private float $retryMultiplier;

    /** @var string|null Fallback file path for failed exports */
    private ?string $fallbackPath;

    /** @var array Tenant information */
    private array $tenant = [];

    /** @var array Global tags added to all spans */
    private array $globalTags = [];

    /** @var string|null Associated agent ID */
    private ?string $agentId = null;

    /** @var bool Whether to compress payloads */
    private bool $compress;

    /** @var int Compression level (1-9) */
    private int $compressionLevel;

    /** @var callable|null Sensitive data filter */
    private $sensitiveDataFilter = null;

    /** @var bool Circuit breaker state */
    private bool $circuitOpen = false;

    /** @var int Circuit breaker failure count */
    private int $failureCount = 0;

    /** @var int Circuit breaker failure threshold */
    private int $failureThreshold;

    /** @var int Circuit breaker reset timeout in seconds */
    private int $circuitResetTimeout;

    /** @var float|null Circuit breaker last failure time */
    private ?float $lastFailureTime = null;

    /**
     * Creates a new HttpExporter.
     *
     * @param array $config Configuration options:
     *   - endpoint: (string) The HTTP endpoint URL (required)
     *   - api_key: (string) API key for authentication
     *   - timeout: (int) Request timeout in seconds (default: 30)
     *   - batch_size: (int) Max spans to buffer before sending (default: 50)
     *   - headers: (array) Additional HTTP headers
     *   - retry: (array) Retry configuration:
     *     - max_attempts: (int) Maximum retry attempts (default: 3)
     *     - initial_delay_ms: (int) Initial delay in ms (default: 100)
     *     - multiplier: (float) Delay multiplier (default: 2.0)
     *   - fallback: (array) Fallback configuration:
     *     - enabled: (bool) Enable fallback storage
     *     - path: (string) Fallback file path
     *   - tenant: (array) Tenant information:
     *     - id: (string) Tenant ID
     *     - name: (string) Tenant name
     *     - environment: (string) Environment (production, staging, etc.)
     *     - project: (string) Project name
     *   - global_tags: (array) Tags added to all spans
     *   - compress: (bool) Enable gzip compression (default: true)
     *   - compression_level: (int) Compression level 1-9 (default: 6)
     *   - circuit_breaker: (array) Circuit breaker configuration:
     *     - enabled: (bool) Enable circuit breaker
     *     - failure_threshold: (int) Failures before opening (default: 5)
     *     - reset_timeout_seconds: (int) Timeout before retry (default: 60)
     */
    public function __construct(array $config)
    {
        if (!isset($config['endpoint'])) {
            throw new \InvalidArgumentException('HttpExporter requires an endpoint');
        }

        $this->endpoint = $config['endpoint'];
        $this->apiKey = $config['api_key'] ?? null;
        $this->timeout = $config['timeout'] ?? 30;
        $this->batchSize = $config['batch_size'] ?? 50;
        $this->headers = $config['headers'] ?? [];

        // Retry configuration
        $retry = $config['retry'] ?? [];
        $this->maxRetries = $retry['max_attempts'] ?? 3;
        $this->retryDelayMs = $retry['initial_delay_ms'] ?? 100;
        $this->retryMultiplier = $retry['multiplier'] ?? 2.0;

        // Fallback configuration
        $fallback = $config['fallback'] ?? [];
        $this->fallbackPath = ($fallback['enabled'] ?? false) ? ($fallback['path'] ?? null) : null;

        // Tenant configuration
        $this->tenant = $config['tenant'] ?? [];
        $this->globalTags = $config['global_tags'] ?? [];
        $this->agentId = $config['agent_id'] ?? $this->globalTags['agent_id'] ?? null;

        // Compression
        $this->compress = $config['compress'] ?? true;
        $this->compressionLevel = $config['compression_level'] ?? 6;

        // Circuit breaker
        $circuitBreaker = $config['circuit_breaker'] ?? [];
        $this->failureThreshold = $circuitBreaker['failure_threshold'] ?? 5;
        $this->circuitResetTimeout = $circuitBreaker['reset_timeout_seconds'] ?? 60;

        // Build default headers
        $this->buildDefaultHeaders();
    }

    /**
     * Creates an HttpExporter with minimal configuration.
     *
     * @param string $endpoint The HTTP endpoint URL
     * @param string|null $apiKey API key for authentication
     * @param array $options Additional options (agent_id, global_tags, etc.)
     */
    public static function create(string $endpoint, ?string $apiKey = null, array $options = []): self
    {
        return new self(array_merge([
            'endpoint' => $endpoint,
            'api_key' => $apiKey,
        ], $options));
    }

    /**
     * Creates an HttpExporter from an AgentRegistration.
     *
     * @param \AgentPHP\Tracing\AgentRegistration $registration The agent registration
     * @param array $options Additional exporter options
     */
    public static function fromRegistration(\AgentPHP\Tracing\AgentRegistration $registration, array $options = []): self
    {
        return new self(array_merge(
            $registration->toExporterConfig(),
            $options
        ));
    }

    /**
     * Sets the associated agent ID.
     *
     * @param string $agentId The agent ID
     */
    public function setAgentId(string $agentId): self
    {
        $this->agentId = $agentId;
        $this->globalTags['agent_id'] = $agentId;

        return $this;
    }

    /**
     * Gets the associated agent ID.
     */
    public function getAgentId(): ?string
    {
        return $this->agentId;
    }

    /**
     * Sets a filter for sensitive data.
     *
     * @param callable $filter Function that receives attributes and returns filtered attributes
     */
    public function setSensitiveDataFilter(callable $filter): self
    {
        $this->sensitiveDataFilter = $filter;

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function export(Span $span): void
    {
        if ($this->isShutdown) {
            return;
        }

        $this->buffer[] = $this->serializeSpan($span);

        if (count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function exportBatch(array $spans): void
    {
        if ($this->isShutdown || empty($spans)) {
            return;
        }

        foreach ($spans as $span) {
            $this->buffer[] = $this->serializeSpan($span);
        }

        if (count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function flush(): void
    {
        if (empty($this->buffer)) {
            return;
        }

        // Check circuit breaker
        if ($this->isCircuitOpen()) {
            $this->writeToFallback($this->buffer);
            $this->buffer = [];
            return;
        }

        $payload = $this->buildPayload($this->buffer);
        $success = $this->sendWithRetry($payload);

        if (!$success) {
            $this->recordFailure();
            $this->writeToFallback($this->buffer);
        } else {
            $this->recordSuccess();
        }

        $this->buffer = [];
    }

    /**
     * {@inheritDoc}
     */
    public function shutdown(): void
    {
        $this->flush();
        $this->isShutdown = true;
    }

    /**
     * Gets the current buffer size.
     */
    public function getBufferSize(): int
    {
        return count($this->buffer);
    }

    /**
     * Checks if the circuit breaker is open.
     */
    public function isCircuitOpen(): bool
    {
        if (!$this->circuitOpen) {
            return false;
        }

        // Check if we should try to close the circuit
        if ($this->lastFailureTime !== null) {
            $elapsed = microtime(true) - $this->lastFailureTime;
            if ($elapsed >= $this->circuitResetTimeout) {
                $this->circuitOpen = false;
                $this->failureCount = 0;
                return false;
            }
        }

        return true;
    }

    /**
     * Serializes a span for export.
     *
     * Format matches dashboard API:
     * {
     *   "id": "span-001",
     *   "trace_id": "trace-uuid-12345",
     *   "parent_span_id": null,
     *   "name": "exec_react",
     *   "kind": "agent",
     *   "start_time_ns": 1700000000000000,
     *   "end_time_ns": 1700000000500000,
     *   "status": "ok",
     *   "attributes": {...},
     *   "llm": {...}
     * }
     */
    private function serializeSpan(Span $span): array
    {
        $data = [
            'id' => $span->getContext()->getSpanId(),
            'trace_id' => $span->getContext()->getTraceId(),
            'parent_span_id' => $span->getContext()->getParentSpanId(),
            'name' => $span->getName(),
            'kind' => $span->getKind(),
            'start_time_ns' => (int) ($span->getStartTime() * 1e9),
            'end_time_ns' => (int) (($span->getEndTime() ?? microtime(true)) * 1e9),
            'status' => $span->getStatus(),
            'attributes' => $this->filterSensitiveData($span->getAttributes()),
        ];

        // Add LLM-specific data
        if ($span->getProvider() !== null || $span->getModel() !== null) {
            $data['llm'] = [
                'provider' => $span->getProvider(),
                'model' => $span->getModel(),
                'input_tokens' => $span->getAttribute('llm.input_tokens'),
                'output_tokens' => $span->getAttribute('llm.output_tokens'),
                'cost_usd' => $span->getCost(),
            ];
        }

        return $data;
    }

    /**
     * Filters sensitive data from attributes.
     */
    private function filterSensitiveData(array $attributes): array
    {
        if ($this->sensitiveDataFilter !== null) {
            return ($this->sensitiveDataFilter)($attributes);
        }

        // Patterns that should NOT be redacted (whitelist)
        $safePatterns = [
            'input_tokens', 'output_tokens', 'total_tokens',  // LLM token counts
            'tokens.total', 'tokens.input', 'tokens.output',
            'authentication_method', 'auth_type',              // Auth metadata (not secrets)
        ];

        // Default sensitive data filter - these patterns indicate secrets
        $sensitivePatterns = [
            'api_key', 'apikey', 'password', 'passwd', 'secret',
            'access_token', 'refresh_token', 'bearer_token', 'auth_token',
            'authorization', 'credential', 'private_key',
            'credit_card', 'ssn', 'social_security',
        ];

        foreach ($attributes as $key => $value) {
            $lowerKey = strtolower($key);

            // Check if it's a safe pattern first
            $isSafe = false;
            foreach ($safePatterns as $safe) {
                if (str_contains($lowerKey, $safe)) {
                    $isSafe = true;
                    break;
                }
            }

            if ($isSafe) {
                continue;
            }

            // Check if it matches a sensitive pattern
            foreach ($sensitivePatterns as $pattern) {
                if (str_contains($lowerKey, $pattern)) {
                    $attributes[$key] = '[REDACTED]';
                    break;
                }
            }
        }

        return $attributes;
    }

    /**
     * Builds the payload for sending.
     *
     * Format matches dashboard API:
     * {
     *   "agent_id": "customer-support-01",
     *   "trace_id": "trace-uuid-12345",
     *   "name": "Consulta de Devolución",
     *   "spans": [...]
     * }
     */
    private function buildPayload(array $spans): array
    {
        // Get trace_id from the first span (all spans in a batch should have the same trace_id)
        $traceId = !empty($spans) ? ($spans[0]['trace_id'] ?? null) : null;

        // Get trace name from the root span (the one without parent)
        $traceName = 'trace';
        foreach ($spans as $span) {
            if ($span['parent_span_id'] === null) {
                $traceName = $span['name'];
                break;
            }
        }

        $payload = [
            'agent_id' => $this->agentId,
            'trace_id' => $traceId,
            'name' => $traceName,
            'spans' => $spans,
        ];

        return $payload;
    }

    /**
     * Sends payload with retry logic.
     */
    private function sendWithRetry(array $payload): bool
    {
        $attempts = 0;
        $delay = $this->retryDelayMs;

        while ($attempts < $this->maxRetries) {
            try {
                $success = $this->send($payload);
                if ($success) {
                    return true;
                }
            } catch (\Throwable $e) {
                error_log(sprintf(
                    'HttpExporter: Send failed (attempt %d/%d): %s',
                    $attempts + 1,
                    $this->maxRetries,
                    $e->getMessage()
                ));
            }

            $attempts++;
            if ($attempts < $this->maxRetries) {
                usleep((int) ($delay * 1000));
                $delay = (int) ($delay * $this->retryMultiplier);
            }
        }

        return false;
    }

    /**
     * Sends payload to the endpoint.
     */
    private function send(array $payload): bool
    {
        echo "[HttpExporter] Sending to {$this->endpoint}\n";
        echo "[HttpExporter] Agent ID: {$this->agentId}\n";
        echo "[HttpExporter] Spans: " . count($payload['spans'] ?? []) . "\n";

        if (!function_exists('curl_init')) {
            return $this->sendWithFileGetContents($payload);
        }

        $ch = curl_init($this->endpoint);

        $headers = $this->buildRequestHeaders();
        $jsonPayload = json_encode($payload);

        echo "[HttpExporter] Payload size: " . strlen($jsonPayload) . " bytes\n";

        // Compress if enabled and payload is large enough
        // Skip compression for localhost (development) as it requires special server config
        $isLocalhost = str_contains($this->endpoint, 'localhost') || str_contains($this->endpoint, '127.0.0.1');
        if ($this->compress && strlen($jsonPayload) > 1024 && !$isLocalhost) {
            $compressed = gzencode($jsonPayload, $this->compressionLevel);
            if ($compressed !== false) {
                $jsonPayload = $compressed;
                $headers[] = 'Content-Encoding: gzip';
            }
        }

        // Add signature for integrity verification
        if ($this->apiKey !== null) {
            $signature = hash_hmac('sha256', $jsonPayload, $this->apiKey);
            $headers[] = 'X-Signature: ' . $signature;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        echo "[HttpExporter] HTTP {$httpCode}\n";

        if ($response === false || $errno !== 0) {
            echo "[HttpExporter] ERROR: cURL {$errno}: {$error}\n";
            error_log('HttpExporter: cURL error: ' . $error);
            return false;
        }

        echo "[HttpExporter] Response: {$response}\n";

        $success = $httpCode >= 200 && $httpCode < 300;
        echo "[HttpExporter] " . ($success ? "SUCCESS" : "FAILED") . "\n";

        return $success;
    }

    /**
     * Fallback send method using file_get_contents.
     */
    private function sendWithFileGetContents(array $payload): bool
    {
        $jsonPayload = json_encode($payload);
        $headers = [];

        foreach ($this->buildRequestHeaders() as $header) {
            $headers[] = $header;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $jsonPayload,
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($this->endpoint, false, $context);

        if ($response === false) {
            return false;
        }

        // Check response headers for status code
        if (isset($http_response_header[0])) {
            preg_match('/HTTP\/\d\.\d\s+(\d+)/', $http_response_header[0], $matches);
            $statusCode = isset($matches[1]) ? (int) $matches[1] : 0;
            return $statusCode >= 200 && $statusCode < 300;
        }

        return true;
    }

    /**
     * Builds default headers.
     */
    private function buildDefaultHeaders(): void
    {
        $this->headers = array_merge([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-SDK-Version' => '1.5.0',
            'X-SDK-Language' => 'php',
        ], $this->headers);

        if ($this->apiKey !== null) {
            $this->headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }
    }

    /**
     * Builds request headers as array of strings.
     */
    private function buildRequestHeaders(): array
    {
        $headers = [];
        foreach ($this->headers as $key => $value) {
            $headers[] = $key . ': ' . $value;
        }
        return $headers;
    }

    /**
     * Writes spans to fallback storage.
     */
    private function writeToFallback(array $spans): void
    {
        if ($this->fallbackPath === null) {
            return;
        }

        $dir = dirname($this->fallbackPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $handle = @fopen($this->fallbackPath, 'a');
        if ($handle === false) {
            error_log('HttpExporter: Unable to write to fallback file: ' . $this->fallbackPath);
            return;
        }

        foreach ($spans as $span) {
            fwrite($handle, json_encode($span) . "\n");
        }

        fclose($handle);
    }

    /**
     * Records a failure for circuit breaker.
     */
    private function recordFailure(): void
    {
        $this->failureCount++;
        $this->lastFailureTime = microtime(true);

        if ($this->failureCount >= $this->failureThreshold) {
            $this->circuitOpen = true;
            error_log('HttpExporter: Circuit breaker opened after ' . $this->failureCount . ' failures');
        }
    }

    /**
     * Records a success for circuit breaker.
     */
    private function recordSuccess(): void
    {
        $this->failureCount = 0;
        $this->circuitOpen = false;
    }
}
