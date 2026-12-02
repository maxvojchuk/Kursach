<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/order_service.php';

api_method(['POST']);
$user = require_role('worker', 'admin');
api_require_csrf();
$input = api_read_json();
$orderId = api_positive_id($input['order_id'] ?? null, 'ID замовлення');
$action = $input['action'] ?? null;
if (!is_string($action) || !in_array($action, ['accept', 'ship', 'cancel'], true)) {
    api_json(['error' => 'Невідома операція із замовленням.'], 422);
}

$pdo = api_pdo();
try {
    api_json(process_order($pdo, $orderId, $action, (int) $user['id']));
} catch (DomainException $exception) {
    api_json(['error' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    api_database_error($exception);
}
