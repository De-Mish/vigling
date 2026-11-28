<?php
\defined('_JEXEC') or die;

/**
 * Shared empty state. Expects $vgEmpty = ['title' => string, 'text' => string, 'cta_label' => string, 'cta_url' => string].
 */
$vgEmpty = (array) ($vgEmpty ?? []);
$vgEmptyTitle = trim((string) ($vgEmpty['title'] ?? ''));
$vgEmptyText = trim((string) ($vgEmpty['text'] ?? ''));
$vgEmptyCtaLabel = trim((string) ($vgEmpty['cta_label'] ?? ''));
$vgEmptyCtaUrl = trim((string) ($vgEmpty['cta_url'] ?? ''));
?>
<div class="vg-empty" role="status">
	<span class="vg-empty__icon" aria-hidden="true"></span>
	<?php if ($vgEmptyTitle !== '') : ?>
		<h3 class="vg-empty__title"><?php echo htmlspecialchars($vgEmptyTitle, ENT_QUOTES, 'UTF-8'); ?></h3>
	<?php endif; ?>
	<?php if ($vgEmptyText !== '') : ?>
		<p class="vg-empty__text"><?php echo htmlspecialchars($vgEmptyText, ENT_QUOTES, 'UTF-8'); ?></p>
	<?php endif; ?>
	<?php if ($vgEmptyCtaLabel !== '' && $vgEmptyCtaUrl !== '') : ?>
		<a class="vg-empty__cta" href="<?php echo htmlspecialchars($vgEmptyCtaUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($vgEmptyCtaLabel, ENT_QUOTES, 'UTF-8'); ?></a>
	<?php endif; ?>
</div>
