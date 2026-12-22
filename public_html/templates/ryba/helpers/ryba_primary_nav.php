<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;

/**
 * Top-level Joomla menu items for site chrome (header / Materio sidebar).
 */
function ryba_get_primary_menu_items(): array
{
	$app = Factory::getApplication();
	$jmenu = $app->getMenu();
	$default = $jmenu->getDefault();
	if (!$default) {
		return [];
	}
	$topItems = $jmenu->getItems(['menutype', 'parent_id', 'published'], [$default->menutype, 1, 1]);
	$user = $app->getIdentity();
	$levels = $user ? $user->getAuthorisedViewLevels() : [];
	$topItems = $topItems ? array_filter($topItems, static function ($it) use ($levels) {
		return in_array((int) $it->access, $levels, true);
	}) : [];
	require_once dirname(__DIR__) . '/html/mod_menu/appointments_filter.php';
	return ryba_filter_appointment_menu_items(array_values($topItems));
}

function ryba_primary_menu_href(object $mitem): string
{
	if ($mitem->type === 'url' && $mitem->params->get('url')) {
		return (string) $mitem->params->get('url');
	}

	return Route::_($mitem->link);
}

/**
 * @param string $variant vertical|horizontal
 */
function ryba_render_primary_nav(string $variant = 'horizontal'): void
{
	$app = Factory::getApplication();
	$menu = $app->getMenu()->getActive();
	$items = ryba_get_primary_menu_items();
	if (empty($items)) {
		return;
	}
	$ulClass = $variant === 'vertical'
		? 'menu-inner mod-menu mod-list nav'
		: 'mod-menu mod-list nav';
	$navClass = $variant === 'vertical'
		? 'layout-menu-nav'
		: 'jmoddiv jmodinside';
	$idAttr = $variant === 'vertical' ? ' id="layout-menu-nav"' : '';
	echo '<nav class="' . htmlspecialchars($navClass, ENT_QUOTES, 'UTF-8') . '"' . $idAttr . '>';
	echo '<ul class="' . htmlspecialchars($ulClass, ENT_QUOTES, 'UTF-8') . '">';
	foreach ($items as $mitem) {
		$href = ryba_primary_menu_href($mitem);
		$class = 'nav-item item-' . (int) $mitem->id;
		if ($menu && (int) $menu->id === (int) $mitem->id) {
			$class .= ' current';
		}
		echo '<li class="menu-item ' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '">';
		echo '<a class="menu-link" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
		echo '<span class="menu-link-text">' . htmlspecialchars($mitem->title, ENT_QUOTES, 'UTF-8') . '</span>';
		echo '</a></li>';
	}
	echo '</ul></nav>';
}