<?php

require_once __DIR__ . '/../src/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Для виходу використовуйте форму.');
}

require_csrf_token($_POST['csrf_token'] ?? null);
logout_user();

header('Location: index.php');
exit;
