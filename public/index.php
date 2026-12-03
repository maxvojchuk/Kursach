<?php

$pageTitle = 'Головна — система складу';
$pageStyles = ['assets/css/pages/home.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="p-4 p-md-5 home-hero">
    <h1 class="display-6">Система обліку складу</h1>
    <p class="lead mb-0">
        Базова сторінка проєкту автоматизованого обліку товарів і складських операцій.
    </p>
</section>
<?php if ($currentUser !== null): ?>
    <section class="mt-4 p-4 border rounded-3" id="account">
        <h2 class="h4">Обліковий запис</h2>
        <p class="mb-1">
            Вітаємо, <?= htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8') ?>.
        </p>
        <p class="text-muted mb-0">
            Ваша роль: <?= htmlspecialchars(role_label($currentUser['role']), ENT_QUOTES, 'UTF-8') ?>.
        </p>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
