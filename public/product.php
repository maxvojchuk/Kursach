<?php

$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$pageTitle = 'Картка товару — система складу';
$pageStyles = [];
$pageScript = 'assets/js/product.js';
require __DIR__ . '/includes/header.php';
?>
<?php if ($productId === false || $productId < 1): ?>
    <div class="alert alert-danger" role="alert">Некоректний номер товару.</div>
    <a class="btn btn-outline-primary" href="catalog.php">Повернутися до каталогу</a>
<?php else: ?>
    <div id="product-details" data-product-id="<?= (int) $productId ?>"
         data-csrf-token="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>" aria-live="polite">
        <p class="text-muted loading-state">Завантаження картки товару…</p>
    </div>
    <a class="btn btn-outline-primary mt-3" href="catalog.php">Повернутися до каталогу</a>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
