<?php

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

$items = $this->items;
$pagination = $this->pagination;
$categories = $this->categories;
$pageTitle = $this->pageTitle;
$fieldsByUser = $this->fieldsByUser;
$mapItems = $this->mapItems ?? [];
$mapFieldsByUser = $this->mapFieldsByUser ?? [];
$cities = $this->cities;
$areas = $this->areas;
$homeOptions = $this->homeOptions ?? [];
$listOrder = $this->listOrder;
$listDirn = $this->listDirn;
$modelError = (string) ($this->modelError ?? '');
$baseUrl = (string) Uri::getInstance()->toString(['path']);
if ($baseUrl === '') {
	$baseUrl = '/';
}
$input = Factory::getApplication()->getInput();
$currentCatId = (int) $input->get('cat_id', 0);
$currentCity = $input->getString('city', '');
$currentArea = $input->getString('area', '');
$currentHome = array_map('intval', (array) $input->get('home', [], 'array'));
$currentPayment = [];
foreach ((array) $input->get('payment', [], 'array') as $payKey) {
	$payKey = strtolower(trim((string) $payKey));
	if (in_array($payKey, ['card', 'cash', 'transfer'], true)) {
		$currentPayment[] = $payKey;
	}
}
$currentPayment = array_values(array_unique($currentPayment));
$currentChildren = in_array(strtolower(trim((string) $input->get('children', '', 'string'))), ['1', 'yes', 'on', 'true', 'да'], true);
$currentBookingMode = trim((string) $input->getString('booking_mode', ''));
$limit = (int) $input->getUint('limit', 20);
require_once JPATH_PLUGINS . '/user/vigling/src/Helper/WorkScheduleHelper.php';
$currentAvailDate = \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::composeAvailFilter(
	(string) $input->getString('avail_day', ''),
	(string) $input->getString('avail_time', ''),
	(string) $input->getString('avail_date', '')
);
$vgAvailSplit = \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::splitAvailFilter($currentAvailDate);
$vgAvailDay = $vgAvailSplit['day'];
$vgAvailTime = $vgAvailSplit['time'];
$vgMapCity = $currentCity !== '' ? $currentCity : 'Москва';
$vgMapCityLocked = $currentCity !== '';
$vgMapTotal = $pagination ? (int) $pagination->total : 0;
$vgMapQuery = [
	'option' => 'com_modeli',
	'task' => 'map.pins',
	'format' => 'raw',
	'cat_id' => $currentCatId,
	'city' => $currentCity,
	'area' => $currentArea,
	'booking_mode' => $currentBookingMode,
	'avail_date' => $currentAvailDate,
];
foreach ($currentHome as $homeId) {
	$vgMapQuery['home'][] = (int) $homeId;
}
foreach ($currentPayment as $payKey) {
	$vgMapQuery['payment'][] = $payKey;
}
if ($currentChildren) {
	$vgMapQuery['children'] = 1;
}
\Viglin\Component\Poisk\Site\Helper\ListMapHelper::applyViewerCity($vgMapCity, $vgMapCityLocked, $vgMapQuery);
$vgMapPinsUrl = rtrim(Uri::root(true), '/') . '/index.php?' . http_build_query($vgMapQuery);

$doc = Factory::getDocument();
$doc->addStyleSheet(Uri::root(true) . '/templates/ryba/css/chosen.min.css');
$doc->addScript(Uri::root(true) . '/templates/ryba/js/chosen.jquery.min.js', ['defer' => true]);
$doc->addStyleDeclaration('
	.search-catalog .category__item-img img {
		display: none;
	}
	@media (max-width: 820px) {
		.search-catalog .category__item {
			padding: 12px 0 !important;
			margin-left: -10px !important;
			margin-right: -10px !important;
			border-bottom: 1px solid var(--rd-line) !important;
			border-radius: 0 !important;
			box-shadow: none !important;
			align-items: flex-start !important;
			margin-bottom: 2px !important;
			display: flex !important;
		}
		.search-catalog .category__item-img {
			background-image: none !important;
			width: 100px !important;
			height: 100px !important;
			min-width: 100px;
			border-radius: 10px !important;
			overflow: hidden;
			flex-shrink: 0;
			float: left;
			margin-right: 8px !important;
			margin-left: 0 !important;
			margin-top: 4px !important;
		}
		.search-catalog .category__item-img img {
			display: block !important;
			width: 100% !important;
			height: 100% !important;
			object-fit: cover !important;
			border-radius: 10px !important;
		}
		.search-catalog .category__item-content {
			width: calc(100% - 108px) !important;
			padding-left: 0 !important;
			flex-direction: column !important;
			align-items: flex-start !important;
			display: flex !important;
		}
		.search-catalog .category__item-content-left {
			width: 100% !important;
			padding-top: 0 !important;
		}
		.search-catalog .category__content-info {
			padding-left: 0 !important;
		}
		.search-catalog .category__item-content-right {
			display: block !important;
			width: 100% !important;
			height: auto !important;
			margin-top: 6px !important;
			margin-right: 0 !important;
		}
		.search-catalog .category__item-content-right .btn__time-zapis {
			margin-top: 0 !important;
			margin-right: 0 !important;
			margin-left: 0 !important;
			display: inline-block !important;
			padding: 4px 12px !important;
			height: 30px !important;
			line-height: 22px !important;
			font-size: 12px !important;
			border-radius: 15px !important;
			background-color: #f9ce54 !important;
			color: #000 !important;
			text-align: center !important;
			font-weight: 500 !important;
			min-width: 80px !important;
		}
		.search-catalog .category__content-info-list {
			margin-top: 4px !important;
			margin-bottom: 0 !important;
		}
		.search-catalog .category__content-info-list ul {
			display: flex !important;
			flex-wrap: wrap !important;
			gap: 4px 12px !important;
		}
		.search-catalog .category__content-info-list li {
			margin-bottom: 2px !important;
			width: auto !important;
			flex: 0 1 auto !important;
			border: none !important;
		}
		.search-catalog .category__content-info-list li::before {
			display: none !important;
		}
		.search-catalog .category__content-info-list li span:first-child {
			float: none !important;
			display: inline !important;
			font-size: 12px !important;
			color: #666 !important;
		}
		.search-catalog .category__content-info-list li span:last-child {
			float: none !important;
			display: inline !important;
			font-size: 12px !important;
			font-weight: 600 !important;
			padding-left: 2px !important;
		}
		.search-catalog .category__content-info-list strong {
			display: none !important;
		}
		.search-catalog .category_cinfo-name {
			font-size: 14px !important;
			font-weight: 600 !important;
			margin-bottom: 2px !important;
			line-height: 1.3 !important;
		}
		.search-catalog .category_cinfo-spec {
			font-size: 11px !important;
			margin-bottom: 1px !important;
			color: #666 !important;
		}
		.search-catalog .category_cinfo-address {
			font-size: 11px !important;
			margin-bottom: 2px !important;
			color: #999 !important;
		}
	}
');
?>
<?php include JPATH_ROOT . '/templates/ryba/html/list-map.php'; ?>
<div class="category jsn_stockList search-catalog">
	<style>
		main > .container { padding: 0; max-width: 1170px; }
		.category__masters-sidebar .clearable { width: 100%; }
		.category__masters-sidebar select { width: 100%; }
		.category__masters-sidebar .chosen-container { width: 100% !important; }
		.category__masters-sidebar input.filed__master.vg-avail-day,
		.category__masters-sidebar input.filed__master.vg-avail-time { width: 100%; box-sizing: border-box; }
		@media (max-width: 768px) {
			.search-catalog .category__item.search-catalog__item {
				position: relative !important;
				box-sizing: border-box;
				padding-bottom: 50px !important;
			}
			.search-catalog .category__item.search-catalog__item .category__item-content,
			.search-catalog .category__item.search-catalog__item .category__item-content-right {
				position: static;
			}
			.search-catalog .category__item.search-catalog__item .category__item-content-right {
				width: 0 !important;
				height: 0;
				margin: 0 !important;
				padding: 0 !important;
				float: none !important;
				overflow: visible;
			}
			.search-catalog .category__item.search-catalog__item .btn__time-zapis {
				position: absolute;
				bottom: 8px;
				left: 8px;
				right: auto;
				z-index: 3;
				margin: 0 !important;
				float: none !important;
				transform: none;
			}
		}
		@media (min-width: 769px) {
			.search-catalog .category__item.search-catalog__item {
				position: relative !important;
				box-sizing: border-box;
				padding-bottom: 50px;
			}
			.search-catalog .category__item.search-catalog__item .category__item-content,
			.search-catalog .category__item.search-catalog__item .category__item-content-right {
				position: static;
			}
			.search-catalog .category__item.search-catalog__item .category__item-content-right {
				width: 0 !important;
				height: 0;
				margin: 0 !important;
				padding: 0 !important;
				float: none !important;
				overflow: visible;
			}
			.search-catalog .category__item.search-catalog__item .btn__time-zapis {
				position: absolute;
				bottom: 8px;
				right: 8px;
				left: auto;
				z-index: 3;
				margin: 0 !important;
				float: none !important;
				transform: none;
			}
		}
		@media (max-width: 767px) {
			.search-catalog .search-catalog__item {
				align-items: flex-start;
			}
			.search-catalog .search-catalog__item .category__item-content {
				min-width: 0;
			}
			.search-catalog .search-catalog__item .category__content-info-list {
				clear: both;
				width: 100%;
				margin: 12px 0 0 0;
				padding-left: 0;
			}
			.search-catalog .search-catalog__item .category__content-info-list strong {
				display: block;
				margin-bottom: 8px;
			}
			.search-catalog .search-catalog__item .category__content-info-list ul {
				margin: 0;
				padding: 0;
			}
			.search-catalog .search-catalog__item .category__content-info-list li {
				margin-bottom: 10px;
				overflow: visible;
			}
			.search-catalog .search-catalog__item .category__content-info-list li::before {
				display: none;
			}
		}
	</style>
	<div class="category__head">
		<h1 class="vg-sr-only"><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
		<h2><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
		<?php if ($pagination && $pagination->total > 0) : ?>
			<span class="cat_head-res">Найдено поиска - <span><?php echo (int) $pagination->total; ?></span></span>
		<?php endif; ?>
		<form action="<?php echo $baseUrl; ?>" class="form-horizontal" method="get">
			<ul class="sort">
				<li>Сортировка:</li>
				<li><label class="radioBox">Новые <input type="radio" name="filter_order" value="newest"<?php echo $listOrder === 'newest' ? ' checked' : ''; ?> onchange="this.form.submit()"><span class="checkmark"></span></label></li>
				<li><label class="radioBox">Цена <input type="radio" name="filter_order" value="price"<?php echo $listOrder === 'price' ? ' checked' : ''; ?> onchange="this.form.submit()"><span class="checkmark"></span></label></li>
				<li><label class="radioBox">Дата <input type="radio" name="filter_order" value="date"<?php echo $listOrder === 'date' ? ' checked' : ''; ?> onchange="this.form.submit()"><span class="checkmark"></span></label></li>
			</ul>
			<input type="hidden" name="filter_order_Dir" value="<?php echo htmlspecialchars($listDirn, ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" name="limit" value="<?php echo $limit; ?>">
			<input type="hidden" name="cat_id" value="<?php echo $currentCatId; ?>">
			<input type="hidden" name="booking_mode" value="<?php echo htmlspecialchars($currentBookingMode, ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" name="city" value="<?php echo htmlspecialchars($currentCity, ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" name="area" value="<?php echo htmlspecialchars($currentArea, ENT_QUOTES, 'UTF-8'); ?>">
			<?php foreach ($currentHome as $home) : ?>
				<input type="hidden" name="home[]" value="<?php echo (int) $home; ?>">
			<?php endforeach; ?>
			<?php foreach ($currentPayment as $payKey) : ?>
				<input type="hidden" name="payment[]" value="<?php echo htmlspecialchars($payKey, ENT_QUOTES, 'UTF-8'); ?>">
			<?php endforeach; ?>
			<?php if ($currentChildren) : ?>
				<input type="hidden" name="children" value="1">
			<?php endif; ?>
			<input type="hidden" name="avail_date" value="<?php echo htmlspecialchars($currentAvailDate, ENT_QUOTES, 'UTF-8'); ?>">
		</form>
	</div>
	<?php include JPATH_ROOT . '/templates/ryba/html/list-category-chips.php'; ?>
	<div class="category__body">
		<div class="clearFloat">&nbsp;</div>
		<div class="category__masters">
			<?php if ($modelError !== '') : ?>
				<div class="alert alert-danger"><?php echo htmlspecialchars($modelError, ENT_QUOTES, 'UTF-8'); ?></div>
			<?php endif; ?>
			<?php if (empty($items)) : ?>
				<?php
				$vgEmpty = ['title' => 'Предложений для моделей не найдено', 'text' => 'Попробуйте изменить фильтры или загляните позже.', 'cta_label' => 'Сбросить фильтры', 'cta_url' => \Joomla\CMS\Uri\Uri::current()];
				include JPATH_ROOT . '/templates/ryba/html/empty-state.php';
				?>
			<?php else : ?>
				<?php foreach ($items as $item) :
					include __DIR__ . '/default_item.php';
				endforeach; ?>
				<?php if ($pagination && $pagination->pagesTotal > 1) : ?>
					<div class="pagination__wrap" style="clear:both"><?php
						require_once JPATH_PLUGINS . '/user/vigling/src/Helper/CatalogPaginationHelper.php';
						echo \Joomla\Plugin\User\Vigling\Helper\CatalogPaginationHelper::links($pagination);
					?></div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<div data-da=".pagination__wrap,922,1" class="category__masters-sidebar">
			<h2>Фильтр поиска моделей</h2>
			<form action="<?php echo $baseUrl; ?>" class="form-horizontal filter" method="get">
				<div class="masters-sidebar__body">
					<span class="clearable">
						<select id="city" name="city" data-placeholder="Город" class="filed__master">
							<option value=""></option>
							<?php foreach ($cities as $city) : ?>
								<option value="<?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $currentCity === $city ? ' selected' : ''; ?>><?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="clearable">
						<select id="area" name="area" data-placeholder="Район" class="filed__master">
							<option value=""></option>
							<?php foreach ($areas as $area) : ?>
								<option value="<?php echo htmlspecialchars($area, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $currentArea === $area ? ' selected' : ''; ?>><?php echo htmlspecialchars($area, ENT_QUOTES, 'UTF-8'); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="clearable">
						<select id="vyberite_spetsialnos" name="cat_id" data-placeholder="Категория" class="filed__master">
							<option value="0"></option>
							<?php foreach ($categories as $id => $cat) : ?>
								<option value="<?php echo (int) $id; ?>"<?php echo (int) $id === $currentCatId ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($cat['filter_title'] ?? $cat['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="clearable">
						<select id="booking_mode" name="booking_mode" data-placeholder="Режим записи" class="filed__master">
							<option value=""></option>
							<option value="free"<?php echo $currentBookingMode === 'free' ? ' selected' : ''; ?>>Любое время</option>
							<option value="fixed"<?php echo $currentBookingMode === 'fixed' ? ' selected' : ''; ?>>Фиксированная дата</option>
						</select>
					</span>
					<span class="clearable">
						<select id="home" name="home[]" data-placeholder="Форма работы" class="filed__master">
							<option value=""></option>
							<?php foreach ($homeOptions as $id => $label) : ?>
								<option value="<?php echo $id; ?>"<?php echo in_array($id, $currentHome, true) ? ' selected' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<?php
					$vgAvailWrapId = 'modeli-avail-date-wrap';
					$vgAvailHidden = !($currentCity !== '' || (int) $currentCatId > 0);
					include JPATH_ROOT . '/templates/ryba/html/avail-when-filter.php';
					?>
					<?php include JPATH_ROOT . '/templates/ryba/html/list-extra-filters.php'; ?>
				</div>
				<input type="hidden" name="filter_order" value="<?php echo htmlspecialchars($listOrder, ENT_QUOTES, 'UTF-8'); ?>">
				<input type="hidden" name="filter_order_Dir" value="<?php echo htmlspecialchars($listDirn, ENT_QUOTES, 'UTF-8'); ?>">
				<input type="hidden" name="limit" value="<?php echo $limit; ?>">
				<input class="submit__search" type="submit" value="Показать">
			</form>
		</div>
	</div>
</div>
<script>
function normalizeTime(time) {
	if (!time) return '09:00';
	time = String(time).trim();
	time = time.replace('.', ':');
	var parts = time.split(':');
	if (parts.length < 2) return '09:00';
	var hours = String(parseInt(parts[0], 10)).padStart(2, '0');
	var minutes = String(parseInt(parts[1], 10)).padStart(2, '0');
	return hours + ':' + minutes;
}

function timeToMinutes(time) {
	if (!time) return 0;
	var normalized = normalizeTime(time);
	var parts = normalized.split(':');
	return parseInt(parts[0] || 0, 10) * 60 + parseInt(parts[1] || 0, 10);
}

function isTimeMultipleOf15(time) {
	if (!time) return true;
	var normalized = normalizeTime(time);
	var parts = normalized.split(':');
	if (parts.length < 2) return true;
	var minutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
	return minutes % 15 === 0;
}

function validateTimeStep(timeStr) {
	if (!timeStr) return true;
	var parts = timeStr.split(':');
	if (parts.length < 2) return true;
	var minutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
	return minutes % 15 === 0;
}

function autoCorrectTimeStep(input) {
	if (!input) return;
	var val = input.value;
	if (!val) return;
	var timeMatch = val.match(/\d{2}:\d{2}$/);
	if (!timeMatch) return;
	var parts = timeMatch[0].split(':');
	var minutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
	if (minutes % 15 !== 0) {
		var rounded = Math.round(minutes / 15) * 15;
		var h = String(Math.floor(rounded / 60)).padStart(2, '0');
		var m = String(rounded % 60).padStart(2, '0');
		var newVal = val.replace(/\d{2}:\d{2}$/, h + ':' + m);
		input.value = newVal;
	}
}

function validateAndCorrectTime(input) {
	if (!input) return true;
	autoCorrectTimeStep(input);
	var val = input.value;
	if (!val) return true;
	var timeMatch = val.match(/\d{2}:\d{2}$/);
	if (!timeMatch) return true;
	return validateTimeStep(timeMatch[0]);
}

(function() {
	function padTimePart(value) {
		return value < 10 ? '0' + value : String(value);
	}

	function formatLocalSearchTime(rawUtc) {
		var value = String(rawUtc || '').trim();
		if (!value) return '';
		var normalized = value.replace(' ', 'T');
		if (!/[zZ]|[+-]\d{2}:?\d{2}$/.test(normalized)) {
			normalized += 'Z';
		}
		var date = new Date(normalized);
		if (Number.isNaN(date.getTime())) return '';

		return [
			padTimePart(date.getDate()),
			padTimePart(date.getMonth() + 1),
			date.getFullYear()
		].join('.') + ' ' + [
			padTimePart(date.getHours()),
			padTimePart(date.getMinutes())
		].join(':');
	}

	function localizeSearchTimes() {
		document.querySelectorAll('.modeli-time-utc[data-time-utc]').forEach(function(node) {
			var label = formatLocalSearchTime(node.getAttribute('data-time-utc'));
			if (label) {
				node.textContent = label;
			}
		});
	}

	function initChosen() {
		if (typeof jQuery === 'undefined' || typeof jQuery.fn.chosen === 'undefined') return;
		jQuery('.category__masters-sidebar select').chosen({
			disable_search_threshold: 100,
			allow_single_deselect: true,
			no_results_text: 'Не найдено:',
			width: '100%'
		});
		var $ = jQuery;
		var $dateWrap = $('#modeli-avail-date-wrap');
		function syncModeliAvailDate() {
			var cityVal = String($('#city').val() || '').trim();
			var catId = parseInt($('#vyberite_spetsialnos').val(), 10) || 0;
			if (cityVal !== '' || catId > 0) {
				$dateWrap.removeClass('hidden');
			} else {
				$dateWrap.addClass('hidden');
				$dateWrap.find('input.vg-avail-day, input.vg-avail-time').val('');
			}
		}
		$('#city').on('change', syncModeliAvailDate);
		$('#vyberite_spetsialnos').on('change', syncModeliAvailDate);
		syncModeliAvailDate();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function() {
			localizeSearchTimes();
			initChosen();
		});
	} else {
		localizeSearchTimes();
		initChosen();
	}
})();

(function() {
	function fixMobileSearchImages() {
		if (window.innerWidth > 820) return;
		var items = document.querySelectorAll('.search-catalog .category__item-img');
		items.forEach(function(el) {
			var img = el.querySelector('img');
			if (img) {
				img.style.display = 'block';
				img.style.width = '100%';
				img.style.height = '100%';
				img.style.objectFit = 'cover';
			}
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', fixMobileSearchImages);
	} else {
		fixMobileSearchImages();
	}
	window.addEventListener('resize', function() {
		if (window.innerWidth <= 820) {
			fixMobileSearchImages();
		}
	});
})();

document.addEventListener('DOMContentLoaded', function() {
	var filterForm = document.querySelector('.filter');
	if (filterForm) {
		filterForm.addEventListener('submit', function(e) {
			var timeInput = this.querySelector('input[name="avail_time"]');
			if (timeInput && timeInput.value && !validateTimeStep(timeInput.value)) {
				e.preventDefault();
				alert('Время должно быть кратно 15 минутам (00, 15, 30, 45)');
				return false;
			}
		});
	}
});
</script>