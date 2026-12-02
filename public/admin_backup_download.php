<?php

require_once __DIR__ . '/../src/auth.php';
require_role('admin');

$filename = $_GET['filename'] ?? null;
if (
    !is_string($filename)
    || preg_match('/\Awarehouse_backup_\d{8}_\d{6}_[a-f0-9]{8}\.sql\z/', $filename) !== 1
) {
    http_response_code(404);
    exit('Резервну копію не знайдено.');
}

$backupDirectory = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups');
if ($backupDirectory === false || is_link($backupDirectory)) {
    http_response_code(404);
    exit('Резервну копію не знайдено.');
}

$path = realpath($backupDirectory . DIRECTORY_SEPARATOR . $filename);
if (
    $path === false
    || strtolower(dirname($path)) !== strtolower($backupDirectory)
    || is_link($backupDirectory . DIRECTORY_SEPARATOR . $filename)
    || !is_file($path)
) {
    http_response_code(404);
    exit('Резервну копію не знайдено.');
}

$handle = fopen($path, 'rb');
if ($handle === false) {
    http_response_code(500);
    exit('Не вдалося відкрити резервну копію.');
}

$fileSize = filesize($path);
if ($fileSize === false) {
    fclose($handle);
    http_response_code(500);
    exit('Не вдалося прочитати розмір резервної копії.');
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $fileSize);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
fpassthru($handle);
fclose($handle);
