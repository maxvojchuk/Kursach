<?php

require_once __DIR__ . '/../src/auth.php';

$currentUser = current_user();
$pageTitle = 'Замовлення — система складу';
$pageStyles = [];
$pageScript = 'assets/js/orders.js';
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<div id="orders-page"
     data-role="<?= htmlspecialchars($currentUser['role'] ?? 'guest', ENT_QUOTES, 'UTF-8') ?>"
     data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <h1 class="h2"><?= $currentUser !== null && in_array($currentUser['role'], ['worker', 'admin'], true)
        ? 'Обробка замовлень'
        : 'Історія замовлень' ?></h1>
    <div class="alert d-none" id="orders-message" role="status" aria-live="polite"></div>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle">
            <thead>
                <tr>
                    <th scope="col">Номер</th>
                    <th scope="col">Дата</th>
                    <th scope="col">Замовник</th>
                    <th scope="col">Статус</th>
                    <th scope="col">Позицій</th>
                    <th scope="col">Сума</th>
                    <th scope="col" data-secondary="true">Видаткова накладна</th>
                    <th scope="col">Дії</th>
                </tr>
            </thead>
            <tbody id="orders-list"></tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
