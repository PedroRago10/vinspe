<?php

declare(strict_types=1);

/**
 * Partial template: Review submission form.
 *
 * Expected variables:
 *   @var int         $mvId        Music video ID.
 *   @var object|null $userReview  Existing review for pre-fill (edit mode).
 *
 * Requirement 3.1  — Accept rating 0.0–10.0.
 * Requirement 3.2  — Optional sub-ratings.
 * Requirement 12.2 — CSRF via WP nonce.
 * Requirement 14.6 — Full ARIA support, keyboard navigation.
 */

if (!is_user_logged_in()) {
    return;
}

$mvId      = (int) ($mvId ?? 0);
$isEdit    = isset($userReview) && $userReview !== null;
$reviewId  = $isEdit ? (int) ($userReview->id ?? 0) : 0;
$rating    = $isEdit ? (float) ($userReview->rating ?? 0) : 0;
$text      = $isEdit ? esc_textarea((string) ($userReview->review_text ?? '')) : '';

$subRatings = [
    'direction'   => ['label' => __('Direção', 'vinspe'),    'value' => $isEdit ? (float) ($userReview->rating_direction ?? 0) : 0],
    'photography' => ['label' => __('Fotografia', 'vinspe'), 'value' => $isEdit ? (float) ($userReview->rating_photography ?? 0) : 0],
    'music'       => ['label' => __('Música', 'vinspe'),     'value' => $isEdit ? (float) ($userReview->rating_music ?? 0) : 0],
    'editing'     => ['label' => __('Edição', 'vinspe'),     'value' => $isEdit ? (float) ($userReview->rating_editing ?? 0) : 0],
    'creativity'  => ['label' => __('Criatividade', 'vinspe'), 'value' => $isEdit ? (float) ($userReview->rating_creativity ?? 0) : 0],
];
?>
<section
    class="review-form-section"
    aria-labelledby="review-form-heading"
>
    <h3 id="review-form-heading" class="review-form-section__title">
        <?php echo $isEdit ? esc_html__('Editar sua avaliação', 'vinspe') : esc_html__('Avaliar este videoclipe', 'vinspe'); ?>
    </h3>

    <!-- Status live region -->
    <div
        class="review-form__status"
        role="status"
        aria-live="polite"
        aria-atomic="true"
    ></div>

    <form
        class="review-form"
        id="review-form-<?php echo esc_attr((string) $mvId); ?>"
        novalidate
        data-mv-id="<?php echo esc_attr((string) $mvId); ?>"
        <?php if ($isEdit) : ?>data-review-id="<?php echo esc_attr((string) $reviewId); ?>"<?php endif; ?>
        aria-label="<?php echo $isEdit ? esc_attr__('Formulário de edição de avaliação', 'vinspe') : esc_attr__('Formulário de avaliação', 'vinspe'); ?>"
    >
        <?php wp_nonce_field('vinspe_review_' . $mvId, 'vinspe_review_nonce'); ?>

        <!-- Main rating -->
        <fieldset class="review-form__fieldset">
            <legend class="review-form__legend">
                <?php esc_html_e('Nota geral', 'vinspe'); ?>
                <span class="review-form__required" aria-hidden="true">*</span>
            </legend>

            <div
                class="rating-input"
                role="group"
                aria-label="<?php esc_attr_e('Selecione uma nota de 0 a 10', 'vinspe'); ?>"
                aria-required="true"
                aria-valuenow="<?php echo esc_attr(number_format($rating, 1)); ?>"
                aria-valuemin="0"
                aria-valuemax="10"
            >
                <?php for ($i = 1; $i <= 10; $i++) : ?>
                    <button
                        type="button"
                        class="rating-input__star<?php echo $rating >= $i ? ' is-active' : ''; ?>"
                        data-value="<?php echo esc_attr((string) $i); ?>"
                        aria-label="<?php echo esc_attr(sprintf(__('Nota %d', 'vinspe'), $i)); ?>"
                        aria-pressed="<?php echo $rating >= $i ? 'true' : 'false'; ?>"
                    >
                        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" width="24" height="24">
                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                        </svg>
                    </button>
                <?php endfor; ?>

                <output class="rating-input__value" aria-live="polite" aria-atomic="true">
                    <?php echo esc_html(number_format($rating, 1)); ?>
                </output>
            </div>

            <input
                type="hidden"
                name="rating"
                value="<?php echo esc_attr(number_format($rating, 1)); ?>"
                aria-required="true"
            />
        </fieldset>

        <!-- Sub-ratings (optional) -->
        <details class="review-form__subratings">
            <summary class="review-form__subratings-toggle">
                <?php esc_html_e('Notas por dimensão (opcional)', 'vinspe'); ?>
            </summary>

            <div class="review-form__subratings-grid">
                <?php foreach ($subRatings as $key => $sub) : ?>
                    <div class="review-form__subrating">
                        <label
                            for="rating-<?php echo esc_attr($key); ?>"
                            class="review-form__sublabel"
                        >
                            <?php echo esc_html($sub['label']); ?>
                        </label>
                        <input
                            type="number"
                            id="rating-<?php echo esc_attr($key); ?>"
                            name="rating_<?php echo esc_attr($key); ?>"
                            class="review-form__subinput"
                            min="0"
                            max="10"
                            step="0.5"
                            value="<?php echo esc_attr(number_format($sub['value'], 1)); ?>"
                            placeholder="0.0"
                            aria-label="<?php echo esc_attr(sprintf(__('Nota para %s (0 a 10)', 'vinspe'), $sub['label'])); ?>"
                        />
                    </div>
                <?php endforeach; ?>
            </div>
        </details>

        <!-- Review text -->
        <div class="review-form__field">
            <label for="review-text-<?php echo esc_attr((string) $mvId); ?>" class="review-form__label">
                <?php esc_html_e('Texto da avaliação (opcional)', 'vinspe'); ?>
            </label>
            <textarea
                id="review-text-<?php echo esc_attr((string) $mvId); ?>"
                name="review_text"
                class="review-form__textarea"
                rows="5"
                maxlength="5000"
                placeholder="<?php esc_attr_e('Escreva sua opinião sobre este videoclipe…', 'vinspe'); ?>"
                aria-label="<?php esc_attr_e('Texto da avaliação', 'vinspe'); ?>"
                aria-describedby="review-text-hint-<?php echo esc_attr((string) $mvId); ?>"
            ><?php echo $text; ?></textarea>
            <span
                id="review-text-hint-<?php echo esc_attr((string) $mvId); ?>"
                class="review-form__hint"
            >
                <?php esc_html_e('Máximo 5000 caracteres.', 'vinspe'); ?>
            </span>
        </div>

        <!-- Submit -->
        <div class="review-form__actions">
            <button
                type="submit"
                class="btn btn--primary review-form__submit"
                aria-label="<?php echo $isEdit ? esc_attr__('Salvar alterações na avaliação', 'vinspe') : esc_attr__('Publicar avaliação', 'vinspe'); ?>"
            >
                <?php echo $isEdit ? esc_html__('Salvar alterações', 'vinspe') : esc_html__('Publicar avaliação', 'vinspe'); ?>
            </button>

            <?php if ($isEdit) : ?>
                <button
                    type="button"
                    class="btn btn--ghost review-form__cancel"
                    aria-label="<?php esc_attr_e('Cancelar edição', 'vinspe'); ?>"
                >
                    <?php esc_html_e('Cancelar', 'vinspe'); ?>
                </button>
            <?php endif; ?>
        </div>

    </form>
</section>
