<?php

require_once __DIR__ . '/../src/api_helpers.php';

$method = api_method(['GET', 'PUT']);
$admin = require_role('admin');
$pdo = api_pdo();

try {
    if ($method === 'GET') {
        $rolesQuery = $pdo->prepare('SELECT id, name, description FROM roles ORDER BY id');
        $rolesQuery->execute();
        $usersQuery = $pdo->prepare(
            'SELECT u.id, u.name, u.email, u.role_id, r.name AS role_name,
                    u.is_active, u.created_at
             FROM users AS u
             INNER JOIN roles AS r ON r.id = u.role_id
             ORDER BY u.id'
        );
        $usersQuery->execute();
        api_json(['roles' => $rolesQuery->fetchAll(), 'users' => $usersQuery->fetchAll()]);
    }

    api_require_csrf();
    $input = api_read_json();
    $userId = api_positive_id($input['user_id'] ?? null, 'ID користувача');
    $roleId = api_positive_id($input['role_id'] ?? null, 'Роль');
    $rawActive = $input['is_active'] ?? null;
    if ($rawActive === true || $rawActive === 1 || $rawActive === '1') {
        $isActive = 1;
    } elseif ($rawActive === false || $rawActive === 0 || $rawActive === '0') {
        $isActive = 0;
    } else {
        api_json(['error' => 'Статус користувача має бути активним або вимкненим.'], 422);
    }

    $pdo->beginTransaction();
    try {
        $userQuery = $pdo->prepare(
            'SELECT u.id, u.role_id, u.is_active, r.name AS role_name
             FROM users AS u
             INNER JOIN roles AS r ON r.id = u.role_id
             WHERE u.id = :id
             FOR UPDATE'
        );
        $userQuery->execute(['id' => $userId]);
        $target = $userQuery->fetch();
        if (!$target) {
            $pdo->rollBack();
            api_json(['error' => 'Користувача не знайдено.'], 404);
        }

        $roleQuery = $pdo->prepare('SELECT name FROM roles WHERE id = :id');
        $roleQuery->execute(['id' => $roleId]);
        $newRole = $roleQuery->fetchColumn();
        if ($newRole === false) {
            $pdo->rollBack();
            api_json(['error' => 'Роль не знайдено.'], 422);
        }

        $oldActive = (int) $target['is_active'];
        if (
            $userId === (int) $admin['id']
            && ((int) $target['role_id'] !== $roleId || $oldActive !== $isActive)
        ) {
            $pdo->rollBack();
            api_json(['error' => 'Не можна змінювати власну роль або вимикати власний обліковий запис.'], 409);
        }

        if (
            $target['role_name'] === 'admin'
            && $oldActive === 1
            && ($newRole !== 'admin' || $isActive !== 1)
        ) {
            $activeAdminsQuery = $pdo->prepare(
                'SELECT u.id
                 FROM users AS u
                 INNER JOIN roles AS r ON r.id = u.role_id
                 WHERE r.name = \'admin\' AND u.is_active = 1
                 FOR UPDATE'
            );
            $activeAdminsQuery->execute();
            $otherActiveAdmins = array_filter(
                $activeAdminsQuery->fetchAll(PDO::FETCH_COLUMN),
                static fn($id): bool => (int) $id !== $userId
            );
            if ($otherActiveAdmins === []) {
                $pdo->rollBack();
                api_json(['error' => 'Не можна вимкнути або понизити останнього активного адміністратора.'], 409);
            }
        }

        $update = $pdo->prepare(
            'UPDATE users SET role_id = :role_id, is_active = :is_active WHERE id = :id'
        );
        $update->execute([
            'role_id' => $roleId,
            'is_active' => $isActive,
            'id' => $userId,
        ]);
        write_audit_log(
            $pdo,
            (int) $admin['id'],
            'user.updated',
            'user',
            $userId,
            json_encode([
                'old_role' => $target['role_name'],
                'new_role' => $newRole,
                'old_is_active' => $oldActive,
                'new_is_active' => $isActive,
            ], JSON_UNESCAPED_UNICODE)
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    api_json(['success' => true]);
} catch (DomainException $exception) {
    api_json(['error' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_database_error($exception);
}
