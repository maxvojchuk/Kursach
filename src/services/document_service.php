<?php

require_once __DIR__ . '/quantity.php';
require_once __DIR__ . '/audit_service.php';

function document_transaction(PDO $pdo, callable $operation)
{
    $pdo->beginTransaction();

    try {
        $result = $operation();
        $pdo->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function document_lock_balances(PDO $pdo, array $items): array
{
    usort($items, static function (array $left, array $right): int {
        return $left['product_id'] <=> $right['product_id'];
    });

    $ensureBalance = $pdo->prepare(
        'INSERT INTO stock_balances (product_id, quantity)
         VALUES (:product_id, 0.000)
         ON DUPLICATE KEY UPDATE product_id = VALUES(product_id)'
    );
    $lockBalance = $pdo->prepare(
        'SELECT quantity FROM stock_balances WHERE product_id = :product_id FOR UPDATE'
    );
    $balances = [];

    foreach ($items as $item) {
        $productId = (int) $item['product_id'];
        $ensureBalance->execute(['product_id' => $productId]);
        $lockBalance->execute(['product_id' => $productId]);
        $quantity = $lockBalance->fetchColumn();
        if ($quantity === false) {
            throw new RuntimeException('Не вдалося заблокувати залишок товару.');
        }
        $balances[$productId] = quantity_to_milli((string) $quantity);
    }

    return $balances;
}

function document_lock(PDO $pdo, int $documentId): array
{
    $statement = $pdo->prepare(
        'SELECT id, type, status FROM documents WHERE id = :id FOR UPDATE'
    );
    $statement->execute(['id' => $documentId]);
    $document = $statement->fetch();
    if (!$document) {
        throw new DomainException('Накладну не знайдено.');
    }

    return $document;
}

function document_lock_items(PDO $pdo, int $documentId): array
{
    $statement = $pdo->prepare(
        'SELECT product_id, quantity, unit_price
         FROM document_items
         WHERE document_id = :document_id
         ORDER BY product_id
         FOR UPDATE'
    );
    $statement->execute(['document_id' => $documentId]);
    $items = $statement->fetchAll();
    if ($items === []) {
        throw new DomainException('У накладній має бути щонайменше один товар.');
    }

    return $items;
}

function document_insert_items(PDO $pdo, int $documentId, array $items): void
{
    $statement = $pdo->prepare(
        'INSERT INTO document_items (document_id, product_id, quantity, unit_price)
         VALUES (:document_id, :product_id, :quantity, :unit_price)'
    );

    foreach ($items as $item) {
        $statement->execute([
            'document_id' => $documentId,
            'product_id' => $item['product_id'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
        ]);
    }
}

function create_document_draft(PDO $pdo, int $userId, array $data): int
{
    return document_transaction($pdo, static function () use ($pdo, $userId, $data): int {
        return create_document_draft_in_transaction($pdo, $userId, $data);
    });
}

function create_document_draft_in_transaction(PDO $pdo, int $userId, array $data): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Створення накладної має виконуватися в транзакції.');
    }

    $prefix = $data['type'] === 'receipt' ? 'IN' : 'OUT';
    $number = $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    $statement = $pdo->prepare(
        'INSERT INTO documents (document_number, type, status, counterparty_id, created_by, note)
         VALUES (:number, :type, \'draft\', :counterparty_id, :created_by, :note)'
    );
    $statement->bindValue(':number', $number, PDO::PARAM_STR);
    $statement->bindValue(':type', $data['type'], PDO::PARAM_STR);
    $statement->bindValue(
        ':counterparty_id',
        $data['counterparty_id'],
        $data['counterparty_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT
    );
    $statement->bindValue(':created_by', $userId, PDO::PARAM_INT);
    $statement->bindValue(
        ':note',
        $data['note'],
        $data['note'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $statement->execute();

    $documentId = (int) $pdo->lastInsertId();
    document_insert_items($pdo, $documentId, $data['items']);
    write_audit_log(
        $pdo,
        $userId,
        'document.created',
        'document',
        $documentId,
        json_encode(['type' => $data['type']], JSON_UNESCAPED_UNICODE)
    );
    return $documentId;
}

function update_document_draft(PDO $pdo, int $documentId, array $data, int $userId): void
{
    document_transaction($pdo, static function () use ($pdo, $documentId, $data, $userId): void {
        $document = document_lock($pdo, $documentId);
        if ($document['status'] !== 'draft') {
            throw new DomainException('Редагувати можна лише чернетку накладної.');
        }

        $update = $pdo->prepare(
            'UPDATE documents
             SET type = :type, counterparty_id = :counterparty_id, note = :note
             WHERE id = :id'
        );
        $update->bindValue(':type', $data['type'], PDO::PARAM_STR);
        $update->bindValue(
            ':counterparty_id',
            $data['counterparty_id'],
            $data['counterparty_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $update->bindValue(
            ':note',
            $data['note'],
            $data['note'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
        $update->bindValue(':id', $documentId, PDO::PARAM_INT);
        $update->execute();

        $deleteItems = $pdo->prepare('DELETE FROM document_items WHERE document_id = :id');
        $deleteItems->execute(['id' => $documentId]);
        document_insert_items($pdo, $documentId, $data['items']);
        write_audit_log(
            $pdo,
            $userId,
            'document.updated',
            'document',
            $documentId,
            json_encode(['type' => $data['type']], JSON_UNESCAPED_UNICODE)
        );
    });
}

function post_document(PDO $pdo, int $documentId, int $userId): void
{
    document_transaction($pdo, static function () use ($pdo, $documentId, $userId): void {
        post_document_in_transaction($pdo, $documentId, $userId);
    });
}

function post_document_in_transaction(PDO $pdo, int $documentId, int $userId): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Проведення накладної має виконуватися в транзакції.');
    }

    $document = document_lock($pdo, $documentId);
    if ($document['status'] !== 'draft') {
        throw new DomainException('Провести можна лише чернетку накладної.');
    }

    $items = document_lock_items($pdo, $documentId);
    $balances = document_lock_balances($pdo, $items);
    if ($document['type'] === 'issue') {
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $required = quantity_to_milli((string) $item['quantity']);
            if ($balances[$productId] < $required) {
                throw new DomainException(
                    'Недостатній залишок товару ID ' . $productId . ' для проведення видаткової накладної.'
                );
            }
        }
    }

    $increase = $document['type'] === 'receipt';
    $changeBalance = $increase
        ? $pdo->prepare(
            'UPDATE stock_balances SET quantity = quantity + :quantity WHERE product_id = :product_id'
        )
        : $pdo->prepare(
            'UPDATE stock_balances SET quantity = quantity - :quantity
             WHERE product_id = :product_id AND quantity >= :minimum_quantity'
        );
    $insertMovement = $pdo->prepare(
        'INSERT INTO stock_movements (document_id, product_id, type, quantity, unit_price, created_by)
         VALUES (:document_id, :product_id, :type, :quantity, :unit_price, :created_by)'
    );

    foreach ($items as $item) {
        $balanceParameters = [
            'quantity' => $item['quantity'],
            'product_id' => $item['product_id'],
        ];
        if (!$increase) {
            $balanceParameters['minimum_quantity'] = $item['quantity'];
        }
        $changeBalance->execute($balanceParameters);
        if (!$increase && $changeBalance->rowCount() !== 1) {
            throw new DomainException('Залишок змінився. Оновіть накладну та повторіть проведення.');
        }

        $insertMovement->execute([
            'document_id' => $documentId,
            'product_id' => $item['product_id'],
            'type' => $document['type'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
            'created_by' => $userId,
        ]);
    }

    $update = $pdo->prepare(
        "UPDATE documents SET status = 'posted', posted_at = NOW() WHERE id = :id"
    );
    $update->execute(['id' => $documentId]);
    write_audit_log(
        $pdo,
        $userId,
        'document.posted',
        'document',
        $documentId,
        json_encode(['type' => $document['type']], JSON_UNESCAPED_UNICODE)
    );
}

function cancel_document(PDO $pdo, int $documentId, int $userId): void
{
    document_transaction($pdo, static function () use ($pdo, $documentId, $userId): void {
        $document = document_lock($pdo, $documentId);
        if ($document['status'] === 'cancelled') {
            throw new DomainException('Накладну вже скасовано.');
        }

        if ($document['status'] === 'draft') {
            $update = $pdo->prepare(
                "UPDATE documents SET status = 'cancelled', cancelled_at = NOW() WHERE id = :id"
            );
            $update->execute(['id' => $documentId]);
            write_audit_log(
                $pdo,
                $userId,
                'document.cancelled',
                'document',
                $documentId,
                json_encode(['type' => $document['type'], 'was_draft' => true], JSON_UNESCAPED_UNICODE)
            );
            return;
        }

        $items = document_lock_items($pdo, $documentId);
        $balances = document_lock_balances($pdo, $items);
        if ($document['type'] === 'receipt') {
            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $required = quantity_to_milli((string) $item['quantity']);
                if ($balances[$productId] < $required) {
                    throw new DomainException(
                        'Неможливо скасувати надходження: товар ID ' . $productId
                        . ' уже використано, поточного залишку недостатньо.'
                    );
                }
            }
        }

        $reverseType = $document['type'] === 'receipt' ? 'issue' : 'receipt';
        $reverseBalance = $document['type'] === 'receipt'
            ? $pdo->prepare(
                'UPDATE stock_balances SET quantity = quantity - :quantity
                 WHERE product_id = :product_id AND quantity >= :minimum_quantity'
            )
            : $pdo->prepare(
                'UPDATE stock_balances SET quantity = quantity + :quantity WHERE product_id = :product_id'
            );
        $insertMovement = $pdo->prepare(
            'INSERT INTO stock_movements (document_id, product_id, type, quantity, unit_price, created_by)
             VALUES (:document_id, :product_id, :type, :quantity, :unit_price, :created_by)'
        );

        foreach ($items as $item) {
            $balanceParameters = [
                'quantity' => $item['quantity'],
                'product_id' => $item['product_id'],
            ];
            if ($document['type'] === 'receipt') {
                $balanceParameters['minimum_quantity'] = $item['quantity'];
            }
            $reverseBalance->execute($balanceParameters);
            if ($document['type'] === 'receipt' && $reverseBalance->rowCount() !== 1) {
                throw new DomainException('Залишок змінився. Оновіть сторінку та повторіть скасування.');
            }

            $insertMovement->execute([
                'document_id' => $documentId,
                'product_id' => $item['product_id'],
                'type' => $reverseType,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'created_by' => $userId,
            ]);
        }

        $update = $pdo->prepare(
            "UPDATE documents SET status = 'cancelled', cancelled_at = NOW() WHERE id = :id"
        );
        $update->execute(['id' => $documentId]);
        write_audit_log(
            $pdo,
            $userId,
            'document.cancelled',
            'document',
            $documentId,
            json_encode(['type' => $document['type'], 'was_draft' => false], JSON_UNESCAPED_UNICODE)
        );
    });
}
