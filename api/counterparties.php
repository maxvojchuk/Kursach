<?php

require_once __DIR__ . '/../src/api_helpers.php';
$method = api_method(['GET', 'POST', 'PUT', 'DELETE']);
$user = require_role('worker', 'admin');
$pdo = api_pdo();

try {
    if ($method === 'GET') {
        $statement = $pdo->prepare(
            'SELECT id, type, name, tax_number, email, phone, address
             FROM counterparties ORDER BY name'
        );
        $statement->execute();
        api_json(['items' => $statement->fetchAll()]);
    }

    api_require_csrf();
    $input = api_read_json();

    if ($method === 'POST' || $method === 'PUT') {
        $id = $method === 'PUT' ? api_positive_id($input['id'] ?? null, 'ID контрагента') : null;
        $type = $input['type'] ?? null;
        if (!is_string($type) || !in_array($type, ['supplier', 'customer', 'both'], true)) {
            api_json(['error' => 'Оберіть тип контрагента зі списку.'], 422);
        }

        $name = api_required_text($input, 'name', 190, 'Назва');
        $taxNumber = api_optional_text($input, 'tax_number', 32, 'Податковий номер');
        $email = api_optional_text($input, 'email', 190, 'Електронна пошта');
        $phone = api_optional_text($input, 'phone', 32, 'Телефон');
        $address = api_optional_text($input, 'address', 255, 'Адреса');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            api_json(['error' => 'Вкажіть коректну електронну адресу контрагента.'], 422);
        }

        $values = [
            'type' => $type,
            'name' => $name,
            'tax_number' => $taxNumber,
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
        ];

        if ($method === 'POST') {
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO counterparties (type, name, tax_number, email, phone, address)
                     VALUES (:type, :name, :tax_number, :email, :phone, :address)'
                );
                api_execute($statement, $values);
                $values['id'] = (int) $pdo->lastInsertId();
                write_audit_log(
                    $pdo,
                    (int) $user['id'],
                    'counterparty.created',
                    'counterparty',
                    $values['id'],
                    json_encode(['name' => $name, 'type' => $type], JSON_UNESCAPED_UNICODE)
                );
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            api_json(['item' => $values], 201);
        }

        $values['id'] = $id;
        $pdo->beginTransaction();
        try {
            $exists = $pdo->prepare('SELECT id FROM counterparties WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $id]);
            if (!$exists->fetch()) {
                $pdo->rollBack();
                api_json(['error' => 'Контрагента не знайдено.'], 404);
            }

            $statement = $pdo->prepare(
                'UPDATE counterparties
                 SET type = :type, name = :name, tax_number = :tax_number, email = :email,
                     phone = :phone, address = :address
                 WHERE id = :id'
            );
            api_execute($statement, $values);
            write_audit_log(
                $pdo,
                (int) $user['id'],
                'counterparty.updated',
                'counterparty',
                $id,
                json_encode(['name' => $name, 'type' => $type], JSON_UNESCAPED_UNICODE)
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        api_json(['item' => $values]);
    }

    $id = api_positive_id($input['id'] ?? null, 'ID контрагента');
    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT name FROM counterparties WHERE id = :id FOR UPDATE');
        $exists->execute(['id' => $id]);
        $counterparty = $exists->fetch();
        if (!$counterparty) {
            $pdo->rollBack();
            api_json(['error' => 'Контрагента не знайдено.'], 404);
        }

        $statement = $pdo->prepare('DELETE FROM counterparties WHERE id = :id');
        $statement->execute(['id' => $id]);
        write_audit_log(
            $pdo,
            (int) $user['id'],
            'counterparty.deleted',
            'counterparty',
            $id,
            json_encode(['name' => $counterparty['name']], JSON_UNESCAPED_UNICODE)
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
