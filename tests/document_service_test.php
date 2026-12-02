<?php

require_once __DIR__ . '/../src/services/document_service.php';

$pdo = require __DIR__ . '/../src/db.php';
$createdDocumentIds = [];
$workerQuery = $pdo->prepare(
    "SELECT users.id FROM users
     INNER JOIN roles ON roles.id = users.role_id
     WHERE roles.name = 'worker' AND users.is_active = 1
     ORDER BY users.id LIMIT 1"
);
$workerQuery->execute();
$workerId = $workerQuery->fetchColumn();
if ($workerId === false) {
    throw new RuntimeException('Для тесту потрібен активний демокористувач із роллю worker.');
}

$productQuery = $pdo->prepare(
    'SELECT p.id, COALESCE(sb.quantity, 0) AS quantity
     FROM products AS p
     LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
     WHERE p.is_active = 1
     ORDER BY COALESCE(sb.quantity, 0), p.id
     LIMIT 1'
);
$productQuery->execute();
$product = $productQuery->fetch();
if (!$product) {
    throw new RuntimeException('Для тесту потрібен хоча б один активний товар.');
}

$productId = (int) $product['id'];
$initialMilli = quantity_to_milli((string) $product['quantity']);
if ($initialMilli > 999999998999) {
    throw new RuntimeException('Для тесту потрібен товар із запасом щонайменше 1 одиниця до максимальної місткості.');
}

function document_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $receiptId = create_document_draft($pdo, (int) $workerId, [
        'type' => 'receipt',
        'counterparty_id' => null,
        'note' => 'Автоматичний тест проведення',
        'items' => [[
            'product_id' => $productId,
            'quantity' => '1.000',
            'unit_price' => '0.01',
        ]],
    ]);
    $createdDocumentIds[] = $receiptId;
    post_document($pdo, $receiptId, (int) $workerId);

    $balanceQuery = $pdo->prepare('SELECT quantity FROM stock_balances WHERE product_id = :id');
    $balanceQuery->execute(['id' => $productId]);
    $afterPostingMilli = quantity_to_milli((string) $balanceQuery->fetchColumn());
    document_test_assert(
        $afterPostingMilli === $initialMilli + 1000,
        'Проведення приходу не збільшило залишок на потрібну кількість.'
    );

    cancel_document($pdo, $receiptId, (int) $workerId);
    $balanceQuery->execute(['id' => $productId]);
    $afterCancellationMilli = quantity_to_milli((string) $balanceQuery->fetchColumn());
    document_test_assert(
        $afterCancellationMilli === $initialMilli,
        'Скасування приходу не повернуло залишок до початкового значення.'
    );
    $movementQuery = $pdo->prepare(
        'SELECT type, quantity FROM stock_movements WHERE document_id = :id ORDER BY id'
    );
    $movementQuery->execute(['id' => $receiptId]);
    $receiptMovements = $movementQuery->fetchAll();
    document_test_assert(
        count($receiptMovements) === 2
        && $receiptMovements[0]['type'] === 'receipt'
        && $receiptMovements[1]['type'] === 'issue',
        'Проведення й скасування мають створити прямий та компенсувальний рухи.'
    );

    $issueId = create_document_draft($pdo, (int) $workerId, [
        'type' => 'issue',
        'counterparty_id' => null,
        'note' => 'Автоматичний тест недостатнього залишку',
        'items' => [[
            'product_id' => $productId,
            'quantity' => '999999999.999',
            'unit_price' => '0.01',
        ]],
    ]);
    $createdDocumentIds[] = $issueId;

    $rejectedForInsufficientStock = false;
    try {
        post_document($pdo, $issueId, (int) $workerId);
    } catch (DomainException $exception) {
        $rejectedForInsufficientStock = strpos($exception->getMessage(), 'Недостатній залишок') !== false;
    }
    document_test_assert(
        $rejectedForInsufficientStock,
        'Видаткова накладна з недостатньою кількістю не була відхилена.'
    );

    $balanceQuery->execute(['id' => $productId]);
    $afterRejectedPostingMilli = quantity_to_milli((string) $balanceQuery->fetchColumn());
    document_test_assert(
        $afterRejectedPostingMilli === $initialMilli,
        'Після відхиленого проведення залишок змінився.'
    );

    $statusQuery = $pdo->prepare('SELECT status FROM documents WHERE id = :id');
    $statusQuery->execute(['id' => $issueId]);
    document_test_assert(
        $statusQuery->fetchColumn() === 'draft',
        'Після відмови накладна має залишатися чернеткою.'
    );
    $movementQuery->execute(['id' => $issueId]);
    document_test_assert(
        $movementQuery->fetchAll() === [],
        'Після відхиленого проведення не повинні створюватися рухи товару.'
    );

    echo "PASS: проведення, журнал рухів, скасування та відмова через нестачу залишку.\n";
} finally {
    if ($createdDocumentIds !== []) {
        $pdo->beginTransaction();
        try {
            $deleteAudit = $pdo->prepare(
                'DELETE FROM audit_log
                 WHERE entity_type = \'document\' AND entity_id = :id
                   AND action IN (\'document.created\', \'document.posted\', \'document.cancelled\')'
            );
            $deleteMovements = $pdo->prepare('DELETE FROM stock_movements WHERE document_id = :id');
            $deleteItems = $pdo->prepare('DELETE FROM document_items WHERE document_id = :id');
            $deleteDocuments = $pdo->prepare('DELETE FROM documents WHERE id = :id');
            foreach ($createdDocumentIds as $documentId) {
                $deleteAudit->execute(['id' => $documentId]);
                $deleteMovements->execute(['id' => $documentId]);
                $deleteItems->execute(['id' => $documentId]);
                $deleteDocuments->execute(['id' => $documentId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
