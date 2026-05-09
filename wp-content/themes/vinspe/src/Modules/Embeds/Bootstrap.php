<?php

declare(strict_types=1);

namespace Vinspe\Modules\Embeds;

use Vinspe\Container;
use Vinspe\Modules\Embeds\Repositories\VideoEmbedRepository;
use Vinspe\Modules\Embeds\Services\EmbedService;
use Vinspe\Modules\Embeds\Services\EmbedUrlGenerator;
use Vinspe\Modules\Embeds\Services\EmbedValidator;

/**
 * Embeds module bootstrap.
 *
 * Registers DI bindings for the Embeds module. Hooks and REST routes
 * for embed management will be added in subsequent tasks.
 *
 * Requirements:
 *   7.1–7.6 — Video embed storage, validation and URL generation.
 *   13.1    — Modules are independent, organised by domain.
 *   13.4    — Bootstrap registers hooks and config; business logic stays in Services.
 */
final class Bootstrap
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function register(): void
    {
        $this->container->singleton(
            VideoEmbedRepository::class,
            static fn (Container $c): VideoEmbedRepository => new VideoEmbedRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            EmbedValidator::class,
            static fn (Container $c): EmbedValidator => new EmbedValidator(),
        );

        $this->container->singleton(
            EmbedUrlGenerator::class,
            static fn (Container $c): EmbedUrlGenerator => new EmbedUrlGenerator(),
        );

        $this->container->singleton(
            EmbedService::class,
            static fn (Container $c): EmbedService => new EmbedService(
                $c->make(VideoEmbedRepository::class),
                $c->make(EmbedValidator::class),
            ),
        );
    }

    public function boot(): void
    {
        // REST routes and admin hooks will be registered here in future tasks.
    }
}
