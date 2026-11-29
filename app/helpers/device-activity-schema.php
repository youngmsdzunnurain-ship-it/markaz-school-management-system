<?php
declare(strict_types=1);

/**
 * Ensure the persistent device-usage table exists without issuing DDL on
 * every activity heartbeat. The migration remains the canonical schema.
 */
function ensureDeviceActivitySchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $exists = $pdo->query(
        "SELECT 1
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = 'device_activity_sessions'
         LIMIT 1"
    )->fetchColumn();

    if (!$exists) {
        throw new RuntimeException(
            'Device activity schema is missing. Apply database/migrations/20261109_account_device_activity.sql and the later Online Class extension migration.'
        );
    }
}
