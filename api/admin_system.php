<?php

require_once __DIR__ . '/../src/api_helpers.php';

api_method(['GET']);
require_role('admin');

$freeBytes = @disk_free_space(__DIR__);
$totalBytes = @disk_total_space(__DIR__);
if ($freeBytes === false || $totalBytes === false) {
    api_json(['error' => 'Не вдалося отримати інформацію про вільне місце на диску.'], 503);
}

api_json([
    'php_version' => PHP_VERSION,
    'disk_free_bytes' => $freeBytes,
    'disk_total_bytes' => $totalBytes,
]);
