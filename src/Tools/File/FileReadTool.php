<?php

declare(strict_types=1);

namespace AgentPHP\Tools\File;

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

/**
 * Tool for reading file contents.
 *
 * Reads the contents of a file from the filesystem.
 * Supports partial reading with offset and limit parameters.
 */
class FileReadTool extends AbstractTool
{
    /** @var string Tool name */
    protected string $name = 'file_read';

    /** @var string Tool description */
    protected string $description = 'Reads the contents of a file from the filesystem. Returns the file content with line numbers.';

    /** @var bool This is a read-only operation */
    protected bool $requiresApproval = false;

    /** @var int Maximum lines to read by default */
    private int $maxLines;

    /** @var int Maximum line length before truncation */
    private int $maxLineLength;

    /**
     * Creates a new FileReadTool.
     *
     * @param int $maxLines Maximum lines to read (default: 2000)
     * @param int $maxLineLength Maximum line length (default: 2000)
     */
    public function __construct(int $maxLines = 2000, int $maxLineLength = 2000)
    {
        $this->maxLines = $maxLines;
        $this->maxLineLength = $maxLineLength;
        $this->parameters = $this->buildSchema();
    }

    /**
     * {@inheritdoc}
     */
    protected function handle(array $arguments): array
    {
        $filePath = $arguments['file_path'];
        $offset = $arguments['offset'] ?? 1;
        $limit = $arguments['limit'] ?? $this->maxLines;

        // Validate path
        $validation = $this->validatePath($filePath);

        if ($validation !== null) {
            return ['error' => $validation, 'success' => false];
        }

        // Check file exists
        if (!file_exists($filePath)) {
            return [
                'error' => "File not found: {$filePath}",
                'success' => false,
            ];
        }

        // Check it's a file (not directory)
        if (!is_file($filePath)) {
            return [
                'error' => "Path is not a file: {$filePath}",
                'success' => false,
            ];
        }

        // Check readability
        if (!is_readable($filePath)) {
            return [
                'error' => "File is not readable: {$filePath}",
                'success' => false,
            ];
        }

        // Read file
        $content = $this->readFile($filePath, $offset, $limit);

        return [
            'success' => true,
            'file_path' => $filePath,
            'content' => $content['lines'],
            'line_count' => $content['line_count'],
            'total_lines' => $content['total_lines'],
            'offset' => $offset,
            'truncated' => $content['truncated'],
        ];
    }

    /**
     * Builds the parameter schema.
     *
     * @return array
     */
    private function buildSchema(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('file_path', 'The absolute path to the file to read', required: true)
            ->addInteger('offset', 'Line number to start reading from (1-based)', minimum: 1, default: 1)
            ->addInteger('limit', 'Maximum number of lines to read', minimum: 1, default: $this->maxLines)
            ->build();
    }

    /**
     * Validates a file path.
     *
     * @param string $path The path to validate
     *
     * @return string|null Error message or null if valid
     */
    private function validatePath(string $path): ?string
    {
        // Must be absolute path
        if (!$this->isAbsolutePath($path)) {
            return 'Path must be absolute';
        }

        // No path traversal
        if (str_contains($path, '..')) {
            return 'Path traversal not allowed';
        }

        return null;
    }

    /**
     * Checks if a path is absolute.
     *
     * @param string $path The path to check
     *
     * @return bool
     */
    private function isAbsolutePath(string $path): bool
    {
        // Windows paths: C:\, D:\, etc.
        if (preg_match('/^[A-Za-z]:[\\\\\\/]/', $path)) {
            return true;
        }

        // Unix paths: /
        if (str_starts_with($path, '/')) {
            return true;
        }

        return false;
    }

    /**
     * Reads a file with offset and limit.
     *
     * @param string $path File path
     * @param int $offset Starting line (1-based)
     * @param int $limit Max lines to read
     *
     * @return array{lines: string, line_count: int, total_lines: int, truncated: bool}
     */
    private function readFile(string $path, int $offset, int $limit): array
    {
        $lines = [];
        $lineNumber = 0;
        $truncated = false;
        $totalLines = 0;

        $handle = fopen($path, 'r');

        if ($handle === false) {
            return [
                'lines' => '',
                'line_count' => 0,
                'total_lines' => 0,
                'truncated' => false,
            ];
        }

        while (($line = fgets($handle)) !== false) {
            ++$totalLines;
            ++$lineNumber;

            // Skip lines before offset
            if ($lineNumber < $offset) {
                continue;
            }

            // Check limit
            if (count($lines) >= $limit) {
                $truncated = true;

                break;
            }

            // Truncate long lines
            $line = rtrim($line, "\r\n");

            if (mb_strlen($line) > $this->maxLineLength) {
                $line = mb_substr($line, 0, $this->maxLineLength) . '...';
            }

            // Format with line number (matching cat -n format)
            $lines[] = sprintf('%6d\t%s', $lineNumber, $line);
        }

        // Count remaining lines if truncated
        if ($truncated) {
            while (fgets($handle) !== false) {
                ++$totalLines;
            }
        }

        fclose($handle);

        return [
            'lines' => implode("\n", $lines),
            'line_count' => count($lines),
            'total_lines' => $totalLines,
            'truncated' => $truncated,
        ];
    }
}
