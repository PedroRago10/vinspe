<?php

declare(strict_types=1);

$object_type = (string) ($object_type ?? 'music_video');
$object_id = (int) ($object_id ?? 0);
$like_count = (int) ($like_count ?? 0);
$is_liked = (bool) ($is_liked ?? false);
?>
<button
    class="btn-icon btn-like"
    type="button"
    data-object-type="<?php echo esc_attr($object_type); ?>"
    data-object-id="<?php echo esc_attr((string) $object_id); ?>"
    aria-label="<?php echo esc_attr(sprintf(__('Curtir (%d)', 'vinspe'), $like_count)); ?>"
    aria-pressed="<?php echo $is_liked ? 'true' : 'false'; ?>"
>
    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"></path>
    </svg>
    <span class="sr-only" aria-live="polite"><?php echo esc_html((string) $like_count); ?></span>
</button>
