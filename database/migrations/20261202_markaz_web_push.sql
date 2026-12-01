CREATE TABLE markaz_push_subscriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 audience_type ENUM('staff','student') NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL,
 endpoint TEXT NOT NULL,
 endpoint_hash CHAR(64) NOT NULL,
 public_key VARCHAR(255) NOT NULL,
 auth_token VARCHAR(255) NOT NULL,
 content_encoding VARCHAR(32) NOT NULL DEFAULT 'aes128gcm',
 user_agent VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_markaz_push_endpoint (endpoint_hash),
 KEY idx_markaz_push_audience (audience_type,account_id)
) ENGINE=InnoDB;
