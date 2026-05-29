<?php
declare(strict_types=1);
if (!current_user_can('manage_options')) wp_die('Acesso negado', 403);

wp_enqueue_style('vinspe-admin', get_template_directory_uri() . '/assets/src/css/admin.css', [], filemtime(get_template_directory() . '/assets/src/css/admin.css'));
add_filter('admin_body_class', fn(string $c) => $c . ' vinspe-admin-page');

$contributions = $contributions ?? [];
$statusFilter  = $statusFilter ?? 'pending';
$statusCounts  = $statusCounts ?? [];
$total         = $total ?? 0;
$page          = $page ?? 1;
$pages         = $pages ?? 1;

$statusLabels = ['pending' => 'Pendentes', 'approved' => 'Aprovadas', 'rejected' => 'Rejeitadas', 'all' => 'Todas'];
$currentUrl   = add_query_arg('page', 'vinspe-contributions', admin_url('admin.php'));

$typeLabels = [
    'music_video' => 'Videoclipe',
    'artist'      => 'Artista',
    'director'    => 'Diretor',
    'studio'      => 'Produtora',
];
?>
<div class="wrap vinspe-admin-page">

    <div class="va-page-header">
        <div class="va-page-header__left">
            <div class="va-page-header__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
            </div>
            <div>
                <h1 class="va-page-header__title">Contribuições</h1>
                <p class="va-page-header__sub">Fila de moderação de conteúdo enviado pela comunidade</p>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div style="display:flex;align-items:center;gap:4px;margin-bottom:20px;flex-wrap:wrap;">
        <?php foreach ($statusLabels as $sVal => $sLabel) :
            $count  = $statusCounts[$sVal] ?? 0;
            $active = $statusFilter === $sVal;
            $url    = add_query_arg('status', $sVal, $currentUrl);
        ?>
        <a href="<?php echo esc_url($url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;text-decoration:none;transition:all 0.15s;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>">
            <?php echo esc_html($sLabel); ?>
            <span style="opacity:0.75;">(<?php echo esc_html(number_format($count)); ?>)</span>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="va-section">
        <?php if (empty($contributions)) : ?>
        <div class="va-empty">
            <div class="va-empty__icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </div>
            <p class="va-empty__title">Nenhuma contribuição <?php echo $statusFilter !== 'all' ? esc_html(strtolower($statusLabels[$statusFilter] ?? $statusFilter)) : ''; ?></p>
            <p class="va-empty__sub">Quando usuários enviarem conteúdo, aparecerá aqui para moderação.</p>
        </div>
        <?php else : ?>
        <div class="va-table-wrap">
            <table class="va-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Tipo</th>
                        <th>Autor</th>
                        <th>Dados enviados</th>
                        <th>Data</th>
                        <th>Status</th>
                        <?php if ($statusFilter === 'pending' || $statusFilter === 'all') : ?><th>Ações</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($contributions as $c) :
                    $nonce     = wp_create_nonce('vinspe_contribution_action');
                    $approveUrl = add_query_arg(['action'=>'approve','id'=>$c->id,'_wpnonce'=>$nonce], $currentUrl);
                    $rejectUrl  = add_query_arg(['action'=>'reject', 'id'=>$c->id,'_wpnonce'=>$nonce,'reason'=>urlencode('Não atende aos critérios de qualidade.')], $currentUrl);
                    $typeLabel = $typeLabels[$c->object_type ?? ''] ?? ($c->object_type ?? '—');

                    $badgeClass = match($c->status ?? '') {
                        'pending'  => 'va-badge--pending',
                        'approved' => 'va-badge--active',
                        'rejected' => 'va-badge--rejected',
                        default    => 'va-badge--draft',
                    };
                    $badgeLabelMap = ['pending' => 'Pendente', 'approved' => 'Aprovada', 'rejected' => 'Rejeitada'];
                    $badgeLabel = $badgeLabelMap[$c->status ?? ''] ?? ucfirst($c->status ?? '');

                    // Tenta decodificar os dados da contribuição
                    $data = [];
                    if (!empty($c->payload)) {
                        $decoded = json_decode($c->payload, true);
                        if (is_array($decoded)) $data = $decoded;
                    }
                ?>
                <tr>
                    <td class="muted" style="font-size:12px;">#<?php echo esc_html($c->id); ?></td>
                    <td>
                        <span style="background:var(--va-surface2);border:1px solid var(--va-border);padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;color:var(--va-muted2);">
                            <?php echo esc_html($typeLabel); ?>
                        </span>
                    </td>
                    <td>
                        <div style="font-size:13px;font-weight:600;color:var(--va-text);"><?php echo esc_html($c->author_name ?? '—'); ?></div>
                        <div class="va-table__meta">@<?php echo esc_html($c->author_login ?? ''); ?></div>
                    </td>
                    <td style="max-width:280px;">
                        <?php if (!empty($data)) : ?>
                        <div style="font-size:12px;color:var(--va-muted2);line-height:1.6;">
                            <?php
                            // Mostra campos mais relevantes primeiro
                            $priorityKeys = ['name', 'title_pt_br', 'artist_name_new', 'genre_name_new', 'youtube_id', 'country_code', 'bio'];
                            $shown = 0;
                            foreach ($priorityKeys as $pk) {
                                if (isset($data[$pk]) && $data[$pk] !== '' && $shown < 5) {
                                    $label = match($pk) {
                                        'name' => 'Nome',
                                        'title_pt_br' => 'Título',
                                        'artist_name_new' => 'Artista (novo)',
                                        'genre_name_new' => 'Gênero (novo)',
                                        'youtube_id' => 'YouTube',
                                        'country_code' => 'País',
                                        'bio' => 'Bio',
                                        default => $pk,
                                    };
                                    echo '<span style="display:inline-block;margin-right:12px;">';
                                    echo '<strong style="color:var(--va-muted);">' . esc_html($label) . ':</strong> ';
                                    echo esc_html(is_string($data[$pk]) ? wp_trim_words($data[$pk], 8) : json_encode($data[$pk]));
                                    echo '</span>';
                                    $shown++;
                                }
                            }
                            // Mostra outros campos restantes
                            foreach ($data as $k => $v) {
                                if (in_array($k, $priorityKeys, true) || $shown >= 5) continue;
                                echo '<span style="display:inline-block;margin-right:12px;">';
                                echo '<strong style="color:var(--va-muted);">' . esc_html($k) . ':</strong> ';
                                echo esc_html(is_string($v) ? wp_trim_words($v, 6) : json_encode($v));
                                echo '</span>';
                                $shown++;
                            }
                            ?>
                        </div>
                        <?php else : ?>
                        <span class="muted">—</span>
                        <?php endif; ?>
                        <?php if (!empty($c->rejection_reason)) : ?>
                        <div style="margin-top:4px;font-size:11px;color:#f87171;">
                            <strong>Motivo:</strong> <?php echo esc_html($c->rejection_reason); ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="muted" style="font-size:12px;white-space:nowrap;">
                        <?php echo esc_html($c->created_at ? wp_date('d/m/Y H:i', strtotime($c->created_at)) : '—'); ?>
                    </td>
                    <td>
                        <span class="va-badge <?php echo esc_attr($badgeClass); ?>"><?php echo esc_html($badgeLabel); ?></span>
                    </td>
                    <?php if ($statusFilter === 'pending' || $statusFilter === 'all') : ?>
                    <td>
                        <?php if (($c->status ?? '') === 'pending') : ?>
                        <div class="va-table__actions">
                            <a href="<?php echo esc_url($approveUrl); ?>" class="va-btn va-btn--sm" style="background:rgba(34,197,94,0.12);color:#4ade80;border-color:rgba(34,197,94,0.2);">Aprovar</a>
                            <a href="<?php echo esc_url($rejectUrl); ?>" class="va-btn va-btn--danger va-btn--sm">Rejeitar</a>
                        </div>
                        <?php else : ?>
                        <span class="muted" style="font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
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
            $pUrl = add_query_arg(['paged'=>$i,'status'=>$statusFilter], $currentUrl);
            $active = $i === $page;
        ?>
        <a href="<?php echo esc_url($pUrl); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;<?php echo $active ? 'background:var(--va-red);color:#fff;' : 'background:var(--va-surface2);color:var(--va-muted2);border:1px solid var(--va-border);'; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

</div>
