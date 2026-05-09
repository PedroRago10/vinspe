<?php

declare(strict_types=1);

/**
 * Partial template: Site footer.
 *
 * Requirement 14.1 — Mobile-first layout.
 * Requirement 14.6 — Keyboard navigation + ARIA.
 */
?>
<footer class="site-footer" role="contentinfo">
    <div class="container site-footer__inner">

        <div class="site-footer__brand">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="site-footer__logo-link" aria-label="<?php esc_attr_e('Vinspe — Página inicial', 'vinspe'); ?>">
                <span class="site-footer__logo-text"><?php echo esc_html(get_bloginfo('name')); ?></span>
            </a>
            <p class="site-footer__tagline">
                <?php esc_html_e('A plataforma social de reviews de videoclipes musicais.', 'vinspe'); ?>
            </p>
        </div>

        <nav class="site-footer__nav" aria-label="<?php esc_attr_e('Links do rodapé', 'vinspe'); ?>">
            <ul class="site-footer__nav-list" role="list">
                <li><a href="<?php echo esc_url(home_url('/sobre')); ?>" class="site-footer__nav-link"><?php esc_html_e('Sobre', 'vinspe'); ?></a></li>
                <li><a href="<?php echo esc_url(home_url('/contato')); ?>" class="site-footer__nav-link"><?php esc_html_e('Contato', 'vinspe'); ?></a></li>
                <li><a href="<?php echo esc_url(home_url('/privacidade')); ?>" class="site-footer__nav-link"><?php esc_html_e('Privacidade', 'vinspe'); ?></a></li>
                <li><a href="<?php echo esc_url(home_url('/termos')); ?>" class="site-footer__nav-link"><?php esc_html_e('Termos de Uso', 'vinspe'); ?></a></li>
            </ul>
        </nav>

        <p class="site-footer__copy">
            <?php
            echo esc_html(
                sprintf(
                    /* translators: %s: current year */
                    __('© %s Vinspe. Todos os direitos reservados.', 'vinspe'),
                    date('Y')
                )
            );
            ?>
        </p>

    </div><!-- /.container -->
</footer>
