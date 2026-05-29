<?php

declare(strict_types=1);

$isEn = vinspe_lang() === 'en';
$ftUrl = static fn(string $pt): string => vinspe_url($pt);
$ft    = static fn(string $key, string $pt): string => $isEn ? vt($key) : $pt;
?>
<footer class="site-footer site-footer--v2" role="contentinfo">

    <div class="site-footer__top">
        <div class="container site-footer__top-inner">

            <!-- Brand + tagline -->
            <div class="site-footer__brand">
                <a class="site-brand site-footer__brand-link" href="<?php echo esc_url(home_url('/')); ?>" data-spa-link aria-label="Vinspe — início">
                    <!-- Logo dark (padrão) -->
                    <img class="site-brand__logo site-brand__logo--dark" src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo.png'); ?>" alt="Vinspe" loading="eager" decoding="async">
                    <!-- Logo light mode -->
                    <img class="site-brand__logo site-brand__logo--light" src="<?php echo esc_url(get_template_directory_uri() . '/assets/src/images/vinspe-logo-light.png'); ?>" alt="Vinspe" loading="eager" decoding="async">
                </a>
                <p class="site-footer__tagline">
                    <?php echo esc_html($ft('footer.tagline', 'Reviews, rankings e listas para quem vê videoclipes como cinema em miniatura.')); ?>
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
                    <p class="site-footer__nav-heading"><?php echo esc_html($ft('footer.discover', 'Descobrir')); ?></p>
                    <nav aria-label="<?php echo esc_attr($ft('footer.discover', 'Descobrir')); ?>">
                        <ul class="site-footer__nav-list" role="list">
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/videoclipes')); ?>" data-spa-link><?php echo esc_html($ft('footer.videos', 'Videoclipes')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/rankings')); ?>" data-spa-link><?php echo esc_html($ft('footer.rankings', 'Rankings')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/listas')); ?>" data-spa-link><?php echo esc_html($ft('footer.lists', 'Listas')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/pessoas')); ?>" data-spa-link><?php echo esc_html($ft('footer.people', 'Pessoas')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/feed')); ?>" data-spa-link><?php echo esc_html($ft('footer.feed', 'Feed')); ?></a></li>
                        </ul>
                    </nav>
                </div>
                <div class="site-footer__nav-col">
                    <p class="site-footer__nav-heading"><?php echo esc_html($ft('footer.community', 'Comunidade')); ?></p>
                    <nav aria-label="<?php echo esc_attr($ft('footer.community', 'Comunidade')); ?>">
                        <ul class="site-footer__nav-list" role="list">
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url($ftUrl('/contribuir')); ?>" data-spa-link><?php echo esc_html($ft('footer.contribute', 'Contribuir')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url(wp_registration_url()); ?>"><?php echo esc_html($ft('footer.create_acct', 'Criar conta')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="<?php echo esc_url(wp_login_url()); ?>"><?php echo esc_html($ft('footer.signin', 'Entrar')); ?></a></li>
                        </ul>
                    </nav>
                </div>
                <div class="site-footer__nav-col">
                    <p class="site-footer__nav-heading"><?php echo esc_html($ft('footer.about', 'Sobre')); ?></p>
                    <nav aria-label="<?php echo esc_attr($ft('footer.about', 'Sobre')); ?>">
                        <ul class="site-footer__nav-list" role="list">
                            <li><a class="site-footer__nav-link" href="#"><?php echo esc_html($ft('footer.about_proj', 'Sobre o projeto')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="#"><?php echo esc_html($ft('footer.privacy', 'Política de privacidade')); ?></a></li>
                            <li><a class="site-footer__nav-link" href="#"><?php echo esc_html($ft('footer.terms', 'Termos de uso')); ?></a></li>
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
                <?php echo esc_html($ft('footer.serious', 'Feito para quem leva videoclipes a sério.')); ?>
            </p>
            <p class="site-footer__dev">
                <?php echo esc_html($ft('footer.dev_by', 'Desenvolvido por')); ?>
                <a class="site-footer__dev-link" href="#" rel="noopener noreferrer">Pedro Rago</a>
            </p>
        </div>
    </div>

</footer>

<?php include __DIR__ . '/toast.php'; ?>
<?php include __DIR__ . '/modal.php'; ?>
