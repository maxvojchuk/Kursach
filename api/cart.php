<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/quantity.php';
require_once __DIR__ . '/../src/services/cart_service.php';

$method = api_method(['GET', 'POST', 'PUT', 'DELETE']);
$cart = session_cart_items();
if ($method === 'GET') {
    $pdo = api_pdo();
    $statement = $pdo->prepare(
        'SELECT p.id, p.name, p.barcode, p.unit, p.price, p.is_active,
                COALESCE(sb.quantity, 0) AS available_quantity
         FROM products AS p
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE p.id = :id'
    );
    $items = [];

    try {
        foreach ($cart as $productId => $quantityMilli) {
            $statement->execute(['id' => $productId]);
            $product = $statement->fetch();
            if (!$product) {
                $items[] = [
                    'product_id' => $productId,
                    'name' => 'Товар видалено',
                    'unit' => '',
                    'price' => '0.00',
                    'quantity' => quantity_from_milli($quantityMilli),
                    'available_quantity' => '0.000',
                    'available' => false,
                ];
                continue;
            }

            $items[] = [
                'product_id' => (int) $product['id'],
                'name' => $product['name'],
                'barcode' => $product['barcode'],
                'unit' => $product['unit'],
                'price' => $product['price'],
                'quantity' => quantity_from_milli($quantityMilli),
                'available_quantity' => $product['available_quantity'],
                'available' => (int) $product['is_active'] === 1
                    && quantity_to_milli((string) $product['available_quantity']) >= $quantityMilli,
            ];
        }

        api_json(['items' => $items]);
    } catch (PDOException $exception) {
        api_database_error($exception);
    }
}

api_require_csrf();
$input = api_read_json();

if ($method === 'DELETE') {
    if (($input['clear'] ?? false) === true) {
        $_SESSION['cart'] = [];
        api_json(['success' => true, 'items' => []]);
    }

    $productId = api_positive_id($input['product_id'] ?? null, 'ID товару');
    unset($cart[$productId]);
    $_SESSION['cart'] = $cart;
    api_json(['success' => true]);
}

$productId = api_positive_id($input['product_id'] ?? null, 'ID товару');
$quantity = api_decimal($input, 'quantity', 3, 'Кількість', 9);
$quantityMilli = quantity_to_milli($quantity);
if ($quantityMilli < 1) {
    api_json(['error' => 'Кількість має бути більшою за нуль.'], 422);
}

$newQuantityMilli = $method === 'POST'
    ? (($cart[$productId] ?? 0) + $quantityMilli)
    : $quantityMilli;
if ($newQuantityMilli > 999999999999) {
    api_json(['error' => 'Кількість перевищує допустиму межу.'], 422);
}
if (!isset($cart[$productId]) && count($cart) >= 100) {
    api_json(['error' => 'У кошику не може бути більше 100 різних товарів.'], 422);
}

$pdo = api_pdo();
$statement = $pdo->prepare(
    'SELECT p.id, p.is_active, COALESCE(sb.quantity, 0) AS available_quantity
     FROM products AS p
     LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
     WHERE p.id = :id'
);

try {
    $statement->execute(['id' => $productId]);
    $product = $statement->fetch();
    if (!$product || (int) $product['is_active'] !== 1) {
        api_json(['error' => 'Товар не знайдено або він недоступний.'], 404);
    }

    $availableMilli = quantity_to_milli((string) $product['available_quantity']);
    if ($newQuantityMilli > $availableMilli) {
        api_json(['error' => 'У кошику кількість перевищує поточний залишок товару.'], 409);
    }

    $cart[$productId] = $newQuantityMilli;
    $_SESSION['cart'] = $cart;
    api_json(['success' => true, 'quantity' => quantity_from_milli($newQuantityMilli)]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
