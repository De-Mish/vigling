<?php

namespace Joomla\Plugin\User\Vigling\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper;
use Viglin\Component\Orders\Site\Table\OrderTable;

final class UserCoursesService
{
    public const MAX_LESSONS = 10;

    /**
     * Multi-lesson courses need migrations/course-lessons; without it every course has one lesson.
     */
    public static function lessonsSchemaReady(?DatabaseInterface $db = null): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }

        try {
            $db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
            $courses = array_change_key_case($db->getTableColumns('#__vigling_user_courses', false), CASE_LOWER);
            $slots = array_change_key_case($db->getTableColumns('#__vigling_course_slots', false), CASE_LOWER);
            $bookings = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
            $tables = array_map('strtolower', (array) $db->getTableList());
            $ready = isset($courses['lessons_count'], $slots['part_no'], $bookings['course_part'])
                && in_array(strtolower($db->getPrefix() . 'vigling_course_parts'), $tables, true);
        } catch (\Throwable $e) {
            $ready = false;
        }

        return $ready;
    }

    /**
     * Whether #__vigling_course_slots has part_no (course-lessons apply may run before course_parts exists).
     */
    public static function courseSlotPartNoColumnReady(?DatabaseInterface $db = null): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }

        try {
            $db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
            $slots = array_change_key_case($db->getTableColumns('#__vigling_course_slots', false), CASE_LOWER);
            $ready = isset($slots['part_no']);
        } catch (\Throwable $e) {
            $ready = false;
        }

        return $ready;
    }

    /**
     * ON clause for joining the slot of the first lesson (the one listings and booking buttons use).
     */
    public static function primarySlotJoinOn(DatabaseInterface $db, string $slotAlias = 'slot', string $courseAlias = 'c'): string
    {
        $on = $db->quoteName($slotAlias . '.course_id') . ' = ' . $db->quoteName($courseAlias . '.id')
            . ' AND ' . $db->quoteName($slotAlias . '.is_active') . ' = 1';
        if (self::lessonsSchemaReady($db)) {
            $on .= ' AND ' . $db->quoteName($slotAlias . '.part_no') . ' = 1';
        }

        return $on;
    }

    /**
     * Lessons of each course, numbered from 1. Lesson 1 falls back to the course row for
     * courses saved before the migration.
     *
     * @param array<int, array<string, mixed>> $courseRows rows with id, duration_min, capacity and optional lessons_count / slot_* of lesson 1
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function loadCourseParts(DatabaseInterface $db, array $courseRows, bool $includeLinks = false): array
    {
        $byId = [];
        foreach ($courseRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $byId[$id] = $row;
            }
        }
        if ($byId === []) {
            return [];
        }

        $ready = self::lessonsSchemaReady($db);
        $partRows = [];
        $slotRows = [];
        $bookingCounts = [];
        try {
            $ids = array_keys($byId);
            if ($ready) {
                $partSelect = [$db->quoteName('course_id'), $db->quoteName('part_no'), $db->quoteName('duration_min'), $db->quoteName('capacity')];
                if (self::ensureCoursePartTitleColumn($db)) {
                    $partSelect[] = $db->quoteName('part_title');
                }
                $db->setQuery(
                    $db->getQuery(true)
                        ->select($partSelect)
                        ->from($db->quoteName('#__vigling_course_parts'))
                        ->whereIn($db->quoteName('course_id'), $ids)
                );
                foreach ($db->loadAssocList() ?: [] as $r) {
                    $partRows[(int) $r['course_id']][(int) $r['part_no']] = $r;
                }
                $db->setQuery(
                    $db->getQuery(true)
                        ->select([
                            $db->quoteName('id'),
                            $db->quoteName('course_id'),
                            $db->quoteName('part_no'),
                            $db->quoteName('starts_at_utc'),
                            $db->quoteName('ends_at_utc'),
                            $db->quoteName('capacity_total'),
                        ])
                        ->from($db->quoteName('#__vigling_course_slots'))
                        ->whereIn($db->quoteName('course_id'), $ids)
                        ->where($db->quoteName('is_active') . ' = 1')
                );
                foreach ($db->loadAssocList() ?: [] as $r) {
                    $slotRows[(int) $r['course_id']][(int) $r['part_no']] = $r;
                }
                $db->setQuery(
                    $db->getQuery(true)
                        ->select([$db->quoteName('course_id'), $db->quoteName('course_part'), 'COUNT(*) AS ' . $db->quoteName('cnt')])
                        ->from($db->quoteName('#__vigling_bookings'))
                        ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
                        ->whereIn($db->quoteName('course_id'), $ids)
                        ->group([$db->quoteName('course_id'), $db->quoteName('course_part')])
                );
                foreach ($db->loadAssocList() ?: [] as $r) {
                    $bookingCounts[(int) $r['course_id']][(int) $r['course_part']] = (int) $r['cnt'];
                }
            } else {
                $db->setQuery(
                    $db->getQuery(true)
                        ->select([$db->quoteName('course_id'), 'COUNT(*) AS ' . $db->quoteName('cnt')])
                        ->from($db->quoteName('#__vigling_bookings'))
                        ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
                        ->whereIn($db->quoteName('course_id'), $ids)
                        ->group($db->quoteName('course_id'))
                );
                foreach ($db->loadAssocList() ?: [] as $r) {
                    $bookingCounts[(int) $r['course_id']][1] = (int) $r['cnt'];
                }
            }
        } catch (\Throwable $e) {
            $partRows = [];
            $slotRows = [];
        }

        $result = [];
        foreach ($byId as $id => $row) {
            $lessons = $ready ? max(1, min(self::MAX_LESSONS, (int) ($row['lessons_count'] ?? 1))) : 1;
            $parts = [];
            for ($p = 1; $p <= $lessons; $p++) {
                $stored = $partRows[$id][$p] ?? null;
                $slot = $slotRows[$id][$p] ?? null;
                if ($slot === null && $p === 1 && (int) ($row['slot_id'] ?? 0) > 0) {
                    $slot = [
                        'id' => (int) $row['slot_id'],
                        'starts_at_utc' => (string) ($row['slot_start_utc'] ?? ''),
                        'ends_at_utc' => (string) ($row['slot_end_utc'] ?? ''),
                        'capacity_total' => (int) ($row['slot_capacity_total'] ?? 0),
                    ];
                }
                $parts[$p] = [
                    'part_no' => $p,
                    'duration_min' => max(0, (int) ($stored['duration_min'] ?? ($p === 1 ? ($row['duration_min'] ?? 0) : 0))),
                    'capacity' => max(1, (int) ($stored['capacity'] ?? ($row['capacity'] ?? 1))),
                    'part_title' => trim((string) ($stored['part_title'] ?? '')),
                    'slot_id' => (int) ($slot['id'] ?? 0),
                    'slot_start_utc' => trim((string) ($slot['starts_at_utc'] ?? '')),
                    'slot_end_utc' => trim((string) ($slot['ends_at_utc'] ?? '')),
                    'slot_capacity_total' => max(0, (int) ($slot['capacity_total'] ?? 0)),
                    'booking_count' => (int) ($bookingCounts[$id][$p] ?? 0),
                ];
            }
            $result[$id] = $parts;
        }
        if ($includeLinks) {
            $linksByCourse = CourseLinkService::loadLinks($db, array_keys($byId));
            foreach ($result as $courseId => &$courseParts) {
                foreach ($courseParts as $partNo => &$part) {
                    $part['linked_search'] = $linksByCourse[$courseId][$partNo] ?? null;
                }
                unset($part);
            }
            unset($courseParts);
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getUserCoursesStructured(int $userId): array
    {
        return self::partitionUserCourses($userId)['active'];
    }

    /**
     * Full or finished courses, kept for the profile archive and Repeat.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getUserArchivedCoursesStructured(int $userId): array
    {
        return self::partitionUserCourses($userId)['archived'];
    }

    /**
     * @return array{active: array<int, array<string, mixed>>, archived: array<int, array<string, mixed>>}
     */
    public static function partitionUserCourses(int $userId): array
    {
        $all = $userId > 0 ? (self::getCoursesForUsers([$userId])[$userId] ?? []) : [];
        $active = [];
        $archived = [];
        foreach ($all as $item) {
            if (self::isArchivedOffer($item)) {
                $archived[] = $item;
            } else {
                $active[] = $item;
            }
        }

        return ['active' => $active, 'archived' => $archived];
    }

    /**
     * A course leaves the active list when every seat is taken or its fixed time has ended.
     *
     * @param array<string, mixed> $item
     */
    public static function isArchivedOffer(array $item): bool
    {
        $mode = self::normalizeBookingMode((string) ($item['booking_mode'] ?? 'free'));
        $capacity = max(1, (int) ($item['capacity'] ?? 1));
        if ($mode === 'fixed') {
            $slotCapacity = (int) ($item['slot_capacity_total'] ?? 0);
            if ($slotCapacity > 0) {
                $capacity = min($capacity, $slotCapacity);
            }
        }
        if (max(0, (int) ($item['booking_count'] ?? 0)) >= $capacity) {
            return true;
        }
        if ($mode !== 'fixed') {
            return false;
        }

        $endRaw = trim((string) ($item['slot_end_last_utc'] ?? $item['slot_end_utc'] ?? ''));
        try {
            if ($endRaw !== '') {
                $end = new \DateTimeImmutable($endRaw, new \DateTimeZone('UTC'));
            } else {
                $startRaw = trim((string) ($item['slot_start_utc'] ?? ''));
                if ($startRaw === '') {
                    return false;
                }
                $start = new \DateTimeImmutable($startRaw, new \DateTimeZone('UTC'));
                $end = $start->modify('+' . max(0, (int) ($item['duration_min'] ?? 0)) . ' minutes');
            }
        } catch (\Throwable $e) {
            return false;
        }

        return $end < new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getUserCourseForRepeat(int $userId, int $courseId): ?array
    {
        if ($userId <= 0 || $courseId <= 0) {
            return null;
        }
        foreach (self::getCoursesForUsers([$userId])[$userId] ?? [] as $course) {
            if ((int) ($course['id'] ?? 0) !== $courseId) {
                continue;
            }
            $course['id'] = 0;
            $course['booking_count'] = 0;
            foreach ((array) ($course['parts'] ?? []) as $partNo => $part) {
                $course['parts'][$partNo]['booking_count'] = 0;
                $course['parts'][$partNo]['slot_id'] = 0;
            }

            return $course;
        }

        return null;
    }

    public static function activeListWhereSql(DatabaseInterface $db, string $alias = 'c', string $slotAlias = 'slot'): string
    {
        return self::buildActiveListWhereSql($db, $alias, $slotAlias, 'course', 'course_id');
    }

    private static function buildActiveListWhereSql(DatabaseInterface $db, string $alias, string $slotAlias, string $bookingKind, string $idColumn): string
    {
        $booked = '(SELECT COUNT(DISTINCT ' . $db->quoteName('user_id') . ') FROM ' . $db->quoteName('#__vigling_bookings')
            . ' WHERE ' . $db->quoteName('booking_kind') . ' = ' . $db->quote($bookingKind)
            . ' AND ' . $db->quoteName($idColumn) . ' = ' . $db->quoteName($alias) . '.' . $db->quoteName('id') . ')';
        $capacity = 'CASE WHEN ' . $db->quoteName($alias) . '.' . $db->quoteName('booking_mode') . ' = ' . $db->quote('fixed')
            . ' AND ' . $db->quoteName($slotAlias) . '.' . $db->quoteName('capacity_total') . ' > 0 THEN LEAST('
            . $db->quoteName($slotAlias) . '.' . $db->quoteName('capacity_total') . ', '
            . $db->quoteName($alias) . '.' . $db->quoteName('capacity') . ')'
            . ' ELSE ' . $db->quoteName($alias) . '.' . $db->quoteName('capacity') . ' END';
        $endExpr = 'COALESCE(' . $db->quoteName($slotAlias) . '.' . $db->quoteName('ends_at_utc')
            . ', DATE_ADD(' . $db->quoteName($slotAlias) . '.' . $db->quoteName('starts_at_utc')
            . ', INTERVAL ' . $db->quoteName($alias) . '.' . $db->quoteName('duration_min') . ' MINUTE))';
        $notPast = '(' . $db->quoteName($alias) . '.' . $db->quoteName('booking_mode') . ' <> ' . $db->quote('fixed')
            . ' OR ' . $db->quoteName($slotAlias) . '.' . $db->quoteName('starts_at_utc') . ' IS NULL OR ' . $endExpr . ' >= UTC_TIMESTAMP())';

        return '(' . $booked . ' < ' . $capacity . ' AND ' . $notPast . ')';
    }

    /**
     * @param array<int> $userIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function getCoursesForUsers(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }

        $hasConcurrent = false;
        $partsByCourse = [];
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $hasConcurrent = self::ensureConcurrentParticipantsColumn($db);
            $select = [
                    $db->quoteName('c.id'),
                    $db->quoteName('c.user_id'),
                    $db->quoteName('c.category_id'),
                    $db->quoteName('cat.title', 'category_title'),
                    $db->quoteName('c.title'),
                    $db->quoteName('c.description'),
                    $db->quoteName('c.media_path'),
                    $db->quoteName('c.price'),
                    $db->quoteName('c.duration_min'),
                    $db->quoteName('c.capacity'),
                    $db->quoteName('c.booking_mode'),
                    $db->quoteName('c.is_active'),
                    '(SELECT COUNT(DISTINCT ' . $db->quoteName('user_id') . ') FROM ' . $db->quoteName('#__vigling_bookings') .
                        ' WHERE ' . $db->quoteName('booking_kind') . ' = ' . $db->quote('course') .
                        ' AND ' . $db->quoteName('course_id') . ' = ' . $db->quoteName('c.id') . ') AS ' . $db->quoteName('booking_count'),
                    $db->quoteName('slot.id', 'slot_id'),
                    $db->quoteName('slot.starts_at_utc'),
                    $db->quoteName('slot.ends_at_utc'),
                    $db->quoteName('slot.capacity_total'),
            ];
            if ($hasConcurrent) {
                $select[] = $db->quoteName('c.concurrent_participants');
            }
            if (self::lessonsSchemaReady($db)) {
                $select[] = $db->quoteName('c.lessons_count');
            }
            if (CourseLinkService::schemaReady($db)) {
                $select[] = $db->quoteName('c.is_online');
                $select[] = $db->quoteName('c.online_url');
            }
            $query = $db->getQuery(true)
                ->select($select)
                ->from($db->quoteName('#__vigling_user_courses', 'c'))
                ->join('LEFT', $db->quoteName('#__categories', 'cat') . ' ON ' . $db->quoteName('cat.id') . ' = ' . $db->quoteName('c.category_id'))
                ->join('LEFT', $db->quoteName('#__vigling_course_slots', 'slot') . ' ON ' . self::primarySlotJoinOn($db))
                ->whereIn($db->quoteName('c.user_id'), $ids)
                ->where($db->quoteName('c.is_active') . ' = 1')
                ->order($db->quoteName('c.updated_at') . ' DESC');
            $db->setQuery($query);
            $rows = $db->loadAssocList() ?: [];
            $partsByCourse = self::loadCourseParts($db, array_map(static function (array $row): array {
                return [
                    'id' => (int) ($row['id'] ?? 0),
                    'lessons_count' => (int) ($row['lessons_count'] ?? 1),
                    'duration_min' => (int) ($row['duration_min'] ?? 0),
                    'capacity' => (int) ($row['capacity'] ?? 1),
                    'slot_id' => (int) ($row['slot_id'] ?? 0),
                    'slot_start_utc' => (string) ($row['starts_at_utc'] ?? ''),
                    'slot_end_utc' => (string) ($row['ends_at_utc'] ?? ''),
                    'slot_capacity_total' => (int) ($row['capacity_total'] ?? 0),
                ];
            }, $rows));
        } catch (\Throwable $e) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }
            $parts = $partsByCourse[(int) ($row['id'] ?? 0)] ?? [];
            $lastEnd = '';
            foreach ($parts as $part) {
                if ((string) $part['slot_end_utc'] !== '' && strcmp((string) $part['slot_end_utc'], $lastEnd) > 0) {
                    $lastEnd = (string) $part['slot_end_utc'];
                }
            }

            $result[$userId][] = [
                'id' => (int) ($row['id'] ?? 0),
                'user_id' => $userId,
                'category_id' => (int) ($row['category_id'] ?? 0),
                'category_title' => trim((string) ($row['category_title'] ?? '')),
                'title' => trim((string) ($row['title'] ?? $row['description'] ?? '')),
                'description' => trim((string) ($row['description'] ?? '')),
                'media_path' => trim((string) ($row['media_path'] ?? '')),
                'price' => self::toInt($row['price'] ?? 0),
                'duration_min' => self::toInt($row['duration_min'] ?? 0),
                'capacity' => max(1, self::toInt($row['capacity'] ?? 1)),
                'concurrent_participants' => self::normalizeConcurrentParticipants(
                    $hasConcurrent ? ($row['concurrent_participants'] ?? 1) : 1,
                    max(1, self::toInt($row['capacity'] ?? 1)),
                    self::normalizeBookingMode((string) ($row['booking_mode'] ?? 'free'))
                ),
                'booking_mode' => self::normalizeBookingMode((string) ($row['booking_mode'] ?? 'free')),
                'is_online' => !empty($row['is_online']),
                'online_url' => trim((string) ($row['online_url'] ?? '')),
                'booking_count' => max(0, self::toInt($row['booking_count'] ?? 0)),
                'slot_id' => (int) ($row['slot_id'] ?? 0),
                'slot_start_utc' => trim((string) ($row['starts_at_utc'] ?? '')),
                'slot_end_utc' => trim((string) ($row['ends_at_utc'] ?? '')),
                'slot_end_last_utc' => $lastEnd !== '' ? $lastEnd : trim((string) ($row['ends_at_utc'] ?? '')),
                'slot_capacity_total' => max(0, self::toInt($row['capacity_total'] ?? 0)),
                'lessons_count' => max(1, count($parts)),
                'parts' => $parts,
            ];
        }

        return $result;
    }

    public static function syncUserCoursesPayloadToTables(DatabaseInterface $db, int $userId, string $payloadJson): void
    {
        self::ensureOrderTableLoaded();
        self::ensureConcurrentParticipantsColumn($db);

        $payloadJson = trim($payloadJson);
        if ($payloadJson === '') {
            return;
        }
        $decoded = json_decode($payloadJson, true);
        if (!is_array($decoded) || !isset($decoded['items']) || !is_array($decoded['items'])) {
            return;
        }
        $payload = $decoded['items'];

        $existingCourses = self::loadExistingCoursesForSync($db, $userId);
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $orderTable = new OrderTable($db, $dispatcher);

        $seenExistingIds = [];

        foreach ($payload as $item) {
            if (!is_array($item)) {
                continue;
            }

            $normalized = self::normalizePayloadItem($item);
            if ($normalized === null) {
                continue;
            }
            $normalized = self::fillFixedSlotUtcFromLocal($normalized, $userId);

            $courseId = (int) ($normalized['id'] ?? 0);
            if ($courseId > 0 && isset($existingCourses[$courseId])) {
                self::updateExistingCourse($db, $userId, $courseId, $normalized, $existingCourses[$courseId], $orderTable);
                $seenExistingIds[$courseId] = true;
                continue;
            }

            self::insertNewCourse($db, $userId, $normalized);
        }

        foreach ($existingCourses as $courseId => $courseInfo) {
            if (isset($seenExistingIds[$courseId])) {
                continue;
            }
            if (self::isArchivedOffer($courseInfo)) {
                continue;
            }
            self::deleteCourseWithBookings($db, $userId, (int) $courseId, $orderTable);
        }
    }

    private static function ensureOrderTableLoaded(): void
    {
        if (class_exists(OrderTable::class)) {
            return;
        }

        $path = JPATH_ROOT . '/components/com_orders/src/Table/OrderTable.php';
        if (is_file($path)) {
            require_once $path;
        }
    }

    private static function requireScheduleTimes(): void
    {
        if (function_exists('vigling_profile_times_by_day')) {
            return;
        }
        $file = (defined('JPATH_THEMES') ? JPATH_THEMES : JPATH_ROOT . '/templates') . '/ryba/html/com_users/profile/schedule_times.php';
        if (is_file($file)) {
            require_once $file;
        }
    }

    private static function loadWorkScheduleHelper(): bool
    {
        $class = \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class;
        if (class_exists($class, false)) {
            return true;
        }
        $themes = defined('JPATH_THEMES') ? JPATH_THEMES : JPATH_ROOT . '/templates';
        foreach ([
            JPATH_PLUGINS . '/user/vigling/src/Helper/WorkScheduleHelper.php',
            $themes . '/ryba/helpers/offline.php',
            $themes . '/ryba/helpers/WorkScheduleHelper.php',
        ] as $file) {
            if (!is_file($file)) {
                continue;
            }
            require_once $file;
            if (class_exists($class, false)) {
                break;
            }
        }

        return class_exists($class, false);
    }

    public static function ensureCoursePartTitleColumn(?DatabaseInterface $db = null): bool
    {
        static $ensured = null;
        if ($ensured !== null) {
            return $ensured;
        }

        try {
            $db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
            if (!self::lessonsSchemaReady($db)) {
                $ensured = false;

                return false;
            }
            $columns = array_change_key_case($db->getTableColumns('#__vigling_course_parts', false), CASE_LOWER);
            if (isset($columns['part_title'])) {
                $ensured = true;

                return true;
            }
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName('#__vigling_course_parts')
                . ' ADD COLUMN ' . $db->quoteName('part_title') . ' VARCHAR(150) NOT NULL DEFAULT ' . $db->quote('')
                . ' AFTER ' . $db->quoteName('capacity')
            )->execute();
            $ensured = true;

            return true;
        } catch (\Throwable $e) {
            $ensured = false;

            return false;
        }
    }

    public static function ensureConcurrentParticipantsColumn(?DatabaseInterface $db = null): bool
    {
        static $ensured = null;
        if ($ensured !== null) {
            return $ensured;
        }

        try {
            $db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
            $columns = array_change_key_case($db->getTableColumns('#__vigling_user_courses', false), CASE_LOWER);
            if (isset($columns['concurrent_participants'])) {
                $ensured = true;

                return true;
            }
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName('#__vigling_user_courses')
                . ' ADD COLUMN ' . $db->quoteName('concurrent_participants') . ' INT UNSIGNED NOT NULL DEFAULT 1'
                . ' AFTER ' . $db->quoteName('capacity')
            )->execute();
            $ensured = true;

            return true;
        } catch (\Throwable $e) {
            $ensured = false;

            return false;
        }
    }

    private static function normalizeBookingMode(string $mode): string
    {
        $mode = trim($mode);
        return $mode === 'fixed' ? 'fixed' : 'free';
    }

    private static function normalizeConcurrentParticipants($value, int $capacity, string $bookingMode = 'free'): int
    {
        $capacity = max(1, $capacity);
        $n = (int) $value;
        if ($n < 1) {
            $n = 1;
        }

        return min($capacity, $n);
    }

    private static function normalizeLocalDateTime(string $value): string
    {
        self::requireScheduleTimes();
        if (self::loadWorkScheduleHelper()) {
            return \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::snapToQuarterHour($value);
        }
        if (function_exists('vigling_profile_snap_to_quarter_hour')) {
            return vigling_profile_snap_to_quarter_hour($value);
        }

        return trim(str_replace('T', ' ', $value));
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>|null
     */
    private static function normalizePayloadItem(array $item): ?array
    {
        $categoryId = (int) ($item['category_id'] ?? 0);
        $title = trim((string) ($item['title'] ?? $item['description'] ?? ''));
        $description = self::truncateText(trim((string) ($item['description'] ?? '')), 150);
        $mediaPath = trim((string) ($item['media_path'] ?? ''));
        $price = self::parsePrice($item['price'] ?? 0);
        $durationMin = max(0, (int) ($item['duration_min'] ?? 0));
        $capacity = max(1, (int) ($item['capacity'] ?? 1));
        $bookingMode = self::normalizeBookingMode((string) ($item['booking_mode'] ?? 'free'));
        $isOnline = !empty($item['is_online']);
        $onlineUrl = self::normalizeOnlineUrl((string) ($item['online_url'] ?? ''));
        if ($isOnline && $onlineUrl === '') {
            throw new \RuntimeException('Для онлайн-курса укажите корректную ссылку, начинающуюся с http:// или https://.');
        }
        $concurrent = self::normalizeConcurrentParticipants(
            $item['concurrent_participants'] ?? $item['concurrentParticipants'] ?? 1,
            $capacity,
            $bookingMode
        );
        $slotStartUtc = self::normalizeUtcDateTime((string) ($item['slot_start_utc'] ?? ''));
        $slotStartLocal = self::normalizeLocalDateTime((string) ($item['slot_start_local'] ?? ''));

        $lessonsCount = max(1, min(self::MAX_LESSONS, (int) ($item['lessons_count'] ?? 1)));
        if ($lessonsCount > 1 && !self::lessonsSchemaReady()) {
            self::warn('Курс "' . $title . '" сохранён с одним занятием: несколько занятий станут доступны после обновления базы данных.');
            $lessonsCount = 1;
        }
        $rawParts = isset($item['parts']) && is_array($item['parts']) ? array_values($item['parts']) : [];
        $parts = [];
        for ($i = 0; $i < $lessonsCount; $i++) {
            $raw = isset($rawParts[$i]) && is_array($rawParts[$i]) ? $rawParts[$i] : ($i === 0 ? $item : []);
            $partDuration = max(0, (int) ($raw['duration_min'] ?? 0));
            if ($partDuration <= 0) {
                return null;
            }
            $parts[$i + 1] = [
                'part_no' => $i + 1,
                'duration_min' => $partDuration,
                'capacity' => $capacity,
                'part_title' => self::truncateText(trim((string) ($raw['part_title'] ?? '')), 150),
                'slot_start_utc' => $bookingMode === 'fixed' ? self::normalizeUtcDateTime((string) ($raw['slot_start_utc'] ?? '')) : '',
                'slot_start_local' => $bookingMode === 'fixed' ? self::normalizeLocalDateTime((string) ($raw['slot_start_local'] ?? '')) : '',
                'linked_search' => is_array($raw['linked_search'] ?? null) ? $raw['linked_search'] : [],
            ];
        }
        if ($parts !== []) {
            $durationMin = (int) $parts[1]['duration_min'];
            $slotStartUtc = (string) $parts[1]['slot_start_utc'];
            $slotStartLocal = (string) $parts[1]['slot_start_local'];
            $concurrent = self::normalizeConcurrentParticipants($concurrent, $capacity, $bookingMode);
        }

        if ($categoryId <= 0 || $title === '' || $durationMin <= 0) {
            return null;
        }

        return [
            'id' => (int) ($item['id'] ?? 0),
            'category_id' => $categoryId,
            'title' => $title,
            'description' => $description,
            'media_path' => $mediaPath,
            'price' => $price,
            'duration_min' => $durationMin,
            'capacity' => $capacity,
            'concurrent_participants' => $concurrent,
            'booking_mode' => $bookingMode,
            'is_online' => $isOnline,
            'online_url' => $isOnline ? $onlineUrl : '',
            'slot_start_utc' => $bookingMode === 'fixed' ? $slotStartUtc : '',
            'slot_start_local' => $bookingMode === 'fixed' ? $slotStartLocal : '',
            'lessons_count' => $lessonsCount,
            'parts' => $parts,
        ];
    }

    /**
     * @param array<int, array<string,mixed>> $parts
     */
    private static function saveCourseParts(DatabaseInterface $db, int $courseId, array $parts): void
    {
        if ($courseId <= 0 || !self::lessonsSchemaReady($db)) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__vigling_user_courses'))
                ->set($db->quoteName('lessons_count') . ' = ' . max(1, count($parts)))
                ->where($db->quoteName('id') . ' = ' . $courseId)
        )->execute();

        $hasPartTitle = self::ensureCoursePartTitleColumn($db);
        foreach ($parts as $partNo => $part) {
            $columns = [
                $db->quoteName('course_id'),
                $db->quoteName('part_no'),
                $db->quoteName('duration_min'),
                $db->quoteName('capacity'),
            ];
            $values = [
                (string) $courseId,
                (string) (int) $partNo,
                (string) (int) $part['duration_min'],
                (string) (int) $part['capacity'],
            ];
            $updates = [
                $db->quoteName('duration_min') . ' = VALUES(' . $db->quoteName('duration_min') . ')',
                $db->quoteName('capacity') . ' = VALUES(' . $db->quoteName('capacity') . ')',
            ];
            if ($hasPartTitle) {
                $columns[] = $db->quoteName('part_title');
                $values[] = $db->quote((string) ($part['part_title'] ?? ''));
                $updates[] = $db->quoteName('part_title') . ' = VALUES(' . $db->quoteName('part_title') . ')';
            }
            $db->setQuery(
                'INSERT INTO ' . $db->quoteName('#__vigling_course_parts')
                . ' (' . implode(', ', $columns) . ')'
                . ' VALUES (' . implode(', ', $values) . ')'
                . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)
            )->execute();
        }

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__vigling_course_parts'))
                ->where($db->quoteName('course_id') . ' = ' . $courseId)
                ->where($db->quoteName('part_no') . ' > ' . max(1, count($parts)))
        )->execute();
    }

    /**
     * Lessons of a fixed course follow each other: lesson N starts after lesson N-1 ends.
     *
     * @param array<int, array<string,mixed>> $parts
     */
    private static function assertFixedPartsInOrder(array $parts, string $title): void
    {
        $prevEnd = null;
        foreach ($parts as $partNo => $part) {
            $startRaw = (string) ($part['slot_start_utc'] ?? '');
            if ($startRaw === '') {
                throw new \RuntimeException('Курс "' . $title . '": укажите дату и время занятия ' . (int) $partNo . '.');
            }
            $start = new \DateTimeImmutable($startRaw, new \DateTimeZone('UTC'));
            if ($prevEnd !== null && $start < $prevEnd) {
                throw new \RuntimeException('Курс "' . $title . '": занятие ' . (int) $partNo . ' должно начинаться после окончания занятия ' . ((int) $partNo - 1) . '.');
            }
            $prevEnd = $start->modify('+' . max(15, (int) ($part['duration_min'] ?? 0)) . ' minutes');
        }
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    private static function loadExistingCoursesForSync(DatabaseInterface $db, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $hasConcurrent = self::ensureConcurrentParticipantsColumn($db);
        $select = [
                $db->quoteName('c.id'),
                $db->quoteName('c.user_id'),
                $db->quoteName('c.category_id'),
                $db->quoteName('c.title'),
                $db->quoteName('c.description'),
                $db->quoteName('c.media_path'),
                $db->quoteName('c.price'),
                $db->quoteName('c.duration_min'),
                $db->quoteName('c.capacity'),
                $db->quoteName('c.booking_mode'),
                $db->quoteName('slot.id', 'slot_id'),
                $db->quoteName('slot.starts_at_utc', 'slot_start_utc'),
                $db->quoteName('slot.ends_at_utc', 'slot_end_utc'),
                $db->quoteName('slot.capacity_total', 'slot_capacity_total'),
        ];
        if ($hasConcurrent) {
            $select[] = $db->quoteName('c.concurrent_participants');
        }
        if (self::lessonsSchemaReady($db)) {
            $select[] = $db->quoteName('c.lessons_count');
        }
        if (CourseLinkService::schemaReady($db)) {
            $select[] = $db->quoteName('c.is_online');
            $select[] = $db->quoteName('c.online_url');
        }
        $query = $db->getQuery(true)
            ->select($select)
            ->from($db->quoteName('#__vigling_user_courses', 'c'))
            ->join('LEFT', $db->quoteName('#__vigling_course_slots', 'slot') . ' ON ' . self::primarySlotJoinOn($db))
            ->where($db->quoteName('c.user_id') . ' = ' . (int) $userId);
        $db->setQuery($query);
        $rows = $db->loadAssocList() ?: [];
        $partsByCourse = self::loadCourseParts($db, $rows, true);

        $result = [];
        foreach ($rows as $row) {
            $courseId = (int) ($row['id'] ?? 0);
            if ($courseId <= 0) {
                continue;
            }
            $slotId = (int) ($row['slot_id'] ?? 0);
            $result[$courseId] = [
                'id' => $courseId,
                'category_id' => (int) ($row['category_id'] ?? 0),
                'title' => trim((string) ($row['title'] ?? '')),
                'description' => trim((string) ($row['description'] ?? '')),
                'media_path' => trim((string) ($row['media_path'] ?? '')),
                'price' => self::parsePrice($row['price'] ?? 0),
                'duration_min' => (int) ($row['duration_min'] ?? 0),
                'capacity' => max(1, (int) ($row['capacity'] ?? 1)),
                'concurrent_participants' => self::normalizeConcurrentParticipants(
                    $hasConcurrent ? ($row['concurrent_participants'] ?? 1) : 1,
                    max(1, (int) ($row['capacity'] ?? 1))
                ),
                'booking_mode' => self::normalizeBookingMode((string) ($row['booking_mode'] ?? 'free')),
                'is_online' => !empty($row['is_online']),
                'online_url' => trim((string) ($row['online_url'] ?? '')),
                'slot_id' => $slotId,
                'slot_start_utc' => trim((string) ($row['slot_start_utc'] ?? '')),
                'slot_end_utc' => trim((string) ($row['slot_end_utc'] ?? '')),
                'slot_capacity_total' => max(0, (int) ($row['slot_capacity_total'] ?? 0)),
                'booking_count' => self::countCourseBookings($db, $courseId, $slotId),
                'lessons_count' => max(1, count($partsByCourse[$courseId] ?? [])),
                'parts' => $partsByCourse[$courseId] ?? [],
            ];
            $lastEnd = '';
            foreach ($result[$courseId]['parts'] as $part) {
                if ((string) $part['slot_end_utc'] !== '' && strcmp((string) $part['slot_end_utc'], $lastEnd) > 0) {
                    $lastEnd = (string) $part['slot_end_utc'];
                }
            }
            $result[$courseId]['slot_end_last_utc'] = $lastEnd !== '' ? $lastEnd : $result[$courseId]['slot_end_utc'];
        }

        return $result;
    }

    /**
     * @param array<string,mixed> $normalized
     */
    private static function insertNewCourse(DatabaseInterface $db, int $userId, array $normalized): void
    {
        $parts = (array) ($normalized['parts'] ?? []);
        if ((string) $normalized['booking_mode'] === 'fixed' && count($parts) > 1) {
            self::assertFixedPartsInOrder($parts, (string) $normalized['title']);
        }
        $courseLinks = CourseLinkService::normalizeLinks($db, $userId, self::linksFromParts($parts), max(1, count($parts)));

        $columns = [
            $db->quoteName('user_id'),
            $db->quoteName('category_id'),
            $db->quoteName('title'),
            $db->quoteName('description'),
            $db->quoteName('media_path'),
            $db->quoteName('price'),
            $db->quoteName('duration_min'),
            $db->quoteName('capacity'),
            $db->quoteName('booking_mode'),
            $db->quoteName('is_active'),
            $db->quoteName('source_payload'),
        ];

        $values = [
            (string) $userId,
            (string) $normalized['category_id'],
            $db->quote((string) $normalized['title']),
            $db->quote((string) $normalized['description']),
            (string) $normalized['media_path'] !== '' ? $db->quote((string) $normalized['media_path']) : 'NULL',
            $db->quote(number_format((float) $normalized['price'], 2, '.', '')),
            (string) $normalized['duration_min'],
            (string) $normalized['capacity'],
            $db->quote((string) $normalized['booking_mode']),
            '1',
            $db->quote('{}'),
        ];
        if (self::ensureConcurrentParticipantsColumn($db)) {
            array_splice($columns, 8, 0, [$db->quoteName('concurrent_participants')]);
            array_splice($values, 8, 0, [(string) (int) ($normalized['concurrent_participants'] ?? 1)]);
        }
        if (CourseLinkService::schemaReady($db)) {
            $columns[] = $db->quoteName('is_online');
            $values[] = !empty($normalized['is_online']) ? '1' : '0';
            $columns[] = $db->quoteName('online_url');
            $values[] = (string) ($normalized['online_url'] ?? '') !== '' ? $db->quote((string) $normalized['online_url']) : 'NULL';
        }

        $query = $db->getQuery(true)
            ->insert($db->quoteName('#__vigling_user_courses'))
            ->columns($columns)
            ->values(implode(', ', $values));
        $db->setQuery($query)->execute();

        $courseId = (int) $db->insertid();
        if ($courseId <= 0) {
            return;
        }

        self::saveCourseParts($db, $courseId, $parts);
        CourseLinkService::saveLinks($db, $courseId, $courseLinks);

        if ((string) $normalized['booking_mode'] === 'fixed') {
            if ($parts === []) {
                self::upsertCourseSlot($db, $courseId, $userId, 0, (string) $normalized['slot_start_utc'], (int) $normalized['duration_min'], (int) $normalized['capacity'], 0, null, (string) $normalized['slot_start_local'], 1, (int) ($courseLinks[1]['search_slot_id'] ?? 0));
            } else {
                foreach ($parts as $partNo => $part) {
                    self::upsertCourseSlot($db, $courseId, $userId, 0, (string) $part['slot_start_utc'], (int) $part['duration_min'], (int) $part['capacity'], 0, null, (string) $part['slot_start_local'], (int) $partNo, (int) ($courseLinks[$partNo]['search_slot_id'] ?? 0));
                }
            }
        }

        $normalized['lessons_count'] = max(1, count($parts));
        self::persistCourseSourcePayload($db, $courseId, $userId, $normalized, $parts);
    }

    /**
     * @param array<int, array<string,mixed>> $parts
     * @return array<int, array<string,mixed>>
     */
    private static function linksFromParts(array $parts): array
    {
        $links = [];
        foreach ($parts as $partNo => $part) {
            $link = $part['linked_search'] ?? null;
            if (is_array($link) && (int) ($link['search_id'] ?? 0) > 0) {
                $links[(int) $partNo] = $link + ['part_no' => (int) $partNo];
            }
        }
        return $links;
    }

    private static function normalizeOnlineUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 2048 || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return '';
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $value : '';
    }

    /**
     * @param array<int, array<string,mixed>> $parts
     * @return array<int, array<string,mixed>>
     */
    private static function partsForPayload(array $parts): array
    {
        $out = [];
        foreach ($parts as $partNo => $part) {
            $out[] = [
                'part_no' => (int) $partNo,
                'duration_min' => (int) ($part['duration_min'] ?? 0),
                'capacity' => (int) ($part['capacity'] ?? 1),
                'part_title' => (string) ($part['part_title'] ?? ''),
                'linked_search' => is_array($part['linked_search'] ?? null) ? $part['linked_search'] : null,
            ];
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $normalized
     * @param array<int, array<string,mixed>> $parts
     * @return array<string,mixed>
     */
    private static function buildCourseSourcePayload(int $courseId, int $userId, array $normalized, array $parts): array
    {
        return [
            'id' => $courseId,
            'user_id' => $userId,
            'category_id' => (int) ($normalized['category_id'] ?? 0),
            'title' => (string) ($normalized['title'] ?? ''),
            'description' => (string) ($normalized['description'] ?? ''),
            'media_path' => (string) ($normalized['media_path'] ?? ''),
            'price' => (float) ($normalized['price'] ?? 0),
            'lessons_count' => max(1, (int) ($normalized['lessons_count'] ?? count($parts))),
            'capacity' => (int) ($normalized['capacity'] ?? 1),
            'booking_mode' => self::normalizeBookingMode((string) ($normalized['booking_mode'] ?? 'free')),
            'is_online' => !empty($normalized['is_online']),
            'online_url' => (string) ($normalized['online_url'] ?? ''),
            'parts' => self::partsForPayload($parts),
            'payload_variant' => 'courses_payload_v3',
        ];
    }

    /**
     * @param array<string,mixed> $normalized
     * @param array<int, array<string,mixed>> $parts
     */
    private static function encodeCourseSourcePayload(int $courseId, int $userId, array $normalized, array $parts): string
    {
        return json_encode(
            self::buildCourseSourcePayload($courseId, $userId, $normalized, $parts),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * @param array<string,mixed> $normalized
     * @param array<int, array<string,mixed>> $parts
     */
    private static function persistCourseSourcePayload(DatabaseInterface $db, int $courseId, int $userId, array $normalized, array $parts): void
    {
        if ($courseId <= 0 || $userId <= 0) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__vigling_user_courses'))
                ->set($db->quoteName('source_payload') . ' = ' . $db->quote(self::encodeCourseSourcePayload($courseId, $userId, $normalized, $parts)))
                ->where($db->quoteName('id') . ' = ' . $courseId)
                ->where($db->quoteName('user_id') . ' = ' . $userId)
        )->execute();
    }

    /**
     * @param array<string,mixed> $normalized
     * @param array<string,mixed> $existing
     */
    private static function updateExistingCourse(DatabaseInterface $db, int $userId, int $courseId, array $normalized, array $existing, OrderTable $orderTable): void
    {
        $bookingCount = (int) ($existing['booking_count'] ?? 0);
        $requestedMode = (string) $normalized['booking_mode'];
        $existingMode = (string) ($existing['booking_mode'] ?? 'free');
        $title = (string) ($existing['title'] ?? '');
        $parts = (array) ($normalized['parts'] ?? []);
        $existingParts = (array) ($existing['parts'] ?? []);

        if ($bookingCount > 0 && $existingParts !== [] && count($parts) !== count($existingParts)) {
            self::warn('Количество занятий курса "' . $title . '" не изменено: на курс уже записаны участники.');
            $kept = [];
            foreach ($existingParts as $partNo => $existingPart) {
                $kept[$partNo] = $parts[$partNo] ?? [
                    'part_no' => (int) $partNo,
                    'duration_min' => (int) $existingPart['duration_min'],
                    'capacity' => (int) $existingPart['capacity'],
                    'part_title' => (string) ($existingPart['part_title'] ?? ''),
                    'slot_start_utc' => $existingMode === 'fixed' ? (string) $existingPart['slot_start_utc'] : '',
                    'slot_start_local' => '',
                ];
            }
            $parts = $kept;
        }

        if ($bookingCount > 0 && $existingMode === 'free' && $requestedMode === 'fixed') {
            self::warn('Нельзя перевести курс "' . $title . '" в fixed-режим, пока на него уже есть записи.');
            $requestedMode = 'free';
            $normalized['booking_mode'] = 'free';
            $normalized['slot_start_utc'] = '';
            foreach ($parts as $partNo => $part) {
                $parts[$partNo]['slot_start_utc'] = '';
                $parts[$partNo]['slot_start_local'] = '';
            }
        }

        $multi = count($parts) > 1;
        $maxPartBookings = 0;
        foreach ($parts as $partNo => $part) {
            $existingPart = $existingParts[$partNo] ?? null;
            $partBookings = (int) ($existingPart['booking_count'] ?? 0);
            $maxPartBookings = max($maxPartBookings, $partBookings);
            if ($partBookings > 0 && $existingMode === 'fixed' && $existingPart !== null && (int) $part['duration_min'] !== (int) $existingPart['duration_min']) {
                self::warn($multi
                    ? 'Длительность занятия ' . (int) $partNo . ' курса "' . $title . '" не изменена: на занятие уже записаны участники.'
                    : 'Длительность fixed-курса "' . $title . '" не изменена: у курса уже есть участники.');
                $parts[$partNo]['duration_min'] = (int) $existingPart['duration_min'];
            }
            if ($requestedMode === 'fixed' && (string) $parts[$partNo]['slot_start_utc'] === '' && $existingPart !== null) {
                $parts[$partNo]['slot_start_utc'] = (string) ($existingPart['slot_start_utc'] ?? '');
            }
        }

        $minCapacity = max($bookingCount, $maxPartBookings);
        $courseCapacity = max(1, (int) ($normalized['capacity'] ?? 1));
        if ($minCapacity > 0 && $courseCapacity < $minCapacity) {
            self::warn('Лимит мест курса "' . $title . '" не может быть меньше числа записанных участников. Сохранено значение ' . $minCapacity . '.');
            $courseCapacity = $minCapacity;
        }
        foreach ($parts as $partNo => $part) {
            $parts[$partNo]['capacity'] = $courseCapacity;
        }
        $normalized['capacity'] = $courseCapacity;

        if ($parts !== []) {
            $normalized['duration_min'] = (int) $parts[1]['duration_min'];
            $normalized['slot_start_utc'] = (string) $parts[1]['slot_start_utc'];
            $normalized['slot_start_local'] = (string) $parts[1]['slot_start_local'];
        }

        $normalized['concurrent_participants'] = self::normalizeConcurrentParticipants(
            $normalized['concurrent_participants'] ?? 1,
            (int) $normalized['capacity']
        );

        if ($requestedMode === 'fixed' && $multi) {
            self::assertFixedPartsInOrder($parts, (string) $normalized['title']);
        }
        $courseLinks = CourseLinkService::normalizeLinks($db, $userId, self::linksFromParts($parts), max(1, count($parts)));

        $normalized['booking_mode'] = $requestedMode;
        $normalized['lessons_count'] = max(1, count($parts));
        $sourcePayloadJson = self::encodeCourseSourcePayload($courseId, $userId, $normalized, $parts);

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__vigling_user_courses'))
            ->set($db->quoteName('category_id') . ' = ' . (int) $normalized['category_id'])
            ->set($db->quoteName('title') . ' = ' . $db->quote((string) $normalized['title']))
            ->set($db->quoteName('description') . ' = ' . $db->quote((string) $normalized['description']))
            ->set($db->quoteName('media_path') . ' = ' . ((string) $normalized['media_path'] !== '' ? $db->quote((string) $normalized['media_path']) : 'NULL'))
            ->set($db->quoteName('price') . ' = ' . $db->quote(number_format((float) $normalized['price'], 2, '.', '')))
            ->set($db->quoteName('duration_min') . ' = ' . (int) $normalized['duration_min'])
            ->set($db->quoteName('capacity') . ' = ' . (int) $normalized['capacity'])
            ->set($db->quoteName('booking_mode') . ' = ' . $db->quote($requestedMode))
            ->set($db->quoteName('is_active') . ' = 1')
            ->set($db->quoteName('source_payload') . ' = ' . $db->quote($sourcePayloadJson));
        if (self::ensureConcurrentParticipantsColumn($db)) {
            $query->set($db->quoteName('concurrent_participants') . ' = ' . (int) ($normalized['concurrent_participants'] ?? 1));
        }
        if (CourseLinkService::schemaReady($db)) {
            $query->set($db->quoteName('is_online') . ' = ' . (!empty($normalized['is_online']) ? '1' : '0'));
            $query->set($db->quoteName('online_url') . ' = ' . ((string) ($normalized['online_url'] ?? '') !== '' ? $db->quote((string) $normalized['online_url']) : 'NULL'));
        }
        $query
            ->where($db->quoteName('id') . ' = ' . $courseId)
            ->where($db->quoteName('user_id') . ' = ' . $userId);
        $db->setQuery($query)->execute();

        self::saveCourseParts($db, $courseId, $parts);
        CourseLinkService::saveLinks($db, $courseId, $courseLinks);

        $oldMedia = trim((string) ($existing['media_path'] ?? ''));
        $newMedia = trim((string) ($normalized['media_path'] ?? ''));
        if ($oldMedia !== '' && $oldMedia !== $newMedia) {
            ImageUploadHelper::deleteStored($oldMedia);
        }

        $existingSlotIds = [];
        foreach ($existingParts as $partNo => $existingPart) {
            if ((int) ($existingPart['slot_id'] ?? 0) > 0) {
                $existingSlotIds[(int) $partNo] = (int) $existingPart['slot_id'];
            }
        }
        if (!isset($existingSlotIds[1]) && (int) ($existing['slot_id'] ?? 0) > 0) {
            $existingSlotIds[1] = (int) $existing['slot_id'];
        }

        if ($requestedMode === 'fixed') {
            foreach ($parts as $partNo => $part) {
                $slotStartUtc = (string) $part['slot_start_utc'];
                if ($slotStartUtc === '') {
                    continue;
                }
                $partBookings = (int) ($existingParts[$partNo]['booking_count'] ?? ($partNo === 1 ? $bookingCount : 0));
                self::upsertCourseSlot($db, $courseId, $userId, $existingSlotIds[$partNo] ?? 0, $slotStartUtc, (int) $part['duration_min'], (int) $part['capacity'], $partBookings, $orderTable, (string) $part['slot_start_local'], (int) $partNo, (int) ($courseLinks[$partNo]['search_slot_id'] ?? 0));
            }
            foreach ($existingSlotIds as $partNo => $slotId) {
                if (!isset($parts[$partNo]) && $parts !== []) {
                    self::detachBookingsFromSlot($db, $slotId);
                    self::deactivateAndDeleteCourseSlot($db, $slotId);
                }
            }
            return;
        }

        foreach ($existingSlotIds as $slotId) {
            if ($bookingCount > 0) {
                self::detachBookingsFromSlot($db, $slotId);
            }
            self::deactivateAndDeleteCourseSlot($db, $slotId);
        }
    }

    private static function deleteCourseWithBookings(DatabaseInterface $db, int $userId, int $courseId, OrderTable $orderTable): void
    {
        if ($courseId <= 0 || $userId <= 0) {
            return;
        }

        $mediaQuery = $db->getQuery(true)
            ->select($db->quoteName('media_path'))
            ->from($db->quoteName('#__vigling_user_courses'))
            ->where($db->quoteName('id') . ' = ' . $courseId)
            ->where($db->quoteName('user_id') . ' = ' . $userId);
        $db->setQuery($mediaQuery);
        $mediaPath = trim((string) $db->loadResult());

        $bookingIds = self::getCourseBookingIds($db, $courseId, $userId);
        foreach ($bookingIds as $bookingId) {
            if (!$orderTable->load((int) $bookingId)) {
                continue;
            }
            $orderTable->delete((int) $bookingId);
        }

        $slotQuery = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__vigling_course_slots'))
            ->where($db->quoteName('course_id') . ' = ' . $courseId);
        $db->setQuery($slotQuery);
        $slotIds = array_map('intval', $db->loadColumn() ?: []);
        foreach ($slotIds as $slotId) {
            self::deactivateAndDeleteCourseSlot($db, $slotId);
        }

        CourseLinkService::deleteCourseLinks($db, $courseId);
        if (self::lessonsSchemaReady($db)) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__vigling_course_parts'))
                    ->where($db->quoteName('course_id') . ' = ' . $courseId)
            )->execute();
        }

        $courseDelete = $db->getQuery(true)
            ->delete($db->quoteName('#__vigling_user_courses'))
            ->where($db->quoteName('id') . ' = ' . $courseId)
            ->where($db->quoteName('user_id') . ' = ' . $userId);
        $db->setQuery($courseDelete)->execute();
        if ($mediaPath !== '') {
            ImageUploadHelper::deleteStored($mediaPath);
        }
    }

    private static function upsertCourseSlot(
        DatabaseInterface $db,
        int $courseId,
        int $userId,
        int $slotId,
        string $slotStartUtc,
        int $durationMin,
        int $capacity,
        int $bookingCount = 0,
        ?OrderTable $orderTable = null,
        string $slotStartLocal = '',
        int $partNo = 1,
        int $linkedSearchSlotId = 0
    ): void {
        $slotStartUtc = self::normalizeUtcDateTime($slotStartUtc);
        if ($courseId <= 0 || $userId <= 0 || $slotStartUtc === '') {
            return;
        }

        $partNo = max(1, $partNo);
        $slotId = self::resolveCourseSlotId($db, $courseId, $slotId, $partNo);

        $durationMin = max(15, $durationMin);
        $capacity = max(1, $capacity);
        $start = new \DateTimeImmutable($slotStartUtc, new \DateTimeZone('UTC'));
        $end = $start->modify('+' . $durationMin . ' minutes');
        $startDb = $start->format('Y-m-d H:i:s');
        $endDb = $end->format('Y-m-d H:i:s');
        $slotInfo = $slotId > 0 ? self::loadSlotInfo($db, $slotId) : null;
        if ($slotId > 0 && $slotInfo === null) {
            $slotId = self::resolveCourseSlotId($db, $courseId, 0, $partNo);
            $slotInfo = $slotId > 0 ? self::loadSlotInfo($db, $slotId) : null;
        }
        $timeChanged = true;

        if ($slotInfo !== null) {
            $timeChanged = trim((string) ($slotInfo['starts_at_utc'] ?? '')) !== $startDb
                || trim((string) ($slotInfo['ends_at_utc'] ?? '')) !== $endDb;
        }

        if ($slotId <= 0 || $timeChanged) {
            $excludeBookingIds = $slotId > 0 ? self::getCourseSlotBookingIds($db, $slotId, $userId) : [];
            if ($linkedSearchSlotId > 0) {
                $excludeBookingIds = array_merge($excludeBookingIds, self::getSearchSlotBookingIds($db, $linkedSearchSlotId, $userId));
            }
            self::assertFixedSlotCanBeSaved($db, $userId, $start, $end, $slotId, $excludeBookingIds, $slotStartLocal, $durationMin, $linkedSearchSlotId);
        }

        if ($slotId > 0 && $slotInfo !== null) {
            $holdOldTime = false;
            if ($bookingCount > 0 && $timeChanged && $orderTable !== null) {
                $asked = self::askParticipantsAboutMove($db, $courseId, $slotId, $userId, $slotInfo, $startDb, $endDb);
                if ($asked !== null) {
                    $holdOldTime = true;
                    self::warn('Перенос не применён сразу: участникам (' . $asked . ') отправлен запрос. Время изменится после того, как вы подтвердите перенос в разделе «Мои записи».');
                } else {
                    self::rescheduleBookingsForSlot($db, $slotId, $userId, $startDb, $endDb, $orderTable);
                }
            }
            $update = $db->getQuery(true)
                ->update($db->quoteName('#__vigling_course_slots'))
                ->set($db->quoteName('capacity_total') . ' = ' . $capacity)
                ->set($db->quoteName('is_active') . ' = 1')
                ->where($db->quoteName('id') . ' = ' . $slotId)
                ->where($db->quoteName('course_id') . ' = ' . $courseId);
            if (self::courseSlotPartNoColumnReady($db)) {
                $update->set($db->quoteName('part_no') . ' = ' . $partNo);
            }
            if (!$holdOldTime) {
                $update
                    ->set($db->quoteName('starts_at_utc') . ' = ' . $db->quote($startDb))
                    ->set($db->quoteName('ends_at_utc') . ' = ' . $db->quote($endDb));
            }
            $db->setQuery($update)->execute();

            return;
        }

        $slotId = self::resolveCourseSlotId($db, $courseId, 0, $partNo);
        if ($slotId > 0) {
            self::upsertCourseSlot(
                $db,
                $courseId,
                $userId,
                $slotId,
                $slotStartUtc,
                $durationMin,
                $capacity,
                $bookingCount,
                $orderTable,
                $slotStartLocal,
                $partNo,
                $linkedSearchSlotId
            );

            return;
        }

        $slotColumns = [
            $db->quoteName('course_id'),
            $db->quoteName('master_id'),
            $db->quoteName('starts_at_utc'),
            $db->quoteName('ends_at_utc'),
            $db->quoteName('capacity_total'),
            $db->quoteName('is_active'),
        ];

        $slotValues = [
            (string) $courseId,
            (string) $userId,
            $db->quote($startDb),
            $db->quote($endDb),
            (string) $capacity,
            '1',
        ];
        if (self::courseSlotPartNoColumnReady($db)) {
            $slotColumns[] = $db->quoteName('part_no');
            $slotValues[] = (string) $partNo;
        }

        $slotQuery = $db->getQuery(true)
            ->insert($db->quoteName('#__vigling_course_slots'))
            ->columns($slotColumns)
            ->values(implode(', ', $slotValues));
        $db->setQuery($slotQuery)->execute();
    }

    private static function resolveCourseSlotId(DatabaseInterface $db, int $courseId, int $slotId, int $partNo): int
    {
        if ($courseId <= 0) {
            return 0;
        }

        $partNo = max(1, $partNo);
        if ($slotId > 0) {
            $slotInfo = self::loadSlotInfo($db, $slotId);
            if ($slotInfo !== null
                && (int) ($slotInfo['course_id'] ?? 0) === $courseId
                && (!self::courseSlotPartNoColumnReady($db) || (int) ($slotInfo['part_no'] ?? 1) === $partNo)) {
                return $slotId;
            }
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__vigling_course_slots'))
            ->where($db->quoteName('course_id') . ' = ' . $courseId);
        if (self::courseSlotPartNoColumnReady($db)) {
            $query->where($db->quoteName('part_no') . ' = ' . $partNo);
        }
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    private static function detachBookingsFromSlot(DatabaseInterface $db, int $slotId): void
    {
        if ($slotId <= 0) {
            return;
        }

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__vigling_bookings'))
            ->set($db->quoteName('course_slot_id') . ' = NULL')
            ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
            ->where($db->quoteName('course_slot_id') . ' = ' . $slotId);
        $db->setQuery($query)->execute();
    }

    private static function deactivateAndDeleteCourseSlot(DatabaseInterface $db, int $slotId): void
    {
        if ($slotId <= 0) {
            return;
        }

        $update = $db->getQuery(true)
            ->update($db->quoteName('#__vigling_course_slots'))
            ->set($db->quoteName('is_active') . ' = 0')
            ->where($db->quoteName('id') . ' = ' . $slotId);
        $db->setQuery($update)->execute();

        $delete = $db->getQuery(true)
            ->delete($db->quoteName('#__vigling_course_slots'))
            ->where($db->quoteName('id') . ' = ' . $slotId);
        $db->setQuery($delete)->execute();
    }

    private static function countCourseBookings(DatabaseInterface $db, int $courseId, int $slotId = 0): int
    {
        if ($courseId <= 0) {
            return 0;
        }

        $query = $db->getQuery(true)
            ->select($slotId > 0 ? 'COUNT(*)' : 'COUNT(DISTINCT ' . $db->quoteName('user_id') . ')')
            ->from($db->quoteName('#__vigling_bookings'))
            ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
            ->where($db->quoteName('course_id') . ' = ' . $courseId);
        if ($slotId > 0) {
            $query->where($db->quoteName('course_slot_id') . ' = ' . $slotId);
        }
        $db->setQuery($query);
        return (int) $db->loadResult();
    }

    /**
     * @return int[]
     */
    private static function getCourseBookingIds(DatabaseInterface $db, int $courseId, int $masterId): array
    {
        if ($courseId <= 0 || $masterId <= 0) {
            return [];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__vigling_bookings'))
            ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
            ->where($db->quoteName('course_id') . ' = ' . $courseId)
            ->where($db->quoteName('master_id') . ' = ' . $masterId);
        $db->setQuery($query);
        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function loadSlotInfo(DatabaseInterface $db, int $slotId): ?array
    {
        if ($slotId <= 0) {
            return null;
        }

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__vigling_course_slots'))
            ->where($db->quoteName('id') . ' = ' . $slotId);
        $db->setQuery($query);
        $row = $db->loadAssoc();
        return is_array($row) ? $row : null;
    }

    private static function rescheduleBookingsForSlot(DatabaseInterface $db, int $slotId, int $masterId, string $startDb, string $endDb, OrderTable $orderTable): void
    {
        $bookingIds = self::getCourseSlotBookingIds($db, $slotId, $masterId);
        foreach ($bookingIds as $bookingId) {
            if (!$orderTable->load((int) $bookingId)) {
                continue;
            }
            $orderTable->time = $startDb;
            $orderTable->time_to = $endDb;
            $orderTable->store();
        }
    }

    /**
     * @return int[]
     */
    /** @return int[] */
    private static function getSearchSlotBookingIds(DatabaseInterface $db, int $slotId, int $masterId): array
    {
        if ($slotId <= 0) return [];
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__vigling_bookings'))
            ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('search'))
            ->where($db->quoteName('search_slot_id') . ' = ' . $slotId)
            ->where($db->quoteName('master_id') . ' = ' . $masterId);
        $db->setQuery($query);
        return array_map('intval', $db->loadColumn() ?: []);
    }

    private static function getCourseSlotBookingIds(DatabaseInterface $db, int $slotId, int $masterId): array
    {
        if ($slotId <= 0 || $masterId <= 0) {
            return [];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__vigling_bookings'))
            ->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
            ->where($db->quoteName('course_slot_id') . ' = ' . $slotId)
            ->where($db->quoteName('master_id') . ' = ' . $masterId);
        $db->setQuery($query);
        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * @param array<string,mixed> $slotInfo
     */
    private static function askParticipantsAboutMove(DatabaseInterface $db, int $entityId, int $slotId, int $masterId, array $slotInfo, string $startDb, string $endDb): ?int
    {
        $path = JPATH_SITE . '/components/com_orders/src/Helper/GroupRescheduleHelper.php';
        if (!class_exists(\Viglin\Component\Orders\Site\Helper\GroupRescheduleHelper::class, false)) {
            if (!is_file($path)) {
                return null;
            }
            require_once $path;
        }
        $helper = \Viglin\Component\Orders\Site\Helper\GroupRescheduleHelper::class;

        return $helper::proposeFromSlotEdit($db, $helper::KIND_COURSE, $slotId, $entityId, $masterId, $slotInfo, $startDb, $endDb);
    }

    private static function warn(string $message): void
    {
        try {
            Factory::getApplication()->enqueueMessage($message, 'warning');
        } catch (\Throwable $e) {
        }
    }

    /**
     * @param int[] $excludeBookingIds
     */
    private static function assertFixedSlotCanBeSaved(
        DatabaseInterface $db,
        int $masterId,
        \DateTimeImmutable $startUtc,
        \DateTimeImmutable $endUtc,
        int $excludeSlotId = 0,
        array $excludeBookingIds = [],
        string $slotStartLocal = '',
        int $durationMin = 0,
        int $linkedSearchSlotId = 0
    ): void {
        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($startUtc <= $nowUtc) {
            throw new \RuntimeException('Нельзя сохранить курс на прошедшее время');
        }

        $scheduleCheck = self::validateMasterScheduleByLocalInput($masterId, $slotStartLocal, $durationMin);
        if ($scheduleCheck === null) {
            $masterTimezone = self::getUserTimezoneById($masterId, (string) Factory::getApplication()->get('offset', 'UTC'));
            $scheduleCheck = self::validateMasterSchedule($masterId, $startUtc, $endUtc, $masterTimezone);
        }
        if (!$scheduleCheck['ok']) {
            throw new \RuntimeException((string) ($scheduleCheck['message'] ?? 'Выбранное время вне рабочего графика мастера'));
        }

        $startDb = $startUtc->format('Y-m-d H:i:s');
        $endDb = $endUtc->format('Y-m-d H:i:s');
        if (self::hasCourseSlotsOverlap($db, $masterId, $startDb, $endDb, $excludeSlotId)) {
            throw new \RuntimeException('На это время уже назначен другой курс');
        }
        if (self::hasSearchSlotsOverlap($db, $masterId, $startDb, $endDb, $linkedSearchSlotId)) {
            throw new \RuntimeException('Это время уже занято другим «Поиском моделей»');
        }

        $bookingsTable = $db->getPrefix() . 'vigling_bookings';
        if (self::hasBookingsOverlap($db, $bookingsTable, $masterId, $startDb, $endDb, $excludeBookingIds)) {
            throw new \RuntimeException('Это время уже занято');
        }
    }

    /**
     * @return array{ok:bool,message:string}|null
     */
    private static function validateMasterScheduleByLocalInput(int $masterId, string $slotStartLocal, int $durationMin): ?array
    {
        $slotStartLocal = self::normalizeLocalDateTime($slotStartLocal);
        if ($slotStartLocal === '') {
            return null;
        }

        $masterTimezone = self::getUserTimezoneById($masterId, (string) Factory::getApplication()->get('offset', 'UTC'));
        try {
            $tz = new \DateTimeZone($masterTimezone);
        } catch (\Throwable $e) {
            $tz = new \DateTimeZone('UTC');
        }

        try {
            $startLocal = new \DateTimeImmutable($slotStartLocal, $tz);
        } catch (\Throwable $e) {
            return null;
        }

        $durationMin = max(15, $durationMin);
        $endLocal = $startLocal->modify('+' . $durationMin . ' minutes');

        return self::validateMasterScheduleLocal($masterId, $startLocal, $endLocal);
    }

    /**
     * @param array<string,mixed> $normalized
     * @return array<string,mixed>
     */
    private static function fillFixedSlotUtcFromLocal(array $normalized, int $masterId): array
    {
        if ((string) ($normalized['booking_mode'] ?? 'free') !== 'fixed') {
            return $normalized;
        }

        $masterTimezone = self::getUserTimezoneById($masterId, (string) Factory::getApplication()->get('offset', 'UTC'));
        try {
            $tz = new \DateTimeZone($masterTimezone);
        } catch (\Throwable $e) {
            $tz = new \DateTimeZone('UTC');
        }

        $parts = isset($normalized['parts']) && is_array($normalized['parts']) ? $normalized['parts'] : [];
        foreach ($parts as $partNo => $part) {
            if (!is_array($part) || (string) ($part['slot_start_utc'] ?? '') !== '') {
                continue;
            }
            $local = self::normalizeLocalDateTime((string) ($part['slot_start_local'] ?? ''));
            if ($local === '') {
                continue;
            }
            try {
                $utc = (new \DateTimeImmutable($local, $tz))->setTimezone(new \DateTimeZone('UTC'));
                $parts[$partNo]['slot_start_utc'] = self::normalizeUtcDateTime($utc->format('Y-m-d H:i:s'));
            } catch (\Throwable $e) {
            }
        }
        $normalized['parts'] = $parts;
        if ($parts !== []) {
            $normalized['slot_start_utc'] = (string) ($parts[1]['slot_start_utc'] ?? '');
            $normalized['slot_start_local'] = (string) ($parts[1]['slot_start_local'] ?? '');
        }

        return $normalized;
    }

    private static function getUserTimezoneById(int $userId, string $fallback = 'UTC'): string
    {
        $fallback = trim($fallback) !== '' ? trim($fallback) : 'UTC';
        if ($userId <= 0) {
            return $fallback;
        }

        try {
            $query = Factory::getContainer()->get(DatabaseInterface::class)->getQuery(true)
                ->select('params')
                ->from('#__users')
                ->where('id = ' . (int) $userId);
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($query);
            $paramsRaw = (string) ($db->loadResult() ?? '');
            $params = json_decode($paramsRaw, true);
            if (is_array($params) && !empty($params['timezone']) && is_string($params['timezone'])) {
                $tz = trim((string) $params['timezone']);
                if ($tz !== '') {
                    new \DateTimeZone($tz);
                    return $tz;
                }
            }
        } catch (\Throwable $e) {
        }

        return $fallback;
    }

    /**
     * @return array{ok:bool,message:string}
     */
    private static function validateMasterSchedule(int $masterId, \DateTimeImmutable $startUtc, \DateTimeImmutable $endUtc, string $siteOffset): array
    {
        try {
            $siteTz = new \DateTimeZone($siteOffset !== '' ? $siteOffset : 'UTC');
        } catch (\Throwable $e) {
            $siteTz = new \DateTimeZone('UTC');
        }

        $startLocal = $startUtc->setTimezone($siteTz);
        $endLocal = $endUtc->setTimezone($siteTz);

        return self::validateMasterScheduleLocal($masterId, $startLocal, $endLocal);
    }

    /**
     * @return array{ok:bool,message:string}
     */
    private static function validateMasterScheduleLocal(int $masterId, \DateTimeImmutable $startLocal, \DateTimeImmutable $endLocal): array
    {
        $schedule = self::loadMasterScheduleByDay($masterId);
        if ($schedule === []) {
            return ['ok' => true, 'message' => ''];
        }

        if ($endLocal <= $startLocal) {
            return ['ok' => false, 'message' => 'Некорректный интервал записи'];
        }

        if ($startLocal->format('Y-m-d') !== $endLocal->format('Y-m-d')) {
            return ['ok' => false, 'message' => 'Запись должна укладываться в один рабочий день'];
        }

        $dayNum = (int) $startLocal->format('N');
        $startMin = ((int) $startLocal->format('H')) * 60 + (int) $startLocal->format('i');
        $endMin = ((int) $endLocal->format('H')) * 60 + (int) $endLocal->format('i');
        if (!isset($schedule[$dayNum])) {
            return ['ok' => false, 'message' => 'Мастер не работает в выбранный день'];
        }

        $range = $schedule[$dayNum];
        $fromMin = (int) ($range[0] ?? 0);
        $toMin = (int) ($range[1] ?? 0);
        if ($startMin < $fromMin || $endMin > $toMin) {
            return ['ok' => false, 'message' => 'Выбранное время вне рабочего графика мастера'];
        }

        return ['ok' => true, 'message' => ''];
    }

    /**
     * @return array<int, array{0:int,1:int}>
     */
    private static function loadMasterScheduleByDay(int $masterId): array
    {
        if ($masterId <= 0) {
            return [];
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('f.name', 'field_name'),
                    $db->quoteName('fv.value', 'field_value'),
                ])
                ->from($db->quoteName('#__fields_values', 'fv'))
                ->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.id') . ' = ' . $db->quoteName('fv.field_id'))
                ->where($db->quoteName('fv.item_id') . ' = ' . (int) $masterId)
                ->where($db->quoteName('f.context') . ' = ' . $db->quote('com_users.user'))
                ->where($db->quoteName('f.name') . ' IN (' . $db->quote('work_day') . ', ' . $db->quote('work_from') . ', ' . $db->quote('work_to') . ')');
            $db->setQuery($query);
            $rows = $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $raw = ['work_day' => '', 'work_from' => '', 'work_to' => ''];
        foreach ($rows as $row) {
            $name = (string) ($row['field_name'] ?? '');
            if (!isset($raw[$name])) {
                continue;
            }
            $raw[$name] = trim((string) ($row['field_value'] ?? ''));
        }

        self::requireScheduleTimes();
        if (self::loadWorkScheduleHelper()) {
            return \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::rangesByDay(
                $raw['work_day'],
                $raw['work_from'],
                $raw['work_to']
            );
        }
        if (function_exists('vigling_profile_ranges_by_day')) {
            return vigling_profile_ranges_by_day(
                $raw['work_day'],
                $raw['work_from'],
                $raw['work_to']
            );
        }

        return [];
    }

    /**
     * @return array<int>
     */
    private static function decodeIntList(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        $vals = [];
        if (is_array($decoded)) {
            $iter = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($decoded));
            foreach ($iter as $v) {
                if (is_scalar($v) && preg_match('/^\d+$/', (string) $v)) {
                    $vals[] = (int) $v;
                }
            }
        } else {
            preg_match_all('/\d+/', $raw, $m);
            foreach (($m[0] ?? []) as $num) {
                $vals[] = (int) $num;
            }
        }
        $vals = array_values(array_unique(array_filter($vals, static function (int $v): bool {
            return $v >= 1 && $v <= 7;
        })));
        sort($vals);
        return $vals;
    }

    /**
     * @return array<int, string>
     */
    private static function decodeStringList(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        $out = [];
        if (is_array($decoded)) {
            foreach ($decoded as $v) {
                if (is_scalar($v)) {
                    $s = trim((string) $v);
                    if ($s !== '') {
                        $out[] = $s;
                    }
                }
            }
        } else {
            $out[] = $raw;
        }
        return $out;
    }

    private static function parseTimeToMinutes(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $m)) {
            $h = max(0, min(23, (int) $m[1]));
            $i = max(0, min(59, (int) $m[2]));
            return $h * 60 + $i;
        }
        if (is_numeric($raw)) {
            $num = (float) $raw;
            $h = (int) floor($num);
            $m = (int) round(($num - $h) * 60);
            $h = max(0, min(23, $h));
            $m = max(0, min(59, $m));
            return $h * 60 + $m;
        }
        return null;
    }

    /**
     * @param int[] $excludeIds
     */
    private static function hasBookingsOverlap(
        DatabaseInterface $db,
        string $tableName,
        int $masterId,
        string $startUtc,
        string $endUtc,
        array $excludeIds = []
    ): bool {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName($tableName))
            ->where($db->quoteName('master_id') . ' = ' . (int) $masterId)
            ->where($db->quoteName('time') . ' < ' . $db->quote($endUtc))
            ->where($db->quoteName('time_to') . ' > ' . $db->quote($startUtc));
        $excludeIds = array_values(array_filter(array_map('intval', $excludeIds), static function (int $id): bool {
            return $id > 0;
        }));
        if ($excludeIds !== []) {
            $query->where($db->quoteName('id') . ' NOT IN (' . implode(', ', $excludeIds) . ')');
        }
        $db->setQuery($query);

        return ((int) $db->loadResult()) > 0;
    }

    private static function hasSearchSlotsOverlap(DatabaseInterface $db, int $masterId, string $startUtc, string $endUtc, int $excludeSlotId = 0): bool
    {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__vigling_search_slots'))
            ->where($db->quoteName('master_id') . ' = ' . $masterId)
            ->where($db->quoteName('is_active') . ' = 1')
            ->where($db->quoteName('starts_at_utc') . ' < ' . $db->quote($endUtc))
            ->where($db->quoteName('ends_at_utc') . ' > ' . $db->quote($startUtc));
        if ($excludeSlotId > 0) {
            $query->where($db->quoteName('id') . ' <> ' . $excludeSlotId);
        }
        $db->setQuery($query);
        return (int) $db->loadResult() > 0;
    }

    private static function hasCourseSlotsOverlap(
        DatabaseInterface $db,
        int $masterId,
        string $startUtc,
        string $endUtc,
        int $excludeSlotId = 0
    ): bool {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__vigling_course_slots'))
            ->where($db->quoteName('master_id') . ' = ' . (int) $masterId)
            ->where($db->quoteName('is_active') . ' = 1')
            ->where($db->quoteName('starts_at_utc') . ' < ' . $db->quote($endUtc))
            ->where($db->quoteName('ends_at_utc') . ' > ' . $db->quote($startUtc));
        if ($excludeSlotId > 0) {
            $query->where($db->quoteName('id') . ' <> ' . (int) $excludeSlotId);
        }
        $db->setQuery($query);

        return ((int) $db->loadResult()) > 0;
    }

    private static function truncateText(string $value, int $limit): string
    {
        if ($limit <= 0 || $value === '') {
            return $limit <= 0 ? '' : $value;
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit);
        }

        return substr($value, 0, $limit);
    }

    private static function normalizeUtcDateTime(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        try {
            $date = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            $date = $date->setTimezone(new \DateTimeZone('UTC'));
            self::requireScheduleTimes();
            if (self::loadWorkScheduleHelper()) {
                return \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::snapDateTimeToQuarterHour($date)->format('Y-m-d H:i:s');
            }
            if (function_exists('vigling_profile_snap_to_quarter_hour')) {
                return vigling_profile_snap_to_quarter_hour($date->format('Y-m-d H:i:s'));
            }

            return $date->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function parsePrice($value): float
    {
        if (is_int($value) || is_float($value)) {
            return max(0, (float) $value);
        }

        if (is_string($value)) {
            $normalized = str_replace(',', '.', trim($value));
            if (preg_match('/-?\d+(\.\d+)?/', $normalized, $m)) {
                return max(0, (float) $m[0]);
            }
        }

        return 0.0;
    }

    private static function toInt($value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/-?\d+/', $value, $m)) {
            return (int) $m[0];
        }
        return 0;
    }
}