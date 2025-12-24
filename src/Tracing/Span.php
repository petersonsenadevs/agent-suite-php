<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use JsonSerializable;
use Throwable;

/**
 * Represents a single operation within a trace.
 *
 * A span represents a unit of work, such as an LLM call, tool execution,
 * or agent operation. Spans can be nested to represent parent-child
 * relationships.
 */
class Span implements JsonSerializable
{
    /** Span kinds */
    public const KIND_INTERNAL = 'internal';
    public const KIND_AGENT = 'agent';
    public const KIND_LLM = 'llm';
    public const KIND_TOOL = 'tool';
    public const KIND_ORCHESTRATOR = 'orchestrator';
    public const KIND_WORKFLOW = 'workflow';

    /** Span statuses */
    public const STATUS_UNSET = 'unset';
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';

    /** @var SpanContext The span context */
    private SpanContext $context;

    /** @var string The span name */
    private string $name;

    /** @var string The span kind */
    private string $kind;

    /** @var float Start time in microseconds */
    private float $startTime;

    /** @var float|null End time in microseconds */
    private ?float $endTime = null;

    /** @var string The span status */
    private string $status = self::STATUS_UNSET;

    /** @var string|null Status message (especially for errors) */
    private ?string $statusMessage = null;

    /** @var array Span attributes (metadata) */
    private array $attributes = [];

    /** @var array Events that occurred during the span */
    private array $events = [];

    /** @var array Links to other spans */
    private array $links = [];

    /** @var Span[] Child spans */
    private array $children = [];

    /** LLM-specific attributes */
    private ?string $model = null;
    private ?string $provider = null;
    private ?int $inputTokens = null;
    private ?int $outputTokens = null;
    private ?float $cost = null;

    /**
     * Creates a new Span.
     *
     * @param string $name The span name
     * @param string $kind The span kind
     * @param SpanContext|null $context The span context
     */
    public function __construct(
        string $name,
        string $kind = self::KIND_INTERNAL,
        ?SpanContext $context = null
    ) {
        $this->name = $name;
        $this->kind = $kind;
        $this->context = $context ?? SpanContext::createRoot();
        $this->startTime = microtime(true);
    }

    /**
     * Creates a new span.
     *
     * @param string $name The span name
     * @param string $kind The span kind
     */
    public static function create(string $name, string $kind = self::KIND_INTERNAL): self
    {
        return new self($name, $kind);
    }

    /**
     * Creates a child span.
     *
     * @param string $name The child span name
     * @param string $kind The child span kind
     */
    public function createChild(string $name, string $kind = self::KIND_INTERNAL): self
    {
        $child = new self($name, $kind, $this->context->createChild());
        $this->children[] = $child;

        return $child;
    }

    /**
     * Ends the span.
     */
    public function end(): self
    {
        if ($this->endTime === null) {
            $this->endTime = microtime(true);
        }

        if ($this->status === self::STATUS_UNSET) {
            $this->status = self::STATUS_OK;
        }

        return $this;
    }

    /**
     * Sets the span status.
     *
     * @param string $status The status
     * @param string|null $message Optional message
     */
    public function setStatus(string $status, ?string $message = null): self
    {
        $this->status = $status;
        $this->statusMessage = $message;

        return $this;
    }

    /**
     * Records an exception.
     *
     * @param Throwable $exception The exception
     */
    public function recordException(Throwable $exception): self
    {
        $this->setStatus(self::STATUS_ERROR, $exception->getMessage());

        $this->addEvent('exception', [
            'exception.type' => get_class($exception),
            'exception.message' => $exception->getMessage(),
            'exception.stacktrace' => $exception->getTraceAsString(),
        ]);

        return $this;
    }

    /**
     * Sets an attribute.
     *
     * @param string $key The attribute key
     * @param mixed $value The attribute value
     */
    public function setAttribute(string $key, $value): self
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    /**
     * Sets multiple attributes.
     *
     * @param array $attributes The attributes
     */
    public function setAttributes(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    /**
     * Gets an attribute.
     *
     * @param string $key The attribute key
     * @param mixed $default Default value
     */
    public function getAttribute(string $key, $default = null)
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * Gets all attributes.
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Adds an event.
     *
     * @param string $name The event name
     * @param array $attributes Event attributes
     */
    public function addEvent(string $name, array $attributes = []): self
    {
        $this->events[] = [
            'name' => $name,
            'timestamp' => microtime(true),
            'attributes' => $attributes,
        ];

        return $this;
    }

    /**
     * Adds a link to another span.
     *
     * @param SpanContext $context The linked span context
     * @param array $attributes Link attributes
     */
    public function addLink(SpanContext $context, array $attributes = []): self
    {
        $this->links[] = [
            'context' => $context->toArray(),
            'attributes' => $attributes,
        ];

        return $this;
    }

    /**
     * Sets LLM-specific attributes.
     *
     * Cost is automatically calculated from provider, model, and token counts
     * if not explicitly provided.
     *
     * @param string $provider The provider name
     * @param string $model The model name
     * @param int|null $inputTokens Input tokens
     * @param int|null $outputTokens Output tokens
     * @param float|null $cost Estimated cost (auto-calculated if null)
     */
    public function setLLMAttributes(
        string $provider,
        string $model,
        ?int $inputTokens = null,
        ?int $outputTokens = null,
        ?float $cost = null
    ): self {
        $this->provider = $provider;
        $this->model = $model;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;

        // Auto-calculate cost if not provided
        if ($cost === null && $inputTokens !== null && $outputTokens !== null) {
            $cost = ModelPricing::calculate($provider, $model, $inputTokens, $outputTokens);
        }
        $this->cost = $cost;

        $this->setAttribute('llm.provider', $provider);
        $this->setAttribute('llm.model', $model);

        if ($inputTokens !== null) {
            $this->setAttribute('llm.input_tokens', $inputTokens);
        }
        if ($outputTokens !== null) {
            $this->setAttribute('llm.output_tokens', $outputTokens);
        }
        if ($cost !== null && $cost > 0) {
            $this->setAttribute('llm.cost_usd', $cost);
        }

        return $this;
    }

    /**
     * Gets the span context.
     */
    public function getContext(): SpanContext
    {
        return $this->context;
    }

    /**
     * Gets the span name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the span kind.
     */
    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * Gets the start time.
     */
    public function getStartTime(): float
    {
        return $this->startTime;
    }

    /**
     * Gets the end time.
     */
    public function getEndTime(): ?float
    {
        return $this->endTime;
    }

    /**
     * Gets the duration in milliseconds.
     */
    public function getDurationMs(): ?float
    {
        if ($this->endTime === null) {
            return null;
        }

        return ($this->endTime - $this->startTime) * 1000;
    }

    /**
     * Gets the status.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Gets the status message.
     */
    public function getStatusMessage(): ?string
    {
        return $this->statusMessage;
    }

    /**
     * Checks if the span has ended.
     */
    public function hasEnded(): bool
    {
        return $this->endTime !== null;
    }

    /**
     * Checks if the span is recording.
     */
    public function isRecording(): bool
    {
        return $this->endTime === null;
    }

    /**
     * Gets events.
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    /**
     * Gets links.
     */
    public function getLinks(): array
    {
        return $this->links;
    }

    /**
     * Gets child spans.
     */
    public function getChildren(): array
    {
        return $this->children;
    }

    /**
     * Gets total tokens (input + output).
     */
    public function getTotalTokens(): ?int
    {
        if ($this->inputTokens === null && $this->outputTokens === null) {
            return null;
        }

        return ($this->inputTokens ?? 0) + ($this->outputTokens ?? 0);
    }

    /**
     * Gets the model.
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * Gets the provider.
     */
    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * Gets the cost.
     */
    public function getCost(): ?float
    {
        return $this->cost;
    }

    /**
     * Converts to array.
     */
    public function toArray(): array
    {
        $data = [
            'trace_id' => $this->context->getTraceId(),
            'span_id' => $this->context->getSpanId(),
            'parent_span_id' => $this->context->getParentSpanId(),
            'name' => $this->name,
            'kind' => $this->kind,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'duration_ms' => $this->getDurationMs(),
            'status' => $this->status,
            'status_message' => $this->statusMessage,
            'attributes' => $this->attributes,
        ];

        if (!empty($this->events)) {
            $data['events'] = $this->events;
        }

        if (!empty($this->links)) {
            $data['links'] = $this->links;
        }

        if (!empty($this->children)) {
            $data['children'] = array_map(fn($c) => $c->toArray(), $this->children);
        }

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
