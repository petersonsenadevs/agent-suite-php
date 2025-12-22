<?php

declare(strict_types=1);

namespace AgentPHP\Debug;

use AgentPHP\Core\Message;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Core\Usage;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use Throwable;

/**
 * Verbose logger for debugging agent operations.
 *
 * Outputs formatted, colorful debug information to the console
 * including API calls, tool executions, reasoning steps, and timing.
 */
class VerboseLogger
{
    /** ANSI color codes */
    private const COLOR_RESET = "\033[0m";
    private const COLOR_BOLD = "\033[1m";
    private const COLOR_DIM = "\033[2m";
    private const COLOR_BLUE = "\033[34m";
    private const COLOR_GREEN = "\033[32m";
    private const COLOR_YELLOW = "\033[33m";
    private const COLOR_RED = "\033[31m";
    private const COLOR_CYAN = "\033[36m";
    private const COLOR_MAGENTA = "\033[35m";
    private const COLOR_WHITE = "\033[37m";
    private const COLOR_BG_BLUE = "\033[44m";
    private const COLOR_BG_GREEN = "\033[42m";
    private const COLOR_BG_YELLOW = "\033[43m";

    /** Verbosity levels */
    public const LEVEL_MINIMAL = 1;
    public const LEVEL_NORMAL = 2;
    public const LEVEL_DETAILED = 3;

    /** @var int The verbosity level */
    private int $level;

    /** @var bool Whether to use ANSI colors */
    private bool $useColors;

    /** @var resource|null The output stream */
    private $output;

    /** @var float|null Start time for timing */
    private ?float $startTime = null;

    /** @var array Timing checkpoints */
    private array $checkpoints = [];

    /** @var int Indentation level */
    private int $indent = 0;

    /**
     * Creates a new VerboseLogger instance.
     *
     * @param int $level Verbosity level
     * @param bool $useColors Whether to use ANSI colors
     * @param resource|null $output Output stream (defaults to STDERR)
     */
    public function __construct(
        int $level = self::LEVEL_NORMAL,
        bool $useColors = true,
        $output = null
    ) {
        $this->level = $level;
        $this->useColors = $useColors && $this->supportsColors();
        $this->output = $output ?? STDERR;
    }

    /**
     * Creates a logger with minimal output.
     */
    public static function minimal(): self
    {
        return new self(self::LEVEL_MINIMAL);
    }

    /**
     * Creates a logger with normal output.
     */
    public static function normal(): self
    {
        return new self(self::LEVEL_NORMAL);
    }

    /**
     * Creates a logger with detailed output.
     */
    public static function detailed(): self
    {
        return new self(self::LEVEL_DETAILED);
    }

    /**
     * Logs the start of a chat request.
     *
     * @param string $input The user input
     * @param array $options The options
     */
    public function logChatStart(string $input, array $options = []): void
    {
        $this->startTime = microtime(true);
        $this->checkpoints = [];

        $this->writeSeparator('=');
        $this->writeHeader('CHAT REQUEST', self::COLOR_BG_BLUE);
        $this->writeLine();

        $this->writeLabel('Input', $this->truncate($input, 200));
        $this->checkpoint('chat_start');

        if ($this->level >= self::LEVEL_DETAILED && !empty($options)) {
            $this->writeLine();
            $this->writeLabel('Options', '');
            $this->indent++;
            foreach ($options as $key => $value) {
                $this->writeLabel($key, $this->formatValue($value));
            }
            $this->indent--;
        }

        $this->writeLine();
    }

    /**
     * Logs the end of a chat request.
     *
     * @param Response $response The response
     */
    public function logChatEnd(Response $response): void
    {
        $this->checkpoint('chat_end');
        $duration = $this->getElapsedTime();

        $this->writeSeparator('-');
        $this->writeHeader('CHAT RESPONSE', self::COLOR_BG_GREEN);
        $this->writeLine();

        // Response content
        $content = $response->getContent();
        $this->writeLabel('Content', $this->truncate($content, 500));

        // Finish reason
        $this->writeLabel('Finish Reason', $response->getFinishReason());

        // Model
        if ($response->getModel() !== null) {
            $this->writeLabel('Model', $response->getModel());
        }

        // Usage
        $usage = $response->getUsage();
        if ($usage !== null) {
            $this->writeLine();
            $this->writeUsage($usage);
        }

        // Tool calls summary
        if ($response->hasToolCalls()) {
            $this->writeLine();
            $this->writeLabel('Tool Calls', (string) $response->getToolCallCount());
        }

        // Timing
        $this->writeLine();
        $this->writeLabel('Duration', sprintf('%.2fms', $duration * 1000));

        if ($this->level >= self::LEVEL_DETAILED) {
            $this->writeTimingBreakdown();
        }

        $this->writeSeparator('=');
        $this->writeLine();
    }

    /**
     * Logs a provider API call.
     *
     * @param string $provider The provider name
     * @param string $endpoint The endpoint
     * @param array $messages The messages being sent
     */
    public function logApiCall(string $provider, string $endpoint, array $messages = []): void
    {
        $this->checkpoint('api_call_start');

        $this->writeIcon('>>');
        $this->write(
            $this->color('API CALL', self::COLOR_CYAN . self::COLOR_BOLD) .
            ' ' . $this->color($provider, self::COLOR_WHITE)
        );
        $this->writeLine();

        if ($this->level >= self::LEVEL_DETAILED) {
            $this->indent++;
            $this->writeLabel('Endpoint', $this->truncate($endpoint, 100));
            $this->writeLabel('Messages', (string) count($messages));
            $this->indent--;
        }
    }

    /**
     * Logs an API call result.
     *
     * @param bool $success Whether the call succeeded
     * @param float|null $duration Duration in seconds
     */
    public function logApiResult(bool $success, ?float $duration = null): void
    {
        $this->checkpoint('api_call_end');

        $this->indent++;
        if ($success) {
            $this->writeIcon('<<');
            $this->write($this->color('SUCCESS', self::COLOR_GREEN . self::COLOR_BOLD));
        } else {
            $this->writeIcon('<<');
            $this->write($this->color('FAILED', self::COLOR_RED . self::COLOR_BOLD));
        }

        if ($duration !== null) {
            $this->write(' ' . $this->color(sprintf('(%.2fms)', $duration * 1000), self::COLOR_DIM));
        }

        $this->writeLine();
        $this->indent--;
    }

    /**
     * Logs a tool call.
     *
     * @param ToolCall $toolCall The tool call
     */
    public function logToolCall(ToolCall $toolCall): void
    {
        $this->checkpoint('tool_call_start');

        $this->writeIcon('[T]');
        $this->write(
            $this->color('TOOL CALL', self::COLOR_YELLOW . self::COLOR_BOLD) .
            ' ' . $this->color($toolCall->getName(), self::COLOR_WHITE . self::COLOR_BOLD)
        );
        $this->writeLine();

        if ($this->level >= self::LEVEL_NORMAL) {
            $this->indent++;
            $this->writeLabel('ID', $toolCall->getId());

            if ($this->level >= self::LEVEL_DETAILED) {
                $args = $toolCall->getArguments();
                if (!empty($args)) {
                    $this->writeLabel('Arguments', '');
                    $this->indent++;
                    foreach ($args as $key => $value) {
                        $this->writeLabel($key, $this->formatValue($value));
                    }
                    $this->indent--;
                }
            }
            $this->indent--;
        }
    }

    /**
     * Logs a tool result.
     *
     * @param ToolResult $result The tool result
     */
    public function logToolResult(ToolResult $result): void
    {
        $this->checkpoint('tool_result');

        $this->indent++;
        $this->writeIcon('<-');

        if ($result->isSuccess()) {
            $this->write($this->color('RESULT', self::COLOR_GREEN));
            if ($this->level >= self::LEVEL_NORMAL) {
                $resultStr = $result->getResultAsString();
                $this->write(' ' . $this->color($this->truncate($resultStr, 100), self::COLOR_DIM));
            }
        } else {
            $this->write($this->color('ERROR', self::COLOR_RED . self::COLOR_BOLD));
            $this->write(' ' . $this->color($result->getError() ?? 'Unknown error', self::COLOR_RED));
        }

        // Check metadata for duration if available
        $metadata = $result->getMetadata();
        if (isset($metadata['duration'])) {
            $this->write(' ' . $this->color(sprintf('(%.2fms)', $metadata['duration'] * 1000), self::COLOR_DIM));
        }

        $this->writeLine();
        $this->indent--;
    }

    /**
     * Logs a ReAct thought step.
     *
     * @param int $step The step number
     * @param string|null $thought The thought content
     */
    public function logThought(int $step, ?string $thought): void
    {
        $this->checkpoint("thought_$step");

        $this->writeIcon('[' . $step . ']');
        $this->write($this->color('THINK', self::COLOR_MAGENTA . self::COLOR_BOLD));
        $this->writeLine();

        if ($thought !== null) {
            $this->indent++;
            $lines = explode("\n", wordwrap($thought, 80));
            foreach ($lines as $line) {
                $this->writePadded($this->color($line, self::COLOR_MAGENTA));
            }
            $this->indent--;
        }
    }

    /**
     * Logs a ReAct action step.
     *
     * @param int $step The step number
     * @param Response $response The response containing tool calls
     */
    public function logAction(int $step, Response $response): void
    {
        $this->checkpoint("action_$step");

        $this->writeIcon('[' . $step . ']');
        $this->write($this->color('ACT', self::COLOR_CYAN . self::COLOR_BOLD));

        $toolCalls = $response->getToolCalls();
        if (!empty($toolCalls)) {
            $toolNames = array_map(fn($tc) => $tc->getName(), $toolCalls);
            $this->write(' ' . $this->color(implode(', ', $toolNames), self::COLOR_WHITE));
        }

        $this->writeLine();
    }

    /**
     * Logs a ReAct observation step.
     *
     * @param int $step The step number
     * @param array $results The tool results
     */
    public function logObservation(int $step, array $results): void
    {
        $this->checkpoint("observation_$step");

        $this->writeIcon('[' . $step . ']');
        $this->write($this->color('OBSERVE', self::COLOR_GREEN . self::COLOR_BOLD));
        $this->write(' ' . $this->color(count($results) . ' results', self::COLOR_DIM));
        $this->writeLine();

        if ($this->level >= self::LEVEL_DETAILED) {
            $this->indent++;
            foreach ($results as $result) {
                if ($result instanceof ToolResult) {
                    $status = $result->isSuccess() ? 'OK' : 'FAIL';
                    $color = $result->isSuccess() ? self::COLOR_GREEN : self::COLOR_RED;
                    $this->writePadded(
                        $this->color("[$status]", $color) . ' ' .
                        $this->color($result->getToolName(), self::COLOR_WHITE) . ': ' .
                        $this->color($this->truncate($result->getResultAsString(), 60), self::COLOR_DIM)
                    );
                }
            }
            $this->indent--;
        }
    }

    /**
     * Logs the final ReAct answer.
     *
     * @param ReActStep $finalStep The final step
     */
    public function logFinalAnswer(ReActStep $finalStep): void
    {
        $this->checkpoint('final_answer');

        $this->writeSeparator('-');
        $this->writeIcon('[*]');
        $this->write($this->color('FINAL ANSWER', self::COLOR_GREEN . self::COLOR_BOLD));
        $this->writeLine();

        $this->indent++;
        $answer = $finalStep->getAnswer();
        if ($answer !== null) {
            $lines = explode("\n", wordwrap($answer, 80));
            foreach (array_slice($lines, 0, 10) as $line) {
                $this->writePadded($line);
            }
            if (count($lines) > 10) {
                $this->writePadded($this->color('... [truncated]', self::COLOR_DIM));
            }
        }
        $this->indent--;
    }

    /**
     * Logs an iteration in the tool loop.
     *
     * @param int $iteration The iteration number
     */
    public function logIteration(int $iteration): void
    {
        $this->checkpoint("iteration_$iteration");

        if ($this->level >= self::LEVEL_NORMAL) {
            $this->writeIcon('[#]');
            $this->write($this->color("Iteration $iteration", self::COLOR_DIM));
            $this->writeLine();
        }
    }

    /**
     * Logs message formatting.
     *
     * @param array $messages The messages being formatted
     * @param string $provider The target provider
     */
    public function logMessageFormatting(array $messages, string $provider): void
    {
        if ($this->level < self::LEVEL_DETAILED) {
            return;
        }

        $this->writeIcon('[F]');
        $this->write($this->color('Formatting messages for ', self::COLOR_DIM));
        $this->write($this->color($provider, self::COLOR_WHITE));
        $this->write($this->color(' (' . count($messages) . ' messages)', self::COLOR_DIM));
        $this->writeLine();
    }

    /**
     * Logs an error.
     *
     * @param Throwable $error The error
     * @param string $context Additional context
     */
    public function logError(Throwable $error, string $context = ''): void
    {
        $this->checkpoint('error');

        $this->writeIcon('[!]');
        $this->write($this->color('ERROR', self::COLOR_RED . self::COLOR_BOLD));

        if (!empty($context)) {
            $this->write(' ' . $this->color("($context)", self::COLOR_DIM));
        }

        $this->writeLine();

        $this->indent++;
        $this->writeLabel('Type', get_class($error));
        $this->writeLabel('Message', $error->getMessage());

        if ($this->level >= self::LEVEL_DETAILED) {
            $this->writeLabel('Code', (string) $error->getCode());
            $this->writeLabel('File', $error->getFile() . ':' . $error->getLine());
        }
        $this->indent--;
    }

    /**
     * Logs a custom debug message.
     *
     * @param string $label The label
     * @param mixed $value The value
     */
    public function logDebug(string $label, $value): void
    {
        if ($this->level < self::LEVEL_DETAILED) {
            return;
        }

        $this->writeIcon('[D]');
        $this->writeLabel($label, $this->formatValue($value));
    }

    /**
     * Gets the elapsed time since start.
     */
    public function getElapsedTime(): float
    {
        if ($this->startTime === null) {
            return 0.0;
        }

        return microtime(true) - $this->startTime;
    }

    /**
     * Records a timing checkpoint.
     */
    public function checkpoint(string $name): void
    {
        $this->checkpoints[$name] = microtime(true);
    }

    /**
     * Writes the timing breakdown.
     */
    private function writeTimingBreakdown(): void
    {
        if (count($this->checkpoints) < 2) {
            return;
        }

        $this->writeLine();
        $this->writeLabel('Timing Breakdown', '');
        $this->indent++;

        $prevTime = null;
        foreach ($this->checkpoints as $name => $time) {
            if ($prevTime !== null) {
                $delta = ($time - $prevTime) * 1000;
                $this->writeLabel($name, sprintf('%.2fms', $delta));
            }
            $prevTime = $time;
        }

        $this->indent--;
    }

    /**
     * Writes usage information.
     */
    private function writeUsage(Usage $usage): void
    {
        $this->writeLabel('Tokens', sprintf(
            'prompt=%d, completion=%d, total=%d',
            $usage->getPromptTokens(),
            $usage->getCompletionTokens(),
            $usage->getTotalTokens()
        ));

        if ($usage->getCachedTokens() !== null && $usage->getCachedTokens() > 0) {
            $this->writeLabel('Cached Tokens', (string) $usage->getCachedTokens());
        }
    }

    /**
     * Writes a header.
     */
    private function writeHeader(string $text, string $bgColor = ''): void
    {
        if ($this->useColors && !empty($bgColor)) {
            $this->write(' ' . $bgColor . self::COLOR_WHITE . self::COLOR_BOLD . ' ' . $text . ' ' . self::COLOR_RESET . ' ');
        } else {
            $this->write(' [ ' . $text . ' ] ');
        }
        $this->writeLine();
    }

    /**
     * Writes a labeled value.
     */
    private function writeLabel(string $label, string $value): void
    {
        $this->writePadded(
            $this->color($label . ':', self::COLOR_DIM) .
            ' ' . $value
        );
    }

    /**
     * Writes an icon.
     */
    private function writeIcon(string $icon): void
    {
        $this->writePadded($this->color($icon, self::COLOR_CYAN) . ' ', false);
    }

    /**
     * Writes a separator line.
     */
    private function writeSeparator(string $char = '-', int $length = 60): void
    {
        $this->writePadded($this->color(str_repeat($char, $length), self::COLOR_DIM));
    }

    /**
     * Writes padded content.
     */
    private function writePadded(string $content, bool $newline = true): void
    {
        $padding = str_repeat('  ', $this->indent);
        $this->write($padding . $content);
        if ($newline) {
            $this->writeLine();
        }
    }

    /**
     * Writes content to output.
     */
    private function write(string $content): void
    {
        fwrite($this->output, $content);
    }

    /**
     * Writes a newline.
     */
    private function writeLine(): void
    {
        fwrite($this->output, PHP_EOL);
    }

    /**
     * Applies color to text.
     */
    private function color(string $text, string $color): string
    {
        if (!$this->useColors) {
            return $text;
        }

        return $color . $text . self::COLOR_RESET;
    }

    /**
     * Truncates text to a maximum length.
     */
    private function truncate(string $text, int $maxLength): string
    {
        $text = preg_replace('/\s+/', ' ', trim($text));

        if (strlen($text) <= $maxLength) {
            return $text;
        }

        return substr($text, 0, $maxLength - 3) . '...';
    }

    /**
     * Formats a value for display.
     */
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
            if ($this->level >= self::LEVEL_DETAILED) {
                return json_encode($value, JSON_UNESCAPED_SLASHES);
            }

            return $this->color('[array: ' . count($value) . ' items]', self::COLOR_DIM);
        }

        if (is_object($value)) {
            return $this->color('[' . get_class($value) . ']', self::COLOR_DIM);
        }

        return (string) $value;
    }

    /**
     * Checks if the terminal supports colors.
     */
    private function supportsColors(): bool
    {
        // Windows console detection
        if (DIRECTORY_SEPARATOR === '\\') {
            return (getenv('ANSICON') !== false)
                || (getenv('ConEmuANSI') === 'ON')
                || (getenv('TERM') === 'xterm')
                || (getenv('TERM') === 'xterm-256color')
                || (function_exists('sapi_windows_vt100_support') && sapi_windows_vt100_support(STDERR));
        }

        // Unix terminals
        return (getenv('TERM') !== false && getenv('TERM') !== 'dumb')
            || (function_exists('posix_isatty') && posix_isatty(STDERR));
    }
}
