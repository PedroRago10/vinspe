<?php

declare(strict_types=1);

/**
 * Partial template: Primary navigation.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — Keyboard navigation + ARIA.
 */
?>
<nav
    id="primary-nav"
    class="primary-nav"
    role="navigation"
    aria-label="<?php esc_attr_e('Navegação principal', 'vinspe'); ?>"
>
    <div class="container primary-nav__inner">
        <ul class="primary-nav__list" role="list">
            <li class="primary-nav__item">
                <a
                    href="<?php echo esc_url(home_url('/')); ?>"
                    class="primary-nav__link<?php echo is_front_page() ? ' primary-nav__link--active' : ''; ?>"
                    <?php echo is_front_page() ? 'aria-current="page"' : ''; ?>
                    data-spa-link
                >
                    <?php esc_html_e('Início', 'vinspe'); ?>
                </a>
            </li>
            <li class="primary-nav__item">
                <a
                    href="<?php echo esc_url(home_url('/videoclipes')); ?>"
                    class="primary-nav__link"
                    data-spa-link
                >
                    <?php esc_html_e('Videoclipes', 'vinspe'); ?>
                </a>
            </li>
            <li class="primary-nav__item">
                <a
                    href="<?php echo esc_url(home_url('/artistas')); ?>"
                    class="primary-nav__link"
                    data-spa-link
                >
                    <?php esc_html_e('Artistas', 'vinspe'); ?>
                </a>
            </li>
            <li class="primary-nav__item">
                <a
                    href="<?php echo esc_url(home_url('/rankings')); ?>"
                    class="primary-nav__link"
                    data-spa-link
                >
                    <?php esc_html_e('Rankings', 'vinspe'); ?>
                </a>
            </li>
            <li class="primary-nav__item">
                <a
                    href="<?php echo esc_url(home_url('/listas')); ?>"
                    class="primary-nav__link"
                    data-spa-link
                >
                    <?php esc_html_e('Listas', 'vinspe'); ?>
                </a>
            </li>
        </ul>
    </div>
</nav>
