<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools\File;

use AgentPHP\Tools\File\FileReadTool;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\File\FileReadTool
 */
class FileReadToolTest extends TestCase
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
        $tool = new FileReadTool();

        $this->assertSame('file_read', $tool->getName());
    }

    public function testGetDescription(): void
    {
        $tool = new FileReadTool();

        $this->assertNotEmpty($tool->getDescription());
    }

    public function testDoesNotRequireApproval(): void
    {
        $tool = new FileReadTool();

        $this->assertFalse($tool->requiresApproval());
    }

    public function testGetParameters(): void
    {
        $tool = new FileReadTool();

        $params = $tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('file_path', $params['properties']);
        $this->assertArrayHasKey('offset', $params['properties']);
        $this->assertArrayHasKey('limit', $params['properties']);
        $this->assertContains('file_path', $params['required']);
    }

    public function testReadsExistingFile(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Line 1\nLine 2\nLine 3");

        $result = $tool->execute(['file_path' => $filePath]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertSame(3, $data['line_count']);
        $this->assertStringContainsString('Line 1', $data['content']);
    }

    public function testHandlesNonExistentFile(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/nonexistent.txt';

        $result = $tool->execute(['file_path' => $filePath]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not found', $data['error']);
    }

    public function testRejectsRelativePath(): void
    {
        $tool = new FileReadTool();

        $result = $tool->execute(['file_path' => 'relative/path.txt']);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('absolute', $data['error']);
    }

    public function testRejectsPathTraversal(): void
    {
        $tool = new FileReadTool();

        $result = $tool->execute(['file_path' => $this->tempDir . '/../etc/passwd']);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('traversal', $data['error']);
    }

    public function testRespectsOffset(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Line 1\nLine 2\nLine 3\nLine 4\nLine 5");

        $result = $tool->execute(['file_path' => $filePath, 'offset' => 3]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertSame(3, $data['line_count']);
        $this->assertStringContainsString('Line 3', $data['content']);
        $this->assertStringNotContainsString('Line 1', $data['content']);
    }

    public function testRespectsLimit(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Line 1\nLine 2\nLine 3\nLine 4\nLine 5");

        $result = $tool->execute(['file_path' => $filePath, 'limit' => 2]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertSame(2, $data['line_count']);
        $this->assertTrue($data['truncated']);
    }

    public function testRespectsOffsetAndLimit(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Line 1\nLine 2\nLine 3\nLine 4\nLine 5");

        $result = $tool->execute(['file_path' => $filePath, 'offset' => 2, 'limit' => 2]);

        $this->assertTrue($result->isSuccess());
        $data = $result->getResult();
        $this->assertSame(2, $data['line_count']);
        $this->assertStringContainsString('Line 2', $data['content']);
        $this->assertStringContainsString('Line 3', $data['content']);
    }

    public function testFormatsWithLineNumbers(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Hello\nWorld");

        $result = $tool->execute(['file_path' => $filePath]);

        $data = $result->getResult();
        // The format is "     1\tHello" with spaces padding the line number
        $this->assertStringContainsString('1', $data['content']);
        $this->assertStringContainsString('Hello', $data['content']);
        $this->assertStringContainsString('2', $data['content']);
        $this->assertStringContainsString('World', $data['content']);
    }

    public function testReportsIfNotAFile(): void
    {
        $tool = new FileReadTool();

        $result = $tool->execute(['file_path' => $this->tempDir]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not a file', $data['error']);
    }

    public function testReturnsTotalLines(): void
    {
        $tool = new FileReadTool();
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, "Line 1\nLine 2\nLine 3\nLine 4\nLine 5");

        $result = $tool->execute(['file_path' => $filePath, 'limit' => 2]);

        $data = $result->getResult();
        $this->assertSame(5, $data['total_lines']);
        $this->assertSame(2, $data['line_count']);
    }

    public function testWindowsAbsolutePath(): void
    {
        $tool = new FileReadTool();

        // This will fail because file doesn't exist, but path should be valid
        $result = $tool->execute(['file_path' => 'C:\\Windows\\System32\\file.txt']);

        $data = $result->getResult();
        // Should fail for "not found", not for "path must be absolute"
        $this->assertStringContainsString('not found', $data['error']);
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
