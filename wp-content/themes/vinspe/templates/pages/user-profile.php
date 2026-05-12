<?php

declare(strict_types=1);

if (!isset($profileUser)) {
    wp_die(esc_html__('Perfil não encontrado.', 'vinspe'), 404);
}

$displayName = (string) ($profileUser->display_name ?? '');
$userLogin = (string) ($profileUser->user_login ?? '');
$bio = (string) get_user_meta((int) $profileUser->ID, 'description', true);
$review_count = (int) ($reviewCount ?? 0);
$follower_count = (int) ($followerCount ?? 0);
$following_count = (int) ($followingCount ?? 0);
$publicLists = $publicLists ?? [];
$recentReviews = $recentReviews ?? [];
$isFollowing = (bool) ($isFollowing ?? false);
$isOwnProfile = is_user_logged_in() && get_current_user_id() === (int) $profileUser->ID;

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
?>
<main id="main-content" class="site-main" tabindex="-1">
    <div class="container profile-layout">
        <aside class="profile-card">
            <?php $user_id = (int) $profileUser->ID; $size = 96; include get_template_directory() . '/templates/partials/user-avatar.php'; ?>
            <h1><?php echo esc_html($displayName); ?></h1>
            <p>@<?php echo esc_html($userLogin); ?></p>
            <?php if ($bio !== '') : ?><p><?php echo wp_kses_post($bio); ?></p><?php endif; ?>
            <?php include get_template_directory() . '/templates/partials/user-stats.php'; ?>
            <?php if (!$isOwnProfile && is_user_logged_in()) : ?>
                <?php $user_id = (int) $profileUser->ID; $is_following = $isFollowing; include get_template_directory() . '/templates/partials/follow-button.php'; ?>
            <?php elseif ($isOwnProfile) : ?>
                <a class="btn btn--outline" href="<?php echo esc_url(admin_url('profile.php')); ?>"><?php esc_html_e('Editar perfil', 'vinspe'); ?></a>
            <?php endif; ?>
        </aside>

        <div class="page-shell">
            <section class="section" aria-labelledby="profile-reviews">
                <div class="section__header">
                    <h2 id="profile-reviews"><?php esc_html_e('Reviews recentes', 'vinspe'); ?></h2>
                </div>
                <?php if (!empty($recentReviews)) : ?>
                    <div class="grid">
                        <?php foreach ($recentReviews as $review) : include get_template_directory() . '/templates/partials/review-card.php'; endforeach; ?>
                    </div>
                <?php else : ?>
                    <?php $title = __('Sem reviews ainda', 'vinspe'); $message = __('As avaliações públicas aparecerão aqui.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
                <?php endif; ?>
            </section>

            <section class="section" aria-labelledby="profile-lists">
                <div class="section__header">
                    <h2 id="profile-lists"><?php esc_html_e('Listas públicas', 'vinspe'); ?></h2>
                </div>
                <?php if (!empty($publicLists)) : ?>
                    <div class="grid grid--lists">
                        <?php foreach ($publicLists as $list) : include get_template_directory() . '/templates/partials/list-card.php'; endforeach; ?>
                    </div>
                <?php else : ?>
                    <?php $title = __('Nenhuma lista pública', 'vinspe'); $message = __('Listas públicas criadas por este perfil aparecerão aqui.', 'vinspe'); include get_template_directory() . '/templates/partials/empty-state.php'; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>
<?php
include get_template_directory() . '/templates/partials/footer.php';
get_footer();
