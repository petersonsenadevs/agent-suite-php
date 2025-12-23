<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use JsonSerializable;

/**
 * Represents the context for a span in a distributed trace.
 *
 * SpanContext carries trace identification across process boundaries.
 */
class SpanContext implements JsonSerializable
{
    /** @var string The trace ID (shared across all spans in a trace) */
    private string $traceId;

    /** @var string The span ID */
    private string $spanId;

    /** @var string|null Parent span ID */
    private ?string $parentSpanId;

    /** @var array Baggage items (key-value pairs propagated across spans) */
    private array $baggage = [];

    /**
     * Creates a new SpanContext.
     *
     * @param string $traceId The trace ID
     * @param string $spanId The span ID
     * @param string|null $parentSpanId The parent span ID
     */
    public function __construct(
        string $traceId,
        string $spanId,
        ?string $parentSpanId = null
    ) {
        $this->traceId = $traceId;
        $this->spanId = $spanId;
        $this->parentSpanId = $parentSpanId;
    }

    /**
     * Creates a new root context (no parent).
     */
    public static function createRoot(): self
    {
        return new self(
            self::generateId(32),
            self::generateId(16),
            null
        );
    }

    /**
     * Creates a child context from this context.
     */
    public function createChild(): self
    {
        $child = new self(
            $this->traceId,
            self::generateId(16),
            $this->spanId
        );

        // Inherit baggage
        $child->baggage = $this->baggage;

        return $child;
    }

    /**
     * Gets the trace ID.
     */
    public function getTraceId(): string
    {
        return $this->traceId;
    }

    /**
     * Gets the span ID.
     */
    public function getSpanId(): string
    {
        return $this->spanId;
    }

    /**
     * Gets the parent span ID.
     */
    public function getParentSpanId(): ?string
    {
        return $this->parentSpanId;
    }

    /**
     * Checks if this is a root context.
     */
    public function isRoot(): bool
    {
        return $this->parentSpanId === null;
    }

    /**
     * Sets a baggage item.
     *
     * @param string $key The key
     * @param string $value The value
     */
    public function setBaggage(string $key, string $value): self
    {
        $this->baggage[$key] = $value;

        return $this;
    }

    /**
     * Gets a baggage item.
     *
     * @param string $key The key
     * @param string|null $default Default value
     */
    public function getBaggage(string $key, ?string $default = null): ?string
    {
        return $this->baggage[$key] ?? $default;
    }

    /**
     * Gets all baggage items.
     */
    public function getAllBaggage(): array
    {
        return $this->baggage;
    }

    /**
     * Converts to array.
     */
    public function toArray(): array
    {
        return [
            'trace_id' => $this->traceId,
            'span_id' => $this->spanId,
            'parent_span_id' => $this->parentSpanId,
            'baggage' => $this->baggage,
        ];
    }

    /**
     * Creates from array.
     */
    public static function fromArray(array $data): self
    {
        $context = new self(
            $data['trace_id'],
            $data['span_id'],
            $data['parent_span_id'] ?? null
        );

        if (isset($data['baggage'])) {
            $context->baggage = $data['baggage'];
        }

        return $context;
    }

    /**
     * Converts to W3C Trace Context header format.
     */
    public function toTraceParent(): string
    {
        return sprintf(
            '00-%s-%s-01',
            $this->traceId,
            $this->spanId
        );
    }

    /**
     * Creates from W3C Trace Context header.
     *
     * @param string $traceParent The traceparent header value
     */
    public static function fromTraceParent(string $traceParent): ?self
    {
        $parts = explode('-', $traceParent);

        if (count($parts) !== 4 || $parts[0] !== '00') {
            return null;
        }

        return new self($parts[1], $parts[2], null);
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Generates a random hex ID.
     *
     * @param int $length The length in hex characters
     */
    private static function generateId(int $length): string
    {
        return bin2hex(random_bytes($length / 2));
    }
}
