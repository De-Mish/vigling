SELECT '1. duplicate (course_id, part_no) in course_slots (expect no rows)' AS check_name, course_id, part_no, COUNT(*) AS cnt
  FROM `joomla_vigling_course_slots`
 GROUP BY course_id, part_no
HAVING COUNT(*) > 1;
SELECT '2. uniq_course_slot columns (info)' AS check_name, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND INDEX_NAME='uniq_course_slot'
 ORDER BY SEQ_IN_INDEX;
SELECT '3. course_slots.part_no present' AS check_name, COUNT(*) AS cnt
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND COLUMN_NAME='part_no';