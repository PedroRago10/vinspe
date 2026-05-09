<?php

declare(strict_types=1);

namespace Vinspe\Modules\Auth;

use Vinspe\Container;
use Vinspe\Modules\Auth\Repositories\LoginAttemptRepository;
use Vinspe\Modules\Auth\Services\LoginRateLimiter;

/**
 * Auth module bootstrap.
 *
 * Registers login rate limiting hooks, session security filters
 * and the audit logger singleton.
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

        $this->container->singleton(
            LoginAttemptRepository::class,
            static fn (): LoginAttemptRepository => new LoginAttemptRepository($wpdb),
        );

        $this->container->singleton(
            LoginRateLimiter::class,
            fn (Container $c): LoginRateLimiter => new LoginRateLimiter(
                $c->make(LoginAttemptRepository::class),
            ),
        );
    }

    public function boot(): void
    {
        /** @var LoginRateLimiter $rateLimiter */
        $rateLimiter = $this->container->make(LoginRateLimiter::class);
        $rateLimiter->register();
    }
}
