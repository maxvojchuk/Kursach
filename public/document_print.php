<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$documentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($documentId === false || $documentId < 1) {
    http_response_code(400);
    exit('Некоректний ID накладної.');
}

try {
    $pdo = require __DIR__ . '/../src/db.php';
    $documentQuery = $pdo->prepare(
        'SELECT d.id, d.document_number, d.type, d.status, d.note, d.created_at,
                d.posted_at, cp.name AS counterparty_name, cp.tax_number,
                cp.address AS counterparty_address, cp.email AS counterparty_email,
                cp.phone AS counterparty_phone, u.name AS creator_name
         FROM documents AS d
         LEFT JOIN counterparties AS cp ON cp.id = d.counterparty_id
         INNER JOIN users AS u ON u.id = d.created_by
         WHERE d.id = :id'
    );
    $documentQuery->execute(['id' => $documentId]);
    $document = $documentQuery->fetch();
    if (!$document) {
        http_response_code(404);
        exit('Накладну не знайдено.');
    }

    $itemsQuery = $pdo->prepare(
        'SELECT p.name, p.barcode, p.unit, di.quantity, di.unit_price,
                di.quantity * di.unit_price AS line_total
         FROM document_items AS di
         INNER JOIN products AS p ON p.id = di.product_id
         WHERE di.document_id = :document_id
         ORDER BY di.id'
    );
    $itemsQuery->execute(['document_id' => $documentId]);
    $items = $itemsQuery->fetchAll();

    $totalQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(quantity * unit_price), 0.00)
         FROM document_items WHERE document_id = :document_id'
    );
    $totalQuery->execute(['document_id' => $documentId]);
    $total = $totalQuery->fetchColumn();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('Не вдалося завантажити накладну. Перевірте підключення до бази даних.');
}

$pageTitle = 'Накладна ' . $document['document_number'];
$pageBodyClass = 'document-print';
$pageScript = 'assets/js/document_print.js';
require __DIR__ . '/includes/header.php';
$typeLabels = ['receipt' => 'Прихідна накладна', 'issue' => 'Видаткова накладна'];
$statusLabels = ['draft' => 'Чернетка', 'posted' => 'Проведено', 'cancelled' => 'Скасовано'];
?>
<div id="print-document-page">
    <div class="document-print-controls d-flex justify-content-between align-items-center gap-2 mb-4">
        <a class="btn btn-outline-secondary" href="documents.php">Повернутися до накладних</a>
        <button class="btn btn-primary" id="print-document" type="button">Друк</button>
    </div>

    <header class="document-print-heading mb-4">
        <h1><?= htmlspecialchars($typeLabels[$document['type']] ?? 'Накладна', ENT_QUOTES, 'UTF-8') ?></h1>
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <p class="mb-1"><strong>Номер:</strong>
                    <?= htmlspecialchars($document['document_number'], ENT_QUOTES, 'UTF-8') ?></p>
                <p class="mb-1"><strong>Статус:</strong>
                    <?= htmlspecialchars($statusLabels[$document['status']] ?? $document['status'], ENT_QUOTES, 'UTF-8') ?></p>
                <p class="mb-1"><strong>Створено:</strong>
                    <?= htmlspecialchars($document['created_at'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php if ($document['posted_at'] !== null): ?>
                    <p class="mb-1"><strong>Проведено:</strong>
                        <?= htmlspecialchars($document['posted_at'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
            <div>
                <p class="mb-1"><strong>Контрагент:</strong>
                    <?= htmlspecialchars($document['counterparty_name'] ?? 'Не вказано', ENT_QUOTES, 'UTF-8') ?></p>
                <?php if ($document['tax_number'] !== null): ?>
                    <p class="mb-1"><strong>ІПН / код:</strong>
                        <?= htmlspecialchars($document['tax_number'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($document['counterparty_address'] !== null): ?>
                    <p class="mb-1"><strong>Адреса:</strong>
                        <?= htmlspecialchars($document['counterparty_address'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($document['counterparty_email'] !== null): ?>
                    <p class="mb-1"><strong>Електронна пошта:</strong>
                        <?= htmlspecialchars($document['counterparty_email'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($document['counterparty_phone'] !== null): ?>
                    <p class="mb-1"><strong>Телефон:</strong>
                        <?= htmlspecialchars($document['counterparty_phone'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead>
                <tr>
                    <th scope="col">№</th>
                    <th scope="col">Товар</th>
                    <th scope="col">Штрихкод</th>
                    <th scope="col">Кількість</th>
                    <th scope="col">Ціна за одиницю</th>
                    <th scope="col">Сума</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $index => $item): ?>
                    <tr>
                        <td data-label="№"><?= $index + 1 ?></td>
                        <td data-label="Товар"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td data-label="Штрихкод"><?= htmlspecialchars($item['barcode'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td data-label="Кількість"><?= htmlspecialchars($item['quantity'] . ' ' . $item['unit'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td data-label="Ціна за одиницю"><?= number_format((float) $item['unit_price'], 2, ',', ' ') ?></td>
                        <td data-label="Сума"><?= number_format((float) $item['line_total'], 2, ',', ' ') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($items === []): ?>
                    <tr><td colspan="6" class="text-center text-muted">У накладній немає товарних рядків.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="5" class="text-end">Разом</th>
                    <td class="text-end" data-label="Разом"><?= number_format((float) $total, 2, ',', ' ') ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <?php if ($document['note'] !== null && $document['note'] !== ''): ?>
        <p><strong>Примітка:</strong> <?= nl2br(htmlspecialchars($document['note'], ENT_QUOTES, 'UTF-8')) ?></p>
    <?php endif; ?>

    <div class="document-signatures mt-5">
        <div><strong>Відповідальний:</strong>
            <?= htmlspecialchars($document['creator_name'], ENT_QUOTES, 'UTF-8') ?>
            <span class="signature-line"></span></div>
        <div><strong>Контрагент:</strong> <span class="signature-line"></span></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
