<?php

declare(strict_types=1);

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

/**
 * Exports traces in OpenTelemetry Protocol (OTLP) format.
 *
 * Supports sending traces to OTEL collectors like Jaeger, Zipkin,
 * or any OTLP-compatible backend.
 */
class OpenTelemetryExporter implements TraceExporter
{
    /** @var string OTLP endpoint URL */
    private string $endpoint;

    /** @var array HTTP headers */
    private array $headers;

    /** @var int Timeout in seconds */
    private int $timeout;

    /** @var string Service name */
    private string $serviceName;

    /** @var array Resource attributes */
    private array $resourceAttributes;

    /** @var bool Whether the exporter is shut down */
    private bool $isShutdown = false;

    /** @var array Buffered spans */
    private array $buffer = [];

    /** @var int Buffer size before auto-send */
    private int $batchSize;

    /**
     * Creates a new OpenTelemetryExporter.
     *
     * @param string $endpoint OTLP endpoint URL
     * @param string $serviceName Service name
     * @param array $headers HTTP headers
     * @param int $timeout Timeout in seconds
     * @param int $batchSize Batch size before auto-send
     */
    public function __construct(
        string $endpoint = 'http://localhost:4318/v1/traces',
        string $serviceName = 'agent-php',
        array $headers = [],
        int $timeout = 30,
        int $batchSize = 100
    ) {
        $this->endpoint = rtrim($endpoint, '/');
        $this->serviceName = $serviceName;
        $this->headers = array_merge([
            'Content-Type' => 'application/json',
        ], $headers);
        $this->timeout = $timeout;
        $this->batchSize = $batchSize;

        $this->resourceAttributes = [
            'service.name' => $serviceName,
            'telemetry.sdk.name' => 'agent-php',
            'telemetry.sdk.language' => 'php',
            'telemetry.sdk.version' => '1.0.0',
        ];
    }

    /**
     * Sets resource attributes.
     *
     * @param array $attributes The attributes
     */
    public function setResourceAttributes(array $attributes): self
    {
        $this->resourceAttributes = array_merge($this->resourceAttributes, $attributes);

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

        $this->buffer[] = $span;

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

        $this->buffer = array_merge($this->buffer, $spans);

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

        $spans = $this->buffer;
        $this->buffer = [];

        $payload = $this->buildPayload($spans);
        $this->send($payload);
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
     * Builds the OTLP payload.
     *
     * @param Span[] $spans The spans to export
     */
    private function buildPayload(array $spans): array
    {
        $otlpSpans = [];

        foreach ($spans as $span) {
            $otlpSpans[] = $this->convertSpan($span);
        }

        return [
            'resourceSpans' => [
                [
                    'resource' => [
                        'attributes' => $this->convertAttributes($this->resourceAttributes),
                    ],
                    'scopeSpans' => [
                        [
                            'scope' => [
                                'name' => 'agent-php',
                                'version' => '1.0.0',
                            ],
                            'spans' => $otlpSpans,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Converts a span to OTLP format.
     */
    private function convertSpan(Span $span): array
    {
        $otlpSpan = [
            'traceId' => $span->getContext()->getTraceId(),
            'spanId' => $span->getContext()->getSpanId(),
            'name' => $span->getName(),
            'kind' => $this->convertKind($span->getKind()),
            'startTimeUnixNano' => (int) ($span->getStartTime() * 1e9),
            'endTimeUnixNano' => (int) (($span->getEndTime() ?? microtime(true)) * 1e9),
            'attributes' => $this->convertAttributes($span->getAttributes()),
            'status' => $this->convertStatus($span->getStatus(), $span->getStatusMessage()),
        ];

        $parentId = $span->getContext()->getParentSpanId();
        if ($parentId !== null) {
            $otlpSpan['parentSpanId'] = $parentId;
        }

        // Events
        $events = $span->getEvents();
        if (!empty($events)) {
            $otlpSpan['events'] = array_map(function ($event) {
                return [
                    'name' => $event['name'],
                    'timeUnixNano' => (int) ($event['timestamp'] * 1e9),
                    'attributes' => $this->convertAttributes($event['attributes'] ?? []),
                ];
            }, $events);
        }

        // Links
        $links = $span->getLinks();
        if (!empty($links)) {
            $otlpSpan['links'] = array_map(function ($link) {
                return [
                    'traceId' => $link['context']['trace_id'],
                    'spanId' => $link['context']['span_id'],
                    'attributes' => $this->convertAttributes($link['attributes'] ?? []),
                ];
            }, $links);
        }

        return $otlpSpan;
    }

    /**
     * Converts span kind to OTLP format.
     */
    private function convertKind(string $kind): int
    {
        return match ($kind) {
            Span::KIND_INTERNAL => 1, // SPAN_KIND_INTERNAL
            Span::KIND_AGENT => 1,
            Span::KIND_LLM => 3, // SPAN_KIND_CLIENT (making LLM calls)
            Span::KIND_TOOL => 1,
            Span::KIND_ORCHESTRATOR => 1,
            Span::KIND_WORKFLOW => 1,
            default => 0, // SPAN_KIND_UNSPECIFIED
        };
    }

    /**
     * Converts status to OTLP format.
     */
    private function convertStatus(string $status, ?string $message): array
    {
        $code = match ($status) {
            Span::STATUS_OK => 1, // STATUS_CODE_OK
            Span::STATUS_ERROR => 2, // STATUS_CODE_ERROR
            default => 0, // STATUS_CODE_UNSET
        };

        $result = ['code' => $code];

        if ($message !== null) {
            $result['message'] = $message;
        }

        return $result;
    }

    /**
     * Converts attributes to OTLP format.
     */
    private function convertAttributes(array $attributes): array
    {
        $result = [];

        foreach ($attributes as $key => $value) {
            $result[] = [
                'key' => $key,
                'value' => $this->convertValue($value),
            ];
        }

        return $result;
    }

    /**
     * Converts a value to OTLP format.
     */
    private function convertValue(mixed $value): array
    {
        if (is_string($value)) {
            return ['stringValue' => $value];
        }

        if (is_int($value)) {
            return ['intValue' => (string) $value];
        }

        if (is_float($value)) {
            return ['doubleValue' => $value];
        }

        if (is_bool($value)) {
            return ['boolValue' => $value];
        }

        if (is_array($value)) {
            return ['stringValue' => json_encode($value)];
        }

        return ['stringValue' => (string) $value];
    }

    /**
     * Sends the payload to the OTLP endpoint.
     */
    private function send(array $payload): void
    {
        $json = json_encode($payload);

        $ch = curl_init($this->endpoint);

        if ($ch === false) {
            error_log('OpenTelemetryExporter: Failed to initialize cURL');

            return;
        }

        $headers = [];
        foreach ($this->headers as $key => $value) {
            $headers[] = "{$key}: {$value}";
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($response === false || $httpCode >= 400) {
            error_log(sprintf(
                'OpenTelemetryExporter: Failed to send traces (HTTP %d): %s',
                $httpCode,
                $error ?: 'Unknown error'
            ));
        }
    }
}
