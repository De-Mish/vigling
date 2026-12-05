<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

$profileUrl = rtrim(Uri::root(true), '/') . '/' . (int) ($item->master_id ?? 0);
$profileUrl .= (strpos($profileUrl, '?') === false ? '?' : '&') . 'source=catalog';

$masterFields = $fieldsByUser[(int) ($item->master_id ?? 0)] ?? [];
$sity = trim((string) ($masterFields['sity'] ?? ''));
$area = trim((string) ($masterFields['area'] ?? ''));
$street = trim((string) ($masterFields['street'] ?? ''));
$house = trim((string) ($masterFields['house_number'] ?? ''));
$addr = implode(', ', array_filter([$sity, $area, $street, $house]));
$about = trim((string) ($masterFields['about'] ?? ''));
$avatar = trim((string) ($masterFields['avatar'] ?? ''));
$portfolioRaw = trim((string) ($masterFields['portfolio_field'] ?? ''));
$homeVal = $masterFields['home'] ?? '';
$homeLabels = [1 => 'В салоне', 2 => 'Вызов на дом', 3 => 'Мастер на дому'];
$homeParts = [];
if ($homeVal !== '' && $homeVal !== '[]') {
	$decoded = json_decode((string) $homeVal, true);
	if (is_array($decoded)) {
		foreach ($decoded as $value) {
			if (isset($homeLabels[(int) $value])) {
				$homeParts[] = $homeLabels[(int) $value];
			}
		}
	}
}

$resolveImageUrl = static function (string $rawValue, bool $preferPortfolio = false): string {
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
	if (stripos($clean, 'images/portfolio/') === 0 || stripos($clean, 'images/profiler/') === 0 || stripos($clean, 'images/') === 0) {
		return '/' . $clean;
	}
	if ($preferPortfolio || stripos($clean, 'portfolio/') === 0) {
		if (stripos($clean, 'portfolio/') === 0) {
			return '/images/' . $clean;
		}
		return '/images/portfolio/' . $clean;
	}
	return '/images/profiler/' . $clean;
};

$extractFirstPortfolioImage = static function (string $rawValue, callable $resolver): string {
	$rawValue = trim($rawValue);
	if ($rawValue === '') {
		return '';
	}
	$decoded = json_decode($rawValue, true);
	$candidates = [];
	if (is_array($decoded)) {
		$iterator = new RecursiveIteratorIterator(new RecursiveArrayIterator($decoded));
		foreach ($iterator as $value) {
			if (is_scalar($value)) {
				$candidates[] = (string) $value;
			}
		}
	} else {
		$candidates[] = $rawValue;
	}
	foreach ($candidates as $candidate) {
		$url = $resolver($candidate, true);
		if ($url !== '') {
			return $url;
		}
	}
	return '';
};

$portfolioImage = $extractFirstPortfolioImage($portfolioRaw, $resolveImageUrl);
$avatarImage = $resolveImageUrl($avatar, false);
$courseImage = trim((string) ($item->media_path ?? ''));
$courseImageUrl = '';
if ($courseImage !== '') {
	if (stripos(str_replace('\\', '/', $courseImage), 'images/course/') !== false
		|| stripos(str_replace('\\', '/', ltrim($courseImage, '/')), 'course_') === 0) {
		if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class)) {
			require_once JPATH_PLUGINS . '/user/vigling/src/Helper/ImageUploadHelper.php';
		}
		$courseImageUrl = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::webUrl($courseImage, true);
	}
	if ($courseImageUrl === '') {
		$courseImageUrl = $resolveImageUrl($courseImage, false);
	}
}

if ($courseImageUrl !== '') {
	$cardImage = $courseImageUrl;
} else {
	$cardImage = $portfolioImage !== '' ? $portfolioImage : ($avatarImage !== '' ? $avatarImage : '/images/service4.png');
}
if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::class)) {
	require_once JPATH_PLUGINS . '/user/vigling/src/Helper/ImageUploadHelper.php';
}
$cardImage = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::webUrl($cardImage, true);
$avatarImage = \Joomla\Plugin\User\Vigling\Helper\ImageUploadHelper::avatarWebUrl($avatarImage, (int) ($item->master_id ?? 0), true);

$imgStyle = '--rd-img: url(\'' . htmlspecialchars(str_replace([' ', '(', ')', "'", '"'], ['%20', '%28', '%29', '%27', '%22'], $cardImage), ENT_QUOTES, 'UTF-8') . '\'); background-image: url(\'' . htmlspecialchars(str_replace([' ', '(', ')', "'", '"'], ['%20', '%28', '%29', '%27', '%22'], $cardImage), ENT_QUOTES, 'UTF-8') . '\');';
$masterAvatarStyle = $avatarImage !== '' ? 'background-image: url(\'' . htmlspecialchars(str_replace([' ', '(', ')', "'", '"'], ['%20', '%28', '%29', '%27', '%22'], $avatarImage), ENT_QUOTES, 'UTF-8') . '\'); background-size: cover;' : 'background-image: url(/templates/ryba/images/master.png); background-size: cover;';

$courseTitle = trim((string) ($item->title ?? $item->description ?? ''));
$courseDescription = trim((string) ($item->description ?? ''));

// Some datasets store placeholder form labels instead of real values.
// Hide those so cards stay minimal (normalize NBSP/extra whitespace/HTML wrapping).
$normalizePlaceholder = static function (string $v): string {
	$v = trim($v);
	if ($v === '') {
		return '';
	}
	// Convert NBSP (&nbsp; => U+00A0) to normal space.
	$v = str_replace("\xc2\xa0", ' ', $v);
	// If it's coming encoded/wrapped, normalize it.
	$v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$v = strip_tags($v);
	// Collapse whitespace runs.
	$v = preg_replace('/\s+/u', ' ', $v);
	return trim($v);
};

$courseTitleNorm = $normalizePlaceholder($courseTitle);
$courseDescNorm  = $normalizePlaceholder($courseDescription);

if (preg_match('/^Название\s+курса\s*:?\s*$/u', $courseTitleNorm)) {
	$courseTitle = '';
}
if (preg_match('/^Описание\s*:?\s*$/u', $courseDescNorm)) {
	$courseDescription = '';
}
$categoryTitle = trim((string) ($item->category_title ?? ''));
$price = (int) ($item->price ?? 0);
$durationMin = (int) ($item->duration_min ?? 0);
$capacity = (int) ($item->capacity ?? 1);
$bookingMode = trim((string) ($item->booking_mode ?? 'free'));
$slotStartUtc = trim((string) ($item->starts_at_utc ?? ''));
$slotLabel = '';
if ($slotStartUtc !== '') {
	try {
		$slotDate = new DateTimeImmutable($slotStartUtc, new DateTimeZone('UTC'));
		$slotLabel = $slotDate->format('d.m.Y H:i');
	} catch (\Throwable $e) {
		$slotLabel = $slotStartUtc;
	}
}
?>
<div class="category__item course-catalog__item" data-address="<?php echo htmlspecialchars($addr, ENT_QUOTES, 'UTF-8'); ?>">
<div class="category__item-img" style="<?php echo $imgStyle; ?>">
	<span class="rd-badges"><span class="rd-b rd-b--ink">Курс</span><?php if ($categoryTitle !== '') : ?><span class="rd-b rd-b--glass"><?php echo htmlspecialchars($categoryTitle, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?></span>
	<img src="<?php echo htmlspecialchars($cardImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($courseTitle !== '' ? $courseTitle : 'Курс', ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
</div>
	<div class="category__item-content">
		<div class="category__item-content-left">
			<div class="category__content-info">
				<?php $mhName = (string) ($item->master_name ?? ''); $mhUrl = $profileUrl; $mhAvatarStyle = $masterAvatarStyle; $mhFields = $masterFields; include JPATH_ROOT . '/templates/ryba/html/list-item-mhead.php'; ?>
				<div class="card-head">
					<a class="category_cinfo-name" href="<?php echo $profileUrl; ?>"><?php echo htmlspecialchars($courseTitle !== '' ? $courseTitle : 'Курс', ENT_QUOTES, 'UTF-8'); ?></a>
					<span class="card-price"><?php echo htmlspecialchars(number_format((float) $price, 0, '.', ' '), ENT_QUOTES, 'UTF-8'); ?> ₽</span>
					<?php if ($categoryTitle !== '') : ?>
						<span class="category_cinfo-chip"><?php echo htmlspecialchars($categoryTitle, ENT_QUOTES, 'UTF-8'); ?></span>
					<?php endif; ?>
				</div>
				<?php if ($courseDescription !== '' && $courseDescription !== $courseTitle) : ?>
					<span class="category_cinfo-spec"><?php echo htmlspecialchars(mb_substr($courseDescription, 0, 150), ENT_QUOTES, 'UTF-8') . (mb_strlen($courseDescription) > 150 ? '…' : ''); ?></span>
				<?php endif; ?>
				<?php $listExtraFields = $masterFields; include JPATH_ROOT . '/templates/ryba/html/list-item-specialties.php'; ?>
				<?php if ($addr !== '') : ?>
					<span class="category_cinfo-address"><i class="fa fa-map-marker" aria-hidden="true"></i> <?php echo htmlspecialchars($addr, ENT_QUOTES, 'UTF-8'); ?></span>
				<?php endif; ?>
				<span class="card-facts">
					<span class="vg-meta"><i class="vg-i vg-i--clock" aria-hidden="true"></i><span><?php echo (int) $durationMin; ?> мин</span></span>
					<span class="vg-meta"><i class="vg-i vg-i--seat" aria-hidden="true"></i><span><?php echo $capacity > 0 ? (int) $capacity : 1; ?> мест</span></span>
					<span class="vg-meta"><i class="vg-i vg-i--cal" aria-hidden="true"></i><span><?php if ($slotLabel !== '') : ?><span class="kurs-time-utc" data-time-utc="<?php echo htmlspecialchars($slotStartUtc, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8'); ?></span><?php else : ?><?php echo $bookingMode === 'fixed' ? 'Фиксированная дата' : 'Любое время'; ?><?php endif; ?></span></span>
				</span>
			</div>
		</div>
		<div class="category__item-content-right">
			<a class="btn__time-zapis" href="<?php echo $profileUrl; ?>">Записаться</a>
		</div>
	</div>
</div>