<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

/*
 * Variáveis esperadas (injetadas pelo Bootstrap):
 *   $stats   : array com contadores gerais
 *   $recentReviews : array últimas avaliações
 *   $recentUsers   : array últimos usuários registrados
 *   $pendingContributions : int total de contribuições pendentes
 *   $topVideos     : array top 5 por avaliação
 */

$stats               = $stats ?? [];
$recentReviews       = $recentReviews ?? [];
$recentUsers         = $recentUsers ?? [];
$pendingCount        = (int) ($pendingContributions ?? 0);
$topVideos           = $topVideos ?? [];
?>
<div class="wrap vinspe-admin-page">

    <!-- ── PAGE HEADER ──────────────────────────────────────────────── -->
    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>
                    <rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
                </svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Dashboard</h1>
                <p class="va-page-header__sub">Visão geral da plataforma Vinspe — <?php echo esc_html(wp_date('d \d\e F \d\e Y')); ?></p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <a href="<?php echo esc_url(home_url('/')); ?>" target="_blank" class="va-btn va-btn--secondary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                Ver site
            </a>
            <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-catalog', admin_url('admin.php'))); ?>" class="va-btn va-btn--primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Adicionar vídeo
            </a>
        </div>
    </div>

    <?php if ($pendingCount > 0) : ?>
    <div class="va-notice va-notice--warning">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>
            <strong><?php echo esc_html($pendingCount); ?> contribuiç<?php echo $pendingCount === 1 ? 'ão pendente' : 'ões pendentes'; ?></strong> aguardando moderação.
            <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-contributions', admin_url('admin.php'))); ?>" style="color:inherit;font-weight:600;margin-left:8px;">Moderar agora →</a>
        </span>
    </div>
    <?php endif; ?>

    <!-- ── STAT CARDS ───────────────────────────────────────────────── -->
    <div class="va-stats-grid">
        <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-catalog', admin_url('admin.php'))); ?>" class="va-stat-card" style="text-decoration:none">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--red">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php echo esc_html(number_format((int)($stats['videos'] ?? 0))); ?></div>
            <div class="va-stat-card__label">Videoclipes</div>
        </a>

        <div class="va-stat-card">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--yellow">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php echo esc_html(number_format((int)($stats['reviews'] ?? 0))); ?></div>
            <div class="va-stat-card__label">Avaliações</div>
        </div>

        <a href="<?php echo esc_url(admin_url('users.php')); ?>" class="va-stat-card" style="text-decoration:none">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--blue">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php echo esc_html(number_format((int)($stats['users'] ?? 0))); ?></div>
            <div class="va-stat-card__label">Usuários</div>
        </a>

        <div class="va-stat-card">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--green">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php echo esc_html(number_format((int)($stats['lists'] ?? 0))); ?></div>
            <div class="va-stat-card__label">Listas públicas</div>
        </div>

        <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-contributions', admin_url('admin.php'))); ?>" class="va-stat-card" style="text-decoration:none">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--orange">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php echo esc_html(number_format((int)($stats['contributions'] ?? 0))); ?></div>
            <div class="va-stat-card__label">Contribuições</div>
        </a>

        <div class="va-stat-card">
            <div class="va-stat-card__header">
                <div class="va-stat-card__icon va-stat-card__icon--purple">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.77 12.5a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.68 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                </div>
            </div>
            <div class="va-stat-card__value"><?php
                $avg = $stats['avg_rating'] ?? null;
                echo esc_html($avg !== null ? number_format((float)$avg, 1) : '—');
            ?></div>
            <div class="va-stat-card__label">Média geral</div>
        </div>
    </div>

    <!-- ── GRID PRINCIPAL ───────────────────────────────────────────── -->
    <div style="display:grid;grid-template-columns:1fr 360px;gap:24px;align-items:start;">

        <!-- Últimas avaliações -->
        <div class="va-section">
            <div class="va-section__head">
                <h2 class="va-section__title">Avaliações recentes</h2>
                <div class="va-section__actions">
                    <a href="<?php echo esc_url(add_query_arg('page', 'vinspe-reviews', admin_url('admin.php'))); ?>" class="va-btn va-btn--ghost va-btn--sm">Ver todas →</a>
                </div>
            </div>
            <?php if (empty($recentReviews)) : ?>
            <div class="va-empty">
                <div class="va-empty__icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                </div>
                <p class="va-empty__title">Nenhuma avaliação ainda</p>
                <p class="va-empty__sub">As avaliações dos usuários aparecerão aqui.</p>
            </div>
            <?php else : ?>
            <div class="va-table-wrap">
                <table class="va-table">
                    <thead>
                        <tr>
                            <th>Videoclipe</th>
                            <th>Usuário</th>
                            <th style="text-align:center">Nota</th>
                            <th>Data</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentReviews as $r) : ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url(home_url('/videoclipe/' . ($r->mv_slug ?? ''))); ?>" target="_blank" class="va-table__title">
                                    <?php echo esc_html(wp_trim_words($r->mv_title ?? '—', 6)); ?>
                                </a>
                                <div class="va-table__meta"><?php echo esc_html($r->artist_name ?? ''); ?></div>
                            </td>
                            <td class="muted"><?php echo esc_html($r->author_name ?? '—'); ?></td>
                            <td style="text-align:center">
                                <span style="font-weight:700;color:#f6b73c;"><?php echo esc_html(number_format((float)($r->rating ?? 0), 1)); ?></span>
                            </td>
                            <td class="muted" style="white-space:nowrap;font-size:12px;">
                                <?php echo esc_html($r->created_at ? wp_date('d/m/Y', strtotime($r->created_at)) : '—'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar direita -->
        <div style="display:flex;flex-direction:column;gap:20px;">

            <!-- Top videoclipes -->
            <div class="va-section">
                <div class="va-section__head">
                    <h2 class="va-section__title">Top videoclipes</h2>
                </div>
                <?php if (empty($topVideos)) : ?>
                <div style="padding:20px;text-align:center;color:var(--va-muted);font-size:13px;">Nenhum dado disponível.</div>
                <?php else : ?>
                <div style="padding:4px 0;">
                <?php foreach ($topVideos as $i => $mv) :
                    $rank = $i + 1;
                    $rankColor = $rank === 1 ? '#f6b73c' : ($rank === 2 ? '#94a3b8' : ($rank === 3 ? '#fb923c' : 'var(--va-muted)'));
                ?>
                    <div style="display:flex;align-items:center;gap:12px;padding:12px 20px;border-bottom:1px solid var(--va-border);">
                        <span style="font-size:13px;font-weight:800;color:<?php echo esc_attr($rankColor); ?>;width:18px;text-align:center;flex-shrink:0;"><?php echo $rank; ?></span>
                        <?php if (!empty($mv->thumb_large) || !empty($mv->thumb_original)) : ?>
                        <img src="<?php echo esc_url($mv->thumb_large ?: $mv->thumb_original); ?>" alt="" class="va-table__thumb" style="flex-shrink:0;">
                        <?php else : ?>
                        <div class="va-thumb-fallback" style="flex-shrink:0;">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>
                        </div>
                        <?php endif; ?>
                        <div style="flex:1;min-width:0;">
                            <a href="<?php echo esc_url(home_url('/videoclipe/' . ($mv->slug ?? ''))); ?>" target="_blank" class="va-table__title" style="font-size:12px;">
                                <?php echo esc_html(wp_trim_words($mv->title ?? '—', 5)); ?>
                            </a>
                            <div class="va-table__meta"><?php echo esc_html($mv->artist_name ?? ''); ?></div>
                        </div>
                        <span style="font-weight:700;color:#f6b73c;font-size:13px;flex-shrink:0;">
                            <?php echo isset($mv->avg_rating) ? esc_html(number_format((float)$mv->avg_rating, 1)) : '—'; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Novos usuários -->
            <div class="va-section">
                <div class="va-section__head">
                    <h2 class="va-section__title">Novos usuários</h2>
                    <a href="<?php echo esc_url(admin_url('users.php')); ?>" class="va-btn va-btn--ghost va-btn--sm">Ver todos →</a>
                </div>
                <?php if (empty($recentUsers)) : ?>
                <div style="padding:20px;text-align:center;color:var(--va-muted);font-size:13px;">Nenhum usuário ainda.</div>
                <?php else : ?>
                <div style="padding:4px 0;">
                <?php foreach ($recentUsers as $u) :
                    $avatarUrl  = (string) get_user_meta((int)$u->ID, 'vinspe_avatar_url', true);
                    $initial    = mb_strtoupper(mb_substr($u->display_name ?: '?', 0, 1));
                ?>
                    <div style="display:flex;align-items:center;gap:10px;padding:10px 20px;border-bottom:1px solid var(--va-border);">
                        <?php if ($avatarUrl !== '') : ?>
                        <img src="<?php echo esc_url($avatarUrl); ?>" alt="" style="width:30px;height:30px;border-radius:50%;object-fit:cover;flex-shrink:0;">
                        <?php else : ?>
                        <div style="width:30px;height:30px;border-radius:50%;background:var(--va-red-soft);border:1px solid rgba(188,31,46,0.2);display:grid;place-items:center;font-size:12px;font-weight:700;color:var(--va-red);flex-shrink:0;"><?php echo esc_html($initial); ?></div>
                        <?php endif; ?>
                        <div style="flex:1;min-width:0;">
                            <div style="font-size:13px;font-weight:600;color:var(--va-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo esc_html($u->display_name ?? '—'); ?></div>
                            <div style="font-size:11px;color:var(--va-muted);">@<?php echo esc_html($u->user_login ?? ''); ?></div>
                        </div>
                        <span style="font-size:11px;color:var(--va-muted);flex-shrink:0;"><?php echo esc_html($u->user_registered ? wp_date('d/m', strtotime($u->user_registered)) : ''); ?></span>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        </div><!-- /sidebar -->
    </div><!-- /grid -->

    <!-- ── AÇÕES RÁPIDAS ─────────────────────────────────────────────── -->
    <div class="va-section" style="margin-top:24px;">
        <div class="va-section__head">
            <h2 class="va-section__title">Ações rápidas</h2>
        </div>
        <div style="padding:20px 22px;display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;">
            <?php
            $quickLinks = [
                ['icon' => '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>',
                 'label' => 'Gerenciar vídeos',    'url' => add_query_arg('page', 'vinspe-catalog',       admin_url('admin.php'))],
                ['icon' => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
                 'label' => 'Feed de atividade',   'url' => home_url('/feed'), 'ext' => true],
                ['icon' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
                 'label' => 'Importar IMVDb',      'url' => add_query_arg('page', 'mvp-importer',         admin_url('tools.php'))],
                ['icon' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
                 'label' => 'Contribuições',       'url' => add_query_arg('page', 'vinspe-contributions', admin_url('admin.php'))],
                ['icon' => '<path d="M23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>',
                 'label' => 'Publicidade',         'url' => add_query_arg('page', 'vinspe-ads',            admin_url('admin.php'))],
                ['icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
                 'label' => 'Configurações',       'url' => add_query_arg('page', 'vinspe-settings',       admin_url('admin.php'))],
            ];
            foreach ($quickLinks as $ql) :
                $target = !empty($ql['ext']) ? ' target="_blank"' : '';
            ?>
            <a href="<?php echo esc_url($ql['url']); ?>"<?php echo $target; ?> style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:var(--va-surface2);border:1px solid var(--va-border);border-radius:var(--va-radius);color:var(--va-text);text-decoration:none;font-size:13px;font-weight:600;transition:all 0.15s;" onmouseover="this.style.borderColor='rgba(188,31,46,0.35)';this.style.color='#ff6170';" onmouseout="this.style.borderColor='var(--va-border)';this.style.color='var(--va-text)';">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><?php echo $ql['icon']; ?></svg>
                <?php echo esc_html($ql['label']); ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

</div><!-- /.wrap -->
