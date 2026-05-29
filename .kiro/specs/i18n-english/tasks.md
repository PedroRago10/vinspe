# Tasks — Internacionalização EN/PT-BR

## Status legend
- [ ] Pendente
- [x] Concluído

---

## FASE 1 — Sistema Base ✅
- [x] `lang/en.php` — 200+ strings EN com chaves semânticas
- [x] `lang/helpers.php` — `vinspe_lang()`, `vt()`, `vto()`, `vtop()`, `vinspe_url()`, `vinspe_alternate_url()`
- [x] 20 rewrites EN em `functions.php` + query var + template_include
- [x] `window.vinspeLang` + `window.vinspei18n` bilíngue

## FASE 2 — Header e Footer ✅
- [x] `header.php` — `<html lang>`, `<link hreflang>`, título bilíngue
- [x] `templates/partials/header.php` — nav bilíngue + botão EN/PT + search placeholder
- [x] `templates/partials/footer.php` — links e textos traduzidos

## FASE 3 — Páginas principais ✅
- [x] Home — hero, seções, contribute
- [x] Feed — hero, stats, tabs, empty states, sidebar
- [x] Rankings — hero, filtros, pódio, top críticos
- [x] Videoclipes/Listings — tabs, chips, empty states, load more
- [x] Listas — hero, modal, seções, order pills
- [x] Pessoas — hero, tabs, grid, sidebar
- [x] Entity List — nav tipos, top, busca, paginação
- [x] Entity Detail — sidebar (ficha técnica, listas), stats bar

## FASE 4 — Single MV e Perfil ✅
- [x] `music-video-detail.php` — hero, stats, reviews, sidebar, reply forms
- [ ] `page-perfil.php` template (PHP) — tabs e labels do perfil PHP (JS traduzido)

## FASE 5 — Auth ✅
- [x] `templates/pages/auth.php` — login, register, recover, reset

## FASE 6 — Partials ✅
- [x] `video-card.php`
- [x] `list-card.php`
- [x] `feed-activity-card.php`
- [x] `review-composer.php`
- [x] `favorite-button.php`
- [x] `add-to-list-button.php`
- [x] `follow-button.php`
- [ ] `modal.php` (genérico — strings já cobertas via JS)
- [ ] `empty-state.php` (genérico — baixo impacto)

## FASE 7 — JavaScript ✅
- [x] `listings.js` — chips, empty states, card actions
- [x] `lists.js` — modal labels, private/public
- [x] `reviews.js` — confirm dialog, reply button
- [x] `feed.js` — timeAgo, action labels, follow buttons
- [x] `notifications.js` — TYPE_LABELS, timeAgo, loading/empty/error
- [x] `social.js` — follow/favorite toasts
- [x] `perfil.js` — timeAgo, follow, settings, password, uploads, recados
- [x] `search.js` — TYPE_META labels, empty states, keyboard hints
- [x] `player.js` — usa `window.vinspei18n.videoPlaying` (já bilíngue)
- [x] `functions.php` — `window.vinspei18n` bilíngue expandido

## FASE 8 — SEO ✅
- [x] `header.php` — `<html lang>`, `<link rel="alternate" hreflang="pt-BR">`, `<link rel="alternate" hreflang="en">`, `<link rel="alternate" hreflang="x-default">`

## FASE 9 — Controllers ✅
- [x] `page-pessoas.php` — `$tabConfig` e `$currentUrl` bilíngues
- [x] Controllers demais — tabs/labels traduzidos via `vto()` nos templates

## FASE 10 — QA e Deploy ✅
- [x] Flush rewrites (feito após Fase 1)
- [x] Build final compilado e deployado
- [ ] Teste manual das rotas EN — verificar no navegador
- [ ] Verificar strings faltantes residuais
