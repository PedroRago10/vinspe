<?php

declare(strict_types=1);

namespace Vinspe\Modules\Playlists;

use Vinspe\Container;
use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Lists\Controllers\FavoriteRestController;
use Vinspe\Modules\Playlists\Repositories\FavoriteRepository;
use Vinspe\Modules\Playlists\Repositories\ListCommentRepository;
use Vinspe\Modules\Playlists\Controllers\PlaylistRestController;
use Vinspe\Modules\Playlists\Repositories\PlaylistItemRepository;
use Vinspe\Modules\Playlists\Repositories\PlaylistRepository;
use Vinspe\Modules\Playlists\Services\FavoriteService;
use Vinspe\Modules\Playlists\Services\PlaylistService;

/**
 * Playlists module bootstrap.
 *
 * Registers REST API routes for playlist management and item reordering.
 *
 * Requirement 5.7, 5.8 — Public/private playlist visibility enforcement.
 * Requirement 9.1, 9.2  — REST endpoints under /wp-json/mvp/v1/.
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

        $this->container->singleton(
            PlaylistRepository::class,
            static fn () => new PlaylistRepository($wpdb),
        );

        $this->container->singleton(
            PlaylistItemRepository::class,
            static fn () => new PlaylistItemRepository($wpdb),
        );

        $this->container->singleton(
            FavoriteRepository::class,
            static fn () => new FavoriteRepository($wpdb),
        );

        $this->container->singleton(
            ListCommentRepository::class,
            static fn () => new ListCommentRepository($wpdb),
        );

        $this->container->singleton(
            PlaylistService::class,
            fn (Container $c) => new PlaylistService(
                $c->make(PlaylistRepository::class),
                $c->make(PlaylistItemRepository::class),
            ),
        );

        $this->container->singleton(
            FavoriteService::class,
            fn (Container $c) => new FavoriteService(
                $c->make(FavoriteRepository::class),
            ),
        );

        $this->container->singleton(
            PlaylistRestController::class,
            fn (Container $c) => new PlaylistRestController(
                $c->make(PlaylistService::class),
                $c->make(PlaylistRepository::class),
                $c->make(PlaylistItemRepository::class),
                new ResponseFactory(),
                $c->make(ListCommentRepository::class),
            ),
        );

        $this->container->singleton(
            FavoriteRestController::class,
            fn (Container $c) => new FavoriteRestController(
                $c->make(FavoriteService::class),
            ),
        );
    }

    public function boot(): void
    {
        add_action('rest_api_init', function (): void {
            /** @var PlaylistRestController $controller */
            $controller = $this->container->make(PlaylistRestController::class);
            $controller->register();

            /** @var FavoriteRestController $favoriteController */
            $favoriteController = $this->container->make(FavoriteRestController::class);
            $favoriteController->register();
        });
    }
}
