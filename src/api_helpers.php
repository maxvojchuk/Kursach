<?php

if (!defined('API_REQUEST')) {
    define('API_REQUEST', true);
}

require_once __DIR__ . '/auth.php';

function api_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_method(array $allowed): string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        api_json(['error' => 'Метод запиту не підтримується.'], 405);
    }

    return $method;
}

function api_read_json(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        api_json(['error' => 'Очікується тіло запиту у форматі JSON.'], 415);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($input)) {
        api_json(['error' => 'Некоректне JSON-тіло запиту.'], 400);
    }

    return $input;
}

function api_execute(PDOStatement $statement, array $parameters): void
{
    foreach ($parameters as $key => $value) {
        $type = $value === null
            ? PDO::PARAM_NULL
            : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $statement->bindValue(':' . ltrim((string) $key, ':'), $value, $type);
    }

    $statement->execute();
}

function api_require_csrf(): void
{
    require_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
}

function api_pdo()
{
    try {
        return require __DIR__ . '/db.php';
    } catch (PDOException $exception) {
        api_database_error($exception);
    }
}

function api_database_error(PDOException $exception): void
{
    error_log($exception->getMessage());
    $isConstraintError = isset($exception->errorInfo[0])
        && $exception->errorInfo[0] === '23000';

    if ($isConstraintError) {
        api_json(['error' => 'Операцію неможливо виконати через пов’язані записи або дубльоване значення.'], 409);
    }

    api_json(['error' => 'Помилка під час роботи з базою даних.'], 500);
}

function api_required_text(array $input, string $key, int $maxLength, string $label): string
{
    $value = $input[$key] ?? null;
    if (!is_string($value)) {
        api_json(['error' => 'Поле «' . $label . '» є обов’язковим.'], 422);
    }

    $value = trim($value);
    if (preg_match('/\A.{1,' . $maxLength . '}\z/us', $value) !== 1) {
        api_json(['error' => 'Поле «' . $label . '» має містити від 1 до ' . $maxLength . ' символів.'], 422);
    }

    return $value;
}

function api_optional_text(array $input, string $key, int $maxLength, string $label): ?string
{
    $value = $input[$key] ?? null;
    if ($value === null || $value === '') {
        return null;
    }

    if (!is_string($value)) {
        api_json(['error' => 'Поле «' . $label . '» має бути текстом.'], 422);
    }

    $value = trim($value);
    if ($value === '') {
        return null;
    }
    if (preg_match('/\A.{1,' . $maxLength . '}\z/us', $value) !== 1) {
        api_json(['error' => 'Поле «' . $label . '» не може перевищувати ' . $maxLength . ' символів.'], 422);
    }

    return $value;
}

function api_decimal(
    array $input,
    string $key,
    int $scale,
    string $label,
    int $maxIntegerDigits = 10
): string
{
    $value = $input[$key] ?? null;
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        api_json(['error' => 'Поле «' . $label . '» має бути числом не менше нуля.'], 422);
    }

    $value = (string) $value;
    $pattern = '/\A\d{1,' . $maxIntegerDigits . '}(?:\.\d{1,' . $scale . '})?\z/';
    if (preg_match($pattern, $value) !== 1) {
        api_json(['error' => 'Поле «' . $label . '» має бути невід’ємним числом із точністю до ' . $scale . ' знаків.'], 422);
    }

    return $value;
}

function api_positive_id(mixed $value, string $label = 'ID'): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        api_json(['error' => $label . ' має бути додатним цілим числом.'], 422);
    }

    return $id;
}

function api_validate_ean13(string $barcode): void
{
    if (preg_match('/\A\d{13}\z/', $barcode) !== 1) {
        api_json(['error' => 'Штрихкод має містити рівно 13 цифр EAN-13.'], 422);
    }

    $sum = 0;
    for ($index = 0; $index < 12; $index++) {
        $sum += (int) $barcode[$index] * ($index % 2 === 0 ? 1 : 3);
    }

    $checkDigit = (10 - ($sum % 10)) % 10;
    if ($checkDigit !== (int) $barcode[12]) {
        api_json(['error' => 'Контрольна цифра штрихкоду EAN-13 некоректна.'], 422);
    }
}

function api_category_id(PDO $pdo, mixed $value): int
{
    $categoryId = api_positive_id($value, 'Група');
    $statement = $pdo->prepare('SELECT id FROM categories WHERE id = :id');
    $statement->execute(['id' => $categoryId]);
    if (!$statement->fetch()) {
        api_json(['error' => 'Вибрану групу не знайдено.'], 422);
    }

    return $categoryId;
}

function api_fetch_product(PDO $pdo, int $id): array
{
    $statement = $pdo->prepare(
        'SELECT p.id, p.category_id, c.name AS category_name, p.name, p.barcode,
                p.unit, p.price, p.min_quantity, COALESCE(sb.quantity, 0) AS quantity
         FROM products AS p
         INNER JOIN categories AS c ON c.id = p.category_id
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE p.id = :id'
    );
    $statement->execute(['id' => $id]);
    $product = $statement->fetch();
    if (!$product) {
        api_json(['error' => 'Товар не знайдено.'], 404);
    }

    return $product;
}
