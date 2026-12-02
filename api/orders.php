<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/order_service.php';
require_once __DIR__ . '/../src/services/cart_service.php';
require_once __DIR__ . '/../src/services/quantity.php';

$method = api_method(['GET', 'POST']);
$user = current_user();

if ($method === 'POST') {
    if ($user !== null && !in_array($user['role'], ['customer', 'guest'], true)) {
        api_json(['error' => 'Оформити замовлення можуть замовник або гість.'], 403);
    }

    api_require_csrf();
    $input = api_read_json();
    $phone = api_optional_text($input, 'customer_phone', 32, 'Телефон');
    $note = api_optional_text($input, 'note', 2000, 'Примітка');

    if ($user !== null && $user['role'] === 'customer') {
        $customer = [
            'name' => $user['name'],
            'email' => $user['email'],
            'phone' => $phone,
            'note' => $note,
        ];
        $userId = (int) $user['id'];
    } else {
        $name = api_required_text($input, 'customer_name', 120, 'Ім’я');
        $email = api_required_text($input, 'customer_email', 190, 'Електронна пошта');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            api_json(['error' => 'Вкажіть коректну електронну адресу.'], 422);
        }
        $customer = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'note' => $note,
        ];
        $userId = null;
    }

    $cart = session_cart_items();
    if ($cart === []) {
        api_json(['error' => 'Кошик порожній.'], 422);
    }

    $pdo = api_pdo();
    try {
        $order = create_order($pdo, $userId, $customer, $cart);
        $_SESSION['cart'] = [];
        if ($userId === null) {
            $guestOrderIds = $_SESSION['guest_order_ids'] ?? [];
            if (!is_array($guestOrderIds)) {
                $guestOrderIds = [];
            }
            $guestOrderIds[] = $order['id'];
            $_SESSION['guest_order_ids'] = array_slice(array_values(array_unique($guestOrderIds)), -100);
        }

        api_json([
            'id' => $order['id'],
            'order_number' => $order['order_number'],
            'status' => 'new',
        ], 201);
    } catch (DomainException $exception) {
        api_json(['error' => $exception->getMessage()], 409);
    } catch (PDOException $exception) {
        api_database_error($exception);
    }
}

$isStaff = $user !== null && in_array($user['role'], ['worker', 'admin'], true);
$isCustomer = $user !== null && $user['role'] === 'customer';
$isGuest = $user === null || ($user !== null && $user['role'] === 'guest');
if (!$isStaff && !$isCustomer && !$isGuest) {
    api_json(['error' => 'Немає доступу до історії замовлень.'], 403);
}

$guestOrderIds = [];
if ($isGuest && isset($_SESSION['guest_order_ids']) && is_array($_SESSION['guest_order_ids'])) {
    foreach ($_SESSION['guest_order_ids'] as $guestOrderId) {
        $validId = filter_var($guestOrderId, FILTER_VALIDATE_INT);
        if ($validId !== false && $validId > 0) {
            $guestOrderIds[] = $validId;
        }
    }
    $guestOrderIds = array_values(array_unique($guestOrderIds));
}

$orderId = null;
if (isset($_GET['id'])) {
    $orderId = api_positive_id($_GET['id'], 'ID замовлення');
    if ($isGuest && !in_array($orderId, $guestOrderIds, true)) {
        api_json(['error' => 'Замовлення не знайдено.'], 404);
    }
}
if ($isGuest && $guestOrderIds === []) {
    api_json($orderId === null ? ['items' => []] : ['error' => 'Замовлення не знайдено.'], $orderId === null ? 200 : 404);
}

$conditions = [];
$parameters = [];
if ($isCustomer) {
    $conditions[] = 'o.user_id = :user_id';
    $parameters['user_id'] = (int) $user['id'];
} elseif ($isGuest) {
    $placeholders = [];
    foreach ($guestOrderIds as $index => $guestOrderId) {
        $key = 'guest_order_' . $index;
        $placeholders[] = ':' . $key;
        $parameters[$key] = $guestOrderId;
    }
    $conditions[] = 'o.id IN (' . implode(', ', $placeholders) . ') AND o.user_id IS NULL';
}
if ($orderId !== null) {
    $conditions[] = 'o.id = :order_id';
    $parameters['order_id'] = $orderId;
}

$where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
$pdo = api_pdo();

try {
    $statement = $pdo->prepare(
        'SELECT o.id, o.order_number, o.user_id, o.status, o.customer_name,
                o.customer_email, o.customer_phone, o.note, o.shipment_document_id,
                o.created_at, o.updated_at,
                COALESCE(summary.item_count, 0) AS item_count,
                COALESCE(summary.total, 0.00) AS total
         FROM orders AS o
         LEFT JOIN (
             SELECT order_id, COUNT(*) AS item_count, SUM(quantity * unit_price) AS total
             FROM order_items GROUP BY order_id
         ) AS summary ON summary.order_id = o.id' . $where . '
         ORDER BY o.created_at DESC, o.id DESC'
    );
    api_execute($statement, $parameters);
    $orders = $statement->fetchAll();

    if ($orderId === null) {
        api_json(['items' => $orders]);
    }
    if ($orders === []) {
        api_json(['error' => 'Замовлення не знайдено.'], 404);
    }

    $items = $pdo->prepare(
        'SELECT oi.product_id, p.name AS product_name, p.barcode, p.unit,
                oi.quantity, oi.unit_price
         FROM order_items AS oi
         INNER JOIN products AS p ON p.id = oi.product_id
         WHERE oi.order_id = :order_id
         ORDER BY oi.id'
    );
    $items->execute(['order_id' => $orderId]);
    api_json(['item' => $orders[0], 'items' => $items->fetchAll()]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
