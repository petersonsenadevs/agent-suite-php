<?php

declare(strict_types=1);

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

/**
 * Exports traces using a custom callback.
 *
 * Useful for integrating with custom logging systems or
 * implementing custom export logic.
 */
class CallbackExporter implements TraceExporter
{
    /** @var callable The export callback */
    private $callback;

    /** @var callable|null The batch export callback */
    private $batchCallback;

    /** @var callable|null The flush callback */
    private $flushCallback;

    /** @var bool Whether the exporter is shut down */
    private bool $isShutdown = false;

    /**
     * Creates a new CallbackExporter.
     *
     * @param callable $callback Single span callback: fn(Span $span): void
     * @param callable|null $batchCallback Batch callback: fn(Span[] $spans): void
     * @param callable|null $flushCallback Flush callback: fn(): void
     */
    public function __construct(
        callable $callback,
        ?callable $batchCallback = null,
        ?callable $flushCallback = null
    ) {
        $this->callback = $callback;
        $this->batchCallback = $batchCallback;
        $this->flushCallback = $flushCallback;
    }

    /**
     * {@inheritDoc}
     */
    public function export(Span $span): void
    {
        if ($this->isShutdown) {
            return;
        }

        ($this->callback)($span);
    }

    /**
     * {@inheritDoc}
     */
    public function exportBatch(array $spans): void
    {
        if ($this->isShutdown || empty($spans)) {
            return;
        }

        if ($this->batchCallback !== null) {
            ($this->batchCallback)($spans);
        } else {
            foreach ($spans as $span) {
                $this->export($span);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function flush(): void
    {
        if ($this->flushCallback !== null) {
            ($this->flushCallback)();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function shutdown(): void
    {
        $this->flush();
        $this->isShutdown = true;
    }
}
