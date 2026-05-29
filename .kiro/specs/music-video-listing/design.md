# Design — Music Video Listing

## Visão Geral

A feature conecta a URL `/videoclipes` à infraestrutura já existente da plataforma. O trabalho é dividido em três camadas bem delimitadas:

1. **Roteamento/Controller PHP** — novo arquivo `page-videoclipes.php` na raiz do tema, roteado via `template_include`, que delega a busca de dados a `ListingsPageController`.
2. **Módulo JavaScript** — `assets/src/js/modules/filters.js`, importado em `main.js`, que gerencia filtragem AJAX, URL sync, chips, skeleton e drawer mobile.
3. **CSS** — nova seção `/* LISTINGS */` em `pages.css` com todos os estilos de filtro, drawer, chips e skeletons.

O template `listings.php` existente é preservado intacto como camada de view.

---

## Arquitetura de Componentes

```
WordPress → template_include filter
                 ↓
        page-videoclipes.php      (novo — raiz do tema)
                 ↓
     ListingsPageController       (novo — src/Modules/Content/Controllers/)
        ├── MusicVideoService::getListings()
        ├── CountryRepository::findAll()
        ├── get_terms('mv_genre')
        └── sanitize & default query params
                 ↓
       templates/pages/listings.php   (existente — NÃO modificado)
                 ↑
       templates/partials/music-video-card.php  (existente)

Browser:
  main.js
    └── import filters.js (novo)
           ├── FilterFormManager    — lê/escreve o formulário
           ├── ChipBarManager       — renderiza/remove chips
           ├── DrawerManager        — abre/fecha drawer mobile
           ├── SkeletonManager      — exibe/remove skeletons
           └── FilterApiClient      — AJAX via apiGet + AbortController
```

---

## Módulos e Interfaces

### 1. `page-videoclipes.php` (PHP — raiz do tema)

Arquivo de template WordPress. Instancia `ListingsPageController`, chama `handle()` e inclui `listings.php` com as variáveis preenchidas.

```php
<?php
declare(strict_types=1);

use Vinspe\Modules\Content\Controllers\ListingsPageController;

$controller = new ListingsPageController($wpdb);
$controller->handle();
// variáveis $musicVideos, $pagination, $filters, $genres, $countries
// são extraídas para o escopo com extract()
include get_template_directory() . '/templates/pages/listings.php';
```

### 2. `ListingsPageController` (PHP)

**Namespace:** `Vinspe\Modules\Content\Controllers`  
**Arquivo:** `src/Modules/Content/Controllers/ListingsPageController.php`

Responsabilidades:
- Lê `$_GET` e sanitiza os cinco parâmetros de filtro.
- Constrói um `ListingCriteria` e chama `MusicVideoService::getListings()`.
- Busca gêneros via `get_terms()` e países via `CountryRepository::findAll()`.
- Expõe as variáveis esperadas pelo template.

```php
final class ListingsPageController
{
    private const VALID_ORDERBYS = ['date', 'rating', 'reviews', 'title'];
    private const ORDERBY_MAP = [
        'date'    => 'created_at',
        'rating'  => 'avg_rating',
        'reviews' => 'rating_count',
        'title'   => 'title_pt_br',
    ];

    public function __construct(private readonly \wpdb $wpdb) {}

    public function handle(): void
    {
        // 1. Sanitize query params
        $genre     = sanitize_text_field((string) ($_GET['genre'] ?? ''));
        $country   = strtoupper(sanitize_text_field((string) ($_GET['country'] ?? '')));
        $year      = (int) ($_GET['year'] ?? 0);
        $minRating = (float) ($_GET['min_rating'] ?? 0.0);
        $orderby   = sanitize_key((string) ($_GET['orderby'] ?? 'date'));

        // 2. Validate and default
        $genreId   = $this->resolveGenreId($genre);
        $countryCode = preg_match('/^[A-Z]{2}$/', $country) ? $country : null;
        $year      = ($year >= 1960 && $year <= (int) date('Y')) ? $year : null;
        $minRating = ($minRating >= 0.0 && $minRating <= 10.0) ? $minRating : null;
        $orderby   = in_array($orderby, self::VALID_ORDERBYS, true) ? $orderby : 'date';

        // 3. Build criteria
        $criteria = new ListingCriteria(
            genreId:     $genreId,
            countryCode: $countryCode,
            year:        $year,
            minRating:   $minRating,
            orderBy:     self::ORDERBY_MAP[$orderby],
            orderDir:    'DESC',
        );

        // 4. Fetch data
        $mvService      = new MusicVideoService(/* ... via container */);
        $result         = $mvService->getListings($criteria);
        $countryRepo    = new CountryRepository($this->wpdb);

        // 5. Prepare template vars
        $this->musicVideos = $result->getItems();
        $this->pagination  = (object) [
            'total'       => $result->getTotal(),
            'total_pages' => $result->getTotalPages(),
            'current_page'=> $criteria->page,
        ];
        $this->filters     = [
            'genre'      => $genre,
            'country'    => $_GET['country'] ?? '',
            'year'       => $_GET['year'] ?? '',
            'min_rating' => $_GET['min_rating'] ?? '0',
            'orderby'    => $orderby,
        ];
        $this->genres      = get_terms(['taxonomy' => 'mv_genre', 'hide_empty' => false]);
        $this->countries   = $countryRepo->findAll();
    }

    private function resolveGenreId(string $slug): ?int
    {
        if ($slug === '') return null;
        $term = get_term_by('slug', $slug, 'mv_genre');
        return ($term instanceof \WP_Term) ? $term->term_id : null;
    }
}
```

**Nota sobre o container:** O `ListingsPageController` usa o container de DI global (`$GLOBALS['vinspe_container']` ou instância registrada em `functions.php`) para resolver `MusicVideoService`. A instância do serviço já está registrada como singleton em `Content\Bootstrap::register()`.

### 3. Roteamento em `functions.php`

Adicionar um segundo bloco ao filtro `template_include` já existente:

```php
add_filter('template_include', static function (string $template): string {
    if (is_singular('music_video')) {
        $custom = get_template_directory() . '/single-music_video.php';
        if (file_exists($custom)) return $custom;
    }

    // Rota para a página de listagem
    if (is_page('videoclipes') || (is_home() && get_query_var('pagename') === 'videoclipes')) {
        $custom = get_template_directory() . '/page-videoclipes.php';
        if (file_exists($custom)) return $custom;
    }

    return $template;
});
```

**Alternativa sem criar uma WP Page:** usar `add_rewrite_rule()` + `template_redirect` para interceptar `/videoclipes` e incluir `page-videoclipes.php` diretamente, sem necessidade de criar uma Página no painel. Esta é a abordagem preferida para manter o roteamento totalmente no tema:

```php
// Em functions.php, dentro de after_setup_theme ou init:
add_action('init', static function (): void {
    add_rewrite_rule('^videoclipes/?$', 'index.php?vinspe_listings=1', 'top');
});

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'vinspe_listings';
    return $vars;
});

add_filter('template_include', static function (string $template): string {
    if (get_query_var('vinspe_listings')) {
        $custom = get_template_directory() . '/page-videoclipes.php';
        if (file_exists($custom)) return $custom;
    }
    // ... existing singular check
    return $template;
});
```

---

### 4. `assets/src/js/modules/filters.js`

Módulo ES2022. Exporta uma única função `init()` que é chamada de `main.js`.

#### Estrutura interna

```js
// Estado global do módulo
const state = {
  /** @type {AbortController|null} */
  abortController: null,
  /** @type {Record<string, string>} */
  activeFilters: {},
  debounceTimer: null,
};

// Sub-módulos (funções puras ou pequenas classes)
// FilterFormManager  — lê e escreve valores do formulário
// ChipBarManager     — renderiza chips e "Limpar tudo"
// DrawerManager      — abre/fecha o drawer mobile com focus trap
// SkeletonManager    — insere/remove 12 skeleton cards
// FilterApiClient    — chama apiGet com AbortController
```

#### Interface pública

```js
/**
 * Inicializa o módulo de filtros.
 * Chamado de main.js depois que o DOM está pronto.
 */
export function init() { ... }
```

#### Fluxo de dados

```
usuário altera campo
    → debounce (300ms para text/range, 0ms para select/button)
    → buildParams(form) → Record<string, string>
    → dispatchFilterRequest(params)
        → abortController.abort()          // cancela request anterior
        → abortController = new AbortController()
        → skeletonManager.show(12)
        → grid.setAttribute('aria-busy', 'true')
        → apiGet('/music-videos', params, signal)
        → on success:
            → grid.innerHTML = renderCards(data.items)
            → countEl.textContent = formatCount(data.meta.total)
            → chipBarManager.render(activeFilters)
            → history.pushState({}, '', buildUrl(params))
            → grid.setAttribute('aria-busy', 'false')
        → on error:
            → grid.innerHTML = '<p class="listings-error">...</p>'
            → grid.setAttribute('aria-busy', 'false')
```

#### Mapeamento de parâmetros (JS → REST API)

| Form field name | REST API param | Notas |
|---|---|---|
| `genre` (slug) | `genre_id` | Requer lookup de slug→ID no cliente ou no servidor |
| `country` | `country_code` | ISO 2-letra, uppercase |
| `year` | `year` | inteiro |
| `min_rating` | `min_rating` | float 0.0–10.0 |
| `orderby` | `order_by` + `order_dir` | mapeado: `date`→`created_at DESC`, `rating`→`avg_rating DESC`, etc. |

**Nota:** O slug de gênero precisa ser convertido em `genre_id`. Para evitar uma segunda chamada REST, o `listings.php` já renderiza os `<option>` com `data-term-id` que o JS pode ler diretamente.

#### DrawerManager — focus trap

```js
function initFocusTrap(drawer) {
  const focusable = () => [...drawer.querySelectorAll(
    'a,button:not([disabled]),input,select,textarea,[tabindex]:not([tabindex="-1"])'
  )].filter(el => !el.closest('[hidden]'));

  drawer.addEventListener('keydown', (e) => {
    if (e.key !== 'Tab') return;
    const items = focusable();
    const first = items[0];
    const last  = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault(); last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault(); first.focus();
    }
  });
}
```

---

## Modelos de Dados

### Variáveis de template (`listings.php`)

| Variável | Tipo PHP | Conteúdo |
|---|---|---|
| `$musicVideos` | `list<object>` | Items de `PaginatedResult::getItems()` |
| `$pagination` | `object` | `{total, total_pages, current_page}` |
| `$filters` | `array<string,string>` | Valores sanitizados dos 5 parâmetros |
| `$genres` | `WP_Term[]` | Todos os termos da taxonomy `mv_genre` |
| `$countries` | `CountryDTO[]` | Todos os países de `CountryRepository::findAll()` |

### Estado JS (`filters.js`)

```js
// activeFilters: mapeamento nome→valor dos filtros ativos
{ genre: 'pop', year: '2022' }

// chipLabels: nomes legíveis por tipo de filtro
const CHIP_LABELS = {
  genre:      (v, genreMap) => `Gênero: ${genreMap[v] ?? v}`,
  country:    (v, countryMap) => `País: ${countryMap[v] ?? v}`,
  year:       (v) => `Ano: ${v}`,
  min_rating: (v) => `Nota mín.: ${parseFloat(v).toFixed(1)}`,
  orderby:    (v) => `Ordem: ${ORDER_LABELS[v] ?? v}`,
};
```

---

## HTML: Novos Elementos

O `listings.php` existente não é modificado. Os novos elementos do drawer e do chip bar são **injetados dinamicamente pelo JS** ou já presentes no template via adição mínima documentada abaixo:

### Botão de filtro mobile (acrescentar ao `listings.php` — único ponto de adição)

```html
<!-- Inserir entre .listings-results__title e .listings-results__count -->
<button
  type="button"
  class="filter-toggle btn btn--outline"
  aria-expanded="false"
  aria-controls="filter-drawer"
>
  <svg><!-- ícone funil --></svg>
  <span>Filtrar</span>
  <span class="filter-toggle__count" aria-live="polite" hidden></span>
</button>

<!-- Chip bar — renderizado pelo JS após o botão -->
<div class="chip-bar" id="chip-bar" hidden aria-label="Filtros ativos">
  <!-- chips injetados pelo JS -->
</div>
```

### Drawer mobile (acrescentar no final do `<main>`)

```html
<div
  class="filter-drawer"
  id="filter-drawer"
  role="dialog"
  aria-modal="true"
  aria-label="Filtros"
  hidden
>
  <div class="filter-drawer__backdrop"></div>
  <div class="filter-drawer__panel">
    <button type="button" class="filter-drawer__close btn-icon" aria-label="Fechar filtros">
      <svg><!-- × --></svg>
    </button>
    <!-- O Filter_Form do aside é clonado/movido pelo JS para dentro do drawer em mobile -->
  </div>
</div>
```

**Estratégia de form sharing:** O mesmo `<form id="filter-form">` é reutilizado em desktop (dentro do `<aside>`) e em mobile (movido para dentro do drawer) — o JS reposiciona o form no DOM conforme a viewport, evitando duplicar o estado dos campos.

---

## Tratamento de Erros

| Situação | Comportamento |
|---|---|
| Parâmetro de filtro inválido na query string (SSR) | Ignorado; usa valor padrão; sem mensagem de erro ao usuário |
| Requisição AJAX com erro HTTP 4xx/5xx | Mensagem inline `<p class="listings-error">` dentro de `#listings-grid`; aria-busy removido |
| Requisição AJAX abortada (nova requisição) | Silenciosa; nova requisição inicia imediatamente |
| `listings.php` sem resultados | Empty state já presente no template: `<p class="empty-state">` |
| `MusicVideoService` lança exceção no SSR | WordPress `wp_die()` com mensagem amigável; HTTP 500 |

---

## CSS — Seção `/* LISTINGS */` em `pages.css`

Todos os estilos novos são adicionados dentro desta seção delimitada. Nenhum estilo existente é alterado.

### Classes a estilizar

```css
/* LISTINGS */

/* Filter Form */
.filter-form { ... }
.filter-form__title { ... }
.filter-form__group { ... }
.filter-form__legend { ... }
.filter-form__select { ... }
.filter-form__input { ... }
.filter-form__range { ... }
.filter-form__range-output { ... }
.filter-form__submit { ... }
.filter-form__reset { ... }

/* Sidebar (desktop) — sticky, dentro do listings-layout já existente */
.listings-filters { ... }

/* Mobile toggle */
.filter-toggle { ... }
.filter-toggle__count { ... }

/* Chip Bar */
.chip-bar { ... }
.chip { ... }
.chip__label { ... }
.chip__remove { ... }

/* Drawer mobile */
.filter-drawer { ... }               /* posição fixed, hidden por padrão */
.filter-drawer__backdrop { ... }     /* overlay semitransparente */
.filter-drawer__panel { ... }        /* gaveta deslizante */
.filter-drawer__close { ... }

/* Estado aberto */
.filter-drawer.is-open { ... }
.filter-drawer.is-open .filter-drawer__panel { ... }

/* Listings error */
.listings-error { ... }

/* Responsive */
@media (min-width: 768px) {
  .filter-toggle { display: none; }
  .filter-drawer { display: none; }   /* drawer nunca usado em desktop */
  .listings-filters { position: sticky; top: calc(var(--header-height) + var(--space-4)); }
}

@media (max-width: 767px) {
  .listings-filters { display: none; }   /* sidebar oculta em mobile */
}

/* Dark mode — usa variáveis de tema, sem harcode de cores */
```

---

## Testes

### Abordagem dual

- **Testes unitários (PHP):** PHPUnit, já configurado (`phpunit.xml`). Testam `ListingsPageController` com mocks de `MusicVideoService` e `CountryRepository`.
- **Testes de propriedades (PHP):** PHPUnit com `eris` ou `phpqc/phpqc`. Testam as funções de sanitização/mapeamento de parâmetros.
- **Testes unitários (JS):** Vitest com `jsdom`. Testam `FilterFormManager`, `ChipBarManager`, `SkeletonManager` isoladamente com mocks de `apiGet`.

### Configuração das propriedades

- Mínimo 100 iterações por teste de propriedade.
- Tag format: `Feature: music-video-listing, Property N: <texto da propriedade>`

---

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: Parâmetros válidos mapeiam para critérios equivalentes

*For any* conjunto de parâmetros de query string válidos `{genre, country, year, min_rating, orderby}`, o `ListingCriteria` produzido pelo `ListingsPageController` SHALL ter `genreId`, `countryCode`, `year`, `minRating` e `orderBy` que correspondem semanticamente aos valores de entrada após sanitização.

**Validates: Requirements 1.2, 1.4**

### Property 2: Parâmetros inválidos resultam em valores padrão

*For any* query string em que um ou mais parâmetros de filtro contêm valores inválidos (year fora de 1960–ano atual, min_rating fora de 0–10, country com formato inválido, orderby não reconhecido), o `ListingCriteria` produzido SHALL ter o campo correspondente igual ao seu valor padrão (`null` para filtros opcionais, `'created_at'`/`'DESC'` para ordenação).

**Validates: Requirements 1.5**

### Property 3: Filtros ativos são refletidos na URL

*For any* combinação de filtros ativos no `Filter_Module`, após a conclusão da requisição AJAX, a URL do navegador (`window.location.search`) SHALL conter exatamente os parâmetros correspondentes aos filtros ativos e nenhum parâmetro para filtros não ativos.

**Validates: Requirements 2.4**

### Property 4: Grade atualizada reflete resposta da API

*For any* resposta da REST_API contendo N itens (`data.items.length === N`), após a atualização do DOM pelo `Filter_Module`, o elemento `#listings-grid` SHALL conter exatamente N `video-card` e o elemento `.listings-results__count` SHALL exibir um número igual ao `data.meta.total` retornado pela API.

**Validates: Requirements 2.3, 8.2**

### Property 5: Chips representam exatamente os filtros ativos

*For any* estado de filtros ativos com N entradas distintas (N ≥ 1), o `ChipBarManager` SHALL renderizar exatamente N chips no `#chip-bar`, cada chip correspondendo a um e somente um filtro ativo, sem chips duplicados ou órfãos.

**Validates: Requirements 5.1, 5.2**

### Property 6: Remoção de chip remove exatamente aquele filtro

*For any* filtro ativo `F` no conjunto de filtros `S`, após clicar no botão de remoção do chip correspondente a `F`, o novo estado de filtros SHALL ser igual a `S \ {F}` (S menos F), e uma nova requisição AJAX SHALL ser disparada com os parâmetros de `S \ {F}`.

**Validates: Requirements 5.3**

### Property 7: "Limpar tudo" visível iff ≥ 2 filtros ativos

*For any* número N de filtros ativos, o botão "Limpar tudo" no `ChipBarManager` SHALL estar visível se e somente se N ≥ 2.

**Validates: Requirements 5.4**

### Property 8: Focus trap mantém foco dentro do drawer

*For any* sequência de interações de teclado (Tab / Shift+Tab) realizada enquanto o `Filter_Drawer` está aberto, o elemento com foco SHALL ser sempre um dos elementos focáveis dentro do `#filter-drawer`, nunca um elemento fora do drawer.

**Validates: Requirements 4.5, 8.3**

### Property 9: Popstate restaura estado de filtros e chips

*For any* URL contendo um conjunto de parâmetros de filtro F que foi previamente salvo via `history.pushState`, após o disparo do evento `popstate` com aquele estado, o estado de filtros ativos no `Filter_Module` e os chips renderizados pelo `ChipBarManager` SHALL ser iguais a F.

**Validates: Requirements 5.6**

### Property 10: Contagem de filtros no botão mobile é precisa

*For any* número N de filtros ativos (N ≥ 0), o elemento `.filter-toggle__count` SHALL exibir N quando N > 0 e estar oculto (`hidden`) quando N = 0.

**Validates: Requirements 4.2**

### Property 11: aria-label dos chips contém tipo e valor do filtro

*For any* chip renderizado para um filtro do tipo `T` com valor `V`, o atributo `aria-label` do botão de remoção `.chip__remove` SHALL conter tanto o nome legível do tipo de filtro T quanto o valor V, sem truncamento.

**Validates: Requirements 8.5**
