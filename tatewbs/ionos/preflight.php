<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Read-only IONOS CLI diagnostic; never load site credentials or bootstrap CMS.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
if (!is_file($root . '/index.php') || !is_dir($root . '/system')) {
    fwrite(STDERR, "Run from a TateWBS CMS tree.\n");
    exit(2);
}
$errors = [];
$warnings = [];
echo "TateWBS | IONOS shared-hosting preflight\n";
echo "CLI PHP " . PHP_VERSION . " (web PHP may differ)\n";
if (version_compare(PHP_VERSION, '8.3.0', '<')) $errors[] = 'Upstream installer requires PHP 8.3 or newer.';
foreach (['mysqli', 'mysqlnd', 'xml', 'libxml', 'pcre', 'zip', 'dom', 'curl', 'gettext'] as $extension) {
    if (!extension_loaded($extension)) $errors[] = "Missing CLI extension: $extension";
}
foreach (['gd', 'openssl', 'mbstring', 'Zend OPcache'] as $extension) {
    if (!extension_loaded($extension)) $warnings[] = "Optional CLI extension unavailable: $extension";
}
foreach (['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size', 'max_input_vars', 'display_errors'] as $key) {
    echo "$key = " . ini_get($key) . "\n";
}
foreach (['storage', 'storage/cache', 'storage/model', 'storage/compiled-templates', 'config', 'config/sites.php', 'public/media', 'public/themes', 'public/image-cache', 'plugins'] as $path) {
    if (!file_exists($root . '/' . $path)) $errors[] = "Required path missing: $path";
    elseif (!is_writable($root . '/' . $path)) $errors[] = "Required path not writable by CLI user: $path";
}
if (!is_writable(sys_get_temp_dir()) && !is_writable($root . '/storage/cache')) $errors[] = 'Neither system temp nor site cache is writable.';
if (!is_file($root . '/config/db.php')) $warnings[] = 'No database config found (normal before install).';
if (in_array('--count-files', $argv, true)) {
    $count = 0;
    $complete = true;
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            if (++$count >= 262144) { $complete = false; break; }
        }
    } catch (UnexpectedValueException $e) {
        $complete = false;
        $warnings[] = 'One or more directories could not be counted.';
    }
    echo "Entries under this site: " . ($complete ? '' : 'at least ') . $count . "\n";
    if ($count >= 200000) $warnings[] = 'Large site file count; review cache and backups before upgrading.';
}
echo "Check IONOS dashboard for contract-wide quota and effective web PHP settings.\n";
echo "Database version: run SELECT VERSION() in phpMyAdmin (this tool does not connect).\n";
foreach ($warnings as $warning) echo "WARN: $warning\n";
foreach ($errors as $error) echo "FAIL: $error\n";
echo $errors ? "Preflight found blockers.\n" : "CLI preflight passed; web runtime and database still require verification.\n";
exit($errors ? 1 : 0);
