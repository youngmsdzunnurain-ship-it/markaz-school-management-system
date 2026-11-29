-- Retire the obsolete Level 4 option without deleting any linked records.
-- Existing students, attendance, results, releases and archives remain intact.
UPDATE online_class_levels
SET is_active = 0
WHERE name = 'Level 4' OR LOWER(TRIM(name)) = 'level four';
