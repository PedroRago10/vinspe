<?php

declare(strict_types=1);

$music_video_id = (int) ($music_video_id ?? $mv->id ?? 0);
$is_listed = (bool) ($is_listed ?? in_array($music_video_id, $userListedVideoIds ?? [], true));
?>
<button
    class="btn-icon btn-list-add vinspe-action-btn vinspe-action-btn--add<?php echo $is_listed ? ' is-active' : ''; ?>"
    type="button"
    data-list-add
    data-mv-id="<?php echo esc_attr((string) $music_video_id); ?>"
    aria-label="<?php echo esc_attr($is_listed
        ? (vinspe_lang() === 'en' ? 'Already in a list'  : __('Ja esta em uma lista', 'vinspe'))
        : (vinspe_lang() === 'en' ? 'Add to list'        : __('Adicionar a lista', 'vinspe'))); ?>"
    aria-pressed="<?php echo $is_listed ? 'true' : 'false'; ?>"
    aria-haspopup="dialog"
>
    <span class="vinspe-action-btn__ripple" aria-hidden="true"></span>
    <svg class="vinspe-action-btn__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M12 5v14M5 12h14"></path>
    </svg>
    <span class="vinspe-action-btn__tooltip"><?php echo esc_html($is_listed
        ? (vinspe_lang() === 'en' ? 'In list'      : __('Em lista', 'vinspe'))
        : (vinspe_lang() === 'en' ? 'Add to list'  : __('Adicionar a lista', 'vinspe'))); ?></span>
</button>
