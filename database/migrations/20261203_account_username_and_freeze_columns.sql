-- MARKAZ: account username, profile image and freeze columns used by login, account pages and account freezing.
-- Safe to import more than once (each step checks first) on MySQL and MariaDB, including phpMyAdmin.

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN username VARCHAR(60) NULL AFTER email', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'username');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN is_frozen TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'is_frozen');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN frozen_at DATETIME NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'frozen_at');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN frozen_by BIGINT UNSIGNED NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'frozen_by');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN freeze_reason VARCHAR(255) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'freeze_reason');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD COLUMN profile_image VARCHAR(255) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'profile_image');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE admins ADD UNIQUE KEY uq_admins_username (username)', 'SELECT 1') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'username');
PREPARE markaz_stmt FROM @sql; EXECUTE markaz_stmt; DEALLOCATE PREPARE markaz_stmt;
