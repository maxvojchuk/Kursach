<?php

require_once __DIR__ . '/../src/api_helpers.php';

api_method(['GET']);
require_role('worker', 'admin');
$report = $_GET['report'] ?? null;
if (!is_string($report) || !in_array($report, ['stock', 'movements', 'top_products', 'low_stock'], true)) {
    api_json(['error' => 'Оберіть коректний тип CSV-звіту.'], 422);
}

$pdo = api_pdo();
try {
    if ($report === 'stock') {
        $statement = $pdo->prepare(
            'SELECT p.name, p.barcode, c.name AS category_name, p.unit,
                    COALESCE(sb.quantity, 0.000) AS quantity, p.min_quantity, p.price
             FROM products AS p
             INNER JOIN categories AS c ON c.id = p.category_id
             LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
             ORDER BY c.name, p.name'
        );
        $headers = ['Товар', 'Штрихкод', 'Група', 'Одиниця', 'Залишок', 'Мінімальний залишок', 'Ціна'];
        $filename = 'warehouse_stock_' . date('Y-m-d') . '.csv';
    } elseif ($report === 'movements') {
        $statement = $pdo->prepare(
            'SELECT sm.created_at, d.document_number, sm.type, p.name, p.barcode,
                    sm.quantity, sm.unit_price, u.name AS worker_name
             FROM stock_movements AS sm
             INNER JOIN documents AS d ON d.id = sm.document_id
             INNER JOIN products AS p ON p.id = sm.product_id
             INNER JOIN users AS u ON u.id = sm.created_by
             WHERE d.status = \'posted\'
               AND sm.created_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 29 DAY)
               AND sm.created_at < DATE_ADD(CURRENT_DATE(), INTERVAL 1 DAY)
             ORDER BY sm.created_at, sm.id'
        );
        $headers = ['Дата і час', 'Номер накладної', 'Тип руху', 'Товар', 'Штрихкод', 'Кількість', 'Ціна за одиницю', 'Працівник'];
        $filename = 'warehouse_movements_30_days_' . date('Y-m-d') . '.csv';
    } elseif ($report === 'top_products') {
        $statement = $pdo->prepare(
            'SELECT p.name, p.unit, SUM(sm.quantity) AS quantity
             FROM stock_movements AS sm
             INNER JOIN documents AS d ON d.id = sm.document_id
             INNER JOIN products AS p ON p.id = sm.product_id
             WHERE d.status = \'posted\'
               AND sm.type = \'issue\'
               AND sm.created_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 29 DAY)
               AND sm.created_at < DATE_ADD(CURRENT_DATE(), INTERVAL 1 DAY)
             GROUP BY p.id, p.name, p.unit
             ORDER BY quantity DESC, p.name
             LIMIT 10'
        );
        $headers = ['Товар', 'Одиниця', 'Обсяг видатку за 30 днів'];
        $filename = 'warehouse_top_products_30_days_' . date('Y-m-d') . '.csv';
    } else {
        $statement = $pdo->prepare(
            'SELECT p.name, p.barcode, p.unit,
                    COALESCE(sb.quantity, 0.000) AS quantity, p.min_quantity
             FROM products AS p
             LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
             WHERE p.is_active = 1
               AND COALESCE(sb.quantity, 0.000) <= p.min_quantity
             ORDER BY quantity, p.name'
        );
        $headers = ['Товар', 'Штрихкод', 'Одиниця', 'Залишок', 'Мінімальний залишок'];
        $filename = 'warehouse_low_stock_' . date('Y-m-d') . '.csv';
    }

    $statement->execute();
} catch (PDOException $exception) {
    api_database_error($exception);
}

$output = fopen('php://output', 'wb');
if ($output === false) {
    throw new RuntimeException('Не вдалося створити CSV-вивід.');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, $headers, ';', '"', '');

while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
    foreach ($row as &$value) {
        if (
            is_string($value)
            && preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1
        ) {
            $value = "'" . $value;
        }
    }
    unset($value);
    fputcsv($output, $row, ';', '"', '');
}
fclose($output);
