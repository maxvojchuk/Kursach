<?php

require_once __DIR__ . '/../src/api_helpers.php';

api_method(['GET']);
require_role('worker', 'admin');
$pdo = api_pdo();

try {
    $todayQuery = $pdo->prepare('SELECT CURRENT_DATE()');
    $todayQuery->execute();
    $todayValue = $todayQuery->fetchColumn();
    if (!is_string($todayValue) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $todayValue) !== 1) {
        throw new RuntimeException('Не вдалося визначити поточну дату бази даних.');
    }
    $today = new DateTimeImmutable($todayValue);
    $startDate = $today->modify('-29 days');
    $endDate = $today->modify('+1 day');
    $startAt = $startDate->format('Y-m-d') . ' 00:00:00';
    $endAt = $endDate->format('Y-m-d') . ' 00:00:00';

    $stockQuery = $pdo->prepare(
        'SELECT c.id, c.name, COALESCE(SUM(sb.quantity), 0.000) AS quantity
         FROM categories AS c
         LEFT JOIN products AS p ON p.category_id = c.id
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         GROUP BY c.id, c.name
         ORDER BY c.name'
    );
    $stockQuery->execute();

    $movementQuery = $pdo->prepare(
        'SELECT DATE(sm.created_at) AS movement_date,
                SUM(CASE WHEN sm.type = \'receipt\' THEN sm.quantity ELSE 0 END) AS receipt_quantity,
                SUM(CASE WHEN sm.type = \'issue\' THEN sm.quantity ELSE 0 END) AS issue_quantity
         FROM stock_movements AS sm
         INNER JOIN documents AS d ON d.id = sm.document_id
         WHERE d.status = \'posted\'
           AND sm.created_at >= :start_at
           AND sm.created_at < :end_at
         GROUP BY DATE(sm.created_at)
         ORDER BY movement_date'
    );
    $movementQuery->execute(['start_at' => $startAt, 'end_at' => $endAt]);
    $movementByDate = [];
    for ($offset = 0; $offset < 30; $offset++) {
        $date = $startDate->modify('+' . $offset . ' days')->format('Y-m-d');
        $movementByDate[$date] = [
            'date' => $date,
            'receipt' => '0.000',
            'issue' => '0.000',
        ];
    }
    foreach ($movementQuery->fetchAll() as $movement) {
        $date = $movement['movement_date'];
        if (isset($movementByDate[$date])) {
            $movementByDate[$date] = [
                'date' => $date,
                'receipt' => $movement['receipt_quantity'],
                'issue' => $movement['issue_quantity'],
            ];
        }
    }

    $topProductsQuery = $pdo->prepare(
        'SELECT p.id, p.name, p.unit, SUM(sm.quantity) AS quantity
         FROM stock_movements AS sm
         INNER JOIN documents AS d ON d.id = sm.document_id
         INNER JOIN products AS p ON p.id = sm.product_id
         WHERE d.status = \'posted\'
           AND sm.type = \'issue\'
           AND sm.created_at >= :start_at
           AND sm.created_at < :end_at
         GROUP BY p.id, p.name, p.unit
         ORDER BY quantity DESC, p.name
         LIMIT 10'
    );
    $topProductsQuery->execute(['start_at' => $startAt, 'end_at' => $endAt]);

    $lowStockQuery = $pdo->prepare(
        'SELECT p.id, p.name, p.barcode, p.unit,
                COALESCE(sb.quantity, 0.000) AS quantity,
                p.min_quantity AS min_stock
         FROM products AS p
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE p.is_active = 1
           AND COALESCE(sb.quantity, 0.000) <= p.min_quantity
         ORDER BY quantity, p.name'
    );
    $lowStockQuery->execute();

    api_json([
        'stock_by_category' => $stockQuery->fetchAll(),
        'movements' => array_values($movementByDate),
        'top_products' => $topProductsQuery->fetchAll(),
        'low_stock' => $lowStockQuery->fetchAll(),
        'period' => [
            'from' => $startDate->format('Y-m-d'),
            'to' => $today->format('Y-m-d'),
        ],
    ]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
