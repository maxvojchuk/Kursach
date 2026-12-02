<?php

require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/services/document_service.php';

api_method(['POST']);
$user = require_role('worker', 'admin');
api_require_csrf();
$input = api_read_json();
$documentId = api_positive_id($input['document_id'] ?? null, 'ID накладної');
$action = $input['action'] ?? null;
if (!is_string($action) || !in_array($action, ['post', 'cancel'], true)) {
    api_json(['error' => 'Невідома операція з накладною.'], 422);
}

$pdo = api_pdo();
try {
    if ($action === 'post') {
        post_document($pdo, $documentId, (int) $user['id']);
    } else {
        cancel_document($pdo, $documentId, (int) $user['id']);
    }

    api_json(['id' => $documentId, 'status' => $action === 'post' ? 'posted' : 'cancelled']);
} catch (DomainException $exception) {
    api_json(['error' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    api_database_error($exception);
}
