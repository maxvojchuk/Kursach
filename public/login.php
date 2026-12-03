<?php

require_once __DIR__ . '/../src/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$pdo = require __DIR__ . '/../src/db.php';
$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token($_POST['csrf_token'] ?? null);

    $postedEmail = $_POST['email'] ?? '';
    $postedPassword = $_POST['password'] ?? '';
    $email = is_string($postedEmail) ? trim($postedEmail) : '';
    $password = is_string($postedPassword) ? $postedPassword : '';

    if (login_user($pdo, $email, $password)) {
        header('Location: index.php');
        exit;
    }

    http_response_code(422);
    $error = 'Неправильна електронна адреса або пароль.';
}

$pageTitle = 'Вхід — система складу';
$pageStyles = ['assets/css/pages/auth.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="card auth-card">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Вхід</h1>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <form method="post" action="login.php">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Електронна пошта</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="190"
                       autocomplete="username" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Пароль</label>
                <input class="form-control" id="password" name="password" type="password"
                       autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary w-100" type="submit">Увійти</button>
        </form>
        <p class="mt-3 mb-0 text-center">
            Ще не маєте облікового запису? <a href="register.php">Зареєструватися</a>
        </p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
