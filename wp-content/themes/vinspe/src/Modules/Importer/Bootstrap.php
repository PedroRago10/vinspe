<?php

declare(strict_types=1);

namespace Vinspe\Modules\Importer;

use Vinspe\Container;
use Vinspe\Modules\Importer\Controllers\ImportAdminController;
use Vinspe\Modules\Importer\Repositories\IMVDbMapRepository;
use Vinspe\Modules\Importer\Repositories\ImportJobRepository;
use Vinspe\Modules\Importer\Repositories\ImportLogRepository;
use Vinspe\Modules\Importer\Services\DeduplicationService;
use Vinspe\Modules\Importer\Services\FieldMapper;
use Vinspe\Modules\Importer\Services\IMVDbClient;
use Vinspe\Modules\Importer\Services\ImportJobService;
use Vinspe\Support\RateLimiter;

/**
 * Importer module bootstrap.
 *
 * Registers admin pages, AJAX handlers and WP-Cron events
 * for the IMVDb import pipeline.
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
            ImportJobRepository::class,
            static fn (): ImportJobRepository => new ImportJobRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            ImportLogRepository::class,
            static fn (): ImportLogRepository => new ImportLogRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            IMVDbMapRepository::class,
            static fn (): IMVDbMapRepository => new IMVDbMapRepository($GLOBALS['wpdb']),
        );

        // ---- Services -----------------------------------------------------------

        $this->container->singleton(
            IMVDbClient::class,
            static function (): IMVDbClient {
                $apiKey = (string) get_option('mvp_imvdb_api_key', '');

                if ($apiKey === '') {
                    $apiKey = (string) (getenv('IMVDB_APP_KEY') ?: getenv('IMVDB_API_KEY') ?: '');
                }

                return new IMVDbClient(
                    apiKey:      $apiKey,
                    rateLimiter: new RateLimiter('imvdb_client', 1000, 60),
                );
            },
        );

        $this->container->singleton(
            DeduplicationService::class,
            fn (Container $c): DeduplicationService => new DeduplicationService(
                $c->make(IMVDbMapRepository::class),
                $GLOBALS['wpdb'],
            ),
        );

        $this->container->singleton(
            FieldMapper::class,
            static fn (): FieldMapper => new FieldMapper(),
        );

        $this->container->singleton(
            ImportJobService::class,
            fn (Container $c): ImportJobService => new ImportJobService(
                $c->make(ImportJobRepository::class),
                $c->make(ImportLogRepository::class),
                $c->make(IMVDbMapRepository::class),
                $c->make(IMVDbClient::class),
                $c->make(DeduplicationService::class),
                $c->make(FieldMapper::class),
                $GLOBALS['wpdb'],
            ),
        );

        // ---- Controllers --------------------------------------------------------

        $this->container->singleton(
            ImportAdminController::class,
            fn (Container $c): ImportAdminController => new ImportAdminController(
                $c->make(ImportJobRepository::class),
                $c->make(ImportJobService::class),
            ),
        );
    }

    public function boot(): void
    {
        // Register admin menu page and AJAX handler.
        // Requirement 2.7 — Admin dashboard for Import_Job status.
        // Requirement 13.4 — Hooks registered in Bootstrap.
        /** @var ImportAdminController $ctrl */
        $ctrl = $this->container->make(ImportAdminController::class);
        $ctrl->register();

        // Register the custom 'every_minute' cron interval.
        // Requirement 2.8 — Scheduled incremental sync jobs.
        add_filter('cron_schedules', static function (array $schedules): array {
            if (!isset($schedules['every_minute'])) {
                $schedules['every_minute'] = [
                    'interval' => 60,
                    'display'  => __('Every Minute', 'vinspe'),
                ];
            }

            return $schedules;
        });

        // Schedule the import job processor to run every minute.
        // Requirement 2.8 — Process queued import jobs on a recurring schedule.
        add_action('wp', function (): void {
            if (!wp_next_scheduled('mvp_process_import_jobs')) {
                wp_schedule_event(time(), 'every_minute', 'mvp_process_import_jobs');
            }
        });

        // Handle the every-minute import processing event.
        // Requirement 2.1 — Claim and process the next queued import job.
        add_action('mvp_process_import_jobs', function (): void {
            /** @var ImportJobService $service */
            $service = $this->container->make(ImportJobService::class);
            $service->processNextJob();
        });
    }
}
