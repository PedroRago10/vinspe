<?php

declare(strict_types=1);

/**
 * Page template: User public profile.
 *
 * Expected variables:
 *   @var object $profileUser   WP_User or user DTO.
 *   @var array  $recentReviews Recent reviews by this user.
 *   @var array  $publicPlaylists Public playlists.
 *   @var int    $followerCount
 *   @var int    $followingCount
 *   @var int    $reviewCount
 *   @var bool   $isFollowing   Whether current user follows this profile.
 *
 * Requirement 4.12 — Public profile with avatar, bio, stats, lists, activity.
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — ARIA labels.
 */

if (!isset($profileUser)) {
    wp_die(esc_html__('Perfil não encontrado.', 'vinspe'), 404);
}

get_header();

$displayName   = esc_html((string) ($profileUser->display_name ?? ''));
$userLogin     = esc_attr((string) ($profileUser->user_login ?? ''));
$bio           = wp_kses_post((string) get_user_meta($profileUser->ID, 'description', true));
$followerCount = (int) ($followerCount ?? 0);
$followingCount = (int) ($followingCount ?? 0);
$reviewCount   = (int) ($reviewCount ?? 0);
$isFollowing   = (bool) ($isFollowing ?? false);
$isOwnProfile  = is_user_logged_in() && get_current_user_id() === (int) $profileUser->ID;
?>

<?php include get_template_directory() . '/templates/partials/header.php'; ?>
<?php include get_template_directory() . '/templates/partials/nav.php'; ?>

<main id="main-content" class="site-main" role="main" tabindex="-1">
    <div class="container">

        <article class="user-profile" aria-labelledby="profile-name">

            <!-- Profile header -->
            <header class="user-profile__header">
                <?php echo get_avatar($profileUser->ID, 96, '', '', ['class' => 'user-profile__avatar']); ?>

                <div class="user-profile__info">
                    <h1 id="profile-name" class="user-profile__name"><?php echo $displayName; ?></h1>
                    <p class="user-profile__username">@<?php echo $userLogin; ?></p>

                    <?php if ($bio !== '') : ?>
                        <p class="user-profile__bio"><?php echo $bio; ?></p>
                    <?php endif; ?>

                    <!-- Stats -->
                    <ul class="user-profile__stats" role="list" aria-label="<?php esc_attr_e('Estatísticas do perfil', 'vinspe'); ?>">
                        <li class="user-profile__stat">
                            <span class="user-profile__stat-value"><?php echo esc_html((string) $reviewCount); ?></span>
                            <span class="user-profile__stat-label"><?php esc_html_e('Avaliações', 'vinspe'); ?></span>
                        </li>
                        <li class="user-profile__stat">
                            <a
                                href="<?php echo esc_url(home_url('/perfil/' . $userLogin . '/seguidores')); ?>"
                                class="user-profile__stat-link"
                                aria-label="<?php echo esc_attr(sprintf(__('%d seguidores', 'vinspe'), $followerCount)); ?>"
                            >
                                <span class="user-profile__stat-value"><?php echo esc_html((string) $followerCount); ?></span>
                                <span class="user-profile__stat-label"><?php esc_html_e('Seguidores', 'vinspe'); ?></span>
                            </a>
                        </li>
                        <li class="user-profile__stat">
                            <a
                                href="<?php echo esc_url(home_url('/perfil/' . $userLogin . '/seguindo')); ?>"
                                class="user-profile__stat-link"
                                aria-label="<?php echo esc_attr(sprintf(__('Seguindo %d', 'vinspe'), $followingCount)); ?>"
                            >
                                <span class="user-profile__stat-value"><?php echo esc_html((string) $followingCount); ?></span>
                                <span class="user-profile__stat-label"><?php esc_html_e('Seguindo', 'vinspe'); ?></span>
                            </a>
                        </li>
                    </ul>

                    <!-- Follow / Edit button -->
                    <?php if (!$isOwnProfile && is_user_logged_in()) : ?>
                        <button
                            type="button"
                            class="btn btn--primary btn-follow"
                            data-user-id="<?php echo esc_attr((string) $profileUser->ID); ?>"
                            aria-label="<?php echo $isFollowing ? esc_attr(sprintf(__('Deixar de seguir %s', 'vinspe'), $displayName)) : esc_attr(sprintf(__('Seguir %s', 'vinspe'), $displayName)); ?>"
                            aria-pressed="<?php echo $isFollowing ? 'true' : 'false'; ?>"
                        >
                            <?php echo $isFollowing ? esc_html__('Seguindo', 'vinspe') : esc_html__('Seguir', 'vinspe'); ?>
                        </button>
                    <?php elseif ($isOwnProfile) : ?>
                        <a href="<?php echo esc_url(admin_url('profile.php')); ?>" class="btn btn--outline">
                            <?php esc_html_e('Editar perfil', 'vinspe'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </header>

            <!-- Recent reviews -->
            <?php if (!empty($recentReviews)) : ?>
                <section class="user-profile__reviews" aria-labelledby="profile-reviews-heading">
                    <h2 id="profile-reviews-heading" class="user-profile__section-title">
                        <?php esc_html_e('Avaliações recentes', 'vinspe'); ?>
                    </h2>
                    <div class="reviews-list">
                        <?php foreach ($recentReviews as $review) : ?>
                            <?php include get_template_directory() . '/templates/partials/review-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Public playlists -->
            <?php if (!empty($publicPlaylists)) : ?>
                <section class="user-profile__playlists" aria-labelledby="profile-playlists-heading">
                    <h2 id="profile-playlists-heading" class="user-profile__section-title">
                        <?php esc_html_e('Playlists públicas', 'vinspe'); ?>
                    </h2>
                    <ul class="playlist-list" role="list">
                        <?php foreach ($publicPlaylists as $playlist) : ?>
                            <li class="playlist-list__item">
                                <a
                                    href="<?php echo esc_url(home_url('/playlist/' . esc_attr((string) $playlist->id))); ?>"
                                    class="playlist-list__link"
                                    data-spa-link
                                >
                                    <?php echo esc_html((string) $playlist->title); ?>
                                    <span class="playlist-list__count">
                                        (<?php echo esc_html((string) ($playlist->item_count ?? 0)); ?>)
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

        </article>

    </div><!-- /.container -->
</main>

<?php include get_template_directory() . '/templates/partials/footer.php'; ?>
<?php get_footer(); ?>
