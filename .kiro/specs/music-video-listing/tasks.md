# Plano de Implementação: Music Video Listing

## Visão Geral

Conectar a URL `/videoclipes` à infraestrutura existente da plataforma em três camadas:
1. **PHP** — roteamento WordPress + `ListingsPageController` com SSR
2. **JavaScript** — módulo `filters.js` com filtragem AJAX, chips, drawer mobile e skeleton
3. **CSS** — seção `/* LISTINGS */` em `pages.css` com todos os estilos novos

---

## Tasks

- [ ] 1. Roteamento WordPress para `/videoclipes`
  - [ ] 1.1 Adicionar rewrite rule, query var e filtro `template_include` em `functions.php`
    - Registrar `add_rewrite_rule('^videoclipes/?$', 'index.php?vinspe_listings=1', 'top')` no hook `init`
    - Registrar a query var `vinspe_listings` via filtro `query_vars`
    - Adicionar bloco ao filtro `template_include` existente: quando `get_query_var('vinspe_listings')` retornar truthy, servir `page-videoclipes.php`
    - _Requirements: 1.1, 1.6_

  - [ ]* 1.2 Escrever teste unitário para o roteamento
    - Mockar `get_query_var` e `get_template_directory` com WP_Mock
    - Verificar que o filtro retorna o caminho correto de `page-videoclipes.php`
    - _Requirements: 1.1_

- [ ] 2. `ListingsPageController` — sanitização e dados SSR
  - [ ] 2.1 Criar `src/Modules/Content/Controllers/ListingsPageController.php`
    - Implementar `handle()`: sanitizar os cinco parâmetros de `$_GET` (`genre`, `country`, `year`, `min_rating`, `orderby`)
    - Validar e aplicar defaults: `year` (1960–ano atual ou `null`), `min_rating` (0.0–10.0 ou `null`), `country` (regex `/^[A-Z]{2}$/` ou `null`), `orderby` (whitelist ou `'date'`)
    - Resolver `genre` slug → ID via `get_term_by()` (retornar `null` se inválido)
    - Construir `ListingCriteria` com `ORDERBY_MAP` e chamar `MusicVideoService::getListings()`
    - Buscar `$genres` via `get_terms()` e `$countries` via `CountryRepository::findAll()` (resolução pelo container `$GLOBALS['vinspe_container']`)
    - Popular `$this->musicVideos`, `$this->pagination`, `$this->filters`, `$this->genres`, `$this->countries`
    - _Requirements: 1.2, 1.3, 1.4, 1.5_

  - [ ]* 2.2 Escrever teste de propriedade para sanitização de parâmetros (Property 1)
    - **Property 1: Parâmetros válidos mapeiam para critérios equivalentes**
    - **Validates: Requirements 1.2, 1.4**
    - Usar Eris `forAll` com geradores para `genre` slug (string), `country` (ISO 2-letras), `year` (1960–ano atual), `min_rating` (0.0–10.0), `orderby` (valores da whitelist)
    - Verificar que o `ListingCriteria` produzido tem campos semanticamente equivalentes aos inputs
    - _Arquivo: `tests/Property/ListingsPageControllerPropertyTest.php`_

  - [ ]* 2.3 Escrever teste de propriedade para valores inválidos (Property 2)
    - **Property 2: Parâmetros inválidos resultam em valores padrão**
    - **Validates: Requirements 1.5**
    - Usar Eris `forAll` com geradores para valores fora dos ranges válidos (year < 1960 ou > ano atual, min_rating < 0 ou > 10, country com formato inválido, orderby desconhecido)
    - Verificar que o campo correspondente no `ListingCriteria` é `null` (filtros opcionais) ou `'created_at'`/`'DESC'` (ordenação)
    - _Arquivo: `tests/Property/ListingsPageControllerPropertyTest.php`_

  - [ ]* 2.4 Escrever testes unitários para `ListingsPageController`
    - Mockar `MusicVideoService` e `CountryRepository` com WP_Mock/PHPUnit mocks
    - Testar que as variáveis `$musicVideos`, `$pagination`, `$filters`, `$genres`, `$countries` são populadas
    - Testar HTTP 200 com `<title>` contendo "Videoclipes"
    - _Requirements: 1.3, 1.6_

- [ ] 3. Template de entrada `page-videoclipes.php`
  - [ ] 3.1 Criar `page-videoclipes.php` na raiz do tema
    - Instanciar `ListingsPageController` com o container global
    - Chamar `handle()` e usar `extract()` para expor as variáveis ao escopo
    - Incluir `templates/pages/listings.php` via `get_template_directory()`
    - _Requirements: 1.1, 1.2, 1.3_

- [ ] 4. Checkpoint — SSR funcional
  - Garantir que `/videoclipes` retorna HTTP 200 com a grade renderizada e filtros pré-populados a partir da query string. Executar `composer test:unit`. Perguntar ao usuário se tiver dúvidas.

- [ ] 5. CSS — seção `/* LISTINGS */` em `pages.css`
  - [ ] 5.1 Adicionar estilos do Filter Form e Filter Sidebar (desktop) em `pages.css`
    - Estilizar `.filter-form`, `.filter-form__title`, `.filter-form__group`, `.filter-form__legend`, `.filter-form__select`, `.filter-form__input`, `.filter-form__range`, `.filter-form__range-output`, `.filter-form__submit`, `.filter-form__reset`
    - Estilizar `.listings-filters` com `position: sticky` e `top: calc(var(--header-height) + var(--space-4))`
    - Usar exclusivamente variáveis CSS de `tokens.css` (`--color-*`, `--space-*`, `--radius-*`)
    - _Requirements: 7.1, 7.5_

  - [ ] 5.2 Adicionar estilos do Drawer mobile, botão toggle e Chip Bar em `pages.css`
    - Estilizar `.filter-toggle`, `.filter-toggle__count` (oculto por padrão, visível com `N > 0`)
    - Estilizar `.chip-bar`, `.chip`, `.chip__label`, `.chip__remove`
    - Estilizar `.filter-drawer` (posição fixed, `hidden` por padrão), `.filter-drawer__backdrop`, `.filter-drawer__panel`, `.filter-drawer__close`
    - Adicionar estado `.filter-drawer.is-open` com transição de slide
    - Adicionar `.listings-error` para mensagens de erro inline
    - _Requirements: 7.2, 7.3_

  - [ ] 5.3 Adicionar media queries e dark mode em `pages.css`
    - `@media (min-width: 768px)`: `.filter-toggle { display: none }`, `.filter-drawer { display: none }`, sidebar sticky visível
    - `@media (max-width: 767px)`: `.listings-filters { display: none }` (sidebar oculta)
    - Dark mode: todos os componentes de filtro com contraste adequado usando variáveis de tema, sem hardcode de cores
    - _Requirements: 7.4, 7.5_

- [ ] 6. Modificações mínimas no `listings.php`
  - [ ] 6.1 Inserir botão `.filter-toggle` e container `.chip-bar` em `listings.php`
    - Adicionar o botão "Filtrar" com ícone de funil, `aria-expanded="false"`, `aria-controls="filter-drawer"` entre `.listings-results__title` e `.listings-results__count`
    - Adicionar `<div class="chip-bar" id="chip-bar" hidden aria-label="Filtros ativos">` após o botão
    - Adicionar o drawer `<div class="filter-drawer" id="filter-drawer" role="dialog" aria-modal="true" aria-label="Filtros" hidden>` ao final do `<main>`
    - _Requirements: 4.2, 4.6, 5.1_

- [ ] 7. Módulo JavaScript `filters.js` — estrutura base e FilterFormManager
  - [ ] 7.1 Criar `assets/src/js/modules/filters.js` com estado e FilterFormManager
    - Criar o objeto `state` global do módulo (`abortController`, `activeFilters`, `debounceTimer`)
    - Implementar `FilterFormManager`: `readParams(form)` → `Record<string, string>` lendo todos os campos não-vazios; `syncToForm(params, form)` → escreve valores de volta no formulário
    - Implementar `buildParams(form)`: ler `data-term-id` do `<option>` selecionado de genre para mapear slug→genre_id; mapear `orderby` → `order_by` + `order_dir`
    - Exportar função `init()` (sem implementação completa ainda)
    - _Requirements: 2.1_

  - [ ] 7.2 Implementar `SkeletonManager` dentro de `filters.js`
    - `show(count)`: substituir conteúdo de `#listings-grid` por `count` elementos `.skeleton-card` com dimensões 16:9 + corpo, definir `aria-busy="true"` no grid
    - `hide()`: remover skeletons (substituídos pelos cards reais), definir `aria-busy="false"` imediatamente após a substituição
    - _Requirements: 6.1, 6.2, 6.3, 6.4_

  - [ ] 7.3 Implementar `ChipBarManager` dentro de `filters.js`
    - `render(activeFilters, genreMap, countryMap)`: gerar chip por filtro ativo usando `CHIP_LABELS`; cada chip com `aria-label="Remover filtro: <Tipo> <Valor>"` no botão `.chip__remove`; botão "Limpar tudo" visível apenas quando N ≥ 2; mostrar/ocultar `#chip-bar` conforme N
    - Evento de clique no `.chip__remove`: remover o filtro de `state.activeFilters`, sincronizar com formulário, disparar nova requisição
    - Evento de clique em "Limpar tudo": zerar `state.activeFilters`, sincronizar formulário, disparar nova requisição
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5_

  - [ ]* 7.4 Escrever teste de propriedade para ChipBarManager (Property 5)
    - **Property 5: Chips representam exatamente os filtros ativos**
    - **Validates: Requirements 5.1, 5.2**
    - Usar Vitest + jsdom; gerar N filtros ativos distintos (N ≥ 1) e verificar que `#chip-bar` contém exatamente N chips sem duplicatas
    - _Arquivo: `tests/js/filters.test.js` (a criar)_

  - [ ]* 7.5 Escrever teste de propriedade para remoção de chip (Property 6)
    - **Property 6: Remoção de chip remove exatamente aquele filtro**
    - **Validates: Requirements 5.3**
    - Dado estado S com N filtros, simular clique em chip F; verificar novo estado = `S \ {F}` e que nova requisição é disparada com `S \ {F}`
    - _Arquivo: `tests/js/filters.test.js`_

  - [ ]* 7.6 Escrever teste de propriedade para "Limpar tudo" (Property 7)
    - **Property 7: "Limpar tudo" visível iff ≥ 2 filtros ativos**
    - **Validates: Requirements 5.4**
    - Para qualquer N, verificar visibilidade do botão: visível se N ≥ 2, oculto se N < 2
    - _Arquivo: `tests/js/filters.test.js`_

- [ ] 8. Módulo JavaScript `filters.js` — FilterApiClient e debounce
  - [ ] 8.1 Implementar `FilterApiClient` dentro de `filters.js`
    - `dispatch(params)`: abortar controller anterior, criar novo `AbortController`, chamar `SkeletonManager.show(12)`, chamar `apiGet('/music-videos', params, signal)`
    - Em sucesso: substituir conteúdo de `#listings-grid` com `renderCards(data.items)`, atualizar `.listings-results__count` com `data.meta.total`, chamar `ChipBarManager.render()`, chamar `history.pushState()` com URL atualizada
    - Em erro HTTP: exibir `<p class="listings-error">` dentro de `#listings-grid`, definir `aria-busy="false"` no grid
    - Em abort: silencioso
    - _Requirements: 2.1, 2.2, 2.3, 2.4, 2.5, 2.6_

  - [ ]* 8.2 Escrever teste de propriedade para atualização da grade (Property 4)
    - **Property 4: Grade atualizada reflete resposta da API**
    - **Validates: Requirements 2.3, 8.2**
    - Dado resposta com N itens, verificar que `#listings-grid` contém exatamente N `.video-card` e `.listings-results__count` exibe `data.meta.total`
    - _Arquivo: `tests/js/filters.test.js`_

  - [ ] 8.3 Conectar eventos de formulário com debounce em `init()`
    - Selects e botões: event listener `change`/`click` sem debounce → chama `FilterApiClient.dispatch()` imediatamente
    - Input `[type=number]` e range: debounce de 300ms via `setTimeout`/`clearTimeout`
    - Botão "Aplicar filtros" (`type=submit`) e botão "Limpar" (`data-spa-link`): sem debounce, filtragem imediata, `preventDefault()`
    - Atualizar `.filter-toggle__count` após cada mudança de filtros
    - _Requirements: 2.1, 2.7, 4.2_

  - [ ]* 8.4 Escrever teste de propriedade para sincronização da URL (Property 3)
    - **Property 3: Filtros ativos são refletidos na URL**
    - **Validates: Requirements 2.4**
    - Após conclusão de requisição AJAX, verificar que `window.location.search` contém exatamente os parâmetros dos filtros ativos e nenhum parâmetro extra
    - _Arquivo: `tests/js/filters.test.js`_

  - [ ]* 8.5 Escrever teste de propriedade para contagem no botão mobile (Property 10)
    - **Property 10: Contagem de filtros no botão mobile é precisa**
    - **Validates: Requirements 4.2**
    - Para qualquer N ≥ 0: `.filter-toggle__count` exibe N quando N > 0 e está `hidden` quando N = 0
    - _Arquivo: `tests/js/filters.test.js`_

- [ ] 9. Módulo JavaScript `filters.js` — DrawerManager e popstate
  - [ ] 9.1 Implementar `DrawerManager` dentro de `filters.js`
    - `open()`: remover `hidden`, adicionar `is-open`, `aria-expanded="true"` no toggle, `document.body.style.overflow = 'hidden'`, mover o `<form id="filter-form">` para dentro de `.filter-drawer__panel` em mobile (se viewport < 768px), focar primeiro elemento focável
    - `close()`: devolver `hidden`, remover `is-open`, `aria-expanded="false"`, restaurar `overflow`, retornar foco ao `.filter-toggle`
    - Fechar em: clique no `.filter-drawer__close`, tecla Escape, aplicação de filtros
    - Implementar `initFocusTrap(drawer)`: ciclo Tab / Shift+Tab dentro dos elementos focáveis do drawer
    - _Requirements: 4.3, 4.4, 4.5, 4.6, 4.7_

  - [ ]* 9.2 Escrever teste de propriedade para focus trap (Property 8)
    - **Property 8: Focus trap mantém foco dentro do drawer**
    - **Validates: Requirements 4.5, 8.3**
    - Para qualquer sequência de Tab/Shift+Tab com drawer aberto, verificar que o elemento com foco está sempre dentro de `#filter-drawer`
    - _Arquivo: `tests/js/filters.test.js`_

  - [ ] 9.3 Implementar handler de `popstate` em `init()`
    - Ouvir evento `popstate`; ler `URLSearchParams` do `location.search`; reconstruir `state.activeFilters` a partir dos parâmetros; sincronizar formulário via `FilterFormManager.syncToForm()`; re-renderizar chips via `ChipBarManager.render()`; disparar requisição AJAX com os parâmetros restaurados
    - _Requirements: 5.6_

  - [ ]* 9.4 Escrever teste de propriedade para restauração de estado via popstate (Property 9)
    - **Property 9: Popstate restaura estado de filtros e chips**
    - **Validates: Requirements 5.6**
    - Para qualquer conjunto F de filtros previamente salvo via `pushState`, após `popstate`, verificar que `state.activeFilters` e chips renderizados são iguais a F
    - _Arquivo: `tests/js/filters.test.js`_

- [ ] 10. Wiring: importar `filters.js` em `main.js`
  - [ ] 10.1 Adicionar import e chamada de `init` em `main.js`
    - Adicionar `import { init as initFilters } from './modules/filters.js';`
    - Chamar `initFilters()` dentro de `bootstrap()`
    - _Requirements: 2.1_

- [ ] 11. Acessibilidade ARIA — verificação final
  - [ ]* 11.1 Escrever teste de propriedade para `aria-label` dos chips (Property 11)
    - **Property 11: aria-label dos chips contém tipo e valor do filtro**
    - **Validates: Requirements 8.5**
    - Para qualquer chip renderizado para filtro tipo T com valor V, verificar que `aria-label` do `.chip__remove` contém tanto o nome legível de T quanto V, sem truncamento
    - _Arquivo: `tests/js/filters.test.js`_

- [ ] 12. Checkpoint final — todos os testes passando
  - Executar `composer test:unit` e `composer test:property` para testes PHP
  - Garantir que todos os testes existentes continuam passando
  - Verificar visualmente que `/videoclipes` renderiza a grade, os filtros sidebar (desktop), o botão Filtrar (mobile), chips e skeletons
  - Perguntar ao usuário se tiver dúvidas antes de encerrar

---

## Notas

- Tasks marcadas com `*` são opcionais e podem ser puladas para MVP mais rápido
- O `listings.php` existente é preservado intacto — apenas adições mínimas documentadas na task 6.1
- Para testes JS (tasks `7.*`, `8.*`, `9.*`, `11.1`): o projeto não tem Vitest configurado; ao executar essas tasks, instalar `vitest` e `jsdom` como devDependencies e criar `vitest.config.js`
- O container de DI global é `$GLOBALS['vinspe_container']` (inferido de `functions.php` e `Content\Bootstrap`)
- Cada tarefa referencia os critérios específicos do requisito para rastreabilidade completa

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1", "5.1"] },
    { "id": 1, "tasks": ["1.2", "2.1", "5.2"] },
    { "id": 2, "tasks": ["2.2", "2.3", "2.4", "3.1", "5.3"] },
    { "id": 3, "tasks": ["6.1", "7.1"] },
    { "id": 4, "tasks": ["7.2", "7.3"] },
    { "id": 5, "tasks": ["7.4", "7.5", "7.6", "8.1"] },
    { "id": 6, "tasks": ["8.2", "8.3", "8.4", "8.5"] },
    { "id": 7, "tasks": ["9.1"] },
    { "id": 8, "tasks": ["9.2", "9.3", "9.4"] },
    { "id": 9, "tasks": ["10.1"] },
    { "id": 10, "tasks": ["11.1"] }
  ]
}
```
