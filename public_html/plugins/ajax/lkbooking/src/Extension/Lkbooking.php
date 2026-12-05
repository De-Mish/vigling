<?php

namespace Viglin\Plugin\Ajax\Lkbooking\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper;
use Viglin\Component\Orders\Site\Table\OrderTable;
use Viglin\Plugin\System\Pushnotifybooking\Helper\BookingNotifyHelper;

final class Lkbooking extends CMSPlugin implements SubscriberInterface
{
	public static function getSubscribedEvents(): array
	{
		return [
			'onAjaxLkbooking' => 'onAjaxLkbooking',
		];
	}

	public function onAjaxLkbooking(AjaxEvent $event): void
	{
		$app = $event->getApplication();
		$input = $app->getInput();

		if (!Session::checkToken('request')) {
			$event->updateEventResult(['success' => false, 'message' => 'Неверный токен']);
			return;
		}

		if ((string) $input->post->get('action', '', 'cmd') === 'public_calendar') {
			$calendarMasterId = (int) $input->post->get('master_id', 0);
			$viewerId = (int) ($app->getIdentity()->id ?? 0);
			$calendarHelper = JPATH_SITE . '/components/com_orders/src/Helper/PublicBookingCalendarHelper.php';
			if ($calendarMasterId <= 0 || !is_file($calendarHelper)) {
				$event->updateEventResult(['success' => false, 'message' => 'Не удалось загрузить свободное время']);
				return;
			}
			require_once $calendarHelper;
			$payload = \Viglin\Component\Orders\Site\Helper\PublicBookingCalendarHelper::build($calendarMasterId, $viewerId);
			$event->updateEventResult([
				'success' => true,
				'days' => $payload['days'] ?? [],
				'has_schedule' => !empty($payload['has_schedule']),
			]);
			return;
		}

		$user = $app->getIdentity();
		if (!$user->id) {
			$event->updateEventResult(['success' => false, 'message' => 'Нужна авторизация']);
			return;
		}
		if (!self::guardEnabled('booking_create')) {
			$event->updateEventResult(['success' => false, 'message' => self::guardDisabledMessage('booking_create')]);
			return;
		}
		if (!self::guardAllowCreate((int) $user->id)) {
			$event->updateEventResult(['success' => false, 'message' => 'Слишком много записей за короткое время. Попробуйте через несколько минут.']);
			return;
		}
		$bookingUserMayRepeatCourse = self::bookingUserMayRepeatCourse($user);

		$masterId = (int) $input->post->get('master_id', 0);
		$bookingKind = trim((string) $input->post->get('booking_kind', 'service', 'string'));
		$stockServiceId = (int) $input->post->get('stock_service_id', 0);
		$courseId = (int) $input->post->get('course_id', 0);
		$courseSlotId = (int) $input->post->get('course_slot_id', 0);
		$coursePart = max(1, (int) $input->post->get('course_part', 1));
		$searchId = (int) $input->post->get('search_id', 0);
		$searchSlotId = (int) $input->post->get('search_slot_id', 0);
		$serviceName = trim((string) $input->post->get('service_name', '', 'string'));
		$timeUtcStr = trim((string) $input->post->get('time_utc', '', 'string'));
		$courseLessonsPostRaw = trim((string) $input->post->get('course_lessons', '', 'string'));
		if ($timeUtcStr === '' && $bookingKind === 'course' && $courseLessonsPostRaw !== '') {
			$courseLessonsPreview = json_decode($courseLessonsPostRaw, true);
			if (is_array($courseLessonsPreview)) {
				foreach ($courseLessonsPreview as $courseLessonRow) {
					if (!is_array($courseLessonRow)) {
						continue;
					}
					$lessonTimeUtc = trim((string) ($courseLessonRow['time_utc'] ?? ''));
					if ($lessonTimeUtc !== '') {
						$timeUtcStr = $lessonTimeUtc;
						break;
					}
				}
			}
		}
		$userTz = trim((string) $input->post->get('timezone', '', 'string'));
		if ($userTz !== '') {
			try {
				new \DateTimeZone($userTz);
				$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
				$userTable = new \Joomla\CMS\Table\User($db);
				if ($userTable->load($user->id)) {
					$params = json_decode($userTable->params ?? '{}', true);
					if (!is_array($params)) $params = [];
					$params['timezone'] = $userTz;
					$userTable->params = json_encode($params);
					$userTable->store();
				}
			} catch (\Throwable $e) {
			}
		}
		$durationMin = max(15, min(480, (int) $input->post->get('duration_min', 60)));
		$serviceName = mb_substr(trim(strip_tags($serviceName)), 0, 255);
		$catalogSvcId = (int) $input->post->get('svc_id', 0);
		$catalogFullName = '';
		if ($catalogSvcId <= 0) {
			$catalogSvcId = (int) $input->post->get('service_id', 0);
		}
		$catalogTagId = (int) $input->post->get('tag_id', 0);
		$catalogPrice = max(0, (int) $input->post->get('price', 0));
		$catalogTimeSum = max(0, (int) $input->post->get('time_sum', 0));

		if ($masterId <= 0) {
			$event->updateEventResult(['success' => false, 'message' => 'Не указан мастер']);
			return;
		}
		require_once JPATH_SITE . '/components/com_orders/src/Helper/BookingPauseHelper.php';
		if (\Viglin\Component\Orders\Site\Helper\BookingPauseHelper::isPausedFor($masterId) && (int) $user->id !== $masterId) {
			$event->updateEventResult(['success' => false, 'message' => \Viglin\Component\Orders\Site\Helper\BookingPauseHelper::MESSAGE]);
			return;
		}
		if ($bookingKind !== 'course' && $bookingKind !== 'search' && $serviceName === '') {
			$event->updateEventResult(['success' => false, 'message' => 'Выберите или введите услугу']);
			return;
		}
		$masterTimezone = self::getUserTimezoneById($masterId, (string) $app->get('offset', 'UTC'));

		$utc = new \DateTimeZone('UTC');
		if ($timeUtcStr !== '') {
			$time = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $timeUtcStr);
			if (!$time) {
				$time = new \DateTime($timeUtcStr, $utc);
			}
			if (!$time) {
				$event->updateEventResult(['success' => false, 'message' => 'Неверный формат даты и времени']);
				return;
			}
			$time->setTimezone($utc);
		} else {
			$timeStr = trim((string) $input->post->get('time', '', 'string'));
			if ($timeStr === '') {
				$bookingDate = trim((string) $input->post->get('booking_date', '', 'string'));
				$bookingTime = trim((string) $input->post->get('booking_time', '', 'string'));
				if ($bookingDate !== '' && $bookingTime !== '') {
					$timeStr = $bookingDate . ' ' . $bookingTime;
				}
			}
			if ($timeStr === '') {
				$event->updateEventResult(['success' => false, 'message' => 'Укажите дату и время']);
				return;
			}
			$masterTz = new \DateTimeZone($masterTimezone);
			$time = \DateTime::createFromFormat('Y-m-d H:i:s', $timeStr, $masterTz);
			if (!$time) {
				$time = \DateTime::createFromFormat('Y-m-d H:i', $timeStr, $masterTz);
			}
			if (!$time) {
				$time = \DateTime::createFromFormat('d.m.Y H:i', $timeStr, $masterTz);
			}
			if (!$time) {
				$event->updateEventResult(['success' => false, 'message' => 'Неверный формат даты и времени']);
				return;
			}
			$time->setTimezone($utc);
		}
		$timeTo = clone $time;
		$timeTo->modify('+' . max(15, min(480, $durationMin)) . ' minutes');
		$timeDb = $time->format('Y-m-d H:i:s');
		$timeToDb = $timeTo->format('Y-m-d H:i:s');

		$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$prefix = $db->getPrefix();
		$table = $prefix . 'vigling_bookings';

		$db->setQuery('SHOW TABLES LIKE ' . $db->quote($table));
		if (!$db->loadResult()) {
			$event->updateEventResult(['success' => false, 'message' => 'Запись временно недоступна. Попробуйте позже.']);
			return;
		}
		$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
		self::ensureOrderTableLoaded();
		if (class_exists(OrderTable::class) && OrderTable::ensureBookingCommentColumns($db)) {
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
		}
		if (class_exists(OrderTable::class) && OrderTable::ensureSourceColumn($db)) {
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
		}
		if (class_exists(OrderTable::class) && OrderTable::ensureServiceFullNameColumn($db)) {
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
		}
		$bookingSource = strtolower(trim((string) $input->post->get('source', 'profile', 'string')));
		if (!in_array($bookingSource, ['profile', 'catalog', 'map', 'widget', 'share'], true)) {
			$bookingSource = 'profile';
		}
		$bookingExtras = self::bookingExtrasFromInput($input);
		$remindMinutes = self::remindMinutesFromInput($input);
		if ($remindMinutes !== null && class_exists(OrderTable::class) && OrderTable::ensureRemindMinutesColumn($db)) {
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
		}
		$hasCourseBookingColumns = isset($tableColumns['booking_kind'], $tableColumns['course_id'], $tableColumns['course_slot_id']);
		$hasSearchBookingColumns = $hasCourseBookingColumns && isset($tableColumns['search_id'], $tableColumns['search_slot_id']);
		$coursePartsReady = $hasCourseBookingColumns
			&& isset($tableColumns['course_part'])
			&& class_exists('\\Joomla\\Plugin\\User\\Vigling\\Service\\UserCoursesService')
			&& \Joomla\Plugin\User\Vigling\Service\UserCoursesService::lessonsSchemaReady($db);

		$bookingKind = in_array($bookingKind, ['service', 'stock', 'course', 'search'], true) ? $bookingKind : 'service';
		if ($bookingKind === 'course' && !$hasCourseBookingColumns) {
			$event->updateEventResult(['success' => false, 'message' => 'Для записи на курс не выполнена миграция booking-схемы']);
			return;
		}
		if ($bookingKind === 'search' && !$hasSearchBookingColumns) {
			$event->updateEventResult(['success' => false, 'message' => 'Для записи на поиск не выполнена миграция booking-схемы']);
			return;
		}
		if ($bookingKind === 'stock' && $stockServiceId <= 0) {
			$event->updateEventResult(['success' => false, 'message' => 'Не удалось определить акцию для записи']);
			return;
		}
		if ($bookingKind === 'stock') {
			self::ensureOrderTableLoaded();
			if (class_exists(OrderTable::class) && OrderTable::ensureStockServiceIdColumn($db)) {
				$tableColumns['stock_service_id'] = true;
			}
		}

		$courseContext = null;
		$searchContext = null;
		$extraCourseSegments = [];
		$linkedSearchSegments = [];
		$multiLessonPayload = null;
		if ($bookingKind === 'course') {
			$multiLessonPayload = self::courseLessonBookingsFromInput($input);
			if ($courseId <= 0) {
				$event->updateEventResult(['success' => false, 'message' => 'Не указан курс']);
				return;
			}
			$courseContext = self::loadCourseContext($db, $courseId, $masterId, $courseSlotId);
			if ($courseContext === null) {
				$event->updateEventResult(['success' => false, 'message' => 'Курс или слот курса не найден']);
				return;
			}
			$courseMode = trim((string) ($courseContext['booking_mode'] ?? 'free'));
			if ($courseMode === 'fixed' && $courseSlotId <= 0) {
				$event->updateEventResult(['success' => false, 'message' => 'Для fixed-курса нужно выбрать слот курса']);
				return;
			}
			if ($courseMode !== 'fixed' && $courseSlotId > 0) {
				$courseSlotId = 0;
			}
			$courseParts = (array) ($courseContext['parts'] ?? []);
			$courseLessons = max(1, count($courseParts));
			if ($courseMode === 'fixed' || !$coursePartsReady) {
				$coursePart = 1;
			}
			if (!isset($courseParts[$coursePart]) && $courseParts !== []) {
				$event->updateEventResult(['success' => false, 'message' => 'Занятие курса не найдено']);
				return;
			}
			if ($serviceName === '') {
				$serviceName = (string) ($courseContext['service_name'] ?? 'Курс');
			}
			if ($courseMode !== 'fixed') {
				$partDuration = (int) ($courseParts[$coursePart]['duration_min'] ?? ($courseContext['duration_min'] ?? 0));
				if ($partDuration > 0) {
					$durationMin = max(15, min(480, $partDuration));
					$timeTo = clone $time;
					$timeTo->modify('+' . $durationMin . ' minutes');
					$timeToDb = $timeTo->format('Y-m-d H:i:s');
				}
				if ($courseLessons > 1) {
					$serviceName = mb_substr($serviceName . ' — занятие ' . $coursePart . ' из ' . $courseLessons, 0, 255);
				}
			}
			$bookedPart = ($courseMode !== 'fixed' && $courseLessons > 1) ? $coursePart : 0;
			if (
				!$bookingUserMayRepeatCourse
				&& (
					($multiLessonPayload === null && self::hasUserCourseBooking($db, (int) $user->id, $courseId, $bookedPart))
					|| ($multiLessonPayload !== null && $courseMode === 'fixed' && self::hasUserCourseBooking($db, (int) $user->id, $courseId, 0))
				)
			) {
				$event->updateEventResult(['success' => false, 'message' => $bookedPart > 0 ? 'Вы уже записаны на это занятие курса' : 'Вы уже записаны на этот курс']);
				return;
			}
			if ($courseSlotId > 0) {
				$slotStartUtc = trim((string) ($courseContext['slot_start_utc'] ?? ''));
				$slotEndUtc = trim((string) ($courseContext['slot_end_utc'] ?? ''));
				if ($slotStartUtc === '' || $slotEndUtc === '') {
					$event->updateEventResult(['success' => false, 'message' => 'У курса не задано корректное время проведения']);
					return;
				}
				try {
					$time = new \DateTime($slotStartUtc, $utc);
					$time->setTimezone($utc);
					$timeTo = new \DateTime($slotEndUtc, $utc);
					$timeTo->setTimezone($utc);
					$durationMin = max(15, (int) round(($timeTo->getTimestamp() - $time->getTimestamp()) / 60));
					$timeDb = $time->format('Y-m-d H:i:s');
					$timeToDb = $timeTo->format('Y-m-d H:i:s');
				} catch (\Throwable $e) {
					$event->updateEventResult(['success' => false, 'message' => 'Неверное время слота курса']);
					return;
				}
				if ($courseLessons > 1) {
					for ($partNo = 2; $partNo <= $courseLessons; $partNo++) {
						$part = $courseParts[$partNo] ?? [];
						$partStartRaw = trim((string) ($part['slot_start_utc'] ?? ''));
						$partEndRaw = trim((string) ($part['slot_end_utc'] ?? ''));
						if ((int) ($part['slot_id'] ?? 0) <= 0 || $partStartRaw === '' || $partEndRaw === '') {
							$event->updateEventResult(['success' => false, 'message' => 'У курса не задано время занятия ' . $partNo]);
							return;
						}
						try {
							$partStart = new \DateTime($partStartRaw, $utc);
							$partEnd = new \DateTime($partEndRaw, $utc);
						} catch (\Throwable $e) {
							$event->updateEventResult(['success' => false, 'message' => 'Неверное время занятия курса']);
							return;
						}
						$extraCourseSegments[] = [
							'part' => $partNo,
							'slot_id' => (int) $part['slot_id'],
							'time' => $partStart,
							'time_to' => $partEnd,
							'slot_capacity_total' => (int) ($part['slot_capacity_total'] ?? 0),
						];
					}
				}
			}
		}
		if ($bookingKind === 'search') {
			if ($searchId <= 0) {
				$event->updateEventResult(['success' => false, 'message' => 'Не указано предложение поиска']);
				return;
			}
			$searchContext = self::loadSearchContext($db, $searchId, $masterId, $searchSlotId);
			if ($searchContext === null) {
				$event->updateEventResult(['success' => false, 'message' => 'Предложение поиска или слот не найден']);
				return;
			}
			$searchMode = trim((string) ($searchContext['booking_mode'] ?? 'free'));
			if ($searchMode === 'fixed' && $searchSlotId <= 0) {
				$event->updateEventResult(['success' => false, 'message' => 'Для fixed-поиска нужно выбрать слот']);
				return;
			}
			if ($searchMode !== 'fixed' && $searchSlotId > 0) {
				$searchSlotId = 0;
			}
			if ($serviceName === '') {
				$serviceName = (string) ($searchContext['service_name'] ?? 'Поиск моделей');
			}
			if (self::hasUserSearchBooking($db, (int) $user->id, $searchId)) {
				$event->updateEventResult(['success' => false, 'message' => 'Вы уже записаны на это предложение поиска']);
				return;
			}
			if ($searchSlotId > 0) {
				$slotStartUtc = trim((string) ($searchContext['slot_start_utc'] ?? ''));
				$slotEndUtc = trim((string) ($searchContext['slot_end_utc'] ?? ''));
				if ($slotStartUtc === '' || $slotEndUtc === '') {
					$event->updateEventResult(['success' => false, 'message' => 'У предложения поиска не задано корректное время проведения']);
					return;
				}
				try {
					$time = new \DateTime($slotStartUtc, $utc);
					$time->setTimezone($utc);
					$timeTo = new \DateTime($slotEndUtc, $utc);
					$timeTo->setTimezone($utc);
					$durationMin = max(15, (int) round(($timeTo->getTimestamp() - $time->getTimestamp()) / 60));
					$timeDb = $time->format('Y-m-d H:i:s');
					$timeToDb = $timeTo->format('Y-m-d H:i:s');
				} catch (\Throwable $e) {
					$event->updateEventResult(['success' => false, 'message' => 'Неверное время слота поиска']);
					return;
				}
			}
		}

		if ($bookingKind === 'service' || $bookingKind === 'stock') {
			$catalogItem = self::resolveMasterCatalogItem(
				$masterId,
				$bookingKind === 'stock',
				$catalogSvcId,
				$catalogTagId,
				$stockServiceId
			);
			$catalogRequired = $bookingKind === 'stock' || self::masterHasCatalog($masterId, false);
			if ($catalogItem === null && $catalogRequired) {
				$event->updateEventResult(['success' => false, 'message' => 'Услуга не найдена в прайсе мастера']);
				return;
			}
			if ($catalogItem === null) {
				$catalogSvcId = 0;
				$catalogTagId = 0;
				$catalogPrice = 0;
				$catalogTimeSum = 0;
			}
			if ($catalogItem !== null) {
				if (($catalogItem['name'] ?? '') !== '') {
					$serviceName = (string) $catalogItem['name'];
				}
				$durationMin = (int) $catalogItem['duration'];
				$catalogSvcId = (int) $catalogItem['svc_id'];
				$catalogTagId = (int) $catalogItem['tag_id'];
				$catalogPrice = (int) $catalogItem['price'];
				$catalogTimeSum = (int) $catalogItem['duration'] + (int) $catalogItem['pause_min'];
				$catalogFullName = trim((string) ($catalogItem['category'] ?? '')) !== ''
					? trim((string) $catalogItem['category']) . ' - ' . trim((string) ($catalogItem['name'] ?? ''))
					: '';
				if ($bookingKind === 'stock' && (int) ($catalogItem['stock_service_id'] ?? 0) > 0) {
					$stockServiceId = (int) $catalogItem['stock_service_id'];
				}
				$timeTo = clone $time;
				$timeTo->modify('+' . max(15, min(480, $durationMin)) . ' minutes');
				$timeToDb = $timeTo->format('Y-m-d H:i:s');
			}
		}

		if ($bookingKind !== 'service' && $bookingKind !== 'stock') {
			$catalogSvcId = 0;
			$catalogTagId = 0;
			$catalogPrice = 0;
			$catalogTimeSum = 0;
		}

		$occupiedMin = $durationMin;
		if (($bookingKind === 'service' || $bookingKind === 'stock') && $catalogTimeSum > $occupiedMin) {
			$occupiedMin = min(480, $catalogTimeSum);
		}
		$occupiedTo = clone $time;
		$occupiedTo->modify('+' . $occupiedMin . ' minutes');
		$occupiedToDb = $occupiedTo->format('Y-m-d H:i:s');

		$segments = [];
		$courseModeForSegments = ($bookingKind === 'course' && is_array($courseContext))
			? trim((string) ($courseContext['booking_mode'] ?? 'free'))
			: 'free';
		$coursePartsForSegments = ($bookingKind === 'course' && is_array($courseContext))
			? (array) ($courseContext['parts'] ?? [])
			: [];
		$multiLessonCount = $bookingKind === 'course' ? max(1, count($coursePartsForSegments)) : 1;
		if (
			$bookingKind === 'course'
			&& $multiLessonPayload !== null
			&& $multiLessonCount > 1
			&& $courseModeForSegments !== 'fixed'
		) {
			$payloadByPart = [];
			foreach ($multiLessonPayload as $payloadRow) {
				$payloadPart = (int) ($payloadRow['part'] ?? 0);
				if ($payloadPart > 0) {
					$payloadByPart[$payloadPart] = $payloadRow;
				}
			}
			foreach ($coursePartsForSegments as $partNo => $partData) {
				$partNo = (int) $partNo;
				if (!isset($payloadByPart[$partNo])) {
					continue;
				}
				if (!$bookingUserMayRepeatCourse && self::hasUserCourseBooking($db, (int) $user->id, $courseId, $partNo)) {
					continue;
				}
				$payloadRow = $payloadByPart[$partNo];
				$partTimeUtc = trim((string) ($payloadRow['time_utc'] ?? ''));
				if ($partTimeUtc === '') {
					$event->updateEventResult(['success' => false, 'message' => 'Укажите дату и время для занятия ' . $partNo]);
					return;
				}
				try {
					$partStart = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $partTimeUtc);
					if (!$partStart) {
						$partStart = new \DateTime($partTimeUtc, $utc);
					}
					$partStart->setTimezone($utc);
				} catch (\Throwable $e) {
					$event->updateEventResult(['success' => false, 'message' => 'Неверное время занятия ' . $partNo]);
					return;
				}
				$partDuration = max(15, min(480, (int) ($partData['duration_min'] ?? $durationMin)));
				$partEnd = clone $partStart;
				$partEnd->modify('+' . $partDuration . ' minutes');
				$segment = [
					'part' => $partNo,
					'slot_id' => 0,
					'time_db' => $partStart->format('Y-m-d H:i:s'),
					'time_to_db' => $partEnd->format('Y-m-d H:i:s'),
					'occupied_to_db' => $partEnd->format('Y-m-d H:i:s'),
					'start' => \DateTimeImmutable::createFromMutable($partStart),
					'end' => \DateTimeImmutable::createFromMutable($partEnd),
					'slot_capacity_total' => 0,
					'linked_search' => $partData['linked_search'] ?? null,
				];
				if (array_key_exists('remind_minutes', $payloadRow)) {
					$segment['remind_minutes'] = $payloadRow['remind_minutes'];
				}
				$segments[] = $segment;
			}
			if ($segments === []) {
				$event->updateEventResult(['success' => false, 'message' => 'Выберите занятия для записи']);
				return;
			}
			$coursePart = (int) $segments[0]['part'];
			$time = \DateTime::createFromImmutable($segments[0]['start']);
			$timeTo = \DateTime::createFromImmutable($segments[0]['end']);
			$timeDb = (string) $segments[0]['time_db'];
			$timeToDb = (string) $segments[0]['time_to_db'];
			if ($multiLessonCount > 1) {
				$serviceName = mb_substr($serviceName . ' — занятие ' . $coursePart . ' из ' . $multiLessonCount, 0, 255);
			}
		}
		if ($segments === []) {
			$segments = [[
				'part' => $bookingKind === 'course' ? $coursePart : 1,
				'slot_id' => $courseSlotId,
				'time_db' => $timeDb,
				'time_to_db' => $timeToDb,
				'occupied_to_db' => $occupiedToDb,
				'start' => \DateTimeImmutable::createFromMutable($time),
				'end' => \DateTimeImmutable::createFromMutable($occupiedTo),
				'slot_capacity_total' => (int) ($courseContext['slot_capacity_total'] ?? 0),
				'linked_search' => $bookingKind === 'course' ? ($courseContext['parts'][$coursePart]['linked_search'] ?? null) : null,
			]];
			foreach ($extraCourseSegments as $extra) {
				$segments[] = [
					'part' => (int) $extra['part'],
					'slot_id' => (int) $extra['slot_id'],
					'time_db' => $extra['time']->format('Y-m-d H:i:s'),
					'time_to_db' => $extra['time_to']->format('Y-m-d H:i:s'),
					'occupied_to_db' => $extra['time_to']->format('Y-m-d H:i:s'),
					'start' => \DateTimeImmutable::createFromMutable($extra['time']),
					'end' => \DateTimeImmutable::createFromMutable($extra['time_to']),
					'slot_capacity_total' => (int) $extra['slot_capacity_total'],
					'linked_search' => $courseContext['parts'][(int) $extra['part']]['linked_search'] ?? null,
				];
			}
		}
		if (
			$bookingKind === 'course'
			&& $multiLessonPayload !== null
			&& $multiLessonCount > 1
			&& $courseModeForSegments === 'fixed'
		) {
			$payloadByPart = [];
			foreach ($multiLessonPayload as $payloadRow) {
				$payloadPart = (int) ($payloadRow['part'] ?? 0);
				if ($payloadPart > 0) {
					$payloadByPart[$payloadPart] = $payloadRow;
				}
			}
			foreach ($segments as $segmentIndex => $segment) {
				$segmentPart = (int) ($segment['part'] ?? 1);
				if (!isset($payloadByPart[$segmentPart]) || !array_key_exists('remind_minutes', $payloadByPart[$segmentPart])) {
					continue;
				}
				$segments[$segmentIndex]['remind_minutes'] = $payloadByPart[$segmentPart]['remind_minutes'];
			}
		}

		if ($bookingKind === 'course') {
			$seenLinkedSearches = [];
			foreach ($segments as $segment) {
				$link = is_array($segment['linked_search'] ?? null) ? $segment['linked_search'] : null;
				$linkedSearchId = (int) ($link['search_id'] ?? 0);
				if ($linkedSearchId <= 0) continue;
				if (isset($seenLinkedSearches[$linkedSearchId])) {
					$event->updateEventResult(['success' => false, 'message' => 'Один «Поиск моделей» привязан к нескольким занятиям курса']);
					return;
				}
				if (self::hasUserSearchBooking($db, (int) $user->id, $linkedSearchId)) {
					$event->updateEventResult(['success' => false, 'message' => 'Вы уже записаны в привязанный «Поиск моделей»']);
					return;
				}
				$linkedSlotId = (int) ($link['search_slot_id'] ?? 0);
				$linkedContext = self::loadSearchContext($db, $linkedSearchId, $masterId, $linkedSlotId);
				if ($linkedContext === null) {
					$event->updateEventResult(['success' => false, 'message' => 'Привязанный «Поиск моделей» не найден или больше не активен']);
					return;
				}
				$fixedLinked = trim((string) ($linkedContext['booking_mode'] ?? 'free')) === 'fixed';
				try {
					if ($fixedLinked) {
						$linkedStart = new \DateTimeImmutable((string) $linkedContext['slot_start_utc'], $utc);
						$linkedEnd = new \DateTimeImmutable((string) $linkedContext['slot_end_utc'], $utc);
					} else {
						$linkedStart = new \DateTimeImmutable((string) $segment['time_db'], $utc);
						$linkedEnd = $linkedStart->modify('+' . max(15, (int) ($linkedContext['duration_min'] ?? 60)) . ' minutes');
						$linkedSlotId = 0;
					}
				} catch (\Throwable $e) {
					$event->updateEventResult(['success' => false, 'message' => 'У привязанного «Поиска моделей» указано неверное время']);
					return;
				}
				$linkedSearchSegments[] = [
					'search_id' => $linkedSearchId,
					'search_slot_id' => $linkedSlotId,
					'course_slot_id' => (int) $segment['slot_id'],
					'time_db' => $linkedStart->format('Y-m-d H:i:s'),
					'time_to_db' => $linkedEnd->format('Y-m-d H:i:s'),
					'start' => $linkedStart,
					'end' => $linkedEnd,
					'context' => $linkedContext,
					'service_name' => (string) ($linkedContext['service_name'] ?? 'Поиск моделей'),
				];
				$seenLinkedSearches[$linkedSearchId] = true;
			}
		}

		$nowUtc = new \DateTimeImmutable('now', $utc);
		foreach ($segments as $segment) {
			if ($segment['start'] <= $nowUtc) {
				$event->updateEventResult(['success' => false, 'message' => count($segments) > 1 ? 'Курс уже начался, запись закрыта' : 'Нельзя записаться на прошедшее время']);
				return;
			}
			$scheduleCheck = self::validateMasterSchedule($masterId, $segment['start'], $segment['end'], $masterTimezone);
			if (!$scheduleCheck['ok']) {
				$event->updateEventResult(['success' => false, 'message' => (string) ($scheduleCheck['message'] ?? 'Время вне расписания мастера')]);
				return;
			}
		}

		foreach ($linkedSearchSegments as $linkedSegment) {
			if ($linkedSegment['start'] <= $nowUtc) {
				$event->updateEventResult(['success' => false, 'message' => 'Время привязанного «Поиска моделей» уже прошло']);
				return;
			}
			$scheduleCheck = self::validateMasterSchedule($masterId, $linkedSegment['start'], $linkedSegment['end'], $masterTimezone);
			if (!$scheduleCheck['ok']) {
				$event->updateEventResult(['success' => false, 'message' => (string) ($scheduleCheck['message'] ?? 'Время привязанного поиска вне расписания мастера')]);
				return;
			}
		}

		foreach ($segments as $segment) {
			$conflict = self::bookingCreateConflictMessage(
				$db,
				$table,
				(int) $user->id,
				$masterId,
				$bookingKind,
				$courseId,
				(int) $segment['slot_id'],
				$searchId,
				$searchSlotId,
				$segment['time_db'],
				$segment['occupied_to_db'],
				self::courseContextForSegment($courseContext, $segment),
				$searchContext,
				$hasCourseBookingColumns,
				$hasSearchBookingColumns,
				$segment['time_to_db'],
				$coursePartsReady ? (int) $segment['part'] : 0,
				(int) (($segment['linked_search']['search_slot_id'] ?? 0)),
				(int) (($segment['linked_search']['search_id'] ?? 0)),
				0,
				$bookingUserMayRepeatCourse
			);
			if ($conflict !== null) {
				$event->updateEventResult(['success' => false, 'message' => $conflict]);
				return;
			}
		}
		foreach ($linkedSearchSegments as $linkedSegment) {
			$conflict = self::bookingCreateConflictMessage(
				$db, $table, (int) $user->id, $masterId, 'search', 0,
				(int) $linkedSegment['course_slot_id'], (int) $linkedSegment['search_id'], (int) $linkedSegment['search_slot_id'],
				(string) $linkedSegment['time_db'], (string) $linkedSegment['time_to_db'], null,
				(array) $linkedSegment['context'], $hasCourseBookingColumns, $hasSearchBookingColumns,
				(string) $linkedSegment['time_to_db'], 0, 0, 0, (int) $linkedSegment['course_slot_id'],
				$bookingUserMayRepeatCourse
			);
			if ($conflict !== null) {
				$event->updateEventResult(['success' => false, 'message' => $conflict]);
				return;
			}
		}

		$columns = ['user_id', 'master_id', 'time', 'time_to', 'service_name'];
		$values = [(int) $user->id, $masterId, $db->quote($timeDb), $db->quote($timeToDb), $db->quote($serviceName)];
		if (!empty($catalogFullName) && isset($tableColumns['service_full_name'])) {
			$columns[] = 'service_full_name';
			$values[] = $db->quote(mb_substr($catalogFullName, 0, 255));
		}
		$extraColumnValues = [
			'comment' => $bookingExtras['comment'],
			'contact_name' => $bookingExtras['contact_name'],
			'contact_phone' => $bookingExtras['contact_phone'],
		];
		foreach ($extraColumnValues as $columnName => $columnValue) {
			if (isset($tableColumns[$columnName]) && $columnValue !== '') {
				$columns[] = $columnName;
				$values[] = $db->quote($columnValue);
			}
		}
		if (isset($tableColumns['source'])) {
			$columns[] = 'source';
			$values[] = $db->quote($bookingSource);
		}
		$optionalColumnValues = [
			'svc_id' => $catalogSvcId,
			'tag_id' => $catalogTagId,
			'price' => $catalogPrice,
			'time_sum' => $catalogTimeSum,
		];
		foreach ($optionalColumnValues as $columnName => $columnValue) {
			if (isset($tableColumns[$columnName]) && $columnValue > 0) {
				$columns[] = $columnName;
				$values[] = (string) $columnValue;
			}
		}
		if ($remindMinutes !== null && isset($tableColumns['remind_minutes'])) {
			$columns[] = 'remind_minutes';
			$values[] = (string) $remindMinutes;
		}
		if ($hasCourseBookingColumns) {
			$columns[] = 'booking_kind';
			$values[] = $db->quote($bookingKind);
			$columns[] = 'course_id';
			$values[] = $courseId > 0 ? (string) $courseId : 'NULL';
			$columns[] = 'course_slot_id';
			$values[] = $courseSlotId > 0 ? (string) $courseSlotId : 'NULL';
		}
		if ($coursePartsReady) {
			$columns[] = 'course_part';
			$values[] = (string) $coursePart;
		}
		if ($hasSearchBookingColumns) {
			$columns[] = 'search_id';
			$values[] = $searchId > 0 ? (string) $searchId : 'NULL';
			$columns[] = 'search_slot_id';
			$values[] = $searchSlotId > 0 ? (string) $searchSlotId : 'NULL';
		}
		if ($bookingKind === 'stock' && $stockServiceId > 0 && isset($tableColumns['stock_service_id'])) {
			$columns[] = 'stock_service_id';
			$values[] = (string) $stockServiceId;
		}
		$slotColumnIndex = array_search('course_slot_id', $columns, true);
		$partColumnIndex = array_search('course_part', $columns, true);
		$kindColumnIndex = array_search('booking_kind', $columns, true);
		$courseColumnIndex = array_search('course_id', $columns, true);
		$searchColumnIndex = array_search('search_id', $columns, true);
		$searchSlotColumnIndex = array_search('search_slot_id', $columns, true);
		$remindColumnIndex = array_search('remind_minutes', $columns, true);

		$lockHeld = false;
		$transactionStarted = false;
		$insertedIds = [];
		try {
			self::ensureOrderTableLoaded();
			if (!class_exists(OrderTable::class) || !OrderTable::acquireMasterBookingLock($db, $masterId)) {
				$event->updateEventResult(['success' => false, 'message' => 'Сейчас идёт другая запись к этому специалисту, попробуйте ещё раз']);
				return;
			}
			$lockHeld = true;
			if (!OrderTable::acquireUserBookingLocks($db, [(int) $user->id])) {
				$event->updateEventResult(['success' => false, 'message' => 'Сейчас идёт другая запись этого клиента, попробуйте ещё раз']);
				return;
			}

			$db->transactionStart();
			$transactionStarted = true;
			foreach ($segments as $segment) {
				self::lockBookingParents($db, $bookingKind, $masterId, $courseId, (int) $segment['slot_id'], $searchId, $searchSlotId);
			}
			foreach ($linkedSearchSegments as $linkedSegment) {
				self::lockBookingParents($db, 'search', $masterId, 0, 0, (int) $linkedSegment['search_id'], (int) $linkedSegment['search_slot_id']);
			}

			foreach ($segments as $segment) {
				$conflict = self::bookingCreateConflictMessage(
					$db,
					$table,
					(int) $user->id,
					$masterId,
					$bookingKind,
					$courseId,
					(int) $segment['slot_id'],
					$searchId,
					$searchSlotId,
					$segment['time_db'],
					$segment['time_to_db'],
					self::courseContextForSegment($courseContext, $segment),
					$searchContext,
					$hasCourseBookingColumns,
					$hasSearchBookingColumns,
					$segment['time_to_db'],
					$coursePartsReady ? (int) $segment['part'] : 0,
					(int) (($segment['linked_search']['search_slot_id'] ?? 0)),
					(int) (($segment['linked_search']['search_id'] ?? 0)),
					0,
					$bookingUserMayRepeatCourse
				);
				if ($conflict !== null) {
					$db->transactionRollback();
					$transactionStarted = false;
					$event->updateEventResult(['success' => false, 'message' => $conflict]);
					return;
				}
			}
			foreach ($linkedSearchSegments as $linkedSegment) {
				$conflict = self::bookingCreateConflictMessage(
					$db, $table, (int) $user->id, $masterId, 'search', 0,
					(int) $linkedSegment['course_slot_id'], (int) $linkedSegment['search_id'], (int) $linkedSegment['search_slot_id'],
					(string) $linkedSegment['time_db'], (string) $linkedSegment['time_to_db'], null,
					(array) $linkedSegment['context'], $hasCourseBookingColumns, $hasSearchBookingColumns,
					(string) $linkedSegment['time_to_db'], 0, 0, 0, (int) $linkedSegment['course_slot_id'],
					$bookingUserMayRepeatCourse
				);
				if ($conflict !== null) {
					$db->transactionRollback(); $transactionStarted = false;
					$event->updateEventResult(['success' => false, 'message' => $conflict]); return;
				}
			}

			if ($bookingKind === 'stock') {
				self::reserveStockOffer($db, $stockServiceId, $masterId);
			}
			foreach ($segments as $segment) {
				$rowValues = $values;
				$rowValues[2] = $db->quote($segment['time_db']);
				$rowValues[3] = $db->quote($segment['time_to_db']);
				if ($slotColumnIndex !== false) {
					$rowValues[$slotColumnIndex] = (int) $segment['slot_id'] > 0 ? (string) (int) $segment['slot_id'] : 'NULL';
				}
				if ($partColumnIndex !== false) {
					$rowValues[$partColumnIndex] = (string) (int) $segment['part'];
				}
				if ($remindColumnIndex !== false) {
					$segmentRemind = array_key_exists('remind_minutes', $segment)
						? self::validatedRemindMinutes($segment['remind_minutes'])
						: $remindMinutes;
					$rowValues[$remindColumnIndex] = $segmentRemind !== null ? (string) $segmentRemind : 'NULL';
				}
				$db->setQuery(
					'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', array_map([$db, 'quoteName'], $columns)) . ') VALUES (' . implode(', ', $rowValues) . ')'
				)->execute();
				$insertedIds[] = (int) $db->insertid();
			}
			foreach ($linkedSearchSegments as $linkedSegment) {
				$rowValues = $values;
				$rowValues[2] = $db->quote($linkedSegment['time_db']);
				$rowValues[3] = $db->quote($linkedSegment['time_to_db']);
				$rowValues[4] = $db->quote(mb_substr((string) $linkedSegment['service_name'], 0, 255));
				if ($kindColumnIndex !== false) $rowValues[$kindColumnIndex] = $db->quote('search');
				if ($courseColumnIndex !== false) $rowValues[$courseColumnIndex] = 'NULL';
				if ($slotColumnIndex !== false) $rowValues[$slotColumnIndex] = 'NULL';
				if ($partColumnIndex !== false) $rowValues[$partColumnIndex] = '1';
				if ($searchColumnIndex !== false) $rowValues[$searchColumnIndex] = (string) (int) $linkedSegment['search_id'];
				if ($searchSlotColumnIndex !== false) $rowValues[$searchSlotColumnIndex] = (int) $linkedSegment['search_slot_id'] > 0 ? (string) (int) $linkedSegment['search_slot_id'] : 'NULL';
				$db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', array_map([$db, 'quoteName'], $columns)) . ') VALUES (' . implode(', ', $rowValues) . ')')->execute();
				$insertedIds[] = (int) $db->insertid();
			}
			$db->transactionCommit();
			$transactionStarted = false;
		} catch (\Throwable $e) {
			if ($transactionStarted) {
				try {
					$db->transactionRollback();
				} catch (\Throwable $rollbackError) {
				}
			}
			$rawMsg = $e->getMessage();
			$msg = $rawMsg;
			if (strpos($msg, 'Duplicate entry') !== false) {
				if (strpos($msg, 'uniq_user_course_id') !== false) {
					$msg = 'Вы уже записаны на этот курс';
				} elseif (strpos($msg, 'uniq_user_search_id') !== false) {
					$msg = 'Вы уже записаны на это предложение поиска';
				} else {
					$msg = 'Запись на это время уже есть';
				}
			}
			if ($msg === 'stock-sold-out') {
				$msg = 'Акция закончилась';
			} elseif ($msg === 'stock-not-found') {
				$msg = 'Акция не найдена';
			} elseif ($msg === 'course-not-found') {
				$msg = 'Курс или слот курса не найден';
			} elseif ($msg === 'search-not-found') {
				$msg = 'Предложение поиска или слот не найден';
			}
			$knownMessages = [
				'Вы уже записаны на этот курс',
				'Вы уже записаны на это предложение поиска',
				'Запись на это время уже есть',
				'Акция закончилась',
				'Акция не найдена',
				'Курс или слот курса не найден',
				'Предложение поиска или слот не найден',
			];
			if (!in_array($msg, $knownMessages, true)) {
				\Joomla\CMS\Log\Log::add('lkbooking save failed: ' . $rawMsg, \Joomla\CMS\Log\Log::ERROR, 'lkbooking');
				self::guardNote('booking_save_failed', ['master_id' => $masterId]);
				$msg = 'Не удалось сохранить запись. Попробуйте ещё раз.';
			}
			$event->updateEventResult(['success' => false, 'message' => 'Ошибка сохранения: ' . $msg]);
			return;
		} finally {
			if ($lockHeld) {
				OrderTable::releaseMasterBookingLock($db, $masterId);
			}
		}

		foreach ($segments as $index => $segment) {
			$order = [
				'id'           => (int) ($insertedIds[$index] ?? 0),
				'user_id'      => (int) $user->id,
				'master_id'    => $masterId,
				'time'         => $segment['time_db'],
				'time_to'      => $segment['time_to_db'],
				'service_name' => $serviceName,
				'booking_kind' => $bookingKind,
				'course_id'    => $courseId > 0 ? $courseId : null,
				'course_slot_id' => (int) $segment['slot_id'] > 0 ? (int) $segment['slot_id'] : null,
				'search_id'    => $searchId > 0 ? $searchId : null,
				'search_slot_id' => $searchSlotId > 0 ? $searchSlotId : null,
			];

			self::guardRecord('created', $order);
			if ($index === 0 && class_exists(BookingNotifyHelper::class)) {
				BookingNotifyHelper::notifyConfirmedOrRescheduled($order);
			}
		}

		foreach ($linkedSearchSegments as $index => $linkedSegment) {
			self::guardRecord('created', [
				'id' => (int) ($insertedIds[count($segments) + $index] ?? 0), 'user_id' => (int) $user->id,
				'master_id' => $masterId, 'time' => $linkedSegment['time_db'], 'time_to' => $linkedSegment['time_to_db'],
				'service_name' => $linkedSegment['service_name'], 'booking_kind' => 'search',
				'course_id' => null, 'course_slot_id' => null, 'search_id' => $linkedSegment['search_id'],
				'search_slot_id' => $linkedSegment['search_slot_id'] ?: null,
			]);
		}
		$event->updateEventResult(['success' => true, 'message' => count($segments) > 1 ? 'Вы записались на все занятия курса!' : 'Вы записались!']);
	}

	/**
	 * Booking-limit context of one lesson: fixed lessons are limited by the seats of their own slot.
	 *
	 * @param array<string,mixed>|null $courseContext
	 * @param array<string,mixed> $segment
	 * @return array<string,mixed>|null
	 */
	private static function courseContextForSegment(?array $courseContext, array $segment): ?array
	{
		if ($courseContext === null) {
			return null;
		}
		$courseContext['slot_capacity_total'] = (int) ($segment['slot_capacity_total'] ?? 0);
		$part = $courseContext['parts'][(int) ($segment['part'] ?? 1)] ?? null;
		$courseContext['part_capacity'] = is_array($part) ? (int) ($part['capacity'] ?? 0) : 0;

		return $courseContext;
	}

	private static function guardClass(): ?string
	{
		$class = \Joomla\Plugin\User\Vigling\Helper\SiteGuardHelper::class;
		if (!class_exists($class, false)) {
			$path = JPATH_PLUGINS . '/user/vigling/src/Helper/SiteGuardHelper.php';
			if (is_file($path)) {
				require_once $path;
			}
		}

		return class_exists($class, false) ? $class : null;
	}

	private static function guardEnabled(string $flag): bool
	{
		try {
			$class = self::guardClass();

			return $class === null || $class::enabled($flag);
		} catch (\Throwable $e) {
			return true;
		}
	}

	private static function guardDisabledMessage(string $flag): string
	{
		try {
			$class = self::guardClass();
			if ($class !== null) {
				return $class::disabledMessage($flag);
			}
		} catch (\Throwable $e) {
		}

		return 'Запись временно недоступна. Попробуйте позже.';
	}

	private static function guardAllowCreate(int $userId): bool
	{
		try {
			$class = self::guardClass();

			return $class === null || $class::allowBookingCreate($userId);
		} catch (\Throwable $e) {
			return true;
		}
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private static function guardRecord(string $action, array $order): void
	{
		try {
			$class = self::guardClass();
			if ($class !== null) {
				$class::record($action, $order);
			}
		} catch (\Throwable $e) {
		}
	}

	/**
	 * @param array<string, scalar|null> $context
	 */
	private static function guardNote(string $event, array $context): void
	{
		try {
			$class = self::guardClass();
			if ($class !== null) {
				$class::note($event, $context);
			}
		} catch (\Throwable $e) {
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

	/**
	 * @param array<string,mixed>|null $courseContext
	 * @param array<string,mixed>|null $searchContext
	 */
	private static function bookingCreateConflictMessage(
		\Joomla\Database\DatabaseInterface $db,
		string $tableName,
		int $userId,
		int $masterId,
		string $bookingKind,
		int $courseId,
		int $courseSlotId,
		int $searchId,
		int $searchSlotId,
		string $timeDb,
		string $timeToDb,
		?array $courseContext,
		?array $searchContext,
		bool $hasCourseBookingColumns,
		bool $hasSearchBookingColumns,
		string $presenceEndDb = '',
		int $coursePart = 0,
		int $linkedSearchSlotId = 0,
		int $linkedSearchId = 0,
		int $linkedCourseSlotId = 0,
		bool $allowRepeatCourseBooking = false
	): ?string {
		$groupSlotId = $bookingKind === 'course' ? $courseSlotId : ($bookingKind === 'search' ? $searchSlotId : 0);
		if ($groupSlotId > 0 && self::groupSlotHasOpenReschedule($db, $bookingKind, $groupSlotId)) {
			return 'Мастер согласует перенос с участниками, запись временно закрыта. Попробуйте позже.';
		}
		$multiLesson = $bookingKind === 'course' && count((array) ($courseContext['parts'] ?? [])) > 1;
		$isFreeMultiLesson = $multiLesson && $courseSlotId <= 0 && $coursePart > 0;
		if (
			!$allowRepeatCourseBooking
			&& $bookingKind === 'course'
			&& self::hasUserCourseBooking($db, $userId, $courseId, $isFreeMultiLesson ? $coursePart : 0)
		) {
			return $isFreeMultiLesson ? 'Вы уже записаны на это занятие курса' : 'Вы уже записаны на этот курс';
		}
		if ($bookingKind === 'search' && self::hasUserSearchBooking($db, $userId, $searchId)) {
			return 'Вы уже записаны на это предложение поиска';
		}

		if ($bookingKind === 'course' && $courseSlotId > 0) {
			$capacityTotal = (int) ($courseContext['slot_capacity_total'] ?? 0);
			if ($capacityTotal > 0 && self::countCourseBookings($db, $courseId, $courseSlotId) >= $capacityTotal) {
				return 'На курсе больше нет свободных мест';
			}
			$courseCapacity = (int) ($courseContext['capacity'] ?? 0);
			if ($multiLesson && $courseCapacity > 0 && self::countCourseBookings($db, $courseId, 0) >= $courseCapacity) {
				return 'На курсе больше нет свободных мест';
			}
		} elseif ($bookingKind === 'course') {
			$capacityTotal = (int) ($courseContext['capacity'] ?? 0);
			$alreadyParticipant = $isFreeMultiLesson && self::hasUserCourseBooking($db, $userId, $courseId, 0);
			if (!$alreadyParticipant && $capacityTotal > 0 && self::countCourseBookings($db, $courseId, 0) >= $capacityTotal) {
				return 'На курсе больше нет свободных мест';
			}
			$partCapacity = (int) ($courseContext['part_capacity'] ?? 0);
			if ($isFreeMultiLesson && $partCapacity > 0 && self::countCourseBookings($db, $courseId, 0, $coursePart) >= $partCapacity) {
				return 'На это занятие больше нет свободных мест';
			}
			$concurrent = max(1, (int) ($courseContext['concurrent_participants'] ?? 1));
			if ($capacityTotal > 0) {
				$concurrent = min($concurrent, $capacityTotal);
			}
			if (self::countCourseBookingsOverlapOtherStart($db, $courseId, $timeDb, $timeToDb, $coursePart) > 0) {
				return 'Это время занято курсом';
			}
			if (self::countCourseBookingsAtStart($db, $courseId, $timeDb, $coursePart) >= $concurrent) {
				return 'На это время больше нет мест в группе';
			}
		}

		if ($bookingKind === 'search' && $searchSlotId > 0) {
			$capacityTotal = (int) ($searchContext['slot_capacity_total'] ?? 0);
			if ($capacityTotal > 0 && self::countSearchBookings($db, $searchId, $searchSlotId) >= $capacityTotal) {
				return 'На этом предложении поиска больше нет свободных мест';
			}
		} elseif ($bookingKind === 'search') {
			$capacityTotal = (int) ($searchContext['capacity'] ?? 0);
			if ($capacityTotal > 0 && self::countSearchBookings($db, $searchId, 0) >= $capacityTotal) {
				return 'На этом предложении поиска больше нет свободных мест';
			}
		}

		if (self::hasUserBookingOverlap($db, $tableName, $userId, $masterId, $timeDb, $presenceEndDb !== '' ? $presenceEndDb : $timeToDb)) {
			return 'У вас уже есть запись на это время к другому специалисту';
		}

		if (self::hasCourseSlotsOverlap($db, $masterId, $timeDb, $timeToDb, $bookingKind === 'course' ? $courseSlotId : $linkedCourseSlotId)) {
			return $bookingKind === 'course' ? 'На данное время запланирован другой курс' : 'Это время занято курсом';
		}
		if (self::hasSearchSlotsOverlap($db, $masterId, $timeDb, $timeToDb, $bookingKind === 'search' ? $searchSlotId : $linkedSearchSlotId)) {
			return $bookingKind === 'search' ? 'На данное время запланирован другой поиск' : 'Это время занято поиском';
		}
		if (self::hasBookingsOverlap($db, $tableName, $masterId, $timeDb, $timeToDb, $bookingKind, $courseSlotId, $searchSlotId, $hasCourseBookingColumns, $hasSearchBookingColumns, $courseId, $linkedSearchId, $linkedCourseSlotId)) {
			return ($bookingKind === 'course' || $bookingKind === 'search') ? 'На данное время запланировано другое' : 'Это время уже занято';
		}

		return null;
	}

	private static function lockBookingParents(
		\Joomla\Database\DatabaseInterface $db,
		string $bookingKind,
		int $masterId,
		int $courseId,
		int $courseSlotId,
		int $searchId,
		int $searchSlotId
	): void {
		if ($bookingKind === 'course' && $courseId > 0) {
			$db->setQuery(
				'SELECT ' . $db->quoteName('id')
				. ' FROM ' . $db->quoteName('#__vigling_user_courses')
				. ' WHERE ' . $db->quoteName('id') . ' = ' . $courseId
				. ' AND ' . $db->quoteName('user_id') . ' = ' . $masterId
				. ' FOR UPDATE'
			);
			if (!(int) $db->loadResult()) {
				throw new \RuntimeException('course-not-found');
			}
			if ($courseSlotId > 0) {
				$db->setQuery(
					'SELECT ' . $db->quoteName('id')
					. ' FROM ' . $db->quoteName('#__vigling_course_slots')
					. ' WHERE ' . $db->quoteName('id') . ' = ' . $courseSlotId
					. ' AND ' . $db->quoteName('course_id') . ' = ' . $courseId
					. ' FOR UPDATE'
				);
				if (!(int) $db->loadResult()) {
					throw new \RuntimeException('course-not-found');
				}
			}
		}
		if ($bookingKind === 'search' && $searchId > 0) {
			$db->setQuery(
				'SELECT ' . $db->quoteName('id')
				. ' FROM ' . $db->quoteName('#__vigling_user_searches')
				. ' WHERE ' . $db->quoteName('id') . ' = ' . $searchId
				. ' AND ' . $db->quoteName('user_id') . ' = ' . $masterId
				. ' FOR UPDATE'
			);
			if (!(int) $db->loadResult()) {
				throw new \RuntimeException('search-not-found');
			}
			if ($searchSlotId > 0) {
				$db->setQuery(
					'SELECT ' . $db->quoteName('id')
					. ' FROM ' . $db->quoteName('#__vigling_search_slots')
					. ' WHERE ' . $db->quoteName('id') . ' = ' . $searchSlotId
					. ' AND ' . $db->quoteName('search_id') . ' = ' . $searchId
					. ' FOR UPDATE'
				);
				if (!(int) $db->loadResult()) {
					throw new \RuntimeException('search-not-found');
				}
			}
		}
	}

	private static function reserveStockOffer(\Joomla\Database\DatabaseInterface $db, int $stockServiceId, int $masterId): void
	{
		$query = $db->getQuery(true)
			->select([$db->quoteName('id'), $db->quoteName('count_stock')])
			->from($db->quoteName('#__vigling_user_stock_services'))
			->where($db->quoteName('id') . ' = ' . (int) $stockServiceId)
			->where($db->quoteName('user_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('is_active') . ' = 1')
			->setLimit(1);
		$db->setQuery($query);
		$row = $db->loadObject();
		if (!$row) {
			throw new \RuntimeException('stock-not-found');
		}
		$countStock = $row->count_stock ?? 0;
		if ((int) $countStock <= 0) {
			throw new \RuntimeException('stock-sold-out');
		}

		$query = $db->getQuery(true)
			->update($db->quoteName('#__vigling_user_stock_services'))
			->set($db->quoteName('count_stock') . ' = ' . $db->quoteName('count_stock') . ' - 1')
			->where($db->quoteName('id') . ' = ' . (int) $stockServiceId)
			->where($db->quoteName('user_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('is_active') . ' = 1')
			->where($db->quoteName('count_stock') . ' > 0');
		$db->setQuery($query)->execute();
		if ((int) $db->getAffectedRows() !== 1) {
			throw new \RuntimeException('stock-sold-out');
		}
	}

	/**
	 * @return array{ok:bool,message:string}
	 */
	private static function validateMasterSchedule(int $masterId, \DateTimeImmutable $startUtc, \DateTimeImmutable $endUtc, string $siteOffset): array
	{
		$schedule = self::loadMasterScheduleByDay($masterId);
		if ($schedule === []) {
			return ['ok' => true, 'message' => ''];
		}

		try {
			$siteTz = new \DateTimeZone($siteOffset !== '' ? $siteOffset : 'UTC');
		} catch (\Throwable $e) {
			$siteTz = new \DateTimeZone('UTC');
		}

		$startLocal = $startUtc->setTimezone($siteTz);
		$endLocal = $endUtc->setTimezone($siteTz);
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
	 * One person cannot be at two specialists at once, whether the person is a client or a specialist
	 * attending someone else's service or course. Self-bookings (master_id = user_id) are made for
	 * people outside the site and are not counted.
	 */
	private static function hasUserBookingOverlap(\Joomla\Database\DatabaseInterface $db, string $tableName, int $userId, int $masterId, string $startUtc, string $endUtc): bool
	{
		if ($userId <= 0 || $userId === $masterId) {
			return false;
		}
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName($tableName))
			->where($db->quoteName('user_id') . ' = ' . $userId)
			->where($db->quoteName('master_id') . ' <> ' . $userId)
			->where($db->quoteName('time') . ' < ' . $db->quote($endUtc))
			->where($db->quoteName('time_to') . ' > ' . $db->quote($startUtc));
		$db->setQuery($query);

		return ((int) $db->loadResult()) > 0;
	}

	private static function groupSlotHasOpenReschedule(\Joomla\Database\DatabaseInterface $db, string $kind, int $slotId): bool
	{
		$path = JPATH_SITE . '/components/com_orders/src/Helper/GroupRescheduleHelper.php';
		if (!class_exists(\Viglin\Component\Orders\Site\Helper\GroupRescheduleHelper::class, false) && is_file($path)) {
			require_once $path;
		}
		if (!class_exists(\Viglin\Component\Orders\Site\Helper\GroupRescheduleHelper::class, false)) {
			return false;
		}
		$helper = \Viglin\Component\Orders\Site\Helper\GroupRescheduleHelper::class;

		return $helper::isAvailable($db) && $helper::blockingProposalForSlot($db, $kind, $slotId) !== null;
	}

	private static function occupiedEndSql(\Joomla\Database\DatabaseInterface $db, string $tableName): string
	{
		$columns = array_change_key_case($db->getTableColumns($tableName, false), CASE_LOWER);
		$timeTo = $db->quoteName('time_to');
		if (!isset($columns['time_sum'])) {
			return $timeTo;
		}
		$time = $db->quoteName('time');
		$timeSum = $db->quoteName('time_sum');

		return '(CASE WHEN ' . $timeSum . ' > TIMESTAMPDIFF(MINUTE, ' . $time . ', ' . $timeTo . ')'
			. ' THEN DATE_ADD(' . $time . ', INTERVAL ' . $timeSum . ' MINUTE) ELSE ' . $timeTo . ' END)';
	}

	private static function hasBookingsOverlap(\Joomla\Database\DatabaseInterface $db, string $tableName, int $masterId, string $startUtc, string $endUtc, string $bookingKind = 'service', int $courseSlotId = 0, int $searchSlotId = 0, bool $hasCourseBookingColumns = false, bool $hasSearchBookingColumns = false, int $courseId = 0, int $linkedSearchId = 0, int $linkedCourseSlotId = 0): bool
	{
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName($tableName))
			->where($db->quoteName('master_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('time') . ' < ' . $db->quote($endUtc))
			->where(self::occupiedEndSql($db, $tableName) . ' > ' . $db->quote($startUtc));
		if ($hasCourseBookingColumns && $bookingKind === 'course' && $courseId > 0) {
			$query->where(
				'NOT (' .
				$db->quoteName('booking_kind') . ' = ' . $db->quote('course') .
				' AND ' . $db->quoteName('course_id') . ' = ' . (int) $courseId .
				')'
			);
		} elseif ($hasCourseBookingColumns && $bookingKind === 'course' && $courseSlotId > 0) {
			$query->where(
				'NOT (' .
				$db->quoteName('booking_kind') . ' = ' . $db->quote('course') .
				' AND ' . $db->quoteName('course_slot_id') . ' = ' . (int) $courseSlotId .
				')'
			);
		}
		if ($hasSearchBookingColumns && $linkedSearchId > 0) {
			$query->where('NOT (' . $db->quoteName('booking_kind') . ' = ' . $db->quote('search') . ' AND ' . $db->quoteName('search_id') . ' = ' . $linkedSearchId . ')');
		}
		if ($hasCourseBookingColumns && $linkedCourseSlotId > 0) {
			$query->where('NOT (' . $db->quoteName('booking_kind') . ' = ' . $db->quote('course') . ' AND ' . $db->quoteName('course_slot_id') . ' = ' . $linkedCourseSlotId . ')');
		}
		if ($hasSearchBookingColumns && $bookingKind === 'search' && $searchSlotId > 0) {
			$query->where(
				'NOT (' .
				$db->quoteName('booking_kind') . ' = ' . $db->quote('search') .
				' AND ' . $db->quoteName('search_slot_id') . ' = ' . (int) $searchSlotId .
				')'
			);
		}
		$db->setQuery($query);
		return ((int) $db->loadResult()) > 0;
	}

	private static function hasCourseSlotsOverlap(\Joomla\Database\DatabaseInterface $db, int $masterId, string $startUtc, string $endUtc, int $excludeCourseSlotId = 0): bool
	{
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_course_slots'))
			->where($db->quoteName('master_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('is_active') . ' = 1')
			->where($db->quoteName('starts_at_utc') . ' < ' . $db->quote($endUtc))
			->where($db->quoteName('ends_at_utc') . ' > ' . $db->quote($startUtc));
		if ($excludeCourseSlotId > 0) {
			$query->where($db->quoteName('id') . ' <> ' . (int) $excludeCourseSlotId);
		}
		$db->setQuery($query);
		return ((int) $db->loadResult()) > 0;
	}

	private static function hasSearchSlotsOverlap(\Joomla\Database\DatabaseInterface $db, int $masterId, string $startUtc, string $endUtc, int $excludeSearchSlotId = 0): bool
	{
		try {
			$query = $db->getQuery(true)
				->select('COUNT(*)')
				->from($db->quoteName('#__vigling_search_slots'))
				->where($db->quoteName('master_id') . ' = ' . (int) $masterId)
				->where($db->quoteName('is_active') . ' = 1')
				->where($db->quoteName('starts_at_utc') . ' < ' . $db->quote($endUtc))
				->where($db->quoteName('ends_at_utc') . ' > ' . $db->quote($startUtc));
			if ($excludeSearchSlotId > 0) {
				$query->where($db->quoteName('id') . ' <> ' . (int) $excludeSearchSlotId);
			}
			$db->setQuery($query);

			return ((int) $db->loadResult()) > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function loadCourseContext(\Joomla\Database\DatabaseInterface $db, int $courseId, int $masterId, int $courseSlotId = 0): ?array
	{
		if ($courseId <= 0 || $masterId <= 0) {
			return null;
		}

		$query = $db->getQuery(true)
			->select([
				$db->quoteName('c.id'),
				$db->quoteName('c.user_id'),
				$db->quoteName('c.title'),
				$db->quoteName('c.description'),
				$db->quoteName('c.duration_min'),
				$db->quoteName('c.capacity'),
				$db->quoteName('c.booking_mode'),
				$db->quoteName('slot.id', 'slot_id'),
				$db->quoteName('slot.starts_at_utc', 'slot_start_utc'),
				$db->quoteName('slot.ends_at_utc', 'slot_end_utc'),
				$db->quoteName('slot.capacity_total', 'slot_capacity_total'),
			]);
		$coursesService = '\\Joomla\\Plugin\\User\\Vigling\\Service\\UserCoursesService';
		$hasCoursesService = class_exists($coursesService);
		if ($hasCoursesService && $coursesService::ensureConcurrentParticipantsColumn($db)) {
			$query->select($db->quoteName('c.concurrent_participants'));
		}
		if ($hasCoursesService && $coursesService::lessonsSchemaReady($db)) {
			$query->select($db->quoteName('c.lessons_count'));
		}
		$slotJoinOn = $hasCoursesService
			? $coursesService::primarySlotJoinOn($db)
			: $db->quoteName('slot.course_id') . ' = ' . $db->quoteName('c.id') . ' AND ' . $db->quoteName('slot.is_active') . ' = 1';
		$query
			->from($db->quoteName('#__vigling_user_courses', 'c'))
			->join('LEFT', $db->quoteName('#__vigling_course_slots', 'slot') . ' ON ' . $slotJoinOn)
			->where($db->quoteName('c.id') . ' = ' . (int) $courseId)
			->where($db->quoteName('c.user_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('c.is_active') . ' = 1');
		if ($courseSlotId > 0) {
			$query->where($db->quoteName('slot.id') . ' = ' . (int) $courseSlotId);
		}
		$db->setQuery($query);
		$row = $db->loadAssoc();
		if (!$row) {
			return null;
		}

		$title = trim((string) ($row['title'] ?? $row['description'] ?? ''));
		$row['service_name'] = $title !== '' ? ('Курс: ' . $title) : 'Курс';
		$row['concurrent_participants'] = max(1, (int) ($row['concurrent_participants'] ?? 1));
		$capacity = max(1, (int) ($row['capacity'] ?? 1));
		if ($row['concurrent_participants'] > $capacity) {
			$row['concurrent_participants'] = $capacity;
		}
		$row['parts'] = [];
		if ($hasCoursesService) {
			try {
				$partsByCourse = $coursesService::loadCourseParts($db, [$row], true);
				$row['parts'] = (array) ($partsByCourse[(int) $row['id']] ?? []);
			} catch (\Throwable $e) {
				$row['parts'] = [];
			}
		}

		return $row;
	}

	/**
	 * Participants already booked into the same "any time" session (same start and, for multi-lesson courses, same lesson).
	 */
	private static function countCourseBookingsAtStart(\Joomla\Database\DatabaseInterface $db, int $courseId, string $startUtc, int $coursePart = 0): int
	{
		if ($courseId <= 0 || trim($startUtc) === '') {
			return 0;
		}

		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
			->where($db->quoteName('course_id') . ' = ' . (int) $courseId)
			->where($db->quoteName('time') . ' = ' . $db->quote($startUtc));
		if ($coursePart > 0) {
			$query->where($db->quoteName('course_part') . ' = ' . (int) $coursePart);
		}
		$db->setQuery($query);

		return (int) $db->loadResult();
	}

	/**
	 * Bookings of the same course that overlap the requested interval but belong to another session:
	 * a different start time or, for multi-lesson courses, a different lesson at the same time.
	 */
	private static function countCourseBookingsOverlapOtherStart(\Joomla\Database\DatabaseInterface $db, int $courseId, string $startUtc, string $endUtc, int $coursePart = 0): int
	{
		if ($courseId <= 0 || trim($startUtc) === '' || trim($endUtc) === '') {
			return 0;
		}

		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
			->where($db->quoteName('course_id') . ' = ' . (int) $courseId)
			->where($db->quoteName('time') . ' < ' . $db->quote($endUtc))
			->where($db->quoteName('time_to') . ' > ' . $db->quote($startUtc));
		if ($coursePart > 0) {
			$query->where(
				'(' . $db->quoteName('time') . ' <> ' . $db->quote($startUtc)
				. ' OR ' . $db->quoteName('course_part') . ' <> ' . (int) $coursePart . ')'
			);
		} else {
			$query->where($db->quoteName('time') . ' <> ' . $db->quote($startUtc));
		}
		$db->setQuery($query);

		return (int) $db->loadResult();
	}

	/**
	 * Without a slot or lesson filter this counts distinct participants: one client of a
	 * multi-lesson course has one booking row per lesson but takes a single seat.
	 */
	private static function countCourseBookings(\Joomla\Database\DatabaseInterface $db, int $courseId, int $courseSlotId = 0, int $coursePart = 0): int
	{
		if ($courseId <= 0) {
			return 0;
		}

		$query = $db->getQuery(true)
			->select(($courseSlotId > 0 || $coursePart > 0) ? 'COUNT(*)' : 'COUNT(DISTINCT ' . $db->quoteName('user_id') . ')')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
			->where($db->quoteName('course_id') . ' = ' . (int) $courseId);
		if ($courseSlotId > 0) {
			$query->where($db->quoteName('course_slot_id') . ' = ' . (int) $courseSlotId);
		}
		if ($coursePart > 0) {
			$query->where($db->quoteName('course_part') . ' = ' . (int) $coursePart);
		}
		$db->setQuery($query);

		return (int) $db->loadResult();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function loadSearchContext(\Joomla\Database\DatabaseInterface $db, int $searchId, int $masterId, int $searchSlotId = 0): ?array
	{
		if ($searchId <= 0 || $masterId <= 0) {
			return null;
		}

		$query = $db->getQuery(true)
			->select([
				$db->quoteName('s.id'),
				$db->quoteName('s.user_id'),
				$db->quoteName('s.title'),
				$db->quoteName('s.description'),
				$db->quoteName('s.duration_min'),
				$db->quoteName('s.capacity'),
				$db->quoteName('s.booking_mode'),
				$db->quoteName('slot.id', 'slot_id'),
				$db->quoteName('slot.starts_at_utc', 'slot_start_utc'),
				$db->quoteName('slot.ends_at_utc', 'slot_end_utc'),
				$db->quoteName('slot.capacity_total', 'slot_capacity_total'),
			])
			->from($db->quoteName('#__vigling_user_searches', 's'))
			->join('LEFT', $db->quoteName('#__vigling_search_slots', 'slot') . ' ON ' . $db->quoteName('slot.search_id') . ' = ' . $db->quoteName('s.id') . ' AND ' . $db->quoteName('slot.is_active') . ' = 1')
			->where($db->quoteName('s.id') . ' = ' . (int) $searchId)
			->where($db->quoteName('s.user_id') . ' = ' . (int) $masterId)
			->where($db->quoteName('s.is_active') . ' = 1');
		if ($searchSlotId > 0) {
			$query->where($db->quoteName('slot.id') . ' = ' . (int) $searchSlotId);
		}
		$db->setQuery($query);
		$row = $db->loadAssoc();
		if (!$row) {
			return null;
		}

		$title = trim((string) ($row['title'] ?? $row['description'] ?? ''));
		$row['service_name'] = $title !== '' ? ('Поиск моделей: ' . $title) : 'Поиск моделей';

		return $row;
	}

	private static function countSearchBookings(\Joomla\Database\DatabaseInterface $db, int $searchId, int $searchSlotId = 0): int
	{
		if ($searchId <= 0) {
			return 0;
		}

		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('search'))
			->where($db->quoteName('search_id') . ' = ' . (int) $searchId);
		if ($searchSlotId > 0) {
			$query->where($db->quoteName('search_slot_id') . ' = ' . (int) $searchSlotId);
		}
		$db->setQuery($query);

		return (int) $db->loadResult();
	}

	/**
	 * @param int $coursePart Lesson number to check; 0 checks any lesson of the course.
	 */
	private static function hasUserCourseBooking(\Joomla\Database\DatabaseInterface $db, int $userId, int $courseId, int $coursePart = 0): bool
	{
		if ($userId <= 0 || $courseId <= 0) {
			return false;
		}

		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('user_id') . ' = ' . (int) $userId)
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
			->where($db->quoteName('course_id') . ' = ' . (int) $courseId);
		if ($coursePart > 0) {
			$query->where($db->quoteName('course_part') . ' = ' . (int) $coursePart);
		}
		$db->setQuery($query);

		return ((int) $db->loadResult()) > 0;
	}

	private static function hasUserSearchBooking(\Joomla\Database\DatabaseInterface $db, int $userId, int $searchId): bool
	{
		if ($userId <= 0 || $searchId <= 0) {
			return false;
		}

		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__vigling_bookings'))
			->where($db->quoteName('user_id') . ' = ' . (int) $userId)
			->where($db->quoteName('booking_kind') . ' = ' . $db->quote('search'))
			->where($db->quoteName('search_id') . ' = ' . (int) $searchId);
		$db->setQuery($query);

		return ((int) $db->loadResult()) > 0;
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
			$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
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

		if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
			foreach ([
				JPATH_PLUGINS . '/user/vigling/src/Helper/WorkScheduleHelper.php',
				(defined('JPATH_THEMES') ? JPATH_THEMES : JPATH_ROOT . '/templates') . '/ryba/helpers/WorkScheduleHelper.php',
			] as $vgWorkScheduleFile) {
				if (is_file($vgWorkScheduleFile)) {
					require_once $vgWorkScheduleFile;
					break;
				}
			}
		}
		if (!function_exists('vigling_profile_ranges_by_day')) {
			$vgScheduleTimes = (defined('JPATH_THEMES') ? JPATH_THEMES : JPATH_ROOT . '/templates') . '/ryba/html/com_users/profile/schedule_times.php';
			if (is_file($vgScheduleTimes)) {
				require_once $vgScheduleTimes;
			}
		}

		if (class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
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

	private static function getUserTimezoneById(int $userId, string $fallback = 'UTC'): string
	{
		$fallback = trim($fallback) !== '' ? trim($fallback) : 'UTC';
		if ($userId <= 0) {
			return $fallback;
		}
		try {
			$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
			$query = $db->getQuery(true)
				->select($db->quoteName('params'))
				->from($db->quoteName('#__users'))
				->where($db->quoteName('id') . ' = ' . (int) $userId);
			$db->setQuery($query);
			$paramsRaw = (string) ($db->loadResult() ?? '');
			$params = json_decode($paramsRaw, true);
			if (is_array($params) && !empty($params['timezone']) && is_string($params['timezone'])) {
				$tz = trim((string) $params['timezone']);
				if ($tz !== '') {
					try {
						new \DateTimeZone($tz);
						return $tz;
					} catch (\Throwable $e) {
					}
				}
			}
		} catch (\Throwable $e) {
		}
		return $fallback;
	}

	/**
	 * @return array{comment: string, contact_name: string, contact_phone: string}
	 */
	private static function bookingExtrasFromInput($input): array
	{
		$note = self::clipUtf8((string) $input->post->get('note', '', 'string'), 500);
		$name = self::clipUtf8((string) $input->post->get('name', '', 'string'), 150);
		if ($name === '') {
			$name = self::clipUtf8((string) $input->post->get('qa_name', '', 'string'), 150);
		}
		$phone = self::clipUtf8((string) $input->post->get('telefon', '', 'raw'), 50);
		if ($phone === '') {
			$phone = self::clipUtf8((string) $input->post->get('qa_phone', '', 'raw'), 50);
		}
		$phone = trim((string) preg_replace('/[^\d+\s()\-]/', '', $phone));
		$phone = self::clipUtf8($phone, 50);

		return [
			'comment' => $note,
			'contact_name' => $name,
			'contact_phone' => $phone,
		];
	}

	private static function remindMinutesFromInput($input): ?int
	{
		return self::validatedRemindMinutes($input->post->get('remind_minutes', '', 'string'));
	}

	private static function validatedRemindMinutes($raw): ?int
	{
		$raw = trim((string) $raw);
		if ($raw === '' || !ctype_digit($raw)) {
			return null;
		}
		$helper = JPATH_SITE . '/components/com_pushnotify/src/Helper/UserNotifyChoices.php';
		if (!class_exists(\Viglin\Component\Pushnotify\Site\Helper\UserNotifyChoices::class, false) && is_file($helper)) {
			require_once $helper;
		}
		if (!class_exists(\Viglin\Component\Pushnotify\Site\Helper\UserNotifyChoices::class, false)) {
			return null;
		}
		$minutes = (int) $raw;

		return isset(\Viglin\Component\Pushnotify\Site\Helper\UserNotifyChoices::REMINDERS[$minutes]) ? $minutes : null;
	}

	private static function bookingUserMayRepeatCourse($user): bool
	{
		$class = \Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::class;
		if (!class_exists($class, false)) {
			$path = JPATH_PLUGINS . '/user/vigling/src/Helper/MasterGroupHelper.php';
			if (is_file($path)) {
				require_once $path;
			}
		}

		return class_exists($class, false) && $class::isMaster($user);
	}

	/**
	 * @return array<int, array{part:int, time_utc?:string, remind_minutes?:?int}>|null
	 */
	private static function courseLessonBookingsFromInput($input): ?array
	{
		$raw = trim((string) $input->post->get('course_lessons', '', 'string'));
		if ($raw === '') {
			return null;
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded) || $decoded === []) {
			return null;
		}
		$result = [];
		foreach ($decoded as $row) {
			if (!is_array($row)) {
				continue;
			}
			$part = max(1, (int) ($row['part'] ?? $row['part_no'] ?? 0));
			if ($part < 1) {
				continue;
			}
			$item = ['part' => $part];
			$timeUtc = trim((string) ($row['time_utc'] ?? ''));
			if ($timeUtc !== '') {
				$item['time_utc'] = $timeUtc;
			}
			if (array_key_exists('remind_minutes', $row)) {
				$item['remind_minutes'] = self::validatedRemindMinutes($row['remind_minutes']);
			}
			$result[] = $item;
		}

		return $result !== [] ? $result : null;
	}

	private static function clipUtf8(string $value, int $max): string
	{
		$value = trim((string) preg_replace('/\s+/u', ' ', $value));
		if ($value === '') {
			return '';
		}
		if (function_exists('mb_substr')) {
			return (string) mb_substr($value, 0, $max);
		}

		return substr($value, 0, $max);
	}

	private static function masterHasCatalog(int $masterId, bool $isStock): bool
	{
		return self::catalogGroupsForMaster($masterId, $isStock) !== [];
	}

	/**
	 * @return array{name:string,price:int,duration:int,svc_id:int,tag_id:int,pause_min:int,stock_service_id:int,category:string}|null
	 */
	private static function resolveMasterCatalogItem(int $masterId, bool $isStock, int $svcId, int $tagId, int $stockServiceId = 0): ?array
	{
		$groups = self::catalogGroupsForMaster($masterId, $isStock);
		if ($groups === []) {
			return null;
		}

		$svcKey = (string) $svcId;
		$matches = [];
		foreach ($groups as $group) {
			if (!is_array($group) || empty($group['items']) || !is_array($group['items'])) {
				continue;
			}
			foreach ($group['items'] as $item) {
				if (!is_array($item)) {
					continue;
				}
				if ($isStock && $stockServiceId > 0) {
					if ((int) ($item['stock_service_id'] ?? 0) === $stockServiceId) {
						$item['_category'] = trim((string) ($group['title'] ?? ''));
						return self::normalizeCatalogItem($item);
					}
					continue;
				}
				$itemSvc = trim((string) ($item['svc_id'] ?? ''));
				if ($svcKey !== '0' && $itemSvc !== '' && $itemSvc === $svcKey) {
					$item['_category'] = trim((string) ($group['title'] ?? ''));
					$matches[] = $item;
				}
			}
		}
		if ($isStock && $stockServiceId > 0) {
			return null;
		}
		if ($matches === []) {
			return null;
		}
		if ($tagId > 0) {
			foreach ($matches as $item) {
				if ((int) ($item['tag_id'] ?? 0) === $tagId) {
					return self::normalizeCatalogItem($item);
				}
			}
		}

		return self::normalizeCatalogItem($matches[0]);
	}

	/**
	 * @return array<int, array<string,mixed>>
	 */
	private static function catalogGroupsForMaster(int $masterId, bool $isStock): array
	{
		if ($masterId <= 0 || !class_exists(JsnDecodeHelper::class)) {
			return [];
		}
		$groups = $isStock
			? JsnDecodeHelper::getUserStockServicesStructuredWithIds($masterId)
			: JsnDecodeHelper::getUserServicesStructuredWithIds($masterId);

		return is_array($groups) ? $groups : [];
	}

	/**
	 * @param array<string,mixed> $item
	 * @return array{name:string,price:int,duration:int,svc_id:int,tag_id:int,pause_min:int,stock_service_id:int,category:string}
	 */
	private static function normalizeCatalogItem(array $item): array
	{
		$duration = (int) ($item['duration'] ?? 0);

		return [
			'name' => trim((string) ($item['name'] ?? '')),
			'price' => max(0, (int) ($item['price'] ?? 0)),
			'duration' => max(15, min(480, $duration > 0 ? $duration : 60)),
			'svc_id' => (int) ($item['svc_id'] ?? 0),
			'tag_id' => (int) ($item['tag_id'] ?? 0),
			'pause_min' => max(0, (int) ($item['pause_min'] ?? 0)),
			'stock_service_id' => (int) ($item['stock_service_id'] ?? 0),
			'category' => trim((string) ($item['_category'] ?? '')),
		];
	}
}