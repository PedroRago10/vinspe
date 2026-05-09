<?php

declare(strict_types=1);

namespace Vinspe\Modules\i18n;

use Vinspe\Container;

/**
 * i18n module bootstrap.
 *
 * Registers locale detection, rewrite rules for /pt-br/ and /en/ prefixes,
 * hreflang injection and loads .mo translation files.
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
        // Bindings will be added in Task 17.
    }

    public function boot(): void
    {
        add_action('after_setup_theme', [$this, 'loadTextDomain']);
    }

    public function loadTextDomain(): void
    {
        load_theme_textdomain('vinspe', get_template_directory() . '/languages');
    }
}
