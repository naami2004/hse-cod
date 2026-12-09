<?php

/**
 * Clear Laravel cache for route changes.
 * Run this script on the production server after deploying code changes.
 */

$startTime = microtime(true);

// Laravel base path - adjust if your project structure is different
$basePath = __DIR__;

// Check if Laravel's bootstrap autoload exists
$autoloadFile = $basePath . '/vendor/autoload.php';
if (!file_exists($autoloadFile)) {
    die("Error: vendor/autoload.php not found. Please run composer install first.\n");
}

require $autoloadFile;

$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Clear route cache
if (file_exists($basePath . '/bootstrap/cache/routes-v7.php')) {
    unlink($basePath . '/bootstrap/cache/routes-v7.php');
    echo "✓ Route cache cleared\n";
} else {
    echo "ℹ No route cache file found\n";
}

// Also clear config cache just in case
if (file_exists($basePath . '/bootstrap/cache/config.php')) {
    unlink($basePath . '/bootstrap/cache/config.php');
    echo "✓ Config cache cleared\n";
}

$elapsed = round(microtime(true) - $startTime, 3);
echo "\nDone in {$elapsed}s\n";
echo "You can now access /profile/password\n";
