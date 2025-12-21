<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Unit\Tools\File;

use AgentPHP\Tools\File\FileEditTool;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgentPHP\Tools\File\FileEditTool
 */
class FileEditToolTest extends TestCase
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
        $tool = new FileEditTool();

        $this->assertSame('file_edit', $tool->getName());
    }

    public function testGetDescription(): void
    {
        $tool = new FileEditTool();

        $this->assertNotEmpty($tool->getDescription());
    }

    public function testRequiresApproval(): void
    {
        $tool = new FileEditTool();

        $this->assertTrue($tool->requiresApproval());
    }

    public function testGetParameters(): void
    {
        $tool = new FileEditTool();

        $params = $tool->getParameters();

        $this->assertSame('object', $params['type']);
        $this->assertArrayHasKey('file_path', $params['properties']);
        $this->assertArrayHasKey('old_string', $params['properties']);
        $this->assertArrayHasKey('new_string', $params['properties']);
        $this->assertArrayHasKey('replace_all', $params['properties']);
        $this->assertContains('file_path', $params['required']);
        $this->assertContains('old_string', $params['required']);
        $this->assertContains('new_string', $params['required']);
    }

    public function testReplacesText(): void
    {
        $tool = new FileEditTool(createBackup: false);
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello World');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'World',
            'new_string' => 'Universe',
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertSame(1, $data['replacements']);
        $this->assertSame('Hello Universe', file_get_contents($filePath));
    }

    public function testFailsOnNonExistentFile(): void
    {
        $tool = new FileEditTool();
        $filePath = $this->tempDir . '/nonexistent.txt';

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'test',
            'new_string' => 'replaced',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not found', $data['error']);
    }

    public function testFailsWhenStringNotFound(): void
    {
        $tool = new FileEditTool();
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello World');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'nonexistent',
            'new_string' => 'replaced',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not found', $data['error']);
    }

    public function testFailsOnNonUniqueMatch(): void
    {
        $tool = new FileEditTool();
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello Hello Hello');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'Hello',
            'new_string' => 'Hi',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not unique', $data['error']);
        $this->assertStringContainsString('3', $data['error']); // 3 occurrences
    }

    public function testReplaceAllOption(): void
    {
        $tool = new FileEditTool(createBackup: false);
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello Hello Hello');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'Hello',
            'new_string' => 'Hi',
            'replace_all' => true,
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertSame(3, $data['replacements']);
        $this->assertSame('Hi Hi Hi', file_get_contents($filePath));
    }

    public function testRejectsRelativePath(): void
    {
        $tool = new FileEditTool();

        $result = $tool->execute([
            'file_path' => 'relative/path.txt',
            'old_string' => 'test',
            'new_string' => 'replaced',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('absolute', $data['error']);
    }

    public function testRejectsPathTraversal(): void
    {
        $tool = new FileEditTool();

        $result = $tool->execute([
            'file_path' => $this->tempDir . '/../etc/passwd',
            'old_string' => 'test',
            'new_string' => 'replaced',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('traversal', $data['error']);
    }

    public function testCreatesBackupByDefault(): void
    {
        $tool = new FileEditTool(); // createBackup: true by default
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello World');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'World',
            'new_string' => 'Universe',
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('backup_path', $data);
        $this->assertFileExists($data['backup_path']);
        $this->assertSame('Hello World', file_get_contents($data['backup_path']));
    }

    public function testNoBackupWhenDisabled(): void
    {
        $tool = new FileEditTool(createBackup: false);
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello World');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'World',
            'new_string' => 'Universe',
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertArrayNotHasKey('backup_path', $data);
    }

    public function testReportsBytesWritten(): void
    {
        $tool = new FileEditTool(createBackup: false);
        $filePath = $this->tempDir . '/file.txt';
        file_put_contents($filePath, 'Hello World');

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => 'World',
            'new_string' => 'Universe',
        ]);

        $data = $result->getResult();
        $this->assertArrayHasKey('bytes_written', $data);
        $this->assertSame(strlen('Hello Universe'), $data['bytes_written']);
    }

    public function testMultilineReplacement(): void
    {
        $tool = new FileEditTool(createBackup: false);
        $filePath = $this->tempDir . '/file.txt';
        $content = "function test() {\n    return true;\n}";
        file_put_contents($filePath, $content);

        $result = $tool->execute([
            'file_path' => $filePath,
            'old_string' => "    return true;",
            'new_string' => "    return false;",
        ]);

        $data = $result->getResult();
        $this->assertTrue($data['success']);
        $this->assertStringContainsString('return false', file_get_contents($filePath));
    }

    public function testReportsIfNotAFile(): void
    {
        $tool = new FileEditTool();

        $result = $tool->execute([
            'file_path' => $this->tempDir,
            'old_string' => 'test',
            'new_string' => 'replaced',
        ]);

        $data = $result->getResult();
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not a file', $data['error']);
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
