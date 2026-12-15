<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Access\Access;

$user = Factory::getApplication()->getIdentity();
$isOwn = $user->id == $this->data->id;
$masterHelper = JPATH_PLUGINS . '/user/vigling/src/Helper/MasterGroupHelper.php';
if (is_file($masterHelper)) {
	require_once $masterHelper;
}
$userGroups = $user->id ? $user->getAuthorisedGroups() : [];
$isMaster = class_exists(\Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::class, false)
	? \Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::isMasterGroupList($userGroups)
	: (in_array(3, array_map('intval', (array) $userGroups), true) || in_array(8, array_map('intval', (array) $userGroups), true));
$profileOwnerId = (int) ($this->data->id ?? 0);
if (!$isOwn && $profileOwnerId > 0) {
	echo $this->loadTemplate('public');
	return;
}
$openZapisi = false;
$lkTabWidth = '25%';
$lkDefaultTab = 'profile-tab11';
$profileGroups = $profileOwnerId > 0 ? Access::getGroupsByUser($profileOwnerId, false) : [];
$profileIsMaster = class_exists(\Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::class, false)
	? \Joomla\Plugin\User\Vigling\Helper\MasterGroupHelper::isMasterGroupList($profileGroups)
	: (in_array(3, array_map('intval', (array) $profileGroups), true) || in_array(8, array_map('intval', (array) $profileGroups), true));
$profileIsAdministrator = in_array(8, $profileGroups, true) || in_array(7, $profileGroups, true) || in_array(6, $profileGroups, true);
$showMasterPublicCard = $isOwn && $profileIsMaster;
if ($isOwn && $profileIsMaster) {
	$archiveInput = Factory::getApplication()->getInput();
	$archiveQuery = '';
	if ($archiveInput->getCmd('aktsii', '') === 'archive') {
		$archiveQuery = 'aktsii=archive';
	} elseif ($archiveInput->getCmd('kursy', '') === 'archive') {
		$archiveQuery = 'kursy=archive';
	} elseif ($archiveInput->getCmd('modeli', '') === 'archive') {
		$archiveQuery = 'modeli=archive';
	}
	if ($archiveQuery !== '') {
		Factory::getApplication()->redirect(Route::_('index.php?option=com_users&task=profile.edit&user_id=' . $profileOwnerId . '&' . $archiveQuery, false));
		return;
	}
}
$profileMasterType = '';
$roleLabel = 'Клиент';
$avatarUrl = '';
$portfolioField = null;
$specialityText = Text::_('COM_USERS_PROFILE_VALUE_NOT_FOUND');
$pricesRaw = '';
$stockPricesRaw = '';
$avatarRaw = '';
if (!empty($this->data->jcfields)) {
	foreach ($this->data->jcfields as $f) {
		if (!isset($f->name)) continue;
		if ($f->name === 'avatar') {
			$v = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
			$avatarRaw = is_string($v) ? trim($v) : '';
		}
		if ($f->name === 'portfolio_field') {
			$portfolioField = $f;
		}
		if ($f->name === 'vyberite_spetsialnos' && !empty($f->value)) {
			$specialityText = $f->value;
		}
		if ($f->name === 'is_master') {
			$v = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
			$profileMasterType = is_scalar($v) ? trim((string) $v) : '';
		}
		if ($f->name === 'prices' && isset($f->rawvalue)) {
			$pricesRaw = is_string($f->rawvalue) ? $f->rawvalue : '';
		}
		if ($f->name === 'stock_prices' && isset($f->rawvalue)) {
			$stockPricesRaw = is_string($f->rawvalue) ? $f->rawvalue : '';
		}
	}
}
if ($portfolioField === null && !empty($this->data->id)) {
	$fields = \Joomla\Component\Fields\Administrator\Helper\FieldsHelper::getFields('com_users.user', $this->data, true);
	foreach ($fields as $f) {
		if (isset($f->name) && $f->name === 'portfolio_field') {
			$portfolioField = $f;
			break;
		}
	}
}
if (empty($this->data->jcfields) && !empty($this->data->id)) {
	$fields = \Joomla\Component\Fields\Administrator\Helper\FieldsHelper::getFields('com_users.user', $this->data, true);
	foreach ($fields as $f) {
		if (!isset($f->name)) continue;
		if ($f->name === 'is_master' && $profileMasterType === '') {
			$v = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
			$profileMasterType = is_scalar($v) ? trim((string) $v) : '';
		}
		if ($f->name === 'prices' && isset($f->rawvalue)) {
			$pricesRaw = is_string($f->rawvalue) ? $f->rawvalue : '';
		}
		if ($f->name === 'stock_prices' && isset($f->rawvalue)) {
			$stockPricesRaw = is_string($f->rawvalue) ? $f->rawvalue : '';
		}
	}
}

require_once __DIR__ . '/../../repair-type-flag.php';

if ($profileIsAdministrator) {
	$roleLabel = 'Администратор';
} elseif ($profileMasterType === '2' && ryba_repair_type_enabled()) {
	$roleLabel = 'Мастер - Заточка/Ремонт';
} elseif ($profileMasterType === '1' || $profileMasterType === '2' || $profileIsMaster) {
	$roleLabel = 'Мастер';
} else {
	$roleLabel = 'Клиент';
}
$profileIsClient = !$profileIsMaster && !$profileIsAdministrator && $profileMasterType !== '1' && $profileMasterType !== '2';
$lkNotifyTabLink = $profileIsClient ? 'profile-tab5' : 'profile-tab7';
$profileReviews = [];
if ($isOwn && $profileIsClient && $profileOwnerId > 0) {
	try {
		if (!class_exists(\Viglin\Component\Orders\Site\Helper\ReviewHelper::class)) {
			require_once JPATH_SITE . '/components/com_orders/src/Helper/ReviewHelper.php';
		}
		$reviewDb = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$profileReviews = \Viglin\Component\Orders\Site\Helper\ReviewHelper::loadAboutUser(
			$reviewDb,
			$profileOwnerId,
			\Viglin\Component\Orders\Site\Helper\ReviewHelper::DIRECTION_MASTER_TO_CLIENT
		);
	} catch (\Throwable $e) {
		$profileReviews = [];
	}
}
$pricesStructured = [];
$stockPricesStructured = [];
$pricesStructuredWithIds = [];
$stockPricesStructuredWithIds = [];
$archivedStockPricesStructuredWithIds = [];
$coursesStructured = [];
$archivedCoursesStructured = [];
$searchesStructured = [];
$archivedSearchesStructured = [];
$formatProfileServiceDisplayName = static function (string $categoryTitle, string $itemName): string {
	$categoryTitle = trim($categoryTitle);
	$itemName = trim($itemName);
	if ($categoryTitle === '') {
		return $itemName !== '' ? $itemName : 'Услуга';
	}
	if ($itemName === '') {
		return $categoryTitle;
	}
	return $categoryTitle . ' - ' . $itemName;
};

if ($profileOwnerId > 0) {
	$newPricesWithIds = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserServicesStructuredWithIds($profileOwnerId);
	if ($newPricesWithIds !== []) {
		$pricesStructuredWithIds = $newPricesWithIds;
		$pricesStructured = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserServicesStructured($profileOwnerId);
	}
}

if ($profileOwnerId > 0) {
	$stockPricesStructured = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserStockServicesStructured($profileOwnerId);
	$stockPricesStructuredWithIds = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserStockServicesStructuredWithIds($profileOwnerId);
	$archivedStockPricesStructuredWithIds = \Joomla\Plugin\User\Vigling\Helper\JsnDecodeHelper::getUserArchivedStockServicesStructuredWithIds($profileOwnerId);
	$courseParts = \Joomla\Plugin\User\Vigling\Service\UserCoursesService::partitionUserCourses($profileOwnerId);
	$coursesStructured = $courseParts['active'];
	$archivedCoursesStructured = $courseParts['archived'];
	if (class_exists('\\Joomla\\Plugin\\User\\Vigling\\Service\\UserSearchesService')) {
		$searchParts = \Joomla\Plugin\User\Vigling\Service\UserSearchesService::partitionUserSearches($profileOwnerId);
		$searchesStructured = $searchParts['active'];
		$archivedSearchesStructured = $searchParts['archived'];
	}
}
if ($avatarRaw === '' && !empty($this->data->id)) {
	$fields = \Joomla\Component\Fields\Administrator\Helper\FieldsHelper::getFields('com_users.user', $this->data, true);
	foreach ($fields as $f) {
		if (isset($f->name) && $f->name === 'avatar') {
			$v = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
			$avatarRaw = is_string($v) ? trim($v) : '';
			break;
		}
	}
}
if ($avatarRaw !== '') {
	$dec = json_decode($avatarRaw, true);
	$avatarUrl = is_string($dec) ? $dec : (is_array($dec) ? (string) reset($dec) : $avatarRaw);
	$avatarUrl = trim((string) $avatarUrl);
	if ($avatarUrl !== '' && strpos($avatarUrl, 'http') !== 0) {
		$avatarUrl = preg_replace('#^/?(images/profiler/?)?#i', '', str_replace('\\', '/', $avatarUrl));
		$avatarUrl = rtrim(Uri::root(), '/') . '/images/profiler/' . $avatarUrl;
	}
}
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
	$vgImageHelperFile = JPATH_PLUGINS . '/user/vigling/src/Helper/ImageUploadHelper.php';
	if (is_file($vgImageHelperFile)) {
		require_once $vgImageHelperFile;
	}
}
if (class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
	$avatarUrl = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::avatarWebUrl($avatarUrl, $profileOwnerId, true);
}

// Получить услуги из #__content (статьи мастера по категориям из field_id=29)
$masterServicesFromContent = [];
if ($profileIsMaster && !empty($profileOwnerId)) {
	try {
		$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$prefix = $db->getPrefix();

		// Получить специальности мастера (field_id=29)
		$specQuery = $db->getQuery(true)
			->select('DISTINCT value')
			->from($db->quoteName($prefix . 'fields_values'))
			->where('field_id = 29')
			->where('item_id = ' . $profileOwnerId);
		$db->setQuery($specQuery);
		$specValues = $db->loadColumn();

		if (!empty($specValues)) {
			$specIds = [];
			foreach ($specValues as $v) {
				$ids = array_filter(array_map('intval', explode(',', $v)));
				$specIds = array_merge($specIds, $ids);
			}

			if (!empty($specIds)) {
				// Получить категории специальностей
				$catQuery = $db->getQuery(true)
					->select(['id', 'title'])
					->from($db->quoteName($prefix . 'categories'))
					->where('id IN (' . implode(',', $specIds) . ')')
					->where('published = 1')
					->order('title ASC');
				$db->setQuery($catQuery);
				$categories = $db->loadAssocList();

				foreach ($categories as $cat) {
					$catId = (int)$cat['id'];
					// Получить услуги в этой категории и её дочерних
					$svcQuery = $db->getQuery(true)
						->select(['c.id', 'c.title', 'c.catid', 'c.state', 'cat.title as subcategory_title'])
						->from($db->quoteName($prefix . 'content', 'c'))
						->innerJoin($db->quoteName($prefix . 'categories', 'cat') . ' ON c.catid = cat.id')
						->where('cat.parent_id = ' . $catId)
						->where('c.created_by = ' . $profileOwnerId)
						->where('c.state IN (0, 1)')
						->order('c.title ASC');
					$db->setQuery($svcQuery);
					$services = $db->loadAssocList();

					if (!empty($services)) {
						// Загрузить доп. поля для каждой услуги
						foreach ($services as &$svc) {
							$fieldsQuery = $db->getQuery(true)
								->select(['field_id', 'value'])
								->from($db->quoteName($prefix . 'fields_values'))
								->where('item_id = ' . (int)$svc['id'])
								->where('field_id IN (56, 63, 64, 66, 67, 68, 69, 70)');
							$db->setQuery($fieldsQuery);
							$fields = $db->loadAssocList('field_id');
							$svc['fields'] = $fields;
						}

						$masterServicesFromContent[] = [
							'category_id' => $catId,
							'category_title' => $cat['title'],
							'services' => $services
						];
					}
				}
			}
		}
	} catch (Exception $e) {
		// Игнорировать ошибки БД
	}
}

$masterServicesList = [];
if (!$isOwn && $pricesStructuredWithIds !== []) {
	foreach ($pricesStructuredWithIds as $category) {
		if (!isset($category['items']) || !is_array($category['items'])) {
			continue;
		}
		foreach ($category['items'] as $item) {
			$svcId = isset($item['svc_id']) ? (string) $item['svc_id'] : '';
			$name = isset($item['name']) ? trim((string) $item['name']) : '';
			if ($svcId === '') {
				continue;
			}
			if ($name === '') {
				$name = 'Услуга #' . $svcId;
			}
			$masterServicesList[$svcId] = $name;
		}
	}
}
$displayName = isset($this->data->name) && (string) $this->data->name !== '' ? $this->data->name : $this->data->username;
$pushnotifyBase = Route::_('index.php?option=com_pushnotify');
$pushnotifySwUrl = rtrim(Uri::root(), '/') . '/firebase-messaging-sw.js?v=20260924a';
$pushnotifyTokenName = Session::getFormToken();
$pushnotifyTokenValue = '1';
$pushnotifyRoot = rtrim(Uri::root(), '/');
$emailVerificationStatus = '';
$emailVerificationGraceUntil = '';
$emailVerificationGraceLabel = '3 дня';

$emailVerificationServicePath = JPATH_SITE . '/plugins/system/emailverification/src/Service/EmailVerificationService.php';
if (is_file($emailVerificationServicePath)) {
	require_once $emailVerificationServicePath;
	$emailVerificationServiceClass = '\\Joomla\\Plugin\\System\\Emailverification\\Service\\EmailVerificationService';
	if (class_exists($emailVerificationServiceClass)) {
		$emailVerificationGraceLabel = (string) $emailVerificationServiceClass::getGracePeriodHumanLabel();
	}
}

if ($isOwn && $profileOwnerId > 0) {
	try {
		$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$tableName = $db->replacePrefix('#__vigling_email_verifications');
		$db->setQuery('SHOW TABLES LIKE ' . $db->quote($tableName));
		if ($db->loadResult()) {
			$query = $db->getQuery(true)
				->select([$db->quoteName('status'), $db->quoteName('grace_until')])
				->from($db->quoteName('#__vigling_email_verifications'))
				->where($db->quoteName('user_id') . ' = ' . (int) $profileOwnerId)
				->setLimit(1);
			$db->setQuery($query);
			$row = $db->loadAssoc() ?: [];
			$emailVerificationStatus = isset($row['status']) ? (string) $row['status'] : '';
			$emailVerificationGraceUntil = isset($row['grace_until']) ? (string) $row['grace_until'] : '';
		}
	} catch (\Throwable $e) {
		$emailVerificationStatus = '';
		$emailVerificationGraceUntil = '';
	}
}
$showActivationTab = in_array($emailVerificationStatus, ['pending', 'blocked'], true);
$activationTabName = $profileIsClient ? 'profile-tab7' : 'profile-tab9';
$activationTabIndex = $profileIsClient ? '7' : '9';
$activationDeadlineLabel = '';
if ($emailVerificationGraceUntil !== '') {
	$graceDate = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $emailVerificationGraceUntil, new \DateTimeZone('UTC'));
	$activationDeadlineLabel = $graceDate instanceof \DateTimeImmutable
		? $graceDate->format('d.m.Y')
		: $emailVerificationGraceUntil;
}
$activationTabLabel = 'Активировать аккаунт';
if ($emailVerificationStatus === 'blocked') {
	$activationTabLabel = 'Аккаунт заблокирован';
} elseif ($emailVerificationStatus === 'pending' && $activationDeadlineLabel !== '') {
	$activationTabLabel = 'Активировать до ' . $activationDeadlineLabel;
}
$lkHeaderOpenZapisi = false;
$lkDefaultPanel = 'profile-tab11';
$lkTabWidth = '100%';
$lkProfileEditUrl = '';
$lkZapisiUrl = '';
if ($isOwn) {
	$lkHeaderOpenZapisi = in_array(Factory::getApplication()->getInput()->getCmd('zapisi', ''), ['day', 'week', 'month'], true);
	$lkDefaultPanel = 'profile-tab11';
	if ($showActivationTab && !$lkHeaderOpenZapisi) {
		$lkDefaultPanel = $activationTabName;
	}
	$lkProfileEditUrl = Route::_('index.php?option=com_users&task=profile.edit&user_id=' . $profileOwnerId);
	if (!class_exists(\Viglin\Component\Orders\Site\Helper\AppointmentsHelper::class, false)) {
		require_once JPATH_SITE . '/components/com_orders/src/Helper/AppointmentsHelper.php';
	}
	$lkZapisiUrl = \Viglin\Component\Orders\Site\Helper\AppointmentsHelper::profileUrl(['zapisi' => 'day']);
}
$lkDefaultTab = $lkDefaultPanel;
$lkProfileTabsNavHtml = '';
if ($isOwn) {
	$lkTabs = [];
	if ($showActivationTab && $emailVerificationStatus === 'blocked') {
		$lkTabs[] = [
			'index' => $activationTabIndex,
			'link' => $activationTabName,
			'label' => $activationTabLabel,
			'activation' => true,
		];
	}
	$lkTabs[] = [
		'external' => true,
		'href' => $lkProfileEditUrl,
		'label' => 'Настройки профиля',
		'icon' => 'jsn-icon jsn-icon-cog',
	];
	$lkTabs[] = [
		'index' => '11',
		'link' => 'profile-tab11',
		'label' => 'Записи',
		'icon' => 'jsn-icon jsn-icon-calendar',
	];
	$lkTabs[] = [
		'index' => $profileIsClient ? '5' : '7',
		'link' => $lkNotifyTabLink,
		'label' => 'Уведомления',
	];
	$lkTabs[] = [
		'index' => '10',
		'link' => 'profile-tab10',
		'label' => 'Избранное',
		'icon' => 'fa fa-star',
	];
	if ($showMasterPublicCard) {
		$lkTabs[] = ['index' => '3', 'link' => 'profile-tab3', 'label' => 'Услуги'];
	}
	if ($showActivationTab && $emailVerificationStatus !== 'blocked') {
		$lkTabs[] = [
			'index' => $activationTabIndex,
			'link' => $activationTabName,
			'label' => $activationTabLabel,
			'activation' => true,
		];
	}
	$lkTabLast = count($lkTabs) - 1;
	$lkTabWidth = rtrim(rtrim(number_format(100 / max(1, count($lkTabs)), 4, '.', ''), '0'), '.') . '%';
	ob_start();
	?>
				<ul id="jsn-profile-tabs" class="z-tabs-nav z-tabs-desktop">
					<?php
					foreach ($lkTabs as $lkTabPos => $lkTab) :
						$lkTabClass = 'z-tab';
						if ($lkTabPos === 0) {
							$lkTabClass .= ' z-first';
						}
						if ($lkTabPos === $lkTabLast) {
							$lkTabClass .= ' z-last';
						}
						if (!empty($lkTab['external'])) {
							$lkTabClass .= ' z-tab--external';
						} elseif ($lkDefaultTab === ($lkTab['link'] ?? '')) {
							$lkTabClass .= ' z-active';
						}
						if (!empty($lkTab['activation'])) {
							$lkTabClass .= ' z-tab-activation';
						}
						if (!empty($lkTab['external'])) :
					?>
					<li class="<?php echo $lkTabClass; ?>" style="width: <?php echo $lkTabWidth; ?>;"><a class="z-link" href="<?php echo $this->escape($lkTab['href']); ?>"><?php if (!empty($lkTab['icon'])) : ?><i class="<?php echo $this->escape($lkTab['icon']); ?>" aria-hidden="true"></i><?php endif; ?><?php echo $this->escape($lkTab['label']); ?><span></span></a></li>
					<?php else : ?>
					<?php
						$lkTabHref = '#';
						if (($lkTab['link'] ?? '') === 'profile-tab11' && $lkZapisiUrl !== '') {
							$lkTabHref = $lkZapisiUrl;
						}
					?>
					<li data-index="<?php echo $this->escape($lkTab['index']); ?>" data-link="<?php echo $this->escape($lkTab['link']); ?>" class="<?php echo $lkTabClass; ?>" style="width: <?php echo $lkTabWidth; ?>;"><a class="z-link" href="<?php echo $this->escape($lkTabHref); ?>"><?php if (!empty($lkTab['icon'])) : ?><i class="<?php echo $this->escape($lkTab['icon']); ?>" aria-hidden="true"></i><?php endif; ?><?php echo $this->escape($lkTab['label']); ?><?php if ($lkTab['link'] === $lkNotifyTabLink) : ?><span class="lk-notify-badge" id="lk-notify-badge" style="display:none;" aria-hidden="true">0</span><?php endif; ?><span></span></a></li>
					<?php
						endif;
					endforeach;
					?>
				</ul>
	<?php
	$lkProfileTabsNavHtml = trim((string) ob_get_clean());
}
$defaultImg = Uri::root() . 'templates/ryba/images/master.png';
if (!is_file(JPATH_ROOT . '/templates/ryba/images/master.png')) {
	$defaultImg = Uri::root() . 'components/com_jsn/assets/img/default.jpg';
}

$decodeScalar = static function (string $raw): string {
	$raw = trim($raw);
	if ($raw === '') {
		return '';
	}
	$decoded = json_decode($raw, true);
	if (is_string($decoded)) {
		return trim($decoded);
	}
	return $raw;
};

$resolvePortfolioImage = static function (string $rawValue): string {
	$rawValue = trim($rawValue);
	if ($rawValue === '' || strtolower($rawValue) === 'true') {
		return '';
	}
	$decoded = json_decode($rawValue, true);
	if (is_string($decoded)) {
		$rawValue = trim($decoded);
	}
	if ($rawValue === '') {
		return '';
	}
	if (strpos($rawValue, 'http://') === 0 || strpos($rawValue, 'https://') === 0) {
		return $rawValue;
	}
	$clean = str_replace('\\', '/', ltrim($rawValue, '/'));
	if (strpos($clean, 'images/') === 0) {
		return rtrim(Uri::root(), '/') . '/' . $clean;
	}
	if (strpos($clean, 'portfolio/') === 0) {
		return rtrim(Uri::root(), '/') . '/images/' . $clean;
	}
	if (preg_match('/^portfolio_field/i', $clean)) {
		return rtrim(Uri::root(), '/') . '/images/portfolio/' . $clean;
	}
	return rtrim(Uri::root(), '/') . '/images/portfolio/' . $clean;
};

$portfolioImages = [];
if ($portfolioField && isset($portfolioField->rawvalue) && is_scalar($portfolioField->rawvalue)) {
	$rawPortfolio = (string) $portfolioField->rawvalue;
	$decodedPortfolio = json_decode($rawPortfolio, true);
	$candidates = [];
	if (is_array($decodedPortfolio)) {
		$iter = new RecursiveIteratorIterator(new RecursiveArrayIterator($decodedPortfolio));
		foreach ($iter as $item) {
			if (is_scalar($item)) {
				$candidates[] = (string) $item;
			}
		}
	} else {
		$candidates[] = $rawPortfolio;
	}
	foreach ($candidates as $candidate) {
		$url = $resolvePortfolioImage($candidate);
		if ($url !== '') {
			$portfolioImages[] = $url;
		}
	}
}
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
	$vgImageHelperFile = JPATH_PLUGINS . '/user/vigling/src/Helper/ImageUploadHelper.php';
	if (is_file($vgImageHelperFile)) {
		require_once $vgImageHelperFile;
	}
}
$portfolioImages = array_values(array_unique($portfolioImages));
$portfolioSlides = [];
if (class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class, false)) {
	foreach ($portfolioImages as $url) {
		$full = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::webUrl($url, false);
		$thumb = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::webUrl($url, true);
		if ($full === '' && $thumb === '') {
			continue;
		}
		$portfolioSlides[] = [
			'full' => $full !== '' ? $full : $thumb,
			'thumb' => $thumb !== '' ? $thumb : $full,
		];
	}
} else {
	foreach ($portfolioImages as $url) {
		$portfolioSlides[] = [
			'full' => $url,
			'thumb' => $url,
		];
	}
}
$portfolioImages = $portfolioSlides;

$specialtyRaw = '';
if (!empty($this->data->jcfields)) {
	foreach ($this->data->jcfields as $f) {
		if (!isset($f->name) || $f->name !== 'vyberite_spetsialnos') {
			continue;
		}
		$raw = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
		if (is_scalar($raw)) {
			$specialtyRaw = trim((string) $raw);
		}
		break;
	}
}
if ($specialtyRaw === '') {
	$fieldsFallback = \Joomla\Component\Fields\Administrator\Helper\FieldsHelper::getFields('com_users.user', $this->data, true);
	foreach ($fieldsFallback as $f) {
		if (!isset($f->name) || $f->name !== 'vyberite_spetsialnos') {
			continue;
		}
		$raw = isset($f->rawvalue) ? $f->rawvalue : (isset($f->value) ? $f->value : '');
		if (is_scalar($raw)) {
			$specialtyRaw = trim((string) $raw);
		}
		break;
	}
}
$selectedSpecialtyIds = [];
if ($specialtyRaw !== '') {
	$decodedSpecialty = json_decode($specialtyRaw, true);
	if (is_array($decodedSpecialty)) {
		foreach ($decodedSpecialty as $item) {
			if (is_scalar($item)) {
				$id = (int) $item;
				if ($id > 0) {
					$selectedSpecialtyIds[] = $id;
				}
			}
		}
	} elseif (strpos($specialtyRaw, ',') !== false) {
		foreach (explode(',', $specialtyRaw) as $item) {
			$id = (int) trim((string) $item);
			if ($id > 0) {
				$selectedSpecialtyIds[] = $id;
			}
		}
	} else {
		$id = (int) $specialtyRaw;
		if ($id > 0) {
			$selectedSpecialtyIds[] = $id;
		}
	}
}
$selectedSpecialtyIds = array_values(array_unique($selectedSpecialtyIds));

$specialityList = [];
if ($selectedSpecialtyIds !== []) {
	try {
		$db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$query = $db->getQuery(true)
			->select($db->quoteName(['id', 'title']))
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
			->where($db->quoteName('published') . ' = 1')
			->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $selectedSpecialtyIds)) . ')');
		$db->setQuery($query);
		$rows = $db->loadAssocList() ?: [];
		$titleById = [];
		foreach ($rows as $row) {
			$id = (int) ($row['id'] ?? 0);
			$title = trim((string) ($row['title'] ?? ''));
			if ($id > 0 && $title !== '') {
				$titleById[$id] = $title;
			}
		}
		foreach ($selectedSpecialtyIds as $id) {
			if (isset($titleById[$id])) {
				$specialityList[] = $titleById[$id];
			}
		}
	} catch (\Throwable $e) {
		$specialityList = [];
	}
}
if ($specialityList === [] && $specialityText !== '' && $specialityText !== Text::_('COM_USERS_PROFILE_VALUE_NOT_FOUND')) {
	$specialityList = array_values(array_filter(array_map('trim', explode(',', $specialityText))));
}

$lkFavorites = [];
if ($isOwn && $profileOwnerId > 0) {
	try {
		$favHelperFile = JPATH_PLUGINS . '/ajax/quickauth/src/Helper/FavoritesHelper.php';
		if (is_file($favHelperFile) && !class_exists(\Viglin\Plugin\Ajax\Quickauth\Helper\FavoritesHelper::class, false)) {
			require_once $favHelperFile;
		}
		if (class_exists(\Viglin\Plugin\Ajax\Quickauth\Helper\FavoritesHelper::class)) {
			$favDb = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
			$lkFavorites = \Viglin\Plugin\Ajax\Quickauth\Helper\FavoritesHelper::listForUser($favDb, $profileOwnerId);
		}
	} catch (\Throwable $e) {
		$lkFavorites = [];
	}
}
$this->lkFavorites = $lkFavorites;
$this->lkFavoritesAjax = Route::_('index.php?option=com_ajax&group=ajax&plugin=quickauth&format=json', false);
$this->lkFavoritesTokenName = $pushnotifyTokenName;
$this->lkFavoritesTokenValue = $pushnotifyTokenValue;

$lkPublicCatalogHtml = '';
$lkPublicTailHtml = '';
if ($showMasterPublicCard) {
	$this->lkEmbed = true;
	unset($this->lkPublicMode);
	ob_start();
	echo $this->loadTemplate('public');
	$lkPublicHtml = (string) ob_get_clean();
	$catalogBegin = '<!-- vigling-lk-catalog-begin -->';
	$tailBegin = '<!-- vigling-lk-public-tail -->';
	$bPos = strpos($lkPublicHtml, $catalogBegin);
	$tPos = strpos($lkPublicHtml, $tailBegin);
	if ($bPos !== false && $tPos !== false && $tPos > $bPos) {
		$lkPublicCatalogHtml = '<div class="rd-pf-layout rd-pf-layout--lk-catalog">'
			. substr($lkPublicHtml, $bPos + strlen($catalogBegin), $tPos - $bPos - strlen($catalogBegin))
			. '</div>';
		$lkPublicTailHtml = substr($lkPublicHtml, $tPos);
	} else {
		$lkPublicTailHtml = $lkPublicHtml;
	}
}

$lkNotifyFlyoutHtml = '';
if ($isOwn) {
	ob_start();
	?>
	<div id="lk-notify-flyout" class="lk-notify-flyout" hidden>
		<div class="lk-notify-wrap lk-notify-wrap--flyout">
			<div class="push-notify-block lk-notify-push-menu">
				<div class="push-notify-row push-notify-row-status">
					<label class="push-notify-switch" title="Включить/выключить уведомления">
						<input type="checkbox" id="pushnotify-toggle-input">
						<span class="push-notify-slider"></span>
					</label>
					<span id="pushnotify-status">—</span>
				</div>
				<p class="push-notify-hint"><strong>Если вы не получаете PUSH-уведомления, выключите их и включите снова.</strong></p>
			</div>
		</div>
		<div class="lk-notify-dropdown lk-notify-dropdown--flyout" id="lk-notify-dropdown">
			<div class="lk-notify-header">
				<span>Уведомления</span>
				<button type="button" class="btn btn-xs btn-default" id="lk-notify-read-all" style="display:none;">Прочитать все</button>
			</div>
			<div class="lk-notify-list" id="lk-notify-list"></div>
			<div class="lk-notify-more-wrap" id="lk-notify-more-wrap" style="display:none;">
				<button type="button" class="btn btn-xs btn-default lk-notify-more-btn" id="lk-notify-more">Ещё</button>
			</div>
			<div class="lk-notify-empty" id="lk-notify-empty" style="display:none;">Нет уведомлений</div>
			<div class="lk-notify-loading" id="lk-notify-loading" style="display:none;">Загрузка…</div>
		</div>
	</div>
	<?php
	$lkNotifyFlyoutHtml = (string) ob_get_clean();
}
?>
<style>
.view_profile-tabs #jsn-profile-tabs a.z-link { position: relative; }
#jsn-profile-tabs > li.z-tab--external > a.z-link .jsn-icon,
#jsn-profile-tabs > li.z-tab--external > a.z-link .fa,
#jsn-profile-tabs > li.z-tab > a.z-link .jsn-icon,
#jsn-profile-tabs > li.z-tab > a.z-link .fa { margin-right: 4px; }
#easyprofile.view_profile .view_profile-header .jsn-p-opt--empty { display: none; }
#easyprofile.view_profile .view_profile-header .jsn-p-opt--lk-nav {
  flex: 1 1 100%;
  width: 100%;
  min-width: 0;
  max-width: 100%;
  align-items: flex-start;
  justify-content: flex-start;
  margin-top: 12px;
}
#easyprofile.view_profile .view_profile-header .jsn-p-opt--lk-nav #jsn-profile-tabs {
  width: 100%;
  margin: 0;
}
@media (max-width: 480px) {
  #easyprofile.view_profile .view_profile-header .jsn-p-opt--lk-nav {
    flex: 1 1 100%;
    width: 100%;
    margin-left: 0;
    margin-top: 12px;
    display: flex;
    flex-direction: column;
  }
}
#easyprofile.view_profile .lk-appointments-heading-slot {
  margin: 0 0 12px;
}
#easyprofile.view_profile .lk-appointments-heading-slot .appointments-day-heading {
  margin: 0;
}
#easyprofile.view_profile .lk-notify-flyout {
  margin: 0 0 16px;
}
#easyprofile.view_profile .lk-notify-flyout[hidden] {
  display: none !important;
}
#easyprofile.view_profile .lk-notify-flyout {
  background: transparent;
}
#easyprofile.view_profile .lk-notify-dropdown--flyout {
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 2px 14px rgba(0, 0, 0, .09);
  overflow: hidden;
}
#easyprofile.view_profile .lk-notify-wrap--flyout .lk-notify-push-menu,
#easyprofile.view_profile .lk-notify-dropdown--flyout {
  background: #fff !important;
}
@media (max-width: 1020px), (display-mode: standalone), (display-mode: minimal-ui) {
  #easyprofile.view_profile .lk-appointments-heading-slot:not([hidden]) {
    display: block;
  }
}
.lk-notify-badge { display: inline-flex; align-items: center; justify-content: center; margin-left: 6px; min-width: 20px; height: 20px; line-height: 1; padding: 0 5px; font-size: 12px; font-weight: 700; text-align: center; background: var(--rd-ink, #17150F); color: #fff; border-radius: 10px; vertical-align: middle; }
.lk-notify-item-read { color: #777; }
/* Gap between the last profile field ("Аккаунт подтвержден") and the public
   name matches reviews → about: 30px bottom + 40px top. */
#easyprofile.view_profile > .jsn-p > form.jsn-p-fields,
#easyprofile.view_profile > .jsn-p > .jsn-p-fields {
  margin-bottom: 0;
  padding-bottom: 0;
}
#easyprofile.view_profile .view_profile-public--embed {
  margin-top: 70px;
}
#content.view-profile .view_profile-public--embed .masters__big-info,
#content.view_profile .view_profile-public--embed .masters__big-info {
  padding-top: 0;
}
/* Own profile shows the editable fields in settings. The public summary
   (avatar, rating, portfolio, address, speciality, work form) stays off this page. */
#easyprofile.view_profile .jsn-p-avatar,
#easyprofile.view_profile .masters__big-img-cont,
#easyprofile.view_profile .masters__big-info-head-master,
#easyprofile.view_profile .masters__big-info-attr,
#easyprofile.view_profile .masters__gall-small,
#easyprofile.view_profile #bookmarkme {
  display: none !important;
}
#easyprofile.view_profile .view_profile-header .jsn-p-title {
  margin-left: 0;
}
#easyprofile.view_profile .masters__big-info {
  float: none !important;
  width: 100% !important;
  max-width: none !important;
  margin: 0 !important;
  padding: 0 !important;
}
#easyprofile.view_profile .masters__big-info-head h3,
#easyprofile.view_profile .h3biginfo {
  float: none;
  margin-left: 0;
  margin-top: 0;
}
</style>
<div id="easyprofile" class="view_profile">
	<div class="jsn-p">
		<div class="view_profile-header">
			<div class="jsn-p-top jsn-p-top-a">
				<div class="jsn-p-title">
					<h3><?php echo $this->escape($displayName); ?></h3>
					<span class="jsn-p-role"><?php echo $this->escape($roleLabel); ?></span>
				</div>
				<div class="jsn-p-before-fields"></div>
			</div>
			<?php if ($isOwn && $lkProfileTabsNavHtml !== '') : ?>
			<div class="jsn-p-opt jsn-p-opt--lk-nav">
				<?php echo $lkProfileTabsNavHtml; ?>
			</div>
			<?php elseif (!$isOwn) : ?>
			<div class="jsn-p-opt">
				<button type="button" class="btn btn-xs btn-primary" id="lk-booking-toggle" aria-expanded="false">
					Записаться
				</button>
			</div>
			<?php endif; ?>
		</div>
		<?php if ($isOwn) : ?>
		<div id="lk-appointments-heading-slot" class="lk-appointments-heading-slot" hidden></div>
		<?php echo $lkNotifyFlyoutHtml; ?>
		<?php endif; ?>
		<?php if (!$isOwn && (int) $this->data->id > 0) : ?>
		<div id="lk-booking-block" class="view_profile-booking" style="display:none;">
			<form id="lk-booking-form" class="form-horizontal">
				<div class="form-group">
					<label class="control-label">Дата и время начала записи</label>
					<div class="controls lk-booking-datetime">
						<input type="date" name="booking_date" id="lk-booking-date" required class="form-control">
						<input type="time" name="booking_time" id="lk-booking-time" required class="form-control lk-booking-time-start">
					</div>
				</div>
				<?php if (!empty($masterServicesList)) : ?>
				<div class="form-group">
					<label class="control-label">Услуга</label>
					<div class="controls">
						<select name="service_id" id="lk-booking-service" class="form-control" required>
							<option value="">— выбрать —</option>
							<?php foreach ($masterServicesList as $sid => $title) : ?>
								<option value="<?php echo $this->escape($sid); ?>" data-name="<?php echo $this->escape($title); ?>"><?php echo $this->escape($title); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<?php else : ?>
				<div class="form-group">
					<label class="control-label">Услуга</label>
					<div class="controls">
						<input type="text" name="service_name" id="lk-booking-service-name" class="form-control" placeholder="Название услуги" required>
					</div>
				</div>
				<?php endif; ?>
				<div class="form-group">
					<label class="control-label">Комментарий</label>
					<div class="controls">
						<textarea name="note" id="lk-booking-note" class="form-control" rows="2" placeholder="Необязательно"></textarea>
					</div>
				</div>
				<div class="form-group">
					<div class="controls">
						<button type="submit" class="btn btn-primary" id="lk-booking-submit">Отправить запись</button>
						<span id="lk-booking-msg" class="lk-booking-msg"></span>
					</div>
				</div>
				<input type="hidden" name="master_id" value="<?php echo (int) $this->data->id; ?>">
				<input type="hidden" name="duration_min" value="60">
				<input type="hidden" name="time" id="lk-booking-time-combined" value="">
				<input type="hidden" name="service_name" id="lk-booking-service-name-hidden" value="">
				<input type="hidden" name="<?php echo $this->escape($pushnotifyTokenName); ?>" value="<?php echo $this->escape($pushnotifyTokenName); ?>">
			</form>
		</div>
		<?php endif; ?>
		<div class="jsn-p-fields">
			<div id="jsn-form" class="hover clean mini flat z-icons-light z-shadows z-spaced z-tabs horizontal top-compact top view_profile-tabs" data-lk-default-panel="<?php echo $this->escape($lkDefaultPanel); ?>">
				<ul class="z-tabs-nav z-tabs-mobile" style="display: none;"><li><a class="z-link" style="text-align: left;"><span class="z-title">Профиль</span><span class="z-arrow"></span></a></li></ul>
				<i class="z-dropdown-arrow"></i>
				<div class="z-container" id="lk-tab-panels">
					<?php echo $this->loadTemplate('appointments'); ?>
					<?php if ($isOwn) : ?>
						<?php echo $this->loadTemplate('favorites'); ?>
					<?php endif; ?>
					<?php if ($showMasterPublicCard) : ?>
					<div class="z-content" data-index="3" data-name="profile-tab3" style="display: none;">
						<div class="z-content-inner">
							<fieldset id="jsn_services" class="jsn-form-fieldset" data-index="3" data-name="profile-tab3">
								<legend style="display: none;">Услуги</legend>
								<?php echo $lkPublicCatalogHtml; ?>
							</fieldset>
						</div>
					</div>
					<?php endif; ?>
					<?php if (!$profileIsClient) : ?>
						<div class="z-content" data-index="7" data-name="profile-tab7" style="display: none;">
							<div class="z-content-inner">
							<fieldset id="jsn_notify" class="jsn-form-fieldset" data-index="7" data-name="profile-tab7">
								<legend style="display: none;">Уведомления</legend>
								<?php if ($isOwn) : ?>
								<p class="lk-notify-panel-hint">Список уведомлений и настройки Push открываются по кнопке «Уведомления» в меню выше.</p>
								<?php else : ?>
								<span>—</span>
								<?php endif; ?>
							</fieldset>
							</div>
						</div>
					<?php endif; ?>
					<?php if ($profileIsClient) : ?>
					<div class="z-content" data-index="5" data-name="profile-tab5" style="display: none;">
						<div class="z-content-inner">
							<fieldset id="jsn_notify" class="jsn-form-fieldset" data-index="5" data-name="profile-tab5">
								<legend style="display: none;">Уведомления</legend>
								<?php if ($isOwn) : ?>
								<p class="lk-notify-panel-hint">Список уведомлений и настройки Push открываются по кнопке «Уведомления» в меню выше.</p>
								<?php else : ?>
								<span>—</span>
								<?php endif; ?>
							</fieldset>
						</div>
					</div>
					<?php endif; ?>
					<?php if ($showActivationTab) : ?>
					<div class="z-content" data-index="<?php echo $this->escape($activationTabIndex); ?>" data-name="<?php echo $this->escape($activationTabName); ?>" style="display: none;">
						<div class="z-content-inner">
							<fieldset id="jsn_activate" class="jsn-form-fieldset" data-index="<?php echo $this->escape($activationTabIndex); ?>" data-name="<?php echo $this->escape($activationTabName); ?>">
								<legend style="display: none;">Активировать аккаунт</legend>
								<dl class="dl-horizontal">
									<dt>Статус</dt>
									<dd>
										<?php if ($emailVerificationStatus === 'verified') : ?>
											Аккаунт подтвержден ✓
										<?php elseif ($emailVerificationStatus === 'pending') : ?>
											Аккаунт не активирован. У вас есть <?php echo $this->escape($emailVerificationGraceLabel); ?> на активацию. Проверьте почту и папку «Спам».
									<?php elseif ($emailVerificationStatus === 'blocked') : ?>
											Аккаунт временно заблокирован, так как вы его не активировали. Проверьте почту и папку «Спам».
										<?php else : ?>
											Для этого аккаунта подтверждение email не требуется.
										<?php endif; ?>
									</dd>
									<?php if ($emailVerificationGraceUntil !== '') : ?>
									<dt>Активировать до</dt>
									<dd><?php echo $this->escape($emailVerificationGraceUntil); ?> (UTC)</dd>
									<?php endif; ?>
								</dl>
								<?php if ($emailVerificationStatus === 'pending' || $emailVerificationStatus === 'blocked') : ?>
								<div class="lk-email-activation-actions">
									<input type="hidden" id="lk-email-resend-token-name" value="<?php echo $this->escape($pushnotifyTokenName); ?>">
									<input type="hidden" id="lk-email-resend-token-value" value="<?php echo $this->escape($pushnotifyTokenValue); ?>">
									<input type="hidden" id="lk-email-resend-email" value="<?php echo $this->escape((string) ($this->data->email ?? '')); ?>">
									<button type="button" id="lk-email-resend-btn" class="btn btn-xs btn-primary">Отправить письмо подтверждения еще раз</button>
									<span id="lk-email-resend-msg" style="margin-left:10px;"></span>
								</div>
								<?php endif; ?>
							</fieldset>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php if ($showMasterPublicCard && $lkPublicTailHtml !== '') : ?>
			<?php echo $lkPublicTailHtml; ?>
		<?php endif; ?>
		<?php if (!$showMasterPublicCard && $profileIsMaster) : ?>
		<div class="jsn-p-bottom">
			<div class="jsn-p-after-fields"></div>
		</div>
		<div style="display:none;" id="del-images">
			<div>
				<h3>Вы действительно желаете удалить</h3>
				<div class="del-img">
					<img src="/" alt="">
				</div>
				<div class="del-but d-flex jsn-p">
					<input type="button" class="btn btn-xs btn-default goDel" value="Да" data-url="">
					<input type="button" class="btn btn-xs btn-default" value="Нет" onclick="jQuery.fancybox.close();">
				</div>
			</div>
		</div>
	</div>
	<div class="masters__big-img-cont col-md-6">
		<div class="arrows_master-slider">
			<button type="button" class="my-slick-prev slick-arrow"><i class="fa fa-angle-left" aria-hidden="true"></i></button>
			<button type="button" class="my-slick-next slick-arrow"><i class="fa fa-angle-right" aria-hidden="true"></i></button>
		</div>
		<div class="masters__big-img">
			<div style="background-image: url('<?php echo $avatarUrl ? $this->escape($avatarUrl) : $defaultImg; ?>'); width: 100%; display: inline-block;" class="masters__big-img-item"></div>
		</div>
	</div>
	<div class="masters__big-info col-md-6">
		<div class="masters__big-info-head">
			<div class="masters__big-info-head-master" style="background-image: url('<?php echo $avatarUrl ? $this->escape($avatarUrl) : $defaultImg; ?>'); background-size: cover;">
				<span class="masters__big-info-head-master-online"></span>
			</div>
			<h3 class="h3biginfo"><?php echo $this->escape($displayName); ?></h3>
			<a id="bookmarkme" href="#" data-id="<?php echo (int) $this->data->id; ?>" title="Добавить в избранное"></a>
			<div class="clearFloat"></div>
		</div>
		<div class="masters__big-info-attr">
			<h3 class="h3biginfo1"><?php echo $this->escape($displayName); ?></h3>
			<div class="masters__attr-left">
				<span class="attr_left1"></span>
				<span class="attr_left2"><i class="fa fa-map-marker" aria-hidden="true"></i></span>
				<span class="attr_left3">Форма работы: <b>Салон</b></span>
			</div>
			<div class="masters__attr-right">
				<span class="attr-rating">4.5</span>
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
		<div class="masters__gall-small">
			<span class="masters__gall-small-count"><i>Еще 0<br> фотографий</i></span>
			<div class="masters__small-img">
				<div style="background-image: url('<?php echo $avatarUrl ? $this->escape($avatarUrl) : $defaultImg; ?>'); width: 100%; display: inline-block;" class="masters__small-img-item"></div>
			</div>
			<div class="clearFloat"></div>
		</div>
	</div>
	<div class="clearFloat"></div>
</div>
<?php else : ?>
	</div>
</div>
<?php endif; ?>
<style>
.view_profile-tabs .appointments-page { padding-top: 4px; }
.view_profile-tabs .appointments-page .appointments-toolbar h1 { font-size: 22px; }
.view_profile-tabs .z-container { position: relative; min-height: 1px; }
.view_profile-tabs .z-container .z-content { position: relative !important; transition: opacity 0.25s ease-out; }
.view_profile-tabs .z-container .z-content.z-tab-animating { position: absolute !important; top: 0; left: 0; right: 0; width: 100%; box-sizing: border-box; }
.view_profile-tabs .lk-portfolio-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; }
.view_profile-tabs .lk-portfolio-item { display: block; cursor: pointer; }
.view_profile-tabs .lk-portfolio-item img { width: 100%; height: 140px; object-fit: cover; border-radius: 12px; border: 1px solid #ddd; }
.view_profile-tabs .service__item--readonly { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; padding: 10px 0; }
.view_profile-tabs .service__item--readonly .service-name { min-width: 260px; font-weight: 600; }
.view_profile-tabs .course__item--readonly {
	display: grid;
	grid-template-columns: repeat(2, minmax(220px, 1fr));
	gap: 10px 18px;
	align-items: start;
	width: 100%;
	max-width: 760px;
	padding: 14px 16px;
	border: 1px solid #eee;
	border-radius: 14px;
	background: #fff;
	box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
	box-sizing: border-box;
}
.view_profile-tabs .course__item--readonly .service-name,
.view_profile-tabs .course__item--readonly .course-description {
	grid-column: 1 / -1;
	min-width: 0;
}
.view_profile-tabs .course__item--readonly span {
	min-width: 0;
	word-break: break-word;
}
.view_profile-tabs .course__item--readonly label {
	margin-right: 4px;
	font-weight: 600;
}
.view_profile-services .accordionItemContent { display: block !important; max-height: none !important; opacity: 1 !important; overflow: visible !important; }
.view_profile-services .accordionItemHeading { cursor: default !important; }
.view_profile-services .accordionItemHeading:after { display: none !important; content: none !important; }
.view_profile-services { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #e0e0e0; }
.view_profile-services .profile-services-block { margin-bottom: 1.5rem; }
.view_profile-services .profile-services-block:last-child { margin-bottom: 0; }
.view_profile-services .profile-services-title { margin: 0 0 0.75rem; font-size: 1.1rem; font-weight: 600; color: #333; }
.view_profile-services .profile-services-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem; }
.view_profile-services .profile-services-card { background: #fff; border-radius: 12px; border: 1px solid #DDE1EA; overflow: hidden; box-shadow: 0 4px 16px rgba(23, 25, 40, 0.06); }
.view_profile-services .profile-services-card__head { padding: 0.6rem 0.9rem; font-weight: 700; font-size: 0.95rem; background: #F9CE54; color: #17150F; }
.view_profile-services .profile-services-card__list { margin: 0; padding: 0.5rem 0.9rem 0.75rem; list-style: none; font-size: 0.9rem; line-height: 1.5; color: #212529; }
.view_profile-services .profile-services-card__list li { padding: 0.25rem 0; border-bottom: 1px solid #eee; }
.view_profile-services .profile-services-card__list li:last-child { border-bottom: none; }
.view_profile-services .profile-services-block--stocks .profile-services-card { border-color: #DDE1EA; }
.view_profile-services .profile-services-block--stocks .profile-services-card__head { background: #F9CE54; color: #17150F; }
.push-notify-switch { position: relative; display: inline-block; width: 44px; height: 24px; margin: 0 10px 0 0; vertical-align: middle; flex-shrink: 0; }
.push-notify-switch input { opacity: 0; width: 0; height: 0; position: absolute; }
.push-notify-slider { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: #ccc; border-radius: 24px; transition: background 0.2s; cursor: pointer; }
.push-notify-slider:before { content: ''; position: absolute; height: 18px; width: 18px; left: 3px; bottom: 3px; background: #fff; border-radius: 50%; transition: transform 0.2s; box-shadow: 0 1px 3px rgba(0,0,0,.25); }
.push-notify-switch input:checked + .push-notify-slider { background: #5cb85c; }
.push-notify-switch input:checked + .push-notify-slider:before { transform: translateX(20px); }
.push-notify-switch input:disabled + .push-notify-slider { opacity: 0.6; cursor: not-allowed; }
.push-notify-row-status { display: flex; align-items: center; gap: 4px; }
.push-notify-hint { margin: 10px 0 0; font-size: 14px; line-height: 1.4; color: #222; }
.lk-notify-wrap--flyout { margin: 0 0 12px; }
.lk-notify-wrap--flyout .lk-notify-push-menu { min-width: 0; }
.lk-notify-panel-hint { margin: 0; color: #666; font-size: 14px; line-height: 1.45; }
.lk-notify-dropdown--flyout .lk-notify-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	padding: 12px 16px;
	border-bottom: 1px solid #eee;
}
.lk-notify-dropdown--flyout .lk-notify-header #lk-notify-read-all {
	flex: 0 0 auto;
	white-space: nowrap;
}
.lk-notify-more-wrap {
	padding: 10px 16px 14px;
	text-align: center;
	border-top: 1px solid #eee;
}
.lk-notify-more-btn { min-width: 120px; }
.lk-notify-empty, .lk-notify-loading { padding: 16px; color: #888; text-align: center; }
.view_profile-tabs .rd-pf-layout--lk-catalog { margin-top: 4px; }
.view_profile-tabs .rd-pf-layout--lk-catalog .master__services--fullbleed {
	margin-left: 0;
	margin-right: 0;
	width: 100%;
}
#jsn-profile-tabs > li.z-tab-activation .z-link { white-space: normal; line-height: 1.2; }
@media (max-width: 576px) {
	.view_profile-tabs .service__item--readonly,
	.view_profile-tabs .course__item--readonly {
		display: grid;
		grid-template-columns: 1fr;
		gap: 8px;
		width: 100%;
		max-width: 100%;
	}
	.view_profile-tabs .service__item--readonly .service-name {
		min-width: 0;
	}
	.view_profile-services .profile-services-grid { grid-template-columns: 1fr; gap: 0.75rem; }
	.view_profile-services .profile-services-card__head { padding: 0.5rem 0.75rem; font-size: 0.9rem; }
	.view_profile-services .profile-services-card__list { padding: 0.4rem 0.75rem 0.6rem; font-size: 0.85rem; }
}
</style>
<script>
(function(){
	function runLkProfileTabs() {
	var root = document.getElementById('easyprofile');
	if (!root || !root.classList.contains('view_profile')) return;
	var form = root.querySelector('#jsn-form');
	var tabsNav = root.querySelector('#jsn-profile-tabs');
	var panelsRoot = root.querySelector('#lk-tab-panels') || (form ? form.querySelector('.z-container') : null);
	if (!form || !tabsNav || !panelsRoot) return;
	var tabs = tabsNav.querySelectorAll('li.z-tab');
	if (!tabs.length) return;
	var notifyTabNames = { 'profile-tab5': true, 'profile-tab7': true };
	var notifyFlyout = document.getElementById('lk-notify-flyout');
	var notifyDropdown = document.getElementById('lk-notify-dropdown');
	var appointmentsHeadingSlot = document.getElementById('lk-appointments-heading-slot');
	var appointmentsHeadingHome = null;
	function panelByName(name) {
		if (!name) return null;
		if (name === 'profile-tab10') {
			var fav = document.getElementById('lk-tab-panel-favorites');
			if (fav) return fav;
		}
		var panel = panelsRoot.querySelector('.z-content[data-name="' + name + '"]');
		if (panel) return panel;
		return form.querySelector('.z-content[data-name="' + name + '"]');
	}
	function tabForName(name) {
		return name ? tabsNav.querySelector('li.z-tab[data-link="' + name + '"]') : null;
	}
	function allPanels() {
		var list = panelsRoot.querySelectorAll('.z-content[data-name]');
		if (list.length) return list;
		return form.querySelectorAll('.z-content[data-name]');
	}
	function fireTabShown(name) {
		if (!name) return;
		try {
			window.dispatchEvent(new CustomEvent('vigling:tab-shown', { detail: { name: name } }));
		} catch (err) {}
	}
	function maybeZapisiNotify(name) {
		if (name !== 'profile-tab11') return;
		if (window.PUSHNOTIFY_IS_MASTER !== true) return;
		if (!window.ViglingPushPrompt || typeof window.ViglingPushPrompt.show !== 'function') return;
		window.ViglingPushPrompt.show({ reason: 'clients_first_visit' });
	}
	var activeTab = null;
	function revealPanel(panel, tabLi) {
		if (!panel) return;
		allPanels().forEach(function(c) {
			var on = c === panel;
			c.style.display = on ? 'block' : 'none';
			c.classList.toggle('z-active', on);
			c.classList.remove('z-tab-animating');
			c.style.opacity = on ? '1' : '';
		});
		tabs.forEach(function(t) {
			t.classList.toggle('z-active', t === tabLi);
		});
		activeTab = tabLi || null;
	}
	function setNotifyFlyout(open) {
		if (!notifyFlyout) return;
		notifyFlyout.hidden = !open;
	}
	function isLkCompactViewport() {
		try {
			return window.matchMedia('(max-width: 1020px), (display-mode: standalone), (display-mode: minimal-ui)').matches;
		} catch (err) {
			return window.innerWidth <= 1020;
		}
	}
	function syncAppointmentsDayHeading() {
		var heading = document.querySelector('.appointments-page .appointments-day-heading');
		if (!heading || !appointmentsHeadingSlot) return;
		if (!appointmentsHeadingHome) {
			appointmentsHeadingHome = { parent: heading.parentNode, next: heading.nextSibling };
		}
		var zapisiPanel = panelByName('profile-tab11');
		var showInSlot = isLkCompactViewport() && zapisiPanel && zapisiPanel.style.display === 'block';
		if (showInSlot) {
			if (heading.parentNode !== appointmentsHeadingSlot) {
				appointmentsHeadingSlot.appendChild(heading);
			}
			appointmentsHeadingSlot.hidden = false;
		} else {
			if (appointmentsHeadingHome.parent && heading.parentNode !== appointmentsHeadingHome.parent) {
				appointmentsHeadingHome.parent.insertBefore(heading, appointmentsHeadingHome.next);
			}
			appointmentsHeadingSlot.hidden = true;
		}
	}
	function openTabByName(name) {
		if (!name) return;
		var panel = panelByName(name);
		if (!panel) return;
		if (!notifyTabNames[name]) {
			setNotifyFlyout(false);
		}
		revealPanel(panel, tabForName(name));
		fireTabShown(name);
		maybeZapisiNotify(name);
		syncAppointmentsDayHeading();
		if (notifyTabNames[name]) {
			setNotifyFlyout(true);
			return;
		}
		if (panel.scrollIntoView) {
			panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
		} else if (panelsRoot.scrollIntoView) {
			panelsRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}
	}
	window.ViglingLkOpenPanel = openTabByName;
	function showTab(tab, force) {
		if (!tab) return;
		var panel = panelByName(tab.getAttribute('data-link'));
		if (!panel) return;
		if (!force && tab === activeTab && panel.style.display === 'block') return;
		revealPanel(panel, tab);
		var tabName = tab.getAttribute('data-link');
		fireTabShown(tabName);
		if (tabName === 'profile-tab11') {
			maybeZapisiNotify('profile-tab11');
		}
		if (!notifyTabNames[tabName]) {
			setNotifyFlyout(false);
		}
		syncAppointmentsDayHeading();
	}
	var defaultPanelName = form.getAttribute('data-lk-default-panel') || 'profile-tab11';
	try {
		var params = new URLSearchParams(window.location.search);
		if (params.has('zapisi')) {
			defaultPanelName = 'profile-tab11';
		}
	} catch (e) {}
	var initTab = tabForName(defaultPanelName);
	var initPanel = panelByName(defaultPanelName);
	if (!initPanel) {
		initTab = tabsNav.querySelector('li.z-tab.z-active') || tabs[0];
		initPanel = initTab ? panelByName(initTab.getAttribute('data-link')) : null;
	}
	if (!initPanel) {
		initPanel = panelByName('profile-tab11');
		initTab = null;
		defaultPanelName = 'profile-tab11';
	}
	if (initPanel) {
		revealPanel(initPanel, initTab);
		fireTabShown(initPanel.getAttribute('data-name') || defaultPanelName);
		syncAppointmentsDayHeading();
		if (notifyTabNames[defaultPanelName]) {
			setNotifyFlyout(false);
		}
	}
	tabsNav.addEventListener('click', function(e) {
		var link = e.target && e.target.closest ? e.target.closest('a.z-link') : null;
		if (!link || !tabsNav.contains(link)) return;
		var tab = link.closest('li.z-tab');
		if (!tab || tab.classList.contains('z-tab--external')) return;
		var tabName = tab.getAttribute('data-link') || '';
		e.preventDefault();
		e.stopPropagation();
		if (notifyTabNames[tabName]) {
			var wasOpen = notifyFlyout && !notifyFlyout.hidden && tab === activeTab;
			showTab(tab, true);
			setNotifyFlyout(!wasOpen);
			return;
		}
		setNotifyFlyout(false);
		showTab(tab, true);
	});
	if (notifyDropdown) {
		notifyDropdown.addEventListener('click', function(ev) {
			ev.stopPropagation();
		});
	}
	document.addEventListener('click', function(ev) {
		if (notifyFlyout && !notifyFlyout.hidden && notifyFlyout.contains(ev.target)) {
			return;
		}
		if (tabsNav && ev.target && tabsNav.contains(ev.target)) {
			return;
		}
		setNotifyFlyout(false);
	});
	window.addEventListener('resize', syncAppointmentsDayHeading);
	window.addEventListener('vigling:tab-shown', syncAppointmentsDayHeading);
	root.addEventListener('click', function(e) {
		var el = e.target && e.target.closest ? e.target.closest('[data-open-tab]') : null;
		if (!el || !root.contains(el)) return;
		var name = el.getAttribute('data-open-tab');
		if (!name) return;
		e.preventDefault();
		openTabByName(name);
	});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', runLkProfileTabs);
	} else {
		runLkProfileTabs();
	}
})();
</script>
<script>
(function(){
	var resendBtn = document.getElementById('lk-email-resend-btn');
	var resendMsg = document.getElementById('lk-email-resend-msg');
	if (!resendBtn || !resendMsg) return;

	var tokenNameEl = document.getElementById('lk-email-resend-token-name');
	var tokenValueEl = document.getElementById('lk-email-resend-token-value');
	var emailEl = document.getElementById('lk-email-resend-email');
	var tokenName = tokenNameEl ? tokenNameEl.value : '';
	var tokenValue = tokenValueEl ? tokenValueEl.value : '1';
	var resendEmail = emailEl ? (emailEl.value || '').trim() : '';
	var endpoint = <?php echo json_encode(Route::_('index.php?option=com_ajax&group=ajax&plugin=quickauth&format=json', false)); ?>;
	var fallback = 'Не удалось выполнить повторную отправку. Попробуйте позже.';
	function normalizePayload(json) {
		if (!json || typeof json !== 'object') {
			return {};
		}
		if (Array.isArray(json.data)) {
			return json.data[0] || {};
		}
		if (json.data && typeof json.data === 'object') {
			return json.data;
		}
		if (json.success !== undefined || json.message !== undefined) {
			return json;
		}
		return {};
	}

	resendBtn.addEventListener('click', function(){
		resendBtn.disabled = true;
		resendMsg.textContent = '';
		var fd = new FormData();
		if (tokenName) fd.append(tokenName, tokenValue || '1');
		fd.append('action', 'resend_verification');
		if (resendEmail) fd.append('email', resendEmail);
		fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(json){
				var payload = normalizePayload(json);
				resendMsg.textContent = payload.message || fallback;
				resendMsg.style.color = (payload && payload.success) ? '#1b5e20' : '#b71c1c';
			})
			.catch(function(){
				resendMsg.textContent = fallback;
				resendMsg.style.color = '#b71c1c';
			})
			.finally(function(){
				resendBtn.disabled = false;
			});
	});
})();
</script>
<?php if ($isOwn && $emailVerificationStatus === 'pending' && $emailVerificationGraceUntil !== '') : ?>
<script>
(function(){
	var graceUtc = <?php echo json_encode($emailVerificationGraceUntil, JSON_UNESCAPED_UNICODE); ?>;
	if (!graceUtc) return;
	var expiresAt = Date.parse(graceUtc.replace(' ', 'T') + 'Z');
	if (!isFinite(expiresAt)) return;
	var delay = Math.max(1000, expiresAt - Date.now() + 1000);
	setTimeout(function(){
		window.location.reload();
	}, delay);
})();
</script>
<?php endif; ?>
<?php if (!$isOwn && (int) $this->data->id > 0) : ?>
<script>
(function(){
	var toggle = document.getElementById('lk-booking-toggle');
	var block = document.getElementById('lk-booking-block');
	var form = document.getElementById('lk-booking-form');
	var dateEl = document.getElementById('lk-booking-date');
	var timeEl = document.getElementById('lk-booking-time');
	if (!toggle || !block || !form) return;
	function setDefaultDateTime() {
		if (!dateEl || !timeEl) return;
		var now = new Date();
		var in30 = new Date(now.getTime() + 30 * 60 * 1000);
		var rounded = Math.ceil(in30.getMinutes() / 15) * 15;
		in30.setMinutes(rounded % 60);
		if (rounded >= 60) in30.setHours(in30.getHours() + 1);
		dateEl.value = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
		timeEl.value = String(in30.getHours()).padStart(2, '0') + ':' + String(in30.getMinutes()).padStart(2, '0');
	}
	toggle.addEventListener('click', function(){
		var open = block.style.display !== 'none';
		block.style.display = open ? 'none' : 'block';
		toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
		if (!open) setDefaultDateTime();
	});
	var isUserLoggedIn = <?php echo $user->id > 0 ? 'true' : 'false'; ?>;
	var pendingBookingData = null;
	var lkBookingAjaxUrl = <?php echo json_encode(Route::_('index.php?option=com_ajax&group=ajax&plugin=lkbooking&format=json', false)); ?>;
	var lkOwnProfileUrl = <?php echo json_encode(Route::_('index.php?option=com_users&view=profile', false)); ?>;

	window.LK_BOOKING = {
		ajaxUrl: lkBookingAjaxUrl,
		ownProfileUrl: lkOwnProfileUrl,
		submitPending: function(pendingData, formToken) {
			if (!pendingData || !dateEl || !timeEl || !form) return Promise.reject('no data');
			dateEl.value = pendingData.date || '';
			timeEl.value = pendingData.time || '';
			var serviceEl = document.getElementById('lk-booking-service');
			var serviceNameEl = document.getElementById('lk-booking-service-name');
			if (serviceEl && pendingData.serviceId) serviceEl.value = pendingData.serviceId;
			if (serviceNameEl && pendingData.serviceName) serviceNameEl.value = pendingData.serviceName;
			var timeCombinedEl = document.getElementById('lk-booking-time-combined');
			var serviceNameHiddenEl = document.getElementById('lk-booking-service-name-hidden');
			if (timeCombinedEl) timeCombinedEl.value = (pendingData.date || '') + ' ' + (pendingData.time || '');
			if (serviceNameHiddenEl) serviceNameHiddenEl.value = pendingData.serviceName || '';
			var localDate = new Date((pendingData.date || '') + 'T' + (pendingData.time || ''));
			var timeUtc = isNaN(localDate.getTime()) ? '' : localDate.toISOString();
			var fd = new FormData(form);
			if (formToken) fd.set(formToken, '1');
			if (timeUtc) fd.set('time_utc', timeUtc);
			try { fd.set('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone); } catch (e) {}
			return fetch(lkBookingAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(data){
					var res = (data.data && typeof data.data.success !== 'undefined') ? data.data : data;
					if (res && res.success) return;
					throw new Error(res && res.message ? res.message : 'Ошибка записи');
				});
		}
	};

	function getBookingFormData() {
		var serviceEl = document.getElementById('lk-booking-service');
		var serviceNameEl = document.getElementById('lk-booking-service-name');
		if (!dateEl || !timeEl) return null;
		var serviceName = '';
		var serviceId = '';
		if (serviceEl && serviceEl.selectedIndex > 0) {
			serviceName = serviceEl.options[serviceEl.selectedIndex].getAttribute('data-name') || serviceEl.options[serviceEl.selectedIndex].text;
			serviceId = serviceEl.value;
		} else if (serviceNameEl) {
			serviceName = serviceNameEl.value.trim();
		}
		if (!serviceName) return null;
		return {
			date: dateEl.value,
			time: timeEl.value,
			serviceName: serviceName,
			serviceId: serviceId
		};
	}

	function submitBookingForm() {
		var msgEl = document.getElementById('lk-booking-msg');
		var submitBtn = document.getElementById('lk-booking-submit');
		if (!dateEl || !timeEl || !msgEl || !submitBtn) return;

		var formData = getBookingFormData();
		if (!formData) {
			msgEl.textContent = 'Заполните все поля';
			msgEl.style.color = '#c00';
			return;
		}

		var localDate = new Date(formData.date + 'T' + formData.time);
		var timeUtc = isNaN(localDate.getTime()) ? '' : localDate.toISOString();
		var timeStr = formData.date + ' ' + formData.time;
		var timeCombinedEl = document.getElementById('lk-booking-time-combined');
		var serviceNameHiddenEl = document.getElementById('lk-booking-service-name-hidden');
		if (timeCombinedEl) timeCombinedEl.value = timeStr;
		if (serviceNameHiddenEl) serviceNameHiddenEl.value = formData.serviceName;

		var fd = new FormData(form);
		if (timeUtc) fd.set('time_utc', timeUtc);
		try { fd.set('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone); } catch (e) {}

		msgEl.textContent = '';
		submitBtn.disabled = true;
		fetch('<?php echo Route::_('index.php?option=com_ajax&group=ajax&plugin=lkbooking&format=json', false); ?>', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(data){
				var res = (data.data && typeof data.data.success !== 'undefined') ? data.data : data;
				if (res.success) {
					msgEl.textContent = res.message || 'Вы записались!';
					msgEl.style.color = '#0a0';
					msgEl.style.fontWeight = 'bold';
					form.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(function(el){ el.disabled = true; });
					submitBtn.style.display = 'none';
					sessionStorage.removeItem('lk_pending_booking');
					setTimeout(function(){
						window.location.href = '<?php echo Route::_('index.php?option=com_users&view=profile', false); ?>';
					}, 1500);
				} else {
					msgEl.textContent = res.message || 'Ошибка';
					msgEl.style.color = '#c00';
				}
			})
			.catch(function(){ msgEl.textContent = 'Ошибка запроса'; msgEl.style.color = '#c00'; })
			.finally(function(){ submitBtn.disabled = false; });
	}

	try {
		var savedData = sessionStorage.getItem('lk_pending_booking');
		if (savedData && isUserLoggedIn) {
			pendingBookingData = JSON.parse(savedData);
			if (pendingBookingData && pendingBookingData.masterId == <?php echo (int) $this->data->id; ?>) {
				dateEl.value = pendingBookingData.date || '';
				timeEl.value = pendingBookingData.time || '';
				var serviceEl = document.getElementById('lk-booking-service');
				var serviceNameEl = document.getElementById('lk-booking-service-name');
				if (serviceEl && pendingBookingData.serviceId) {
					serviceEl.value = pendingBookingData.serviceId;
				} else if (serviceNameEl && pendingBookingData.serviceName) {
					serviceNameEl.value = pendingBookingData.serviceName;
				}
				block.style.display = 'block';
				toggle.setAttribute('aria-expanded', 'true');
				setTimeout(function() {
					submitBookingForm();
				}, 500);
			}
		}
	} catch (e) {}

	form.addEventListener('submit', function(e){
		e.preventDefault();
		if (!isUserLoggedIn) {
			var formData = getBookingFormData();
			if (!formData) {
				document.getElementById('lk-booking-msg').textContent = 'Заполните все поля';
				document.getElementById('lk-booking-msg').style.color = '#c00';
				return;
			}
			formData.masterId = <?php echo (int) $this->data->id; ?>;
			try {
				sessionStorage.setItem('lk_pending_booking', JSON.stringify(formData));
			} catch (e) {}

			if (window.QuickAuth && typeof window.QuickAuth.show === 'function') {
				window.QuickAuth.show('', {
					title: 'Авторизуйтесь, чтобы записаться',
					callback: function(res) {
						var raw = null;
						try { raw = sessionStorage.getItem('lk_pending_booking'); } catch (e) {}
						if (raw && window.LK_BOOKING && typeof window.LK_BOOKING.submitPending === 'function') {
							var data = JSON.parse(raw);
							var formToken = (res && res.form_token) ? res.form_token : null;
							window.LK_BOOKING.submitPending(data, formToken).then(function() {
								try { sessionStorage.removeItem('lk_pending_booking'); } catch (e) {}
								window.location.href = window.LK_BOOKING.ownProfileUrl || (res && res.redirect) || '';
							}).catch(function() {
								try { sessionStorage.removeItem('lk_pending_booking'); } catch (e) {}
								window.location.href = window.LK_BOOKING.ownProfileUrl || (res && res.redirect) || '';
							});
						} else {
							window.location.href = (res && res.redirect) || window.LK_BOOKING && window.LK_BOOKING.ownProfileUrl || '';
							if (!(res && res.redirect) && !(window.LK_BOOKING && window.LK_BOOKING.ownProfileUrl)) location.reload();
						}
					}
				});
			} else {
				document.getElementById('lk-booking-msg').textContent = 'Для записи необходима авторизация';
				document.getElementById('lk-booking-msg').style.color = '#c00';
			}
			return;
		}
		submitBookingForm();
	});
})();
</script>
<?php endif; ?>
<?php if ($isOwn) :
	$firebaseConfig = is_file(JPATH_ROOT . '/configuration/firebase-config.php') ? (include JPATH_ROOT . '/configuration/firebase-config.php') : [];
	if (is_array($firebaseConfig) && !empty($firebaseConfig['apiKey'])) :
?>
<script>
window.PUSHNOTIFY_BASE = <?php echo json_encode($pushnotifyBase); ?>;
window.PUSHNOTIFY_SW_URL = <?php echo json_encode($pushnotifySwUrl); ?>;
window.PUSHNOTIFY_TOKEN_NAME = <?php echo json_encode($pushnotifyTokenName); ?>;
window.PUSHNOTIFY_TOKEN_VALUE = <?php echo json_encode($pushnotifyTokenValue); ?>;
window.FIREBASE_VAPID_KEY = <?php echo json_encode($firebaseConfig['vapidKey'] ?? ''); ?>;
window.FIREBASE_CONFIG = <?php echo json_encode([
	'apiKey' => $firebaseConfig['apiKey'] ?? '',
	'authDomain' => $firebaseConfig['authDomain'] ?? '',
	'projectId' => $firebaseConfig['projectId'] ?? '',
	'storageBucket' => $firebaseConfig['storageBucket'] ?? '',
	'messagingSenderId' => $firebaseConfig['messagingSenderId'] ?? '',
	'appId' => $firebaseConfig['appId'] ?? '',
]); ?>;
</script>
<script src="https://www.gstatic.com/firebasejs/10.7.1/firebase-app-compat.js"></script>
<script>
(function(){ if (window.firebase && window.FIREBASE_CONFIG) { try { window.firebase.app(); } catch (e) { window.firebase.initializeApp(window.FIREBASE_CONFIG); } } })();
</script>
<script src="https://www.gstatic.com/firebasejs/10.7.1/firebase-messaging-compat.js"></script>
<script src="<?php echo $pushnotifyRoot; ?>/media/com_pushnotify/js/push-notifications.js"></script>
<script>
(function(){
	try {
		var tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
		if (tz && window.PUSHNOTIFY_BASE) {
			var u = window.PUSHNOTIFY_BASE + (window.PUSHNOTIFY_BASE.indexOf('?') === -1 ? '?' : '&') + 'task=display.setTimezone&format=json';
			var body = new FormData();
			body.append('timezone', tz);
			if (window.PUSHNOTIFY_TOKEN_NAME) {
				body.append(window.PUSHNOTIFY_TOKEN_NAME, window.PUSHNOTIFY_TOKEN_VALUE || '1');
			}
			fetch(u, { method: 'POST', body: body, credentials: 'same-origin' }).catch(function(){});
		}
	} catch (e) {}
})();
</script>
<script>
(function() {
	var statusEl = document.getElementById('pushnotify-status');
	var toggleInput = document.getElementById('pushnotify-toggle-input');
	if (!statusEl || !toggleInput || !window.PushNotify) return;

	var baseUrl = window.PUSHNOTIFY_BASE || '';
	var tokenName = window.PUSHNOTIFY_TOKEN_NAME || '';
	var tokenValue = window.PUSHNOTIFY_TOKEN_VALUE || '';
	var notificationsEnabled = false;
	var currentFcmToken = '';
	function getSep(u) { return (u && u.indexOf('?') === -1) ? '?' : '&'; }
	function getPreferencesWithToken(fcmToken, callback) {
		var url = baseUrl + getSep(baseUrl) + 'task=display.getPreferences&format=json&' + encodeURIComponent(tokenName) + '=' + encodeURIComponent(tokenValue);
		if (fcmToken) url += '&token=' + encodeURIComponent(fcmToken);
		fetch(url, { credentials: 'same-origin' }).then(function(r) { return r.json(); }).then(callback).catch(function() { if (callback) callback({}); });
	}

	function setStatus(t) { statusEl.textContent = t || '—'; }

	function applyUI(r) {
		if (!r || !r.success) return;
		var tokenRegistered = r.current_token_registered === true;
		notificationsEnabled = !!(r.subscribed && tokenRegistered && r.notifications_enabled !== false);
		toggleInput.checked = notificationsEnabled;
		toggleInput.disabled = false;
		setStatus(notificationsEnabled ? 'Уведомления включены' : 'Уведомления отключены');
	}

	getPreferencesWithToken(null, function(r) {
		applyUI(r);
		if (!('Notification' in window) || Notification.permission !== 'granted' || !window.firebase || !window.FIREBASE_CONFIG) return;
		var swUrl = window.PUSHNOTIFY_SW_URL || window.PushNotify.swUrl;
		navigator.serviceWorker.register(swUrl, { scope: '/', updateViaCache: 'none' }).then(function(reg) {
			return reg.active ? Promise.resolve(reg) : new Promise(function(resolve) {
				reg.addEventListener('updatefound', function() {
					var n = reg.installing;
					if (n) n.addEventListener('statechange', function() { if (n.state === 'activated') resolve(reg); });
				});
				setTimeout(function() { resolve(reg); }, 3000);
			});
		}).then(function(swRegistration) {
			var app = window.firebase.app().name ? window.firebase.app() : window.firebase.initializeApp(window.FIREBASE_CONFIG);
			return app.messaging().getToken({
				vapidKey: window.FIREBASE_VAPID_KEY || undefined,
				serviceWorkerRegistration: swRegistration
			});
		}).then(function(token) {
			if (token) {
				currentFcmToken = token;
				getPreferencesWithToken(token, applyUI);
			}
		}).catch(function() {});
	});

	function sendTokenToServer(token) {
		if (!token) return;
		currentFcmToken = token;
		var ua = navigator.userAgent;
		var device = /Android|webOS|iPhone|iPad|iPod|BlackBerry/i.test(ua) ? 'android' : 'desktop';
		var browser = ua.indexOf('Chrome') >= 0 ? 'chrome' : (ua.indexOf('Firefox') >= 0 ? 'firefox' : (ua.indexOf('Edg') >= 0 ? 'edge' : ''));
		window.PushNotify.subscribe(token, device, browser, function(res) {
			if (res && res.success) getPreferencesWithToken(token, applyUI);
		});
	}

	function silentRefreshToken() {
		if (!('Notification' in window) || Notification.permission !== 'granted' || !window.firebase || !window.FIREBASE_CONFIG) return;
		var swUrl = window.PUSHNOTIFY_SW_URL || window.PushNotify.swUrl;
		navigator.serviceWorker.register(swUrl, { scope: '/', updateViaCache: 'none' }).then(function(reg) {
			var app;
			try { app = window.firebase.app(); } catch (e) { app = window.firebase.initializeApp(window.FIREBASE_CONFIG); }
			return app.messaging().getToken({
				vapidKey: window.FIREBASE_VAPID_KEY || undefined,
				serviceWorkerRegistration: reg
			});
		}).then(function(token) {
			if (token) sendTokenToServer(token);
		}).catch(function() {});
	}

	document.addEventListener('visibilitychange', function() {
		if (document.visibilityState === 'visible') silentRefreshToken();
	});
	setInterval(silentRefreshToken, 25 * 60 * 1000);

	function runSubscribeFlow() {
		if (!('Notification' in window) || !window.firebase) {
			setStatus('Браузер не поддерживает уведомления');
			return;
		}
		Notification.requestPermission().then(function(perm) {
			if (perm !== 'granted') {
				setStatus('Разрешение отклонено');
				return;
			}
			setStatus('Регистрация…');
			var swUrl = window.PUSHNOTIFY_SW_URL || window.PushNotify.swUrl;
			navigator.serviceWorker.getRegistrations().then(function(regs) {
				return Promise.all(regs.map(function(r) { return r.unregister(); }));
			}).then(function() {
				return navigator.serviceWorker.register(swUrl, { scope: '/', updateViaCache: 'none' });
			}).then(function(reg) {
				return new Promise(function(resolve) {
					if (reg.active) return resolve(reg);
					reg.addEventListener('updatefound', function() {
						var n = reg.installing;
						if (n) n.addEventListener('statechange', function() { if (n.state === 'activated') resolve(reg); });
					});
					setTimeout(function() { resolve(reg); }, 5000);
				});
			}).then(function(swRegistration) {
				var app = window.firebase.app().name ? window.firebase.app() : window.firebase.initializeApp(window.FIREBASE_CONFIG);
				return app.messaging().getToken({
					vapidKey: window.FIREBASE_VAPID_KEY || undefined,
					serviceWorkerRegistration: swRegistration
				}).then(function(t) { if (t) console.log('FCM token', t); return t; });
			}).then(function(token) {
				if (!token) { setStatus('Не удалось получить токен'); return; }
				sendTokenToServer(token);
			}).catch(function(e) {
				console.error('getToken error', e);
				setStatus('Ошибка: ' + (e && e.message ? e.message : 'неизвестно'));
			});
		});
	}
	toggleInput.addEventListener('change', function() {
		if (toggleInput.checked) {
			runSubscribeFlow();
			return;
		}
		toggleInput.disabled = true;
		if (currentFcmToken) {
			window.PushNotify.unsubscribe(currentFcmToken, function(r) {
				if (r && r.success) {
					window.PushNotify.updatePreferences(false, function() {
						notificationsEnabled = false;
						toggleInput.checked = false;
						toggleInput.disabled = false;
						setStatus('Уведомления отключены');
					});
					return;
				}
				toggleInput.checked = true;
				toggleInput.disabled = false;
				setStatus((r && r.message) ? r.message : 'Ошибка сохранения');
			});
			return;
		}
		window.PushNotify.updatePreferences(false, function(r) {
			toggleInput.disabled = false;
			if (r && r.success) {
				notificationsEnabled = false;
				toggleInput.checked = false;
				setStatus('Уведомления отключены');
				return;
			}
			toggleInput.checked = true;
			setStatus((r && r.message) ? r.message : 'Ошибка сохранения');
		});
	});
})();
</script>
<script>
(function(){
	window.PUSHNOTIFY_BASE = window.PUSHNOTIFY_BASE || <?php echo json_encode($pushnotifyBase); ?>;
	window.PUSHNOTIFY_TOKEN_NAME = window.PUSHNOTIFY_TOKEN_NAME || <?php echo json_encode($pushnotifyTokenName); ?>;
	window.PUSHNOTIFY_TOKEN_VALUE = window.PUSHNOTIFY_TOKEN_VALUE || <?php echo json_encode($pushnotifyTokenValue); ?>;
	var listEl = document.getElementById('lk-notify-list');
	var emptyEl = document.getElementById('lk-notify-empty');
	var loadingEl = document.getElementById('lk-notify-loading');
	var badgeEl = document.getElementById('lk-notify-badge');
	var readAllBtn = document.getElementById('lk-notify-read-all');
	var moreWrapEl = document.getElementById('lk-notify-more-wrap');
	var moreBtn = document.getElementById('lk-notify-more');
	var notifyTabNames = { 'profile-tab5': true, 'profile-tab7': true };
	if (!listEl) return;
	var baseUrl = window.PUSHNOTIFY_BASE || '';
	var tokenName = window.PUSHNOTIFY_TOKEN_NAME || '';
	var tokenValue = window.PUSHNOTIFY_TOKEN_VALUE || '';
	var INBOX_PAGE = 7;
	var inboxOffset = 0;
	var inboxHasMore = false;
	var inboxLoading = false;
	var lastLkPanelName = '';
	var lastUnreadCount = 0;
	function getSep(u) { return (u && u.indexOf('?') === -1) ? '?' : '&'; }
	function setUnreadUi(count) {
		var n = parseInt(count, 10) || 0;
		lastUnreadCount = n;
		if (badgeEl) {
			if (n > 0) {
				badgeEl.textContent = n > 99 ? '99+' : String(n);
				badgeEl.style.display = 'inline-flex';
				badgeEl.removeAttribute('aria-hidden');
				badgeEl.setAttribute('aria-label', 'Непрочитанных уведомлений: ' + (n > 99 ? 'более 99' : String(n)));
			} else {
				badgeEl.style.display = 'none';
				badgeEl.setAttribute('aria-hidden', 'true');
				badgeEl.removeAttribute('aria-label');
			}
		}
		if (readAllBtn) {
			readAllBtn.style.display = n > 0 ? 'inline-block' : 'none';
		}
	}
	function setMoreUi() {
		if (!moreWrapEl) return;
		moreWrapEl.style.display = inboxHasMore ? 'block' : 'none';
	}
	function renderInboxItem(it) {
		var read = !!it.read_at;
		var div = document.createElement('div');
		div.className = 'lk-notify-item' + (read ? ' lk-notify-item-read' : '');
		div.setAttribute('data-id', it.id);
		div.style.cssText = 'padding:10px 12px; border-bottom:1px solid #eee;';
		if (read) div.style.backgroundColor = '#f5f5f5';
		var title = document.createElement('div');
		title.style.fontWeight = 'bold';
		title.textContent = it.title || '';
		var body = document.createElement('div');
		body.style.fontSize = '0.9em';
		body.style.color = '#555';
		body.style.whiteSpace = 'pre-line';
		body.textContent = (it.body || '').substring(0, 180) + ((it.body && it.body.length > 180) ? '…' : '');
		var meta = document.createElement('div');
		meta.style.fontSize = '0.8em';
		meta.style.color = '#999';
		meta.style.marginTop = '4px';
		var d = it.event_time_utc || it.created_at;
		if (d) {
			var iso = (d + '').replace(' ', 'T');
			if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(iso) && iso.indexOf('Z') === -1 && iso.indexOf('+') === -1) iso += 'Z';
			try {
				var dateObj = new Date(iso);
				if (!isNaN(dateObj.getTime())) meta.textContent = dateObj.toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
				else meta.textContent = d;
			} catch (e) { meta.textContent = d; }
		}
		var acts = document.createElement('div');
		acts.style.marginTop = '6px';
		if (!read) {
			var btnRead = document.createElement('button');
			btnRead.type = 'button';
			btnRead.className = 'btn btn-xs btn-default';
			btnRead.textContent = 'Прочитано';
			btnRead.addEventListener('click', function(e){
				e.preventDefault();
				e.stopPropagation();
				markRead(it.id, div);
			});
			acts.appendChild(btnRead);
			acts.appendChild(document.createTextNode(' '));
		}
		var btnDel = document.createElement('button');
		btnDel.type = 'button';
		btnDel.className = 'btn btn-xs btn-default';
		btnDel.textContent = 'Удалить';
		btnDel.addEventListener('click', function(e){
			e.preventDefault();
			e.stopPropagation();
			deleteNotif(it.id, div);
		});
		acts.appendChild(btnDel);
		div.appendChild(title);
		div.appendChild(body);
		div.appendChild(meta);
		div.appendChild(acts);
		listEl.appendChild(div);
	}
	function applyInboxPage(data, append) {
		if (!data || !data.success || !Array.isArray(data.items)) return;
		setUnreadUi(data.unread_count);
		if (!append) {
			listEl.innerHTML = '';
			inboxOffset = 0;
			inboxHasMore = false;
			setMoreUi();
		}
		if (data.items.length === 0 && !append) {
			emptyEl.style.display = 'block';
			return;
		}
		emptyEl.style.display = 'none';
		data.items.forEach(renderInboxItem);
		inboxOffset += data.items.length;
		inboxHasMore = data.items.length >= INBOX_PAGE;
		setMoreUi();
	}
	function fetchInboxPage(offset, append, cb) {
		if (!baseUrl || inboxLoading) { if (cb) cb(); return; }
		inboxLoading = true;
		if (!append) {
			loadingEl.style.display = 'block';
			emptyEl.style.display = 'none';
		} else if (moreBtn) {
			moreBtn.disabled = true;
		}
		var url = baseUrl + getSep(baseUrl) + 'task=display.getInbox&format=json&limit=' + INBOX_PAGE + '&offset=' + encodeURIComponent(String(offset));
		fetch(url, { credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(data){
				applyInboxPage(data, append);
				if (cb) cb(data);
			})
			.catch(function(){ if (cb) cb(null); })
			.then(function(){
				inboxLoading = false;
				loadingEl.style.display = 'none';
				if (moreBtn) moreBtn.disabled = false;
			});
	}
	function loadInbox(reset) {
		if (reset) {
			inboxOffset = 0;
			inboxHasMore = false;
			setMoreUi();
		}
		fetchInboxPage(0, false);
	}
	function loadMoreInbox() {
		if (!inboxHasMore || inboxLoading) return;
		fetchInboxPage(inboxOffset, true);
	}
	function markRead(id, rowEl) {
		var fd = new FormData();
		fd.append(tokenName, tokenValue);
		fd.append('id', id);
		fetch(baseUrl + getSep(baseUrl) + 'task=display.markRead&format=json', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(data){
				if (data && data.success && rowEl) {
					rowEl.classList.add('lk-notify-item-read');
					rowEl.style.backgroundColor = '#f5f5f5';
					var acts = rowEl.querySelector('div:last-child');
					if (acts) {
						var br = acts.querySelector('button');
						if (br && br.textContent === 'Прочитано') br.remove();
					}
					setUnreadUi(lastUnreadCount > 1 ? lastUnreadCount - 1 : 0);
				}
			});
	}
	function deleteNotif(id, rowEl) {
		var fd = new FormData();
		fd.append(tokenName, tokenValue);
		fd.append('id', id);
		fetch(baseUrl + getSep(baseUrl) + 'task=display.deleteNotification&format=json', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(data){
				if (data && data.success && rowEl) {
					rowEl.remove();
					var items = listEl.querySelectorAll('.lk-notify-item');
					if (items.length === 0) {
						emptyEl.style.display = 'block';
						if (!rowEl.classList.contains('lk-notify-item-read')) {
							setUnreadUi(lastUnreadCount > 1 ? lastUnreadCount - 1 : 0);
						}
					}
				}
			});
	}
	function markAllRead() {
		var fd = new FormData();
		fd.append(tokenName, tokenValue);
		fetch(baseUrl + getSep(baseUrl) + 'task=display.markAllRead&format=json', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(data){
				if (!data || !data.success) return;
				listEl.querySelectorAll('.lk-notify-item').forEach(function(rowEl){
					rowEl.classList.add('lk-notify-item-read');
					rowEl.style.backgroundColor = '#f5f5f5';
					var acts = rowEl.querySelector('div:last-child');
					if (acts) {
						var br = acts.querySelector('button');
						if (br && br.textContent === 'Прочитано') br.remove();
					}
				});
				setUnreadUi(0);
			});
	}
	if (readAllBtn) {
		readAllBtn.addEventListener('click', function(e){
			e.preventDefault();
			e.stopPropagation();
			markAllRead();
		});
	}
	if (moreBtn) {
		moreBtn.addEventListener('click', function(e){
			e.preventDefault();
			e.stopPropagation();
			loadMoreInbox();
		});
	}
	window.addEventListener('vigling:tab-shown', function(event) {
		var name = event && event.detail ? event.detail.name : '';
		if (notifyTabNames[name] && !notifyTabNames[lastLkPanelName]) {
			loadInbox(true);
		}
		if (name) {
			lastLkPanelName = name;
		}
	});
	loadInbox(true);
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
	<?php endif; ?>
<?php endif; ?>