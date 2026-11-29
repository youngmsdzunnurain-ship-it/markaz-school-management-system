-- Retire the obsolete Level 4 / Level Four option without deleting linked records.
-- Existing students, attendance, results, releases and archives remain intact.
UPDATE online_class_levels
SET is_active = 0
WHERE LOWER(TRIM(name)) IN ('level 4', 'level four');
