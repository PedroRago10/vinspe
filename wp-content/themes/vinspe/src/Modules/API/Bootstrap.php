<?php

declare(strict_types=1);

namespace Vinspe\Modules\API;

use Vinspe\Container;
use Vinspe\Modules\API\Controllers\MusicVideoRestController;
use Vinspe\Modules\API\Controllers\PublicEntityRestController;
use Vinspe\Modules\API\Controllers\UserPreferenceRestController;
use Vinspe\Modules\API\Middleware\AuthMiddleware;
use Vinspe\Modules\API\Middleware\ErrorEnvelopeMiddleware;
use Vinspe\Modules\API\Middleware\RateLimitMiddleware;
use Vinspe\Modules\Content\Repositories\ArtistRepository;
use Vinspe\Modules\Content\Repositories\CountryRepository;
use Vinspe\Modules\Content\Repositories\DirectorRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;

/**
 * API module bootstrap.
 *
 * Registers REST API middleware (rate limiting, auth, payload size check,
 * cache headers) and the public listing endpoints under /wp-json/mvp/v1/.
 *
 * Requirement 9.7  — Rate limiting of 60 req/min per IP.
 * Requirement 9.8  — HTTP 429 with Retry-After header on excess.
 * Requirement 9.9  — Cache-Control and ETag headers on read responses.
 * Requirement 9.10 — Accept Bearer JWT tokens for authenticated endpoints.
 * Requirement 9.11 — API versioning with deprecation lifecycle.
 * Requirement 12.2 — CSRF protection via WordPress nonces.
 * Requirement 12.8 — Reject payloads > 1 MB with HTTP 413.
 * Requirement 13.1, 13.4 — Module bootstrap separates config from business logic.
 */
final class Bootstrap
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function register(): void
    {
        $this->container->bind(AuthMiddleware::class, fn () => new AuthMiddleware());
        $this->container->bind(RateLimitMiddleware::class, fn () => new RateLimitMiddleware());
        $this->container->bind(ErrorEnvelopeMiddleware::class, fn () => new ErrorEnvelopeMiddleware());
        $this->container->bind(CacheHeadersMiddleware::class, fn () => new CacheHeadersMiddleware());

        // Requirement 9.1, 9.3–9.6 — Music video listing and detail endpoints.
        $this->container->singleton(
            MusicVideoRestController::class,
            function (Container $c): MusicVideoRestController {
                return new MusicVideoRestController(
                    $c->make(MusicVideoService::class),
                    new ResponseFactory(),
                );
            },
        );

        $this->container->singleton(
            PublicEntityRestController::class,
            function (Container $c): PublicEntityRestController {
                return new PublicEntityRestController(
                    $c->make(ArtistRepository::class),
                    $c->make(DirectorRepository::class),
                    $c->make(CountryRepository::class),
                    $c->make(RelationshipRepository::class),
                    $c->make(MusicVideoService::class),
                );
            },
        );

        $this->container->singleton(
            UserPreferenceRestController::class,
            fn (): UserPreferenceRestController => new UserPreferenceRestController(),
        );
    }

    public function boot(): void
    {
        /** @var AuthMiddleware $auth */
        $auth = $this->container->make(AuthMiddleware::class);
        $auth->register();

        /** @var RateLimitMiddleware $rateLimit */
        $rateLimit = $this->container->make(RateLimitMiddleware::class);
        $rateLimit->register();

        /** @var ErrorEnvelopeMiddleware $errorEnvelope */
        $errorEnvelope = $this->container->make(ErrorEnvelopeMiddleware::class);
        $errorEnvelope->register();

        /** @var CacheHeadersMiddleware $cacheHeaders */
        $cacheHeaders = $this->container->make(CacheHeadersMiddleware::class);
        $cacheHeaders->register();

        // Register REST routes on the rest_api_init hook.
        add_action('rest_api_init', function (): void {
            /** @var MusicVideoRestController $controller */
            $controller = $this->container->make(MusicVideoRestController::class);
            $controller->register();

            /** @var PublicEntityRestController $publicEntityController */
            $publicEntityController = $this->container->make(PublicEntityRestController::class);
            $publicEntityController->register();

            /** @var UserPreferenceRestController $userPreferenceController */
            $userPreferenceController = $this->container->make(UserPreferenceRestController::class);
            $userPreferenceController->register();
        });
    }
}
