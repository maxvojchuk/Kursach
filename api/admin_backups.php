<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/backup_service.php';

$method = api_method(['GET', 'POST']);
$admin = require_role('admin');
$backupDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';

if ($method === 'GET') {
    try {
        api_json(['items' => list_database_backups($backupDirectory)]);
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        api_json(['error' => 'Не вдалося прочитати список резервних копій.'], 500);
    }
}

api_require_csrf();
$pdo = api_pdo();
$filename = null;
try {
    $filename = create_database_backup($pdo, $backupDirectory);
    $items = list_database_backups($backupDirectory);
    $pdo->beginTransaction();
    write_audit_log(
        $pdo,
        (int) $admin['id'],
        'backup.created',
        'database_backup',
        null,
        json_encode(['filename' => $filename], JSON_UNESCAPED_UNICODE)
    );
    $pdo->commit();
    api_json(['filename' => $filename, 'items' => $items], 201);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($filename !== null) {
        $path = $backupDirectory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($path) && !unlink($path)) {
            error_log('Не вдалося видалити незареєстровану резервну копію: ' . $path);
        }
    }
    if ($exception instanceof PDOException) {
        api_database_error($exception);
    }
    error_log($exception->getMessage());
    api_json(['error' => 'Не вдалося створити резервну копію. Перевірте права доступу до папки та БД.'], 500);
}
