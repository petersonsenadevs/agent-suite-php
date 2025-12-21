<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools\File;

use AgentPHP\Tools\File\FileDeleteTool;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\File\FileDeleteTool
 */
class FileDeleteToolTest extends TestCase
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
        $tool = new FileDeleteTool();

        $this->assertSame('file_delete', $tool->getName());
    }

    public function testGetDescription(): void
    {
        $tool = new FileDeleteTool();

        $this->assertNotEmpty($tool->getDescription());
    }

    public function testRequiresApproval(): void
    {
        $tool = new FileDeleteTool();

        $this->assertTrue($tool->requiresApproval());
    }

    public function testGetParameters(): void
    {
        $tool = new FileDeleteTool();

        $params = $tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('file_path', $params['properties']);
        $this->assertContains('file_path', $params['required']);
    }

    public function testDeletesFile(): void
    {
        $tool = new FileDeleteTool();
        $filePath = $this->tempDir . '/to_delete.txt';
        file_put_contents($filePath, 'Content to delete');

        $this->assertFileExists($filePath);

        $result = $tool->execute(['file_path' => $filePath]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertTrue($data['deleted']);
        $this->assertFileDoesNotExist($filePath);
    }

    public function testFailsOnNonExistentFile(): void
    {
        $tool = new FileDeleteTool();
        $filePath = $this->tempDir . '/nonexistent.txt';

        $result = $tool->execute(['file_path' => $filePath]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not found', $data['error']);
    }

    public function testRejectsRelativePath(): void
    {
        $tool = new FileDeleteTool();

        $result = $tool->execute(['file_path' => 'relative/path.txt']);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('absolute', $data['error']);
    }

    public function testRejectsPathTraversal(): void
    {
        $tool = new FileDeleteTool();

        $result = $tool->execute(['file_path' => $this->tempDir . '/../etc/passwd']);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('traversal', $data['error']);
    }

    public function testCannotDeleteDirectory(): void
    {
        $tool = new FileDeleteTool();
        $dirPath = $this->tempDir . '/subdir';
        mkdir($dirPath);

        $result = $tool->execute(['file_path' => $dirPath]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not a file', $data['error']);
        $this->assertDirectoryExists($dirPath);
    }

    public function testReportsFileSize(): void
    {
        $tool = new FileDeleteTool();
        $filePath = $this->tempDir . '/sized_file.txt';
        $content = 'Test content with known size';
        file_put_contents($filePath, $content);

        $result = $tool->execute(['file_path' => $filePath]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertSame(strlen($content), $data['size_bytes']);
    }

    public function testReturnsFilePath(): void
    {
        $tool = new FileDeleteTool();
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'content');

        $result = $tool->execute(['file_path' => $filePath]);

        $data = $result->getResult();
        $this->assertSame($filePath, $data['file_path']);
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
