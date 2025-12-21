<?php

declare(strict_types=1);

namespace AgentPHP\Tools\File;

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

/**
 * Tool for writing content to files.
 *
 * Creates new files or overwrites existing ones.
 * Requires approval as this is a destructive operation.
 */
class FileWriteTool extends AbstractTool
{
    /** @var string Tool name */
    protected string $name = 'file_write';

    /** @var string Tool description */
    protected string $description = 'Writes content to a file. Creates the file if it does not exist, or overwrites it if it does. Use this to create new files or completely replace file contents.';

    /** @var bool Requires approval - destructive operation */
    protected bool $requiresApproval = true;

    /** @var bool Whether to create backup before overwriting */
    private bool $createBackup;

    /**
     * Creates a new FileWriteTool.
     *
     * @param bool $createBackup Whether to create backup before overwriting (default: false)
     */
    public function __construct(bool $createBackup = false)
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
        $content = $arguments['content'];
        $createDirectories = $arguments['create_directories'] ?? false;

        // Validate path
        $validation = $this->validatePath($filePath);

        if ($validation !== null) {
            return ['error' => $validation, 'success' => false];
        }

        // Get directory
        $directory = dirname($filePath);

        // Check/create directory
        if (!is_dir($directory)) {
            if (!$createDirectories) {
                return [
                    'error' => "Directory does not exist: {$directory}. Set create_directories to true to create it.",
                    'success' => false,
                ];
            }

            if (!mkdir($directory, 0755, true)) {
                return [
                    'error' => "Failed to create directory: {$directory}",
                    'success' => false,
                ];
            }
        }

        // Check directory is writable
        if (!is_writable($directory)) {
            return [
                'error' => "Directory is not writable: {$directory}",
                'success' => false,
            ];
        }

        // Create backup if file exists and backup is enabled
        $fileExists = file_exists($filePath);
        $backupPath = null;

        if ($fileExists && $this->createBackup) {
            $backupPath = $this->createBackupFile($filePath);

            if ($backupPath === null) {
                return [
                    'error' => "Failed to create backup for: {$filePath}",
                    'success' => false,
                ];
            }
        }

        // Write file
        $bytesWritten = file_put_contents($filePath, $content);

        if ($bytesWritten === false) {
            return [
                'error' => "Failed to write file: {$filePath}",
                'success' => false,
            ];
        }

        $result = [
            'success' => true,
            'file_path' => $filePath,
            'bytes_written' => $bytesWritten,
            'created' => !$fileExists,
            'overwritten' => $fileExists,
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
            ->addString('file_path', 'The absolute path to the file to write', required: true)
            ->addString('content', 'The content to write to the file', required: true)
            ->addBoolean('create_directories', 'Create parent directories if they do not exist', default: false)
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
