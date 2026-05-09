<?php

declare(strict_types=1);

namespace Vinspe\Modules\UGC;

use Vinspe\Container;
use Vinspe\Modules\UGC\Controllers\ContributionRestController;
use Vinspe\Modules\UGC\Repositories\ContributionRepository;
use Vinspe\Modules\UGC\Repositories\EntityHistoryRepository;
use Vinspe\Modules\UGC\Services\ContributionService;
use Vinspe\Modules\UGC\Services\ModerationService;
use Vinspe\Modules\UGC\Services\ReputationService;
use Vinspe\Support\AuditLogger;

/**
 * UGC (User Generated Content) module bootstrap.
 *
 * Registers REST API routes for contributions and moderation.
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

        $this->container->singleton(ContributionRepository::class, static fn () => new ContributionRepository($wpdb));
        $this->container->singleton(EntityHistoryRepository::class, static fn () => new EntityHistoryRepository($wpdb));

        $this->container->singleton(
            ContributionService::class,
            fn (Container $c) => new ContributionService(
                $c->make(ContributionRepository::class),
            ),
        );

        $this->container->singleton(
            ModerationService::class,
            fn (Container $c) => new ModerationService(
                $c->make(ContributionRepository::class),
                $c->make(EntityHistoryRepository::class),
                $c->make(AuditLogger::class),
                $GLOBALS['wpdb'],
            ),
        );

        $this->container->singleton(
            ReputationService::class,
            fn (Container $c) => new ReputationService(
                $c->make(ContributionRepository::class),
            ),
        );

        $this->container->singleton(
            ContributionRestController::class,
            fn (Container $c) => new ContributionRestController(
                $c->make(ContributionService::class),
                $c->make(ModerationService::class),
            ),
        );
    }

    public function boot(): void
    {
        add_action('rest_api_init', function (): void {
            $this->container->make(ContributionRestController::class)->registerRoutes();
        });
    }
}
