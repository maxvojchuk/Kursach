<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/document_service.php';

$method = api_method(['GET', 'POST', 'PUT']);
$user = require_role('worker', 'admin');
$pdo = api_pdo();

function api_document_data(PDO $pdo, array $input): array
{
    $type = $input['type'] ?? null;
    if (!is_string($type) || !in_array($type, ['receipt', 'issue'], true)) {
        api_json(['error' => 'Оберіть тип накладної: прихід або видаток.'], 422);
    }

    $counterpartyId = null;
    $counterpartyValue = $input['counterparty_id'] ?? null;
    if ($counterpartyValue !== null && $counterpartyValue !== '') {
        $counterpartyId = api_positive_id($counterpartyValue, 'Контрагент');
        $statement = $pdo->prepare('SELECT type FROM counterparties WHERE id = :id');
        $statement->execute(['id' => $counterpartyId]);
        $counterpartyType = $statement->fetchColumn();
        if ($counterpartyType === false) {
            api_json(['error' => 'Контрагента не знайдено.'], 422);
        }
        $allowedTypes = $type === 'receipt' ? ['supplier', 'both'] : ['customer', 'both'];
        if (!in_array($counterpartyType, $allowedTypes, true)) {
            api_json(['error' => 'Тип контрагента не відповідає типу накладної.'], 422);
        }
    }

    $note = api_optional_text($input, 'note', 2000, 'Примітка');
    $rawItems = $input['items'] ?? null;
    if (!is_array($rawItems) || count($rawItems) < 1 || count($rawItems) > 100) {
        api_json(['error' => 'Накладна має містити від 1 до 100 рядків.'], 422);
    }

    $items = [];
    $seenProducts = [];
    $productQuery = $pdo->prepare('SELECT id FROM products WHERE id = :id AND is_active = 1');
    foreach ($rawItems as $rawItem) {
        if (!is_array($rawItem)) {
            api_json(['error' => 'Кожен рядок накладної має містити дані товару.'], 422);
        }

        $productId = api_positive_id($rawItem['product_id'] ?? null, 'Товар');
        if (isset($seenProducts[$productId])) {
            api_json(['error' => 'Один товар не можна додавати в накладну кількома рядками.'], 422);
        }
        $productQuery->execute(['id' => $productId]);
        if (!$productQuery->fetch()) {
            api_json(['error' => 'Активний товар не знайдено.'], 422);
        }

        $quantity = api_decimal($rawItem, 'quantity', 3, 'Кількість', 9);
        if (quantity_to_milli($quantity) < 1) {
            api_json(['error' => 'Кількість товару має бути більшою за нуль.'], 422);
        }
        $price = api_decimal($rawItem, 'unit_price', 2, 'Ціна за одиницю');

        $items[] = [
            'product_id' => $productId,
            'quantity' => $quantity,
            'unit_price' => $price,
        ];
        $seenProducts[$productId] = true;
    }

    return [
        'type' => $type,
        'counterparty_id' => $counterpartyId,
        'note' => $note,
        'items' => $items,
    ];
}

try {
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $id = api_positive_id($_GET['id'], 'ID накладної');
            $statement = $pdo->prepare(
                'SELECT d.id, d.document_number, d.type, d.status, d.counterparty_id,
                        cp.name AS counterparty_name, d.created_by, u.name AS creator_name,
                        d.note, d.created_at, d.posted_at, d.cancelled_at
                 FROM documents AS d
                 LEFT JOIN counterparties AS cp ON cp.id = d.counterparty_id
                 INNER JOIN users AS u ON u.id = d.created_by
                 WHERE d.id = :id'
            );
            $statement->execute(['id' => $id]);
            $document = $statement->fetch();
            if (!$document) {
                api_json(['error' => 'Накладну не знайдено.'], 404);
            }

            $items = $pdo->prepare(
                'SELECT di.product_id, p.name AS product_name, p.barcode, p.unit,
                        di.quantity, di.unit_price
                 FROM document_items AS di
                 INNER JOIN products AS p ON p.id = di.product_id
                 WHERE di.document_id = :document_id
                 ORDER BY di.id'
            );
            $items->execute(['document_id' => $id]);
            api_json(['item' => $document, 'items' => $items->fetchAll()]);
        }

        $statement = $pdo->prepare(
            'SELECT d.id, d.document_number, d.type, d.status, cp.name AS counterparty_name,
                    u.name AS creator_name, d.created_at, d.posted_at, d.cancelled_at
             FROM documents AS d
             LEFT JOIN counterparties AS cp ON cp.id = d.counterparty_id
             INNER JOIN users AS u ON u.id = d.created_by
             ORDER BY d.created_at DESC, d.id DESC'
        );
        $statement->execute();
        api_json(['items' => $statement->fetchAll()]);
    }

    api_require_csrf();
    $input = api_read_json();
    $data = api_document_data($pdo, $input);

    if ($method === 'POST') {
        $id = create_document_draft($pdo, (int) $user['id'], $data);
        api_json(['id' => $id, 'status' => 'draft'], 201);
    }

    $id = api_positive_id($input['id'] ?? null, 'ID накладної');
    update_document_draft($pdo, $id, $data, (int) $user['id']);
    api_json(['id' => $id, 'status' => 'draft']);
} catch (DomainException $exception) {
    api_json(['error' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    api_database_error($exception);
}
