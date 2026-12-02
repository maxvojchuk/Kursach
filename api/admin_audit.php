<?php

require_once __DIR__ . '/../src/api_helpers.php';

api_method(['GET']);
require_role('admin');
$rawLimit = $_GET['limit'] ?? '100';
$limit = filter_var($rawLimit, FILTER_VALIDATE_INT);
if ($limit === false || $limit < 1 || $limit > 200) {
    api_json(['error' => 'Кількість записів має бути від 1 до 200.'], 422);
}

$pdo = api_pdo();
try {
    $statement = $pdo->prepare(
        'SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.ip_address,
                a.created_at, COALESCE(u.name, \'Гість або системна дія\') AS user_name
         FROM audit_log AS a
         LEFT JOIN users AS u ON u.id = a.user_id
         ORDER BY a.id DESC
         LIMIT :limit'
    );
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();
    api_json(['items' => $statement->fetchAll()]);
} catch (PDOException $exception) {
    api_database_error($exception);
}
