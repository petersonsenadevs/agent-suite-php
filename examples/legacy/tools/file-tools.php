<?php

declare(strict_types=1);

/**
 * File Tools Example
 *
 * This example demonstrates the use of File Tools for reading, writing,
 * editing, and deleting files. These tools allow an AI agent to interact
 * with the filesystem in a controlled manner.
 *
 * NOTE: FileWrite, FileEdit, and FileDelete require approval by default
 * as they are destructive operations.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\File\FileReadTool;
use AgentPHP\Tools\File\FileWriteTool;
use AgentPHP\Tools\File\FileEditTool;
use AgentPHP\Tools\File\FileDeleteTool;

echo "=== File Tools Example ===\n\n";

// Create a temporary directory for this example
$tempDir = sys_get_temp_dir() . '/agentphp_example_' . uniqid();
mkdir($tempDir, 0755, true);
echo "Working directory: {$tempDir}\n\n";

// Get API key
$apiKey = requireEnv('OPENAI_API_KEY');

// Create the file tools
$readTool = new FileReadTool();
$writeTool = new FileWriteTool();
$editTool = new FileEditTool(createBackup: true);
$deleteTool = new FileDeleteTool();

echo "--- Tool Information ---\n";
echo "FileReadTool: requiresApproval = " . ($readTool->requiresApproval() ? 'true' : 'false') . "\n";
echo "FileWriteTool: requiresApproval = " . ($writeTool->requiresApproval() ? 'true' : 'false') . "\n";
echo "FileEditTool: requiresApproval = " . ($editTool->requiresApproval() ? 'true' : 'false') . "\n";
echo "FileDeleteTool: requiresApproval = " . ($deleteTool->requiresApproval() ? 'true' : 'false') . "\n\n";

// Demonstrate direct tool execution (without agent)
echo "--- Direct Tool Execution Demo ---\n\n";

// 1. Write a file
echo "1. Writing a new file...\n";
$writeResult = $writeTool->execute([
    'file_path' => $tempDir . '/hello.txt',
    'content' => "Hello, World!\nThis is a test file.\nCreated by FileWriteTool.",
]);
$writeData = $writeResult->getResult();
if ($writeData['success']) {
    echo "   Created: {$writeData['file_path']}\n";
    echo "   Bytes written: {$writeData['bytes_written']}\n\n";
} else {
    echo "   Error: {$writeData['error']}\n\n";
}

// 2. Read the file
echo "2. Reading the file...\n";
$readResult = $readTool->execute([
    'file_path' => $tempDir . '/hello.txt',
]);
$readData = $readResult->getResult();
if ($readData['success']) {
    echo "   Content:\n";
    echo "   " . str_replace("\n", "\n   ", $readData['content']) . "\n\n";
    echo "   Lines read: {$readData['line_count']}\n\n";
} else {
    echo "   Error: {$readData['error']}\n\n";
}

// 3. Edit the file
echo "3. Editing the file (replacing 'World' with 'Universe')...\n";
$editResult = $editTool->execute([
    'file_path' => $tempDir . '/hello.txt',
    'old_string' => 'World',
    'new_string' => 'Universe',
]);
$editData = $editResult->getResult();
if ($editData['success']) {
    echo "   Replacements made: {$editData['replacements']}\n";
    if (isset($editData['backup_path'])) {
        echo "   Backup created: {$editData['backup_path']}\n";
    }
    echo "\n";
} else {
    echo "   Error: {$editData['error']}\n\n";
}

// 4. Read the edited file
echo "4. Reading the edited file...\n";
$readResult = $readTool->execute([
    'file_path' => $tempDir . '/hello.txt',
]);
$readData = $readResult->getResult();
if ($readData['success']) {
    echo "   Content:\n";
    echo "   " . str_replace("\n", "\n   ", $readData['content']) . "\n\n";
} else {
    echo "   Error: {$readData['error']}\n\n";
}

// 5. Write a file with directory creation
echo "5. Writing a file in a new subdirectory...\n";
$writeResult = $writeTool->execute([
    'file_path' => $tempDir . '/subdir/nested/file.txt',
    'content' => "This file is in a nested directory.",
    'create_directories' => true,
]);
$writeData = $writeResult->getResult();
if ($writeData['success']) {
    echo "   Created: {$writeData['file_path']}\n\n";
} else {
    echo "   Error: {$writeData['error']}\n\n";
}

// 6. Delete the first file
echo "6. Deleting the hello.txt file...\n";
$deleteResult = $deleteTool->execute([
    'file_path' => $tempDir . '/hello.txt',
]);
$deleteData = $deleteResult->getResult();
if ($deleteData['success']) {
    echo "   Deleted: {$deleteData['file_path']}\n";
    echo "   Size was: {$deleteData['size_bytes']} bytes\n\n";
} else {
    echo "   Error: {$deleteData['error']}\n\n";
}

// 7. Try to read the deleted file
echo "7. Trying to read deleted file (should fail)...\n";
$readResult = $readTool->execute([
    'file_path' => $tempDir . '/hello.txt',
]);
$readData = $readResult->getResult();
if ($readData['success']) {
    echo "   Unexpected success!\n\n";
} else {
    echo "   Expected error: {$readData['error']}\n\n";
}

echo "--- Error Handling Demo ---\n\n";

// 8. Path traversal rejection
echo "8. Testing path traversal protection...\n";
$readResult = $readTool->execute([
    'file_path' => $tempDir . '/../../../etc/passwd',
]);
$readData = $readResult->getResult();
echo "   Error: {$readData['error']}\n\n";

// 9. Relative path rejection
echo "9. Testing relative path rejection...\n";
$readResult = $readTool->execute([
    'file_path' => 'relative/path.txt',
]);
$readData = $readResult->getResult();
echo "   Error: {$readData['error']}\n\n";

// Clean up
echo "--- Cleanup ---\n";
echo "Cleaning up temporary files...\n";
removeDirectory($tempDir);
echo "Done!\n\n";

echo "=== Example Complete ===\n";

/**
 * Recursively removes a directory.
 */
function removeDirectory(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $files = array_diff(scandir($dir), ['.', '..']);

    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? removeDirectory($path) : unlink($path);
    }

    rmdir($dir);
}
