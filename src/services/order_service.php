<?php

require_once __DIR__ . '/document_service.php';

function create_order(PDO $pdo, ?int $userId, array $customer, array $cart): array
{
    if ($cart === []) {
        throw new DomainException('Кошик порожній.');
    }

    return document_transaction($pdo, static function () use ($pdo, $userId, $customer, $cart): array {
        ksort($cart, SORT_NUMERIC);
        $stockItems = [];
        foreach ($cart as $productId => $quantityMilli) {
            $stockItems[] = ['product_id' => (int) $productId];
        }

        $productQuery = $pdo->prepare(
            'SELECT id, price FROM products WHERE id = :id AND is_active = 1 FOR UPDATE'
        );
        $products = [];
        foreach ($stockItems as $stockItem) {
            $productQuery->execute(['id' => $stockItem['product_id']]);
            $product = $productQuery->fetch();
            if (!$product) {
                throw new DomainException('Один із товарів у кошику більше недоступний.');
            }
            $products[$stockItem['product_id']] = $product;
        }

        $balances = document_lock_balances($pdo, $stockItems);
        $orderItems = [];
        foreach ($cart as $productId => $quantityMilli) {
            $productId = (int) $productId;
            $quantityMilli = (int) $quantityMilli;
            if ($quantityMilli < 1 || $balances[$productId] < $quantityMilli) {
                throw new DomainException('Недостатній залишок товару ID ' . $productId . ' для оформлення замовлення.');
            }

            $orderItems[] = [
                'product_id' => $productId,
                'quantity' => quantity_from_milli($quantityMilli),
                'unit_price' => $products[$productId]['price'],
            ];
        }

        $orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $order = $pdo->prepare(
            'INSERT INTO orders (
                order_number, user_id, status, customer_name, customer_email, customer_phone, note
             ) VALUES (
                :order_number, :user_id, \'new\', :customer_name, :customer_email, :customer_phone, :note
             )'
        );
        $order->bindValue(':order_number', $orderNumber, PDO::PARAM_STR);
        $order->bindValue(
            ':user_id',
            $userId,
            $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $order->bindValue(':customer_name', $customer['name'], PDO::PARAM_STR);
        $order->bindValue(':customer_email', $customer['email'], PDO::PARAM_STR);
        $order->bindValue(
            ':customer_phone',
            $customer['phone'],
            $customer['phone'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
        $order->bindValue(
            ':note',
            $customer['note'],
            $customer['note'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
        $order->execute();

        $orderId = (int) $pdo->lastInsertId();
        $line = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
             VALUES (:order_id, :product_id, :quantity, :unit_price)'
        );
        foreach ($orderItems as $item) {
            $line->execute([
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }

        write_audit_log(
            $pdo,
            $userId,
            'order.created',
            'order',
            $orderId,
            json_encode(['order_number' => $orderNumber], JSON_UNESCAPED_UNICODE)
        );
        return ['id' => $orderId, 'order_number' => $orderNumber];
    });
}

function process_order(PDO $pdo, int $orderId, string $action, int $userId): array
{
    return document_transaction($pdo, static function () use ($pdo, $orderId, $action, $userId): array {
        $statement = $pdo->prepare(
            'SELECT id, order_number, status, shipment_document_id
             FROM orders WHERE id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $orderId]);
        $order = $statement->fetch();
        if (!$order) {
            throw new DomainException('Замовлення не знайдено.');
        }

        if ($action === 'accept') {
            if ($order['status'] !== 'new') {
                throw new DomainException('Прийняти можна лише нове замовлення.');
            }
            $update = $pdo->prepare("UPDATE orders SET status = 'accepted' WHERE id = :id");
            $update->execute(['id' => $orderId]);
            write_audit_log(
                $pdo,
                $userId,
                'order.accepted',
                'order',
                $orderId,
                json_encode(['order_number' => $order['order_number']], JSON_UNESCAPED_UNICODE)
            );
            return ['id' => $orderId, 'status' => 'accepted'];
        }

        if ($action === 'cancel') {
            if (!in_array($order['status'], ['new', 'accepted'], true)) {
                throw new DomainException('Скасувати можна лише нове або прийняте замовлення.');
            }
            $update = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = :id");
            $update->execute(['id' => $orderId]);
            write_audit_log(
                $pdo,
                $userId,
                'order.cancelled',
                'order',
                $orderId,
                json_encode(['order_number' => $order['order_number']], JSON_UNESCAPED_UNICODE)
            );
            return ['id' => $orderId, 'status' => 'cancelled'];
        }

        if ($action !== 'ship' || $order['status'] !== 'accepted') {
            throw new DomainException('Відвантажити можна лише прийняте замовлення.');
        }
        if ($order['shipment_document_id'] !== null) {
            throw new DomainException('Для замовлення вже створено видаткову накладну.');
        }

        $itemsQuery = $pdo->prepare(
            'SELECT oi.product_id, oi.quantity, oi.unit_price, p.is_active
             FROM order_items AS oi
             INNER JOIN products AS p ON p.id = oi.product_id
             WHERE oi.order_id = :order_id
             ORDER BY oi.product_id
             FOR UPDATE'
        );
        $itemsQuery->execute(['order_id' => $orderId]);
        $items = $itemsQuery->fetchAll();
        if ($items === []) {
            throw new DomainException('У замовленні немає доступних товарів для відвантаження.');
        }
        foreach ($items as $item) {
            if ((int) $item['is_active'] !== 1) {
                throw new DomainException('У замовленні є неактивний товар, відвантаження неможливе.');
            }
        }

        $documentId = create_document_draft_in_transaction($pdo, $userId, [
            'type' => 'issue',
            'counterparty_id' => null,
            'note' => 'Відвантаження замовлення ' . $order['order_number'],
            'items' => $items,
        ]);
        post_document_in_transaction($pdo, $documentId, $userId);

        $update = $pdo->prepare(
            "UPDATE orders
             SET status = 'shipped', shipment_document_id = :document_id
             WHERE id = :id"
        );
        $update->execute(['document_id' => $documentId, 'id' => $orderId]);
        write_audit_log(
            $pdo,
            $userId,
            'order.shipped',
            'order',
            $orderId,
            json_encode([
                'order_number' => $order['order_number'],
                'shipment_document_id' => $documentId,
            ], JSON_UNESCAPED_UNICODE)
        );

        return [
            'id' => $orderId,
            'status' => 'shipped',
            'shipment_document_id' => $documentId,
        ];
    });
}
