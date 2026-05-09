<?php

declare(strict_types=1);

namespace Vinspe\Modules\Social;

use Vinspe\Container;
use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Social\Controllers\FeedRestController;
use Vinspe\Modules\Social\Controllers\LikeRestController;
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
    }

    public function boot(): void
    {
        // Register WordPress action hooks for the activity feed.
        $this->container->make(FeedService::class)->registerHooks();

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
        });
    }
}
