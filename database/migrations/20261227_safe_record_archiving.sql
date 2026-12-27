-- Safe deletion for core academic records.
-- Records are hidden from operational lists but retained so historical
-- results, attendance, finance records, and foreign-key relationships survive.
ALTER TABLE students
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN deleted_at DATETIME NULL,
    ADD COLUMN deleted_by BIGINT UNSIGNED NULL,
    ADD KEY idx_students_deleted (is_deleted);

ALTER TABLE classes
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN deleted_at DATETIME NULL,
    ADD COLUMN deleted_by BIGINT UNSIGNED NULL,
    ADD KEY idx_classes_deleted (is_deleted);

ALTER TABLE arabic_classes
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN deleted_at DATETIME NULL,
    ADD COLUMN deleted_by BIGINT UNSIGNED NULL,
    ADD KEY idx_arabic_classes_deleted (is_deleted);

ALTER TABLE subjects
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN deleted_at DATETIME NULL,
    ADD COLUMN deleted_by BIGINT UNSIGNED NULL,
    ADD KEY idx_subjects_deleted (is_deleted);
