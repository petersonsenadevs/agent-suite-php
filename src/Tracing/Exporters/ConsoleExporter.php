<?php

declare(strict_types=1);

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

/**
 * Exports traces to the console with formatted output.
 *
 * Useful for development and debugging.
 */
class ConsoleExporter implements TraceExporter
{
    /** Output format: compact */
    public const FORMAT_COMPACT = 'compact';

    /** Output format: detailed */
    public const FORMAT_DETAILED = 'detailed';

    /** Output format: tree */
    public const FORMAT_TREE = 'tree';

    /** @var string Output format */
    private string $format;

    /** @var bool Whether to use colors */
    private bool $useColors;

    /** @var resource Output stream */
    private $stream;

    /** @var bool Whether the exporter is shut down */
    private bool $isShutdown = false;

    /** ANSI color codes */
    private const COLORS = [
        'reset' => "\033[0m",
        'bold' => "\033[1m",
        'dim' => "\033[2m",
        'red' => "\033[31m",
        'green' => "\033[32m",
        'yellow' => "\033[33m",
        'blue' => "\033[34m",
        'magenta' => "\033[35m",
        'cyan' => "\033[36m",
        'white' => "\033[37m",
    ];

    /**
     * Creates a new ConsoleExporter.
     *
     * @param string $format Output format
     * @param bool $useColors Whether to use ANSI colors
     * @param resource|null $stream Output stream (defaults to STDOUT)
     */
    public function __construct(
        string $format = self::FORMAT_COMPACT,
        bool $useColors = true,
        $stream = null
    ) {
        $this->format = $format;
        $this->useColors = $useColors && $this->supportsColors();
        $this->stream = $stream ?? STDOUT;
    }

    /**
     * {@inheritDoc}
     */
    public function export(Span $span): void
    {
        if ($this->isShutdown) {
            return;
        }

        $output = match ($this->format) {
            self::FORMAT_DETAILED => $this->formatDetailed($span),
            self::FORMAT_TREE => $this->formatTree($span),
            default => $this->formatCompact($span),
        };

        fwrite($this->stream, $output . "\n");
    }

    /**
     * {@inheritDoc}
     */
    public function exportBatch(array $spans): void
    {
        if ($this->isShutdown) {
            return;
        }

        foreach ($spans as $span) {
            $this->export($span);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function flush(): void
    {
        if ($this->stream !== null) {
            fflush($this->stream);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function shutdown(): void
    {
        $this->isShutdown = true;
    }

    /**
     * Formats a span in compact format.
     */
    private function formatCompact(Span $span): string
    {
        $status = $span->getStatus();
        $statusColor = match ($status) {
            Span::STATUS_OK => 'green',
            Span::STATUS_ERROR => 'red',
            default => 'yellow',
        };

        $duration = $span->getDurationMs();
        $durationStr = $duration !== null ? sprintf('%.2fms', $duration) : 'N/A';

        $parts = [
            $this->color('[TRACE]', 'cyan'),
            $this->color($span->getKind(), 'blue'),
            $this->color($span->getName(), 'bold'),
            $this->color("({$durationStr})", 'dim'),
            $this->color("[{$status}]", $statusColor),
        ];

        // Add token info for LLM spans
        if ($span->getKind() === Span::KIND_LLM) {
            $tokens = $span->getTotalTokens();
            if ($tokens !== null) {
                $parts[] = $this->color("tokens:{$tokens}", 'magenta');
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Formats a span in detailed format.
     */
    private function formatDetailed(Span $span): string
    {
        $lines = [];
        $divider = $this->color(str_repeat('─', 60), 'dim');

        $lines[] = $divider;
        $lines[] = $this->color('SPAN: ', 'cyan') . $this->color($span->getName(), 'bold');
        $lines[] = $divider;

        // Basic info
        $lines[] = sprintf(
            '  %s: %s',
            $this->color('Trace ID', 'dim'),
            $span->getContext()->getTraceId()
        );
        $lines[] = sprintf(
            '  %s: %s',
            $this->color('Span ID', 'dim'),
            $span->getContext()->getSpanId()
        );

        if ($span->getContext()->getParentSpanId() !== null) {
            $lines[] = sprintf(
                '  %s: %s',
                $this->color('Parent ID', 'dim'),
                $span->getContext()->getParentSpanId()
            );
        }

        $lines[] = sprintf(
            '  %s: %s',
            $this->color('Kind', 'dim'),
            $this->color($span->getKind(), 'blue')
        );

        // Status
        $status = $span->getStatus();
        $statusColor = $status === Span::STATUS_ERROR ? 'red' : 'green';
        $lines[] = sprintf(
            '  %s: %s',
            $this->color('Status', 'dim'),
            $this->color($status, $statusColor)
        );

        if ($span->getStatusMessage() !== null) {
            $lines[] = sprintf(
                '  %s: %s',
                $this->color('Message', 'dim'),
                $span->getStatusMessage()
            );
        }

        // Timing
        $duration = $span->getDurationMs();
        $lines[] = sprintf(
            '  %s: %s',
            $this->color('Duration', 'dim'),
            $duration !== null ? sprintf('%.2fms', $duration) : 'N/A'
        );

        // Attributes
        $attributes = $span->getAttributes();
        if (!empty($attributes)) {
            $lines[] = '';
            $lines[] = $this->color('  Attributes:', 'yellow');
            foreach ($attributes as $key => $value) {
                $valueStr = is_scalar($value) ? (string) $value : json_encode($value);
                $lines[] = sprintf('    %s: %s', $key, $valueStr);
            }
        }

        // Events
        $events = $span->getEvents();
        if (!empty($events)) {
            $lines[] = '';
            $lines[] = $this->color('  Events:', 'yellow');
            foreach ($events as $event) {
                $lines[] = sprintf('    - %s', $event['name']);
            }
        }

        $lines[] = $divider;

        return implode("\n", $lines);
    }

    /**
     * Formats a span in tree format.
     */
    private function formatTree(Span $span, int $depth = 0): string
    {
        $lines = [];
        $indent = str_repeat('  ', $depth);
        $prefix = $depth === 0 ? '' : '├─ ';

        $status = $span->getStatus();
        $statusIcon = match ($status) {
            Span::STATUS_OK => $this->color('✓', 'green'),
            Span::STATUS_ERROR => $this->color('✗', 'red'),
            default => $this->color('○', 'yellow'),
        };

        $duration = $span->getDurationMs();
        $durationStr = $duration !== null ? sprintf('%.2fms', $duration) : '';

        $lines[] = sprintf(
            '%s%s%s %s %s %s',
            $indent,
            $prefix,
            $statusIcon,
            $this->color('[' . $span->getKind() . ']', 'blue'),
            $this->color($span->getName(), 'bold'),
            $this->color($durationStr, 'dim')
        );

        // Recursively format children
        foreach ($span->getChildren() as $child) {
            $lines[] = $this->formatTree($child, $depth + 1);
        }

        return implode("\n", $lines);
    }

    /**
     * Applies color to text.
     */
    private function color(string $text, string $color): string
    {
        if (!$this->useColors) {
            return $text;
        }

        $colorCode = self::COLORS[$color] ?? '';
        $reset = self::COLORS['reset'];

        return $colorCode . $text . $reset;
    }

    /**
     * Checks if the terminal supports colors.
     */
    private function supportsColors(): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return getenv('ANSICON') !== false
                || getenv('ConEmuANSI') === 'ON'
                || getenv('TERM') === 'xterm';
        }

        return function_exists('posix_isatty') && @posix_isatty(STDOUT);
    }
}
