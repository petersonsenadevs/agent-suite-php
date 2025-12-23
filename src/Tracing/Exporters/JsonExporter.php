<?php

declare(strict_types=1);

namespace AgentPHP\Tracing\Exporters;

use AgentPHP\Tracing\Span;
use AgentPHP\Tracing\TraceExporter;

/**
 * Exports traces to a JSON file.
 *
 * Supports both single-file and rotating log modes.
 */
class JsonExporter implements TraceExporter
{
    /** @var string The output file path */
    private string $filePath;

    /** @var bool Whether to append to the file */
    private bool $append;

    /** @var bool Whether to pretty print JSON */
    private bool $prettyPrint;

    /** @var int Maximum file size before rotation (0 = no rotation) */
    private int $maxFileSize;

    /** @var int Maximum number of backup files to keep */
    private int $maxBackups;

    /** @var resource|null File handle */
    private $fileHandle = null;

    /** @var bool Whether the exporter is shut down */
    private bool $isShutdown = false;

    /**
     * Creates a new JsonExporter.
     *
     * @param string $filePath The output file path
     * @param bool $append Whether to append to existing file
     * @param bool $prettyPrint Whether to pretty print JSON
     * @param int $maxFileSize Maximum file size before rotation (bytes)
     * @param int $maxBackups Maximum backup files to keep
     */
    public function __construct(
        string $filePath,
        bool $append = true,
        bool $prettyPrint = false,
        int $maxFileSize = 0,
        int $maxBackups = 5
    ) {
        $this->filePath = $filePath;
        $this->append = $append;
        $this->prettyPrint = $prettyPrint;
        $this->maxFileSize = $maxFileSize;
        $this->maxBackups = $maxBackups;

        $this->ensureDirectory();
    }

    /**
     * {@inheritDoc}
     */
    public function export(Span $span): void
    {
        if ($this->isShutdown) {
            return;
        }

        $this->write($span->toArray());
    }

    /**
     * {@inheritDoc}
     */
    public function exportBatch(array $spans): void
    {
        if ($this->isShutdown || empty($spans)) {
            return;
        }

        foreach ($spans as $span) {
            $this->write($span->toArray());
        }
    }

    /**
     * {@inheritDoc}
     */
    public function flush(): void
    {
        if ($this->fileHandle !== null) {
            fflush($this->fileHandle);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function shutdown(): void
    {
        $this->isShutdown = true;

        if ($this->fileHandle !== null) {
            fclose($this->fileHandle);
            $this->fileHandle = null;
        }
    }

    /**
     * Writes data to the file.
     */
    private function write(array $data): void
    {
        $this->rotateIfNeeded();

        $handle = $this->getFileHandle();
        if ($handle === null) {
            return;
        }

        $json = json_encode(
            $data,
            $this->prettyPrint ? JSON_PRETTY_PRINT : 0
        );

        fwrite($handle, $json . "\n");
    }

    /**
     * Gets the file handle, opening if necessary.
     *
     * @return resource|null
     */
    private function getFileHandle()
    {
        if ($this->fileHandle !== null) {
            return $this->fileHandle;
        }

        $mode = $this->append ? 'a' : 'w';
        $handle = @fopen($this->filePath, $mode);

        if ($handle === false) {
            error_log(sprintf(
                'JsonExporter: Unable to open file: %s',
                $this->filePath
            ));

            return null;
        }

        $this->fileHandle = $handle;

        return $this->fileHandle;
    }

    /**
     * Rotates the log file if needed.
     */
    private function rotateIfNeeded(): void
    {
        if ($this->maxFileSize <= 0) {
            return;
        }

        if (!file_exists($this->filePath)) {
            return;
        }

        $size = filesize($this->filePath);
        if ($size === false || $size < $this->maxFileSize) {
            return;
        }

        // Close current handle
        if ($this->fileHandle !== null) {
            fclose($this->fileHandle);
            $this->fileHandle = null;
        }

        // Rotate files
        for ($i = $this->maxBackups - 1; $i >= 0; $i--) {
            $oldFile = $i === 0
                ? $this->filePath
                : $this->filePath . '.' . $i;
            $newFile = $this->filePath . '.' . ($i + 1);

            if (file_exists($oldFile)) {
                if ($i + 1 >= $this->maxBackups) {
                    unlink($oldFile);
                } else {
                    rename($oldFile, $newFile);
                }
            }
        }
    }

    /**
     * Ensures the directory exists.
     */
    private function ensureDirectory(): void
    {
        $dir = dirname($this->filePath);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
