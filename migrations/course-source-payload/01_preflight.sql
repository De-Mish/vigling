SELECT '1. courses still on courses_payload_v2 (info)' AS check_name,
  SUM(CASE WHEN `source_payload` LIKE '%courses_payload_v2%' THEN 1 ELSE 0 END) AS v2_rows,
  COUNT(*) AS total_rows
FROM `joomla_vigling_user_courses`;
SELECT '2. sample source_payload keys (info)' AS check_name, `id`, LEFT(`source_payload`, 120) AS preview
FROM `joomla_vigling_user_courses`
ORDER BY `id` DESC
LIMIT 5;