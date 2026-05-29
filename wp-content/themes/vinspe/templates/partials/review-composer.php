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
    'photography' => ['label' => vinspe_lang() === 'en' ? 'Photography' : __('Fotografia',    'vinspe'), 'tip' => vinspe_lang() === 'en' ? 'Visual quality'               : __('Visuais do clipe', 'vinspe')],
    'creativity'  => ['label' => vinspe_lang() === 'en' ? 'Creativity'  : __('Criatividade',  'vinspe'), 'tip' => vinspe_lang() === 'en' ? 'Script and artistic creativity': __('Roteiro e criatividade artistica', 'vinspe')],
    'music'       => ['label' => vinspe_lang() === 'en' ? 'Music match' : __('Match musical', 'vinspe'), 'tip' => vinspe_lang() === 'en' ? 'Clip relates to lyrics/melody': __('Relacao do clipe com a letra e melodia', 'vinspe')],
    'editing'     => ['label' => vinspe_lang() === 'en' ? 'Editing'     : __('Edicao',        'vinspe'), 'tip' => vinspe_lang() === 'en' ? 'Rhythm, cuts and editing'     : __('Ritmo, cortes e montagem', 'vinspe')],
];
$isEn = vinspe_lang() === 'en';
?>
<section id="review-composer" class="review-composer review-form-section" aria-labelledby="review-composer-title">
    <div class="review-composer__header">
        <div>
            <p class="review-composer__eyebrow"><?php echo esc_html($isEn ? 'Your opinion' : 'Sua opiniao'); ?></p>
            <h2 id="review-composer-title"><?php echo esc_html($isEdit ? ($isEn ? 'Edit review' : __('Editar avaliação', 'vinspe')) : ($isEn ? 'Rate music video' : __('Avaliar videoclipe', 'vinspe'))); ?></h2>
        </div>
        <div class="review-composer__score">
            <span class="review-composer__score-value"><?php echo esc_html(number_format($rating, 1)); ?></span>
            <span><?php echo esc_html($isEn ? 'score' : 'nota'); ?></span>
        </div>
    </div>
    <?php if ($isEdit) : ?>
        <div class="review-composer__locked" data-review-locked>
            <div>
                <span class="review-composer__locked-kicker"><?php echo esc_html($isEn ? 'Your review has been published' : 'Sua avaliacao ja foi publicada'); ?></span>
                <strong><?php echo esc_html(number_format($rating, 1)); ?> / 10</strong>
                <?php if ($text !== '') : ?>
                    <p><?php echo esc_html(wp_trim_words($text, 22)); ?></p>
                <?php endif; ?>
            </div>
            <button type="button" class="review-composer__edit-btn" data-review-edit-toggle>
                <?php echo esc_html($isEn ? 'Edit review' : 'Editar avaliacao'); ?>
            </button>
        </div>
    <?php endif; ?>
    <div class="review-form__status" role="status" aria-live="polite"></div>

    <form class="review-composer__form review-form" data-mv-id="<?php echo esc_attr((string) $mvId); ?>" <?php if ($isEdit) : ?>data-review-id="<?php echo esc_attr((string) $reviewId); ?>" hidden<?php endif; ?>>
        <?php wp_nonce_field('vinspe_review_' . $mvId, 'vinspe_review_nonce'); ?>

        <fieldset class="review-form__fieldset">
            <legend class="review-form__legend"><?php echo esc_html($isEn ? 'Overall score' : 'Nota geral'); ?></legend>
            <div class="rating-input rating-input--half-star" role="group" aria-label="<?php echo esc_attr($isEn ? 'Score from 0 to 10 (half-point steps)' : 'Nota de 0 a 10 (meias notas)'); ?>" aria-valuemin="0" aria-valuemax="10" aria-valuenow="<?php echo esc_attr(number_format($rating, 1)); ?>">
                <?php for ($i = 1; $i <= 10; $i++) :
                    $halfVal = $i - 0.5;
                    $fullVal = (float) $i;
                ?>
                    <span class="rating-input__star-wrap">
                        <button type="button"
                            class="rating-input__star rating-input__star--half<?php echo $rating >= $halfVal ? ' is-active' : ''; ?>"
                            data-value="<?php echo esc_attr(number_format($halfVal, 1)); ?>"
                            aria-label="<?php echo esc_attr(sprintf($isEn ? 'Score %.1f' : 'Nota %.1f', $halfVal)); ?>"
                            aria-pressed="<?php echo $rating >= $halfVal ? 'true' : 'false'; ?>"
                            tabindex="-1">
                        </button>
                        <button type="button"
                            class="rating-input__star rating-input__star--full<?php echo $rating >= $fullVal ? ' is-active' : ''; ?>"
                            data-value="<?php echo esc_attr(number_format($fullVal, 1)); ?>"
                            aria-label="<?php echo esc_attr(sprintf($isEn ? 'Score %.1f' : 'Nota %.1f', $fullVal)); ?>"
                            aria-pressed="<?php echo $rating >= $fullVal ? 'true' : 'false'; ?>">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"></path></svg>
                        </button>
                    </span>
                <?php endfor; ?>
                <output class="rating-input__value"><?php echo esc_html(number_format($rating, 1)); ?></output>
            </div>
            <input type="hidden" name="rating" value="<?php echo esc_attr(number_format($rating, 1)); ?>" />
        </fieldset>

        <details class="review-form__subratings">
            <summary><?php echo esc_html($isEn ? 'Refine by category' : 'Refinar por categoria'); ?></summary>
            <div class="review-form__subratings-grid">
                <?php foreach ($subRatings as $key => $sub) : ?>
                    <label class="review-form__sublabel">
                        <span class="review-form__sublabel-text">
                            <?php echo esc_html($sub['label']); ?>
                            <span class="review-form__sublabel-tip" title="<?php echo esc_attr($sub['tip']); ?>" aria-label="<?php echo esc_attr($sub['tip']); ?>">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                            </span>
                        </span>
                        <input type="number" name="rating_<?php echo esc_attr($key); ?>" min="0" max="10" step="0.1" placeholder="0.0" />
                    </label>
                <?php endforeach; ?>
            </div>
        </details>

        <label>
            <span><?php echo esc_html($isEn ? 'Review' : 'Review'); ?></span>
            <textarea name="review_text" rows="5" maxlength="5000" placeholder="<?php echo esc_attr($isEn ? 'What did this music video make you feel?' : 'O que esse videoclipe te fez sentir?'); ?>"><?php echo esc_textarea($text); ?></textarea>
        </label>

        <button class="btn btn--primary" type="submit"><?php echo esc_html($isEdit ? ($isEn ? 'Save review' : __('Salvar review', 'vinspe')) : ($isEn ? 'Publish review' : __('Publicar review', 'vinspe'))); ?></button>
    </form>
</section>

