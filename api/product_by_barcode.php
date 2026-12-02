<?php

require_once __DIR__ . '/../src/api_helpers.php';

api_method(['GET']);
require_role('worker', 'admin');
$barcode = $_GET['barcode'] ?? null;
if (!is_string($barcode)) {
    api_json(['error' => 'Вкажіть штрихкод EAN-13.'], 422);
}
api_validate_ean13($barcode);

$pdo = api_pdo();
$statement = $pdo->prepare(
    'SELECT p.id, p.name, p.barcode, p.unit, p.price, p.is_active,
            c.name AS category_name, COALESCE(sb.quantity, 0) AS quantity
     FROM products AS p
     INNER JOIN categories AS c ON c.id = p.category_id
     LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
     WHERE p.barcode = :barcode
     LIMIT 1'
);

try {
    $statement->execute(['barcode' => $barcode]);
    $product = $statement->fetch();
    if (!$product) {
        api_json(['error' => 'Товар із таким штрихкодом не знайдено.'], 404);
    }

    api_json(['item' => $product]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
