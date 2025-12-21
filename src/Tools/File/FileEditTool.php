<?php

declare(strict_types=1);

namespace AgentPHP\Tools\File;

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

/**
 * Tool for editing file contents.
 *
 * Performs search and replace operations on existing files.
 * Requires approval as this is a destructive operation.
 */
class FileEditTool extends AbstractTool
{
    /** @var string Tool name */
    protected string $name = 'file_edit';

    /** @var string Tool description */
    protected string $description = 'Edits an existing file by replacing text. The old_string must be unique in the file unless replace_all is true. Use this for precise modifications to existing files.';

    /** @var bool Requires approval - destructive operation */
    protected bool $requiresApproval = true;

    /** @var bool Whether to create backup before editing */
    private bool $createBackup;

    /**
     * Creates a new FileEditTool.
     *
     * @param bool $createBackup Whether to create backup before editing (default: true)
     */
    public function __construct(bool $createBackup = true)
    {
        $this->createBackup = $createBackup;
        $this->parameters = $this->buildSchema();
    }

    /**
     * {@inheritdoc}
     */
    protected function handle(array $arguments): array
    {
        $filePath = $arguments['file_path'];
        $oldString = $arguments['old_string'];
        $newString = $arguments['new_string'];
        $replaceAll = $arguments['replace_all'] ?? false;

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

        // Check file is writable
        if (!is_writable($filePath)) {
            return [
                'error' => "File is not writable: {$filePath}",
                'success' => false,
            ];
        }

        // Read current content
        $content = file_get_contents($filePath);

        if ($content === false) {
            return [
                'error' => "Failed to read file: {$filePath}",
                'success' => false,
            ];
        }

        // Check if old_string exists
        $occurrences = substr_count($content, $oldString);

        if ($occurrences === 0) {
            return [
                'error' => 'The old_string was not found in the file',
                'success' => false,
            ];
        }

        // Check uniqueness if not replacing all
        if (!$replaceAll && $occurrences > 1) {
            return [
                'error' => "The old_string is not unique (found {$occurrences} occurrences). Provide more context to make it unique, or set replace_all to true.",
                'success' => false,
            ];
        }

        // Create backup if enabled
        $backupPath = null;

        if ($this->createBackup) {
            $backupPath = $this->createBackupFile($filePath);

            if ($backupPath === null) {
                return [
                    'error' => "Failed to create backup for: {$filePath}",
                    'success' => false,
                ];
            }
        }

        // Perform replacement
        if ($replaceAll) {
            $newContent = str_replace($oldString, $newString, $content, $count);
        } else {
            // Replace only first occurrence
            $pos = strpos($content, $oldString);
            $newContent = substr_replace($content, $newString, $pos, strlen($oldString));
            $count = 1;
        }

        // Write file
        $bytesWritten = file_put_contents($filePath, $newContent);

        if ($bytesWritten === false) {
            return [
                'error' => "Failed to write file: {$filePath}",
                'success' => false,
            ];
        }

        $result = [
            'success' => true,
            'file_path' => $filePath,
            'replacements' => $count,
            'bytes_written' => $bytesWritten,
        ];

        if ($backupPath !== null) {
            $result['backup_path'] = $backupPath;
        }

        return $result;
    }

    /**
     * Builds the parameter schema.
     *
     * @return array
     */
    private function buildSchema(): array
    {
        return ToolSchemaBuilder::create()
            ->addString('file_path', 'The absolute path to the file to edit', required: true)
            ->addString('old_string', 'The exact text to find and replace', required: true)
            ->addString('new_string', 'The text to replace it with', required: true)
            ->addBoolean('replace_all', 'Replace all occurrences (default: false, replaces only the first unique match)', default: false)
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
     * Creates a backup of a file.
     *
     * @param string $path Original file path
     *
     * @return string|null Backup path or null on failure
     */
    private function createBackupFile(string $path): ?string
    {
        $backupPath = $path . '.bak.' . date('YmdHis');

        if (copy($path, $backupPath)) {
            return $backupPath;
        }

        return null;
    }
}
