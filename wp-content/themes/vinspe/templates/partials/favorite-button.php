<?php

declare(strict_types=1);

$music_video_id = (int) ($music_video_id ?? $mv->id ?? 0);
$is_favorite = (bool) ($is_favorite ?? false);
?>
<button
    class="btn-icon btn-favorite vinspe-action-btn vinspe-action-btn--star"
    type="button"
    data-mv-id="<?php echo esc_attr((string) $music_video_id); ?>"
    aria-label="<?php echo esc_attr($is_favorite
        ? (vinspe_lang() === 'en' ? 'Remove from favorites' : __('Remover dos favoritos', 'vinspe'))
        : (vinspe_lang() === 'en' ? 'Add to favorites'     : __('Adicionar aos favoritos', 'vinspe'))); ?>"
    aria-pressed="<?php echo $is_favorite ? 'true' : 'false'; ?>"
>
    <span class="vinspe-action-btn__ripple" aria-hidden="true"></span>
    <span class="vinspe-action-btn__particles" aria-hidden="true">
        <i></i><i></i><i></i><i></i><i></i><i></i>
    </span>
    <svg class="vinspe-action-btn__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
        <path d="M12 17.3 18.2 21l-1.6-7L22 9.3l-7.1-.6L12 2 9.1 8.7 2 9.3 7.4 14 5.8 21 12 17.3z"></path>
    </svg>
    <span class="vinspe-action-btn__tooltip"><?php echo esc_html($is_favorite
        ? (vinspe_lang() === 'en' ? 'Remove favorite'  : __('Remover favorito', 'vinspe'))
        : (vinspe_lang() === 'en' ? 'Favorite'         : __('Favoritar', 'vinspe'))); ?></span>
</button>
