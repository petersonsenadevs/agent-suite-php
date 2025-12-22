<?php

declare(strict_types=1);

namespace AgentPHP\Debug;

use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;

/**
 * Enhanced verbose formatter for ReAct agent execution.
 *
 * Provides detailed, well-formatted output for each step of the
 * ReAct reasoning loop including timing, tool details, and summaries.
 */
class ReActVerboseFormatter
{
    /** ANSI color codes */
    private const COLOR_RESET = "\033[0m";
    private const COLOR_BOLD = "\033[1m";
    private const COLOR_DIM = "\033[2m";
    private const COLOR_ITALIC = "\033[3m";
    private const COLOR_BLUE = "\033[34m";
    private const COLOR_GREEN = "\033[32m";
    private const COLOR_YELLOW = "\033[33m";
    private const COLOR_RED = "\033[31m";
    private const COLOR_CYAN = "\033[36m";
    private const COLOR_MAGENTA = "\033[35m";
    private const COLOR_WHITE = "\033[37m";
    private const COLOR_BG_BLUE = "\033[44m";
    private const COLOR_BG_GREEN = "\033[42m";
    private const COLOR_BG_MAGENTA = "\033[45m";
    private const COLOR_BG_CYAN = "\033[46m";
    private const COLOR_BG_YELLOW = "\033[43m";

    /** Box drawing characters */
    private const BOX_TOP_LEFT = "\u{250C}";
    private const BOX_TOP_RIGHT = "\u{2510}";
    private const BOX_BOTTOM_LEFT = "\u{2514}";
    private const BOX_BOTTOM_RIGHT = "\u{2518}";
    private const BOX_HORIZONTAL = "\u{2500}";
    private const BOX_VERTICAL = "\u{2502}";
    private const BOX_VERTICAL_RIGHT = "\u{251C}";
    private const BOX_ARROW_RIGHT = "\u{2192}";
    private const BOX_BULLET = "\u{2022}";

    /** Formatting constants */
    public const FORMAT_COMPACT = 'compact';
    public const FORMAT_DETAILED = 'detailed';
    public const FORMAT_STRUCTURED = 'structured';

    /** @var bool Whether to use ANSI colors */
    private bool $useColors;

    /** @var string Output format style */
    private string $format;

    /** @var resource|null The output stream */
    private $output;

    /** @var int Box width for structured format */
    private int $boxWidth;

    /** @var float|null Loop start time */
    private ?float $loopStartTime = null;

    /** @var float|null Current step start time */
    private ?float $stepStartTime = null;

    /** @var array Step timing data */
    private array $stepTimings = [];

    /** @var int Total input tokens */
    private int $totalInputTokens = 0;

    /** @var int Total output tokens */
    private int $totalOutputTokens = 0;

    /** @var int Total tool calls */
    private int $totalToolCalls = 0;

    /**
     * Creates a new ReActVerboseFormatter instance.
     *
     * @param bool $useColors Whether to use ANSI colors
     * @param string $format Output format (compact, detailed, structured)
     * @param resource|null $output Output stream (defaults to STDERR)
     * @param int $boxWidth Width for structured format boxes
     */
    public function __construct(
        bool $useColors = true,
        string $format = self::FORMAT_DETAILED,
        $output = null,
        int $boxWidth = 80
    ) {
        $this->useColors = $useColors && $this->supportsColors();
        $this->format = $format;
        $this->output = $output ?? STDERR;
        $this->boxWidth = $boxWidth;
    }

    /**
     * Creates a formatter with compact output.
     */
    public static function compact(bool $useColors = true): self
    {
        return new self($useColors, self::FORMAT_COMPACT);
    }

    /**
     * Creates a formatter with detailed output.
     */
    public static function detailed(bool $useColors = true): self
    {
        return new self($useColors, self::FORMAT_DETAILED);
    }

    /**
     * Creates a formatter with structured box output.
     */
    public static function structured(bool $useColors = true, int $boxWidth = 80): self
    {
        return new self($useColors, self::FORMAT_STRUCTURED, null, $boxWidth);
    }

    /**
     * Resets the formatter state for a new loop.
     */
    public function reset(): void
    {
        $this->loopStartTime = null;
        $this->stepStartTime = null;
        $this->stepTimings = [];
        $this->totalInputTokens = 0;
        $this->totalOutputTokens = 0;
        $this->totalToolCalls = 0;
    }

    /**
     * Logs the start of a ReAct loop.
     *
     * @param string $input The user input
     * @param int $maxSteps Maximum allowed steps
     */
    public function logLoopStart(string $input, int $maxSteps): void
    {
        $this->reset();
        $this->loopStartTime = microtime(true);

        if ($this->format === self::FORMAT_STRUCTURED) {
            $this->writeBox('REACT LOOP START', self::COLOR_BG_MAGENTA);
            $this->writeBoxLine('Input', $this->truncate($input, $this->boxWidth - 20));
            $this->writeBoxLine('Max Steps', (string) $maxSteps);
            $this->writeBoxEnd();
        } else {
            $this->writeLine();
            $this->writeHeader('REACT LOOP', self::COLOR_MAGENTA);
            $this->writeIndented('Input: ' . $this->truncate($input, 100), 1);
            $this->writeIndented('Max Steps: ' . $maxSteps, 1);
            $this->writeLine();
        }
    }

    /**
     * Logs the start of a new step.
     *
     * @param int $stepNumber The step number
     */
    public function logStepStart(int $stepNumber): void
    {
        $this->stepStartTime = microtime(true);

        if ($this->format === self::FORMAT_STRUCTURED) {
            $this->writeStepBox($stepNumber);
        } else {
            $this->writeLine();
            $elapsed = $this->getElapsedTime();
            $this->write($this->color(sprintf('[Step %d]', $stepNumber), self::COLOR_CYAN . self::COLOR_BOLD));
            $this->write($this->color(sprintf(' (+%.2fs)', $elapsed), self::COLOR_DIM));
            $this->writeLine();
        }
    }

    /**
     * Logs a thought step with enhanced details.
     *
     * @param int $step The step number
     * @param string|null $thought The thought content
     * @param Response|null $response The full response for additional context
     */
    public function logThought(int $step, ?string $thought, ?Response $response = null): void
    {
        $this->recordStepTiming($step, 'thought');

        if ($this->format === self::FORMAT_COMPACT) {
            $this->write($this->color('  THINK: ', self::COLOR_MAGENTA . self::COLOR_BOLD));
            $this->write($this->truncate($thought ?? '(no thought)', 100));
            $this->writeLine();
            return;
        }

        if ($this->format === self::FORMAT_STRUCTURED) {
            $this->writeSubSection('THINK', self::COLOR_MAGENTA);
            if ($thought) {
                $this->writeWrappedText($thought, 4);
            }
            if ($response && $response->getUsage()) {
                $this->writeTokenInfo($response->getUsage());
            }
            return;
        }

        // Detailed format
        $this->write($this->color('  ' . self::BOX_ARROW_RIGHT . ' THINK', self::COLOR_MAGENTA . self::COLOR_BOLD));
        $this->writeLine();

        if ($thought) {
            $lines = $this->wrapText($thought, 76);
            foreach ($lines as $line) {
                $this->writeIndented($this->color($line, self::COLOR_MAGENTA), 2);
            }
        } else {
            $this->writeIndented($this->color('(implicit reasoning)', self::COLOR_DIM), 2);
        }

        if ($response && $response->getUsage()) {
            $this->writeUsageInline($response->getUsage());
        }
    }

    /**
     * Logs an action step with tool details.
     *
     * @param int $step The step number
     * @param Response $response The response with tool calls
     * @param bool $showArguments Whether to show tool arguments
     */
    public function logAction(int $step, Response $response, bool $showArguments = true): void
    {
        $this->recordStepTiming($step, 'action');
        $toolCalls = $response->getToolCalls();
        $this->totalToolCalls += count($toolCalls);

        if ($this->format === self::FORMAT_COMPACT) {
            $toolNames = array_map(fn(ToolCall $tc) => $tc->getName(), $toolCalls);
            $this->write($this->color('  ACT: ', self::COLOR_CYAN . self::COLOR_BOLD));
            $this->write(implode(', ', $toolNames));
            $this->writeLine();
            return;
        }

        if ($this->format === self::FORMAT_STRUCTURED) {
            $this->writeSubSection('ACT', self::COLOR_CYAN);
            foreach ($toolCalls as $tc) {
                $this->writeToolCall($tc, $showArguments);
            }
            return;
        }

        // Detailed format
        $this->write($this->color('  ' . self::BOX_ARROW_RIGHT . ' ACT', self::COLOR_CYAN . self::COLOR_BOLD));
        $this->write($this->color(sprintf(' (%d tool%s)', count($toolCalls), count($toolCalls) > 1 ? 's' : ''), self::COLOR_DIM));
        $this->writeLine();

        foreach ($toolCalls as $tc) {
            $this->writeToolCallDetailed($tc, $showArguments);
        }
    }

    /**
     * Logs an observation step with tool results.
     *
     * @param int $step The step number
     * @param ToolResult[] $results The tool results
     * @param bool $showFullResults Whether to show full result content
     */
    public function logObservation(int $step, array $results, bool $showFullResults = false): void
    {
        $this->recordStepTiming($step, 'observation');

        $successCount = count(array_filter($results, fn(ToolResult $r) => $r->isSuccess()));
        $failCount = count($results) - $successCount;

        if ($this->format === self::FORMAT_COMPACT) {
            $status = $failCount > 0
                ? $this->color(sprintf('%d OK, %d FAIL', $successCount, $failCount), self::COLOR_YELLOW)
                : $this->color(sprintf('%d OK', $successCount), self::COLOR_GREEN);
            $this->write($this->color('  OBSERVE: ', self::COLOR_GREEN . self::COLOR_BOLD));
            $this->write($status);
            $this->writeLine();
            return;
        }

        if ($this->format === self::FORMAT_STRUCTURED) {
            $this->writeSubSection('OBSERVE', self::COLOR_GREEN);
            foreach ($results as $result) {
                $this->writeToolResult($result, $showFullResults);
            }
            return;
        }

        // Detailed format
        $this->write($this->color('  ' . self::BOX_ARROW_RIGHT . ' OBSERVE', self::COLOR_GREEN . self::COLOR_BOLD));
        $this->writeLine();

        foreach ($results as $result) {
            $this->writeToolResultDetailed($result, $showFullResults);
        }
    }

    /**
     * Logs the final answer.
     *
     * @param ReActStep $finalStep The final step
     * @param Response|null $response The response for usage info
     */
    public function logFinalAnswer(ReActStep $finalStep, ?Response $response = null): void
    {
        $stepDuration = $this->recordStepTiming($finalStep->getStepNumber(), 'final');
        $totalDuration = $this->loopStartTime ? microtime(true) - $this->loopStartTime : 0;

        if ($response && $response->getUsage()) {
            $this->totalInputTokens += $response->getUsage()->getPromptTokens();
            $this->totalOutputTokens += $response->getUsage()->getCompletionTokens();
        }

        if ($this->format === self::FORMAT_STRUCTURED) {
            $color = $finalStep->reachedMaxSteps() ? self::COLOR_BG_YELLOW : self::COLOR_BG_GREEN;
            $this->writeBox('FINAL ANSWER', $color);

            if ($finalStep->reachedMaxSteps()) {
                $this->writeBoxLine('Warning', 'Maximum steps reached - answer may be incomplete');
            }

            $answer = $finalStep->getAnswer() ?? '';
            $this->writeWrappedText($answer, 2, 10);
            $this->writeBoxEnd();
            return;
        }

        $this->writeLine();
        $this->writeSeparator('-');

        $icon = $finalStep->reachedMaxSteps() ? '!' : '*';
        $color = $finalStep->reachedMaxSteps() ? self::COLOR_YELLOW : self::COLOR_GREEN;

        $this->write($this->color(sprintf('[%s] FINAL ANSWER', $icon), $color . self::COLOR_BOLD));
        $this->write($this->color(sprintf(' (step %d, %.2fs)', $finalStep->getStepNumber(), $totalDuration), self::COLOR_DIM));
        $this->writeLine();

        if ($finalStep->reachedMaxSteps()) {
            $this->writeIndented($this->color('Warning: Maximum reasoning steps reached', self::COLOR_YELLOW), 1);
        }

        $this->writeLine();
        $answer = $finalStep->getAnswer() ?? '';
        $lines = $this->wrapText($answer, 76);
        $maxLines = $this->format === self::FORMAT_COMPACT ? 5 : 15;

        foreach (array_slice($lines, 0, $maxLines) as $line) {
            $this->writeIndented($line, 1);
        }

        if (count($lines) > $maxLines) {
            $this->writeIndented($this->color(sprintf('... [%d more lines]', count($lines) - $maxLines), self::COLOR_DIM), 1);
        }
    }

    /**
     * Logs a summary of the ReAct loop execution.
     *
     * @param ReActStep[] $steps All steps taken
     * @param Response|null $finalResponse The final response
     */
    public function logLoopSummary(array $steps, ?Response $finalResponse = null): void
    {
        $totalDuration = $this->loopStartTime ? microtime(true) - $this->loopStartTime : 0;

        $this->writeLine();
        $this->writeSeparator('=');
        $this->writeHeader('REACT LOOP SUMMARY', self::COLOR_BLUE);

        // Step counts by type
        $typeCounts = [];
        foreach ($steps as $step) {
            $type = $step->getType();
            $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
        }

        $this->writeIndented('Steps:', 1);
        foreach ($typeCounts as $type => $count) {
            $icon = match ($type) {
                'thought' => 'T',
                'action' => 'A',
                'observation' => 'O',
                'final' => 'F',
                default => '?',
            };
            $color = match ($type) {
                'thought' => self::COLOR_MAGENTA,
                'action' => self::COLOR_CYAN,
                'observation' => self::COLOR_GREEN,
                'final' => self::COLOR_YELLOW,
                default => self::COLOR_WHITE,
            };
            $this->writeIndented(sprintf(
                '%s %s: %d',
                $this->color("[$icon]", $color),
                ucfirst($type),
                $count
            ), 2);
        }

        // Timing breakdown
        if (!empty($this->stepTimings)) {
            $this->writeLine();
            $this->writeIndented('Timing:', 1);

            $phaseTimings = [];
            foreach ($this->stepTimings as $timing) {
                $phase = $timing['type'];
                if (!isset($phaseTimings[$phase])) {
                    $phaseTimings[$phase] = 0;
                }
                $phaseTimings[$phase] += $timing['duration'];
            }

            foreach ($phaseTimings as $phase => $duration) {
                $percentage = $totalDuration > 0 ? ($duration / $totalDuration) * 100 : 0;
                $bar = $this->progressBar($percentage, 20);
                $this->writeIndented(sprintf(
                    '%-12s %s %.2fs (%.1f%%)',
                    ucfirst($phase) . ':',
                    $bar,
                    $duration,
                    $percentage
                ), 2);
            }

            $this->writeIndented(sprintf(
                '%-12s %.2fs',
                'Total:',
                $totalDuration
            ), 2);
        }

        // Token usage
        if ($this->totalInputTokens > 0 || $this->totalOutputTokens > 0) {
            $this->writeLine();
            $this->writeIndented('Tokens:', 1);
            $this->writeIndented(sprintf('Input:  %d', $this->totalInputTokens), 2);
            $this->writeIndented(sprintf('Output: %d', $this->totalOutputTokens), 2);
            $this->writeIndented(sprintf('Total:  %d', $this->totalInputTokens + $this->totalOutputTokens), 2);
        }

        // Tool usage
        if ($this->totalToolCalls > 0) {
            $this->writeLine();
            $this->writeIndented(sprintf('Tool Calls: %d', $this->totalToolCalls), 1);
        }

        $this->writeSeparator('=');
        $this->writeLine();
    }

    /**
     * Logs an error during ReAct execution.
     *
     * @param int $step The step where error occurred
     * @param \Throwable $error The error
     */
    public function logError(int $step, \Throwable $error): void
    {
        $this->writeLine();
        $this->write($this->color(sprintf('[Step %d] ERROR', $step), self::COLOR_RED . self::COLOR_BOLD));
        $this->writeLine();
        $this->writeIndented($this->color('Type: ' . get_class($error), self::COLOR_RED), 1);
        $this->writeIndented($this->color('Message: ' . $error->getMessage(), self::COLOR_RED), 1);
        $this->writeLine();
    }

    // ========================================
    // Helper Methods
    // ========================================

    private function writeToolCall(ToolCall $tc, bool $showArguments): void
    {
        $this->writeIndented(sprintf(
            '%s %s',
            $this->color(self::BOX_BULLET, self::COLOR_CYAN),
            $this->color($tc->getName(), self::COLOR_WHITE . self::COLOR_BOLD)
        ), 2);

        if ($showArguments) {
            $args = $tc->getArguments();
            if (!empty($args)) {
                foreach ($args as $key => $value) {
                    $this->writeIndented(sprintf(
                        '%s: %s',
                        $this->color($key, self::COLOR_DIM),
                        $this->formatValue($value)
                    ), 3);
                }
            }
        }
    }

    private function writeToolCallDetailed(ToolCall $tc, bool $showArguments): void
    {
        $this->writeIndented(sprintf(
            '%s %s %s',
            $this->color(self::BOX_BULLET, self::COLOR_CYAN),
            $this->color($tc->getName(), self::COLOR_WHITE . self::COLOR_BOLD),
            $this->color('(' . substr($tc->getId(), 0, 12) . '...)', self::COLOR_DIM)
        ), 2);

        if ($showArguments) {
            $args = $tc->getArguments();
            if (!empty($args)) {
                foreach ($args as $key => $value) {
                    $formatted = $this->formatValue($value);
                    if (strlen($formatted) > 60) {
                        $formatted = substr($formatted, 0, 57) . '...';
                    }
                    $this->writeIndented(sprintf(
                        '%s %s',
                        $this->color($key . ':', self::COLOR_DIM),
                        $formatted
                    ), 3);
                }
            }
        }
    }

    private function writeToolResult(ToolResult $result, bool $showFull): void
    {
        $status = $result->isSuccess()
            ? $this->color('[OK]', self::COLOR_GREEN)
            : $this->color('[FAIL]', self::COLOR_RED);

        $this->writeIndented(sprintf(
            '%s %s',
            $status,
            $this->color($result->getToolName(), self::COLOR_WHITE)
        ), 2);

        if ($showFull) {
            $content = $result->isSuccess()
                ? $result->getResultAsString()
                : ($result->getError() ?? 'Unknown error');
            $this->writeWrappedText($content, 3, 5);
        }
    }

    private function writeToolResultDetailed(ToolResult $result, bool $showFull): void
    {
        $status = $result->isSuccess()
            ? $this->color('[OK]', self::COLOR_GREEN)
            : $this->color('[FAIL]', self::COLOR_RED);

        $duration = '';
        $meta = $result->getMetadata();
        if (isset($meta['duration'])) {
            $duration = $this->color(sprintf(' (%.2fms)', $meta['duration'] * 1000), self::COLOR_DIM);
        }

        $this->writeIndented(sprintf(
            '%s %s%s',
            $status,
            $this->color($result->getToolName(), self::COLOR_WHITE),
            $duration
        ), 2);

        $content = $result->isSuccess()
            ? $result->getResultAsString()
            : ($result->getError() ?? 'Unknown error');

        if ($showFull) {
            $lines = $this->wrapText($content, 72);
            foreach (array_slice($lines, 0, 10) as $line) {
                $this->writeIndented($this->color($line, self::COLOR_DIM), 3);
            }
            if (count($lines) > 10) {
                $this->writeIndented($this->color('... [truncated]', self::COLOR_DIM), 3);
            }
        } else {
            $preview = $this->truncate($content, 80);
            $this->writeIndented($this->color($preview, self::COLOR_DIM), 3);
        }
    }

    private function writeUsageInline(Usage $usage): void
    {
        $this->totalInputTokens += $usage->getPromptTokens();
        $this->totalOutputTokens += $usage->getCompletionTokens();

        $this->writeIndented($this->color(sprintf(
            'tokens: %d in, %d out',
            $usage->getPromptTokens(),
            $usage->getCompletionTokens()
        ), self::COLOR_DIM), 2);
    }

    private function writeTokenInfo(Usage $usage): void
    {
        $this->writeIndented($this->color(sprintf(
            'Tokens: %d prompt + %d completion = %d total',
            $usage->getPromptTokens(),
            $usage->getCompletionTokens(),
            $usage->getTotalTokens()
        ), self::COLOR_DIM), 2);
    }

    private function writeBox(string $title, string $bgColor): void
    {
        $this->writeLine();
        $padding = max(0, $this->boxWidth - strlen($title) - 4);
        $left = (int) floor($padding / 2);
        $right = (int) ceil($padding / 2);

        if ($this->useColors) {
            $this->write($bgColor . self::COLOR_WHITE . self::COLOR_BOLD);
            $this->write(' ' . str_repeat(' ', $left) . $title . str_repeat(' ', $right) . ' ');
            $this->write(self::COLOR_RESET);
        } else {
            $this->write('[ ' . $title . ' ]');
        }
        $this->writeLine();
    }

    private function writeBoxLine(string $label, string $value): void
    {
        $this->writeIndented(sprintf(
            '%s: %s',
            $this->color($label, self::COLOR_DIM),
            $value
        ), 1);
    }

    private function writeBoxEnd(): void
    {
        $this->writeLine();
    }

    private function writeStepBox(int $stepNumber): void
    {
        $this->writeLine();
        $elapsed = $this->getElapsedTime();
        $title = sprintf('STEP %d', $stepNumber);
        $timing = sprintf('+%.2fs', $elapsed);

        $this->write($this->color(self::BOX_TOP_LEFT, self::COLOR_CYAN));
        $this->write($this->color(str_repeat(self::BOX_HORIZONTAL, 3), self::COLOR_CYAN));
        $this->write($this->color(' ' . $title . ' ', self::COLOR_CYAN . self::COLOR_BOLD));
        $this->write($this->color(str_repeat(self::BOX_HORIZONTAL, $this->boxWidth - strlen($title) - strlen($timing) - 10), self::COLOR_CYAN));
        $this->write($this->color(' ' . $timing . ' ', self::COLOR_DIM));
        $this->write($this->color(self::BOX_TOP_RIGHT, self::COLOR_CYAN));
        $this->writeLine();
    }

    private function writeSubSection(string $title, string $color): void
    {
        $this->write($this->color(self::BOX_VERTICAL_RIGHT, self::COLOR_CYAN));
        $this->write($this->color(' ' . $title, $color . self::COLOR_BOLD));
        $this->writeLine();
    }

    private function writeWrappedText(string $text, int $indent, int $maxLines = 20): void
    {
        $lines = $this->wrapText($text, $this->boxWidth - ($indent * 2) - 4);
        foreach (array_slice($lines, 0, $maxLines) as $line) {
            $this->writeIndented($line, $indent);
        }
        if (count($lines) > $maxLines) {
            $this->writeIndented($this->color(sprintf('... [%d more lines]', count($lines) - $maxLines), self::COLOR_DIM), $indent);
        }
    }

    private function writeHeader(string $text, string $color): void
    {
        $this->write($this->color(' [' . $text . '] ', $color . self::COLOR_BOLD));
        $this->writeLine();
    }

    private function writeSeparator(string $char): void
    {
        $this->write($this->color(str_repeat($char, $this->boxWidth), self::COLOR_DIM));
        $this->writeLine();
    }

    private function writeIndented(string $text, int $level): void
    {
        $this->write(str_repeat('  ', $level) . $text);
        $this->writeLine();
    }

    private function write(string $text): void
    {
        fwrite($this->output, $text);
    }

    private function writeLine(): void
    {
        fwrite($this->output, PHP_EOL);
    }

    private function color(string $text, string $color): string
    {
        if (!$this->useColors) {
            return $text;
        }
        return $color . $text . self::COLOR_RESET;
    }

    private function truncate(string $text, int $maxLength): string
    {
        $text = preg_replace('/\s+/', ' ', trim($text));
        if (strlen($text) <= $maxLength) {
            return $text;
        }
        return substr($text, 0, $maxLength - 3) . '...';
    }

    private function wrapText(string $text, int $width): array
    {
        $text = preg_replace('/\s+/', ' ', trim($text));
        return explode("\n", wordwrap($text, $width, "\n", true));
    }

    private function formatValue(mixed $value): string
    {
        if (is_null($value)) {
            return $this->color('null', self::COLOR_DIM);
        }
        if (is_bool($value)) {
            return $this->color($value ? 'true' : 'false', self::COLOR_YELLOW);
        }
        if (is_numeric($value)) {
            return $this->color((string) $value, self::COLOR_CYAN);
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        return (string) $value;
    }

    private function progressBar(float $percentage, int $width): string
    {
        $filled = (int) round($percentage / 100 * $width);
        $empty = $width - $filled;

        $bar = str_repeat('=', $filled) . str_repeat('-', $empty);
        return $this->color('[' . $bar . ']', self::COLOR_DIM);
    }

    private function getElapsedTime(): float
    {
        if ($this->loopStartTime === null) {
            return 0.0;
        }
        return microtime(true) - $this->loopStartTime;
    }

    private function recordStepTiming(int $step, string $type): float
    {
        $duration = 0.0;
        if ($this->stepStartTime !== null) {
            $duration = microtime(true) - $this->stepStartTime;
        }

        $this->stepTimings[] = [
            'step' => $step,
            'type' => $type,
            'duration' => $duration,
            'timestamp' => microtime(true),
        ];

        $this->stepStartTime = microtime(true);
        return $duration;
    }

    private function supportsColors(): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return (getenv('ANSICON') !== false)
                || (getenv('ConEmuANSI') === 'ON')
                || (getenv('TERM') === 'xterm')
                || (getenv('TERM') === 'xterm-256color')
                || (function_exists('sapi_windows_vt100_support') && sapi_windows_vt100_support(STDERR));
        }

        return (getenv('TERM') !== false && getenv('TERM') !== 'dumb')
            || (function_exists('posix_isatty') && posix_isatty(STDERR));
    }

    /**
     * Gets the step timings.
     *
     * @return array The step timing data
     */
    public function getStepTimings(): array
    {
        return $this->stepTimings;
    }

    /**
     * Gets total token counts.
     *
     * @return array{input: int, output: int, total: int}
     */
    public function getTokenCounts(): array
    {
        return [
            'input' => $this->totalInputTokens,
            'output' => $this->totalOutputTokens,
            'total' => $this->totalInputTokens + $this->totalOutputTokens,
        ];
    }

    /**
     * Gets the total tool call count.
     */
    public function getTotalToolCalls(): int
    {
        return $this->totalToolCalls;
    }
}
