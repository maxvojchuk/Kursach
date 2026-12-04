<?php

require_once __DIR__ . '/../../src/auth.php';

$pageTitle = $pageTitle ?? 'Склад — облік товарів';
$currentUser = current_user();
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$roleMenuLabels = [
    'guest' => 'Обліковий запис гостя',
    'customer' => 'Кабінет замовника',
    'worker' => 'Обліковий запис працівника',
    'admin' => 'Панель адміністратора',
];
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body<?= isset($pageBodyClass) ? ' class="' . htmlspecialchars($pageBodyClass, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
<header>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="index.php">Склад</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainMenu"
                    aria-controls="mainMenu" aria-expanded="false" aria-label="Відкрити меню">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainMenu">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="index.php"<?= $currentPage === 'index.php' ? ' aria-current="page"' : '' ?>>Головна</a></li>
                    <li class="nav-item"><a class="nav-link" href="catalog.php"<?= $currentPage === 'catalog.php' ? ' aria-current="page"' : '' ?>>Каталог</a></li>
                    <li class="nav-item"><a class="nav-link" href="cart.php"<?= $currentPage === 'cart.php' ? ' aria-current="page"' : '' ?>>Кошик</a></li>
                    <li class="nav-item"><a class="nav-link" href="orders.php"<?= $currentPage === 'orders.php' ? ' aria-current="page"' : '' ?>>Замовлення</a></li>
                    <?php if (
                        $currentUser !== null
                        && in_array($currentUser['role'], ['worker', 'admin'], true)
                    ): ?>
                        <li class="nav-item"><a class="nav-link" href="dashboard.php"<?= $currentPage === 'dashboard.php' ? ' aria-current="page"' : '' ?>>Дашборд</a></li>
                        <li class="nav-item"><a class="nav-link" href="documents.php"<?= $currentPage === 'documents.php' ? ' aria-current="page"' : '' ?>>Накладні</a></li>
                        <li class="nav-item"><a class="nav-link" href="scanner.php"<?= $currentPage === 'scanner.php' ? ' aria-current="page"' : '' ?>>Сканер</a></li>
                        <li class="nav-item"><a class="nav-link" href="barcodes.php"<?= $currentPage === 'barcodes.php' ? ' aria-current="page"' : '' ?>>Штрихкоди</a></li>
                        <li class="nav-item"><a class="nav-link" href="manage.php"<?= $currentPage === 'manage.php' ? ' aria-current="page"' : '' ?>>Керування даними</a></li>
                    <?php endif; ?>
                    <?php if ($currentUser !== null && $currentUser['role'] === 'admin'): ?>
                        <li class="nav-item"><a class="nav-link" href="admin.php"<?= $currentPage === 'admin.php' ? ' aria-current="page"' : '' ?>>Адмін-панель</a></li>
                    <?php endif; ?>
                    <?php if ($currentUser !== null): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="index.php#account">
                                <?= htmlspecialchars(
                                    $roleMenuLabels[$currentUser['role']] ?? 'Обліковий запис',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
                <?php if ($currentUser === null): ?>
                    <div class="d-flex flex-column flex-lg-row gap-2">
                        <a class="btn btn-outline-light" href="login.php">Увійти</a>
                        <a class="btn btn-light text-primary" href="register.php">Реєстрація</a>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-2">
                        <span class="navbar-text text-white">
                            <?= htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8') ?>
                            (<?= htmlspecialchars(role_label($currentUser['role']), ENT_QUOTES, 'UTF-8') ?>)
                        </span>
                        <form action="logout.php" method="post">
                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                            <button class="btn btn-outline-light" type="submit">Вийти</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </nav>
</header>
<main class="container">
