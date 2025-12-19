<?php

declare(strict_types=1);

/**
 * PHPUnit Bootstrap File
 *
 * This file is automatically loaded by PHPUnit before running tests.
 * It sets up the autoloader and any global configuration needed for testing.
 *
 * @package AgentPHP\Tests
 */

// Ensure we're in the correct timezone
date_default_timezone_set('UTC');

// Load Composer autoloader
$autoloader = __DIR__ . '/../vendor/autoload.php';

if (!file_exists($autoloader)) {
    echo 'Composer autoloader not found. Please run "composer install" first.' . PHP_EOL;
    exit(1);
}

require_once $autoloader;

// Set error reporting to maximum
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

// Define test constants if needed
if (!defined('AGENTPHP_TESTING')) {
    define('AGENTPHP_TESTING', true);
}

// Load environment variables for testing if .env.testing exists
$envTestFile = __DIR__ . '/../.env.testing';
if (file_exists($envTestFile)) {
    $lines = file($envTestFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            putenv(trim($line));
        }
    }
}
