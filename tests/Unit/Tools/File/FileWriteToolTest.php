<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools\File;

use AgentPHP\Tools\File\FileWriteTool;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\File\FileWriteTool
 */
class FileWriteToolTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/agentphp_test_' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testGetName(): void
    {
        $tool = new FileWriteTool();

        $this->assertSame('file_write', $tool->getName());
    }

    public function testGetDescription(): void
    {
        $tool = new FileWriteTool();

        $this->assertNotEmpty($tool->getDescription());
    }

    public function testRequiresApproval(): void
    {
        $tool = new FileWriteTool();

        $this->assertTrue($tool->requiresApproval());
    }

    public function testGetParameters(): void
    {
        $tool = new FileWriteTool();

        $params = $tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('file_path', $params['properties']);
        $this->assertArrayHasKey('content', $params['properties']);
        $this->assertArrayHasKey('create_directories', $params['properties']);
        $this->assertContains('file_path', $params['required']);
        $this->assertContains('content', $params['required']);
    }

    public function testWritesToNewFile(): void
    {
        $tool = new FileWriteTool();
        $filePath = $this->tempDir . '/new_file.txt';
        $content = 'Hello, World!';

        $result = $tool->execute(['file_path' => $filePath, 'content' => $content]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertTrue($data['created']);
        $this->assertFalse($data['overwritten']);
        $this->assertFileExists($filePath);
        $this->assertSame($content, file_get_contents($filePath));
    }

    public function testOverwritesExistingFile(): void
    {
        $tool = new FileWriteTool();
        $filePath = $this->tempDir . '/existing.txt';
        file_put_contents($filePath, 'Old content');

        $result = $tool->execute(['file_path' => $filePath, 'content' => 'New content']);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertFalse($data['created']);
        $this->assertTrue($data['overwritten']);
        $this->assertSame('New content', file_get_contents($filePath));
    }

    public function testRejectsRelativePath(): void
    {
        $tool = new FileWriteTool();

        $result = $tool->execute(['file_path' => 'relative/path.txt', 'content' => 'test']);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('absolute', $data['error']);
    }

    public function testRejectsPathTraversal(): void
    {
        $tool = new FileWriteTool();

        $result = $tool->execute([
            'file_path' => $this->tempDir . '/../etc/passwd',
            'content' => 'test',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('traversal', $data['error']);
    }

    public function testFailsIfDirectoryDoesNotExist(): void
    {
        $tool = new FileWriteTool();
        $filePath = $this->tempDir . '/nonexistent/file.txt';

        $result = $tool->execute(['file_path' => $filePath, 'content' => 'test']);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('does not exist', $data['error']);
    }

    public function testCreatesDirectoriesIfEnabled(): void
    {
        $tool = new FileWriteTool();
        $filePath = $this->tempDir . '/new/nested/dir/file.txt';

        $result = $tool->execute([
            'file_path' => $filePath,
            'content' => 'test',
            'create_directories' => true,
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertFileExists($filePath);
    }

    public function testReportsBytesWritten(): void
    {
        $tool = new FileWriteTool();
        $filePath = $this->tempDir . '/file.txt';
        $content = 'Hello, World!';

        $result = $tool->execute(['file_path' => $filePath, 'content' => $content]);

        $data = $result->getResult();
        $this->assertSame(strlen($content), $data['bytes_written']);
    }

    public function testCreatesBackupWhenEnabled(): void
    {
        $tool = new FileWriteTool(createBackup: true);
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Original content');

        $result = $tool->execute(['file_path' => $filePath, 'content' => 'New content']);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('backup_path', $data);
        $this->assertFileExists($data['backup_path']);
        $this->assertSame('Original content', file_get_contents($data['backup_path']));
    }

    public function testNoBackupForNewFiles(): void
    {
        $tool = new FileWriteTool(createBackup: true);
        $filePath = $this->tempDir . '/new_file.txt';

        $result = $tool->execute(['file_path' => $filePath, 'content' => 'New content']);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertArrayNotHasKey('backup_path', $data);
    }

    public function testWindowsAbsolutePathIsRecognized(): void
    {
        $tool = new FileWriteTool();

        // Test that Windows-style paths are recognized as absolute
        // We use a path in the temp directory to avoid permission issues
        $tempPath = sys_get_temp_dir();

        // Only test on Windows where we have actual Windows paths
        if (DIRECTORY_SEPARATOR !== '\\') {
            $this->markTestSkipped('Windows path test only runs on Windows');
        }

        $filePath = $tempPath . '\\windows_path_test_' . uniqid() . '.txt';

        $result = $tool->execute([
            'file_path' => $filePath,
            'content' => 'test',
        ]);

        $data = $result->getResult();
        // Should succeed or fail for reasons other than "path must be absolute"
        if (!$data['success']) {
            $this->assertStringNotContainsString('absolute', $data['error']);
        } else {
            $this->assertTrue($data['success']);
            // Clean up
            @unlink($filePath);
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }
}
