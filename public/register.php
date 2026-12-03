<?php

require_once __DIR__ . '/../src/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$pdo = require __DIR__ . '/../src/db.php';
$error = null;
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token($_POST['csrf_token'] ?? null);

    $postedName = $_POST['name'] ?? '';
    $postedEmail = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $passwordConfirmation = $_POST['password_confirmation'] ?? '';
    $name = is_string($postedName) ? $postedName : '';
    $email = is_string($postedEmail) ? $postedEmail : '';
    $password = is_string($password) ? $password : '';
    $passwordConfirmation = is_string($passwordConfirmation) ? $passwordConfirmation : '';

    if (!hash_equals($password, $passwordConfirmation)) {
        http_response_code(422);
        $error = 'Паролі не збігаються.';
    } else {
        try {
            register_user($pdo, $name, $email, $password);
            if (!login_user($pdo, $email, $password)) {
                throw new RuntimeException('Обліковий запис створено, але не вдалося увійти.');
            }

            header('Location: index.php');
            exit;
        } catch (DomainException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
    }
}

$pageTitle = 'Реєстрація — система складу';
$pageStyles = ['assets/css/pages/auth.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="card auth-card">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Реєстрація замовника</h1>
        <p class="text-muted">Після реєстрації обліковому запису буде призначено роль замовника.</p>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <form method="post" action="register.php">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
                <label class="form-label" for="name">Ім’я</label>
                <input class="form-control" id="name" name="name" type="text" maxlength="120"
                       autocomplete="name" required value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Електронна пошта</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="190"
                       autocomplete="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Пароль</label>
                <input class="form-control" id="password" name="password" type="password"
                       minlength="8" maxlength="72" autocomplete="new-password" required>
                <div class="form-text">Від 8 до 72 байтів.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Повторіть пароль</label>
                <input class="form-control" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary w-100" type="submit">Створити обліковий запис</button>
        </form>
        <p class="mt-3 mb-0 text-center">
            Уже зареєстровані? <a href="login.php">Увійти</a>
        </p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
