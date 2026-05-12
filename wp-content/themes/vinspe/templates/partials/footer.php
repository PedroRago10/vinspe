<?php

declare(strict_types=1);

?>
<footer class="site-footer site-footer--v2" role="contentinfo">

    <div class="site-footer__top">
        <div class="container site-footer__top-inner">

            <!-- Brand + tagline -->
            <div class="site-footer__brand">
                <a class="site-brand site-footer__brand-link" href="<?php echo esc_url(home_url('/')); ?>" data-spa-link aria-label="Vinspe — início">
                <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="" loading="eager" decoding="async">
                </a>
                <p class="site-footer__tagline">
                    <?php esc_html_e('Reviews, rankings e listas para quem vê videoclipes como cinema em miniatura.', 'vinspe'); ?>
                </p>
                <div class="site-footer__social">
                    <a class="site-footer__social-link" href="#" aria-label="Instagram" rel="noopener noreferrer">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
                    </a>
                    <a class="site-footer__social-link" href="#" aria-label="Twitter / X" rel="noopener noreferrer">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                    </a>
                    <a class="site-footer__social-link" href="#" aria-label="Letterboxd" rel="noopener noreferrer">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8M12 8v8"/></svg>
                    </a>
                </div>
            </div>

            <!-- Nav cols -->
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
                <div class="site-footer__nav-col">
                    <p class="site-footer__nav-heading"><?php esc_html_e('Sobre', 'vinspe'); ?></p>
                    <nav aria-label="<?php esc_attr_e('Sobre', 'vinspe'); ?>">
                        <ul class="site-footer__nav-list" role="list">
                            <li><a class="site-footer__nav-link" href="#"><?php esc_html_e('Sobre o projeto', 'vinspe'); ?></a></li>
                            <li><a class="site-footer__nav-link" href="#"><?php esc_html_e('Política de privacidade', 'vinspe'); ?></a></li>
                            <li><a class="site-footer__nav-link" href="#"><?php esc_html_e('Termos de uso', 'vinspe'); ?></a></li>
                        </ul>
                    </nav>
                </div>
            </div>

        </div>
    </div>

    <!-- Divider com glow -->
    <div class="site-footer__divider" aria-hidden="true"></div>

    <!-- Bottom bar -->
    <div class="site-footer__bottom">
        <div class="container site-footer__bottom-inner">
            <p class="site-footer__copy">
                &copy; <?php echo esc_html((string) date('Y')); ?> Vinspe &mdash; <?php esc_html_e('Todos os direitos reservados', 'vinspe'); ?>
            </p>
            <p class="site-footer__made">
                <?php esc_html_e('Feito para quem leva videoclipes a sério.', 'vinspe'); ?>
            </p>
            <p class="site-footer__dev">
                <?php esc_html_e('Desenvolvido por', 'vinspe'); ?>
                <a class="site-footer__dev-link" href="#" rel="noopener noreferrer">Pedro Rago</a>
            </p>
        </div>
    </div>

</footer>

<?php include __DIR__ . '/toast.php'; ?>
<?php include __DIR__ . '/modal.php'; ?>
