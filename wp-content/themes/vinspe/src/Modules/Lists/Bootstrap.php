<?php

declare(strict_types=1);

namespace Vinspe\Modules\Lists;

use Vinspe\Container;
use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Lists\Controllers\FavoriteRestController;
use Vinspe\Modules\Lists\Controllers\UserListRestController;
use Vinspe\Modules\Lists\Repositories\FavoriteRepository;
use Vinspe\Modules\Lists\Repositories\UserListItemRepository;
use Vinspe\Modules\Lists\Repositories\UserListRepository;
use Vinspe\Modules\Lists\Services\FavoriteService;
use Vinspe\Modules\Lists\Services\UserListService;

/**
 * Lists module bootstrap.
 *
 * Registers REST API routes for user list management and item reordering.
 *
 * Requirement 5.7, 5.8 — Public/private list visibility enforcement.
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
            UserListRepository::class,
            static fn () => new UserListRepository($wpdb),
        );

        $this->container->singleton(
            UserListItemRepository::class,
            static fn () => new UserListItemRepository($wpdb),
        );

        $this->container->singleton(
            FavoriteRepository::class,
            static fn () => new FavoriteRepository($wpdb),
        );

        $this->container->singleton(
            UserListService::class,
            fn (Container $c) => new UserListService(
                $c->make(UserListRepository::class),
                $c->make(UserListItemRepository::class),
            ),
        );

        $this->container->singleton(
            FavoriteService::class,
            fn (Container $c) => new FavoriteService(
                $c->make(FavoriteRepository::class),
            ),
        );

        $this->container->singleton(
            UserListRestController::class,
            fn (Container $c) => new UserListRestController(
                $c->make(UserListService::class),
                $c->make(UserListRepository::class),
                new ResponseFactory(),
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
            /** @var UserListRestController $controller */
            $controller = $this->container->make(UserListRestController::class);
            $controller->register();

            /** @var FavoriteRestController $favoriteController */
            $favoriteController = $this->container->make(FavoriteRestController::class);
            $favoriteController->register();
        });
    }
}
