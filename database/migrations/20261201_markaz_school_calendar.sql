-- MARKAZ School Calendar: private staff events and explicitly published student events.
CREATE TABLE school_calendar_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(190) NOT NULL,
 description TEXT NULL,
 category ENUM('term','exam','test','break','holiday','open_day','meeting','programme','deadline','other') NOT NULL DEFAULT 'other',
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 all_day TINYINT(1) NOT NULL DEFAULT 1,
 audience ENUM('staff','students','everyone') NOT NULL DEFAULT 'staff',
 student_response ENUM('none','acknowledge','rsvp','both') NOT NULL DEFAULT 'none',
 location VARCHAR(190) NULL,
 color VARCHAR(24) NOT NULL DEFAULT '#2563eb',
 is_published TINYINT(1) NOT NULL DEFAULT 1,
 academic_session_id BIGINT UNSIGNED NULL,
 term_id BIGINT UNSIGNED NULL,
 recurrence_rule VARCHAR(120) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_calendar_dates (starts_at,ends_at,is_published),
 KEY idx_calendar_audience (audience,is_published),
 KEY idx_calendar_session (academic_session_id,term_id),
 CONSTRAINT fk_school_calendar_creator FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE RESTRICT,
 CONSTRAINT fk_school_calendar_updater FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL,
 CONSTRAINT chk_school_calendar_range CHECK (ends_at >= starts_at)
) ENGINE=InnoDB;

CREATE TABLE school_calendar_responses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 event_id BIGINT UNSIGNED NOT NULL,
 student_id BIGINT UNSIGNED NOT NULL,
 acknowledged_at DATETIME NULL,
 rsvp_status ENUM('attending','not_attending') NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_calendar_student_response (event_id,student_id),
 KEY idx_calendar_student (student_id,updated_at),
 CONSTRAINT fk_calendar_response_event FOREIGN KEY (event_id) REFERENCES school_calendar_events(id) ON DELETE CASCADE,
 CONSTRAINT fk_calendar_response_student FOREIGN KEY (student_id) REFERENCES online_class_students(id) ON DELETE CASCADE
) ENGINE=InnoDB;
