<?php

declare(strict_types=1);

namespace Vinspe\Modules\Reviews;

use Vinspe\Container;
use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Reviews\Controllers\ReviewRestController;
use Vinspe\Modules\Reviews\Repositories\ReviewHistoryRepository;
use Vinspe\Modules\Reviews\Repositories\ReviewRepository;
use Vinspe\Modules\Reviews\Services\RatingCalculator;
use Vinspe\Modules\Reviews\Services\ReviewService;
use Vinspe\Modules\Reviews\Services\ReviewValidator;
use Vinspe\Support\CacheManager;

/**
 * Reviews module bootstrap.
 *
 * Registers REST API routes for review submission and retrieval.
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
        // ---- Repositories -------------------------------------------------------

        $this->container->singleton(
            ReviewHistoryRepository::class,
            static fn (): ReviewHistoryRepository => new ReviewHistoryRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            ReviewRepository::class,
            fn (Container $c): ReviewRepository => new ReviewRepository(
                $GLOBALS['wpdb'],
                $c->make(CacheManager::class),
                $c->make(ReviewHistoryRepository::class),
            ),
        );

        // ---- Services -----------------------------------------------------------

        $this->container->singleton(
            ReviewValidator::class,
            static fn (): ReviewValidator => new ReviewValidator(),
        );

        $this->container->singleton(
            RatingCalculator::class,
            fn (Container $c): RatingCalculator => new RatingCalculator(
                $c->make(ReviewRepository::class),
                $c->make(MusicVideoRepository::class),
            ),
        );

        $this->container->singleton(
            ReviewService::class,
            fn (Container $c): ReviewService => new ReviewService(
                $c->make(ReviewRepository::class),
                $c->make(ReviewValidator::class),
                $c->make(RatingCalculator::class),
            ),
        );

        // ---- Controllers --------------------------------------------------------

        $this->container->singleton(
            ReviewRestController::class,
            fn (Container $c): ReviewRestController => new ReviewRestController(
                $c->make(ReviewService::class),
                new ResponseFactory(),
            ),
        );
    }

    public function boot(): void
    {
        add_action('rest_api_init', function (): void {
            /** @var ReviewRestController $controller */
            $controller = $this->container->make(ReviewRestController::class);
            $controller->registerRoutes();
        });
    }
}
