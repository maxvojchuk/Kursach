<?php

require_once __DIR__ . '/../src/api_helpers.php';
$method = api_method(['GET', 'POST', 'PUT', 'DELETE']);
$user = require_role('worker', 'admin');
$pdo = api_pdo();

try {
    if ($method === 'GET') {
        $statement = $pdo->prepare('SELECT id, name, description FROM categories ORDER BY name');
        $statement->execute();
        $items = $statement->fetchAll();
        api_json(['items' => $items]);
    }

    api_require_csrf();
    $input = api_read_json();

    if ($method === 'POST') {
        $name = api_required_text($input, 'name', 120, 'Назва групи');
        $description = api_optional_text($input, 'description', 255, 'Опис');
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                'INSERT INTO categories (name, description) VALUES (:name, :description)'
            );
            api_execute($statement, ['name' => $name, 'description' => $description]);
            $id = (int) $pdo->lastInsertId();
            write_audit_log(
                $pdo,
                (int) $user['id'],
                'category.created',
                'category',
                $id,
                json_encode(['name' => $name], JSON_UNESCAPED_UNICODE)
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        api_json([
            'item' => [
                'id' => $id,
                'name' => $name,
                'description' => $description,
            ],
        ], 201);
    }

    $id = api_positive_id($input['id'] ?? null, 'ID групи');
    if ($method === 'PUT') {
        $name = api_required_text($input, 'name', 120, 'Назва групи');
        $description = api_optional_text($input, 'description', 255, 'Опис');
        $pdo->beginTransaction();
        try {
            $exists = $pdo->prepare('SELECT id FROM categories WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $id]);
            if (!$exists->fetch()) {
                $pdo->rollBack();
                api_json(['error' => 'Групу не знайдено.'], 404);
            }

            $statement = $pdo->prepare(
                'UPDATE categories SET name = :name, description = :description WHERE id = :id'
            );
            api_execute($statement, ['name' => $name, 'description' => $description, 'id' => $id]);
            write_audit_log(
                $pdo,
                (int) $user['id'],
                'category.updated',
                'category',
                $id,
                json_encode(['name' => $name], JSON_UNESCAPED_UNICODE)
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        api_json(['item' => ['id' => $id, 'name' => $name, 'description' => $description]]);
    }

    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT name FROM categories WHERE id = :id FOR UPDATE');
        $exists->execute(['id' => $id]);
        $category = $exists->fetch();
        if (!$category) {
            $pdo->rollBack();
            api_json(['error' => 'Групу не знайдено.'], 404);
        }

        $statement = $pdo->prepare('DELETE FROM categories WHERE id = :id');
        $statement->execute(['id' => $id]);
        write_audit_log(
            $pdo,
            (int) $user['id'],
            'category.deleted',
            'category',
            $id,
            json_encode(['name' => $category['name']], JSON_UNESCAPED_UNICODE)
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    api_json(['success' => true]);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_database_error($exception);
}
