<?php

require_once __DIR__ . '/../src/api_helpers.php';
$method = api_method(['GET', 'POST', 'PUT', 'DELETE']);
$user = require_role('worker', 'admin');
$pdo = api_pdo();

try {
    if ($method === 'GET') {
        $statement = $pdo->prepare(
            'SELECT p.id, p.category_id, c.name AS category_name, p.name, p.barcode,
                    p.unit, p.price, p.min_quantity, COALESCE(sb.quantity, 0) AS quantity
             FROM products AS p
             INNER JOIN categories AS c ON c.id = p.category_id
             LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
             ORDER BY p.name'
        );
        $statement->execute();
        api_json(['items' => $statement->fetchAll()]);
    }

    api_require_csrf();
    $input = api_read_json();

    if ($method === 'POST' || $method === 'PUT') {
        $id = $method === 'PUT' ? api_positive_id($input['id'] ?? null, 'ID товару') : null;
        $categoryId = api_category_id($pdo, $input['category_id'] ?? null);
        $name = api_required_text($input, 'name', 190, 'Назва');
        $barcode = api_required_text($input, 'barcode', 13, 'Штрихкод');
        api_validate_ean13($barcode);
        $unit = api_required_text($input, 'unit', 32, 'Одиниця виміру');
        $price = api_decimal($input, 'price', 2, 'Ціна');
        $minimum = api_decimal($input, 'min_quantity', 3, 'Мінімальний залишок', 9);

        if ($method === 'POST') {
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO products (category_id, name, barcode, unit, price, min_quantity)
                     VALUES (:category_id, :name, :barcode, :unit, :price, :min_quantity)'
                );
                $statement->execute([
                    'category_id' => $categoryId,
                    'name' => $name,
                    'barcode' => $barcode,
                    'unit' => $unit,
                    'price' => $price,
                    'min_quantity' => $minimum,
                ]);
                $productId = (int) $pdo->lastInsertId();
                $balance = $pdo->prepare(
                    'INSERT INTO stock_balances (product_id, quantity) VALUES (:product_id, 0)'
                );
                $balance->execute(['product_id' => $productId]);
                write_audit_log(
                    $pdo,
                    (int) $user['id'],
                    'product.created',
                    'product',
                    $productId,
                    json_encode(['name' => $name, 'barcode' => $barcode], JSON_UNESCAPED_UNICODE)
                );
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            api_json(['item' => api_fetch_product($pdo, $productId)], 201);
        }

        $pdo->beginTransaction();
        try {
            $exists = $pdo->prepare('SELECT id FROM products WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $id]);
            if (!$exists->fetch()) {
                $pdo->rollBack();
                api_json(['error' => 'Товар не знайдено.'], 404);
            }

            $statement = $pdo->prepare(
                'UPDATE products
                 SET category_id = :category_id, name = :name, barcode = :barcode,
                     unit = :unit, price = :price, min_quantity = :min_quantity
                 WHERE id = :id'
            );
            $statement->execute([
                'category_id' => $categoryId,
                'name' => $name,
                'barcode' => $barcode,
                'unit' => $unit,
                'price' => $price,
                'min_quantity' => $minimum,
                'id' => $id,
            ]);
            write_audit_log(
                $pdo,
                (int) $user['id'],
                'product.updated',
                'product',
                $id,
                json_encode(['name' => $name, 'barcode' => $barcode], JSON_UNESCAPED_UNICODE)
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        api_json(['item' => api_fetch_product($pdo, $id)]);
    }

    $id = api_positive_id($input['id'] ?? null, 'ID товару');
    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT name, barcode FROM products WHERE id = :id FOR UPDATE');
        $exists->execute(['id' => $id]);
        $product = $exists->fetch();
        if (!$product) {
            $pdo->rollBack();
            api_json(['error' => 'Товар не знайдено.'], 404);
        }

        $balance = $pdo->prepare('DELETE FROM stock_balances WHERE product_id = :id');
        $balance->execute(['id' => $id]);
        $statement = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $statement->execute(['id' => $id]);
        write_audit_log(
            $pdo,
            (int) $user['id'],
            'product.deleted',
            'product',
            $id,
            json_encode(['name' => $product['name'], 'barcode' => $product['barcode']], JSON_UNESCAPED_UNICODE)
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
