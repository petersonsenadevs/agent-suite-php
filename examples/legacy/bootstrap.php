<?php

declare(strict_types=1);

/**
 * Bootstrap file for legacy examples.
 *
 * Loads environment variables from .env file and provides helper functions.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * Load environment variables from .env file.
 */
function loadEnv(string $path = null): void
{
    $path = $path ?? __DIR__ . '/.env';

    if (!file_exists($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        // Skip comments
        if (str_starts_with(trim($line), '#')) {
            continue;
        }

        // Parse KEY=value
        if (strpos($line, '=') !== false) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Remove quotes
            if ((str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }

            // Only set if not already defined
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }
}

/**
 * Get environment variable with validation.
 */
function env(string $key, mixed $default = null): mixed
{
    $value = getenv($key);

    if ($value === false) {
        return $default;
    }

    return $value;
}

/**
 * Get required environment variable or exit with error.
 */
function requireEnv(string $key): string
{
    $value = getenv($key);

    if ($value === false || $value === '') {
        echo "\n";
        echo "┌─────────────────────────────────────────────────────────┐\n";
        echo "│  ERROR: {$key} is not set                              \n";
        echo "├─────────────────────────────────────────────────────────┤\n";
        echo "│  Option 1: Create a .env file in examples/legacy/       │\n";
        echo "│                                                         │\n";
        echo "│    OPENAI_API_KEY=sk-your-key-here                      │\n";
        echo "│    GOOGLE_API_KEY=your-google-key-here                  │\n";
        echo "│                                                         │\n";
        echo "│  Option 2: Set environment variable                     │\n";
        echo "│                                                         │\n";
        echo "│    Windows CMD:        set {$key}=your-key\n";
        echo "│    Windows PowerShell: \$env:{$key}=\"your-key\"\n";
        echo "│    Linux/Mac:          export {$key}=\"your-key\"\n";
        echo "└─────────────────────────────────────────────────────────┘\n";
        echo "\n";
        exit(1);
    }

    return $value;
}

// Auto-load .env file
loadEnv();
