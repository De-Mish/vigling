SELECT '1. course_parts.part_title present (0 before apply, 1 after)' AS check_name, COUNT(*) AS cnt
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_parts' AND COLUMN_NAME='part_title';