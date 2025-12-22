<?php

declare(strict_types=1);

namespace AgentPHP\Middleware\Todo;

/**
 * Console output handler for todo items.
 *
 * Renders todo items to the terminal with ANSI colors
 * and status indicators.
 */
class ConsoleOutput implements TodoOutputInterface
{
    /** @var bool Whether to use colors */
    private bool $useColors;

    /** @var resource Output stream */
    private $stream;

    /** @var bool Whether to show timestamps */
    private bool $showTimestamps;

    /** @var string Prefix for each line */
    private string $prefix;

    // ANSI color codes
    private const COLOR_RESET = "\033[0m";
    private const COLOR_GREEN = "\033[32m";
    private const COLOR_YELLOW = "\033[33m";
    private const COLOR_GRAY = "\033[90m";
    private const COLOR_BOLD = "\033[1m";
    private const COLOR_DIM = "\033[2m";

    // Status symbols
    private const SYMBOL_PENDING = '[ ]';
    private const SYMBOL_IN_PROGRESS = '[*]';
    private const SYMBOL_COMPLETED = '[x]';

    /**
     * Creates a new ConsoleOutput.
     *
     * @param bool $useColors Whether to use ANSI colors
     * @param resource|null $stream Output stream (defaults to STDOUT)
     * @param bool $showTimestamps Whether to show timestamps
     * @param string $prefix Prefix for each line
     */
    public function __construct(
        bool $useColors = true,
        $stream = null,
        bool $showTimestamps = false,
        string $prefix = ''
    ) {
        $this->useColors = $useColors && $this->supportsColors();
        $this->stream = $stream ?? STDOUT;
        $this->showTimestamps = $showTimestamps;
        $this->prefix = $prefix;
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoAdded(TodoItem $item): void
    {
        $this->writeLine($this->formatTodo($item));
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoStarted(TodoItem $item): void
    {
        $this->writeLine($this->formatTodo($item));
    }

    /**
     * {@inheritdoc}
     */
    public function onTodoCompleted(TodoItem $item): void
    {
        $this->writeLine($this->formatTodo($item));
    }

    /**
     * {@inheritdoc}
     */
    public function render(array $todos): void
    {
        if (empty($todos)) {
            $this->writeLine($this->color('No tasks.', self::COLOR_GRAY));

            return;
        }

        $this->writeLine('');
        $this->writeLine($this->color('Tasks:', self::COLOR_BOLD));

        foreach ($todos as $item) {
            $this->writeLine($this->formatTodo($item));
        }

        // Summary
        $counts = $this->countByStatus($todos);
        $summary = sprintf(
            '%d completed, %d in progress, %d pending',
            $counts['completed'],
            $counts['in_progress'],
            $counts['pending']
        );
        $this->writeLine('');
        $this->writeLine($this->color($summary, self::COLOR_GRAY));
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        // Clear the console (if supported)
        if ($this->useColors) {
            fwrite($this->stream, "\033[2J\033[H");
        }
    }

    /**
     * Enables or disables colors.
     *
     * @param bool $useColors Whether to use colors
     *
     * @return self
     */
    public function setUseColors(bool $useColors): self
    {
        $this->useColors = $useColors && $this->supportsColors();

        return $this;
    }

    /**
     * Sets the line prefix.
     *
     * @param string $prefix The prefix
     *
     * @return self
     */
    public function setPrefix(string $prefix): self
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Formats a single todo item for display.
     *
     * @param TodoItem $item The item to format
     *
     * @return string Formatted string
     */
    private function formatTodo(TodoItem $item): string
    {
        $symbol = match ($item->getStatus()) {
            TodoItem::STATUS_PENDING => $this->color(self::SYMBOL_PENDING, self::COLOR_GRAY),
            TodoItem::STATUS_IN_PROGRESS => $this->color(self::SYMBOL_IN_PROGRESS, self::COLOR_YELLOW),
            TodoItem::STATUS_COMPLETED => $this->color(self::SYMBOL_COMPLETED, self::COLOR_GREEN),
            default => $this->color(self::SYMBOL_PENDING, self::COLOR_GRAY),
        };

        $text = $item->getDisplayText();

        if ($item->isCompleted()) {
            $text = $this->color($text, self::COLOR_DIM);
        } elseif ($item->isInProgress()) {
            $text = $this->color($text, self::COLOR_YELLOW);
        }

        $line = "{$symbol} {$text}";

        if ($this->showTimestamps && $item->getCompletedAt() !== null) {
            $timestamp = $item->getCompletedAt()->format('H:i:s');
            $line .= ' ' . $this->color("({$timestamp})", self::COLOR_GRAY);
        }

        return $line;
    }

    /**
     * Writes a line to the output stream.
     *
     * @param string $text The text to write
     */
    private function writeLine(string $text): void
    {
        fwrite($this->stream, $this->prefix . $text . PHP_EOL);
    }

    /**
     * Wraps text in ANSI color codes.
     *
     * @param string $text The text
     * @param string $color The color code
     *
     * @return string Colored text
     */
    private function color(string $text, string $color): string
    {
        if (!$this->useColors) {
            return $text;
        }

        return $color . $text . self::COLOR_RESET;
    }

    /**
     * Checks if the terminal supports ANSI colors.
     *
     * @return bool
     */
    private function supportsColors(): bool
    {
        // Windows 10+ supports ANSI
        if (DIRECTORY_SEPARATOR === '\\') {
            return getenv('ANSICON') !== false
                || getenv('ConEmuANSI') === 'ON'
                || getenv('TERM') === 'xterm'
                || (function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support(STDOUT));
        }

        // Unix-like systems
        return function_exists('posix_isatty') && @posix_isatty(STDOUT);
    }

    /**
     * Counts todos by status.
     *
     * @param TodoItem[] $todos The todos
     *
     * @return array{pending: int, in_progress: int, completed: int}
     */
    private function countByStatus(array $todos): array
    {
        $counts = [
            'pending' => 0,
            'in_progress' => 0,
            'completed' => 0,
        ];

        foreach ($todos as $item) {
            if ($item->isPending()) {
                ++$counts['pending'];
            } elseif ($item->isInProgress()) {
                ++$counts['in_progress'];
            } elseif ($item->isCompleted()) {
                ++$counts['completed'];
            }
        }

        return $counts;
    }
}
