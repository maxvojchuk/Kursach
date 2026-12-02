<?php

require_once __DIR__ . '/services/audit_service.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function current_user(): ?array
{
    static $lastSessionUser = null;
    static $resolvedUser = null;
    static $hasResolvedUser = false;

    $user = $_SESSION['user'] ?? null;
    if ($hasResolvedUser && $user === $lastSessionUser) {
        return $resolvedUser;
    }

    if (
        !is_array($user)
        || !isset($user['id'], $user['name'], $user['email'], $user['role'])
        || !is_numeric($user['id'])
        || (int) $user['id'] < 1
        || !is_string($user['name'])
        || !is_string($user['email'])
        || !is_string($user['role'])
    ) {
        $lastSessionUser = $user;
        $resolvedUser = null;
        $hasResolvedUser = true;
        return null;
    }

    try {
        $pdo = require __DIR__ . '/db.php';
        $statement = $pdo->prepare(
            'SELECT u.name, u.email, u.is_active, r.name AS role
             FROM users AS u
             INNER JOIN roles AS r ON r.id = u.role_id
             WHERE u.id = :id'
        );
        $statement->execute(['id' => (int) $user['id']]);
        $identity = $statement->fetch();
    } catch (PDOException $exception) {
        if (defined('API_REQUEST')) {
            error_log($exception->getMessage());
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                ['error' => 'Не вдалося перевірити обліковий запис.'],
                JSON_UNESCAPED_UNICODE
            );
            exit;
        }

        throw $exception;
    }

    if (!$identity || (int) $identity['is_active'] !== 1) {
        unset($_SESSION['user'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
        $lastSessionUser = null;
        $resolvedUser = null;
        $hasResolvedUser = true;
        return null;
    }

    $resolvedUser = [
        'id' => (int) $user['id'],
        'name' => $identity['name'],
        'email' => $identity['email'],
        'role' => $identity['role'],
    ];
    $_SESSION['user'] = $resolvedUser;
    $lastSessionUser = $resolvedUser;
    $hasResolvedUser = true;

    return $resolvedUser;
}

function role_label(string $role): string
{
    $labels = [
        'guest' => 'Гість',
        'customer' => 'Замовник',
        'worker' => 'Працівник',
        'admin' => 'Адміністратор',
    ];

    return $labels[$role] ?? 'Користувач';
}

function require_role(string ...$allowedRoles): array
{
    if ($allowedRoles === []) {
        throw new InvalidArgumentException('Вкажіть хоча б одну дозволену роль.');
    }

    $user = current_user();
    if ($user === null) {
        if (defined('API_REQUEST')) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Потрібно увійти в систему.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: login.php');
        exit;
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        if (defined('API_REQUEST')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Недостатньо прав.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        exit('Недостатньо прав для перегляду цієї сторінки.');
    }

    return $user;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_token(mixed $token): void
{
    if (!verify_csrf_token($token)) {
        http_response_code(400);
        if (defined('API_REQUEST')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(
                ['error' => 'CSRF-токен відсутній або недійсний.'],
                JSON_UNESCAPED_UNICODE
            );
            exit;
        }

        exit('Запит відхилено: CSRF-токен відсутній або недійсний.');
    }
}

function login_user(PDO $pdo, string $email, string $password): bool
{
    $statement = $pdo->prepare(
        'SELECT users.id, users.name, users.email, users.password_hash, roles.name AS role
         FROM users
         INNER JOIN roles ON roles.id = users.role_id
         WHERE users.email = :email AND users.is_active = 1
         LIMIT 1'
    );
    $statement->execute(['email' => strtolower(trim($email))]);
    $user = $statement->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
    unset($_SESSION['csrf_token']);

    return true;
}

function register_user(PDO $pdo, string $name, string $email, string $password): void
{
    $name = trim($name);
    $email = strtolower(trim($email));

    if (preg_match('/\A.{1,120}\z/us', $name) !== 1) {
        throw new DomainException('Вкажіть ім’я довжиною до 120 символів.');
    }

    if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new DomainException('Вкажіть коректну електронну адресу.');
    }

    if (strlen($password) < 8 || strlen($password) > 72) {
        throw new DomainException('Пароль має містити від 8 до 72 байтів.');
    }

    $checkEmail = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $checkEmail->execute(['email' => $email]);
    if ($checkEmail->fetch()) {
        throw new DomainException('Користувач із такою електронною адресою вже існує.');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException('Не вдалося захистити пароль.');
    }

    $statement = $pdo->prepare(
        "INSERT INTO users (role_id, name, email, password_hash)
         SELECT id, :name, :email, :password_hash
         FROM roles
         WHERE name = 'customer'"
    );

    try {
        $pdo->beginTransaction();
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('У базі даних не налаштована роль замовника.');
        }

        $userId = (int) $pdo->lastInsertId();
        write_audit_log(
            $pdo,
            null,
            'user.registered',
            'user',
            $userId,
            json_encode(['email' => $email, 'role' => 'customer'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062) {
            throw new DomainException(
                'Користувач із такою електронною адресою вже існує.',
                0,
                $exception
            );
        }
        throw $exception;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'],
        ]);
    }

    session_destroy();
}
