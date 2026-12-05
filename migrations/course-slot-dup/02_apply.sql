SET @s := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND INDEX_NAME='uniq_course_slot')>0,
  'ALTER TABLE `joomla_vigling_course_slots` DROP INDEX `uniq_course_slot`',
  'SELECT ''uniq_course_slot already dropped''');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND INDEX_NAME='uniq_course_slot')=0
         AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND COLUMN_NAME='part_no')>0,
  'ALTER TABLE `joomla_vigling_course_slots` ADD UNIQUE KEY `uniq_course_slot` (`course_id`, `part_no`)',
  'SELECT ''uniq_course_slot (course_id, part_no) already present or part_no missing''');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SELECT 'done: uniq_course_slot on (course_id, part_no)' AS check_name,
  (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_slots' AND INDEX_NAME='uniq_course_slot' AND NON_UNIQUE=0) AS uniq_course_slot_columns;