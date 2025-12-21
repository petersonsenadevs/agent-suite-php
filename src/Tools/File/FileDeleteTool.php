<?php

declare(strict_types=1);

namespace AgentPHP\Tools\File;

use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;

/**
 * Tool for deleting files.
 *
 * Deletes a file from the filesystem.
 * Requires approval as this is a destructive operation.
 */
class FileDeleteTool extends AbstractTool
{
    /** @var string Tool name */
    protected string $name = 'file_delete';

    /** @var string Tool description */
    protected string $description = 'Deletes a file from the filesystem. This operation cannot be undone. Only works on files, not directories.';

    /** @var bool Requires approval - destructive operation */
    protected bool $requiresApproval = true;

    /**
     * Creates a new FileDeleteTool.
     */
    public function __construct()
    {
        $this->parameters = $this->buildSchema();
    }

    /**
     * {@inheritdoc}
     */
    protected function handle(array $arguments): array
    {
        $filePath = $arguments['file_path'];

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
                'error' => "Path is not a file (directories cannot be deleted with this tool): {$filePath}",
                'success' => false,
            ];
        }

        // Check if file is writable (required for deletion)
        $directory = dirname($filePath);

        if (!is_writable($directory)) {
            return [
                'error' => "Cannot delete file: directory is not writable: {$directory}",
                'success' => false,
            ];
        }

        // Get file info before deletion
        $fileSize = filesize($filePath);

        // Delete file
        if (!unlink($filePath)) {
            return [
                'error' => "Failed to delete file: {$filePath}",
                'success' => false,
            ];
        }

        return [
            'success' => true,
            'file_path' => $filePath,
            'deleted' => true,
            'size_bytes' => $fileSize,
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
            ->addString('file_path', 'The absolute path to the file to delete', required: true)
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
}
