<?php

declare(strict_types=1);

/**
 * Page template: Playlist detail.
 *
 * Expected variables:
 *   @var object $playlist      PlaylistDTO.
 *   @var array  $items         Array of MusicVideoDTO (ordered by position).
 *   @var object $owner         WP_User or user DTO.
 *   @var bool   $canEdit       Whether current user can edit this playlist.
 *
 * Requirement 5.7  — Public playlists indexed for discovery.
 * Requirement 5.8  — Private playlists restricted to owner.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels.
 */

if (!isset($playlist)) {
    wp_die(esc_html__('Playlist não encontrada.', 'vinspe'), 404);
}

get_header();

$title       = esc_html((string) ($playlist->title ?? ''));
$description = wp_kses_post((string) ($playlist->description ?? ''));
$visibility  = (string) ($playlist->visibility ?? 'public');
$itemCount   = (int) ($playlist->item_count ?? 0);
$likeCount   = (int) ($playlist->like_count ?? 0);
$ownerName   = esc_html((string) ($owner->display_name ?? ''));
$ownerSlug   = esc_attr((string) ($owner->user_login ?? ''));
$canEdit     = (bool) ($canEdit ?? false);
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <article class="playlist-detail" aria-labelledby="playlist-title">

            <header class="playlist-detail__header">
                <div class="playlist-detail__meta">
                    <?php if ($visibility === 'private') : ?>
                        <span class="badge badge--private" aria-label="<?php esc_attr_e('Playlist privada', 'vinspe'); ?>">
                            <?php esc_html_e('Privada', 'vinspe'); ?>
                        </span>
                    <?php endif; ?>

                    <h1 id="playlist-title" class="playlist-detail__title"><?php echo $title; ?></h1>

                    <p class="playlist-detail__owner">
                        <?php esc_html_e('Por', 'vinspe'); ?>
                        <a href="<?php echo esc_url(home_url('/perfil/' . $ownerSlug)); ?>" data-spa-link>
                            <?php echo $ownerName; ?>
                        </a>
                    </p>

                    <p class="playlist-detail__count">
                        <?php
                        echo esc_html(
                            sprintf(
                                _n('%d videoclipe', '%d videoclipes', $itemCount, 'vinspe'),
                                $itemCount
                            )
                        );
                        ?>
                    </p>

                    <?php if ($description !== '') : ?>
                        <p class="playlist-detail__description"><?php echo $description; ?></p>
                    <?php endif; ?>

                    <!-- Actions -->
                    <div class="playlist-detail__actions" role="group" aria-label="<?php esc_attr_e('Ações da playlist', 'vinspe'); ?>">
                        <button
                            type="button"
                            class="btn-like btn-like--playlist"
                            data-object-type="playlist"
                            data-object-id="<?php echo esc_attr((string) ($playlist->id ?? '')); ?>"
                            aria-label="<?php echo esc_attr(sprintf(__('Curtir playlist (%d curtidas)', 'vinspe'), $likeCount)); ?>"
                            aria-pressed="false"
                        >
                            <svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                            <span aria-live="polite" aria-atomic="true"><?php echo esc_html((string) $likeCount); ?></span>
                        </button>

                        <?php if ($canEdit) : ?>
                            <button
                                type="button"
                                class="btn btn--outline btn-playlist-edit"
                                data-playlist-id="<?php echo esc_attr((string) ($playlist->id ?? '')); ?>"
                                aria-label="<?php esc_attr_e('Editar playlist', 'vinspe'); ?>"
                            >
                                <?php esc_html_e('Editar', 'vinspe'); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- Playlist items -->
            <section aria-labelledby="playlist-items-heading">
                <h2 id="playlist-items-heading" class="sr-only"><?php esc_html_e('Videoclipes da playlist', 'vinspe'); ?></h2>

                <?php if (!empty($items)) : ?>
                    <ol
                        class="playlist-items"
                        aria-label="<?php esc_attr_e('Videoclipes nesta playlist', 'vinspe'); ?>"
                        <?php echo $canEdit ? 'data-sortable="true"' : ''; ?>
                    >
                        <?php
                        $pos = 0;
                        foreach ($items as $mv) :
                            $pos++;
                            $mvTitle = esc_html((string) ($mv->title ?? ''));
                            $mvSlug  = esc_attr((string) ($mv->slug ?? ''));
                            $mvThumbWebp = esc_url((string) ($mv->thumb_webp ?? ''));
                            $mvThumb = esc_url((string) ($mv->thumb_thumb ?? ''));
                        ?>
                            <li
                                class="playlist-items__item"
                                data-mv-id="<?php echo esc_attr((string) ($mv->id ?? '')); ?>"
                                data-position="<?php echo esc_attr((string) $pos); ?>"
                            >
                                <span class="playlist-items__pos" aria-hidden="true"><?php echo esc_html((string) $pos); ?></span>

                                <picture class="playlist-items__picture">
                                    <?php if ($mvThumbWebp !== '') : ?>
                                        <source srcset="<?php echo $mvThumbWebp; ?>" type="image/webp" />
                                    <?php endif; ?>
                                    <img
                                        src="<?php echo $mvThumb !== '' ? $mvThumb : esc_url(get_template_directory_uri() . '/assets/dist/images/mv-placeholder.jpg'); ?>"
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        width="80"
                                        height="45"
                                        class="playlist-items__thumb"
                                    />
                                </picture>

                                <a
                                    href="<?php echo esc_url(home_url('/videoclipe/' . $mvSlug)); ?>"
                                    class="playlist-items__title"
                                    data-spa-link
                                >
                                    <?php echo $mvTitle; ?>
                                </a>

                                <?php if ($canEdit) : ?>
                                    <button
                                        type="button"
                                        class="btn-icon playlist-items__remove"
                                        data-mv-id="<?php echo esc_attr((string) ($mv->id ?? '')); ?>"
                                        aria-label="<?php echo esc_attr(sprintf(__('Remover %s da playlist', 'vinspe'), $mvTitle)); ?>"
                                    >
                                        <svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                        </svg>
                                    </button>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else : ?>
                    <p class="empty-state"><?php esc_html_e('Esta playlist ainda não tem videoclipes.', 'vinspe'); ?></p>
                <?php endif; ?>
            </section>

        </article>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>
