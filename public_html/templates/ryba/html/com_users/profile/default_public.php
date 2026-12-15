<?php
defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;
use Viglin\Component\Pushnotify\Site\Helper\UserNotifyChoices;

if (!class_exists(UserNotifyChoices::class, false)) {
	$userNotifyChoicesFile = JPATH_SITE . '/components/com_pushnotify/src/Helper/UserNotifyChoices.php';
	if (is_file($userNotifyChoicesFile)) {
		require_once $userNotifyChoicesFile;
	}
}
$bookingReminderChoices = class_exists(UserNotifyChoices::class, false) ? UserNotifyChoices::REMINDERS : [];

$app = Factory::getApplication();
$currentUser = $app->getIdentity();
$profileOwnerId = (int) ($this->data->id ?? 0);
$isLkEmbed = !empty($this->lkEmbed);
$isGuestViewer = (int) $currentUser->id === 0;
$guestBookingQuickAuthTitle = 'Авторизуйтесь, чтобы записаться';
$guestCallQuickAuthTitle = 'Авторизуйтесь, чтобы позвонить мастеру';

$jcfields = [];
if (!empty($this->data->jcfields)) {
	foreach ($this->data->jcfields as $f) {
		if (isset($f->name)) {
			$jcfields[$f->name] = $f;
		}
	}
}
if (empty($jcfields) && !empty($this->data->id)) {
	$fields = FieldsHelper::getFields('com_users.user', $this->data, true);
	if (!empty($fields)) {
		foreach ($fields as $f) {
			if (isset($f->name)) {
				$jcfields[$f->name] = $f;
			}
		}
	}
}

$fieldValue = static function (array $fields, string $name): string {
	if (!isset($fields[$name])) {
		return '';
	}
	$v = '';
	if (isset($fields[$name]->rawvalue) && is_scalar($fields[$name]->rawvalue)) {
		$v = (string) $fields[$name]->rawvalue;
	} elseif (isset($fields[$name]->value) && is_scalar($fields[$name]->value)) {
		$v = (string) $fields[$name]->value;
	}
	return trim($v);
};

$decodeScalar = static function (string $raw): string {
	$raw = trim($raw);
	if ($raw === '') {
		return '';
	}
	$current = $raw;
	for ($i = 0; $i < 3; $i++) {
		$decoded = json_decode($current, true);
		if (is_string($decoded)) {
			$current = trim($decoded);
			continue;
		}
		break;
	}
	return trim($current);
};

$profileData = [];
if (isset($this->data->profile) && is_array($this->data->profile)) {
	$profileData = $this->data->profile;
} elseif (isset($this->data->profile) && is_object($this->data->profile)) {
	$profileData = (array) $this->data->profile;
}

$profileValue = static function (array $data, string $key): string {
	if (!array_key_exists($key, $data)) {
		return '';
	}
	$val = $data[$key];
	if (is_array($val) || is_object($val)) {
		return '';
	}
	return trim((string) $val);
};

$parseIntList = static function (string $raw): array {
	$raw = trim($raw);
	if ($raw === '') {
		return [];
	}
	$decoded = json_decode($raw, true);
	$vals = [];
	if (is_array($decoded)) {
		$iter = new RecursiveIteratorIterator(new RecursiveArrayIterator($decoded));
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
	$vals = array_values(array_unique(array_filter($vals, static function ($v) {
		return $v > 0;
	})));
	return $vals;
};

$rawSpeciality = $fieldValue($jcfields, 'vyberite_spetsialnos');
$specialityIds = $parseIntList($rawSpeciality);
$specialityTitles = [];
if ($specialityIds !== []) {
	try {
		$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$q = $db->getQuery(true)
			->select([$db->quoteName('id'), $db->quoteName('title')])
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $specialityIds)) . ')')
			->order($db->quoteName('title') . ' ASC');
		$db->setQuery($q);
		$rows = $db->loadAssocList() ?: [];
		foreach ($rows as $row) {
			$specialityTitles[] = (string) ($row['title'] ?? '');
		}
	} catch (\Throwable $e) {
		$specialityTitles = [];
	}
}
$specialityText = $specialityTitles !== [] ? implode(', ', array_filter($specialityTitles)) : '';

$aboutText = $decodeScalar($fieldValue($jcfields, 'about'));
if ($aboutText === '') {
	$aboutText = $decodeScalar($fieldValue($jcfields, 'o_sebe'));
}
if ($aboutText === '' && $specialityText !== '') {
	$aboutText = $specialityText;
}
$city = $fieldValue($jcfields, 'sity');
$area = $fieldValue($jcfields, 'area');
$street = $fieldValue($jcfields, 'street');
$house = $fieldValue($jcfields, 'house_number');
$phone = $fieldValue($jcfields, 'telefon');
$vk = $fieldValue($jcfields, 'link');
$telegram = $fieldValue($jcfields, 'telegram');
$max = $fieldValue($jcfields, 'max');
$city = $city !== '' ? $city : $profileValue($profileData, 'city');
$area = $area !== '' ? $area : $profileValue($profileData, 'region');
$street = $street !== '' ? $street : $profileValue($profileData, 'address1');
$house = $house !== '' ? $house : $profileValue($profileData, 'address2');
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::class, false)) {
	$vgExtraHelperFile = JPATH_PLUGINS . '/user/vigling/src/Helper/UserProfileExtraFieldsHelper.php';
	if (is_file($vgExtraHelperFile)) {
		require_once $vgExtraHelperFile;
	}
}
if ($profileOwnerId > 0 && class_exists(\Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::class, false)) {
	$vgStoredAddr = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::loadFieldValues($profileOwnerId, [
		'area', 'street', 'house_number', 'sity',
	]);
	if ($city === '' && isset($vgStoredAddr['sity'])) {
		$city = trim((string) $vgStoredAddr['sity']);
	}
	if ($area === '' && isset($vgStoredAddr['area'])) {
		$area = trim((string) $vgStoredAddr['area']);
	}
	if ($street === '' && isset($vgStoredAddr['street'])) {
		$street = trim((string) $vgStoredAddr['street']);
	}
	if ($house === '' && isset($vgStoredAddr['house_number'])) {
		$house = trim((string) $vgStoredAddr['house_number']);
	}
}
$phone = $phone !== '' ? $phone : $profileValue($profileData, 'phone');
$phonePublic = $fieldValue($jcfields, 'phone_public') !== '0';
if ($phonePublic && $profileOwnerId > 0 && class_exists(\Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::class, false)) {
	$storedPhonePublic = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::loadFieldValues($profileOwnerId, ['phone_public']);
	if (isset($storedPhonePublic['phone_public']) && trim((string) $storedPhonePublic['phone_public']) === '0') {
		$phonePublic = false;
	}
}
$vk = $vk !== '' ? $vk : $profileValue($profileData, 'website');
$socialLinks = [];
if ($vk !== '') {
	$socialLinks[] = ['icon' => 'vk.svg', 'label' => 'Вконтакте', 'url' => $vk];
}
if ($telegram !== '') {
	$socialLinks[] = ['icon' => 'telegram.svg', 'label' => 'Телеграм', 'url' => $telegram];
}
if ($max !== '') {
	$socialLinks[] = ['icon' => 'max.svg', 'label' => 'Макс', 'url' => $max];
}
$addr = implode(', ', array_filter([$city, $area, $street, $house]));
$mapAddressCandidates = array_values(array_unique(array_filter([
	implode(', ', array_filter([$city, $area, $street, $house])),
	implode(', ', array_filter([$city, $street, $house])),
	implode(', ', array_filter([$city, $area])),
	$city,
], static function ($value) {
	return trim((string) $value) !== '';
})));
if ($mapAddressCandidates === []) {
	$mapAddressCandidates = ['Москва'];
}
$mapCenter = null;
$mapCenterAddress = '';
$yandexMapsKey = '705d45a1-9138-4d99-afd4-dc261c612036';
$geocodeHelperFile = (defined('JPATH_THEMES') ? JPATH_THEMES : JPATH_ROOT . '/templates') . '/ryba/helpers/ProfileMapGeocodeHelper.php';
if (is_file($geocodeHelperFile)) {
	require_once $geocodeHelperFile;
}
if (class_exists(\Viglin\Template\Ryba\Helper\ProfileMapGeocodeHelper::class)) {
	$yandexMapsKey = \Viglin\Template\Ryba\Helper\ProfileMapGeocodeHelper::API_KEY;
	$resolvedCenter = \Viglin\Template\Ryba\Helper\ProfileMapGeocodeHelper::resolveCenter($mapAddressCandidates, false);
	if (is_array($resolvedCenter) && isset($resolvedCenter['lat'], $resolvedCenter['lon'])) {
		$mapCenter = [(float) $resolvedCenter['lat'], (float) $resolvedCenter['lon']];
		$mapCenterAddress = trim((string) ($resolvedCenter['address'] ?? ''));
	}
}

if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::class, false)) {
	$vgExtraHelperFile = JPATH_PLUGINS . '/user/vigling/src/Helper/UserProfileExtraFieldsHelper.php';
	if (is_file($vgExtraHelperFile)) {
		require_once $vgExtraHelperFile;
	}
}
$paymentDisplay = '';
$childrenYes = false;
$addrExtraDisplay = '';
$homeRaw = '';
if (class_exists(\Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::class, false)) {
	$doorway = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($fieldValue($jcfields, 'doorway'));
	$floor = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($fieldValue($jcfields, 'floor'));
	$apartment = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($fieldValue($jcfields, 'apartment'));
	$homeRaw = $fieldValue($jcfields, 'home');
	$paymentRaw = $fieldValue($jcfields, 'payment_method');
	$childrenRaw = $fieldValue($jcfields, 'suitable_for_children');
	if ($profileOwnerId > 0) {
		$vgStoredExtra = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::loadFieldValues($profileOwnerId, [
			'doorway', 'floor', 'apartment', 'home', 'payment_method', 'suitable_for_children',
		]);
		if ($doorway === '' && isset($vgStoredExtra['doorway'])) {
			$doorway = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($vgStoredExtra['doorway']);
		}
		if ($floor === '' && isset($vgStoredExtra['floor'])) {
			$floor = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($vgStoredExtra['floor']);
		}
		if ($apartment === '' && isset($vgStoredExtra['apartment'])) {
			$apartment = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::decodeText($vgStoredExtra['apartment']);
		}
		if ($homeRaw === '' && isset($vgStoredExtra['home'])) {
			$homeRaw = $vgStoredExtra['home'];
		}
		if ($paymentRaw === '' && isset($vgStoredExtra['payment_method'])) {
			$paymentRaw = $vgStoredExtra['payment_method'];
		}
		if ($childrenRaw === '' && isset($vgStoredExtra['suitable_for_children'])) {
			$childrenRaw = $vgStoredExtra['suitable_for_children'];
		}
	}
	$extraAddress = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::extraAddressLine($doorway, $floor, $apartment);
	$canSeeExtraAddress = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::clientHasBookingWithMaster((int) ($currentUser->id ?? 0), $profileOwnerId);
	if ($canSeeExtraAddress && $extraAddress !== '') {
		$addrExtraDisplay = $extraAddress;
	}
	$paymentDisplay = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::paymentDisplay($paymentRaw);
	$childrenYes = \Joomla\Plugin\User\Vigling\Helper\UserProfileExtraFieldsHelper::isChildrenYes($childrenRaw);
}

$homeText = $fieldValue($jcfields, 'home');
if ($homeText === '' && $homeRaw !== '') {
	$homeText = $homeRaw;
}
$homeParts = [];
if ($homeText !== '') {
	$decoded = json_decode($homeText, true);
	$labels = [1 => 'В салоне', 2 => 'Вызов на дом', 3 => 'Мастер на дому'];
	if (is_array($decoded)) {
		foreach ($decoded as $h) {
			$h = (int) $h;
			if (isset($labels[$h])) {
				$homeParts[] = $labels[$h];
			}
		}
	}
	if ($homeParts === []) {
		// Fallback: if value is already a human-readable label.
		$plainHome = $decodeScalar($homeText);
		if ($plainHome !== '' && !preg_match('/^\[.*\]$/', $plainHome)) {
			$homeParts[] = $plainHome;
		}
	}
}
$homeDisplay = $homeParts !== [] ? implode(', ', $homeParts) : '';

$encodeScheduleRaw = static function ($raw): string {
	if (is_array($raw) || is_object($raw)) {
		return json_encode($raw, JSON_UNESCAPED_UNICODE);
	}
	if (is_scalar($raw)) {
		return trim((string) $raw);
	}
	return '';
};
$fieldScheduleRaw = static function (array $fields, string $name) use ($encodeScheduleRaw, $fieldValue): string {
	if (isset($fields[$name]->rawvalue) && !is_scalar($fields[$name]->rawvalue)) {
		$encoded = $encodeScheduleRaw($fields[$name]->rawvalue);
		if ($encoded !== '') {
			return $encoded;
		}
	}
	return $fieldValue($fields, $name);
};
$scheduleFieldRaw = [];
if ($profileOwnerId > 0) {
	try {
		$dbSchedule = Factory::getContainer()->get(DatabaseInterface::class);
		$scheduleQuery = $dbSchedule->getQuery(true)
			->select([$dbSchedule->quoteName('f.name'), $dbSchedule->quoteName('fv.value')])
			->from($dbSchedule->quoteName('#__fields', 'f'))
			->join('INNER', $dbSchedule->quoteName('#__fields_values', 'fv') . ' ON ' . $dbSchedule->quoteName('fv.field_id') . ' = ' . $dbSchedule->quoteName('f.id'))
			->where($dbSchedule->quoteName('f.context') . ' = ' . $dbSchedule->quote('com_users.user'))
			->where($dbSchedule->quoteName('fv.item_id') . ' = ' . (int) $profileOwnerId)
			->where($dbSchedule->quoteName('f.name') . ' IN (' . implode(',', array_map([$dbSchedule, 'quote'], ['work_day', 'work_from', 'work_to'])) . ')');
		$dbSchedule->setQuery($scheduleQuery);
		foreach (($dbSchedule->loadObjectList() ?: []) as $scheduleRow) {
			if (isset($scheduleRow->name) && is_scalar($scheduleRow->value)) {
				$scheduleFieldRaw[(string) $scheduleRow->name] = trim((string) $scheduleRow->value);
			}
		}
	} catch (\Throwable $e) {
		$scheduleFieldRaw = [];
	}
}
$workDayRaw = $scheduleFieldRaw['work_day'] ?? $fieldScheduleRaw($jcfields, 'work_day');
$workFromRaw = $scheduleFieldRaw['work_from'] ?? $fieldScheduleRaw($jcfields, 'work_from');
$workToRaw = $scheduleFieldRaw['work_to'] ?? $fieldScheduleRaw($jcfields, 'work_to');
$workDayLabels = [1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг', 5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье'];
$workRows = [];
$workDays = $parseIntList($workDayRaw);
$vgInlineSchedule = __DIR__ . '/schedule_times.php';
if (is_file($vgInlineSchedule)) {
	require_once $vgInlineSchedule;
}
if (!function_exists('vigling_profile_times_by_day')) {
	function vigling_profile_normalize_clock(string $raw): string
	{
		$raw = trim(str_replace('.', ':', $raw));
		if ($raw !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $m)) {
			return sprintf('%02d:%s', (int) $m[1], $m[2]);
		}
		return '';
	}
	function vigling_profile_is_day_map(array $decoded): bool
	{
		if ($decoded === []) {
			return false;
		}
		foreach (array_keys($decoded) as $key) {
			if (!is_scalar($key) || !preg_match('/^[1-7]$/', (string) $key)) {
				return false;
			}
		}
		return true;
	}
	function vigling_profile_assign_times(array &$target, array $days, string $raw): void
	{
		$raw = trim($raw);
		if ($raw === '') {
			return;
		}
		$decoded = json_decode($raw, true);
		if (is_array($decoded)) {
			if (vigling_profile_is_day_map($decoded)) {
				foreach ($decoded as $key => $val) {
					$wd = (int) $key;
					if ($wd >= 1 && $wd <= 7 && is_scalar($val)) {
						$target[$wd] = vigling_profile_normalize_clock((string) $val);
					}
				}
				return;
			}
			$list = [];
			foreach ($decoded as $item) {
				if (!is_scalar($item)) {
					continue;
				}
				$val = vigling_profile_normalize_clock((string) $item);
				if ($val !== '') {
					$list[] = $val;
				}
			}
			if (count($list) === 1) {
				foreach ($days as $wd) {
					$target[(int) $wd] = $list[0];
				}
				return;
			}
			if (count($list) === count($days)) {
				foreach (array_values($days) as $idx => $wd) {
					$target[(int) $wd] = (string) ($list[$idx] ?? '');
				}
			}
			return;
		}
		$single = vigling_profile_normalize_clock($raw);
		if ($single === '') {
			return;
		}
		foreach ($days as $wd) {
			$target[(int) $wd] = $single;
		}
	}
	function vigling_profile_times_by_day(string $workDayRaw, string $workFromRaw, string $workToRaw): array
	{
		$days = [];
		$decodedDays = json_decode(trim($workDayRaw), true);
		$vals = [];
		if (is_array($decodedDays)) {
			$iter = new RecursiveIteratorIterator(new RecursiveArrayIterator($decodedDays));
			foreach ($iter as $v) {
				if (is_scalar($v) && preg_match('/^\d+$/', (string) $v)) {
					$vals[] = (int) $v;
				}
			}
		} else {
			preg_match_all('/\d+/', $workDayRaw, $m);
			foreach (($m[0] ?? []) as $num) {
				$vals[] = (int) $num;
			}
		}
		$days = array_values(array_unique(array_filter($vals, static function ($v) {
			return $v >= 1 && $v <= 7;
		})));
		sort($days);
		$fromByDay = array_fill(1, 7, '');
		$toByDay = array_fill(1, 7, '');
		vigling_profile_assign_times($fromByDay, $days, $workFromRaw);
		vigling_profile_assign_times($toByDay, $days, $workToRaw);
		return [
			'days' => $days,
			'from' => $fromByDay,
			'to' => $toByDay,
		];
	}
}
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
	foreach ([
		JPATH_PLUGINS . '/user/vigling/src/Helper/WorkScheduleHelper.php',
		dirname(__DIR__, 3) . '/helpers/WorkScheduleHelper.php',
	] as $vgWorkScheduleFile) {
		if (is_file($vgWorkScheduleFile)) {
			require_once $vgWorkScheduleFile;
			break;
		}
	}
}
$parsedPublicSchedule = ['days' => [], 'from' => array_fill(1, 7, ''), 'to' => array_fill(1, 7, '')];
if (class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
	$parsedPublicSchedule = \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::timesByDay(
		(string) $workDayRaw,
		(string) $workFromRaw,
		(string) $workToRaw
	);
} else {
	$parsedPublicSchedule = vigling_profile_times_by_day(
		(string) $workDayRaw,
		(string) $workFromRaw,
		(string) $workToRaw
	);
}
$workDays = $parsedPublicSchedule['days'] !== [] ? $parsedPublicSchedule['days'] : $workDays;
$fromByDay = $parsedPublicSchedule['from'];
$toByDay = $parsedPublicSchedule['to'];

if ($workDays !== []) {
	foreach ($workDayLabels as $wd => $label) {
		if (!in_array($wd, $workDays, true)) {
			continue;
		}
		$from = trim((string) ($fromByDay[$wd] ?? ''));
		$to = trim((string) ($toByDay[$wd] ?? ''));
		$time = ($from !== '' || $to !== '') ? ($from . ' - ' . $to) : '—';
		$workRows[] = [$label, $time];
	}
}

$workRowsByLabel = [];
foreach ($workRows as $row) {
	$workRowsByLabel[(string) ($row[0] ?? '')] = (string) ($row[1] ?? '—');
}
$workScheduleRows = [];
foreach ($workDayLabels as $wd => $label) {
	$time = $workRowsByLabel[$label] ?? 'Выходной';
	if ($time === '' || $time === '— - —') {
		$time = 'Выходной';
	}
	$workScheduleRows[] = [$label, $time];
}

$parseScheduleTimeToMinutes = static function (string $raw): ?int {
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
		if ($m < 0) {
			$m = 0;
		}
		if ($m > 59) {
			$m = 59;
		}
		$h = max(0, min(23, $h));
		return $h * 60 + $m;
	}
	return null;
};

$workRangeByDay = array_fill(1, 7, null);
foreach ($workDayLabels as $wd => $label) {
	$fromRaw = trim((string) (($fromByDay[$wd] ?? '')));
	$toRaw = trim((string) (($toByDay[$wd] ?? '')));
	$fromMin = $parseScheduleTimeToMinutes($fromRaw);
	$toMin = $parseScheduleTimeToMinutes($toRaw);
	if ($fromMin === null || $toMin === null || $toMin <= $fromMin) {
		continue;
	}
	$workRangeByDay[$wd] = [$fromMin, $toMin];
}
$hasWorkSchedule = false;
foreach ($workRangeByDay as $range) {
	if (is_array($range)) {
		$hasWorkSchedule = true;
		break;
	}
}

$profileOnline = false;
if ($profileOwnerId > 0) {
	try {
		$onlineDb = Factory::getContainer()->get(DatabaseInterface::class);
		$onlineSince = time() - 300;
		$onlineQuery = $onlineDb->getQuery(true)
			->select('COUNT(*)')
			->from($onlineDb->quoteName('#__session'))
			->where($onlineDb->quoteName('userid') . ' = ' . $profileOwnerId)
			->where($onlineDb->quoteName('client_id') . ' = 0')
			->where($onlineDb->quoteName('time') . ' >= ' . $onlineSince);
		$onlineDb->setQuery($onlineQuery);
		$profileOnline = (int) $onlineDb->loadResult() > 0;
	} catch (\Throwable $e) {
		$profileOnline = false;
	}
}
$displayName = trim((string) ($this->data->name ?? ''));
if ($displayName === '') {
	$displayName = trim((string) ($this->data->username ?? 'Мастер'));
}

$avatarRaw = $fieldValue($jcfields, 'avatar');
$resolveProfileImage = static function (string $rawValue): string {
	$rawValue = trim($rawValue);
	if ($rawValue === '') {
		return '';
	}
	$decoded = json_decode($rawValue, true);
	if (is_string($decoded)) {
		$rawValue = trim($decoded);
	} elseif (is_array($decoded)) {
		$rawValue = trim((string) reset($decoded));
	}
	if ($rawValue === '') {
		return '';
	}
	if (stripos($rawValue, 'http://') === 0 || stripos($rawValue, 'https://') === 0) {
		return $rawValue;
	}
	$clean = str_replace('\\', '/', ltrim($rawValue, '/'));
	if (preg_match('#^(portfolio|portfolio/|images/portfolio|images/portfolio/)$#i', $clean)) {
		return '';
	}
	if (stripos($clean, 'images/profiler/') === 0) {
		return rtrim(Uri::root(), '/') . '/' . $clean;
	}
	if (stripos($clean, 'images/portfolio/') === 0) {
		return rtrim(Uri::root(), '/') . '/' . $clean;
	}
	if (stripos($clean, 'portfolio/') === 0) {
		return rtrim(Uri::root(), '/') . '/images/' . $clean;
	}
	if (preg_match('/^portfolio_field/i', $clean)) {
		return rtrim(Uri::root(), '/') . '/images/portfolio/' . $clean;
	}
	if (stripos($clean, 'images/') === 0) {
		return rtrim(Uri::root(), '/') . '/' . $clean;
	}
	return rtrim(Uri::root(), '/') . '/images/profiler/' . $clean;
};
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
	$vgImageHelperFile = JPATH_PLUGINS . '/user/vigling/src/Helper/ImageUploadHelper.php';
	if (is_file($vgImageHelperFile)) {
		require_once $vgImageHelperFile;
	}
}

$parseImageList = static function (string $rawValue, callable $resolver): array {
	$rawValue = trim($rawValue);
	if ($rawValue === '') {
		return [];
	}
	$decoded = json_decode($rawValue, true);
	$candidate = [];
	if (is_array($decoded)) {
		$iter = new RecursiveIteratorIterator(new RecursiveArrayIterator($decoded));
		foreach ($iter as $v) {
			if (is_scalar($v)) {
				$candidate[] = (string) $v;
			}
		}
	} else {
		$candidate[] = $rawValue;
	}
	$result = [];
	foreach ($candidate as $item) {
		$url = $resolver($item);
		if ($url === '' || str_ends_with(strtolower($url), '/true')) {
			continue;
		}
		$result[] = $url;
	}
	return array_values(array_unique($result));
};

$avatarUrl = $resolveProfileImage($avatarRaw);
$defaultImg = Uri::root() . 'templates/ryba/images/master.png';
if (!is_file(JPATH_ROOT . '/templates/ryba/images/master.png')) {
	$defaultImg = Uri::root() . 'components/com_jsn/assets/img/default.jpg';
}
$vgImageUrl = static function (string $url, bool $thumb = true): string {
	if (class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
		return \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::webUrl($url, $thumb);
	}
	return $url;
};
$avatarPreviewUrl = class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)
	? \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::avatarWebUrl($avatarUrl, $profileOwnerId, true)
	: ($avatarUrl !== '' ? $vgImageUrl($avatarUrl, true) : '');
if ($avatarPreviewUrl === '') {
	$avatarPreviewUrl = $defaultImg;
}

$portfolioRaw = $fieldValue($jcfields, 'portfolio_field');
$portfolioResolved = $parseImageList($portfolioRaw, $resolveProfileImage);
$portfolioSlides = [];
$addPortfolioSlide = static function (string $url) use ($vgImageUrl, &$portfolioSlides): void {
	$full = $vgImageUrl($url, false);
	$thumb = $vgImageUrl($url, true);
	if ($full === '' && $thumb === '') {
		return;
	}
	$portfolioSlides[] = [
		'full' => $full !== '' ? $full : $thumb,
		'thumb' => $thumb !== '' ? $thumb : $full,
	];
};
foreach ($portfolioResolved as $url) {
	$addPortfolioSlide($url);
}
if ($portfolioSlides === [] && $avatarUrl !== '') {
	$addPortfolioSlide($avatarUrl);
}
if ($portfolioSlides === []) {
	$portfolioSlides[] = [
		'full' => $defaultImg,
		'thumb' => $defaultImg,
	];
}
$portfolioCountTotal = count($portfolioSlides);
$portfolioFirst = $portfolioSlides[0];
$profileShortText = $specialityText !== '' ? $specialityText : $aboutText;

$pricesStructuredWithIds = [];
if ($profileOwnerId > 0 && class_exists('\\Joomla\\Plugin\\User\\Vigling\\Helper\\JsnDecodeHelper')) {
	$pricesStructuredWithIds = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserServicesStructuredWithIds($profileOwnerId);
}
$filterCatId = (int) $app->getInput()->getUint('cat_id', 0);
$filterServiceId = (int) $app->getInput()->getUint('service', 0);
$filterTagId = (int) $app->getInput()->getUint('tag', 0);
$highlightSearchService = $filterServiceId > 0;
$filterServiceTitle = '';
$filterTagTitle = '';
if ($highlightSearchService || $filterTagId > 0) {
	$loadLookupTitle = static function (int $id): string {
		if ($id <= 0) {
			return '';
		}
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			foreach (['#__content', '#__vigling_services', '#__tags'] as $table) {
				try {
					$query = $db->getQuery(true)
						->select($db->quoteName('title'))
						->from($db->quoteName($table))
						->where($db->quoteName('id') . ' = ' . $id);
					$title = trim((string) $db->setQuery($query)->loadResult());
					if ($title !== '') {
						return $title;
					}
				} catch (\Throwable $e) {
					continue;
				}
			}
		} catch (\Throwable $e) {
			return '';
		}
		return '';
	};
	$filterServiceTitle = $loadLookupTitle($filterServiceId);
	$filterTagTitle = $loadLookupTitle($filterTagId);
}
$serviceMatchesSearchFilter = static function (array $cat, array $item, int $filterServiceId, int $filterTagId, string $serviceTitle, string $tagTitle): bool {
	$itemCatId = (int) ($cat['cat_id'] ?? 0);
	$itemSvcId = (int) ($item['svc_id'] ?? 0);
	$itemTagId = (int) ($item['tag_id'] ?? 0);
	$legacyCatId = (int) ($item['legacy_cat_id'] ?? 0);
	$serviceIds = array_values(array_unique(array_filter([$itemSvcId, $itemCatId, $legacyCatId], static function (int $id): bool {
		return $id > 0;
	})));
	$tagIds = array_values(array_unique(array_filter([$itemTagId, $itemSvcId], static function (int $id): bool {
		return $id > 0;
	})));
	$serviceMatch = in_array($filterServiceId, $serviceIds, true);
	if ($filterTagId <= 0) {
		return $serviceMatch;
	}
	$tagMatch = in_array($filterTagId, $tagIds, true);
	return $serviceMatch && $tagMatch;
};
$stockPricesStructuredWithIds = [];
if ($profileOwnerId > 0 && class_exists('\\Joomla\\Plugin\\User\\Vigling\\Helper\\JsnDecodeHelper')) {
	$stockPricesStructuredWithIds = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserStockServicesStructuredWithIds($profileOwnerId);
}
$coursesStructured = [];
if ($profileOwnerId > 0 && class_exists('\\Joomla\\Plugin\\User\\Vigling\\Service\\UserCoursesService')) {
	$coursesStructured = \Joomla\Plugin\User\Vigling\Service\UserCoursesService::getUserCoursesStructured($profileOwnerId);
}
$searchesStructured = [];
if ($profileOwnerId > 0 && class_exists('\\Joomla\\Plugin\\User\\Vigling\\Service\\UserSearchesService')) {
	$searchesStructured = \Joomla\Plugin\User\Vigling\Service\UserSearchesService::getUserSearchesStructured($profileOwnerId);
}
$currentUserCourseBookings = [];
$currentUserCourseSlotBookings = [];
$currentUserCoursePartBookings = [];
if ((int) $currentUser->id > 0 && !empty($coursesStructured)) {
	$courseIds = array_values(array_filter(array_map(static fn($course): int => (int) ($course['id'] ?? 0), (array) $coursesStructured)));
	if ($courseIds !== []) {
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
			if (isset($tableColumns['booking_kind'], $tableColumns['course_id'], $tableColumns['course_slot_id'])) {
				$hasCoursePartColumn = isset($tableColumns['course_part']);
				$bookingSelect = [
					$db->quoteName('course_id'),
					$db->quoteName('course_slot_id'),
				];
				if ($hasCoursePartColumn) {
					$bookingSelect[] = $db->quoteName('course_part');
				}
				$query = $db->getQuery(true)
					->select($bookingSelect)
					->from($db->quoteName('#__vigling_bookings'))
					->where($db->quoteName('user_id') . ' = ' . (int) $currentUser->id)
					->where($db->quoteName('booking_kind') . ' = ' . $db->quote('course'))
					->whereIn($db->quoteName('course_id'), $courseIds);
				$db->setQuery($query);
				foreach ((array) ($db->loadAssocList() ?: []) as $bookingRow) {
					$bookedCourseId = (int) ($bookingRow['course_id'] ?? 0);
					$bookedSlotId = (int) ($bookingRow['course_slot_id'] ?? 0);
					if ($bookedCourseId > 0) {
						$currentUserCourseBookings[$bookedCourseId] = true;
						$bookedPart = $hasCoursePartColumn ? max(1, (int) ($bookingRow['course_part'] ?? 1)) : 1;
						$currentUserCoursePartBookings[$bookedCourseId][$bookedPart] = true;
					}
					if ($bookedSlotId > 0) {
						$currentUserCourseSlotBookings[$bookedSlotId] = true;
					}
				}
			}
		} catch (\Throwable $e) {
			$currentUserCourseBookings = [];
			$currentUserCourseSlotBookings = [];
			$currentUserCoursePartBookings = [];
		}
	}
}
$currentUserSearchBookings = [];
$currentUserSearchSlotBookings = [];
if ((int) $currentUser->id > 0 && !empty($searchesStructured)) {
	$searchIds = array_values(array_filter(array_map(static fn($search): int => (int) ($search['id'] ?? 0), (array) $searchesStructured)));
	if ($searchIds !== []) {
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$tableColumns = array_change_key_case($db->getTableColumns('#__vigling_bookings', false), CASE_LOWER);
			if (isset($tableColumns['booking_kind'], $tableColumns['search_id'], $tableColumns['search_slot_id'])) {
				$query = $db->getQuery(true)
					->select([
						$db->quoteName('search_id'),
						$db->quoteName('search_slot_id'),
					])
					->from($db->quoteName('#__vigling_bookings'))
					->where($db->quoteName('user_id') . ' = ' . (int) $currentUser->id)
					->where($db->quoteName('booking_kind') . ' = ' . $db->quote('search'))
					->whereIn($db->quoteName('search_id'), $searchIds);
				$db->setQuery($query);
				foreach ((array) ($db->loadAssocList() ?: []) as $bookingRow) {
					$bookedSearchId = (int) ($bookingRow['search_id'] ?? 0);
					$bookedSlotId = (int) ($bookingRow['search_slot_id'] ?? 0);
					if ($bookedSearchId > 0) {
						$currentUserSearchBookings[$bookedSearchId] = true;
					}
					if ($bookedSlotId > 0) {
						$currentUserSearchSlotBookings[$bookedSlotId] = true;
					}
				}
			}
		} catch (\Throwable $e) {
			$currentUserSearchBookings = [];
			$currentUserSearchSlotBookings = [];
		}
	}
}

$pushnotifyTokenName = Session::getFormToken();
$pushnotifyTokenValue = '1';

$bookingServices = $masterServicesList ?? [];
if (empty($bookingServices) && !empty($pricesStructuredWithIds) && is_array($pricesStructuredWithIds)) {
	foreach ($pricesStructuredWithIds as $cat) {
		$catTitle = trim((string) ($cat['title'] ?? ''));
		foreach ((array) ($cat['items'] ?? []) as $it) {
			$sid = (string) ($it['svc_id'] ?? '');
			$name = trim((string) ($it['name'] ?? ''));
			if ($sid === '') {
				continue;
			}
			if ($name === '') {
				$name = 'Услуга #' . $sid;
			}
			$bookingServices[$sid] = $catTitle !== '' ? ($catTitle . ' — ' . $name) : $name;
		}
	}
}

$reviewsModules = ModuleHelper::getModules('master_reviews');
$reviewsHtml = '';
if (!empty($reviewsModules)) {
	foreach ($reviewsModules as $module) {
		$reviewsHtml .= ModuleHelper::renderModule($module, ['style' => 'none']);
	}
}

$profileReviews = [];
$profileRatingAvg = null;
try {
	if (!class_exists(\Viglin\Component\Orders\Site\Helper\ReviewHelper::class)) {
		require_once JPATH_SITE . '/components/com_orders/src/Helper/ReviewHelper.php';
	}
	$reviewDb = Factory::getContainer()->get(DatabaseInterface::class);
	$profileGroups = $profileOwnerId > 0 ? Access::getGroupsByUser($profileOwnerId, false) : [];
	$masterHelper = JPATH_PLUGINS . '/user/vigling/src/Helper/MasterGroupHelper.php';
	if (is_file($masterHelper)) {
		require_once $masterHelper;
	}
	$isMasterProfile = class_exists(\Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::class, false)
		? \Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::isMasterGroupList($profileGroups)
		: (in_array(3, array_map('intval', (array) $profileGroups), true) || in_array(8, array_map('intval', (array) $profileGroups), true));
	$reviewDirection = $isMasterProfile
		? \Viglin\Component\Orders\Site\Helper\ReviewHelper::DIRECTION_CLIENT_TO_MASTER
		: \Viglin\Component\Orders\Site\Helper\ReviewHelper::DIRECTION_MASTER_TO_CLIENT;
	$profileReviews = \Viglin\Component\Orders\Site\Helper\ReviewHelper::loadAboutUser(
		$reviewDb,
		$profileOwnerId,
		$reviewDirection
	);
	if ($profileReviews === []) {
		$profileReviews = \Viglin\Component\Orders\Site\Helper\ReviewHelper::loadAboutUser(
			$reviewDb,
			$profileOwnerId
		);
	}
	$profileRatingAvg = \Viglin\Component\Orders\Site\Helper\ReviewHelper::averageRating($profileReviews);
} catch (\Throwable $e) {
	$profileReviews = [];
	$profileRatingAvg = null;
}

$publicProfileShareUrl = $profileOwnerId > 0 ? rtrim(Uri::root(), '/') . '/' . $profileOwnerId : '';

$isFavorite = false;
if ((int) $currentUser->id > 0 && $profileOwnerId > 0 && (int) $currentUser->id !== $profileOwnerId) {
	try {
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$table = $db->replacePrefix('#__vigling_user_favorites');
		$db->setQuery('SHOW TABLES LIKE ' . $db->quote($table));
		if ($db->loadResult()) {
			$query = $db->getQuery(true)
				->select('1')
				->from($db->quoteName('#__vigling_user_favorites'))
				->where($db->quoteName('user_id') . ' = ' . (int) $currentUser->id)
				->where($db->quoteName('master_id') . ' = ' . $profileOwnerId);
			$db->setQuery($query);
			$isFavorite = (bool) $db->loadResult();
		}
	} catch (\Throwable $e) {
		$isFavorite = false;
	}
}
?>
<?php
if (empty($isLkEmbed)) {
	$schemaFile = JPATH_ROOT . '/templates/ryba/helpers/schema_ld.php';
	if (is_file($schemaFile)) {
		require_once $schemaFile;
		$schemaProfileUrl = $publicProfileShareUrl;
		$schemaImage = $avatarPreviewUrl;
		if ($schemaImage !== '' && strpos($schemaImage, 'http') !== 0) {
			$schemaImage = rtrim(Uri::root(), '/') . '/' . ltrim($schemaImage, '/');
		}
		vigling_print_person_json_ld(
			$displayName,
			$schemaProfileUrl,
			$schemaImage,
			$city,
			$area,
			trim($street . ($house !== '' ? ' ' . $house : '')),
			$aboutText,
			is_array($pricesStructuredWithIds) ? $pricesStructuredWithIds : []
		);
	}
}
?>
<div class="rd-pf-layout">
<div<?php echo $isLkEmbed ? '' : ' id="easyprofile"'; ?> class="view_profile view_profile-public<?php echo $isLkEmbed ? ' view_profile-public--embed' : ''; ?>">
	<?php if (empty($isLkEmbed)) : ?>
	<script>
	(function () {
		try {
			var url = new URL(window.location.href);
			var src = String(url.searchParams.get('source') || '').toLowerCase();
			if ({ catalog: 1, map: 1, profile: 1, widget: 1, share: 1 }[src]) {
				sessionStorage.setItem('vigling_booking_source_<?php echo (int) $profileOwnerId; ?>', src);
				url.searchParams.delete('source');
				window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
			}
		} catch (e) {}
	})();
	</script>
	<?php endif; ?>
	<?php if (empty($isLkEmbed)) : ?>
	<div class="masters__big-img-cont col-md-6" data-vg-idx="0">
		<div class="arrows_master-slider">
			<button type="button" class="my-slick-prev slick-arrow" aria-label="Предыдущее фото"><i class="fa fa-angle-left" aria-hidden="true"></i></button>
			<button type="button" class="my-slick-next slick-arrow" aria-label="Следующее фото"><i class="fa fa-angle-right" aria-hidden="true"></i></button>
		</div>
		<div class="masters__big-img">
			<div class="masters__big-img-item" style="width: 100%;">
				<img class="masters__big-img-photo" src="<?php echo $this->escape($portfolioFirst['full']); ?>" alt="<?php echo $this->escape($displayName); ?>" decoding="async">
			</div>
		</div>
	</div>
	<?php endif; ?>
	<div class="masters__big-info col-md-6">
		<div class="masters__big-info-head">
			<?php if (empty($isLkEmbed)) : ?>
			<div class="masters__big-info-head-master" style="background-image: url('<?php echo $this->escape($avatarPreviewUrl); ?>'); background-size: cover;">
				<span class="masters__big-info-head-master-online<?php echo $profileOnline ? '' : ' gray'; ?>"></span>
			</div>
			<?php endif; ?>
			<h3 class="h3biginfo"><?php echo $this->escape($displayName); ?></h3>
			<?php if (empty($isLkEmbed)) : ?>
			<span class="rd-online<?php echo $profileOnline ? ' is-on' : ''; ?>"><?php echo $profileOnline ? 'Онлайн' : 'Не в сети'; ?></span>
			<?php endif; ?>
			<?php if ((int) $currentUser->id !== $profileOwnerId) : ?>
			<a id="bookmarkme" class="<?php echo $isFavorite ? 'active' : ''; ?>" href="#" role="button" data-id="<?php echo $profileOwnerId; ?>" title="<?php echo $isFavorite ? 'Убрать из избранного' : 'Добавить в избранное'; ?>" aria-label="<?php echo $isFavorite ? 'Убрать из избранного' : 'Добавить в избранное'; ?>" aria-pressed="<?php echo $isFavorite ? 'true' : 'false'; ?>"></a>
			<?php endif; ?>
			<div class="clearFloat"></div>
		</div>
		<?php if (empty($isLkEmbed)) : ?>
		<div class="masters__big-info-attr">
			<h3 class="h3biginfo1"><?php echo $this->escape($displayName); ?></h3>
			<div class="masters__attr-left">
				<?php if ($profileShortText !== '') : ?><span class="attr_left1"><?php echo $this->escape($profileShortText); ?></span><?php endif; ?>
				<?php if ($addr !== '') : ?><span class="attr_left2"><i class="fa fa-map-marker" aria-hidden="true"></i><?php echo $this->escape($addr); ?></span><?php endif; ?>
				<?php if ($homeDisplay !== '') : ?><span class="attr_left3 vg-meta"><i class="vg-i vg-i--home" aria-hidden="true"></i><span><?php echo $this->escape($homeDisplay); ?></span></span><?php endif; ?>
				<?php if ($paymentDisplay !== '') : ?><span class="attr_left3 vg-meta"><i class="vg-i vg-i--card" aria-hidden="true"></i><span><?php echo $this->escape($paymentDisplay); ?></span></span><?php endif; ?>
				<?php if (!empty($childrenYes)) : ?><span class="attr_left3 vg-meta"><i class="vg-i vg-i--kid" aria-hidden="true"></i><span>Можно с детьми</span></span><?php endif; ?>
			</div>
			<div class="masters__attr-right">
				<span class="attr-rating"><?php echo number_format($profileRatingAvg !== null ? $profileRatingAvg : 0, 1, '.', ''); ?></span>
				<div class="attr-div-rating">
					<ul class="category_cinfo-ratings" style="display:none">
						<li><i class="fa fa-star" aria-hidden="true"></i></li>
						<li><i class="fa fa-star" aria-hidden="true"></i></li>
						<li><i class="fa fa-star" aria-hidden="true"></i></li>
						<li><i class="fa fa-star" aria-hidden="true"></i></li>
						<li><i class="fa fa-star-half" aria-hidden="true"></i></li>
					</ul>
					<span style="display:none"></span>
				</div>
				<div class="clearFloat"></div>
			</div>
			<div class="clearFloat"></div>
		</div>
		<?php endif; ?>
		<?php if (empty($isLkEmbed) && (int) $currentUser->id !== $profileOwnerId && !empty($pricesStructuredWithIds) && $phonePublic && $phone !== '') : ?>
		<div class="rd-pf-cta">
			<a class="rd-pf-cta__call" href="tel:<?php echo $this->escape(preg_replace('/[^\d\+]/', '', $phone)); ?>">Позвонить</a>
		</div>
		<?php endif; ?>
		<?php if (empty($isLkEmbed)) : ?>
		<div class="masters__gall-small">
			<span class="masters__gall-small-count"><i>Еще <?php echo (int) $portfolioCountTotal; ?><br> фотографий</i></span>
			<div class="masters__small-img">
				<?php $portfolioEagerLimit = 3; ?>
				<?php foreach ($portfolioSlides as $slideIdx => $slide) : ?>
					<?php $slideDeferred = (int) $slideIdx >= $portfolioEagerLimit; ?>
					<div class="masters__small-img-item<?php echo (int) $slideIdx === 0 ? ' is-current' : ''; ?><?php echo $slideDeferred ? ' is-deferred' : ''; ?>" style="width: 54px; display: inline-block;" data-full-src="<?php echo $this->escape($slide['full']); ?>">
						<?php if ($slideDeferred) : ?>
						<img data-src="<?php echo $this->escape($slide['thumb']); ?>" alt="" width="54" height="54" decoding="async">
						<?php else : ?>
						<img src="<?php echo $this->escape($slide['thumb']); ?>" alt="" width="54" height="54" decoding="async">
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<?php if ($portfolioCountTotal > $portfolioEagerLimit) : ?>
					<button type="button" class="masters__small-img-more" data-vg-gallery-more aria-label="Показать все фотографии">+<?php echo (int) ($portfolioCountTotal - $portfolioEagerLimit); ?></button>
				<?php endif; ?>
			</div>
			<div class="clearFloat"></div>
		</div>
		<?php endif; ?>
	</div>
	<div class="clearFloat"></div>
</div>

<?php
// TEMPORARY: online booking is paused except for allowlisted masters (see BookingPauseHelper).
require_once JPATH_SITE . '/components/com_orders/src/Helper/BookingPauseHelper.php';
$bookingPaused = empty($isLkEmbed)
	&& (int) $currentUser->id !== $profileOwnerId
	&& \Viglin\Component\Orders\Site\Helper\BookingPauseHelper::isPausedFor($profileOwnerId);
if ($bookingPaused) : ?>
<style>
	.vg-booking-paused { margin: 0 0 16px; padding: 14px 16px; border-radius: 12px; background: #FFF4D1; border-left: 4px solid #F9CE54; color: #17150F; font-size: 15px; line-height: 1.45; font-weight: 600; }
	html body .master__services .btn_add-master { opacity: .4; cursor: not-allowed; }
</style>
<script>
(function () {
	var message = <?php echo json_encode(\Viglin\Component\Orders\Site\Helper\BookingPauseHelper::MESSAGE, JSON_UNESCAPED_UNICODE); ?>;
	window.addEventListener('click', function (event) {
		var target = event.target && event.target.closest ? event.target.closest('.btn_add-master, [data-target="#zapis"]') : null;
		if (!target) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		var banner = document.querySelector('.vg-booking-paused');
		if (banner && banner.scrollIntoView) {
			banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}
	}, true);
	document.addEventListener('DOMContentLoaded', function () {
		var container = document.querySelector('section.master__services > .container');
		if (!container) {
			return;
		}
		var banner = document.createElement('div');
		banner.className = 'vg-booking-paused';
		banner.setAttribute('role', 'status');
		banner.textContent = message;
		container.insertBefore(banner, container.firstChild);
	});
})();
</script>
<?php endif; ?>
<!-- vigling-lk-catalog-begin -->
<section class="master__services master__services--fullbleed master__block master__block--services">
	<div class="container">
		<style>
		.master__services--fullbleed {
			max-width: none !important;
			margin-left: calc(50% - 50vw);
			margin-right: calc(50% - 50vw);
		}
		.master__services--fullbleed > .container {
			max-width: 1170px;
			margin-left: auto;
			margin-right: auto;
		}
		.review__master--fullbleed {
			max-width: none !important;
			margin-left: calc(50% - 50vw);
			margin-right: calc(50% - 50vw);
		}
		.review__master--fullbleed > .container {
			max-width: 1170px;
			margin-left: auto;
			margin-right: auto;
		}
		.review__master-body-item {
			margin-bottom: 20px;
		}
		.master__services .accordionItemContent {
			display: block !important;
			max-height: none !important;
			opacity: 1 !important;
			overflow: visible !important;
		}
		.master__services .priceList__item-coll.price__coll1.service-name {
			background: none !important;
			background-color: transparent !important;
		}
		.master__services .priceList__item.highlighted-service,
		.master__services .stockList__item.highlighted-service:not(.courseList__item) {
			background-color: #f9ce54 !important;
			border: 1px solid #e6b800;
			border-radius: 10px;
			padding: 12px 16px !important;
			width: 100%;
			max-width: 100%;
			box-sizing: border-box;
			color: #000000 !important;
			margin: 8px 0;
			display: block;
			overflow: visible;
		}
		.master__services .priceList__item.highlighted-service .priceList__item-coll.price__coll1.service-name {
			background: none !important;
			background-color: transparent !important;
		}
		.master__services .accordionItemHeading {
			cursor: default !important;
			color: #17150F;
			font-family: Inter, system-ui, sans-serif;
			font-size: 18px;
			font-weight: 700;
			line-height: 1.25;
			text-transform: none;
			letter-spacing: -.01em;
			margin-bottom: 8px;
		}
		.master__services .accordionItemHeading:after {
			content: "" !important;
			width: 21px;
			height: 2px;
			background-color: #F9CE54;
			display: block !important;
			margin-top: 0;
			margin-left: 0;
			position: static !important;
			top: auto !important;
			right: auto !important;
			float: none !important;
			transform: none !important;
			border-radius: 0 !important;
			box-shadow: none !important;
			border: 0 !important;
			background-image: none !important;
			line-height: 0 !important;
			padding: 0 !important;
		}
		.master__services .accordionItem.opened > .accordionItemHeading:after,
		.master__services .accordionItem.closed > .accordionItemHeading:after {
			content: "" !important;
			width: 21px !important;
			height: 2px !important;
			background-color: #f7cc53 !important;
			display: block !important;
			margin-top: 0 !important;
			margin-left: 0 !important;
			position: static !important;
			top: auto !important;
			right: auto !important;
			float: none !important;
			transform: none !important;
			border-radius: 0 !important;
			box-shadow: none !important;
			border: 0 !important;
			background-image: none !important;
			line-height: 0 !important;
			padding: 0 !important;
		}
		#zapis .screen3 .calc__body {
			max-width: 860px;
			margin: 0 auto;
		}
		#zapis .screen3 .calc__body h2 { margin-bottom: 28px; }
		#zapis .screen3 .form__finish {
			padding: 0;
			max-width: 760px;
			margin: 0 auto;
			display: flex;
			flex-direction: column;
			gap: 22px;
		}
		#zapis .screen3 .auth-step-switch {
			display: flex;
			justify-content: center;
		}
		#zapis .screen3 .auth-step-switch ul {
			list-style: none;
			margin: 0 0 24px;
			padding: 0;
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 12px;
			flex-wrap: wrap;
		}
		#zapis .screen3 .auth-step-switch li {
			margin: 0 !important;
		}
		#zapis .screen3 .auth-step-tab {
			min-width: 140px;
			height: 42px;
			border: 1px solid #111;
			border-radius: 21px;
			background: #fff;
			padding: 0 20px;
			font-family: "GothamPro-Medium";
			font-size: 18px;
			line-height: 40px;
			text-align: center;
			cursor: pointer;
			transition: background-color .2s ease, border-color .2s ease;
		}
		#zapis .screen3 .auth-step-tab.active {
			background: #f9ce54;
			border-color: #f9ce54;
		}
		#zapis .screen3 .js-auth-tab input[type="text"],
		#zapis .screen3 .js-auth-tab input[type="tel"],
		#zapis .screen3 .js-auth-tab input[type="email"],
		#zapis .screen3 .js-auth-tab input[type="password"] {
			width: 100%;
			box-sizing: border-box;
		}
		#zapis .screen3 .js-auth-register,
		#zapis .screen3 .js-auth-login {
			display: grid;
			gap: 14px 20px;
			align-items: start;
		}
		#zapis .screen3 .js-auth-register {
			grid-template-columns: repeat(2, minmax(0, 1fr));
		}
		#zapis .screen3 .js-auth-login {
			grid-template-columns: repeat(2, minmax(0, 1fr));
		}
		#zapis .screen3 .js-auth-register .row-full,
		#zapis .screen3 .js-auth-register .phone-prefix-wrap,
		#zapis .screen3 .js-auth-register .email-control {
			grid-column: 1 / -1;
		}
		#zapis .screen3 .js-auth-register .form__finish-left,
		#zapis .screen3 .js-auth-register .form__finish-right,
		#zapis .screen3 .js-auth-login .form__finish-left,
		#zapis .screen3 .js-auth-login .form__finish-right {
			width: 100% !important;
			float: none !important;
			margin: 0 !important;
			min-width: 0;
		}
		#zapis .screen3 .row-full {
			width: 100% !important;
			float: none !important;
		}
		#zapis .screen3 .js-auth-tab .clearFloat {
			display: none;
		}
		#zapis .screen3 .js-auth-register .controls,
		#zapis .screen3 .js-auth-login .controls {
			margin: 0 !important;
			min-width: 0;
		}
		#zapis .screen3 .auth-col-full {
			width: 100%;
			float: none;
		}
		#zapis .screen3 .email-control input {
			display: block;
			width: 100%;
			height: 48px;
			border: 1px solid #1d1d1d;
			border-radius: 16px;
			padding: 0 20px;
			background: #fff;
			box-sizing: border-box;
		}
		#zapis .screen3 .phone-prefix-wrap {
			display: flex;
			align-items: center;
			gap: 12px;
		}
		#zapis .screen3 .phone-prefix-wrap input {
			flex: 1 1 auto;
			min-width: 0;
			width: auto !important;
		}
		#zapis .screen3 .email-note {
			margin-top: 8px;
			font-size: 13px;
			line-height: 1.25;
			color: #777;
		}
		#zapis .screen3 .js-booking-contact {
			margin-top: 8px;
		}
		#zapis .screen3 .error-msg {
			margin-top: 8px;
		}
		#zapis .screen1 .error-msg {
			margin: 8px 0 0;
			color: #9b1c1c;
			font-size: 14px;
			line-height: 1.35;
		}
		#zapis .zapis-reserved-notice {
			display: none;
			position: relative;
			margin: 0 0 16px;
			padding: 12px 42px 12px 14px;
			background: #fff6d8;
			border: 1px solid #f3d378;
			border-radius: 10px;
			color: #222;
			font-family: "GothamPro-Medium", sans-serif;
			font-size: 14px;
			line-height: 1.4;
		}
		#zapis .zapis-reserved-notice.is-visible {
			display: block;
		}
		#zapis .zapis-reserved-notice__close {
			position: absolute;
			top: 4px;
			right: 8px;
			border: 0;
			background: transparent;
			padding: 4px 6px;
			font-size: 22px;
			line-height: 1;
			cursor: pointer;
			color: #333;
		}
		#zapis .calendar__master-item label.btn-select.reserved {
			cursor: pointer;
			background-color: #ddd;
			pointer-events: auto;
		}
		#zapis.show .calendar__master.preload .calendar__master-item,
		#zapis.in .calendar__master.preload .calendar__master-item,
		#zapis.show .calendar__master--lesson.preload .calendar__master-item,
		#zapis.in .calendar__master--lesson.preload .calendar__master-item {
			opacity: 1;
		}
		#zapis .screen1 .calendar__master:not(.slick-initialized),
		#zapis .screen-course-multi .calendar__master--lesson:not(.slick-initialized) {
			display: flex !important;
			flex-wrap: nowrap;
			overflow-x: auto;
			-webkit-overflow-scrolling: touch;
			width: 100% !important;
			max-width: 100% !important;
		}
		#zapis .screen1 .calendar__master:not(.slick-initialized) .calendar__master-item,
		#zapis .screen-course-multi .calendar__master--lesson:not(.slick-initialized) .calendar__master-item {
			flex: 0 0 100%;
			width: 100%;
			min-width: 100%;
			box-sizing: border-box;
			opacity: 1 !important;
		}
		#zapis .screen1 .calendar__master-item .btns-m,
		#zapis .screen-course-multi .calendar__master--lesson .calendar__master-item .btns-m {
			display: grid;
			grid-template-columns: repeat(4, 1fr);
			gap: 6px;
			padding: 0 2px;
			max-height: calc(100vh - 360px);
			overflow-y: auto;
			-webkit-overflow-scrolling: touch;
		}
		#zapis .screen1 .calendar__master-item .btns-m .btn-select,
		#zapis .screen-course-multi .calendar__master--lesson .calendar__master-item .btns-m .btn-select {
			width: 100% !important;
			min-width: 0 !important;
			padding: 6px 2px !important;
			font-size: 11px !important;
			height: auto !important;
			line-height: 1.4 !important;
			box-sizing: border-box !important;
			display: inline-block !important;
			margin: 0 !important;
			border-radius: 6px !important;
			box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08) !important;
			background-color: #fff !important;
			border: 1px solid #e0e0e0 !important;
			text-align: center !important;
		}
		#zapis .screen1 .calendar__master-item .btns-m .btn-select.reserved {
			background-color: #f0f0f0 !important;
			color: #555 !important;
			border-color: #e8e8e8 !important;
		}
		#zapis .screen1 .calendar__master-item .btns-m input:checked + .btn-select {
			background-color: #f7cc53 !important;
			border-color: #f7cc53 !important;
			box-shadow: 0 0 0 2px rgba(247, 204, 83, 0.3) !important;
		}
		#zapis.modal {
			padding-right: 0 !important;
		}
		body.modal-open {
			padding-right: 0 !important;
		}
		#zapis .modal-dialog {
			margin: 30px auto !important;
			left: auto !important;
			right: auto !important;
		}
		#zapis .screen3 .password-field-wrap {
			position: relative;
			width: 100%;
			display: block;
			min-height: 48px;
		}
		#zapis .screen3 .password-field-wrap input {
			display: block;
			width: 100% !important;
			padding-right: 122px;
		}
		#zapis .screen3 .password-toggle {
			position: absolute;
			top: 24px;
			right: 20px;
			transform: translateY(-50%);
			border: 0;
			padding: 0;
			background: transparent;
			font-size: 14px;
			font-weight: 600;
			line-height: 1;
			color: #1d1d1d;
			cursor: pointer;
			white-space: nowrap;
			z-index: 2;
		}
		#zapis .screen3 .password-toggle:focus {
			outline: none;
			color: #000;
		}
		#zapis .screen3 .field-error {
			border-color: #d93c3c !important;
			box-shadow: 0 0 0 1px rgba(217, 60, 60, 0.25);
		}
		#zapis .screen3 .calc__btn {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 16px;
			flex-wrap: nowrap;
			padding-left: 0 !important;
			overflow: visible;
		}
		#zapis .screen3 .calc__btn .btn-next {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: auto;
			min-width: 240px;
			padding: 0 28px;
			margin: 0 !important;
			float: none;
		}
		#zapis .screen3 .calc__btn .close__btn {
			margin-top: 0;
			float: none;
		}
		#zapis .screen4 .calc__btn {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 18px;
			flex-wrap: wrap;
		}
		#zapis .screen4 #zapis__add-calendar,
		#zapis .screen4 #zapis__enable-notify,
		#zapis .screen4 .btn-fin {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			min-width: 260px;
			padding: 0 24px;
			height: 56px;
			line-height: 1;
			box-sizing: border-box;
			text-align: center;
			white-space: nowrap;
			font-size: 20px;
			text-transform: none;
		}
		#zapis .screen4 #zapis__add-calendar {
			border: 0;
			cursor: pointer;
		}
		#zapis .screen4 #zapis__enable-notify {
			border: 1px solid #f9ce54;
			background: #fff;
			color: #000;
			cursor: pointer;
			border-radius: 28px;
			font-family: "GothamPro-Medium";
			font-weight: 500;
		}
		#zapis .calc__btn .btn-next.is-loading {
			pointer-events: none;
			opacity: .9;
		}
		#zapis .calc__btn .btn-next .btn-spinner {
			display: none;
			width: 14px;
			height: 14px;
			margin-right: 8px;
			border: 2px solid rgba(0,0,0,.25);
			border-top-color: #000;
			border-radius: 50%;
			animation: bookingSpin .75s linear infinite;
			vertical-align: middle;
		}
		#zapis .calc__btn .btn-next.is-loading .btn-spinner {
			display: inline-block;
		}
		.master__services .courseList__item {
			display: grid !important;
			grid-template-columns: minmax(140px, 180px) minmax(0, 1fr) auto;
			gap: 8px 18px;
			align-items: start;
			margin: 0 0 18px !important;
			padding: 18px !important;
			border-radius: 18px;
			background: #fff;
			box-shadow: 0 10px 26px rgba(0, 0, 0, 0.08);
			box-sizing: border-box;
		}
		.master__services .courseList__item:last-child {
			margin-bottom: 0 !important;
		}
		.master__services .courseList__item .stockList__item-coll {
			float: none !important;
			width: auto !important;
			max-width: none !important;
			margin: 0 !important;
			padding: 0 !important;
			line-height: 1.35;
			box-sizing: border-box;
		}
		.master__services .courseList__item .course__coll0 {
			grid-row: 1 / span 7;
			width: 100% !important;
		}
		.master__services .courseList__item .course__coll0 img {
			display: block;
			width: 100% !important;
			max-width: 180px !important;
			aspect-ratio: 4 / 3;
			object-fit: cover;
			border-radius: 14px !important;
		}
		.master__services .courseList__item .stock__coll1 {
			font-family: "GothamPro-Bold", sans-serif;
			font-size: 18px;
			line-height: 1.2;
		}
		.master__services .courseList__item .stock__coll2 {
			color: #555;
			overflow-wrap: anywhere;
		}
		.master__services .courseList__item .stock__coll4 {
			font-family: "GothamPro-Bold", sans-serif;
			font-size: 16px;
		}
		.master__services .courseList__item .course__seats {
			font-family: "GothamPro-Medium", sans-serif;
			color: #333;
		}
		.master__services .courseList__item .course__seats.is-full {
			color: #9b1c1c;
		}
		.master__services .courseList__item .plus-course {
			grid-column: 3;
			grid-row: 1 / span 3;
			justify-self: end;
			align-self: start;
			margin: 0 !important;
		}
		.master__services .courseList__item .plus-course.is-disabled,
		.master__services .courseList__item .plus-course:disabled {
			opacity: .45;
			cursor: not-allowed;
			pointer-events: none;
		}
		.master__services .courseList__item .clearFloat,
		.master__services .courseList__item br {
			display: none !important;
		}
		@keyframes bookingSpin {
			to { transform: rotate(360deg); }
		}
		@media (max-width: 820px) {
			.master__services .courseList__item {
				grid-template-columns: 1fr;
				gap: 10px;
				margin-bottom: 18px !important;
				padding: 14px !important;
			}
			.master__services .courseList__item .course__coll0 {
				grid-row: auto;
			}
			.master__services .courseList__item .course__coll0 img {
				max-width: 100% !important;
				width: 100% !important;
			}
			.master__services .courseList__item .plus-course {
				grid-column: auto;
				grid-row: auto;
				justify-self: start;
				margin-top: 6px !important;
			}
			#zapis .modal-dialog {
				width: min(96vw, 520px) !important;
				margin: 12px auto !important;
			}
			#zapis .screen1 .calendar__master .slick-slide,
			#zapis .screen1 .calendar__master .slick-slide > div {
				height: auto !important;
			}
			#zapis .screen1 .calendar__master-item,
			#zapis .screen-course-multi .calendar__master--lesson .calendar__master-item {
				max-height: calc(100vh - 260px);
				overflow: visible;
			}
			#zapis .screen1 .calendar__master-item .btns-m {
				max-height: calc(100vh - 360px);
				overflow-y: auto;
				-webkit-overflow-scrolling: touch;
				padding-right: 4px;
				margin-bottom: 0;
			}
			#zapis .calendar__master-item label.btn-select.reserved {
				cursor: pointer;
				background-color: #ddd;
			}
			#zapis .screen4 #zapis__add-calendar,
			#zapis .screen4 #zapis__enable-notify,
			#zapis .screen4 .btn-fin {
				min-width: 100%;
				font-size: 18px;
			}
			#zapis .screen3 .form__finish {
				padding: 0;
			}
			#zapis .screen3 .auth-step-tab {
				min-width: 126px;
				font-size: 16px;
			}
			#zapis .screen3 .js-auth-register .form__finish-left,
			#zapis .screen3 .js-auth-register .form__finish-right,
			#zapis .screen3 .js-auth-login .form__finish-left,
			#zapis .screen3 .js-auth-login .form__finish-right {
				width: 100%;
				float: none;
			}
			#zapis .screen3 .phone-prefix-wrap {
				display: flex;
				gap: 8px;
				align-items: center;
			}
			#zapis .screen3 .form__finish-top.control-group {
				display: flex;
				margin: 0;
				flex-direction: column;
				gap: 10px;
			}
			#zapis .screen3 .form__finish-left,
			#zapis .screen3 .form__finish-right {
				float: none !important;
				width: 100% !important;
				margin: 0 0 12px !important;
			}
			#zapis .screen3 .form__finish-left input,
			#zapis .screen3 .form__finish-right input,
			#zapis .screen3 .phone-prefix-wrap input {
				width: 100% !important;
				float: none !important;
			}
			#zapis .screen3 .phone-prefix-wrap input {
				width: auto !important;
				flex: 1 1 auto;
				min-width: 0;
			}
			#zapis .screen3 .password-field-wrap {
				min-height: 46px;
			}
			#zapis .screen3 .password-field-wrap input {
				padding-right: 92px;
			}
			#zapis .screen3 .password-toggle {
				top: 23px;
				right: 14px;
			}
			#zapis .screen3 .calc__btn {
				display: flex;
				flex-direction: column;
				align-items: center;
				gap: 10px;
				padding-left: 0 !important;
				overflow: visible;
			}
			#zapis .screen3 .calc__btn .btn-next {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				width: auto;
				min-width: 220px;
				padding: 0 28px;
				margin: 0 !important;
				float: none;
			}
			#zapis .screen3 .calc__btn .close__btn {
				margin-top: 0;
			}
		}
		@media (max-width: 767px) {
			#zapis .screen1 .calendar__master:not(.slick-initialized) {
				gap: 8px;
			}
			#zapis .screen1 .calendar__master-item {
				padding-bottom: 8px;
			}
			#zapis .screen1 .calendar__master.slick-initialized .slick-list {
				margin-left: -4px;
				margin-right: -4px;
			}
			#zapis .screen1 .calendar__master.slick-initialized .slick-slide {
				box-sizing: border-box;
				padding: 0 4px;
			}
		}
		@media (min-width: 768px) and (max-width: 820px) {
			#zapis .screen1 .calendar__master:not(.slick-initialized) {
				gap: 30px;
			}
			#zapis .screen1 .calendar__master.slick-initialized .slick-list {
				margin-left: -15px;
				margin-right: -15px;
			}
			#zapis .screen1 .calendar__master.slick-initialized .slick-slide {
				box-sizing: border-box;
				padding: 0 15px;
			}
		}
		@media (min-width: 821px) {
			#zapis .screen1 .calendar__master {
				width: 100% !important;
				max-width: 100% !important;
			}
			#zapis .screen1 .calendar__master:not(.slick-initialized) {
				gap: 8px;
			}
			#zapis .screen1 .calendar__master:not(.slick-initialized) .calendar__master-item {
				flex: 0 0 calc((100% - 16px) / 3);
				width: calc((100% - 16px) / 3);
				min-width: 0;
			}
			#zapis .screen1 .calendar__master.slick-initialized .slick-slide {
				box-sizing: border-box;
				padding: 0 4px;
			}
			#zapis .screen1 .calendar__master .slick-list,
			#zapis .screen1 .calendar__master .slick-track,
			#zapis .screen1 .calendar__master .slick-slide,
			#zapis .screen1 .calendar__master .slick-slide > div,
			#zapis .screen1 .calendar__master-item {
				height: auto !important;
			}
			#zapis .screen1 .calendar__master-item .btns-m {
				display: grid !important;
				grid-template-columns: repeat(6, minmax(0, 1fr)) !important;
				justify-content: stretch;
				align-items: start;
				align-content: start;
				gap: 6px;
				width: 100% !important;
				max-width: 100% !important;
				max-height: none !important;
				height: auto !important;
				overflow: visible !important;
				margin-left: 0;
				margin-right: 0;
				padding: 0 2px;
			}
			#zapis .screen1 .calendar__master-item .btns-m .btn-select {
				width: 100% !important;
				min-width: 0 !important;
				max-width: none !important;
				flex: none !important;
				box-sizing: border-box !important;
				padding: 6px 2px !important;
				font-size: 11px !important;
				height: auto !important;
				line-height: 1.4 !important;
				margin: 0 !important;
				border-radius: 6px !important;
				box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08) !important;
				background-color: #fff !important;
				border: 1px solid #e0e0e0 !important;
				text-align: center !important;
			}
		}
		</style>
			<div class="accordionWrapper">
				<?php
				$accCounter = 0;
				foreach ((array) $pricesStructuredWithIds as $cat) :
					$catTitle = (string) ($cat['title'] ?? '');
					$items = (array) ($cat['items'] ?? []);
					if ($items === []) {
						continue;
					}
					$accCounter++;
				?>
				<div class="accordionItem opened">
				<h2 class="accordionItemHeading accordionItemHeading<?php echo (int) $accCounter; ?>"><?php echo $this->escape($catTitle); ?></h2>
				<div class="accordionItemContent accordionItemContent<?php echo (int) $accCounter; ?>">
					<div class="priceList">
						<?php foreach ($items as $item) : ?>
						<?php
							$durationMin = (int) ($item['duration'] ?? 0);
							$pauseMin = (int) ($item['pause_min'] ?? 0);
							$srvTime = $pauseMin > 0 ? ($durationMin . '.' . $pauseMin) : (string) $durationMin;
							$itemCatId = (int) ($cat['cat_id'] ?? 0);
							$itemSvcId = (int) ($item['svc_id'] ?? 0);
							$itemTagId = (int) ($item['tag_id'] ?? 0);
							$itemLegacyCatId = (int) ($item['legacy_cat_id'] ?? 0);
							$isHighlightedService = $highlightSearchService
								&& $serviceMatchesSearchFilter($cat, $item, $filterServiceId, $filterTagId, $filterServiceTitle, $filterTagTitle);
						?>
						<div class="priceList__item<?php echo $isHighlightedService ? ' highlighted-service' : ''; ?>" data-cat-id="<?php echo $itemCatId; ?>" data-svc-id="<?php echo $this->escape((string) ($item['svc_id'] ?? '')); ?>" data-tag-id="<?php echo $itemTagId; ?>" data-legacy-cat-id="<?php echo $itemLegacyCatId; ?>">
							<div class="priceList__item-coll price__coll1 service-name"><?php echo $this->escape($catTitle . ' - ' . (string) ($item['name'] ?? '')); ?></div>
							<div class="priceList__item-coll price__coll2 service-price">от <?php echo number_format((int) ($item['price'] ?? 0), 0, '.', ' '); ?> <span class="price_span">₽</span></div>
							<div class="priceList__item-coll price__coll3"><?php echo (int) ($item['duration'] ?? 0); ?> мин</div>
							<button type="button" id="btn_order" class="btn_add-master plus" aria-label="<?php echo $this->escape('Записаться: ' . (string) ($item['name'] ?? '')); ?>" data-booking-toggle="1"<?php if ($isGuestViewer) : ?> data-requires-login="1"<?php else : ?> data-toggle="modal" data-target="#zapis"<?php endif; ?> data-service-id="<?php echo $this->escape((string) ($item['svc_id'] ?? '')); ?>" data-service-name="<?php echo $this->escape((string) ($item['name'] ?? '')); ?>" data-srv-time="<?php echo $this->escape($srvTime); ?>"></button>
							<div class="clearFloat"></div>
							<?php
							$serviceRecommendation = trim((string) ($item['recommendation'] ?? ''));
							include JPATH_ROOT . '/templates/ryba/html/service-recommendation.php';
							?>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<?php if (!empty($stockPricesStructuredWithIds)) : ?>
	<section class="master__services master__services--fullbleed master__block master__block--stock">
		<div class="container">
			<div class="accordionWrapper">
				<div class="accordionItem opened master__offer-box">
					<button class="master__section-label-btn" type="button">Акционные услуги:</button>
					<div class="accordionItem opened master__offer-box__body">
						<?php
						$stockAccCounter = 0;
						foreach ((array) $stockPricesStructuredWithIds as $stockCategory) :
							$stockCategoryTitle = (string) ($stockCategory['title'] ?? '');
							$stockItems = array_values(array_filter((array) ($stockCategory['items'] ?? []), static function ($stockItem) {
								return (int) ($stockItem['count_stock'] ?? 0) > 0 && (int) ($stockItem['stock_service_id'] ?? 0) > 0;
							}));
							if ($stockItems === []) {
								continue;
							}
							$stockAccCounter++;
						?>
						<div class="stockCategory">
						<h2 class="accordionItemHeading2"><?php echo $this->escape($stockCategoryTitle); ?></h2>
						<div class="accordionItemContent2">
							<div class="stockList">
								<?php foreach ($stockItems as $stockItem) : ?>
								<?php
									$stockDurationMin = (int) ($stockItem['duration'] ?? 0);
									$stockPauseMin = (int) ($stockItem['pause_min'] ?? 0);
									$stockSrvTime = $stockPauseMin > 0 ? ($stockDurationMin . '.' . $stockPauseMin) : (string) $stockDurationMin;
									$stockPrice = (int) ($stockItem['price'] ?? 0);
									$stockOldPrice = (int) ($stockItem['old_price'] ?? 0);
									$stockDescription = trim((string) ($stockItem['about_stock'] ?? ''));
									$stockCountLeft = (int) ($stockItem['count_stock'] ?? 0);
									$stockServiceId = (int) ($stockItem['stock_service_id'] ?? 0);
									$stockIsSoldOut = $stockServiceId <= 0 || $stockCountLeft <= 0;
									if ($stockIsSoldOut) {
										continue;
									}
									$isHighlightedStock = $highlightSearchService
										&& $serviceMatchesSearchFilter($stockCategory, $stockItem, $filterServiceId, $filterTagId, $filterServiceTitle, $filterTagTitle);
								?>
								<?php $stockDiscountPct = ($stockOldPrice > $stockPrice && $stockPrice > 0) ? (int) round(($stockOldPrice - $stockPrice) / $stockOldPrice * 100) : 0; ?>
								<div class="stockList__item<?php echo $stockIsSoldOut ? ' is-unavailable' : ''; ?><?php echo $isHighlightedStock ? ' highlighted-service' : ''; ?><?php echo $stockDiscountPct > 0 ? ' has-old-price' : ''; ?>" data-cat-id="<?php echo (int) ($stockCategory['cat_id'] ?? 0); ?>" data-svc-id="<?php echo $this->escape((string) ($stockItem['svc_id'] ?? '')); ?>" data-stock-service-id="<?php echo $stockServiceId; ?>" data-tag-id="<?php echo (int) ($stockItem['tag_id'] ?? 0); ?>" data-legacy-cat-id="<?php echo (int) ($stockItem['legacy_cat_id'] ?? 0); ?>">
									<?php if ($stockDiscountPct > 0) : ?><div class="stockList__item-coll stock__badges"><span class="card-disc">−<?php echo $stockDiscountPct; ?>%</span></div><?php endif; ?>
									<div class="stockList__item-coll stock__coll1"><?php echo $this->escape($stockCategoryTitle . ' - ' . (string) ($stockItem['name'] ?? '')); ?></div>
									<div class="stockList__item-coll stock__coll2"><?php echo $this->escape($stockDescription !== '' ? $stockDescription : 'Акционное предложение'); ?></div>
									<div class="stockList__item-coll stock__coll4"><?php echo number_format($stockPrice, 0, '.', ' '); ?> <i class="akzii_price">₽</i></div>
									<?php if ($stockDiscountPct > 0) : ?><div class="stockList__item-coll stock__coll3"><?php echo number_format($stockOldPrice, 0, '.', ' '); ?> <i class="old_price">₽</i></div><?php endif; ?>
									<div class="stockList__item-coll stock__coll5"><?php echo $stockDurationMin; ?> мин</div>
									<div class="stockList__item-coll stock__coll6">осталось предложений: <?php echo $stockCountLeft > 0 ? $stockCountLeft : 0; ?></div>
									<button
										type="button"
										class="btn_add-master plus plus-stock<?php echo $stockIsSoldOut ? ' is-disabled' : ''; ?>"
										data-booking-toggle="1"
										data-booking-disabled="<?php echo $stockIsSoldOut ? '1' : '0'; ?>"
										title="<?php echo $stockIsSoldOut ? 'Акция закончилась' : 'Записаться на акцию'; ?>"
										aria-label="<?php echo $stockIsSoldOut ? 'Акция закончилась' : 'Записаться на акцию'; ?>"
										<?php if ($stockIsSoldOut) : ?>
										disabled="disabled"
										aria-disabled="true"
										<?php elseif ($isGuestViewer) : ?>
										data-requires-login="1"
										<?php else : ?>
										data-toggle="modal"
										data-target="#zapis"
										<?php endif; ?>
										data-booking-kind="stock"
										data-service-id="<?php echo $this->escape((string) ($stockItem['svc_id'] ?? '')); ?>"
										data-stock-service-id="<?php echo $stockServiceId; ?>"
										data-service-name="<?php echo $this->escape((string) ($stockItem['name'] ?? '')); ?>"
										data-srv-time="<?php echo $this->escape($stockSrvTime); ?>"
									></button>
									<div class="clearFloat"></div>
									<?php
									$serviceRecommendation = trim((string) ($stockItem['recommendation'] ?? ''));
									include JPATH_ROOT . '/templates/ryba/html/service-recommendation.php';
									?>
								</div>
								<?php endforeach; ?>
							</div>
						</div>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if (!empty($coursesStructured)) : ?>
	<section class="master__services master__services--fullbleed master__block master__block--courses">
		<div class="container">
			<div class="accordionWrapper">
				<div class="accordionItem opened master__offer-box">
					<button class="master__section-label-btn" type="button">Курсы:</button>
					<div class="accordionItem opened master__offer-box__body">
						<div class="stockList">
							<?php foreach ((array) $coursesStructured as $courseItem) : ?>
							<?php
								$courseCategoryTitle = trim((string) ($courseItem['category_title'] ?? ''));
								$courseTitle = trim((string) ($courseItem['title'] ?? $courseItem['description'] ?? ''));
								$courseDescription = trim((string) ($courseItem['description'] ?? ''));
								$courseMediaPath = trim((string) ($courseItem['media_path'] ?? ''));
								$courseMediaUrl = '';
								if ($courseMediaPath !== '') {
									if (class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
										$courseMediaUrl = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::publicUrl($courseMediaPath, true);
									}
									if ($courseMediaUrl === '') {
										$courseMediaUrl = $resolveProfileImage($courseMediaPath);
										if ($courseMediaUrl !== '' && strpos($courseMediaUrl, 'http') !== 0 && $courseMediaUrl[0] !== '/') {
											$courseMediaUrl = '/' . ltrim($courseMediaUrl, '/');
										}
									}
								}
								$coursePrice = (int) ($courseItem['price'] ?? 0);
								$courseDurationMin = (int) ($courseItem['duration_min'] ?? 0);
								$courseCapacity = (int) ($courseItem['capacity'] ?? 0);
								$courseBookingCount = max(0, (int) ($courseItem['booking_count'] ?? 0));
								$courseBookingMode = trim((string) ($courseItem['booking_mode'] ?? 'free'));
								$courseId = (int) ($courseItem['id'] ?? 0);
								$courseSlotId = (int) ($courseItem['slot_id'] ?? 0);
								$courseSlotUtc = trim((string) ($courseItem['slot_start_utc'] ?? ''));
								$courseCapacityTotal = $courseBookingMode === 'fixed'
									? max(1, (int) ($courseItem['slot_capacity_total'] ?? $courseCapacity ?: 1))
									: max(1, $courseCapacity ?: 1);
								$courseSeatsLeft = max(0, $courseCapacityTotal - $courseBookingCount);
								$courseIsFull = $courseSeatsLeft <= 0;
								$courseParts = array_values((array) ($courseItem['parts'] ?? []));
								$courseLessons = max(1, count($courseParts));
								$viewerMayRepeatCourse = (int) $currentUser->id > 0
									&& class_exists(\Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::class, false)
									&& \Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::isMaster($currentUser);
								$bookedParts = (array) ($currentUserCoursePartBookings[$courseId] ?? []);
								$courseAlreadyBooked = false;
								if (!$viewerMayRepeatCourse) {
									if ($courseLessons > 1) {
										$courseAlreadyBooked = true;
										foreach ($courseParts as $partIndex => $coursePartRow) {
											$partNo = (int) ($coursePartRow['part_no'] ?? ($partIndex + 1));
											if (empty($bookedParts[$partNo])) {
												$courseAlreadyBooked = false;
												break;
											}
										}
									} elseif ($courseBookingMode === 'fixed') {
										$courseAlreadyBooked = $courseId > 0 && !empty($currentUserCourseBookings[$courseId]);
									} else {
										$courseAlreadyBooked = $courseId > 0 && !empty($currentUserCourseBookings[$courseId]);
										if ($courseSlotId > 0 && !empty($currentUserCourseSlotBookings[$courseSlotId])) {
											$courseAlreadyBooked = true;
										}
									}
								}
								$courseServiceName = $courseTitle !== '' ? ('Курс: ' . $courseTitle) : 'Курс';
								$courseBookPart = 1;
								$courseStarted = false;
								$coursePartFull = false;
								$coursePartsPayload = [];
								foreach ($courseParts as $partIndex => $coursePartRow) {
									$payloadPartNo = (int) ($coursePartRow['part_no'] ?? ($partIndex + 1));
									$coursePartsPayload[] = [
										'part_no' => $payloadPartNo,
										'duration_min' => (int) ($coursePartRow['duration_min'] ?? $courseDurationMin),
										'slot_id' => (int) ($coursePartRow['slot_id'] ?? 0),
										'slot_start_utc' => trim((string) ($coursePartRow['slot_start_utc'] ?? '')),
										'slot_end_utc' => trim((string) ($coursePartRow['slot_end_utc'] ?? '')),
										'booked' => !$viewerMayRepeatCourse && !empty($bookedParts[$payloadPartNo]),
									];
								}
								if ($courseLessons === 1 && $courseBookingMode !== 'fixed') {
									$courseBookPart = 1;
								} elseif ($courseLessons > 1 && $courseBookingMode !== 'fixed') {
									if ($bookedParts !== [] && !$courseIsFull) {
										$courseIsFull = false;
									}
								} elseif ($courseLessons > 1 && $courseSlotUtc !== '') {
									try {
										$courseStarted = (new \DateTimeImmutable($courseSlotUtc, new \DateTimeZone('UTC'))) <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
									} catch (\Throwable $e) {
										$courseStarted = false;
									}
								}
								$courseButtonDisabled = $courseIsFull || $courseAlreadyBooked || $courseStarted || $coursePartFull;
								if ($courseAlreadyBooked) {
									$courseButtonTitle = $courseLessons > 1 ? 'Вы уже записаны на все занятия курса' : 'Вы уже записаны на этот курс';
								} elseif ($courseStarted) {
									$courseButtonTitle = 'Курс уже начался';
								} elseif ($courseIsFull) {
									$courseButtonTitle = 'На курсе больше нет свободных мест';
								} elseif ($coursePartFull) {
									$courseButtonTitle = 'На занятие ' . $courseBookPart . ' больше нет свободных мест';
								} elseif ($courseLessons > 1) {
									$courseButtonTitle = 'Записаться на курс';
								} else {
									$courseButtonTitle = 'Записаться на курс';
								}
								$courseSlotIso = '';
								if ($courseSlotUtc !== '') {
									try {
										$courseSlotIso = (new \DateTimeImmutable($courseSlotUtc, new \DateTimeZone('UTC')))
											->setTimezone(new \DateTimeZone('UTC'))
											->format(\DateTimeInterface::ATOM);
									} catch (\Throwable $e) {
										$courseSlotIso = '';
									}
								}
							?>
							<div class="stockList__item courseList__item<?php echo $courseButtonDisabled ? ' is-unavailable' : ''; ?>">
								<?php if ($courseMediaUrl !== '') : ?>
								<div class="stockList__item-coll course__coll0">
									<img src="<?php echo $this->escape($courseMediaUrl); ?>" alt="<?php echo $this->escape($courseTitle !== '' ? $courseTitle : 'Курс'); ?>" loading="lazy">
								</div>
								<?php endif; ?>
								<div class="stockList__item-coll stock__coll1"><?php echo $this->escape($courseTitle !== '' ? $courseTitle : 'Курс'); ?></div>
								<?php if ($courseCategoryTitle !== '') : ?>
								<div class="stockList__item-coll course__coll1b"><?php echo $this->escape($courseCategoryTitle); ?></div>
								<?php endif; ?>
								<?php if ($courseDescription === '' || $courseDescription !== $courseTitle) : ?>
								<div class="stockList__item-coll stock__coll2"><?php echo $this->escape($courseDescription !== '' ? $courseDescription : 'Описание курса не заполнено'); ?></div>
								<?php endif; ?>
								<div class="stockList__item-coll stock__coll4"><?php echo number_format($coursePrice, 0, '.', ' '); ?> <i class="akzii_price">₽</i></div>
								<?php if ($courseLessons > 1) : ?>
								<div class="stockList__item-coll course__lessons-count">Занятий: <?php echo $courseLessons; ?></div><br>
								<?php else : ?>
								<div class="stockList__item-coll stock__coll5"><?php echo $courseDurationMin; ?> мин</div><br>
								<?php endif; ?>
								<div class="stockList__item-coll stock__coll6 course__seats<?php echo $courseIsFull ? ' is-full' : ''; ?>">Свободно мест: <?php echo $courseSeatsLeft; ?> из <?php echo $courseCapacityTotal; ?></div>
								<?php if ($courseLessons > 1) : ?>
								<ol class="stockList__item-coll course__lessons">
									<?php foreach ($courseParts as $partIndex => $coursePartRow) : ?>
									<?php
									$partNo = (int) ($coursePartRow['part_no'] ?? ($partIndex + 1));
									$partStartUtc = trim((string) ($coursePartRow['slot_start_utc'] ?? ''));
									$partStartIso = '';
									if ($courseBookingMode === 'fixed' && $partStartUtc !== '') {
										try {
											$partStartIso = (new \DateTimeImmutable($partStartUtc, new \DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM);
										} catch (\Throwable $e) {
											$partStartIso = '';
										}
									}
									$partBooked = !empty($currentUserCoursePartBookings[$courseId][$partNo]);
									?>
									<li class="course__lesson<?php echo $partBooked ? ' is-booked' : ''; ?>">
										<span class="course__lesson-name">Занятие <?php echo $partNo; ?></span>
										<?php if ($partStartIso !== '') : ?>
										<span class="course__lesson-time lk-time-utc" data-time-utc="<?php echo $this->escape($partStartIso); ?>"><?php echo $this->escape($partStartUtc); ?></span>
										<?php endif; ?>
										<span class="course__lesson-duration"><?php echo (int) ($coursePartRow['duration_min'] ?? 0); ?> мин</span>
										<?php if ($partBooked && $courseBookingMode !== 'fixed') : ?>
										<span class="course__lesson-badge">вы записаны</span>
										<?php endif; ?>
									</li>
									<?php endforeach; ?>
								</ol>
								<?php if ($courseBookingMode !== 'fixed') : ?>
								<div class="stockList__item-coll course__coll7">Запись: каждое занятие — в свободное время мастера</div>
								<?php endif; ?>
								<?php elseif ($courseBookingMode === 'fixed' && $courseSlotUtc !== '') : ?>
								<div class="stockList__item-coll course__coll7">Дата и время: <span class="lk-time-utc" data-time-utc="<?php echo $this->escape($courseSlotIso); ?>"><?php echo $this->escape($courseSlotUtc); ?></span></div>
								<?php else : ?>
								<div class="stockList__item-coll course__coll7">Запись: по свободному времени мастера</div>
								<?php endif; ?>
								<button
									type="button"
									class="btn_add-master plus plus-course<?php echo $courseButtonDisabled ? ' is-disabled' : ''; ?>"
									data-booking-toggle="1"
									data-booking-disabled="<?php echo $courseButtonDisabled ? '1' : '0'; ?>"
									title="<?php echo $this->escape($courseButtonTitle); ?>"
									aria-label="<?php echo $this->escape($courseButtonTitle); ?>"
									<?php if ($courseButtonDisabled) : ?>
									disabled="disabled"
									aria-disabled="true"
									<?php elseif ($isGuestViewer) : ?>
									data-requires-login="1"
									<?php else : ?>
									data-toggle="modal"
									data-target="#zapis"
									<?php endif; ?>
									data-booking-kind="course"
									data-course-id="<?php echo $courseId; ?>"
									data-course-slot-id="<?php echo $courseSlotId; ?>"
									data-course-part="<?php echo max(1, $courseBookPart); ?>"
									data-course-lessons="<?php echo (int) $courseLessons; ?>"
									data-course-booking-mode="<?php echo $this->escape($courseBookingMode); ?>"
									data-course-title="<?php echo $this->escape($courseTitle !== '' ? $courseTitle : 'Курс'); ?>"
									data-course-price="<?php echo (int) $coursePrice; ?>"
									data-course-parts="<?php echo $this->escape(json_encode($coursePartsPayload, JSON_UNESCAPED_UNICODE)); ?>"
									data-fixed-time-utc="<?php echo $this->escape($courseSlotUtc); ?>"
									data-service-name="<?php echo $this->escape($courseServiceName); ?>"
									data-srv-time="<?php echo $this->escape((string) $courseDurationMin); ?>"
								></button>
								<div class="clearFloat"></div>
							</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if (!empty($searchesStructured)) : ?>
	<section class="master__services master__services--fullbleed master__block master__block--search">
		<div class="container">
			<div class="accordionWrapper">
				<div class="accordionItem opened master__offer-box">
					<button class="master__section-label-btn" type="button">Поиск моделей:</button>
					<div class="accordionItem opened master__offer-box__body">
						<div class="stockList">
							<?php foreach ((array) $searchesStructured as $searchItem) : ?>
							<?php
								$searchCategoryTitle = trim((string) ($searchItem['category_title'] ?? ''));
								$searchTitle = trim((string) ($searchItem['title'] ?? $searchItem['description'] ?? ''));
								$searchDescription = trim((string) ($searchItem['description'] ?? ''));
								$searchMediaPath = trim((string) ($searchItem['media_path'] ?? ''));
								$searchMediaUrl = '';
								if ($searchMediaPath !== '') {
									if (class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
										$searchMediaUrl = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::publicUrl($searchMediaPath, true);
									}
									if ($searchMediaUrl === '') {
										$searchMediaUrl = $resolveProfileImage($searchMediaPath);
										if ($searchMediaUrl !== '' && strpos($searchMediaUrl, 'http') !== 0 && $searchMediaUrl[0] !== '/') {
											$searchMediaUrl = '/' . ltrim($searchMediaUrl, '/');
										}
									}
								}
								$searchPrice = (int) ($searchItem['price'] ?? 0);
								$searchDurationMin = (int) ($searchItem['duration_min'] ?? 0);
								$searchCapacity = (int) ($searchItem['capacity'] ?? 0);
								$searchBookingCount = max(0, (int) ($searchItem['booking_count'] ?? 0));
								$searchBookingMode = trim((string) ($searchItem['booking_mode'] ?? 'free'));
								$searchId = (int) ($searchItem['id'] ?? 0);
								$searchSlotId = (int) ($searchItem['slot_id'] ?? 0);
								$searchSlotUtc = trim((string) ($searchItem['slot_start_utc'] ?? ''));
								$searchCapacityTotal = $searchBookingMode === 'fixed'
									? max(1, (int) ($searchItem['slot_capacity_total'] ?? $searchCapacity ?: 1))
									: max(1, $searchCapacity ?: 1);
								$searchSeatsLeft = max(0, $searchCapacityTotal - $searchBookingCount);
								$searchIsFull = $searchSeatsLeft <= 0;
								$searchAlreadyBooked = $searchId > 0 && !empty($currentUserSearchBookings[$searchId]);
								if ($searchSlotId > 0 && !empty($currentUserSearchSlotBookings[$searchSlotId])) {
									$searchAlreadyBooked = true;
								}
								$searchButtonDisabled = $searchIsFull || $searchAlreadyBooked;
								$searchButtonTitle = $searchAlreadyBooked ? 'Вы уже записаны на этот поиск' : ($searchIsFull ? 'На поиске больше нет свободных мест' : 'Записаться на поиск');
								$searchSlotIso = '';
								if ($searchSlotUtc !== '') {
									try {
										$searchSlotIso = (new \DateTimeImmutable($searchSlotUtc, new \DateTimeZone('UTC')))
											->setTimezone(new \DateTimeZone('UTC'))
											->format(\DateTimeInterface::ATOM);
									} catch (\Throwable $e) {
										$searchSlotIso = '';
									}
								}
							?>
							<div class="stockList__item courseList__item<?php echo $searchButtonDisabled ? ' is-unavailable' : ''; ?>">
								<?php if ($searchMediaUrl !== '') : ?>
								<div class="stockList__item-coll course__coll0">
									<img src="<?php echo $this->escape($searchMediaUrl); ?>" alt="<?php echo $this->escape($searchTitle !== '' ? $searchTitle : 'Поиск моделей'); ?>" loading="lazy">
								</div>
								<?php endif; ?>
								<?php if ($searchCategoryTitle !== '') : ?>
								<div class="stockList__item-coll course__coll1b"><?php echo $this->escape($searchCategoryTitle); ?></div>
								<?php endif; ?>
								<div class="stockList__item-coll stock__coll2"><?php echo $this->escape($searchDescription !== '' ? $searchDescription : ($searchTitle !== '' ? $searchTitle : 'Описание поиска не заполнено')); ?></div>
								<div class="stockList__item-coll stock__coll4"><?php echo number_format($searchPrice, 0, '.', ' '); ?> <i class="akzii_price">₽</i></div>
								<div class="stockList__item-coll stock__coll5"><?php echo $searchDurationMin; ?> мин</div><br>
								<div class="stockList__item-coll stock__coll6 course__seats<?php echo $searchIsFull ? ' is-full' : ''; ?>">Свободно мест: <?php echo $searchSeatsLeft; ?> из <?php echo $searchCapacityTotal; ?></div>
								<?php if ($searchBookingMode === 'fixed' && $searchSlotUtc !== '') : ?>
								<div class="stockList__item-coll course__coll7">Дата и время: <span class="lk-time-utc" data-time-utc="<?php echo $this->escape($searchSlotIso); ?>"><?php echo $this->escape($searchSlotUtc); ?></span></div>
								<?php else : ?>
								<div class="stockList__item-coll course__coll7">Запись: по свободному времени мастера</div>
								<?php endif; ?>
								<button
									type="button"
									class="btn_add-master plus plus-course<?php echo $searchButtonDisabled ? ' is-disabled' : ''; ?>"
									data-booking-toggle="1"
									data-booking-disabled="<?php echo $searchButtonDisabled ? '1' : '0'; ?>"
									title="<?php echo $this->escape($searchButtonTitle); ?>"
									aria-label="<?php echo $this->escape($searchButtonTitle); ?>"
									<?php if ($searchButtonDisabled) : ?>
									disabled="disabled"
									aria-disabled="true"
									<?php elseif ($isGuestViewer) : ?>
									data-requires-login="1"
									<?php else : ?>
									data-toggle="modal"
									data-target="#zapis"
									<?php endif; ?>
									data-booking-kind="search"
									data-search-id="<?php echo $searchId; ?>"
									data-search-slot-id="<?php echo $searchSlotId; ?>"
									data-fixed-time-utc="<?php echo $this->escape($searchSlotUtc); ?>"
									data-service-name="<?php echo $this->escape($searchTitle !== '' ? ('Поиск моделей: ' . $searchTitle) : 'Поиск моделей'); ?>"
									data-srv-time="<?php echo $this->escape((string) $searchDurationMin); ?>"
								></button>
								<div class="clearFloat"></div>
							</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
	<?php endif; ?>

</div>
<!-- vigling-lk-public-tail -->
	<div class="modal fade" id="zapis" role="dialog" aria-labelledby="zapisModalLabel" aria-hidden="true">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Close">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="modal-body">
				<form id="order-form" method="POST" action="/">
					<div class="screen screen1">
						<div class="calc__body">
							<h2>Выберите дату и время</h2>
							<p class="zapis__step-meta" id="zapis__step-meta" hidden></p>
							<div id="zapis__reserved-notice" class="zapis-reserved-notice" role="status" hidden>
								<span class="zapis-reserved-notice__text"></span>
								<button type="button" class="zapis-reserved-notice__close" aria-label="Закрыть">&times;</button>
							</div>
							<div class="error-msg" role="alert" aria-live="polite" hidden></div>
							<div class="calendar__master calendar__master--manual preload" data-calendar-lazy="1"></div>
						</div>
						<div class="calc__btn">
							<button type="button" class="btn-next">Далее</button>
							<button type="button" class="close__btn" data-dismiss="modal">Отмена</button>
						</div>
					</div>

					<div class="screen screen-course-multi" style="display: none;">
						<div class="calc__body">
							<div class="zapis__course-multi-header">
								<h2 class="zapis__course-multi-title"></h2>
								<p class="zapis__course-multi-price"></p>
							</div>
							<div class="zapis__course-lessons" id="zapis__course-lessons"></div>
							<textarea name="note" class="zapis__data-textarea zapis__course-multi-note" placeholder="Комментарий (необязательно)"></textarea>
							<div class="error-msg" role="alert" aria-live="polite" hidden></div>
						</div>
						<div class="calc__btn">
							<button type="button" class="btn-next"><?php echo (int) $currentUser->id > 0 ? 'Записаться' : 'Продолжить'; ?></button>
							<button type="button" class="close__btn" data-dismiss="modal">Отмена</button>
						</div>
					</div>

					<div class="screen screen2" style="display: none;">
						<div class="calc__body">
							<h2>Запись</h2>
							<div class="zapis__data">
								<span class="zapis__data-time">Дата: <b id="req_date"></b></span>
								<span class="zapis__data-time">Время: <b id="req_time"></b></span>
								<div class="zapis__data-price-wrap"></div>
								<b class="zapis__data-result"></b>
								<textarea name="note" class="zapis__data-textarea" placeholder="Комментарий (необязательно)"></textarea>
								<?php if ($bookingReminderChoices) : ?>
								<label class="zapis__remind" for="zapis__remind">
									<span class="zapis__remind-label">Напомнить</span>
									<select name="remind_minutes" id="zapis__remind" class="zapis__remind-select">
										<option value="">Время установленное в профиле</option>
										<?php foreach ($bookingReminderChoices as $remindMinutes => $remindLabel) : ?>
										<option value="<?php echo (int) $remindMinutes; ?>">За <?php echo $this->escape($remindLabel); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<?php endif; ?>
								<div class="error-msg" role="alert" aria-live="polite" hidden></div>
							</div>
							<div class="calc__btn">
								<button type="button" class="btn-next">Далее</button>
								<button class="close__btn" type="button" onclick="jQuery('.screen').hide();jQuery(this).closest('.screen').prev().show();">Назад</button>
							</div>
						</div>
					</div>

					<div class="screen screen3" style="display: none;">
						<div class="calc__body">
							<h2>Для записи необходимо авторизоваться</h2>
							<div class="form__finish">
								<?php if ((int) $currentUser->id > 0) : ?>
								<div class="form__finish-top control-group">
									<div class="form__finish-left controls">
										<input type="text" name="name" value="<?php echo $this->escape((string) ($currentUser->name ?? '')); ?>" placeholder="Ваше имя">
									</div>
									<div class="form__finish-right controls">
										<input type="text" name="telefon" value="" placeholder="Телефон (необязательно)">
									</div>
									<div class="clearFloat"></div>
								</div>
								<?php else : ?>
								<div class="auth-step-switch js-auth-switch-wrap">
									<ul>
										<li><button type="button" class="auth-step-tab js-auth-switch active" data-auth-tab="register">Регистрация</button></li>
										<li><button type="button" class="auth-step-tab js-auth-switch" data-auth-tab="login">Вход</button></li>
									</ul>
								</div>
								<div class="form__finish-top control-group js-auth-tab js-auth-register">
									<div class="form__finish-left controls row-full">
										<input type="text" name="qa_name" placeholder="Ваше имя" data-required="register" required>
									</div>
									<div class="clearFloat"></div>
									<div class="form__finish-right controls phone-prefix-wrap">
										<input type="tel" name="qa_phone" class="js-phone-mask" placeholder="Телефон" data-required="register" required autocomplete="tel">
									</div>
									<div class="form__finish-left controls email-control">
										<input type="email" name="qa_email" placeholder="Email *" data-required="register" required>
										<div class="email-note">* почта будет использоваться для восстановления аккаунта</div>
									</div>
									<div class="clearFloat"></div>
									<div class="form__finish-left controls">
										<div class="password-field-wrap">
											<input type="password" name="qa_password1" placeholder="Пароль" data-required="register" required>
											<button type="button" class="password-toggle" data-target-name="qa_password1">Показать</button>
										</div>
									</div>
									<div class="form__finish-right controls">
										<div class="password-field-wrap">
											<input type="password" name="qa_password2" placeholder="Пароль ещё раз" data-required="register" required>
											<button type="button" class="password-toggle" data-target-name="qa_password2">Показать</button>
										</div>
									</div>
									<div class="clearFloat"></div>
								</div>
								<div class="form__finish-top control-group js-auth-tab js-auth-login" style="display:none;">
									<div class="form__finish-left controls">
										<input type="text" name="qa_login_username" placeholder="Email" data-required="login" required>
									</div>
									<div class="form__finish-right controls">
										<div class="password-field-wrap">
											<input type="password" name="qa_login_password" placeholder="Пароль" data-required="login" required>
											<button type="button" class="password-toggle" data-target-name="qa_login_password">Показать</button>
										</div>
									</div>
									<div class="clearFloat"></div>
								</div>
								<div class="form__finish-top control-group js-booking-contact">
									<div class="form__finish-left controls">
										<input type="text" name="name" value="" placeholder="Имя для этой записи (необязательно)">
									</div>
									<div class="form__finish-right controls">
										<input type="text" name="telefon" value="" placeholder="Телефон для этой записи (необязательно)">
									</div>
									<div class="clearFloat"></div>
								</div>
								<?php endif; ?>
								<div class="error-msg" role="alert" aria-live="polite" hidden></div>
							</div>
							<div class="calc__btn">
								<button type="button" class="btn-next"><?php echo (int) $currentUser->id > 0 ? 'Записаться' : 'Продолжить'; ?></button>
								<button class="close__btn" type="button" onclick="jQuery('.screen').hide();jQuery(this).closest('.screen').prev().show();">Назад</button>
							</div>
						</div>
					</div>

					<div class="screen screen4" style="display: none;">
						<div class="calc__body">
							<label class="succes-round">Ваша запись создана и передана в обработку</label>
							<div class="calc__btn">
								<button type="button" class="btn-next" id="zapis__add-calendar">Добавить в календарь</button>
								<button type="button" id="zapis__enable-notify">Включить уведомления</button>
								<div class="btn-fin" data-dismiss="modal">Закрыть</div>
							</div>
						</div>
					</div>

					<input type="hidden" name="master_id" value="<?php echo (int) $this->data->id; ?>">
					<input type="hidden" name="service_id" value="" id="zapis__data-service-id">
					<input id="zapis__data-s-id" type="hidden" name="svc_id" value="0">
					<input id="zapis__data-t-id" type="hidden" name="tag_id" value="0">
					<input id="zapis__data-s-nm" type="hidden" name="service_name" value="">
					<input id="zapis__booking-kind" type="hidden" name="booking_kind" value="service">
					<input id="zapis__stock-service-id" type="hidden" name="stock_service_id" value="0">
					<input id="zapis__course-id" type="hidden" name="course_id" value="0">
					<input id="zapis__course-slot-id" type="hidden" name="course_slot_id" value="0">
					<input id="zapis__course-part" type="hidden" name="course_part" value="1">
					<input id="zapis__course-lessons-json" type="hidden" name="course_lessons" value="">
					<input id="zapis__search-id" type="hidden" name="search_id" value="0">
					<input id="zapis__search-slot-id" type="hidden" name="search_slot_id" value="0">
					<input id="zapis__fixed-time-utc" type="hidden" name="fixed_time_utc" value="">
					<input id="zapis__data-price" type="hidden" name="price" value="">
					<input id="time_sum" type="hidden" class="time_sum" name="time_sum" value="">
					<input id="zapis__duration-min" type="hidden" name="duration_min" value="60">
					<input id="zapis__booking-date" type="hidden" name="booking_date" value="">
					<input id="zapis__booking-time" type="hidden" name="booking_time" value="">
					<input id="zapis__booking-time-utc" type="hidden" name="booking_time_utc" value="">
					<input id="zapis__time-combined" type="hidden" name="time" value="">
					<input id="zapis__source" type="hidden" name="source" value="profile">
					<input type="hidden" name="<?php echo $this->escape($pushnotifyTokenName); ?>" value="<?php echo $this->escape($pushnotifyTokenValue); ?>">
				</form>
			</div>
		</div>
	</div>
</div>

<section class="review__master review__master--fullbleed">
	<div class="container">
		<?php if ($reviewsHtml !== '') : ?>
			<?php echo $reviewsHtml; ?>
		<?php else : ?>
			<h2>Отзывы</h2>
			<div id="review__master" class="review__master-head">
				<?php if ($profileReviews === []) : ?>
					<span class="easylast_noentry">Нет отзывов</span>
				<?php else : ?>
					<span><?php echo count($profileReviews); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ($profileReviews !== []) : ?>
			<div class="review__master-body">
				<?php foreach ($profileReviews as $review) : ?>
					<div class="review__master-body-item">
						<div class="review__item-data">
							<span><?php echo $this->escape(\Viglin\Component\Orders\Site\Helper\ReviewHelper::displayName($review)); ?></span>
							<i><?php echo $this->escape(!empty($review->created) ? date('d.m.Y', strtotime((string) $review->created)) : ''); ?></i>
						</div>
						<div class="review__item-rate">
							<?php echo number_format((int) $review->rating, 1, '.', ''); ?>
							<ul class="category_cinfo-ratings">
								<?php for ($r = 1; $r <= 5; $r++) : ?>
									<?php if ($r <= (int) $review->rating) : ?>
										<li><i class="fa fa-star" aria-hidden="true"></i></li>
									<?php endif; ?>
								<?php endfor; ?>
							</ul>
						</div>
						<?php if (trim((string) ($review->review_text ?? '')) !== '') : ?>
							<div class="review__text"><?php echo $this->escape((string) $review->review_text); ?></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<div class="clearFloat"></div>
			</div>
		<?php endif; ?>
	</div>
</section>

<section class="master__about">
	<div class="container">
		<div class="master__about-left">
			<h2>О мастере</h2>
			<p><span><?php echo $this->escape('Обо мне: "' . $aboutText . '"'); ?></span></p><br>
			<?php if ($phonePublic && $phone !== '') : ?>
			<div class="master__about-call">
				<?php if ($isGuestViewer) : ?>
				<a class="master__about-call-link" href="#" role="button" data-requires-login="1" data-quickauth-title="<?php echo $this->escape($guestCallQuickAuthTitle); ?>"><i class="vg-i vg-i--phone" aria-hidden="true"></i>Позвонить мастеру</a>
				<?php else : ?>
				<a class="master__about-call-link" href="tel:<?php echo $this->escape(preg_replace('/[^\d\+]/', '', $phone)); ?>" target="_blank" rel="noopener noreferrer"><i class="vg-i vg-i--phone" aria-hidden="true"></i>Позвонить мастеру</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
			<?php if ($socialLinks !== []) : ?>
			<div class="master__about-socials">
				<?php foreach ($socialLinks as $social) : ?>
					<a href="<?php echo $this->escape($social['url']); ?>" class="master__about-social-link" target="_blank" rel="noopener noreferrer" title="<?php echo $this->escape($social['label']); ?>">
						<img src="/templates/ryba/icons/social_icons/<?php echo $this->escape($social['icon']); ?>" alt="<?php echo $this->escape($social['label']); ?>">
					</a>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
			<?php if ($addr !== '') : ?>
			<div class="master__about-address">
				<img src="/templates/ryba/images/loclo.png" alt="">
				<?php echo $this->escape($addr); ?>
			</div>
			<?php endif; ?>
			<?php if ($addrExtraDisplay !== '') : ?>
			<div class="master__about-address-extra">
				<?php echo $this->escape($addrExtraDisplay); ?>
			</div>
			<?php endif; ?>
			<div class="master__about-time">
				<img src="/templates/ryba/images/timet.png" alt="">
				<div class="master__about-time__body">
					<ul class="category__content-info-list">
					<?php foreach ($workScheduleRows as $wr) : ?>
						<li>
							<span><?php echo $this->escape($wr[0]); ?></span>
							<span><?php echo $this->escape($wr[1]); ?></span>
						</li>
					<?php endforeach; ?>
					</ul>
					<?php if ($publicProfileShareUrl !== '') : ?>
					<div class="master__about-profile-link">
						<button
							type="button"
							class="btn btn-secondary master__about-profile-link__btn vg-copy-profile-link"
							data-copy-url="<?php echo htmlspecialchars($publicProfileShareUrl, ENT_QUOTES, 'UTF-8'); ?>"
						>Поделиться ссылкой на профиль</button>
						<span class="vg-sr-only vg-copy-profile-link__status" role="status" aria-live="polite"></span>
					</div>
					<?php endif; ?>
				</div>
				<div class="clearFloat"></div>
			</div>
		</div>
		<div class="master__about-right">
			<div id="map" class="vg-profile-map is-static-fallback" data-profile-map="1">
				<div class="vg-profile-map__canvas"></div>
				<div class="vg-profile-map__preview">
					<div class="vg-profile-map__overlay">
						<button type="button" class="vg-profile-map__btn">Показать на карте</button>
					</div>
				</div>
			</div>
		</div>
		<div class="clearFloat"></div>
	</div>
	<div class="container">
		<div class="container bot-tex"></div>
	</div>
</section>

<?php if ($isGuestViewer) : ?>
<script>
(function () {
	var selector = '.btn_add-master[data-booking-toggle="1"], .btn_add-master[data-requires-login="1"], [data-booking-toggle][data-target="#zapis"], a.master__about-call-link[data-requires-login="1"]';
	var defaultTitle = <?php echo json_encode($guestBookingQuickAuthTitle, JSON_UNESCAPED_UNICODE); ?>;
	function promptLogin(target) {
		var title = (target && target.getAttribute('data-quickauth-title')) || defaultTitle;
		if (window.QuickAuth && typeof window.QuickAuth.show === 'function') {
			window.QuickAuth.show('', { title: title });
			return;
		}
	}
	window.addEventListener('click', function (event) {
		var target = event.target && event.target.closest ? event.target.closest(selector) : null;
		if (!target) {
			return;
		}
		if (target.getAttribute('data-booking-disabled') === '1' || target.classList.contains('is-disabled')) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		event.stopImmediatePropagation();
		promptLogin(target);
	}, true);
})();
</script>
<?php endif; ?>
<script>
(function () {
	var bookmarkEl = document.getElementById('bookmarkme');
	var quickAuthTitle = 'Авторизуйтесь, чтобы добавить профиль в избранное';
	if (bookmarkEl) {
		bookmarkEl.addEventListener('click', function (e) {
			e.preventDefault();
			var masterId = parseInt(this.getAttribute('data-id') || '0', 10);
			if (!masterId) {
				return;
			}
			var isLoggedIn = <?php echo $currentUser->id > 0 ? 'true' : 'false'; ?>;
			if (!isLoggedIn) {
				if (window.QuickAuth && typeof window.QuickAuth.show === 'function') {
					window.QuickAuth.show('', { title: quickAuthTitle });
				}
				return;
			}
			var fd = new FormData();
			fd.append('<?php echo $this->escape($pushnotifyTokenName); ?>', '<?php echo $this->escape($pushnotifyTokenValue); ?>');
			fd.append('action', 'toggle_favorite');
			fd.append('master_id', String(masterId));
			fetch('<?php echo Route::_('index.php?option=com_ajax&group=ajax&plugin=quickauth&format=json', false); ?>', {
				method: 'POST',
				body: fd,
				credentials: 'same-origin'
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				var res = data && data.data ? data.data : data;
				if (res && res.success) {
					var active = !!res.active;
					bookmarkEl.classList.toggle('active', active);
					bookmarkEl.setAttribute('aria-pressed', active ? 'true' : 'false');
					var favLabel = active ? 'Убрать из избранного' : 'Добавить в избранное';
					bookmarkEl.setAttribute('aria-label', favLabel);
					bookmarkEl.setAttribute('title', favLabel);
				}
			})
			.catch(function () {});
		});
	}

		var bookingModal = document.getElementById('zapis');
	var bookingForm = document.getElementById('order-form');
	if (bookingModal && bookingForm) {
		(function applyBookingSource() {
			var allowed = { catalog: 1, map: 1, profile: 1, widget: 1, share: 1 };
			var src = 'profile';
			try {
				var params = new URLSearchParams(window.location.search);
				var fromUrl = String(params.get('source') || '').toLowerCase();
				if (!fromUrl) {
					fromUrl = String(sessionStorage.getItem('vigling_booking_source_<?php echo (int) $profileOwnerId; ?>') || '').toLowerCase();
				}
				if (allowed[fromUrl]) {
					src = fromUrl;
				}
			} catch (e) {}
			var sourceInput = document.getElementById('zapis__source');
			if (sourceInput) {
				sourceInput.value = src;
			}
		})();
		var isLoggedIn = <?php echo $currentUser->id > 0 ? 'true' : 'false'; ?>;
		function promptGuestBookingLogin() {
			var title = <?php echo json_encode($guestBookingQuickAuthTitle, JSON_UNESCAPED_UNICODE); ?>;
			if (window.QuickAuth && typeof window.QuickAuth.show === 'function') {
				window.QuickAuth.show('', { title: title });
				return;
			}
		}
		if (!isLoggedIn && bookingModal && window.jQuery && typeof jQuery.fn.modal === 'function') {
			jQuery(bookingModal).on('show.bs.modal', function (e) {
				e.preventDefault();
				promptGuestBookingLogin();
				return false;
			});
		}
		var hasWorkSchedule = <?php echo !empty($hasWorkSchedule) ? 'true' : 'false'; ?>;
		var quickAuthUrl = <?php echo json_encode(Route::_('index.php?option=com_ajax&plugin=Quickauth&format=json', false)); ?>;
		var bookingMasterName = <?php echo json_encode($displayName); ?>;
		var bookingAddress = <?php echo json_encode($addrExtraDisplay !== '' ? trim($addr . ', ' . $addrExtraDisplay, ', ') : $addr); ?>;
		var bookingCalendarDays = [];
		var bookingCalendarByDate = {};
		var bookingCalendarRequest = null;
		var bookingCalendarUrl = <?php echo json_encode(Route::_('index.php?option=com_ajax&group=ajax&plugin=lkbooking&format=json', false)); ?>;
		var bookingCalendarMasterId = <?php echo (int) $profileOwnerId; ?>;
		var activeBookingButton = null;
		var lastPickedSlot = null;
		var bookingReminderChoiceMap = <?php echo json_encode($bookingReminderChoices ?: [], JSON_UNESCAPED_UNICODE); ?>;
		var multiLessonBookingActive = false;
		var multiLessonBookingMode = '';
		var multiLessonParts = [];
		var multiLessonStepIndex = 0;
		var multiLessonSavedSlots = {};
		var authMode = 'register';
		var redirectAfterClose = false;
		var redirectAfterCloseUrl = '';

		function parseInteger(value, fallback) {
			var num = parseInt(String(value || '').replace(/[^\d]/g, ''), 10);
			return isNaN(num) ? fallback : num;
		}

		function parseSrvTime(raw) {
			var parts = String(raw || '').split('.');
			return {
				duration: parseInteger(parts[0], 60),
				pause: parseInteger(parts[1], 0)
			};
		}

		function parseTimeToMinutes(raw) {
			var match = String(raw || '').match(/^(\d{1,2}):(\d{2})$/);
			if (!match) {
				return null;
			}
			var h = parseInt(match[1], 10);
			var m = parseInt(match[2], 10);
			if (isNaN(h) || isNaN(m) || h < 0 || h > 23 || m < 0 || m > 59) {
				return null;
			}
			return h * 60 + m;
		}

		function parseSlotValue(raw, radioEl) {
			var parts = splitDateTime(raw);
			if (!parts) {
				return null;
			}
			var minutes = parseTimeToMinutes(parts.time);
			if (minutes === null) {
				return null;
			}
			var utcRaw = '';
			if (radioEl && typeof radioEl.getAttribute === 'function') {
				utcRaw = String(radioEl.getAttribute('data-time-utc') || '').trim();
			}
			var dt = utcRaw ? new Date(utcRaw) : new Date(parts.date + 'T' + parts.time + ':00');
			if (isNaN(dt.getTime())) {
				return null;
			}
			return { date: parts.date, time: parts.time, minutes: minutes, dateObj: dt, timeUtc: utcRaw };
		}

		function setCalendarNoSlots(itemEl, show) {
			var marker = itemEl.querySelector('.line-no.dynamic-line-no');
			if (show) {
				if (!marker) {
					marker = document.createElement('span');
					marker.className = 'line-no dynamic-line-no';
					itemEl.appendChild(marker);
				}
			} else if (marker && marker.parentNode) {
				marker.parentNode.removeChild(marker);
			}
		}

		function applyAvailableSlotsFilter() {
			var serviceMin = parseInteger((bookingForm.querySelector('#zapis__duration-min') || {}).value, 60);
			serviceMin = Math.max(15, Math.min(480, serviceMin));
			var timeSumMin = parseInteger((bookingForm.querySelector('#time_sum') || {}).value, serviceMin);
			var requiredMin = Math.max(serviceMin, Math.min(480, timeSumMin > 0 ? timeSumMin : serviceMin));
			var steps = Math.max(1, Math.ceil(requiredMin / 15));
			var nowTs = Date.now();
			var minFutureTs = nowTs + (60 * 1000);
			var bookingKind = String((bookingForm.querySelector('#zapis__booking-kind') || {}).value || 'service').trim() || 'service';
			var currentCourseId = parseInteger((bookingForm.querySelector('#zapis__course-id') || {}).value, 0);
			var currentCoursePart = Math.max(1, parseInteger((bookingForm.querySelector('#zapis__course-part') || {}).value, 1));

			function anytimeMetaOf(radio) {
				return {
					courseId: parseInteger(radio && radio.getAttribute ? radio.getAttribute('data-anytime-course-id') : 0, 0),
					part: Math.max(1, parseInteger(radio && radio.getAttribute ? radio.getAttribute('data-anytime-part') : 1, 1)),
					used: parseInteger(radio && radio.getAttribute ? radio.getAttribute('data-anytime-used') : 0, 0),
					max: Math.max(1, parseInteger(radio && radio.getAttribute ? radio.getAttribute('data-anytime-max') : 1, 1)),
					cover: String(radio && radio.getAttribute ? radio.getAttribute('data-anytime-cover') : '') === '1'
				};
			}

			function isJoinableAnytimeStart(meta) {
				return bookingKind === 'course'
					&& currentCourseId > 0
					&& meta.courseId === currentCourseId
					&& meta.part === currentCoursePart
					&& !meta.cover
					&& meta.used < meta.max;
			}

			bookingModal.querySelectorAll('.calendar__master-item').forEach(function (dayItem) {
				var radios = Array.prototype.slice.call(dayItem.querySelectorAll('input[name="time"]'));
				var btnsWrap = dayItem.querySelector('.btns-m');
				if (!radios.length || !btnsWrap) {
					return;
				}

				var slotInfos = [];
				var availableStartMins = new Set();
				var dayDate = '';

				radios.forEach(function (radio) {
					var parsed = parseSlotValue(radio.value || '', radio);
					if (!parsed) {
						return;
					}
					dayDate = parsed.date;
					slotInfos.push({ radio: radio, parsed: parsed });
					if (String(radio.getAttribute('data-reserved') || '').trim() || String(radio.getAttribute('data-owner-block') || '') === '1') {
						return;
					}
					var anytimeMeta = anytimeMetaOf(radio);
					if (anytimeMeta.courseId > 0) {
						return;
					}
					availableStartMins.add(parsed.minutes);
				});

				var dayMeta = dayDate ? bookingCalendarByDate[dayDate] : null;
				var rangeTo = dayMeta && dayMeta.range_to_min !== null ? parseInteger(dayMeta.range_to_min, null) : null;

				var visibleCount = 0;
				slotInfos.forEach(function (slotInfo) {
					var radio = slotInfo.radio;
					var label = dayItem.querySelector('label[for="' + radio.id + '"]');
					var startMin = slotInfo.parsed.minutes;
					var slotTs = slotInfo.parsed.dateObj.getTime();
					var reservedKind = String(radio.getAttribute('data-reserved') || '').trim();
					var visible = slotTs > minFutureTs;

					if (String(radio.getAttribute('data-owner-block') || '') === '1') {
						radio.disabled = true;
						if (radio.checked) {
							radio.checked = false;
						}
						if (label) {
							label.style.display = visible ? '' : 'none';
							label.classList.add('owner-block');
						}
						if (visible) {
							visibleCount++;
						}
						return;
					}

					if (reservedKind) {
						radio.disabled = true;
						if (radio.checked) {
							radio.checked = false;
						}
						if (label) {
							label.style.display = 'none';
						}
						return;
					}

					var anytimeMeta = anytimeMetaOf(radio);
					if (anytimeMeta.courseId > 0) {
						visible = visible && isJoinableAnytimeStart(anytimeMeta);
						radio.disabled = !visible;
						if (!visible && radio.checked) {
							radio.checked = false;
						}
						if (label) {
							label.style.display = visible ? '' : 'none';
						}
						if (visible) {
							visibleCount++;
						}
						return;
					}

					if (visible && rangeTo !== null && (startMin + requiredMin) > rangeTo) {
						visible = false;
					}
					if (visible) {
						for (var i = 0; i < steps; i++) {
							if (!availableStartMins.has(startMin + (i * 15))) {
								visible = false;
								break;
							}
						}
					}

					radio.disabled = !visible;
					if (!visible && radio.checked) {
						radio.checked = false;
					}
					if (label) {
						label.style.display = visible ? '' : 'none';
					}
					if (visible) {
						visibleCount++;
					}
				});

				setCalendarNoSlots(dayItem, visibleCount === 0);
			});
		}

		function splitDateTime(value) {
			var chunks = String(value || '').trim().split(/\s+/);
			if (chunks.length < 2) {
				return null;
			}
			return {
				date: chunks[0],
				time: chunks[1]
			};
		}

		function formatDate(dateIso) {
			var parts = String(dateIso || '').split('-');
			if (parts.length !== 3) {
				return dateIso;
			}
			return [parts[2], parts[1], parts[0]].join('.');
		}

		function hideErrors() {
			bookingForm.querySelectorAll('.error-msg').forEach(function (el) {
				el.hidden = true;
				el.style.display = 'none';
				el.textContent = '';
			});
			bookingForm.querySelectorAll('.screen3 .field-error').forEach(function (el) {
				el.classList.remove('field-error');
			});
		}

		function hideReservedNotice() {
			var notice = document.getElementById('zapis__reserved-notice');
			if (!notice) {
				return;
			}
			notice.classList.remove('is-visible');
			notice.hidden = true;
			var textEl = notice.querySelector('.zapis-reserved-notice__text');
			if (textEl) {
				textEl.textContent = '';
			}
		}

		function showReservedNotice(kind) {
			var notice = document.getElementById('zapis__reserved-notice');
			if (!notice) {
				return;
			}
			var textEl = notice.querySelector('.zapis-reserved-notice__text');
			var message = String(kind || '') === 'search'
				? 'Это время уже занято поиском моделей'
				: 'Это время уже занято курсом';
			if (textEl) {
				textEl.textContent = message;
			}
			notice.hidden = false;
			notice.classList.add('is-visible');
		}

		function reservedKindOf(el) {
			if (!el || typeof el.getAttribute !== 'function') {
				return '';
			}
			return String(el.getAttribute('data-reserved') || '').trim();
		}

		function isReservedSlotError(err) {
			return String((err && err.message) || '') === 'reserved-slot';
		}

		function setError(screen, text) {
			var errorEl = screen.querySelector('.error-msg');
			if (!errorEl) {
				return;
			}
			errorEl.textContent = text;
			errorEl.hidden = false;
			errorEl.style.display = 'block';
		}

		function markFieldError(selector) {
			var el = bookingForm.querySelector(selector);
			if (el) {
				el.classList.add('field-error');
			}
		}

		function normalizeQuickAuthError(rawMessage, mode) {
			var msg = String(rawMessage || '').trim();
			var low = msg.toLowerCase();
			if (mode === 'register') {
				if (low.indexOf('логин') !== -1 || low.indexOf('username') !== -1 || low.indexOf('user name') !== -1) {
					return 'Эта почта уже занята. Укажите другую почту или войдите.';
				}
			}
			return msg || 'Ошибка авторизации';
		}

		function highlightQuickAuthErrorFields(rawMessage, mode) {
			var low = String(rawMessage || '').toLowerCase();
			if (mode === 'login') {
				markFieldError('input[name="qa_login_username"]');
				markFieldError('input[name="qa_login_password"]');
				return;
			}
			if (low.indexOf('логин') !== -1 || low.indexOf('username') !== -1 || low.indexOf('email') !== -1 || low.indexOf('почт') !== -1) {
				markFieldError('input[name="qa_email"]');
			}
			if (low.indexOf('парол') !== -1) {
				markFieldError('input[name="qa_password1"]');
				markFieldError('input[name="qa_password2"]');
			}
			if (low.indexOf('телефон') !== -1 || low.indexOf('phone') !== -1) {
				markFieldError('input[name="qa_phone"]');
			}
			if (low.indexOf('имя') !== -1 || low.indexOf('name') !== -1) {
				markFieldError('input[name="qa_name"]');
			}
		}

		function showScreen(screenClass) {
			bookingModal.querySelectorAll('.screen').forEach(function (scr) {
				scr.style.display = 'none';
			});
			var target = bookingModal.querySelector('.' + screenClass);
			if (target) {
				target.style.display = 'block';
			}
		}

		function syncNotifyButtonVisibility() {
			var enableNotifyBtn = document.getElementById('zapis__enable-notify');
			if (!enableNotifyBtn) {
				return;
			}
			enableNotifyBtn.style.display = '';
			if (!window.ViglingPushPrompt || typeof window.ViglingPushPrompt.getPreferences !== 'function') {
				return;
			}
			window.ViglingPushPrompt.getPreferences().then(function (prefs) {
				if (!prefs || !prefs.success) {
					enableNotifyBtn.style.display = '';
					return;
				}
				var enabled = prefs.subscribed === true && prefs.notifications_enabled !== false;
				enableNotifyBtn.style.display = enabled ? 'none' : '';
			}).catch(function () {
				enableNotifyBtn.style.display = '';
			});
		}

		function setButtonLoading(button, loading, loadingText) {
			if (!button) {
				return;
			}
			if (!button.dataset.originalHtml) {
				button.dataset.originalHtml = button.innerHTML;
			}
			if (loading) {
				button.classList.add('is-loading');
				button.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span><span class="btn-label">' + (loadingText || 'Подождите...') + '</span>';
				button.setAttribute('disabled', 'disabled');
			} else {
				button.classList.remove('is-loading');
				button.innerHTML = button.dataset.originalHtml || button.innerHTML;
				button.removeAttribute('disabled');
			}
		}
		function updateButtonLoadingText(button, loadingText) {
			if (!button || !button.classList.contains('is-loading')) {
				return;
			}
			var label = button.querySelector('.btn-label');
			if (label) {
				label.textContent = loadingText || 'Подождите...';
			}
		}

		function decrementActiveStockCounter(button) {
			if (!button || String(button.getAttribute('data-booking-kind') || '') !== 'stock') {
				return;
			}
			var item = button.closest('.stockList__item');
			var counter = item ? item.querySelector('.stock__coll6') : null;
			if (!counter) {
				return;
			}
			var current = parseInteger(counter.textContent, 0);
			var next = Math.max(0, current - 1);
			counter.textContent = 'осталось предложений: ' + next;
			if (next <= 0) {
				var list = item.closest('.stockList');
				var wrap = list ? list.closest('.accordionItemContent2') : null;
				var heading = wrap ? wrap.previousElementSibling : null;
				var category = wrap ? wrap.closest('.stockCategory') : null;
				item.remove();
				if (list && !list.querySelector('.stockList__item')) {
					if (wrap) {
						wrap.remove();
					}
					if (heading && heading.tagName === 'H2') {
						heading.remove();
					}
					if (category) {
						category.remove();
					}
				}
				var section = button.closest('section.master__services');
				if (section && !section.querySelector('.stockList__item')) {
					section.remove();
				}
				return;
			}
		}

		function updateSummaryFromButton(button) {
			if (!button) {
				return;
			}
			var item = button.closest('.priceList__item, .stockList__item');
			if (!item) {
				return;
			}
			var isStockItem = item.classList.contains('stockList__item');
			var titleSelector = isStockItem ? '.stock__coll1' : '.price__coll1';
			var priceSelector = isStockItem ? '.stock__coll4' : '.price__coll2';
			var title = ((item.querySelector(titleSelector) || {}).textContent || '').trim();
			var priceText = ((item.querySelector(priceSelector) || {}).textContent || '').trim();
			var price = parseInteger(priceText, 0);
			var oldPriceText = isStockItem ? ((item.querySelector('.stock__coll3') || {}).textContent || '').trim() : '';
			var oldPrice = isStockItem ? parseInteger(oldPriceText, 0) : 0;
			var bookingKind = String(button.getAttribute('data-booking-kind') || 'service').trim() || 'service';
			var courseId = String(button.getAttribute('data-course-id') || '0').trim();
			var courseSlotId = String(button.getAttribute('data-course-slot-id') || '0').trim();
			var coursePart = String(Math.max(1, parseInteger(button.getAttribute('data-course-part'), 1)));
			var searchId = String(button.getAttribute('data-search-id') || '0').trim();
			var searchSlotId = String(button.getAttribute('data-search-slot-id') || '0').trim();
			var fixedTimeUtc = String(button.getAttribute('data-fixed-time-utc') || '').trim();
			var srvTime = parseSrvTime(button.getAttribute('data-srv-time'));
			var timeSum = srvTime.duration + srvTime.pause;
			var serviceName = String(button.getAttribute('data-service-name') || title).trim();

			var wrap = bookingForm.querySelector('.zapis__data-price-wrap');
			var totalEl = bookingForm.querySelector('.zapis__data-result');
			if (wrap) {
				if (isStockItem && oldPrice > 0) {
					wrap.innerHTML = '<p class="zapis__data-price"><span>' + title + '</span><span class="zapis__data-dur">Длительность: ' + srvTime.duration + ' мин.</span><b><span style="text-decoration: line-through; opacity: .65; margin-right: 8px;">' + oldPrice + '</span>~ ' + price + ' <i class="valuta_price">руб.</i></b></p>';
				} else {
					wrap.innerHTML = '<p class="zapis__data-price"><span>' + title + '</span><span class="zapis__data-dur">Длительность: ' + srvTime.duration + ' мин.</span><b>~ ' + price + ' <i class="valuta_price">руб.</i></b></p>';
				}
			}
			if (totalEl) {
				totalEl.innerHTML = 'Итого:  ' + price + ' <i class="valuta_price">руб.</i>';
			}

			bookingForm.querySelector('#zapis__data-s-id').value = item.getAttribute('data-svc-id') || '0';
			bookingForm.querySelector('#zapis__data-service-id').value = item.getAttribute('data-svc-id') || '';
			bookingForm.querySelector('#zapis__data-t-id').value = item.getAttribute('data-tag-id') || '0';
			bookingForm.querySelector('#zapis__data-s-nm').value = serviceName;
			bookingForm.querySelector('#zapis__booking-kind').value = bookingKind;
			bookingForm.querySelector('#zapis__stock-service-id').value = button.getAttribute('data-stock-service-id') || item.getAttribute('data-stock-service-id') || '0';
			bookingForm.querySelector('#zapis__course-id').value = courseId || '0';
			bookingForm.querySelector('#zapis__course-slot-id').value = courseSlotId || '0';
			var coursePartInput = bookingForm.querySelector('#zapis__course-part');
			if (coursePartInput) {
				coursePartInput.value = bookingKind === 'course' ? coursePart : '1';
			}
			bookingForm.querySelector('#zapis__search-id').value = searchId || '0';
			bookingForm.querySelector('#zapis__search-slot-id').value = searchSlotId || '0';
			bookingForm.querySelector('#zapis__fixed-time-utc').value = fixedTimeUtc;
			bookingForm.querySelector('#zapis__data-price').value = String(price);
			bookingForm.querySelector('#time_sum').value = String(timeSum);
			bookingForm.querySelector('#zapis__duration-min').value = String(Math.max(15, srvTime.duration));
			var remindSelect = bookingForm.querySelector('#zapis__remind');
			if (remindSelect) {
				remindSelect.value = '';
			}
			applyAvailableSlotsFilter();
		}

		function getFixedCourseUtcValue() {
			return String((bookingForm.querySelector('#zapis__fixed-time-utc') || {}).value || '').trim();
		}

		function isFixedCourseBooking() {
			var bookingKind = String((bookingForm.querySelector('#zapis__booking-kind') || {}).value || '').trim();
			var courseSlotId = parseInteger((bookingForm.querySelector('#zapis__course-slot-id') || {}).value, 0);
			var searchSlotId = parseInteger((bookingForm.querySelector('#zapis__search-slot-id') || {}).value, 0);
			return ((bookingKind === 'course' && courseSlotId > 0) || (bookingKind === 'search' && searchSlotId > 0)) && getFixedCourseUtcValue() !== '';
		}

		function applyFixedCourseSelection() {
			var fixedUtc = getFixedCourseUtcValue();
			if (!fixedUtc) {
				return false;
			}
			var normalized = fixedUtc.indexOf('T') === -1 ? fixedUtc.replace(' ', 'T') + 'Z' : fixedUtc;
			var fixedDate = new Date(normalized);
			if (isNaN(fixedDate.getTime())) {
				return false;
			}
			var dateLocal = fixedDate.getFullYear() + '-' + String(fixedDate.getMonth() + 1).padStart(2, '0') + '-' + String(fixedDate.getDate()).padStart(2, '0');
			var timeLocal = String(fixedDate.getHours()).padStart(2, '0') + ':' + String(fixedDate.getMinutes()).padStart(2, '0');
			bookingForm.querySelector('#req_date').textContent = formatDate(dateLocal);
			bookingForm.querySelector('#req_time').textContent = timeLocal;
			bookingForm.querySelector('#zapis__booking-date').value = dateLocal;
			bookingForm.querySelector('#zapis__booking-time').value = timeLocal;
			bookingForm.querySelector('#zapis__time-combined').value = dateLocal + ' ' + timeLocal;
			bookingForm.querySelector('#zapis__booking-time-utc').value = fixedUtc;
			return true;
		}

		function submitBooking(formTokenValue) {
			hideErrors();
			var multiPayload = null;
			if (multiLessonBookingActive) {
				try {
					multiPayload = collectMultiLessonBookingPayload();
				} catch (err) {
					var errMsg = String((err && err.message) || '');
					if (errMsg === 'lesson-empty') {
						setError(bookingForm.querySelector('.screen-course-multi'), 'Нет занятий для записи');
					} else if (errMsg.indexOf('lesson-time-required:') === 0) {
						setError(bookingForm.querySelector('.screen-course-multi'), 'Выберите дату и время для занятия ' + errMsg.split(':')[1]);
					} else if (errMsg.indexOf('lesson-time-invalid:') === 0) {
						setError(bookingForm.querySelector('.screen-course-multi'), 'Неверное время занятия ' + errMsg.split(':')[1]);
					} else {
						setError(bookingForm.querySelector('.screen-course-multi'), 'Проверьте время занятий');
					}
					showScreen('screen-course-multi');
					return Promise.reject(err);
				}
				var lessonsJsonInput = bookingForm.querySelector('#zapis__course-lessons-json');
				if (lessonsJsonInput) {
					lessonsJsonInput.value = JSON.stringify(multiPayload.lessons);
				}
				if (multiPayload.firstUtc) {
					bookingForm.querySelector('#zapis__booking-time-utc').value = multiPayload.firstUtc;
				}
			}
			var chosenTime = multiLessonBookingActive ? null : bookingForm.querySelector('input[name="time"]:checked');
			var split = null;
			if (chosenTime && reservedKindOf(chosenTime)) {
				var reservedKind = reservedKindOf(chosenTime);
				chosenTime.checked = false;
				showScreen('screen1');
				showReservedNotice(reservedKind);
				return Promise.reject(new Error('reserved-slot'));
			}
			if (!chosenTime) {
				if (multiLessonBookingActive) {
					if (!multiPayload || !multiPayload.firstUtc) {
						setError(bookingForm.querySelector('.screen-course-multi'), 'Укажите время занятий');
						showScreen('screen-course-multi');
						return Promise.reject(new Error('time-required'));
					}
				} else if (!(isFixedCourseBooking() && applyFixedCourseSelection())) {
					setError(bookingForm.querySelector('.screen1'), 'Выберите дату и время');
					showScreen('screen1');
					return Promise.reject(new Error('time-required'));
				}
			} else {
				split = splitDateTime(chosenTime.value);
				if (!split) {
					setError(bookingForm.querySelector('.screen1'), 'Неверный формат времени');
					showScreen('screen1');
					return Promise.reject(new Error('time-invalid'));
				}

				bookingForm.querySelector('#zapis__booking-date').value = split.date;
				bookingForm.querySelector('#zapis__booking-time').value = split.time;
				bookingForm.querySelector('#zapis__time-combined').value = split.date + ' ' + split.time;
				bookingForm.querySelector('#req_date').textContent = formatDate(split.date);
				bookingForm.querySelector('#req_time').textContent = split.time;
			}

				var fd = new FormData(bookingForm);
				applyRequestToken(fd, formTokenValue || '');
				if (multiLessonBookingActive) {
					fd.delete('note');
					var multiNoteField = bookingForm.querySelector('.screen-course-multi textarea[name="note"]');
					if (multiNoteField) {
						fd.set('note', multiNoteField.value);
					}
				}
				var chosenUtc = chosenTime ? String(chosenTime.getAttribute('data-time-utc') || '').trim() : '';
				if (multiPayload && multiPayload.lessons) {
					fd.set('course_lessons', JSON.stringify(multiPayload.lessons));
					if (multiPayload.firstUtc) {
						fd.set('time_utc', multiPayload.firstUtc);
					}
				} else if (chosenUtc) {
					fd.set('time_utc', chosenUtc);
					bookingForm.querySelector('#zapis__booking-time-utc').value = chosenUtc;
				} else if (isFixedCourseBooking()) {
					var fixedUtc = getFixedCourseUtcValue();
					if (fixedUtc) {
						fd.set('time_utc', fixedUtc);
						bookingForm.querySelector('#zapis__booking-time-utc').value = fixedUtc;
					}
				} else if (!isFixedCourseBooking()) {
					var dt = new Date(split.date + 'T' + split.time);
					if (!isNaN(dt.getTime())) {
						var fallbackUtc = dt.toISOString();
						fd.set('time_utc', fallbackUtc);
						bookingForm.querySelector('#zapis__booking-time-utc').value = fallbackUtc;
					}
				}
			try {
				fd.set('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone);
			} catch (err) {}

			return fetch('<?php echo Route::_('index.php?option=com_ajax&group=ajax&plugin=lkbooking&format=json', false); ?>', {
				method: 'POST',
				body: fd,
				credentials: 'same-origin'
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				var res = (data && data.data && typeof data.data.success !== 'undefined') ? data.data : data;
				if (!res || !res.success) {
					throw new Error((res && res.message) ? res.message : 'Ошибка записи');
				}
				if (activeBookingButton) {
					activeBookingButton.classList.remove('plus');
					activeBookingButton.classList.add('btn__am-yellow', 'fa', 'fa-check');
					decrementActiveStockCounter(activeBookingButton);
				}
				syncNotifyButtonVisibility();
				showScreen('screen4');
			});
		}

		function getCsrfTokenName() {
			var tokenName = '';
			try {
				if (window.Joomla && typeof window.Joomla.getOptions === 'function') {
					tokenName = String(window.Joomla.getOptions('csrf.token') || '');
				}
			} catch (e) {}
			if (!tokenName) {
				tokenName = '<?php echo $this->escape($pushnotifyTokenName); ?>';
			}
			return tokenName;
		}

		function applyRequestToken(fd, forcedTokenName) {
			var defaultToken = '<?php echo $this->escape($pushnotifyTokenName); ?>';
			fd.delete(defaultToken);
			var tokenName = String(forcedTokenName || '').trim() || getCsrfTokenName();
			fd.append(tokenName, '1');
		}

		function appendBookingSuccessFlag(url) {
			var src = String(url || '').trim();
			if (!src) {
				return '<?php echo Route::_('index.php?option=com_users&view=profile&booking_success=1', false); ?>';
			}
			try {
				var abs = new URL(src, window.location.origin);
				abs.searchParams.set('booking_success', '1');
				if (src.indexOf('http://') === 0 || src.indexOf('https://') === 0) {
					return abs.toString();
				}
				return abs.pathname + abs.search + abs.hash;
			} catch (e) {
				return src + (src.indexOf('?') === -1 ? '?' : '&') + 'booking_success=1';
			}
		}

		function redirectWithRetry(url) {
			var target = appendBookingSuccessFlag(url);
			try {
				window.location.assign(target);
			} catch (e) {
				window.location.href = target;
			}
			setTimeout(function () {
				try {
					window.location.replace(target);
				} catch (e) {}
			}, 350);
			setTimeout(function () {
				if (window.location.href !== target) {
					window.location.href = target;
				}
			}, 1200);
		}

		function formatIcsDateFromUtc(utcIso) {
			var dt = new Date(String(utcIso || '').trim());
			if (isNaN(dt.getTime())) {
				return '';
			}
			var y = dt.getUTCFullYear();
			var m = String(dt.getUTCMonth() + 1).padStart(2, '0');
			var d = String(dt.getUTCDate()).padStart(2, '0');
			var h = String(dt.getUTCHours()).padStart(2, '0');
			var i = String(dt.getUTCMinutes()).padStart(2, '0');
			var s = String(dt.getUTCSeconds()).padStart(2, '0');
			return '' + y + m + d + 'T' + h + i + s + 'Z';
		}

		function escapeIcsText(raw) {
			return String(raw || '')
				.replace(/\\/g, '\\\\')
				.replace(/\r?\n/g, '\\n')
				.replace(/,/g, '\\,')
				.replace(/;/g, '\\;');
		}

		function getBookingCalendarPayload() {
			var startUtc = String((bookingForm.querySelector('#zapis__booking-time-utc') || {}).value || '').trim();
			if (!startUtc) {
				return null;
			}
			var durationMin = parseInteger((bookingForm.querySelector('#zapis__duration-min') || {}).value, 60);
			durationMin = Math.max(15, Math.min(480, durationMin));
			var startDate = new Date(startUtc);
			if (isNaN(startDate.getTime())) {
				return null;
			}
			var endDate = new Date(startDate.getTime() + (durationMin * 60 * 1000));
			var serviceName = String((bookingForm.querySelector('#zapis__data-s-nm') || {}).value || 'Запись').trim();
			var title = serviceName ? ('Запись: ' + serviceName) : 'Запись';
			var description = ('Мастер: ' + String(bookingMasterName || ''));
			return {
				startDate: startDate,
				endDate: endDate,
				title: title,
				description: description,
				location: String(bookingAddress || '')
			};
		}

		function buildGoogleCalendarUrl(payload) {
			var start = formatIcsDateFromUtc(payload.startDate.toISOString());
			var end = formatIcsDateFromUtc(payload.endDate.toISOString());
			var params = new URLSearchParams();
			params.set('action', 'TEMPLATE');
			params.set('text', payload.title);
			params.set('dates', start + '/' + end);
			params.set('details', payload.description);
			if (payload.location) {
				params.set('location', payload.location);
			}
			return 'https://calendar.google.com/calendar/render?' + params.toString();
		}

		function buildIcsText(payload) {
			var lines = [
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Vigling//Booking//RU',
				'CALSCALE:GREGORIAN',
				'METHOD:PUBLISH',
				'BEGIN:VEVENT',
				'UID:' + Date.now() + '-' + Math.random().toString(36).slice(2) + '@vigling',
				'DTSTAMP:' + formatIcsDateFromUtc(new Date().toISOString()),
				'DTSTART:' + formatIcsDateFromUtc(payload.startDate.toISOString()),
				'DTEND:' + formatIcsDateFromUtc(payload.endDate.toISOString()),
				'SUMMARY:' + escapeIcsText(payload.title),
				'DESCRIPTION:' + escapeIcsText(payload.description),
				'LOCATION:' + escapeIcsText(payload.location),
				'END:VEVENT',
				'END:VCALENDAR'
			];
			return lines.join('\r\n');
		}

		function downloadBookingIcs(payload) {
			if (!payload) {
				payload = getBookingCalendarPayload();
			}
			if (!payload) {
				return;
			}
			var icsText = buildIcsText(payload);
			var blob = new Blob([icsText], { type: 'text/calendar;charset=utf-8' });
			var a = document.createElement('a');
			a.href = URL.createObjectURL(blob);
			a.download = 'vigling-booking.ics';
			document.body.appendChild(a);
			a.click();
			setTimeout(function () {
				URL.revokeObjectURL(a.href);
				a.remove();
			}, 1000);
		}

		function tryOpenCalendarApp() {
			var payload = getBookingCalendarPayload();
			if (!payload) {
				return;
			}
			var googleUrl = buildGoogleCalendarUrl(payload);
			var ua = navigator.userAgent || '';
			var isIOS = /iP(hone|od|ad)/i.test(ua);
			var isAndroid = /Android/i.test(ua);
			var isMobile = isIOS || isAndroid;
			var fallbackDownload = function () {
				setTimeout(function () {
					if (!document.hidden) {
						downloadBookingIcs(payload);
					}
				}, 1200);
			};

			if (!isMobile) {
				window.open(googleUrl, '_blank', 'noopener');
				downloadBookingIcs(payload);
				return;
			}

			if (isIOS && navigator.share && window.File) {
				try {
					var file = new File([buildIcsText(payload)], 'vigling-booking.ics', { type: 'text/calendar' });
					navigator.share({
						title: payload.title,
						text: payload.description,
						files: [file]
					}).catch(function () {
						window.location.href = googleUrl;
						fallbackDownload();
					});
					return;
				} catch (e) {
				}
			}

			if (isAndroid) {
				var intentUrl = 'intent://calendar.google.com/calendar/render?' + googleUrl.split('?')[1] + '#Intent;scheme=https;package=com.google.android.calendar;end';
				window.location.href = intentUrl;
				setTimeout(function () {
					if (!document.hidden) {
						window.location.href = googleUrl;
						fallbackDownload();
					}
				}, 700);
				return;
			}

			window.location.href = googleUrl;
			fallbackDownload();
		}

		function setAuthMode(mode) {
			authMode = mode === 'login' ? 'login' : 'register';
			bookingForm.querySelectorAll('.js-auth-switch').forEach(function (btn) {
				btn.classList.toggle('active', btn.getAttribute('data-auth-tab') === authMode);
			});
			bookingForm.querySelectorAll('.js-auth-tab').forEach(function (tab) {
				if (tab.classList.contains('js-auth-' + authMode)) {
					tab.style.display = '';
				} else {
					tab.style.display = 'none';
				}
			});
		}

		function resetPasswordToggles() {
			bookingForm.querySelectorAll('.password-toggle').forEach(function (toggle) {
				var targetName = toggle.getAttribute('data-target-name');
				var target = targetName ? bookingForm.querySelector('input[name="' + targetName + '"]') : null;
				if (target) {
					target.setAttribute('type', 'password');
				}
				toggle.textContent = 'Показать';
			});
		}

		bookingForm.querySelectorAll('.password-toggle').forEach(function (toggle) {
			toggle.addEventListener('click', function () {
				var targetName = this.getAttribute('data-target-name');
				var target = targetName ? bookingForm.querySelector('input[name="' + targetName + '"]') : null;
				if (!target) {
					return;
				}
				var isPassword = target.getAttribute('type') === 'password';
				target.setAttribute('type', isPassword ? 'text' : 'password');
				this.textContent = isPassword ? 'Скрыть' : 'Показать';
			});
		});

		function validateGuestAuth(screen3) {
			if (authMode === 'login') {
				var login = bookingForm.querySelector('input[name="qa_login_username"]');
				var pass = bookingForm.querySelector('input[name="qa_login_password"]');
				if (!login || !login.value.trim() || !pass || !pass.value.trim()) {
					markFieldError('input[name="qa_login_username"]');
					markFieldError('input[name="qa_login_password"]');
					setError(screen3, 'Введите email и пароль');
					return false;
				}
				return true;
			}

			var name = bookingForm.querySelector('input[name="qa_name"]');
			var phone = bookingForm.querySelector('input[name="qa_phone"]');
			var email = bookingForm.querySelector('input[name="qa_email"]');
			var pass1 = bookingForm.querySelector('input[name="qa_password1"]');
			var pass2 = bookingForm.querySelector('input[name="qa_password2"]');
			if (!name || !name.value.trim()) {
				markFieldError('input[name="qa_name"]');
				setError(screen3, 'Введите имя');
				return false;
			}
			if (!phone || !phone.value.trim()) {
				markFieldError('input[name="qa_phone"]');
				setError(screen3, 'Введите телефон');
				return false;
			}
			if (!email || !email.value.trim()) {
				markFieldError('input[name="qa_email"]');
				setError(screen3, 'Введите email');
				return false;
			}
			if (!pass1 || !pass1.value.trim() || !pass2 || !pass2.value.trim()) {
				markFieldError('input[name="qa_password1"]');
				markFieldError('input[name="qa_password2"]');
				setError(screen3, 'Введите пароль и подтверждение');
				return false;
			}
			if (pass1.value !== pass2.value) {
				markFieldError('input[name="qa_password1"]');
				markFieldError('input[name="qa_password2"]');
				setError(screen3, 'Пароли не совпадают');
				return false;
			}
			return true;
		}

		function authAndSubmit(screen3, actionBtn) {
			if (!validateGuestAuth(screen3)) {
				return Promise.resolve(false);
			}
			setButtonLoading(actionBtn, true, authMode === 'login' ? 'Входим...' : 'Регистрируем...');

			var fd = new FormData();
			applyRequestToken(fd);
			if (authMode === 'login') {
				fd.append('action', 'login');
				fd.append('username', (bookingForm.querySelector('input[name="qa_login_username"]') || {}).value || '');
				fd.append('password', (bookingForm.querySelector('input[name="qa_login_password"]') || {}).value || '');
			} else {
				var email = ((bookingForm.querySelector('input[name="qa_email"]') || {}).value || '').trim();
				fd.append('action', 'register');
				fd.append('jform[name]', ((bookingForm.querySelector('input[name="qa_name"]') || {}).value || '').trim());
				fd.append('jform[profile][phone]', ((bookingForm.querySelector('input[name="qa_phone"]') || {}).value || '').trim());
				fd.append('jform[email1]', email);
				fd.append('jform[username]', email);
				fd.append('jform[password1]', ((bookingForm.querySelector('input[name="qa_password1"]') || {}).value || '').trim());
				fd.append('jform[password2]', ((bookingForm.querySelector('input[name="qa_password2"]') || {}).value || '').trim());
				fd.append('jform[registration_type]', 'client');
			}
			fd.append('format', 'json');
			var withRecaptcha = Promise.resolve();
			if (
				authMode === 'register'
				&& window.ViglingRecaptcha
				&& typeof window.ViglingRecaptcha.getToken === 'function'
				&& typeof window.ViglingRecaptcha.isEnabled === 'function'
				&& window.ViglingRecaptcha.isEnabled()
			) {
				withRecaptcha = window.ViglingRecaptcha.getToken('booking_quickauth_register').then(function (token) {
					if (!token) {
						throw new Error('empty token');
					}
					fd.append('recaptcha_token', token);
					fd.append('recaptcha_action', 'booking_quickauth_register');
				});
			}

			return withRecaptcha.then(function () {
				return fetch(quickAuthUrl, {
					method: 'POST',
					body: fd,
					credentials: 'same-origin'
				});
			})
			.then(function (r) { return r.json(); })
				.then(function (data) {
					var res = (data && data.data) ? data.data : data;
					if (!res || !res.success) {
						var serverMsg = (res && res.message) ? res.message : '';
						highlightQuickAuthErrorFields(serverMsg, authMode);
						setError(screen3, normalizeQuickAuthError(serverMsg, authMode));
						return false;
					}
					isLoggedIn = true;
					var lkRedirect = (res && res.redirect) ? String(res.redirect) : '<?php echo Route::_('index.php?option=com_users&view=profile', false); ?>';
					setButtonLoading(actionBtn, true, authMode === 'login' ? 'Вход выполнен. Записываем...' : 'Аккаунт создан. Записываем...');
					var slowBookingTimer = setTimeout(function () {
						updateButtonLoadingText(actionBtn, 'Завершаем запись...');
					}, 7000);
					return submitBooking((res && res.form_token) ? String(res.form_token) : '')
						.catch(function (err) {
							var msg = String((err && err.message) || '');
							if (/авториза|токен|token|session/i.test(msg)) {
								return new Promise(function (resolve) { setTimeout(resolve, 450); }).then(function () {
									return submitBooking('');
								});
							}
							throw err;
							})
							.then(function () {
								redirectAfterClose = true;
								redirectAfterCloseUrl = lkRedirect;
								return true;
							})
						.catch(function (err) {
							if (isReservedSlotError(err)) {
								return false;
							}
							setError(screen3, err.message || 'Ошибка записи');
							return false;
						})
						.finally(function () {
							clearTimeout(slowBookingTimer);
						});
				})
				.catch(function (err) {
					var msg = String((err && err.message) || '');
					if (/recaptcha|token|robot|empty token/i.test(msg)) {
						setError(screen3, 'Подтвердите, что вы не робот');
					} else {
						setError(screen3, 'Ошибка соединения');
					}
					return false;
				})
				.finally(function () {
					setButtonLoading(actionBtn, false);
				});
		}

		bookingForm.querySelectorAll('.js-auth-switch').forEach(function (btn) {
			btn.addEventListener('click', function () {
				setAuthMode(this.getAttribute('data-auth-tab') || 'register');
				hideErrors();
			});
		});

		var reservedNotice = document.getElementById('zapis__reserved-notice');
		if (reservedNotice) {
			var reservedClose = reservedNotice.querySelector('.zapis-reserved-notice__close');
			if (reservedClose) {
				reservedClose.addEventListener('click', function (e) {
					e.preventDefault();
					hideReservedNotice();
				});
			}
		}

		bookingForm.addEventListener('change', function (e) {
			var target = e.target;
			if (!target || target.type !== 'radio') {
				return;
			}
			var slotName = String(target.name || '');
			if (slotName === 'time' || slotName.indexOf('time_lesson_') === 0) {
				lastPickedSlot = target;
				if (slotName === 'time') {
					showScreen('screen1');
				}
			}
		});

		bookingModal.addEventListener('click', function (e) {
			var label = e.target && e.target.closest ? e.target.closest('label.btn-select') : null;
			if (!label || !bookingModal.contains(label)) {
				return;
			}
			var input = document.getElementById(label.getAttribute('for') || '');
			var kind = reservedKindOf(input);
			if (!kind) {
				hideReservedNotice();
				return;
			}
			e.preventDefault();
			if (input) {
				input.checked = false;
			}
			showReservedNotice(kind);
		});

		document.querySelectorAll('.btn_add-master[data-booking-toggle="1"]').forEach(function (button) {
			button.addEventListener('click', function (e) {
				if (this.disabled || this.getAttribute('data-booking-disabled') === '1') {
					return;
				}
				if (!isLoggedIn || this.getAttribute('data-requires-login') === '1') {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					promptGuestBookingLogin();
					return;
				}
				activeBookingButton = this;
				hideReservedNotice();
				updateSummaryFromButton(this);
				var preloadLessons = parseInteger(this.getAttribute('data-course-lessons'), 1);
				var preloadCourseMode = String(this.getAttribute('data-course-booking-mode') || 'free').trim() || 'free';
				var skipCalendarPreload = isFixedCourseBooking()
					|| (String(this.getAttribute('data-booking-kind') || '') === 'course' && preloadLessons > 1 && preloadCourseMode === 'fixed');
				if (!skipCalendarPreload) {
					ensureBookingCalendar().then(function () {
						setTimeout(function () { initZapisCalendar(0); }, 350);
					});
				}
			}, true);
		});

		var zapisCalendarSlick = {
			infinite: false,
			slidesToShow: 3,
			slidesToScroll: 1,
			dots: false,
			arrows: true,
			accessibility: false,
			responsive: [
				{
					breakpoint: 820,
					settings: { slidesToShow: 1, slidesToScroll: 1 }
				}
			]
		};

		function zapisCalendarHasWidth(cal) {
			var listW = 0;
			var wrapW = 0;
			try {
				listW = cal.find('.slick-list').width() || 0;
			} catch (e) {}
			wrapW = cal.width() || cal.parent().width() || 0;
			return Math.max(listW, wrapW) >= 40;
		}

		function escapeBookingText(value) {
			return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
				return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
			});
		}

		function renderBookingCalendar(days) {
			var cal = bookingModal.querySelector('.calendar__master');
			if (!cal) {
				return;
			}
			if (window.jQuery) {
				var $cal = jQuery(cal);
				if ($cal.hasClass('slick-initialized') && typeof $cal.slick === 'function') {
					try { $cal.slick('unslick'); } catch (e) {}
				}
			}
			bookingCalendarDays = Array.isArray(days) ? days : [];
			bookingCalendarByDate = {};
			var html = '';
			bookingCalendarDays.forEach(function (day) {
				if (!day || !day.date) {
					return;
				}
				bookingCalendarByDate[String(day.date)] = day;
				var slots = Array.isArray(day.slots) ? day.slots : [];
				html += '<div class="calendar__master-item">';
				var dayView = String(day.date_view == null ? '' : day.date_view);
				var dayParts = dayView.split('.');
				if (dayParts.length === 3 && parseInt(dayParts[2], 10) === new Date().getFullYear()) {
					dayView = dayParts[0] + '.' + dayParts[1];
				}
				html += '<span class="mas-date">' + escapeBookingText(dayView) + ' <b>' + escapeBookingText(day.dow) + '</b></span>';
				if (!slots.length) {
					html += '<span class="line-no"></span></div>';
					return;
				}
				html += '<p class="btns-m">';
				slots.forEach(function (slotTime) {
					var time = String(slotTime);
					var slotId = String(day.date + '-' + time).replace(/[^a-zA-Z0-9\-_]/g, '-');
					var utc = day.slot_utc && day.slot_utc[time] ? String(day.slot_utc[time]) : '';
					var reserved = day.slot_reserved && day.slot_reserved[time] ? String(day.slot_reserved[time]) : '';
					var ownerBlock = !!(day.slot_owner_block && String(day.slot_owner_block[time]) === '1');
					var anytime = day.slot_anytime && day.slot_anytime[time] ? day.slot_anytime[time] : null;
					var attrs = '';
					if (ownerBlock) {
						attrs += ' data-owner-block="1" disabled';
					}
					if (reserved) {
						attrs += ' data-reserved="' + escapeBookingText(reserved) + '"';
					}
					if (anytime && parseInteger(anytime.course_id, 0) > 0) {
						attrs += ' data-anytime-course-id="' + parseInteger(anytime.course_id, 0) + '"';
						attrs += ' data-anytime-part="' + Math.max(1, parseInteger(anytime.course_part, 1)) + '"';
						attrs += ' data-anytime-used="' + parseInteger(anytime.used, 0) + '"';
						attrs += ' data-anytime-max="' + Math.max(1, parseInteger(anytime.max, 1)) + '"';
						if (anytime.cover) {
							attrs += ' data-anytime-cover="1"';
						}
					}
					var labelClass = 'btn-select' + (ownerBlock ? ' owner-block' : (reserved ? ' reserved' : ''));
					html += '<input type="radio" id="' + escapeBookingText(slotId) + '" name="time" value="' + escapeBookingText(String(day.date) + ' ' + time) + '" data-time-utc="' + escapeBookingText(utc) + '"' + attrs + '>';
					html += '<label for="' + escapeBookingText(slotId) + '" class="' + labelClass + '">' + escapeBookingText(time) + '</label>';
				});
				html += '</p></div>';
			});
			cal.innerHTML = html;
		}

		function ensureBookingCalendar() {
			if (bookingCalendarRequest) {
				return bookingCalendarRequest;
			}
			var cal = bookingModal.querySelector('.calendar__master');
			if (cal) {
				cal.classList.add('preload');
			}
			var fd = new FormData();
			applyRequestToken(fd);
			fd.append('action', 'public_calendar');
			fd.append('master_id', String(bookingCalendarMasterId));
			bookingCalendarRequest = fetch(bookingCalendarUrl, {
				method: 'POST',
				body: fd,
				credentials: 'same-origin'
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				var res = (data && data.data && typeof data.data.success !== 'undefined') ? data.data : (data && data.data ? data.data : data);
				if (!res || !res.success) {
					throw new Error((res && res.message) ? res.message : 'Не удалось загрузить свободное время');
				}
				renderBookingCalendar(res.days || []);
				if (cal) {
					cal.classList.remove('preload');
				}
				bookingModal.querySelectorAll('.calendar__master--lesson.preload').forEach(function (lessonCal) {
					lessonCal.classList.remove('preload');
				});
				if (typeof res.has_schedule !== 'undefined') {
					hasWorkSchedule = !!res.has_schedule;
				}
			})
			.catch(function (err) {
				bookingCalendarRequest = null;
				if (cal) {
					cal.classList.remove('preload');
				}
				setError(bookingModal.querySelector('.screen1'), (err && err.message) ? err.message : 'Не удалось загрузить свободное время');
			});
			return bookingCalendarRequest;
		}

		function initZapisCalendar(attempt) {
			attempt = attempt || 0;
			var cal = jQuery(bookingModal).find('.calendar__master');
			if (!cal.length) {
				applyAvailableSlotsFilter();
				return;
			}
			if (!cal.children('.calendar__master-item').length) {
				if (bookingCalendarRequest && attempt < 80) {
					setTimeout(function () { initZapisCalendar(attempt + 1); }, 50);
				}
				return;
			}
			cal.removeClass('preload');
			var screen1 = bookingModal.querySelector('.screen1');
			if (screen1 && screen1.style.display === 'none') {
				return;
			}
			if (typeof cal.slick !== 'function') {
				applyAvailableSlotsFilter();
				return;
			}
			if (cal.hasClass('slick-initialized')) {
				if (zapisCalendarHasWidth(cal)) {
					try {
						cal.slick('setPosition');
						cal.slick('refresh');
					} catch (e) {}
					applyAvailableSlotsFilter();
					return;
				}
				try { cal.slick('unslick'); } catch (e2) {}
			}
			var hostW = cal.parent().width() || jQuery(bookingModal).find('.calc__body').width() || jQuery(bookingModal).find('.modal-dialog').width() || 0;
			if (hostW < 40) {
				if (attempt < 20) {
					setTimeout(function () { initZapisCalendar(attempt + 1); }, 50);
				} else {
					applyAvailableSlotsFilter();
				}
				return;
			}
			try {
				cal.slick(zapisCalendarSlick);
			} catch (e3) {}
			if (!zapisCalendarHasWidth(cal) && attempt < 20) {
				try { cal.slick('unslick'); } catch (e4) {}
				setTimeout(function () { initZapisCalendar(attempt + 1); }, 50);
				return;
			}
			applyAvailableSlotsFilter();
			showFirstDayWithSlots(cal);
		}

		function showFirstDayWithSlots(cal) {
			if (!cal || !cal.length || !cal.hasClass('slick-initialized')) {
				return;
			}
			var startIndex = -1;
			cal.find('.slick-slide:not(.slick-cloned) .calendar__master-item').each(function (idx) {
				var chips = this.querySelectorAll('label.btn-select:not(.reserved)');
				var visible = false;
				for (var i = 0; i < chips.length; i++) {
					if (chips[i].style.display !== 'none') {
						visible = true;
						break;
					}
				}
				if (!visible) {
					return;
				}
				startIndex = idx;
				return false;
			});
			if (startIndex > 0) {
				try { cal.slick('slickGoTo', startIndex, true); } catch (e) {}
			}
		}

		function isMultiLessonCourseBooking() {
			if (!activeBookingButton) {
				return false;
			}
			var lessons = parseInteger(activeBookingButton.getAttribute('data-course-lessons'), 1);
			var kind = String(activeBookingButton.getAttribute('data-booking-kind') || '').trim();
			return kind === 'course' && lessons > 1;
		}

		function parseCoursePartsAttr(button) {
			if (!button) {
				return [];
			}
			var raw = String(button.getAttribute('data-course-parts') || '').trim();
			if (!raw) {
				return [];
			}
			try {
				var decoded = JSON.parse(raw);
				return Array.isArray(decoded) ? decoded : [];
			} catch (e) {
				return [];
			}
		}

		function buildReminderSelectHtml(name, id) {
			var html = '<select name="' + name + '" id="' + id + '" class="zapis__remind-select course-lesson-remind">';
			html += '<option value="">Время установленное в профиле</option>';
			Object.keys(bookingReminderChoiceMap || {}).forEach(function (minutesKey) {
				var label = bookingReminderChoiceMap[minutesKey];
				html += '<option value="' + parseInteger(minutesKey, 0) + '">За ' + escapeBookingText(label) + '</option>';
			});
			html += '</select>';
			return html;
		}

		function slotVisibleForLesson(day, slotTime, durationMin, courseId) {
			if (!day || !slotTime) {
				return false;
			}
			var time = String(slotTime);
			var reserved = day.slot_reserved && day.slot_reserved[time] ? String(day.slot_reserved[time]).trim() : '';
			if (reserved) {
				return false;
			}
			if (day.slot_owner_block && String(day.slot_owner_block[time]) === '1') {
				return false;
			}
			var utc = day.slot_utc && day.slot_utc[time] ? String(day.slot_utc[time]) : '';
			if (!utc) {
				return false;
			}
			var startDate = new Date(utc);
			if (isNaN(startDate.getTime()) || startDate.getTime() <= Date.now() + 60000) {
				return false;
			}
			var minutes = parseTimeToMinutes(time);
			if (minutes === null) {
				return false;
			}
			var steps = Math.max(1, Math.ceil(Math.max(15, durationMin) / 15));
			var rangeTo = day.range_to_min !== null && day.range_to_min !== undefined ? parseInteger(day.range_to_min, null) : null;
			if (rangeTo !== null && (minutes + Math.max(15, durationMin)) > rangeTo) {
				return false;
			}
			var slotsOnDay = Array.isArray(day.slots) ? day.slots : [];
			var availableStartMins = new Set();
			slotsOnDay.forEach(function (slotCandidate) {
				var candidateMinutes = parseTimeToMinutes(String(slotCandidate));
				if (candidateMinutes === null) {
					return;
				}
				var candidateReserved = day.slot_reserved && day.slot_reserved[slotCandidate] ? String(day.slot_reserved[slotCandidate]).trim() : '';
				if (candidateReserved) {
					return;
				}
				if (day.slot_owner_block && String(day.slot_owner_block[slotCandidate]) === '1') {
					return;
				}
				if (day.slot_anytime && day.slot_anytime[slotCandidate] && parseInteger(day.slot_anytime[slotCandidate].course_id, 0) > 0) {
					return;
				}
				availableStartMins.add(candidateMinutes);
			});
			for (var stepIndex = 0; stepIndex < steps; stepIndex++) {
				if (!availableStartMins.has(minutes + (stepIndex * 15))) {
					return false;
				}
			}
			return true;
		}

		function lessonCalendarRadioName(partNo) {
			return 'time_lesson_' + Math.max(1, parseInteger(partNo, 1));
		}

		function buildLessonCalendarHtml(partNo, durationMin, courseId) {
			var radioName = lessonCalendarRadioName(partNo);
			var html = '';
			bookingCalendarDays.forEach(function (day) {
				if (!day || !day.date) {
					return;
				}
				var slots = Array.isArray(day.slots) ? day.slots : [];
				var visibleSlots = slots.filter(function (slotTime) {
					return slotVisibleForLesson(day, slotTime, durationMin, courseId);
				});
				html += '<div class="calendar__master-item">';
				var dayView = String(day.date_view == null ? '' : day.date_view);
				var dayParts = dayView.split('.');
				if (dayParts.length === 3 && parseInt(dayParts[2], 10) === new Date().getFullYear()) {
					dayView = dayParts[0] + '.' + dayParts[1];
				}
				html += '<span class="mas-date">' + escapeBookingText(dayView || formatDate(day.date)) + ' <b>' + escapeBookingText(day.dow) + '</b></span>';
				if (!visibleSlots.length) {
					html += '<span class="line-no"></span></div>';
					return;
				}
				html += '<p class="btns-m">';
				visibleSlots.forEach(function (slotTime) {
					var time = String(slotTime);
					var slotId = ('lesson-' + partNo + '-' + day.date + '-' + time).replace(/[^a-zA-Z0-9\-_]/g, '-');
					var utc = day.slot_utc && day.slot_utc[time] ? String(day.slot_utc[time]) : '';
					var reserved = day.slot_reserved && day.slot_reserved[time] ? String(day.slot_reserved[time]).trim() : '';
					var ownerBlock = !!(day.slot_owner_block && String(day.slot_owner_block[time]) === '1');
					var attrs = '';
					if (ownerBlock) {
						attrs += ' data-owner-block="1" disabled';
					}
					if (reserved) {
						attrs += ' data-reserved="' + escapeBookingText(reserved) + '"';
					}
					var labelClass = 'btn-select' + (ownerBlock ? ' owner-block' : (reserved ? ' reserved' : ''));
					html += '<input type="radio" id="' + escapeBookingText(slotId) + '" name="' + escapeBookingText(radioName) + '" value="' + escapeBookingText(String(day.date) + ' ' + time) + '" data-time-utc="' + escapeBookingText(utc) + '"' + attrs + '>';
					html += '<label for="' + escapeBookingText(slotId) + '" class="' + labelClass + '">' + escapeBookingText(time) + '</label>';
				});
				html += '</p></div>';
			});
			return html;
		}

		function renderLessonCalendarInto(calEl, partNo, durationMin, courseId) {
			if (!calEl) {
				return;
			}
			if (window.jQuery) {
				var $cal = jQuery(calEl);
				if ($cal.hasClass('slick-initialized') && typeof $cal.slick === 'function') {
					try { $cal.slick('unslick'); } catch (e) {}
				}
			}
			calEl.innerHTML = buildLessonCalendarHtml(partNo, durationMin, courseId);
			calEl.classList.remove('preload');
		}

		function getMultiLessonPartsNeedingTime() {
			var parts = [];
			multiLessonParts.forEach(function (part, index) {
				if (String(part.booked) === 'true' || part.booked === true) {
					return;
				}
				if (multiLessonBookingMode === 'fixed') {
					return;
				}
				parts.push({
					part: part,
					partNo: Math.max(1, parseInteger(part.part_no, index + 1)),
					durationMin: Math.max(15, parseInteger(part.duration_min, 60))
				});
			});
			return parts;
		}

		function resetScreen1MultiLessonUi() {
			var meta = bookingModal.querySelector('#zapis__step-meta');
			if (meta) {
				meta.hidden = true;
				meta.textContent = '';
			}
		}

		function updateScreen1MultiLessonUi() {
			var meta = bookingModal.querySelector('#zapis__step-meta');
			if (!meta) {
				return;
			}
			if (!multiLessonBookingActive || multiLessonBookingMode === 'fixed') {
				resetScreen1MultiLessonUi();
				return;
			}
			var pending = getMultiLessonPartsNeedingTime();
			var current = pending[multiLessonStepIndex];
			if (!current) {
				meta.hidden = true;
				meta.textContent = '';
				return;
			}
			meta.hidden = false;
			meta.textContent = 'Занятие ' + current.partNo + ' из ' + pending.length + ' · ' + current.durationMin + ' мин';
		}

		function renderCurrentMultiLessonCalendar() {
			var pending = getMultiLessonPartsNeedingTime();
			var current = pending[multiLessonStepIndex];
			var cal = bookingModal.querySelector('.screen1 .calendar__master');
			if (!cal || !current) {
				return;
			}
			var courseId = parseInteger((bookingForm.querySelector('#zapis__course-id') || {}).value, 0);
			renderLessonCalendarInto(cal, current.partNo, current.durationMin, courseId);
			var saved = multiLessonSavedSlots[current.partNo];
			if (saved && saved.inputId) {
				var savedInput = document.getElementById(saved.inputId);
				if (savedInput && !savedInput.disabled) {
					savedInput.checked = true;
					lastPickedSlot = savedInput;
				}
			}
		}

		function renderMultiLessonCalendars() {
			var courseId = parseInteger((bookingForm.querySelector('#zapis__course-id') || {}).value, 0);
			bookingForm.querySelectorAll('.calendar__master--lesson').forEach(function (calEl) {
				var partNo = Math.max(1, parseInteger(calEl.getAttribute('data-part'), 1));
				var durationMin = Math.max(15, parseInteger(calEl.getAttribute('data-duration-min'), 60));
				renderLessonCalendarInto(calEl, partNo, durationMin, courseId);
			});
		}

		function initMultiLessonCalendars(attempt) {
			attempt = attempt || 0;
			var screen = bookingForm.querySelector('.screen-course-multi');
			if (!screen || screen.style.display === 'none') {
				return;
			}
			var calNodes = bookingForm.querySelectorAll('.calendar__master--lesson');
			if (!calNodes.length) {
				return;
			}
			if (!window.jQuery || typeof jQuery.fn.slick !== 'function') {
				calNodes.forEach(function (calEl) {
					calEl.classList.remove('preload');
				});
				return;
			}
			var pending = false;
			calNodes.forEach(function (calEl) {
				var cal = jQuery(calEl);
				if (!cal.children('.calendar__master-item').length) {
					if (bookingCalendarRequest && attempt < 80) {
						pending = true;
					}
					return;
				}
				cal.removeClass('preload');
				if (cal.hasClass('slick-initialized')) {
					if (zapisCalendarHasWidth(cal)) {
						try {
							cal.slick('setPosition');
							cal.slick('refresh');
						} catch (e) {}
						return;
					}
					try { cal.slick('unslick'); } catch (e2) {}
				}
				var hostW = cal.parent().width() || jQuery(bookingModal).find('.calc__body').width() || jQuery(bookingModal).find('.modal-dialog').width() || 0;
				if (hostW < 40) {
					if (attempt < 20) {
						pending = true;
					}
					return;
				}
				try {
					cal.slick(zapisCalendarSlick);
					showFirstDayWithSlots(cal);
				} catch (e3) {}
			});
			if (pending) {
				setTimeout(function () { initMultiLessonCalendars(attempt + 1); }, 50);
			}
		}

		function buildMultiLessonBookingScreen() {
			multiLessonBookingActive = true;
			multiLessonParts = parseCoursePartsAttr(activeBookingButton);
			multiLessonBookingMode = String(activeBookingButton.getAttribute('data-course-booking-mode') || 'free').trim() || 'free';
			var title = String(activeBookingButton.getAttribute('data-course-title') || '').trim() || 'Курс';
			var price = parseInteger(activeBookingButton.getAttribute('data-course-price'), 0);
			var headerTitle = bookingModal.querySelector('.zapis__course-multi-title');
			var headerPrice = bookingModal.querySelector('.zapis__course-multi-price');
			if (headerTitle) {
				headerTitle.textContent = title;
			}
			if (headerPrice) {
				headerPrice.innerHTML = price > 0 ? ('<b>' + price + '</b> <i class="valuta_price">руб.</i>') : '';
			}
			var root = document.getElementById('zapis__course-lessons');
			if (!root) {
				return;
			}
			var html = '';
			multiLessonParts.forEach(function (part, index) {
				var partNo = Math.max(1, parseInteger(part.part_no, index + 1));
				var durationMin = Math.max(15, parseInteger(part.duration_min, 60));
				var isBooked = String(part.booked) === 'true' || part.booked === true;
				var isFixed = multiLessonBookingMode === 'fixed';
				html += '<section class="zapis__course-lesson-card" data-part="' + partNo + '">';
				html += '<h3 class="zapis__course-lesson-title">Занятие ' + partNo + '</h3>';
				html += '<p class="zapis__course-lesson-meta">Длительность: ' + durationMin + ' мин.</p>';
				if (isBooked) {
					html += '<p class="zapis__course-lesson-booked">Вы уже записаны на это занятие</p>';
				} else if (isFixed) {
					var fixedUtc = String(part.slot_start_utc || activeBookingButton.getAttribute('data-fixed-time-utc') || '').trim();
					var fixedLabel = fixedUtc;
					if (fixedUtc) {
						try {
							var fixedDate = new Date(fixedUtc.indexOf('T') === -1 ? fixedUtc.replace(' ', 'T') + 'Z' : fixedUtc);
							if (!isNaN(fixedDate.getTime())) {
								fixedLabel = formatDate(fixedDate.getFullYear() + '-' + String(fixedDate.getMonth() + 1).padStart(2, '0') + '-' + String(fixedDate.getDate()).padStart(2, '0'))
									+ ' ' + String(fixedDate.getHours()).padStart(2, '0') + ':' + String(fixedDate.getMinutes()).padStart(2, '0');
							}
						} catch (e) {}
					}
					html += '<p class="zapis__course-lesson-fixed-time">Дата и время: <span data-fixed-utc="' + escapeBookingText(fixedUtc) + '">' + escapeBookingText(fixedLabel) + '</span></p>';
				} else {
					html += '<div class="zapis__lesson-picker">';
					html += '<p class="zapis__lesson-picker-title">Выберите дату и время</p>';
					html += '<div class="calendar__master calendar__master--lesson calendar__master--manual preload" data-part="' + partNo + '" data-duration-min="' + durationMin + '"></div>';
					html += '</div>';
				}
				if (!isBooked && Object.keys(bookingReminderChoiceMap || {}).length) {
					html += '<label class="zapis__remind zapis__course-lesson-remind" for="zapis__course-remind-' + partNo + '">';
					html += '<span class="zapis__remind-label">Напомнить</span>';
					html += buildReminderSelectHtml('course_remind_' + partNo, 'zapis__course-remind-' + partNo);
					html += '</label>';
				}
				html += '</section>';
			});
			root.innerHTML = html;
			bookingForm.querySelectorAll('.screen-course-multi .zapis__data-textarea').forEach(function (field) {
				field.value = '';
			});
			var courseLessonsJson = bookingForm.querySelector('#zapis__course-lessons-json');
			if (courseLessonsJson) {
				courseLessonsJson.value = '';
			}
		}

		function collectMultiLessonBookingPayload() {
			var payload = [];
			var firstUtc = '';
			var lessonsCount = multiLessonParts.length;
			multiLessonParts.forEach(function (part, index) {
				if (part.booked) {
					return;
				}
				var partNo = Math.max(1, parseInteger(part.part_no, index + 1));
				var item = { part: partNo };
				if (multiLessonBookingMode === 'fixed') {
					var fixedEl = bookingForm.querySelector('.zapis__course-lesson-card[data-part="' + partNo + '"] [data-fixed-utc]');
					var fixedUtc = fixedEl ? String(fixedEl.getAttribute('data-fixed-utc') || '').trim() : '';
					if (fixedUtc !== '') {
						item.time_utc = fixedUtc.indexOf('T') === -1 ? fixedUtc.replace(' ', 'T') + 'Z' : fixedUtc;
					}
				} else {
					var radioName = lessonCalendarRadioName(partNo);
					var saved = multiLessonSavedSlots[partNo];
					var selected = saved ? null : bookingForm.querySelector('input[name="' + radioName + '"]:checked');
					var utc = '';
					if (saved) {
						utc = String(saved.timeUtc || '').trim();
						if (!utc && saved.value) {
							var savedParts = splitDateTime(saved.value);
							if (!savedParts) {
								throw new Error('lesson-time-invalid:' + partNo);
							}
							var savedDate = new Date(savedParts.date + 'T' + savedParts.time + ':00');
							if (isNaN(savedDate.getTime())) {
								throw new Error('lesson-time-invalid:' + partNo);
							}
							utc = savedDate.toISOString();
						}
					} else if (selected) {
						utc = String(selected.getAttribute('data-time-utc') || '').trim();
						if (!utc) {
							var selectedParts = splitDateTime(selected.value);
							if (!selectedParts) {
								throw new Error('lesson-time-invalid:' + partNo);
							}
							var fallback = new Date(selectedParts.date + 'T' + selectedParts.time + ':00');
							if (isNaN(fallback.getTime())) {
								throw new Error('lesson-time-invalid:' + partNo);
							}
							utc = fallback.toISOString();
						}
					} else {
						throw new Error('lesson-time-required:' + partNo);
					}
					if (utc.indexOf('T') === -1) {
						utc = utc.replace(' ', 'T');
						if (utc.slice(-1) !== 'Z' && utc.indexOf('+') === -1) {
							utc += 'Z';
						}
					}
					item.time_utc = utc;
				}
				var remindSelect = bookingForm.querySelector('#zapis__course-remind-' + partNo);
				if (remindSelect && String(remindSelect.value || '').trim() !== '') {
					item.remind_minutes = parseInteger(remindSelect.value, 0);
				}
				if (!firstUtc && item.time_utc) {
					firstUtc = item.time_utc;
				}
				payload.push(item);
			});
			if (payload.length === 0) {
				throw new Error('lesson-empty');
			}
			return {
				lessons: payload,
				firstUtc: firstUtc
			};
		}

		function openZapisCalendarScreen() {
			hideErrors();
			hideReservedNotice();
			multiLessonBookingActive = false;
			multiLessonBookingMode = '';
			multiLessonParts = [];
			multiLessonStepIndex = 0;
			multiLessonSavedSlots = {};
			resetScreen1MultiLessonUi();
			showScreen('screen1');
			lastPickedSlot = null;
			bookingForm.reset();
			resetPasswordToggles();
			updateSummaryFromButton(activeBookingButton);
			setAuthMode('register');
			redirectAfterClose = false;
			redirectAfterCloseUrl = '';
			syncNotifyButtonVisibility();
			if (isMultiLessonCourseBooking()) {
				multiLessonBookingActive = true;
				multiLessonParts = parseCoursePartsAttr(activeBookingButton);
				multiLessonBookingMode = String(activeBookingButton.getAttribute('data-course-booking-mode') || 'free').trim() || 'free';
				if (multiLessonBookingMode === 'fixed') {
					buildMultiLessonBookingScreen();
					showScreen('screen-course-multi');
					return;
				}
				updateScreen1MultiLessonUi();
				showScreen('screen1');
				ensureBookingCalendar().then(function () {
					renderCurrentMultiLessonCalendar();
					setTimeout(function () { initZapisCalendar(0); }, 0);
				});
				return;
			}
			if (isFixedCourseBooking() && applyFixedCourseSelection()) {
				showScreen('screen2');
				return;
			}
			ensureBookingCalendar().then(function () {
				setTimeout(function () { initZapisCalendar(0); }, 0);
			});
		}

		jQuery(document).off('shown.bs.modal.zapisCal').on('shown.bs.modal.zapisCal', '#zapis', openZapisCalendarScreen);

		jQuery(bookingModal).on('hidden.bs.modal', function () {
			if (redirectAfterClose && redirectAfterCloseUrl) {
				var to = String(redirectAfterCloseUrl);
				redirectAfterClose = false;
				redirectAfterCloseUrl = '';
				redirectWithRetry(to);
			}
		});

		bookingModal.querySelectorAll('.btn-next').forEach(function (nextBtn) {
			nextBtn.addEventListener('click', function () {
				hideErrors();
				var screen = this.closest('.screen');
				if (!screen) {
					return;
				}
				if (screen.classList.contains('screen-course-multi')) {
					try {
						var multiData = collectMultiLessonBookingPayload();
						var jsonInput = bookingForm.querySelector('#zapis__course-lessons-json');
						if (jsonInput) {
							jsonInput.value = JSON.stringify(multiData.lessons);
						}
					} catch (err) {
						var errCode = String((err && err.message) || '');
						if (errCode === 'lesson-empty') {
							setError(screen, 'Нет занятий для записи');
						} else if (errCode.indexOf('lesson-time-required:') === 0) {
							setError(screen, 'Выберите дату и время для занятия ' + errCode.split(':')[1]);
						} else {
							setError(screen, 'Проверьте время занятий');
						}
						return;
					}
					if (isLoggedIn) {
						var multiScreenBtn = this;
						setButtonLoading(multiScreenBtn, true, 'Записываем...');
						submitBooking()
							.catch(function (err) {
								if (isReservedSlotError(err)) {
									return;
								}
								setError(screen, err.message || 'Ошибка записи');
							})
							.finally(function () {
								setButtonLoading(multiScreenBtn, false);
							});
						return;
					}
					showScreen('screen3');
					return;
				}
				if (screen.classList.contains('screen1')) {
					if (multiLessonBookingActive && multiLessonBookingMode !== 'fixed') {
						var pendingLessons = getMultiLessonPartsNeedingTime();
						var currentLesson = pendingLessons[multiLessonStepIndex];
						if (!currentLesson) {
							setError(screen, 'Нет занятий для записи');
							return;
						}
						var lessonRadioName = lessonCalendarRadioName(currentLesson.partNo);
						var lessonSelected = null;
						if (lastPickedSlot && lastPickedSlot.name === lessonRadioName && lastPickedSlot.checked && !lastPickedSlot.disabled && !lastPickedSlot.closest('.slick-cloned')) {
							lessonSelected = lastPickedSlot;
						}
						if (!lessonSelected) {
							lessonSelected = bookingForm.querySelector('.slick-slide:not(.slick-cloned) input[name="' + lessonRadioName + '"]:checked')
								|| bookingForm.querySelector('input[name="' + lessonRadioName + '"]:checked');
						}
						if (lessonSelected && reservedKindOf(lessonSelected)) {
							lessonSelected.checked = false;
							showReservedNotice(reservedKindOf(lessonSelected));
							return;
						}
						if (!lessonSelected) {
							setError(screen, 'Выберите дату и время');
							return;
						}
						var lessonSelectedParts = splitDateTime(lessonSelected.value);
						if (!lessonSelectedParts) {
							setError(screen, 'Неверный формат времени');
							return;
						}
						multiLessonSavedSlots[currentLesson.partNo] = {
							inputId: lessonSelected.id,
							value: lessonSelected.value,
							timeUtc: String(lessonSelected.getAttribute('data-time-utc') || '').trim(),
							date: lessonSelectedParts.date,
							time: lessonSelectedParts.time
						};
						if (multiLessonStepIndex < pendingLessons.length - 1) {
							multiLessonStepIndex++;
							lastPickedSlot = null;
							hideErrors();
							updateScreen1MultiLessonUi();
							renderCurrentMultiLessonCalendar();
							setTimeout(function () { initZapisCalendar(0); }, 0);
							return;
						}
						try {
							var multiData = collectMultiLessonBookingPayload();
							var lessonsJsonInput = bookingForm.querySelector('#zapis__course-lessons-json');
							if (lessonsJsonInput) {
								lessonsJsonInput.value = JSON.stringify(multiData.lessons);
							}
							if (multiData.firstUtc) {
								bookingForm.querySelector('#zapis__booking-time-utc').value = multiData.firstUtc;
							}
						} catch (lessonErr) {
							setError(screen, 'Проверьте время занятий');
							return;
						}
						var firstLesson = pendingLessons[0];
						var firstSaved = firstLesson ? multiLessonSavedSlots[firstLesson.partNo] : null;
						if (firstSaved) {
							bookingForm.querySelector('#req_date').textContent = formatDate(firstSaved.date);
							bookingForm.querySelector('#req_time').textContent = firstSaved.time;
							bookingForm.querySelector('#zapis__booking-date').value = firstSaved.date;
							bookingForm.querySelector('#zapis__booking-time').value = firstSaved.time;
							bookingForm.querySelector('#zapis__time-combined').value = firstSaved.date + ' ' + firstSaved.time;
						}
						resetScreen1MultiLessonUi();
						showScreen('screen2');
						return;
					}
					var selected = null;
					if (lastPickedSlot && lastPickedSlot.checked && !lastPickedSlot.disabled && !lastPickedSlot.closest('.slick-cloned')) {
						selected = lastPickedSlot;
					}
					if (!selected) {
						selected = bookingForm.querySelector('.slick-slide:not(.slick-cloned) input[name="time"]:checked')
							|| bookingForm.querySelector('input[name="time"]:checked');
					}
					if (selected && reservedKindOf(selected)) {
						selected.checked = false;
						showReservedNotice(reservedKindOf(selected));
						return;
					}
					if (!selected && !isFixedCourseBooking()) {
						setError(screen, 'Выберите дату и время');
						return;
					}
					if (selected) {
						var selectedParts = splitDateTime(selected.value);
						if (!selectedParts) {
							setError(screen, 'Неверный формат времени');
							return;
						}
						bookingForm.querySelector('#req_date').textContent = formatDate(selectedParts.date);
						bookingForm.querySelector('#req_time').textContent = selectedParts.time;
						bookingForm.querySelector('#zapis__booking-date').value = selectedParts.date;
						bookingForm.querySelector('#zapis__booking-time').value = selectedParts.time;
						bookingForm.querySelector('#zapis__time-combined').value = selectedParts.date + ' ' + selectedParts.time;
					} else if (!applyFixedCourseSelection()) {
						setError(screen, 'Неверное время курса');
						return;
					}
					showScreen('screen2');
					return;
				}
					if (screen.classList.contains('screen2')) {
						if (isLoggedIn) {
							redirectAfterClose = false;
							redirectAfterCloseUrl = '';
							var screen2Btn = this;
							setButtonLoading(screen2Btn, true, 'Записываем...');
							submitBooking()
							.catch(function (err) {
								if (isReservedSlotError(err)) {
									return;
								}
								setError(screen, err.message || 'Ошибка записи');
							})
							.finally(function () {
								setButtonLoading(screen2Btn, false);
							});
						return;
					}
					showScreen('screen3');
					return;
				}
				if (!screen.classList.contains('screen3')) {
					return;
				}

					if (!isLoggedIn) {
						authAndSubmit(screen, this);
						return;
					}

					redirectAfterClose = false;
					redirectAfterCloseUrl = '';
					submitBooking().catch(function (err) {
						if (isReservedSlotError(err)) {
							return;
						}
						setError(screen, err.message || 'Ошибка записи');
					});
				});
			});

		var addCalendarBtn = document.getElementById('zapis__add-calendar');
		if (addCalendarBtn) {
			addCalendarBtn.addEventListener('click', function () {
				tryOpenCalendarApp();
			});
		}
		var enableNotifyBtn = document.getElementById('zapis__enable-notify');
		if (enableNotifyBtn) {
			enableNotifyBtn.addEventListener('click', function () {
				if (window.jQuery) {
					window.jQuery('#zapis').modal('hide');
					return;
				}
				if (redirectAfterClose && redirectAfterCloseUrl) {
					var to = String(redirectAfterCloseUrl);
					redirectAfterClose = false;
					redirectAfterCloseUrl = '';
					redirectWithRetry(to);
				}
			});
		}
	}

	var mapAddresses = <?php echo json_encode($mapAddressCandidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	var mapCenter = <?php echo json_encode($mapCenter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	var mapCenterAddress = <?php echo json_encode($mapCenterAddress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	var yandexMapsKey = <?php echo json_encode($yandexMapsKey); ?>;
	var mapEl = document.getElementById('map');
	if (!mapEl || mapEl.getAttribute('data-profile-map') !== '1') {
		return;
	}
	var mapBtn = mapEl.querySelector('.vg-profile-map__btn');
	function revealProfileMap() {
		mapEl.classList.add('is-open');
		var preview = mapEl.querySelector('.vg-profile-map__preview');
		if (preview) {
			preview.hidden = true;
		}
		if (mapBtn) {
			mapBtn.disabled = true;
			mapBtn.textContent = 'Загрузка…';
		}
	}
	function initMap() {
		if (!window.ymaps) {
			return;
		}
		window.ymaps.ready(function () {
			var fallbackCenter = [55.751244, 37.618423];
			var map = null;
			var geoStorePrefix = 'vigling_geocode_v1:';
			var canvas = mapEl.querySelector('.vg-profile-map__canvas') || mapEl;

			function buildMap(center, balloonText) {
				map = new window.ymaps.Map(canvas, { center: center, zoom: balloonText ? 14 : 11, controls: [] });
				if (balloonText) {
					map.geoObjects.add(new window.ymaps.Placemark(center, {
						balloonContent: balloonText
					}));
				}
				if (map.container && typeof map.container.fitToViewport === 'function') {
					map.container.fitToViewport();
				}
			}

			function readStoredCoords(address) {
				try {
					var raw = window.localStorage.getItem(geoStorePrefix + address);
					if (!raw) {
						return null;
					}
					var parsed = JSON.parse(raw);
					if (parsed && typeof parsed.lat === 'number' && typeof parsed.lon === 'number') {
						return [parsed.lat, parsed.lon];
					}
				} catch (e) {}
				return null;
			}

			function storeCoords(address, center) {
				try {
					window.localStorage.setItem(geoStorePrefix + address, JSON.stringify({ lat: center[0], lon: center[1] }));
				} catch (e) {}
			}

			function geocodeNext(index) {
				if (index >= mapAddresses.length) {
					buildMap(fallbackCenter, null);
					return;
				}

				var stored = readStoredCoords(mapAddresses[index]);
				if (stored) {
					buildMap(stored, mapAddresses[index]);
					return;
				}

				window.ymaps.geocode(mapAddresses[index], { results: 1 }).then(function (res) {
					var first = res.geoObjects.get(0);
					if (!first || !first.geometry) {
						geocodeNext(index + 1);
						return;
					}

					var center = first.geometry.getCoordinates();
					if (!Array.isArray(center) || center.length < 2) {
						geocodeNext(index + 1);
						return;
					}

					storeCoords(mapAddresses[index], center);
					buildMap(center, first.getAddressLine ? first.getAddressLine() : mapAddresses[index]);
				}).catch(function () {
					geocodeNext(index + 1);
				});
			}

			if (Array.isArray(mapCenter) && mapCenter.length >= 2) {
				buildMap(mapCenter, mapCenterAddress || (mapAddresses[0] || ''));
				return;
			}

			geocodeNext(0);
		});
	}
	function loadProfileMap() {
		if (mapEl.getAttribute('data-open') === '1') {
			return;
		}
		mapEl.setAttribute('data-open', '1');
		revealProfileMap();
		if (window.ymaps) {
			initMap();
			return;
		}
		var script = document.createElement('script');
		script.src = 'https://api-maps.yandex.ru/2.1/?lang=ru-RU&apikey=' + encodeURIComponent(yandexMapsKey);
		script.async = true;
		script.defer = true;
		script.onload = initMap;
		script.onerror = function () {
			if (mapBtn) {
				mapBtn.disabled = false;
				mapBtn.textContent = 'Показать на карте';
			}
			mapEl.removeAttribute('data-open');
		};
		document.head.appendChild(script);
	}
	if (mapBtn) {
		mapBtn.addEventListener('click', function (event) {
			event.preventDefault();
			loadProfileMap();
		});
	}
})();
</script>
<script>
(function () {
	function parsePositiveInt(value) {
		var n = parseInt(value, 10);
		return n > 0 ? n : 0;
	}

	function readStoredFilters() {
		try {
			var raw = sessionStorage.getItem('vigling_poisk_filters');
			if (!raw) {
				return null;
			}
			var data = JSON.parse(raw);
			if (!data) {
				return null;
			}
			return {
				cat_id: parsePositiveInt(data.cat_id),
				service: parsePositiveInt(data.service),
				tag: parsePositiveInt(data.tag)
			};
		} catch (e) {
			return null;
		}
	}

	function filtersFromUrl() {
		var params = new URLSearchParams(window.location.search);
		return {
			cat_id: parsePositiveInt(params.get('cat_id')),
			service: parsePositiveInt(params.get('service')),
			tag: parsePositiveInt(params.get('tag'))
		};
	}

	function applyHighlight(filters) {
		if (!filters || !filters.service) {
			return null;
		}
		var items = document.querySelectorAll('.master__services .priceList__item, .master__services .stockList__item:not(.courseList__item)');
		var first = null;
		items.forEach(function (item) {
			var svcId = parsePositiveInt(item.getAttribute('data-svc-id'));
			var tagId = parsePositiveInt(item.getAttribute('data-tag-id'));
			var catId = parsePositiveInt(item.getAttribute('data-cat-id'));
			var legacyCatId = parsePositiveInt(item.getAttribute('data-legacy-cat-id'));
			var serviceMatch = svcId === filters.service || catId === filters.service || legacyCatId === filters.service;
			if (!serviceMatch) {
				return;
			}
			if (filters.tag && !(tagId === filters.tag || svcId === filters.tag)) {
				return;
			}
			item.classList.add('highlighted-service');
			if (!first) {
				first = item;
			}
		});
		return first;
	}

	var highlighted = document.querySelector('.highlighted-service');
	if (!highlighted) {
		var urlFilters = filtersFromUrl();
		highlighted = applyHighlight(urlFilters);
		if (!highlighted) {
			highlighted = applyHighlight(readStoredFilters());
		}
	}
	if (highlighted && typeof highlighted.scrollIntoView === 'function') {
		window.setTimeout(function () {
			highlighted.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}, 80);
	}
})();
</script>
<?php
$__vgRjOverrides = JPATH_SITE . '/templates/ryba/css/rightjoy-overrides.css';
if (is_file($__vgRjOverrides)) :
	$__vgRjOverridesUrl = rtrim(Uri::root(), '/') . '/templates/ryba/css/rightjoy-overrides.css?v=' . (string) filemtime($__vgRjOverrides);
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($__vgRjOverridesUrl, ENT_QUOTES, 'UTF-8'); ?>">
<?php
	$__vgRjResponsive = JPATH_SITE . '/templates/ryba/css/rightjoy-responsive.css';
	if (is_file($__vgRjResponsive)) :
		$__vgRjResponsiveUrl = rtrim(Uri::root(), '/') . '/templates/ryba/css/rightjoy-responsive.css?v=' . (string) filemtime($__vgRjResponsive);
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($__vgRjResponsiveUrl, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
<?php endif; ?>