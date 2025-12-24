<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

/**
 * Main tracer class for distributed tracing.
 *
 * The Tracer is responsible for creating and managing spans,
 * maintaining the current context, and exporting traces.
 */
class Tracer
{
    /** @var Tracer|null Singleton instance */
    private static ?Tracer $instance = null;

    /** @var bool Whether tracing is enabled */
    private bool $enabled = true;

    /** @var string The service name */
    private string $serviceName;

    /** @var array<TraceExporter> Registered exporters */
    private array $exporters = [];

    /** @var Span|null Current active span */
    private ?Span $currentSpan = null;

    /** @var array<string, Span> Active spans by ID */
    private array $activeSpans = [];

    /** @var array<Span> Completed spans pending export */
    private array $completedSpans = [];

    /** @var array Global attributes added to all spans */
    private array $globalAttributes = [];

    /** @var Span|null The last completed root span */
    private ?Span $lastTrace = null;

    /** @var int Maximum spans to buffer before auto-export */
    private int $maxBufferSize = 100;

    /** @var bool Whether to auto-export on buffer full */
    private bool $autoExport = true;

    /**
     * Creates a new Tracer.
     *
     * @param string $serviceName The service name
     */
    public function __construct(string $serviceName = 'agent-php')
    {
        $this->serviceName = $serviceName;
    }

    /**
     * Gets the singleton instance.
     *
     * @param string $serviceName Optional service name for initialization
     */
    public static function getInstance(string $serviceName = 'agent-php'): self
    {
        if (self::$instance === null) {
            self::$instance = new self($serviceName);
        }

        return self::$instance;
    }

    /**
     * Resets the singleton instance (useful for testing).
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    /**
     * Enables or disables tracing.
     *
     * @param bool $enabled Whether to enable tracing
     */
    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    /**
     * Checks if tracing is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Adds an exporter.
     *
     * @param TraceExporter $exporter The exporter to add
     */
    public function addExporter(TraceExporter $exporter): self
    {
        $this->exporters[] = $exporter;

        return $this;
    }

    /**
     * Removes all exporters.
     */
    public function clearExporters(): self
    {
        $this->exporters = [];

        return $this;
    }

    /**
     * Sets global attributes added to all spans.
     *
     * @param array $attributes The attributes
     */
    public function setGlobalAttributes(array $attributes): self
    {
        $this->globalAttributes = $attributes;

        return $this;
    }

    /**
     * Adds a global attribute.
     *
     * @param string $key The key
     * @param mixed $value The value
     */
    public function addGlobalAttribute(string $key, $value): self
    {
        $this->globalAttributes[$key] = $value;

        return $this;
    }

    /**
     * Sets the maximum buffer size.
     *
     * @param int $size The maximum size
     */
    public function setMaxBufferSize(int $size): self
    {
        $this->maxBufferSize = max(1, $size);

        return $this;
    }

    /**
     * Starts a new trace (root span).
     *
     * @param string $name The span name
     * @param string $kind The span kind
     * @param array $attributes Initial attributes
     */
    public function startTrace(string $name, string $kind = Span::KIND_INTERNAL, array $attributes = []): Span
    {
        if (!$this->enabled) {
            return $this->createNoOpSpan($name, $kind);
        }

        $span = new Span($name, $kind);
        $this->applyGlobalAttributes($span);
        $span->setAttributes($attributes);
        $span->setAttribute('service.name', $this->serviceName);

        $this->currentSpan = $span;
        $this->activeSpans[$span->getContext()->getSpanId()] = $span;

        return $span;
    }

    /**
     * Starts a new span.
     *
     * If a parent span is provided, the new span will be a child of it.
     * Otherwise, it will be a child of the current active span,
     * or a new root span if there's no active span.
     *
     * @param string $name The span name
     * @param string $kind The span kind
     * @param Span|null $parent The parent span
     * @param array $attributes Initial attributes
     */
    public function startSpan(
        string $name,
        string $kind = Span::KIND_INTERNAL,
        ?Span $parent = null,
        array $attributes = []
    ): Span {
        if (!$this->enabled) {
            return $this->createNoOpSpan($name, $kind);
        }

        $parentSpan = $parent ?? $this->currentSpan;

        if ($parentSpan !== null) {
            $span = $parentSpan->createChild($name, $kind);
        } else {
            $span = new Span($name, $kind);
        }

        $this->applyGlobalAttributes($span);
        $span->setAttributes($attributes);

        $this->currentSpan = $span;
        $this->activeSpans[$span->getContext()->getSpanId()] = $span;

        return $span;
    }

    /**
     * Ends a span.
     *
     * @param Span $span The span to end
     */
    public function endSpan(Span $span): void
    {
        if (!$this->enabled) {
            return;
        }

        $span->end();

        $spanId = $span->getContext()->getSpanId();
        unset($this->activeSpans[$spanId]);

        // Update current span to parent
        if ($this->currentSpan === $span) {
            $parentId = $span->getContext()->getParentSpanId();
            $this->currentSpan = $parentId !== null
                ? ($this->activeSpans[$parentId] ?? null)
                : null;
        }

        // If this is a root span, save as last trace
        if ($span->getContext()->isRoot()) {
            $this->lastTrace = $span;
        }

        // Add to completed spans
        $this->completedSpans[] = $span;

        // Auto-export if buffer is full
        if ($this->autoExport && count($this->completedSpans) >= $this->maxBufferSize) {
            $this->flush();
        }
    }

    /**
     * Gets the current active span.
     */
    public function getCurrentSpan(): ?Span
    {
        return $this->currentSpan;
    }

    /**
     * Sets the current active span.
     *
     * @param Span|null $span The span to set as current
     */
    public function setCurrentSpan(?Span $span): self
    {
        $this->currentSpan = $span;

        if ($span !== null) {
            $this->activeSpans[$span->getContext()->getSpanId()] = $span;
        }

        return $this;
    }

    /**
     * Gets the last completed root trace.
     */
    public function getLastTrace(): ?Span
    {
        return $this->lastTrace;
    }

    /**
     * Gets a span by ID.
     *
     * @param string $spanId The span ID
     */
    public function getSpan(string $spanId): ?Span
    {
        return $this->activeSpans[$spanId] ?? null;
    }

    /**
     * Adds an event to the current span.
     *
     * @param string $name The event name
     * @param array $attributes Event attributes
     */
    public function addEvent(string $name, array $attributes = []): void
    {
        if ($this->currentSpan !== null && $this->enabled) {
            $this->currentSpan->addEvent($name, $attributes);
        }
    }

    /**
     * Sets an attribute on the current span.
     *
     * @param string $key The attribute key
     * @param mixed $value The attribute value
     */
    public function setAttribute(string $key, $value): void
    {
        if ($this->currentSpan !== null && $this->enabled) {
            $this->currentSpan->setAttribute($key, $value);
        }
    }

    /**
     * Records an exception on the current span.
     *
     * @param \Throwable $exception The exception
     */
    public function recordException(\Throwable $exception): void
    {
        if ($this->currentSpan !== null && $this->enabled) {
            $this->currentSpan->recordException($exception);
        }
    }

    /**
     * Executes a callable within a span.
     *
     * @param string $name The span name
     * @param callable $callback The callable to execute
     * @param string $kind The span kind
     * @param array $attributes Initial attributes
     *
     * @return mixed The callable's return value
     */
    public function trace(
        string $name,
        callable $callback,
        string $kind = Span::KIND_INTERNAL,
        array $attributes = []
    ) {
        $span = $this->startSpan($name, $kind, null, $attributes);

        try {
            $result = $callback($span);
            $span->setStatus(Span::STATUS_OK);

            return $result;
        } catch (\Throwable $e) {
            $span->recordException($e);

            throw $e;
        } finally {
            $this->endSpan($span);
        }
    }

    /**
     * Flushes all completed spans to exporters.
     */
    public function flush(): void
    {
        if (empty($this->exporters)) {
            return;
        }

        // Get pending spans
        $spans = $this->completedSpans;
        $this->completedSpans = [];

        foreach ($this->exporters as $exporter) {
            try {
                // Send any pending spans
                if (!empty($spans)) {
                    $exporter->exportBatch($spans);
                }
                // Force flush the exporter's internal buffer
                $exporter->flush();
            } catch (\Throwable $e) {
                // Log error but don't throw
                error_log(sprintf(
                    'Tracer: Failed to export spans: %s',
                    $e->getMessage()
                ));
            }
        }
    }

    /**
     * Shuts down the tracer.
     *
     * Flushes all pending spans and shuts down exporters.
     */
    public function shutdown(): void
    {
        $this->flush();

        foreach ($this->exporters as $exporter) {
            try {
                $exporter->shutdown();
            } catch (\Throwable $e) {
                error_log(sprintf(
                    'Tracer: Failed to shutdown exporter: %s',
                    $e->getMessage()
                ));
            }
        }

        $this->exporters = [];
        $this->activeSpans = [];
        $this->currentSpan = null;
    }

    /**
     * Gets the service name.
     */
    public function getServiceName(): string
    {
        return $this->serviceName;
    }

    /**
     * Gets statistics about the tracer.
     */
    public function getStats(): array
    {
        return [
            'enabled' => $this->enabled,
            'service_name' => $this->serviceName,
            'active_spans' => count($this->activeSpans),
            'pending_spans' => count($this->completedSpans),
            'exporters' => count($this->exporters),
            'has_current_span' => $this->currentSpan !== null,
        ];
    }

    /**
     * Applies global attributes to a span.
     */
    private function applyGlobalAttributes(Span $span): void
    {
        foreach ($this->globalAttributes as $key => $value) {
            $span->setAttribute($key, $value);
        }
    }

    /**
     * Creates a no-op span for when tracing is disabled.
     */
    private function createNoOpSpan(string $name, string $kind): Span
    {
        $span = new Span($name, $kind);
        $span->end();

        return $span;
    }
}
