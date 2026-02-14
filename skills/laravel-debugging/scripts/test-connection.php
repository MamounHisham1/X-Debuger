#!/usr/bin/env php
<?php

/**
 * Xdebug Connection Test Script
 *
 * Tests if Xdebug is properly configured and can accept connections.
 * Usage: php scripts/test-connection.php
 */

echo "================================" . PHP_EOL;
echo "Xdebug Connection Test" . PHP_EOL;
echo "================================" . PHP_EOL . PHP_EOL;

// Test 1: Check if Xdebug is loaded
echo "Test 1: Checking if Xdebug is loaded..." . PHP_EOL;
if (extension_loaded('xdebug')) {
    echo "✓ Xdebug is loaded" . PHP_EOL;
    $xdebugVersion = phpversion('xdebug');
    echo "  Version: {$xdebugVersion}" . PHP_EOL;
} else {
    echo "✗ Xdebug is NOT loaded" . PHP_EOL;
    echo PHP_EOL;
    echo "Please install Xdebug:" . PHP_EOL;
    echo "  Linux: sudo pecl install xdebug" . PHP_EOL;
    echo "  macOS: brew install php (Xdebug is included)" . PHP_EOL;
    echo "  Windows: https://xdebug.org/download.php" . PHP_EOL;
    exit(1);
}
echo PHP_EOL;

// Test 2: Check Xdebug mode
echo "Test 2: Checking Xdebug mode..." . PHP_EOL;
$xdebugMode = ini_get('xdebug.mode');
if (str_contains($xdebugMode, 'debug')) {
    echo "✓ Xdebug debug mode is enabled" . PHP_EOL;
    echo "  Mode: {$xdebugMode}" . PHP_EOL;
} else {
    echo "✗ Xdebug debug mode is NOT enabled" . PHP_EOL;
    echo "  Current mode: {$xdebugMode}" . PHP_EOL;
    echo PHP_EOL;
    echo "Fix: Add to php.ini:" . PHP_EOL;
    echo "  xdebug.mode=debug,develop" . PHP_EOL;
}
echo PHP_EOL;

// Test 3: Check Xdebug client port
echo "Test 3: Checking Xdebug client port..." . PHP_EOL;
$xdebugPort = ini_get('xdebug.client_port');
echo "  Client port: " . ($xdebugPort ?: 'not set (default: 9003)') . PHP_EOL;
if (empty($xdebugPort)) {
    echo "  ⚠ Using default port 9003" . PHP_EOL;
    $xdebugPort = 9003;
}
echo PHP_EOL;

// Test 4: Check if Xdebug starts with request
echo "Test 4: Checking Xdebug start_with_request setting..." . PHP_EOL;
$startWithRequest = ini_get('xdebug.start_with_request');
echo "  Start with request: {$startWithRequest}" . PHP_EOL;
if ($startWithRequest === 'yes' || $startWithRequest === 'trigger') {
    echo "✓ Xdebug will start debugging automatically" . PHP_EOL;
} else {
    echo "ℹ Xdebug requires trigger to start debugging" . PHP_EOL;
    echo "  Fix: Add to php.ini:" . PHP_EOL;
    echo "    xdebug.start_with_request=yes" . PHP_EOL;
}
echo PHP_EOL;

// Test 5: Check Xdebug client host
echo "Test 5: Checking Xdebug client host..." . PHP_EOL;
$clientHost = ini_get('xdebug.client_host');
echo "  Client host: " . ($clientHost ?: 'not set') . PHP_EOL;
if (empty($clientHost)) {
    echo "  ⚠ Using default host: 127.0.0.1" . PHP_EOL;
}
echo PHP_EOL;

// Test 6: Check Xdebug log
echo "Test 6: Checking Xdebug log configuration..." . PHP_EOL;
$xdebugLog = ini_get('xdebug.log');
echo "  Log file: " . ($xdebugLog ?: 'not set') . PHP_EOL;
if (!empty($xdebugLog)) {
    if (is_writable(dirname($xdebugLog)) || file_exists($xdebugLog)) {
        echo "✓ Log directory is writable" . PHP_EOL;
    } else {
        echo "✗ Log directory is NOT writable" . PHP_EOL;
    }
}
echo PHP_EOL;

// Test 7: Try to create socket connection
echo "Test 7: Testing if Xdebug is accepting connections..." . PHP_EOL;
$timeout = 1;
$host = $clientHost ?: '127.0.0.1';
$port = (int) ($xdebugPort ?: 9003);

$socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
if ($socket) {
    echo "✓ Port {$port} is open and accepting connections" . PHP_EOL;
    fclose($socket);
} else {
    echo "⚠ Port {$port} is not accepting connections (this is expected when not debugging)" . PHP_EOL;
    echo "  Error: {$errstr} ({$errno})" . PHP_EOL;
    echo PHP_EOL;
    echo "This is normal! Xdebug only listens when:" . PHP_EOL;
    echo "  - A PHP script is running with Xdebug enabled" . PHP_EOL;
    echo "  - Your debugger (VS Code) is ready to accept connections" . PHP_EOL;
}
echo PHP_EOL;

// Test 8: Check PHP configuration files
echo "Test 8: PHP configuration files..." . PHP_EOL;
$phpIniPath = php_ini_loaded_file();
echo "  Loaded php.ini: {$phpIniPath}" . PHP_EOL;

$scannedDirs = php_ini_scanned_files();
if ($scannedDirs) {
    echo "  Scanned directories:" . PHP_EOL;
    foreach (explode(',', $scannedDirs) as $file) {
        echo "    - " . trim($file) . PHP_EOL;
        if (str_contains($file, 'xdebug.ini')) {
            echo "      ✓ Xdebug configuration found" . PHP_EOL;
        }
    }
}
echo PHP_EOL;

// Test 9: Summary
echo "================================" . PHP_EOL;
echo "Summary" . PHP_EOL;
echo "================================" . PHP_EOL;
echo PHP_EOL;
echo "Xdebug version: " . phpversion('xdebug') . PHP_EOL;
echo "Xdebug mode: " . (ini_get('xdebug.mode') ?: 'not set') . PHP_EOL;
echo "Client host: " . (ini_get('xdebug.client_host') ?: '127.0.0.1 (default)') . PHP_EOL;
echo "Client port: " . (ini_get('xdebug.client_port') ?: '9003 (default)') . PHP_EOL;
echo PHP_EOL;

// Check if all tests passed
$allPassed = true;
if (!extension_loaded('xdebug')) {
    $allPassed = false;
}
if (!str_contains(ini_get('xdebug.mode'), 'debug')) {
    $allPassed = false;
}

if ($allPassed) {
    echo "✓ All critical tests passed!" . PHP_EOL;
    echo PHP_EOL;
    echo "Your Xdebug installation looks good." . PHP_EOL;
    echo PHP_EOL;
    echo "Next steps:" . PHP_EOL;
    echo "1. Open VS Code" . PHP_EOL;
    echo "2. Press F5 or click 'Run and Debug'" . PHP_EOL;
    echo "3. Set a breakpoint in your code" . PHP_EOL;
    echo "4. Make a request to your Laravel app" . PHP_EOL;
    echo "5. VS Code should stop at your breakpoint" . PHP_EOL;
    echo PHP_EOL;
    echo "For more help, see:" . PHP_EOL;
    echo "  references/vscode-integration.md" . PHP_EOL;
    echo "  references/xdebug-setup.md" . PHP_EOL;
} else {
    echo "⚠ Some tests failed. Please review the output above." . PHP_EOL;
    echo PHP_EOL;
    echo "Common fixes:" . PHP_EOL;
    echo "1. Install Xdebug: bash scripts/install-xdebug.sh" . PHP_EOL;
    echo "2. Enable debug mode in php.ini: xdebug.mode=debug,develop" . PHP_EOL;
    echo "3. Restart PHP-FPM: sudo systemctl restart php-fpm" . PHP_EOL;
    echo PHP_EOL;
    exit(1);
}
