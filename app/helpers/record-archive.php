<?php

declare(strict_types=1);

/**
 * Mark a core school record as deleted without removing its database row.
 * This intentionally preserves all linked academic and finance history.
 */
function markazArchiveRecord(PDO $db, string $table, int $id, int $actorId): bool
{
    $allowedTables = [
        'students',
        'classes',
        'arabic_classes',
        'subjects',
    ];

    if (!in_array($table, $allowedTables, true) || $id < 1 || $actorId < 1) {
        throw new InvalidArgumentException('Invalid archive request.');
    }

    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }

    try {
        $find = $db->prepare(
            "SELECT id, is_deleted FROM {$table} WHERE id = :id LIMIT 1 FOR UPDATE"
        );
        $find->execute(['id' => $id]);
        $record = $find->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            if ($ownsTransaction) {
                $db->rollBack();
            }
            return false;
        }

        if ((int) $record['is_deleted'] !== 1) {
            $archive = $db->prepare(
                "UPDATE {$table}
                 SET is_deleted = 1,
                     deleted_at = CURRENT_TIMESTAMP,
                     deleted_by = :actor_id
                 WHERE id = :id AND is_deleted = 0"
            );
            $archive->execute([
                'actor_id' => $actorId,
                'id' => $id,
            ]);
        }

        if ($ownsTransaction) {
            $db->commit();
        }

        return true;
    } catch (Throwable $error) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
