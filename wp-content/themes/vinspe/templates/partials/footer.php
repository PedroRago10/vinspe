<?php

declare(strict_types=1);

?>
<footer class="site-footer" role="contentinfo">
    <div class="container site-footer__inner">
        <div class="site-footer__brand">
            <a class="site-brand" href="<?php echo esc_url(home_url('/')); ?>" data-spa-link>
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="" loading="lazy" decoding="async">
            </a>
            <p class="site-footer__tagline">
                <?php esc_html_e('Reviews, rankings e listas para quem ve videoclipes como cinema em miniatura.', 'vinspe'); ?>
            </p>
        </div>

        <div class="site-footer__nav-group">
            <div class="site-footer__nav-col">
                <p class="site-footer__nav-heading"><?php esc_html_e('Descobrir', 'vinspe'); ?></p>
                <nav aria-label="<?php esc_attr_e('Descobrir', 'vinspe'); ?>">
                    <ul class="site-footer__nav-list" role="list">
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(home_url('/videoclipes')); ?>" data-spa-link><?php esc_html_e('Videoclipes', 'vinspe'); ?></a></li>
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(home_url('/rankings')); ?>" data-spa-link><?php esc_html_e('Rankings', 'vinspe'); ?></a></li>
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(home_url('/listas')); ?>" data-spa-link><?php esc_html_e('Listas', 'vinspe'); ?></a></li>
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(home_url('/feed')); ?>" data-spa-link><?php esc_html_e('Feed', 'vinspe'); ?></a></li>
                    </ul>
                </nav>
            </div>
            <div class="site-footer__nav-col">
                <p class="site-footer__nav-heading"><?php esc_html_e('Comunidade', 'vinspe'); ?></p>
                <nav aria-label="<?php esc_attr_e('Comunidade', 'vinspe'); ?>">
                    <ul class="site-footer__nav-list" role="list">
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(home_url('/contribuir')); ?>" data-spa-link><?php esc_html_e('Contribuir', 'vinspe'); ?></a></li>
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(wp_registration_url()); ?>"><?php esc_html_e('Criar conta', 'vinspe'); ?></a></li>
                        <li><a class="site-footer__nav-link" href="<?php echo esc_url(wp_login_url()); ?>"><?php esc_html_e('Entrar', 'vinspe'); ?></a></li>
                    </ul>
                </nav>
            </div>
        </div>
    </div>

    <div class="site-footer__bottom">
        <div class="container site-footer__bottom-inner">
            <p class="site-footer__copy">
                <?php echo esc_html(sprintf('(c) %s Vinspe', date('Y'))); ?>
                <span aria-hidden="true">/</span>
                <?php esc_html_e('Todos os direitos reservados', 'vinspe'); ?>
            </p>
            <p class="site-footer__made"><?php esc_html_e('Feito para quem leva videoclipes a serio.', 'vinspe'); ?></p>
        </div>
    </div>
</footer>

<?php include __DIR__ . '/toast.php'; ?>
<?php include __DIR__ . '/modal.php'; ?>
