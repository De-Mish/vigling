<?php

\defined('_JEXEC') or die;

/**
 * Active catalog filters (city, district, payment, etc.) as removable chips.
 * Included from list views; uses variables in parent scope ($baseUrl, $currentCity, …).
 */

if (!isset($baseUrl) || $baseUrl === '') {
	return;
}

$vgChipQuery = static function (array $omitKeys) use ($baseUrl): string {
	$query = [];
	foreach ($_GET as $key => $value) {
		$key = (string) $key;
		if (in_array($key, $omitKeys, true)) {
			continue;
		}
		$query[$key] = $value;
	}
	$qs = http_build_query($query);

	return htmlspecialchars($baseUrl . ($qs !== '' ? '?' . $qs : ''), ENT_QUOTES, 'UTF-8');
};

$vgPaymentLabels = [
	'card' => 'Карта',
	'cash' => 'Наличные',
	'transfer' => 'Перевод',
];
$vgHomeLabels = [1 => 'В салоне', 2 => 'На дому', 3 => 'Мастер на дому'];

$vgChips = [];

$city = isset($currentCity) ? trim((string) $currentCity) : '';
if ($city !== '') {
	$vgChips[] = ['label' => $city, 'href' => $vgChipQuery(['city'])];
}

$area = isset($currentArea) ? trim((string) $currentArea) : '';
if ($area !== '') {
	$vgChips[] = ['label' => $area, 'href' => $vgChipQuery(['area'])];
}

$masterName = isset($currentMasterName) ? trim((string) $currentMasterName) : '';
if ($masterName !== '') {
	$vgChips[] = ['label' => $masterName, 'href' => $vgChipQuery(['master_name'])];
}

if (!empty($currentService) && (int) $currentService > 0) {
	$svcTitle = 'Услуга';
	if (!empty($services) && is_array($services) && isset($services[(int) $currentService])) {
		$svcTitle = trim((string) ($services[(int) $currentService]['title'] ?? $services[(int) $currentService] ?? 'Услуга'));
	}
	$vgChips[] = ['label' => $svcTitle !== '' ? $svcTitle : 'Услуга', 'href' => $vgChipQuery(['service', 'tag'])];
} elseif (!empty($currentTag) && (int) $currentTag > 0) {
	$tagTitle = 'Метод';
	if (!empty($tags) && is_array($tags) && isset($tags[(int) $currentTag])) {
		$tagTitle = trim((string) ($tags[(int) $currentTag]['title'] ?? $tags[(int) $currentTag] ?? 'Метод'));
	}
	$vgChips[] = ['label' => $tagTitle !== '' ? $tagTitle : 'Метод', 'href' => $vgChipQuery(['service', 'tag'])];
}

if (!empty($currentHome) && is_array($currentHome)) {
	foreach ($currentHome as $homeId) {
		$homeId = (int) $homeId;
		if ($homeId <= 0) {
			continue;
		}
		$label = $vgHomeLabels[$homeId] ?? ('Формат ' . $homeId);
		$vgChips[] = ['label' => $label, 'href' => $vgChipQuery(['home'])];
		break;
	}
}

if (!empty($currentPayment) && is_array($currentPayment)) {
	foreach ($currentPayment as $payKey) {
		$payKey = strtolower((string) $payKey);
		$vgChips[] = [
			'label' => $vgPaymentLabels[$payKey] ?? $payKey,
			'href' => $vgChipQuery(['payment']),
		];
		break;
	}
}

if (!empty($currentChildren)) {
	$vgChips[] = ['label' => 'С детьми', 'href' => $vgChipQuery(['children'])];
}

$avail = isset($currentAvailDate) ? trim((string) $currentAvailDate) : '';
if ($avail !== '') {
	$vgChips[] = ['label' => 'Дата/время', 'href' => $vgChipQuery(['avail_date', 'avail_day', 'avail_time'])];
}

if ($vgChips === []) {
	return;
}
?>
<nav class="vg-filter-active-chips" aria-label="Активные фильтры">
	<?php foreach ($vgChips as $vgChip) : ?>
		<a class="vg-filter-active-chips__chip" href="<?php echo $vgChip['href']; ?>"><?php echo htmlspecialchars($vgChip['label'], ENT_QUOTES, 'UTF-8'); ?><span class="vg-filter-active-chips__x" aria-hidden="true">×</span></a>
	<?php endforeach; ?>
</nav>