UPDATE `joomla_vigling_user_courses` AS `c`
SET `c`.`source_payload` = JSON_OBJECT(
  'id', `c`.`id`,
  'user_id', `c`.`user_id`,
  'category_id', `c`.`category_id`,
  'title', `c`.`title`,
  'description', `c`.`description`,
  'media_path', IFNULL(`c`.`media_path`, ''),
  'price', `c`.`price` + 0,
  'lessons_count', IFNULL(`c`.`lessons_count`, 1),
  'capacity', `c`.`capacity`,
  'booking_mode', `c`.`booking_mode`,
  'is_online', IF(IFNULL(`c`.`is_online`, 0) = 1, CAST('true' AS JSON), CAST('false' AS JSON)),
  'online_url', IFNULL(`c`.`online_url`, ''),
  'parts', COALESCE(
    (
      SELECT JSON_ARRAYAGG(`agg`.`part_json`)
      FROM (
        SELECT JSON_OBJECT(
          'part_no', `p`.`part_no`,
          'duration_min', `p`.`duration_min`,
          'capacity', `p`.`capacity`,
          'part_title', IFNULL(`p`.`part_title`, '')
        ) AS `part_json`
        FROM `joomla_vigling_course_parts` AS `p`
        WHERE `p`.`course_id` = `c`.`id`
        ORDER BY `p`.`part_no`
      ) AS `agg`
    ),
    JSON_EXTRACT(`c`.`source_payload`, '$.item.parts'),
    JSON_EXTRACT(`c`.`source_payload`, '$.parts'),
    JSON_ARRAY()
  ),
  'payload_variant', 'courses_payload_v3'
);
SELECT 'done: course source_payload v3' AS check_name,
  SUM(CASE WHEN `source_payload` LIKE '%courses_payload_v3%' THEN 1 ELSE 0 END) AS v3_rows,
  COUNT(*) AS total_rows
FROM `joomla_vigling_user_courses`;