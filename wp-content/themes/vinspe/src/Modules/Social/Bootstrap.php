<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social;

use Vinspe\Container;
use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Social\Controllers\CommentRestController;
use Vinspe\Modules\Social\Controllers\FeedRestController;
use Vinspe\Modules\Social\Controllers\LikeRestController;
use Vinspe\Modules\Social\Controllers\NotificationRestController;
use Vinspe\Modules\Social\Controllers\ProfileCommentRestController;
use Vinspe\Modules\Social\Controllers\UserProfileRestController;
use Vinspe\Modules\Social\Repositories\ActivityRepository;
use Vinspe\Modules\Social\Repositories\CommentRepository;
use Vinspe\Modules\Social\Repositories\FollowRepository;
use Vinspe\Modules\Social\Repositories\LikeRepository;
use Vinspe\Modules\Social\Services\CommentService;
use Vinspe\Modules\Social\Services\FeedService;
use Vinspe\Modules\Social\Services\FollowService;
use Vinspe\Modules\Social\Services\LikeService;
use Vinspe\Modules\Social\Services\UserProfileService;

/**
 * Social module bootstrap.
 *
 * Registers DI bindings for repositories and services, wires WordPress hooks
 * for the activity feed, and will register REST API routes in Task 6.6.
 *
 * Requirement 13.1, 13.4 — Module bootstrap separates config from business logic.
 */
final class Bootstrap
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function register(): void
    {
        global $wpdb;

        // Repositories
        $this->container->singleton(
            ActivityRepository::class,
            fn() => new ActivityRepository($wpdb),
        );

        $this->container->singleton(
            FollowRepository::class,
            fn() => new FollowRepository($wpdb),
        );

        $this->container->singleton(
            LikeRepository::class,
            fn() => new LikeRepository($wpdb),
        );

        $this->container->singleton(
            CommentRepository::class,
            fn() => new CommentRepository($wpdb),
        );

        // Services
        $this->container->singleton(
            FollowService::class,
            fn(Container $c) => new FollowService(
                $c->make(FollowRepository::class),
                $c->make(ActivityRepository::class),
            ),
        );

        $this->container->singleton(
            LikeService::class,
            fn(Container $c) => new LikeService(
                $c->make(LikeRepository::class),
                $wpdb,
            ),
        );

        $this->container->singleton(
            CommentService::class,
            fn(Container $c) => new CommentService(
                $c->make(CommentRepository::class),
            ),
        );

        $this->container->singleton(
            FeedService::class,
            fn(Container $c) => new FeedService(
                $c->make(ActivityRepository::class),
                $c->make(FollowRepository::class),
                $c->make(\Vinspe\Support\CacheManager::class),
            ),
        );

        $this->container->singleton(
            UserProfileService::class,
            fn(Container $c) => new UserProfileService(
                $c->make(FollowRepository::class),
                $c->make(ReviewRepository::class),
            ),
        );

        // REST controllers — Task 6.6
        $this->container->singleton(
            FeedRestController::class,
            fn(Container $c) => new FeedRestController(
                $c->make(ActivityRepository::class),
                $c->make(FollowService::class),
            ),
        );

        $this->container->singleton(
            LikeRestController::class,
            fn(Container $c) => new LikeRestController(
                $c->make(LikeService::class),
                $c->make(LikeRepository::class),
            ),
        );

        $this->container->singleton(
            UserProfileRestController::class,
            fn(Container $c) => new UserProfileRestController(
                $c->make(UserProfileService::class),
            ),
        );

        $this->container->singleton(
            CommentRestController::class,
            fn(Container $c) => new CommentRestController(
                $c->make(CommentService::class),
                $c->make(CommentRepository::class),
            ),
        );

        $this->container->singleton(
            NotificationRestController::class,
            fn() => new NotificationRestController($wpdb),
        );

        $this->container->singleton(
            ProfileCommentRestController::class,
            fn() => new ProfileCommentRestController($wpdb),
        );
    }

    public function boot(): void
    {
        // Register WordPress action hooks for the activity feed.
        $this->container->make(FeedService::class)->registerHooks();

        // Hooks de notificação automática
        $this->registerNotificationHooks();

        // Register REST routes for social endpoints.
        add_action('rest_api_init', function (): void {
            /** @var FeedRestController $feedController */
            $feedController = $this->container->make(FeedRestController::class);
            $feedController->register();

            /** @var UserProfileRestController $profileController */
            $profileController = $this->container->make(UserProfileRestController::class);
            $profileController->register();

            /** @var LikeRestController $likeController */
            $likeController = $this->container->make(LikeRestController::class);
            $likeController->register();

            /** @var CommentRestController $commentController */
            $commentController = $this->container->make(CommentRestController::class);
            $commentController->register();

            /** @var NotificationRestController $notifController */
            $notifController = $this->container->make(NotificationRestController::class);
            $notifController->register();

            /** @var ProfileCommentRestController $profileCommentController */
            $profileCommentController = $this->container->make(ProfileCommentRestController::class);
            $profileCommentController->register();
        });
    }

    /**
     * Registra hooks WP que criam notificações automaticamente.
     */
    private function registerNotificationHooks(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'mv_notifications';

        // Alguém seguiu o usuário
        add_action('mvp/followed_user', static function (int $followerId, int $followedId) use ($wpdb, $table): void {
            if ($followerId === $followedId) return;
            $wpdb->insert($table, [
                'user_id'     => $followedId,
                'actor_id'    => $followerId,
                'type'        => 'followed_you',
                'object_type' => 'user',
                'object_id'   => $followerId,
            ], ['%d','%d','%s','%s','%d']);
        }, 10, 2);

        // Alguém curtiu review
        add_action('mvp/review_liked', static function (int $likerId, int $reviewId, int $ownerId) use ($wpdb, $table): void {
            if ($likerId === $ownerId) return;
            $wpdb->insert($table, [
                'user_id'     => $ownerId,
                'actor_id'    => $likerId,
                'type'        => 'liked_review',
                'object_type' => 'review',
                'object_id'   => $reviewId,
            ], ['%d','%d','%s','%s','%d']);
        }, 10, 3);

        // Comentário em lista do usuário
        add_action('mvp/list_comment', static function (int $commenterId, int $playlistId, int $ownerId) use ($wpdb, $table): void {
            if ($commenterId === $ownerId) return;
            $wpdb->insert($table, [
                'user_id'     => $ownerId,
                'actor_id'    => $commenterId,
                'type'        => 'commented_list',
                'object_type' => 'playlist',
                'object_id'   => $playlistId,
            ], ['%d','%d','%s','%s','%d']);
        }, 10, 3);
    }
}
