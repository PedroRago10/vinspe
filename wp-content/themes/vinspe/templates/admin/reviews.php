<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$reviews  = $reviews ?? [];
$total    = $total ?? 0;
$page     = $page ?? 1;
$pages    = $pages ?? 1;
$search   = $search ?? '';

$currentUrl = add_query_arg('page', 'vinspe-reviews', admin_url('admin.php'));
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Avaliações</h1>
                <p class="va-page-header__sub"><?php echo esc_html(number_format($total)); ?> avaliação<?php echo $total !== 1 ? 'ões' : ''; ?> publicada<?php echo $total !== 1 ? 's' : ''; ?></p>
            </div>
        </div>
        <div class="va-page-header__actions">
            <form method="get" style="display:flex;gap:0;">
                <input type="hidden" name="page" value="vinspe-reviews">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Buscar por usuário, vídeo ou texto…"
                    style="background:var(--va-surface2);border:1px solid var(--va-border2);border-right:0;border-radius:8px 0 0 8px;color:var(--va-text);font-size:13px;padding:6px 12px;min-width:260px;outline:none;">
                <button type="submit" style="background:var(--va-surface2);border:1px solid var(--va-border2);border-left:0;border-radius:0 8px 8px 0;color:var(--va-muted);padding:0 10px;cursor:pointer;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </form>
        </div>
    </div>

    <div class="va-section">
        <?php if (empty($reviews)) : ?>
        <div class="va-empty">
            <div class="va-empty__icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2z"/></svg>
            </div>
            <p class="va-empty__title">Nenhuma avaliação encontrada</p>
            <p class="va-empty__sub">As avaliações dos usuários aparecerão aqui.</p>
        </div>
        <?php else : ?>
        <div class="va-table-wrap">
            <table class="va-table">
                <thead>
                    <tr>
                        <th>Videoclipe</th>
                        <th>Usuário</th>
                        <th style="text-align:center;width:70px;">Nota</th>
                        <th>Texto</th>
                        <th style="text-align:center;width:70px;">Curtidas</th>
                        <th>Data</th>
                        <th style="width:80px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reviews as $r) :
                    $nonce     = wp_create_nonce('vinspe_review_action');
                    $deleteUrl = add_query_arg(['action'=>'delete','id'=>$r->id,'_wpnonce'=>$nonce], $currentUrl);
                    $previewUrl = home_url('/videoclipe/' . ($r->mv_slug ?? ''));

                    // Cor da nota
                    $rating   = (float)($r->rating ?? 0);
                    $rColor   = $rating >= 8 ? '#4ade80' : ($rating >= 6 ? '#f6b73c' : ($rating >= 4 ? '#fb923c' : '#f87171'));
                ?>
                <tr>
                    <td>
                        <a href="<?php echo esc_url($previewUrl); ?>" target="_blank" class="va-table__title">
                            <?php echo esc_html(wp_trim_words($r->mv_title ?? '—', 6)); ?>
                        </a>
                    </td>
                    <td>
                        <div style="font-size:13px;font-weight:600;color:var(--va-text);"><?php echo esc_html($r->author_name ?? '—'); ?></div>
                        <div class="va-table__meta">@<?php echo esc_html($r->author_login ?? ''); ?></div>
                    </td>
                    <td style="text-align:center;">
                        <span style="font-weight:800;font-size:15px;color:<?php echo esc_attr($rColor); ?>;"><?php echo esc_html(number_format($rating, 1)); ?></span>
                    </td>
                    <td style="max-width:300px;">
                        <?php if (!empty($r->review_text)) : ?>
                        <span style="font-size:12px;color:var(--va-muted2);line-height:1.5;">
                            <?php echo esc_html(wp_trim_words($r->review_text, 15)); ?>
                        </span>
                        <?php else : ?>
                        <span class="muted" style="font-size:12px;font-style:italic;">Sem texto</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;color:var(--va-muted);"><?php echo esc_html(number_format((int)($r->like_count ?? 0))); ?></td>
                    <td class="muted" style="font-size:12px;white-space:nowrap;">
                        <?php echo esc_html($r->created_at ? wp_date('d/m/Y', strtotime($r->created_at)) : '—'); ?>
                    </td>
                    <td>
                        <a href="<?php echo esc_url($deleteUrl); ?>"
                           class="va-btn va-btn--danger va-btn--sm"
                           onclick="return confirm('Excluir esta avaliação permanentemente?');">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Paginação -->
    <?php if ($pages > 1) : ?>
    <div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:24px;flex-wrap:wrap;">
        <?php for ($i = 1; $i <= $pages; $i++) :
            $pUrl   = add_query_arg(['paged'=>$i,'s'=>$search], $currentUrl);
            $active = $i === $page;
        ?>
        <a href="<?php echo esc_url($pUrl); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

</div>
