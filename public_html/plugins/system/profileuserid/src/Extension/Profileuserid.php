<?php
namespace Joomla\Plugin\System\Profileuserid\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Event\Application\AfterInitialiseEvent;
use Joomla\CMS\Event\Application\AfterRouteEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

/**
 * Routes /{user_id} to com_users profile; /lk stays login-only. Guests: Itemid cleared before authorise().
 * Part of Vigling guest public profiles bundle (PR #287).
 */
final class Profileuserid extends CMSPlugin implements SubscriberInterface
{
	public static function getSubscribedEvents(): array
	{
		return [
			'onAfterInitialise' => ['onAfterInitialise', 100],
			// Run late so guest Itemid stays cleared before SiteApplication::authorise().
			'onAfterRoute' => ['onAfterRoute', -10000],
		];
	}

	/**
	 * Site-relative public profile URL: /144675 or /144675?cat_id=1&service=2&tag=3
	 */
	public static function publicProfileUrl(int $userId, array $extra = []): string
	{
		$userId = (int) $userId;
		if ($userId <= 0) {
			return '';
		}

		$url = rtrim(Uri::root(true), '/') . '/' . $userId;
		$query = [];
		foreach ($extra as $key => $value) {
			if ($value === null || $value === '') {
				continue;
			}
			$query[$key] = $value;
		}
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}

		return $url;
	}

	public function onAfterInitialise(AfterInitialiseEvent $event): void
	{
		$app = $event->getApplication();
		if (!$app->isClient('site')) {
			return;
		}

		$router = $app->getRouter();
		$router->attachParseRule([$this, 'parseNumericProfile'], Router::PROCESS_BEFORE);
		$router->attachParseRule([$this, 'parseStandalonePages'], Router::PROCESS_BEFORE);
				// PROCESS_DURING runs after SiteRouter::buildSefRoute, so /lk is not prepended.
		$router->attachBuildRule([$this, 'buildNumericProfile'], Router::PROCESS_DURING);
	}

	/**
	 * Map a single numeric path segment (/144675) to com_users profile.
	 * Does not consume nested numeric segments such as /poisk-spetsialistov/16.
	 */
	public function parseNumericProfile(&$router, &$uri)
	{
		$path = $this->normalizeRawPath(trim((string) $uri->getPath(), '/'));
		if (!preg_match('/^[1-9][0-9]*$/', $path)) {
			return [];
		}

		if ($this->hasConflictingNumericRoute($path)) {
			return [];
		}

		$userId = (int) $path;
		$uri->setPath('');
		$uri->setVar('option', 'com_users');
		$uri->setVar('view', 'profile');
		$uri->setVar('user_id', $userId);

		return [
			'option' => 'com_users',
			'view' => 'profile',
			'user_id' => $userId,
		];
	}

	public function parseStandalonePages(&$router, &$uri)
	{
		$path = strtolower(trim((string) $uri->getPath(), '/'));
		$pageVars = [
			'privacy-policy' => 'privacy_page',
			'polzovatelskoe-soglashenie' => 'agreement_page',
		];
		if (!isset($pageVars[$path])) {
			return [];
		}
		$pageVar = $pageVars[$path];

		$uri->setPath('');
		$uri->setVar('option', 'com_content');
		$uri->setVar('view', 'featured');
		$uri->setVar($pageVar, '1');

		return [
			'option' => 'com_content',
			'view' => 'featured',
			$pageVar => '1',
		];
	}

	/**
	 * Emit /144675 for public profiles. Leave /lk, login, registration and layout=edit alone.
	 *
	 * Runs after SiteRouter::buildSefRoute, which may already have turned the URI into /lk
	 * and left user_id in the query string.
	 */
	public function buildNumericProfile(&$router, &$uri): void
	{
		$userId = (int) $uri->getVar('user_id', 0);
		if ($userId <= 0) {
			return;
		}
		if ((string) $uri->getVar('layout', '') === 'edit') {
			return;
		}
		if ((string) $uri->getVar('task', '') !== '') {
			return;
		}

		$option = (string) $uri->getVar('option', '');
		$view = (string) $uri->getVar('view', '');
		if ($option !== '' && $option !== 'com_users') {
			return;
		}
		if ($view !== '' && $view !== 'profile') {
			return;
		}

		$path = trim(str_replace('index.php', '', (string) $uri->getPath()), '/');
		if ($option === '' && $view === '') {
			$looksLikeProfile = $path === 'lk'
				|| str_starts_with($path, 'lk/')
				|| $path === 'component/users'
				|| str_starts_with($path, 'component/users/')
				|| $path === 'profile'
				|| str_ends_with($path, '/profile');
			if (!$looksLikeProfile) {
				return;
			}
		}

		$uri->setPath((string) $userId);
		$uri->delVar('option');
		$uri->delVar('view');
		$uri->delVar('user_id');
		$uri->delVar('Itemid');
	}
	
	public function onAfterRoute(AfterRouteEvent $event): void
	{
		$app = $event->getApplication();
		if ($app->isClient('administrator')) {
			return;
		}

		// Public profile: /{id} (SEF), .htaccess ?user_id=, or menu-routed com_users profile.
		if ($this->handleGuestPublicProfileRequest($app)) {
			return;
		}

		if ($this->handleEmailVerificationBridge($app)) {
			return;
		}

		$input = $app->input;
		$qView = isset($_GET['view']) ? (string) $_GET['view'] : '';
		if ($input->get('option') === 'com_users' && $qView !== '') {
			if ($qView === 'login') {
				$app->redirect(Route::_('index.php?option=com_users&view=login', false));
			}
			if ($qView === 'registration') {
				$regItems = $app->getMenu()->getItems('link', 'index.php?option=com_users&view=registration', true);
				$url = !empty($regItems) ? Route::_('index.php?option=com_users&view=registration', false) : Route::_('index.php?option=com_users&view=registration', false);
				$app->redirect($url);
			}
		}
		if ($input->get('option') !== 'com_users' || $input->get('view') !== 'profile') {
			return;
		}
		if ($input->get('layout') === 'edit') {
			$ownId = (int) $app->getIdentity()->id;
			$app->setUserState('com_users.edit.profile.id', $ownId > 0 ? $ownId : null);
			return;
		}
		$userId = (int) $input->get('user_id', 0);
		if ($userId <= 0) {
			$path = $this->currentSitePath();
			if (preg_match('/^[1-9][0-9]*$/', $path)) {
				$userId = (int) $path;
				$input->set('user_id', $userId);
			}
		}
		$currentUserId = (int) $app->getIdentity()->id;
		$isLkCabinet = $this->isLkPath($this->currentSitePath()) && $userId <= 0;

		// A resolved user_id means a public profile URL (/<id> or ?user_id=<id>).
		// Public profiles are visible to everyone, guests included, so these must never
		// be treated as the private /lk cabinet regardless of how routing labelled them.
		if ($userId > 0 && !$isLkCabinet) {
			$this->maybeRedirectToShortProfileUrl($app, $userId);
			$app->setUserState('com_users.edit.profile.id', $userId);
			$this->ensureGuestPublicProfileAccess($app, $input, $userId);

			if ($currentUserId !== $userId && !$this->isActivePublicProfileUser($userId)) {
				throw new \Exception(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
			}
			return;
		}

		// No target user_id: this is the private /lk cabinet. Guests must authenticate.
		if ($currentUserId <= 0) {
			if ($this->resolvePublicProfileUserId($app) > 0) {
				$this->handleGuestPublicProfileRequest($app);
				return;
			}
			$app->setUserState('com_users.edit.profile.id', null);
			$app->redirect(Route::_('index.php?option=com_users&view=login', false));
			return;
		}

		$app->setUserState('com_users.edit.profile.id', $currentUserId);

		$this->finalizeGuestPublicProfileAccess($app);
	}

	/**
	 * Profile id from SEF /{id}, .htaccess query, or routed input (vigling.ru uses both).
	 */
	private function resolvePublicProfileUserId($app): int
	{
		$input = $app->input;
		$userId = (int) $input->getInt('user_id', 0);
		if ($userId <= 0 && isset($_GET['user_id'])) {
			$userId = (int) $_GET['user_id'];
		}
		if ($userId > 0) {
			return $userId;
		}

		$path = $this->currentSitePath();
		if (preg_match('/^[1-9][0-9]*$/', $path) && !$this->hasConflictingNumericRoute($path)) {
			return (int) $path;
		}

		return 0;
	}

	/**
	 * Open active (block=0) profiles to guests; clear Registered /lk Itemid before authorise().
	 */
	private function handleGuestPublicProfileRequest($app): bool
	{
		$input = $app->input;
		if ($input->get('layout') === 'edit') {
			return false;
		}

		$userId = $this->resolvePublicProfileUserId($app);
		if ($userId <= 0) {
			return false;
		}

		$path = $this->currentSitePath();
		if ($this->isLkPath($path) && !preg_match('/^[1-9][0-9]*$/', $path)) {
			return false;
		}

		$input->set('option', 'com_users');
		$input->set('view', 'profile');
		$input->set('user_id', $userId);

		$currentUserId = (int) $app->getIdentity()->id;
		if (preg_match('/^[1-9][0-9]*$/', $path)) {
			$this->maybeRedirectToShortProfileUrl($app, $userId);
		}
		$app->setUserState('com_users.edit.profile.id', $userId);
		$this->ensureGuestPublicProfileAccess($app, $input, $userId);

		if ($currentUserId !== $userId && !$this->isActivePublicProfileUser($userId)) {
			throw new \Exception(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
		}

		return true;
	}

	private function finalizeGuestPublicProfileAccess($app): void
	{
		if ((int) $app->getIdentity()->id > 0) {
			return;
		}
		$userId = $this->resolvePublicProfileUserId($app);
		if ($userId <= 0 || $app->input->get('layout') === 'edit') {
			return;
		}
		if ($app->input->getCmd('option') === 'com_users' && $app->input->getCmd('view') === 'profile') {
			$this->ensureGuestPublicProfileAccess($app, $app->input, $userId);
		}
	}

	private function ensureGuestPublicProfileAccess($app, $input, int $userId): void
	{
		if ((int) $app->getIdentity()->id > 0) {
			return;
		}
		$app->setUserState('com_users.edit.profile.id', $userId);
		$input->set('Itemid', 0);
		$menu = $app->getMenu();
		if (is_object($menu) && method_exists($menu, 'setActive')) {
			$menu->setActive(0);
		}
	}

	private function maybeRedirectToShortProfileUrl($app, int $userId): void
	{
		if (strtoupper((string) $app->getInput()->getMethod()) !== 'GET') {
			return;
		}
		if ((string) $app->getInput()->getCmd('task', '') !== '') {
			return;
		}

		$path = $this->currentSitePath();
		if ($this->isLkPath($path)) {
			return;
		}
		if ($path === (string) $userId) {
			return;
		}

		$target = rtrim(Uri::root(), '/') . '/' . $userId;
		$query = Uri::getInstance()->getQuery(true);
		unset($query['option'], $query['view'], $query['user_id'], $query['Itemid']);
		if ($query !== []) {
			$target .= '?' . http_build_query($query);
		}

		$app->redirect($target, 301);
	}

	private function currentSitePath(): string
	{
		$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
		$path = trim($requestPath !== '' ? rawurldecode($requestPath) : (string) Uri::getInstance()->getPath(), '/');

		return $this->normalizeRawPath($path);
	}

	private function normalizeRawPath(string $path): string
	{
		$path = trim($path, '/');
		$base = trim((string) Uri::root(true), '/');
		if ($base !== '') {
			if ($path === $base) {
				return '';
			}
			if (str_starts_with($path, $base . '/')) {
				$path = substr($path, strlen($base) + 1);
			}
		}
		if (str_starts_with($path, 'index.php')) {
			$path = trim(substr($path, strlen('index.php')), '/');
		}

		return $path;
	}

	private function isLkPath(string $path): bool
	{
		return $path === 'lk' || str_starts_with($path, 'lk/');
	}

	/**
	 * Only non-blocked accounts are shown as public specialist profiles.
	 */
	private function isActivePublicProfileUser(int $userId): bool
	{
		if ($userId <= 0) {
			return false;
		}

		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->select([
					$db->quoteName('id'),
					$db->quoteName('block'),
				])
				->from($db->quoteName('#__users'))
				->where($db->quoteName('id') . ' = :uid')
				->bind(':uid', $userId, ParameterType::INTEGER);
			$db->setQuery($query);
			$row = $db->loadAssoc();

			return is_array($row) && (int) ($row['block'] ?? 1) === 0;
		} catch (\Throwable $e) {
			return true;
		}
	}

	private function hasConflictingNumericRoute(string $segment): bool
	{
		$items = Factory::getApplication()->getMenu()->getItems('alias', $segment) ?: [];
		foreach ((array) $items as $item) {
			if ((int) ($item->published ?? 0) !== 1) {
				continue;
			}
			$route = trim((string) ($item->route ?? $item->alias ?? ''), '/');
			if ($route === $segment) {
				return true;
			}
		}

		return false;
	}
	
	private function handleEmailVerificationBridge($app): bool
	{
		if (PluginHelper::isEnabled('system', 'emailverification')) {
			return false;
		}

		$servicePath = JPATH_SITE . '/plugins/system/emailverification/src/Service/EmailVerificationService.php';
		if (!is_file($servicePath)) {
			return false;
		}
		require_once $servicePath;

		$serviceClass = '\\Joomla\\Plugin\\System\\Emailverification\\Service\\EmailVerificationService';
		if (!class_exists($serviceClass)) {
			return false;
		}

		try {
			/** @var DatabaseInterface $db */
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$serviceClass::ensureSchema($db);
			$serviceClass::enforceExpiredPendingBatch($db, 200);
		} catch (\Throwable $e) {
			Log::add('emailverification_bridge_schema_init_failed: ' . $e->getMessage(), Log::ERROR, 'emailverification');
			return false;
		}

		$app->getLanguage()->load('plg_system_emailverification', JPATH_SITE . '/plugins/system/emailverification');
		$input = $app->input;
		$option = $input->getCmd('option');
		$task = (string) $input->getString('task', '');

		if ($option === 'com_users' && $task === 'profile.verifyEmail') {
			$token = (string) $input->getString('token', '');
			$result = $serviceClass::verifyByToken($db, $token);
			if (!empty($result['ok'])) {
				$app->enqueueMessage(Text::_((string) $result['message_key']), 'message');
				$identity = $app->getIdentity();
				$target = ((int) ($identity->id ?? 0) > 0)
					? 'index.php?option=com_users&view=profile'
					: 'index.php?option=com_users&view=login';
				$app->redirect(Route::_($target, false));
				return true;
			}
			$app->enqueueMessage(Text::_((string) ($result['message_key'] ?? 'PLG_SYSTEM_EMAILVERIFICATION_TOKEN_INVALID')), 'warning');
			$app->redirect(Route::_('index.php?option=com_users&view=login', false));
			return true;
		}

		$userId = (int) ($app->getIdentity()->id ?? 0);
		if ($userId <= 0) {
			return false;
		}

		try {
			if ($serviceClass::enforceGraceForUser($db, $userId)) {
				$app->enqueueMessage(Text::_('PLG_SYSTEM_EMAILVERIFICATION_ACCOUNT_BLOCKED_WARNING'), 'warning');
				$app->logout($userId, ['clientid' => 0]);
				$app->redirect(Route::_('index.php?option=com_users&view=login', false));
				return true;
			}
			$state = $serviceClass::getUserVerificationState($db, $userId);
			if ($state && ($state['status'] ?? '') === $serviceClass::STATUS_BLOCKED) {
				$app->enqueueMessage(Text::_('PLG_SYSTEM_EMAILVERIFICATION_ACCOUNT_BLOCKED_WARNING'), 'warning');
				$app->logout($userId, ['clientid' => 0]);
				$app->redirect(Route::_('index.php?option=com_users&view=login', false));
				return true;
			}
			if ($state && ($state['status'] ?? '') === 'pending') {
				$app->enqueueMessage(
					Text::sprintf('PLG_SYSTEM_EMAILVERIFICATION_PENDING_WARNING', $serviceClass::getGracePeriodHumanLabel()),
					'warning'
				);
			}
		} catch (\Throwable $e) {
			Log::add('emailverification_bridge_runtime_failed: ' . $e->getMessage(), Log::ERROR, 'emailverification');
		}

		return false;
	}
}