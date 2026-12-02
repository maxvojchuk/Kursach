<?php

function write_audit_log(
    PDO $pdo,
    ?int $userId,
    string $action,
    string $entityType,
    ?int $entityId,
    ?string $details = null
): void {
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    if (!is_string($ipAddress) || strlen($ipAddress) > 45) {
        $ipAddress = null;
    }

    $statement = $pdo->prepare(
        'INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address)
         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
    );
    $statement->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $statement->bindValue(':action', $action, PDO::PARAM_STR);
    $statement->bindValue(':entity_type', $entityType, PDO::PARAM_STR);
    $statement->bindValue(':entity_id', $entityId, $entityId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $statement->bindValue(':details', $details, $details === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $statement->bindValue(':ip_address', $ipAddress, $ipAddress === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $statement->execute();
}
