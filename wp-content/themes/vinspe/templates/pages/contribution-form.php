<?php declare(strict_types=1);
/**
 * Page template: Contribuir v2
 * Variables injected by page-contribuir.php
 */

$isLoggedIn        = $isLoggedIn        ?? false;
$myContributions   = $myContributions   ?? [];
$genres            = $genres            ?? [];
$countries         = $countries         ?? [];
$existingArtists   = $existingArtists   ?? [];
$existingDirectors = $existingDirectors ?? [];
$existingMvs       = $existingMvs       ?? [];
$totalPending      = $totalPending      ?? 0;
$totalApproved     = $totalApproved     ?? 0;
$totalRejected     = $totalRejected     ?? 0;
$reputationScore   = $reputationScore   ?? 0;
$jsData            = $jsData            ?? '{}';

if ($reputationScore >= 500)     $tierLabel = vinspe_lang() === 'en' ? 'Expert'       : 'Especialista';
elseif ($reputationScore >= 200) $tierLabel = vinspe_lang() === 'en' ? 'Collaborator' : 'Colaborador';
elseif ($reputationScore >= 50)  $tierLabel = vinspe_lang() === 'en' ? 'Contributor'  : 'Contribuidor';
else                              $tierLabel = vinspe_lang() === 'en' ? 'Novice'       : 'Novato';

get_header();
include get_template_directory() . '/templates/partials/header.php';
include get_template_directory() . '/templates/partials/nav.php';
$isEn = vinspe_lang() === 'en';
?>
<main id="main-content" class="site-main contribuir-page" tabindex="-1">

    <!-- ══ HERO ══ -->
    <section class="contribuir-hero" aria-labelledby="contribuir-hero-title">
        <div class="contribuir-hero__bg" aria-hidden="true"></div>
        <div class="contribuir-hero__inner">

            <div class="contribuir-hero__copy">
                <p class="contribuir-hero__eyebrow"><?php echo esc_html($isEn ? 'Vinspe Community' : 'Comunidade Vinspe'); ?></p>
                <h1 id="contribuir-hero-title" class="contribuir-hero__title">
                    <?php echo $isEn ? 'Build the<br><em>catalog</em>' : 'Construa o<br><em>catálogo</em>'; ?>
                </h1>
                <p class="contribuir-hero__lead">
                    <?php echo esc_html($isEn
                        ? 'Help build the largest music video database. Add titles, fix data and earn reputation in the community.'
                        : 'Ajude a criar o maior banco de dados de videoclipes em português. Adicione títulos, corrija dados e acumule reputação na comunidade.'); ?>
                </p>
                <ul class="contribuir-hero__steps" aria-label="<?php echo esc_attr($isEn ? 'How to contribute' : 'Como contribuir'); ?>">
                    <li>
                        <span class="contribuir-step__num" aria-hidden="true">1</span>
                        <div>
                            <strong><?php echo esc_html($isEn ? 'Choose the type' : 'Escolha o tipo'); ?></strong>
                            <span><?php echo esc_html($isEn ? 'Music video, artist, director or studio' : 'Videoclipe, artista, diretor ou produtora'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="contribuir-step__num" aria-hidden="true">2</span>
                        <div>
                            <strong><?php echo esc_html($isEn ? 'Fill in the data' : 'Preencha os dados'); ?></strong>
                            <span><?php echo esc_html($isEn ? 'Use verifiable sources when possible' : 'Use fontes verificáveis quando possível'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="contribuir-step__num" aria-hidden="true">3</span>
                        <div>
                            <strong><?php echo esc_html($isEn ? 'Wait for review' : 'Aguarde a revisão'); ?></strong>
                            <span><?php echo esc_html($isEn ? 'Our team moderates within 24–48h' : 'Nossa equipe modera em 24–48h'); ?></span>
                        </div>
                    </li>
                </ul>
            </div><!-- /.contribuir-hero__copy -->

            <?php if ($isLoggedIn) : ?>
            <div class="contribuir-hero__card" aria-label="<?php echo esc_attr($isEn ? 'Your stats' : 'Suas estatísticas'); ?>">
                <div class="contribuir-hero__score">
                    <span class="contribuir-hero__score-num">
                        <?php echo esc_html((string)$reputationScore); ?><small>pts</small>
                    </span>
                    <span class="contribuir-hero__score-tier"><?php echo esc_html($tierLabel); ?></span>
                </div>
                <div class="contribuir-hero__card-stats">
                    <div class="contribuir-hero__stat">
                        <strong><?php echo esc_html((string)$totalApproved); ?></strong>
                        <span><?php echo esc_html($isEn ? 'Approved' : 'Aprovadas'); ?></span>
                    </div>
                    <div class="contribuir-hero__stat">
                        <strong><?php echo esc_html((string)$totalPending); ?></strong>
                        <span><?php echo esc_html($isEn ? 'Pending' : 'Pendentes'); ?></span>
                    </div>
                    <div class="contribuir-hero__stat">
                        <strong><?php echo esc_html((string)$totalRejected); ?></strong>
                        <span><?php echo esc_html($isEn ? 'Rejected' : 'Rejeitadas'); ?></span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </section><!-- /.contribuir-hero -->

    <?php if ($isLoggedIn) : ?>
    <!-- ══ BODY ══ -->
    <div class="contribuir-body">
        <div class="container contribuir-layout">

            <!-- ── FORM COLUMN ── -->
            <div class="contribuir-form-col">

                <!-- Mode selector — data-contribuir-mode-selector required by JS -->
                <div
                    class="contribuir-mode-selector"
                    data-contribuir-mode-selector
                    role="group"
                    aria-label="<?php echo esc_attr($isEn ? 'Contribution type' : 'Tipo de contribuição'); ?>"
                >
                    <button type="button" class="contribuir-mode-btn is-active" data-mode="new" aria-pressed="true">
                        <?php echo esc_html($isEn ? '+ Add new' : '+ Adicionar novo'); ?>
                    </button>
                    <button type="button" class="contribuir-mode-btn" data-mode="fix" aria-pressed="false">
                        <?php echo esc_html($isEn ? 'Fix existing' : 'Corrigir existente'); ?>
                    </button>
                </div>

                <!-- ═══ MODE PANEL: NEW (active by default) ═══ -->
                <div class="contribuir-mode-panel is-active contribuir-form-card" data-mode-panel="new">

                    <!-- Tabs — data-contribuir-tabs required by JS -->
                    <nav class="contribuir-tabs" data-contribuir-tabs role="tablist" aria-label="<?php echo esc_attr($isEn ? 'Item type to add' : 'Tipo de item a adicionar'); ?>">
                        <button type="button" class="contribuir-tab is-active" data-tab="mv" role="tab" aria-selected="true"><?php echo esc_html($isEn ? 'Music Video' : 'Videoclipe'); ?></button>
                        <button type="button" class="contribuir-tab" data-tab="artist" role="tab" aria-selected="false"><?php echo esc_html($isEn ? 'Artist' : 'Artista'); ?></button>
                        <button type="button" class="contribuir-tab" data-tab="director" role="tab" aria-selected="false"><?php echo esc_html($isEn ? 'Director' : 'Diretor'); ?></button>
                        <button type="button" class="contribuir-tab" data-tab="company" role="tab" aria-selected="false"><?php echo esc_html($isEn ? 'Studio' : 'Produtora'); ?></button>
                    </nav>

                    <!-- TAB: VIDEOCLIPE (active) -->
                    <div class="contribuir-tab-panel is-active" data-tab-panel="new-mv" role="tabpanel">
                        <form data-contribuir-form data-object-type="music_video" data-contribution-mode="new" novalidate>
                            <?php wp_nonce_field('wp_rest'); ?>
                            <input type="hidden" name="object_type" value="music_video">
                            <input type="hidden" name="contribution_mode" value="new">
                            <div class="contribuir-grid">
                                <div class="form-field form-field--full">
                                    <label for="new-mv-title">Título <span class="form-field__required">*</span></label>
                                    <input type="text" id="new-mv-title" name="title_pt_br" required data-field="title_pt_br" placeholder="Nome do videoclipe" autocomplete="off">
                                </div>
                                <div class="form-field">
                                    <label for="new-mv-artist">Artista</label>
                                    <select id="new-mv-artist" name="artist_id" data-new-entry-trigger="new-mv-artist-name">
                                        <option value="">Selecionar artista…</option>
                                        <?php foreach ($existingArtists as $a) : ?>
                                        <option value="<?php echo esc_attr((string)$a->ID); ?>"><?php echo esc_html((string)$a->name); ?></option>
                                        <?php endforeach; ?>
                                        <option value="__new__">+ Artista não listado…</option>
                                    </select>
                                    <input type="text" id="new-mv-artist-name" name="artist_name_new" placeholder="Nome do artista" autocomplete="off" class="form-field__new-entry" hidden data-new-entry-field>
                                </div>
                                <div class="form-field">
                                    <label for="new-mv-director">Diretor</label>
                                    <select id="new-mv-director" name="director_id">
                                        <option value="">Selecionar diretor…</option>
                                        <?php foreach ($existingDirectors as $d) : ?>
                                        <option value="<?php echo esc_attr((string)$d->ID); ?>"><?php echo esc_html((string)$d->name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="new-mv-year">Ano de lançamento</label>
                                    <input type="number" id="new-mv-year" name="release_year" min="1960" max="<?php echo esc_attr((string)(int)gmdate('Y')); ?>" placeholder="<?php echo esc_attr((string)(int)gmdate('Y')); ?>">
                                </div>
                                <div class="form-field">
                                    <label for="new-mv-genre">Gênero</label>
                                    <select id="new-mv-genre" name="genre_id" data-new-entry-trigger="new-mv-genre-name">
                                        <option value="">Selecionar gênero…</option>
                                        <?php foreach ($genres as $genre) : ?>
                                        <option value="<?php echo esc_attr((string)$genre->term_id); ?>"><?php echo esc_html((string)$genre->name); ?></option>
                                        <?php endforeach; ?>
                                        <option value="__new__">+ Gênero não listado…</option>
                                    </select>
                                    <input type="text" id="new-mv-genre-name" name="genre_name_new" placeholder="Nome do gênero (ex: K-pop)" autocomplete="off" class="form-field__new-entry" hidden data-new-entry-field>
                                </div>
                                <div class="form-field">
                                    <label for="new-mv-country">País</label>
                                    <select id="new-mv-country" name="country_code">
                                        <option value="">Selecionar país…</option>
                                        <?php foreach ($countries as $country) : ?>
                                        <option value="<?php echo esc_attr((string)$country->code); ?>"><?php echo esc_html((string)$country->name_pt_br); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field form-field--full">
                                    <label for="new-mv-youtube">ID do YouTube <span class="form-field__hint">(ex: dQw4w9WgXcQ)</span></label>
                                    <input type="text" id="new-mv-youtube" name="youtube_id" maxlength="11" placeholder="dQw4w9WgXcQ" autocomplete="off">
                                </div>
                                <div class="form-field form-field--full">
                                    <label for="new-mv-desc">Descrição / Notas</label>
                                    <textarea id="new-mv-desc" name="description_pt_br" rows="4" placeholder="Contexto, curiosidades, processo de produção…"></textarea>
                                </div>
                            </div>
                            <div class="contribuir-form-footer">
                                <button type="submit" class="btn btn--primary" data-submit-btn><?php echo esc_html($isEn ? 'Submit contribution' : 'Enviar contribuição'); ?></button>
                                <span class="contribuir-form-footer__note"><?php echo esc_html($isEn ? 'Reviewed by team before publishing' : 'Revisado pela equipe antes de publicar'); ?></span>
                            </div>
                            <div class="contribuir-feedback" role="alert" aria-live="polite" hidden data-form-feedback></div>
                        </form>
                    </div><!-- /new-mv -->

                    <!-- TAB: ARTISTA -->
                    <div class="contribuir-tab-panel" data-tab-panel="new-artist" role="tabpanel">
                        <form data-contribuir-form data-object-type="artist" data-contribution-mode="new" novalidate>
                            <?php wp_nonce_field('wp_rest'); ?>
                            <input type="hidden" name="object_type" value="artist">
                            <input type="hidden" name="contribution_mode" value="new">
                            <div class="contribuir-grid">
                                <div class="form-field form-field--full">
                                    <label for="new-artist-name">Nome artístico <span class="form-field__required">*</span></label>
                                    <input type="text" id="new-artist-name" name="name" required data-field="name" placeholder="Nome artístico ou nome completo" autocomplete="off">
                                </div>
                                <div class="form-field">
                                    <label for="new-artist-country">País de origem</label>
                                    <select id="new-artist-country" name="country_code">
                                        <option value="">Selecionar país…</option>
                                        <?php foreach ($countries as $country) : ?>
                                        <option value="<?php echo esc_attr((string)$country->code); ?>"><?php echo esc_html((string)$country->name_pt_br); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="new-artist-genre">Gênero principal</label>
                                    <select id="new-artist-genre" name="genre_id" data-new-entry-trigger="new-artist-genre-name">
                                        <option value="">Selecionar gênero…</option>
                                        <?php foreach ($genres as $genre) : ?>
                                        <option value="<?php echo esc_attr((string)$genre->term_id); ?>"><?php echo esc_html((string)$genre->name); ?></option>
                                        <?php endforeach; ?>
                                        <option value="__new__">+ Gênero não listado…</option>
                                    </select>
                                    <input type="text" id="new-artist-genre-name" name="genre_name_new" placeholder="Nome do gênero (ex: K-pop)" autocomplete="off" class="form-field__new-entry" hidden data-new-entry-field>
                                </div>
                                <div class="form-field form-field--full">
                                    <label for="new-artist-bio">Biografia</label>
                                    <textarea id="new-artist-bio" name="bio" rows="4" placeholder="Breve apresentação, história, conquistas…"></textarea>
                                </div>
                            </div>
                            <div class="contribuir-form-footer">
                                <button type="submit" class="btn btn--primary" data-submit-btn><?php echo esc_html($isEn ? 'Submit contribution' : 'Enviar contribuição'); ?></button>
                                <span class="contribuir-form-footer__note"><?php echo esc_html($isEn ? 'Reviewed by team before publishing' : 'Revisado pela equipe antes de publicar'); ?></span>
                            </div>
                            <div class="contribuir-feedback" role="alert" aria-live="polite" hidden data-form-feedback></div>
                        </form>
                    </div><!-- /new-artist -->

                    <!-- TAB: DIRETOR -->
                    <div class="contribuir-tab-panel" data-tab-panel="new-director" role="tabpanel">
                        <form data-contribuir-form data-object-type="director" data-contribution-mode="new" novalidate>
                            <?php wp_nonce_field('wp_rest'); ?>
                            <input type="hidden" name="object_type" value="director">
                            <input type="hidden" name="contribution_mode" value="new">
                            <div class="contribuir-grid">
                                <div class="form-field form-field--full">
                                    <label for="new-director-name">Nome do diretor <span class="form-field__required">*</span></label>
                                    <input type="text" id="new-director-name" name="name" required data-field="name" placeholder="Nome completo" autocomplete="off">
                                </div>
                                <div class="form-field">
                                    <label for="new-director-country">País</label>
                                    <select id="new-director-country" name="country_code">
                                        <option value="">Selecionar país…</option>
                                        <?php foreach ($countries as $country) : ?>
                                        <option value="<?php echo esc_attr((string)$country->code); ?>"><?php echo esc_html((string)$country->name_pt_br); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="new-director-site">Site / Portfolio</label>
                                    <input type="url" id="new-director-site" name="website_url" placeholder="https://…" autocomplete="off">
                                </div>
                                <div class="form-field form-field--full">
                                    <label for="new-director-bio">Biografia</label>
                                    <textarea id="new-director-bio" name="bio" rows="4" placeholder="Trajetória, estilo visual, videoclipes notáveis…"></textarea>
                                </div>
                            </div>
                            <div class="contribuir-form-footer">
                                <button type="submit" class="btn btn--primary" data-submit-btn><?php echo esc_html($isEn ? 'Submit contribution' : 'Enviar contribuição'); ?></button>
                                <span class="contribuir-form-footer__note"><?php echo esc_html($isEn ? 'Reviewed by team before publishing' : 'Revisado pela equipe antes de publicar'); ?></span>
                            </div>
                            <div class="contribuir-feedback" role="alert" aria-live="polite" hidden data-form-feedback></div>
                        </form>
                    </div><!-- /new-director -->

                    <!-- TAB: PRODUTORA -->
                    <div class="contribuir-tab-panel" data-tab-panel="new-company" role="tabpanel">
                        <form data-contribuir-form data-object-type="company" data-contribution-mode="new" novalidate>
                            <?php wp_nonce_field('wp_rest'); ?>
                            <input type="hidden" name="object_type" value="company">
                            <input type="hidden" name="contribution_mode" value="new">
                            <div class="contribuir-grid">
                                <div class="form-field form-field--full">
                                    <label for="new-company-name">Nome da produtora <span class="form-field__required">*</span></label>
                                    <input type="text" id="new-company-name" name="name" required data-field="name" placeholder="Razão social ou nome de fantasia" autocomplete="off">
                                </div>
                                <div class="form-field">
                                    <label for="new-company-country">País</label>
                                    <select id="new-company-country" name="country_code">
                                        <option value="">Selecionar país…</option>
                                        <?php foreach ($countries as $country) : ?>
                                        <option value="<?php echo esc_attr((string)$country->code); ?>"><?php echo esc_html((string)$country->name_pt_br); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="new-company-site">Site</label>
                                    <input type="url" id="new-company-site" name="website_url" placeholder="https://…" autocomplete="off">
                                </div>
                                <div class="form-field form-field--full">
                                    <label for="new-company-desc">Descrição</label>
                                    <textarea id="new-company-desc" name="description_pt_br" rows="4" placeholder="Histórico, especialidade, clipes notáveis…"></textarea>
                                </div>
                            </div>
                            <div class="contribuir-form-footer">
                                <button type="submit" class="btn btn--primary" data-submit-btn><?php echo esc_html($isEn ? 'Submit contribution' : 'Enviar contribuição'); ?></button>
                                <span class="contribuir-form-footer__note"><?php echo esc_html($isEn ? 'Reviewed by team before publishing' : 'Revisado pela equipe antes de publicar'); ?></span>
                            </div>
                            <div class="contribuir-feedback" role="alert" aria-live="polite" hidden data-form-feedback></div>
                        </form>
                    </div><!-- /new-company -->

                </div><!-- /mode-panel new -->

                <!-- ═══ MODE PANEL: FIX ═══ -->
                <div class="contribuir-mode-panel contribuir-form-card" data-mode-panel="fix">
                    <div class="contribuir-fix-header">
                        <h3>Corrigir um item existente</h3>
                        <p>Selecione o tipo e o item que deseja corrigir, depois descreva o que precisa ser alterado.</p>
                    </div>
                    <form data-contribuir-form data-contribution-mode="fix" novalidate>
                        <?php wp_nonce_field('wp_rest'); ?>
                        <input type="hidden" name="contribution_mode" value="fix">
                        <div class="contribuir-tab-panel is-active">
                            <div class="contribuir-grid">
                                <div class="form-field form-field--full">
                                    <label for="fix-entity-type">Tipo de entidade</label>
                                    <select id="fix-entity-type" name="object_type" data-fix-type>
                                        <option value="music_video">Videoclipe</option>
                                        <option value="artist">Artista</option>
                                        <option value="director">Diretor</option>
                                    </select>
                                </div>

                                <div class="form-field form-field--full" data-fix-search="music_video">
                                    <label for="fix-mv-sel">Videoclipe a corrigir</label>
                                    <select id="fix-mv-sel" name="object_id">
                                        <option value="">Selecionar videoclipe…</option>
                                        <?php foreach ($existingMvs as $mv) : ?>
                                        <option value="<?php echo esc_attr((string)$mv->id); ?>"><?php echo esc_html((string)$mv->title); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-field form-field--full" data-fix-search="artist" hidden>
                                    <label for="fix-artist-sel">Artista a corrigir</label>
                                    <select id="fix-artist-sel" name="object_id">
                                        <option value="">Selecionar artista…</option>
                                        <?php foreach ($existingArtists as $artist) : ?>
                                        <option value="<?php echo esc_attr((string)$artist->ID); ?>"><?php echo esc_html((string)$artist->name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-field form-field--full" data-fix-search="director" hidden>
                                    <label for="fix-director-sel">Diretor a corrigir</label>
                                    <select id="fix-director-sel" name="object_id">
                                        <option value="">Selecionar diretor…</option>
                                        <?php foreach ($existingDirectors as $director) : ?>
                                        <option value="<?php echo esc_attr((string)$director->ID); ?>"><?php echo esc_html((string)$director->name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-field form-field--full">
                                    <label for="fix-notes">O que precisa ser corrigido <span class="form-field__required">*</span></label>
                                    <textarea id="fix-notes" name="fix_notes" rows="5" required data-field="fix_notes" placeholder="Descreva a correção: campo, valor atual e valor correto. Ex: Ano de lançamento está como 2019, o correto é 2018."></textarea>
                                </div>
                            </div>
                            <div class="contribuir-form-footer">
                                <button type="submit" class="btn btn--primary" data-submit-btn><?php echo esc_html($isEn ? 'Submit correction' : 'Enviar correção'); ?></button>
                                <span class="contribuir-form-footer__note"><?php echo esc_html($isEn ? 'Reviewed before applying' : 'Revisado antes de aplicar'); ?></span>
                            </div>
                            <div class="contribuir-feedback" role="alert" aria-live="polite" hidden data-form-feedback></div>
                        </div>
                    </form>
                </div><!-- /mode-panel fix -->

                <!-- History -->
                <?php if (!empty($myContributions)) : ?>
                <div>
                    <div class="contribuir-section-header">
                        <h2><?php echo esc_html($isEn ? 'My contributions' : 'Minhas contribuições'); ?></h2>
                        <span class="contribuir-section-header__count"><?php echo count($myContributions); ?></span>
                    </div>
                    <div class="contribuir-form-card" style="padding: var(--space-5);">
                        <ul class="contribuir-history">
                            <?php foreach ($myContributions as $c) :
                                $statusLabel = $isEn
                                    ? ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'][$c->status] ?? $c->status
                                    : ['pending' => 'Pendente', 'approved' => 'Aprovada', 'rejected' => 'Rejeitada'][$c->status] ?? $c->status;
                                $typeLabel = $isEn
                                    ? ['music_video' => 'Music Video', 'artist' => 'Artist', 'director' => 'Director', 'company' => 'Studio'][$c->object_type] ?? $c->object_type
                                    : ['music_video' => 'Videoclipe', 'artist' => 'Artista', 'director' => 'Diretor', 'company' => 'Produtora'][$c->object_type] ?? $c->object_type;
                                $dateStr     = date('d/m/Y', strtotime($c->created_at));
                            ?>
                            <li class="contribuir-history__item contribuir-history__item--<?php echo esc_attr($c->status); ?>">
                                <span class="contribuir-history__type"><?php echo esc_html($typeLabel); ?></span>
                                <span class="contribuir-history__status"><?php echo esc_html($statusLabel); ?></span>
                                <span class="contribuir-history__date"><?php echo esc_html($dateStr); ?></span>
                                <?php if ($c->status === 'rejected' && !empty($c->rejection_reason)) : ?>
                <button type="button" class="contribuir-history__rejection-toggle" aria-expanded="false" data-rejection-toggle><?php echo esc_html($isEn ? 'See reason' : 'Ver motivo'); ?></button>
                                <p class="contribuir-history__reason" hidden><?php echo esc_html($c->rejection_reason); ?></p>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endif; ?>

            </div><!-- /.contribuir-form-col -->

            <!-- ── SIDEBAR ── -->
                <aside class="contribuir-sidebar" aria-label="<?php echo esc_attr($isEn ? 'Contribution information' : 'Informações sobre contribuições'); ?>">

                <div class="contribuir-card">
                    <h3 class="contribuir-card__title"><?php echo esc_html($isEn ? 'How it works' : 'Como funciona'); ?></h3>
                    <ul class="contribuir-card__list">
                        <?php if ($isEn) : ?>
                        <li>Add music videos not yet in the catalog</li>
                        <li>Fix incorrect or incomplete information</li>
                        <li>Our team reviews each contribution within 48h</li>
                        <li>Approvals add points to your reputation</li>
                        <li>High-level users gain direct moderation</li>
                        <?php else : ?>
                        <li>Adicione videoclipes que ainda não estão no catálogo</li>
                        <li>Corrija informações incorretas ou incompletas</li>
                        <li>Nossa equipe revisa cada contribuição em até 48h</li>
                        <li>Aprovações somam pontos à sua reputação</li>
                        <li>Usuários de alto nível ganham moderação direta</li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="contribuir-card">
                    <h3 class="contribuir-card__title"><?php echo esc_html($isEn ? 'Reputation levels' : 'Níveis de reputação'); ?></h3>
                    <ul class="contribuir-tiers">
                        <?php
                        $tiers = $isEn ? [
                            'Novice'       => '0–49 pts',
                            'Contributor'  => '50–199 pts',
                            'Collaborator' => '200–499 pts',
                            'Expert'       => '500+ pts',
                        ] : [
                            'Novato'       => '0–49 pts',
                            'Contribuidor' => '50–199 pts',
                            'Colaborador'  => '200–499 pts',
                            'Especialista' => '500+ pts',
                        ];
                        foreach ($tiers as $tname => $trange) :
                            $isCurrent = ($tname === $tierLabel);
                        ?>
                        <li class="contribuir-tier <?php echo $isCurrent ? 'is-current' : ''; ?>">
                            <span><?php echo esc_html($tname); ?><?php if ($isCurrent) echo ' ◀'; ?></span>
                            <span class="contribuir-tier__range"><?php echo esc_html($trange); ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="contribuir-card">
                    <h3 class="contribuir-card__title">Dicas de qualidade</h3>
                    <ul class="contribuir-card__list">
                        <li>Use o ID do YouTube do videoclipe oficial (11 chars após v=)</li>
                        <li>Verifique o ano no próprio vídeo ou em fontes confiáveis</li>
                        <li>Para artista, use o nome artístico mais conhecido</li>
                        <li>Evite duplicatas — verifique se o item já existe</li>
                        <li>Quanto mais completo, maior a chance de aprovação</li>
                    </ul>
                </div>

            </aside><!-- /.contribuir-sidebar -->

        </div><!-- /.contribuir-layout -->
    </div><!-- /.contribuir-body -->

    <?php else : ?>

    <!-- Guest CTA -->
    <div class="contribuir-guest">
        <div class="container contribuir-guest__inner">
            <span class="contribuir-guest__icon" aria-hidden="true">
                <svg width="48" height="48" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <!-- Film clapperboard — estilizado -->
                    <rect x="6" y="16" width="36" height="26" rx="3" fill="rgba(188,31,46,0.15)" stroke="rgba(188,31,46,0.5)" stroke-width="1.5"/>
                    <!-- Topo do claquete -->
                    <rect x="6" y="10" width="36" height="9" rx="2.5" fill="rgba(188,31,46,0.25)" stroke="rgba(188,31,46,0.6)" stroke-width="1.5"/>
                    <!-- Listras diagonais do claquete -->
                    <line x1="14" y1="10" x2="11" y2="19" stroke="rgba(255,97,112,0.7)" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="21" y1="10" x2="18" y2="19" stroke="rgba(255,97,112,0.7)" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="28" y1="10" x2="25" y2="19" stroke="rgba(255,97,112,0.7)" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="35" y1="10" x2="32" y2="19" stroke="rgba(255,97,112,0.7)" stroke-width="2.5" stroke-linecap="round"/>
                    <!-- Botão play no centro -->
                    <circle cx="24" cy="30" r="7" fill="rgba(188,31,46,0.2)" stroke="rgba(188,31,46,0.5)" stroke-width="1.5"/>
                    <path d="M22 27.5L28 30L22 32.5V27.5Z" fill="#ff6170"/>
                    <!-- Glow sutil -->
                    <circle cx="24" cy="30" r="11" fill="url(#glow)" opacity="0.3"/>
                    <defs>
                        <radialGradient id="glow" cx="50%" cy="50%" r="50%">
                            <stop offset="0%" stop-color="#bc1f2e" stop-opacity="0.6"/>
                            <stop offset="100%" stop-color="#bc1f2e" stop-opacity="0"/>
                        </radialGradient>
                    </defs>
                </svg>
            </span>
            <h2 class="contribuir-guest__title">Contribua com o catálogo</h2>
            <p class="contribuir-guest__text">
                Crie uma conta ou faça login para adicionar videoclipes, artistas, diretores
                e produtoras ao maior banco de dados de clipes em português.
            </p>
            <div class="contribuir-guest__actions">
                <a href="<?php echo esc_url(wp_registration_url()); ?>" class="btn btn--primary">Criar conta grátis</a>
                <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>" class="btn btn--outline">Entrar</a>
            </div>
        </div>
    </div>

    <?php endif; ?>

</main>

<script>window._contribuirData = <?php echo $jsData; ?>;</script>
<?php get_footer(); ?>
