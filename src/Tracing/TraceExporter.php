<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

/**
 * Interface for trace exporters.
 *
 * Exporters are responsible for sending trace data to external
 * systems or storage backends.
 */
interface TraceExporter
{
    /**
     * Exports a single span.
     *
     * @param Span $span The span to export
     */
    public function export(Span $span): void;

    /**
     * Exports multiple spans.
     *
     * @param Span[] $spans The spans to export
     */
    public function exportBatch(array $spans): void;

    /**
     * Flushes any pending exports.
     *
     * This should be called before application shutdown to ensure
     * all spans are exported.
     */
    public function flush(): void;

    /**
     * Shuts down the exporter.
     *
     * After shutdown, the exporter should not accept new exports.
     */
    public function shutdown(): void;
}
