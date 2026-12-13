SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_parts' AND COLUMN_NAME='part_title')=0,
  'ALTER TABLE `joomla_vigling_course_parts` ADD COLUMN `part_title` VARCHAR(150) NOT NULL DEFAULT '''' AFTER `capacity`',
  'SELECT ''part_title already present''');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SELECT 'done: course_parts.part_title' AS check_name,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)='joomla_vigling_course_parts' AND COLUMN_NAME='part_title') AS part_title_col;