-- Standalone school activity audit ledger for security-sensitive write actions.
-- Apply once after backing up the database; this does not install or enable AI features.

CREATE TABLE IF NOT EXISTS markaz_activity_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id BIGINT UNSIGNED NULL,
    account_name_snapshot VARCHAR(160) NOT NULL,
    role_snapshot VARCHAR(30) NOT NULL,
    event_type VARCHAR(60) NOT NULL,
    entity_type VARCHAR(60) NULL,
    entity_id BIGINT UNSIGNED NULL,
    metadata JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_markaz_activity_created (created_at),
    KEY idx_markaz_activity_account_created (account_id, created_at),
    KEY idx_markaz_activity_type_created (event_type, created_at),
    CONSTRAINT fk_markaz_activity_account
        FOREIGN KEY (account_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;
