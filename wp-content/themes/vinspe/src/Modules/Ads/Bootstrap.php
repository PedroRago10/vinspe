<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads;

use Vinspe\Container;
use Vinspe\Modules\Ads\Controllers\AdAdminController;
use Vinspe\Modules\Ads\Controllers\AdCrudAdminController;
use Vinspe\Modules\Ads\Controllers\AdServeRestController;
use Vinspe\Modules\Ads\Controllers\AdTrackingRestController;
use Vinspe\Modules\Ads\Repositories\AdCampaignRepository;
use Vinspe\Modules\Ads\Repositories\AdClickRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;
use Vinspe\Modules\Ads\Repositories\AdImpressionRepository;
use Vinspe\Modules\Ads\Services\AdReportService;
use Vinspe\Modules\Ads\Services\AdSelectionService;
use Vinspe\Modules\Ads\Services\CampaignExpirationService;
use Vinspe\Modules\Ads\Services\ImpressionService;
use Vinspe\Support\CacheManager;

/**
 * Ads module bootstrap.
 *
 * Registers admin pages, REST tracking endpoints and the daily
 * maintenance cron event for campaign expiration.
 *
 * Requirement 13.1, 13.4 — Module bootstrap separates config from business logic.
 */
final class Bootstrap
{
    /** WP-Cron hook name for the daily maintenance job. */
    private const CRON_HOOK = 'mvp_daily_maintenance';

    public function __construct(
        private readonly Container $container,
    ) {}

    public function register(): void
    {
        // Register singleton bindings for Ads repositories and services.
        $this->container->singleton(
            AdCampaignRepository::class,
            static fn (): AdCampaignRepository => new AdCampaignRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            AdCreativeRepository::class,
            static fn (): AdCreativeRepository => new AdCreativeRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            AdImpressionRepository::class,
            static fn (): AdImpressionRepository => new AdImpressionRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            AdClickRepository::class,
            static fn (): AdClickRepository => new AdClickRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            CampaignExpirationService::class,
            fn (Container $c): CampaignExpirationService => new CampaignExpirationService(
                $c->make(AdCampaignRepository::class),
                $c->make(AdCreativeRepository::class),
            ),
        );

        $this->container->singleton(
            ImpressionService::class,
            fn (Container $c): ImpressionService => new ImpressionService(
                $c->make(AdImpressionRepository::class),
                $c->make(AdClickRepository::class),
                $c->make(AdCreativeRepository::class),
            ),
        );

        $this->container->singleton(
            AdReportService::class,
            fn (Container $c): AdReportService => new AdReportService(
                $c->make(AdCampaignRepository::class),
                $c->make(AdCreativeRepository::class),
                $GLOBALS['wpdb'],
            ),
        );

        // CacheManager for AdSelectionService (already registered in functions.php as singleton)
        $this->container->singleton(
            AdSelectionService::class,
            fn (Container $c): AdSelectionService => new AdSelectionService(
                $c->make(AdCreativeRepository::class),
                $c->make(CacheManager::class),
            ),
        );

        $this->container->singleton(
            AdAdminController::class,
            fn (Container $c): AdAdminController => new AdAdminController(
                $c->make(AdReportService::class),
            ),
        );

        $this->container->singleton(
            AdCrudAdminController::class,
            fn (Container $c): AdCrudAdminController => new AdCrudAdminController(
                $c->make(AdCampaignRepository::class),
                $c->make(AdCreativeRepository::class),
            ),
        );

        $this->container->singleton(
            AdTrackingRestController::class,
            fn (Container $c): AdTrackingRestController => new AdTrackingRestController(
                $c->make(ImpressionService::class),
            ),
        );

        $this->container->singleton(
            AdServeRestController::class,
            fn (Container $c): AdServeRestController => new AdServeRestController(
                $c->make(AdSelectionService::class),
            ),
        );
    }

    public function boot(): void
    {
        // Register the ImpressionService async cron hook.
        // Requirement 8.5 — Async persistence of impression rows.
        add_action('init', function (): void {
            /** @var ImpressionService $impressionService */
            $impressionService = $this->container->make(ImpressionService::class);
            $impressionService->registerHooks();
        });

        // Register admin menu page for campaign management.
        add_action('admin_menu', function (): void {
            /** @var AdCrudAdminController $crudController */
            $crudController = $this->container->make(AdCrudAdminController::class);
            $crudController->register();
        });

        // Register REST tracking + serve endpoints.
        add_action('rest_api_init', function (): void {
            /** @var AdTrackingRestController $trackingController */
            $trackingController = $this->container->make(AdTrackingRestController::class);
            $trackingController->registerRoutes();

            /** @var AdServeRestController $serveController */
            $serveController = $this->container->make(AdServeRestController::class);
            $serveController->registerRoutes();
        });

        // Schedule the daily maintenance cron event if it is not already queued.
        add_action('wp', function (): void {
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time(), 'daily', self::CRON_HOOK);
            }
        });

        // Handle the daily maintenance event: expire campaigns past their end_date.
        // Requirement 8.8 — Automatically end all creatives when campaign expires.
        add_action(self::CRON_HOOK, function (): void {
            /** @var CampaignExpirationService $service */
            $service = $this->container->make(CampaignExpirationService::class);
            $service->expireAll();
        });
    }
}
