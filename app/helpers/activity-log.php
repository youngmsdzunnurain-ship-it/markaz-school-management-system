<?php
declare(strict_types=1);

/**
 * Record a non-sensitive staff action in the shared school activity ledger.
 * Never include passwords, reset tokens, raw marks, photo bytes or private paths
 * in metadata. The schema is provisioned by database/migrations/20261116_markaz_ai_foundation.sql.
 */
function markazRecordActivity(
    PDO $pdo,
    int $accountId,
    string $role,
    string $eventType,
    ?string $entityType = null,
    ?int $entityId = null,
    array $metadata = []
): void {
    $storedAccountId = $accountId > 0 ? $accountId : null;
    if ($storedAccountId !== null) {
        $nameStmt = $pdo->prepare('SELECT name FROM admins WHERE id = ? LIMIT 1');
        $nameStmt->execute([$storedAccountId]);
        $accountName = (string) ($nameStmt->fetchColumn() ?: 'Former MARKAZ account');
    } else {
        $accountName = 'MARKAZ system';
    }

    $encodedMetadata = json_encode(
        $metadata,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if (!is_string($encodedMetadata)) {
        $encodedMetadata = '{}';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO markaz_activity_events
         (account_id, account_name_snapshot, role_snapshot, event_type, entity_type, entity_id, metadata)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $storedAccountId,
        $accountName,
        substr($role, 0, 30),
        substr($eventType, 0, 60),
        $entityType !== null ? substr($entityType, 0, 60) : null,
        $entityId !== null && $entityId > 0 ? $entityId : null,
        $encodedMetadata
    ]);
}

/**
 * Activity logging must not turn a successful school operation into a failed
 * response; failures are recorded in the PHP error log for operator review.
 */
function markazRecordActivitySafely(
    PDO $pdo,
    int $accountId,
    string $role,
    string $eventType,
    ?string $entityType = null,
    ?int $entityId = null,
    array $metadata = []
): void {
    try {
        markazRecordActivity($pdo, $accountId, $role, $eventType, $entityType, $entityId, $metadata);
    } catch (Throwable $error) {
        error_log('MARKAZ activity audit write failed: ' . $error->getMessage());
    }
}
