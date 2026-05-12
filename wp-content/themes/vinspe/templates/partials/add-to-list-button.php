<?php

declare(strict_types=1);

$music_video_id = (int) ($music_video_id ?? $mv->id ?? 0);
?>
<button
    class="btn-icon btn-list-add vinspe-action-btn vinspe-action-btn--add"
    type="button"
    data-list-add
    data-mv-id="<?php echo esc_attr((string) $music_video_id); ?>"
    aria-label="<?php esc_attr_e('Adicionar à lista', 'vinspe'); ?>"
    aria-haspopup="dialog"
>
    <span class="vinspe-action-btn__ripple" aria-hidden="true"></span>
    <svg class="vinspe-action-btn__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M12 5v14M5 12h14"></path>
    </svg>
    <span class="vinspe-action-btn__tooltip"><?php esc_html_e('Adicionar à lista', 'vinspe'); ?></span>
</button>
