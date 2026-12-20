<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;
use Viglin\Component\Orders\Site\Helper\ReviewHelper;

if (!class_exists(ReviewHelper::class)) {
	require_once JPATH_SITE . '/components/com_orders/src/Helper/ReviewHelper.php';
}

/**
 * @var object $item
 * @var string $role client|master
 * @var string $token
 * @var string $returnEncoded
 * @var bool $isPast
 * @var array<string, object> $reviewsByDirection
 */
$role = $role ?? 'client';
$isPast = !empty($isPast);
$reviewsByDirection = is_array($reviewsByDirection ?? null) ? $reviewsByDirection : [];
$ownDirection = $role === 'master'
	? ReviewHelper::DIRECTION_MASTER_TO_CLIENT
	: ReviewHelper::DIRECTION_CLIENT_TO_MASTER;
$otherDirection = $role === 'master'
	? ReviewHelper::DIRECTION_CLIENT_TO_MASTER
	: ReviewHelper::DIRECTION_MASTER_TO_CLIENT;
$ownReview = $reviewsByDirection[$ownDirection] ?? null;
$otherReview = $reviewsByDirection[$otherDirection] ?? null;
$ownComment = $role === 'master'
	? trim((string) ($item->master_after_comment ?? ''))
	: trim((string) ($item->client_after_comment ?? ''));
$otherComment = $role === 'master'
	? trim((string) ($item->client_after_comment ?? ''))
	: trim((string) ($item->master_after_comment ?? ''));
$ownCommentLabel = 'Ваш комментарий';
$otherCommentLabel = $role === 'master' ? 'Комментарий клиента' : 'Комментарий мастера';
$ownReviewLabel = $role === 'master' ? 'Ваш отзыв о клиенте' : 'Ваш отзыв о мастере';
$otherReviewLabel = $role === 'master' ? 'Отзыв клиента' : 'Отзыв мастера';
$reviewAction = Route::_('index.php?option=com_orders&task=orders.review');
$commentAction = Route::_('index.php?option=com_orders&task=orders.commentAfter');
$ownRating = $ownReview ? (int) $ownReview->rating : 0;
$defaultRating = $ownRating > 0 ? $ownRating : 5;
$ownText = $ownReview ? trim((string) ($ownReview->review_text ?? '')) : '';
$ownAnonymous = $ownReview ? (int) ($ownReview->is_anonymous ?? 0) === 1 : false;
$feedbackId = (int) ($item->id ?? 0) . '-' . htmlspecialchars($role, ENT_QUOTES, 'UTF-8');
?>
<?php if ($isPast) : ?>
<div class="order-feedback vg-ds-order-feedback">
	<?php if ($otherReview) : ?>
	<section class="vg-ds-order-feedback__section" aria-label="<?php echo htmlspecialchars($otherReviewLabel); ?>">
		<div class="order-review-card vg-ds-review-readonly">
			<div class="order-review-card__head"><?php echo htmlspecialchars($otherReviewLabel); ?>: <?php echo htmlspecialchars(ReviewHelper::displayName($otherReview)); ?></div>
			<div class="order-review-card__rating vg-ds-review-readonly__stars" data-rating="<?php echo (int) $otherReview->rating; ?>" aria-label="Оценка <?php echo (int) $otherReview->rating; ?> из 5"></div>
			<?php if (trim((string) ($otherReview->review_text ?? '')) !== '') : ?>
				<div class="order-review-card__text"><?php echo htmlspecialchars((string) $otherReview->review_text); ?></div>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="vg-ds-order-feedback__section">
		<form method="post" action="<?php echo $commentAction; ?>" class="order-feedback-form vg-ds-order-feedback__comment">
			<input type="hidden" name="<?php echo $token; ?>" value="1">
			<input type="hidden" name="id" value="<?php echo (int) $item->id; ?>">
			<input type="hidden" name="return" value="<?php echo $returnEncoded; ?>">
			<h3 class="vg-ds-order-feedback__title"><?php echo htmlspecialchars($ownCommentLabel); ?></h3>
			<?php if ($otherComment !== '') : ?>
				<p class="vg-ds-order-feedback__muted"><?php echo htmlspecialchars($otherCommentLabel . ': ' . $otherComment); ?></p>
			<?php endif; ?>
			<textarea id="after-comment-<?php echo $feedbackId; ?>" name="after_comment" rows="3" maxlength="500" class="vg-ds-order-feedback__textarea" placeholder="Комментарий к прошедшей записи"><?php echo htmlspecialchars($ownComment); ?></textarea>
			<button type="submit" class="btn vg-ds-order-feedback__btn-secondary">Сохранить комментарий</button>
		</form>
	</section>

	<section class="vg-ds-order-feedback__section vg-ds-order-feedback__section--review">
		<form method="post" action="<?php echo $reviewAction; ?>" class="order-feedback-form vg-ds-order-feedback__review">
			<input type="hidden" name="<?php echo $token; ?>" value="1">
			<input type="hidden" name="id" value="<?php echo (int) $item->id; ?>">
			<input type="hidden" name="return" value="<?php echo $returnEncoded; ?>">
			<h3 class="vg-ds-order-feedback__title"><?php echo htmlspecialchars($ownReviewLabel); ?></h3>
			<fieldset class="vg-ds-rating">
				<legend class="vg-ds-rating__legend">Оценка</legend>
				<div class="vg-ds-rating__row">
					<div class="vg-ds-rating__stars">
						<?php for ($r = 1; $r <= 5; $r++) : ?>
						<label class="vg-ds-rating__star">
							<input type="radio" name="rating" value="<?php echo $r; ?>"<?php echo $defaultRating === $r ? ' checked' : ''; ?> required>
							<span aria-hidden="true">★</span>
						</label>
						<?php endfor; ?>
					</div>
					<output class="vg-ds-rating__value" data-vg-rating-out><?php echo number_format($defaultRating, 1, '.', ''); ?></output>
				</div>
			</fieldset>
			<label class="vg-ds-order-feedback__label" for="review-text-<?php echo $feedbackId; ?>">Текст отзыва</label>
			<textarea id="review-text-<?php echo $feedbackId; ?>" name="review_text" rows="3" maxlength="1000" class="vg-ds-order-feedback__textarea" placeholder="Расскажите о визите"><?php echo htmlspecialchars($ownText); ?></textarea>
			<label class="vg-ds-order-feedback__checkbox">
				<input type="checkbox" name="anonymous" value="1"<?php echo $ownAnonymous ? ' checked' : ''; ?>>
				Анонимный отзыв
			</label>
			<button type="submit" class="btn vg-ds-order-feedback__btn-primary"><?php echo $ownReview ? 'Обновить отзыв' : 'Оставить отзыв'; ?></button>
		</form>
	</section>
</div>
<?php endif; ?>