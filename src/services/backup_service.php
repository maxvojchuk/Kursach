<?php

function backup_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function backup_write_all($handle, string $contents): void
{
    $length = strlen($contents);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($handle, substr($contents, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Не вдалося записати файл резервної копії.');
        }
        $offset += $written;
    }
}

function list_database_backups(string $directory): array
{
    if (!is_dir($directory)) {
        return [];
    }
    if (is_link($directory)) {
        throw new RuntimeException('Папка резервних копій не може бути символьним посиланням.');
    }

    $paths = glob($directory . DIRECTORY_SEPARATOR . 'warehouse_backup_*.sql');
    if ($paths === false) {
        throw new RuntimeException('Не вдалося прочитати список резервних копій.');
    }

    $backups = [];
    foreach ($paths as $path) {
        $filename = basename($path);
        if (
            !preg_match('/\Awarehouse_backup_\d{8}_\d{6}_[a-f0-9]{8}\.sql\z/', $filename)
            || is_link($path)
            || !is_file($path)
        ) {
            continue;
        }

        $modifiedAt = filemtime($path);
        $size = filesize($path);
        if ($modifiedAt === false || $size === false) {
            throw new RuntimeException('Не вдалося прочитати метадані резервної копії.');
        }

        $backups[] = [
            'filename' => $filename,
            'created_at' => date('Y-m-d H:i:s', $modifiedAt),
            'size_bytes' => $size,
        ];
    }

    usort($backups, static function (array $left, array $right): int {
        return strcmp($right['filename'], $left['filename']);
    });

    return $backups;
}

function create_database_backup(PDO $pdo, string $directory): string
{
    if ($pdo->inTransaction()) {
        throw new LogicException('Резервну копію не можна створити всередині іншої транзакції.');
    }
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Не вдалося створити закриту папку резервних копій.');
    }
    if (is_link($directory)) {
        throw new RuntimeException('Папка резервних копій не може бути символьним посиланням.');
    }

    $filename = 'warehouse_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.sql';
    $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
    $temporaryPath = $finalPath . '.tmp';
    $handle = fopen($temporaryPath, 'xb');
    if ($handle === false) {
        throw new RuntimeException('Не вдалося створити тимчасовий файл резервної копії.');
    }

    try {
        $pdo->beginTransaction();

        $databaseQuery = $pdo->prepare('SELECT DATABASE()');
        $databaseQuery->execute();
        $databaseName = $databaseQuery->fetchColumn();
        if (!is_string($databaseName) || $databaseName === '') {
            throw new RuntimeException('Не вдалося визначити назву бази даних.');
        }

        backup_write_all($handle, "-- Резервна копія створена " . date('Y-m-d H:i:s') . "\n");
        backup_write_all($handle, "SET NAMES utf8mb4;\n");
        backup_write_all($handle, 'CREATE DATABASE IF NOT EXISTS ' . backup_quote_identifier($databaseName) . ";\n");
        backup_write_all($handle, 'USE ' . backup_quote_identifier($databaseName) . ";\n");
        backup_write_all($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        $tablesQuery = $pdo->prepare(
            'SELECT TABLE_NAME
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\'
             ORDER BY TABLE_NAME'
        );
        $tablesQuery->execute();
        $tables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
        if ($tables === []) {
            throw new RuntimeException('У базі даних немає таблиць для копіювання.');
        }

        foreach ($tables as $tableName) {
            $tableName = (string) $tableName;
            $quotedTable = backup_quote_identifier($tableName);
            $createQuery = $pdo->query('SHOW CREATE TABLE ' . $quotedTable);
            $createRow = $createQuery->fetch(PDO::FETCH_NUM);
            if (!isset($createRow[1]) || !is_string($createRow[1])) {
                throw new RuntimeException('Не вдалося отримати структуру таблиці ' . $tableName . '.');
            }

            backup_write_all($handle, 'DROP TABLE IF EXISTS ' . $quotedTable . ";\n");
            backup_write_all($handle, $createRow[1] . ";\n");

            $columnsQuery = $pdo->prepare(
                'SELECT COLUMN_NAME
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name
                 ORDER BY ORDINAL_POSITION'
            );
            $columnsQuery->execute(['table_name' => $tableName]);
            $columns = $columnsQuery->fetchAll(PDO::FETCH_COLUMN);
            if ($columns === []) {
                throw new RuntimeException('Не вдалося отримати колонки таблиці ' . $tableName . '.');
            }

            $columnList = implode(
                ', ',
                array_map(
                    static fn(string $column): string => backup_quote_identifier($column),
                    $columns
                )
            );
            $rowsQuery = $pdo->prepare('SELECT * FROM ' . $quotedTable);
            $rowsQuery->execute();
            while (($row = $rowsQuery->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                        continue;
                    }

                    $quotedValue = $pdo->quote((string) $value, PDO::PARAM_STR);
                    if ($quotedValue === false) {
                        throw new RuntimeException('Не вдалося екранувати дані таблиці ' . $tableName . '.');
                    }
                    $values[] = $quotedValue;
                }

                backup_write_all(
                    $handle,
                    'INSERT INTO ' . $quotedTable . ' (' . $columnList . ') VALUES ('
                    . implode(', ', $values) . ");\n"
                );
            }
            backup_write_all($handle, "\n");
        }

        backup_write_all($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        if (!fflush($handle)) {
            throw new RuntimeException('Не вдалося завершити запис резервної копії.');
        }
        fclose($handle);
        $handle = null;
        if (!rename($temporaryPath, $finalPath)) {
            throw new RuntimeException('Не вдалося зберегти файл резервної копії.');
        }
        $pdo->commit();
        return $filename;
    } catch (Throwable $exception) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ([$temporaryPath, $finalPath] as $path) {
            if (is_file($path) && !unlink($path)) {
                error_log('Не вдалося видалити неповний файл резервної копії: ' . $path);
            }
        }
        throw $exception;
    }
}
