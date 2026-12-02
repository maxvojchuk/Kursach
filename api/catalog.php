<?php

require_once __DIR__ . '/../src/api_helpers.php';
api_method(['GET']);

$searchInput = $_GET['q'] ?? '';
if (!is_string($searchInput)) {
    api_json(['error' => 'Пошуковий запит має бути текстом.'], 422);
}
$search = trim($searchInput);
if (preg_match('/\A.{0,100}\z/us', $search) !== 1) {
    api_json(['error' => 'Пошуковий запит не може перевищувати 100 символів.'], 422);
}

$categoryId = 0;
if (isset($_GET['category']) && $_GET['category'] !== '') {
    $categoryId = api_positive_id($_GET['category'], 'Група');
}

$availability = $_GET['availability'] ?? 'all';
if (!is_string($availability) || !in_array($availability, ['all', 'in_stock', 'out_of_stock'], true)) {
    api_json(['error' => 'Некоректний фільтр наявності.'], 422);
}

$sort = $_GET['sort'] ?? 'name_asc';
$sortOptions = [
    'name_asc' => 'p.name ASC',
    'name_desc' => 'p.name DESC',
    'price_asc' => 'p.price ASC, p.name ASC',
    'price_desc' => 'p.price DESC, p.name ASC',
    'stock_asc' => 'quantity ASC, p.name ASC',
    'stock_desc' => 'quantity DESC, p.name ASC',
];
if (!is_string($sort) || !isset($sortOptions[$sort])) {
    api_json(['error' => 'Некоректний варіант сортування.'], 422);
}

$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$perPage = 12;
if ($page === false || $page < 1 || $page > intdiv(PHP_INT_MAX, $perPage)) {
    api_json(['error' => 'Номер сторінки має бути додатним цілим числом.'], 422);
}
$offset = ($page - 1) * $perPage;

$conditions = ['p.is_active = 1'];
$parameters = [];
if ($search !== '') {
    $conditions[] = '(p.name LIKE :name_search OR p.barcode LIKE :barcode_search)';
    $parameters['name_search'] = '%' . $search . '%';
    $parameters['barcode_search'] = '%' . $search . '%';
}
if ($categoryId > 0) {
    $conditions[] = 'p.category_id = :category_id';
    $parameters['category_id'] = $categoryId;
}
if ($availability === 'in_stock') {
    $conditions[] = 'COALESCE(sb.quantity, 0) > 0';
} elseif ($availability === 'out_of_stock') {
    $conditions[] = 'COALESCE(sb.quantity, 0) <= 0';
}

$where = implode(' AND ', $conditions);
$pdo = api_pdo();

try {
    $count = $pdo->prepare(
        'SELECT COUNT(*) FROM products AS p
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE ' . $where
    );
    $count->execute($parameters);
    $total = (int) $count->fetchColumn();

    $statement = $pdo->prepare(
        'SELECT p.id, p.category_id, c.name AS category_name, p.name, p.barcode,
                p.unit, p.price, COALESCE(sb.quantity, 0) AS quantity
         FROM products AS p
         INNER JOIN categories AS c ON c.id = p.category_id
         LEFT JOIN stock_balances AS sb ON sb.product_id = p.id
         WHERE ' . $where . '
         ORDER BY ' . $sortOptions[$sort] . '
         LIMIT :limit OFFSET :offset'
    );
    foreach ($parameters as $key => $value) {
        $statement->bindValue(':' . $key, $value);
    }
    $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    $categoryQuery = $pdo->prepare('SELECT id, name FROM categories ORDER BY name');
    $categoryQuery->execute();
    $categories = $categoryQuery->fetchAll();
    api_json([
        'items' => $statement->fetchAll(),
        'categories' => $categories,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
        ],
    ]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
