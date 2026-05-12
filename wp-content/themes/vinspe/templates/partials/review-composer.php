<?php

declare(strict_types=1);

if (!is_user_logged_in()) {
    return;
}

$mvId = (int) ($mvId ?? $mv->id ?? 0);
$isEdit = isset($userReview) && $userReview !== null;
$reviewId = $isEdit ? (int) ($userReview->id ?? 0) : 0;
$rating = $isEdit ? (float) ($userReview->rating ?? 0) : 0.0;
$text = $isEdit ? (string) ($userReview->review_text ?? '') : '';
$subRatings = [
    'direction' => __('Direção', 'vinspe'),
    'photography' => __('Fotografia', 'vinspe'),
    'music' => __('Música', 'vinspe'),
    'editing' => __('Edição', 'vinspe'),
    'creativity' => __('Criatividade', 'vinspe'),
];
?>
<section id="review-composer" class="review-composer review-form-section" aria-labelledby="review-composer-title">
    <h2 id="review-composer-title"><?php echo esc_html($isEdit ? __('Editar avaliação', 'vinspe') : __('Avaliar videoclipe', 'vinspe')); ?></h2>
    <div class="review-form__status" role="status" aria-live="polite"></div>

    <form class="review-composer__form review-form" data-mv-id="<?php echo esc_attr((string) $mvId); ?>" <?php if ($isEdit) : ?>data-review-id="<?php echo esc_attr((string) $reviewId); ?>"<?php endif; ?>>
        <?php wp_nonce_field('vinspe_review_' . $mvId, 'vinspe_review_nonce'); ?>

        <fieldset class="review-form__fieldset">
            <legend class="review-form__legend"><?php esc_html_e('Nota geral', 'vinspe'); ?></legend>
            <div class="rating-input" role="group" aria-label="<?php esc_attr_e('Nota de 0 a 10', 'vinspe'); ?>" aria-valuemin="0" aria-valuemax="10" aria-valuenow="<?php echo esc_attr(number_format($rating, 1)); ?>">
                <?php for ($i = 1; $i <= 10; $i++) : ?>
                    <button type="button" class="rating-input__star<?php echo $rating >= $i ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr((string) $i); ?>" aria-label="<?php echo esc_attr(sprintf(__('Nota %d', 'vinspe'), $i)); ?>" aria-pressed="<?php echo $rating >= $i ? 'true' : 'false'; ?>">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"></path></svg>
                    </button>
                <?php endfor; ?>
                <output class="rating-input__value"><?php echo esc_html(number_format($rating, 1)); ?></output>
            </div>
            <input type="hidden" name="rating" value="<?php echo esc_attr(number_format($rating, 1)); ?>" />
        </fieldset>

        <details class="review-form__subratings">
            <summary><?php esc_html_e('Subnotas opcionais', 'vinspe'); ?></summary>
            <div class="review-form__subratings-grid">
                <?php foreach ($subRatings as $key => $label) : ?>
                    <label>
                        <span><?php echo esc_html($label); ?></span>
                        <input type="number" name="rating_<?php echo esc_attr($key); ?>" min="0" max="10" step="0.1" placeholder="0.0" />
                    </label>
                <?php endforeach; ?>
            </div>
        </details>

        <label>
            <span><?php esc_html_e('Review', 'vinspe'); ?></span>
            <textarea name="review_text" rows="5" maxlength="5000" placeholder="<?php esc_attr_e('O que esse videoclipe te fez sentir?', 'vinspe'); ?>"><?php echo esc_textarea($text); ?></textarea>
        </label>

        <button class="btn btn--primary" type="submit"><?php echo esc_html($isEdit ? __('Salvar review', 'vinspe') : __('Publicar review', 'vinspe')); ?></button>
    </form>
</section>
