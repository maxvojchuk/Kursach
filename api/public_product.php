<?php

require_once __DIR__ . '/../src/api_helpers.php';
api_method(['GET']);

$id = api_positive_id($_GET['id'] ?? null, 'ID товару');
$pdo = api_pdo();

try {
    $statement = $pdo->prepare(
        'SELECT p.id, p.category_id, c.name AS category_name, p.name, p.barcode,
                p.unit, p.price, COALESCE(sb.quantity, 0) AS quantity
         FROM products AS p
         INNER JOIN categories AS c ON c.id = p.category_id
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE p.id = :id AND p.is_active = 1'
    );
    $statement->execute(['id' => $id]);
    $product = $statement->fetch();
    if (!$product) {
        api_json(['error' => 'Товар не знайдено.'], 404);
    }

    api_json(['item' => $product]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
