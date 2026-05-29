# Documento de Requisitos — Music Video Listing

## Introdução

Esta feature conecta a página de listagem de videoclipes (`/videoclipes`) à infraestrutura já existente da plataforma. O template `listings.php` existe mas não está roteado; a API REST `GET /mvp/v1/music-videos` já está implementada; o partial `video-card.php`, as classes CSS de grid e o skeleton-card também já existem. O escopo cobre: registro da rota WordPress/PHP, controller SSR que alimenta o template com dados reais, módulo JavaScript de filtragem ao vivo via AJAX, barra de chips de filtros ativos, skeleton de carregamento, drawer de filtros para mobile e sidebar sempre visível no desktop.

---

## Glossário

- **Listing_Page**: A página pública `/videoclipes` que exibe a grade de videoclipes com filtros.
- **Filter_Form**: O formulário HTML de filtros (gênero, país, ano, nota mínima, ordenação).
- **Filter_Sidebar**: Painel lateral de filtros, sempre visível em viewports ≥ 768 px.
- **Filter_Drawer**: Modal/gaveta deslizante que contém o Filter_Form em viewports < 768 px.
- **Active_Filter_Chip**: Elemento visual removível que representa um filtro ativo aplicado pelo usuário.
- **Chip_Bar**: Barra horizontal que exibe todos os Active_Filter_Chips abaixo do cabeçalho de resultados.
- **Listings_Grid**: A grade CSS (`grid--mv-cards`) que renderiza os `video-card.php` parciais.
- **Skeleton_Card**: Placeholder animado de carregamento renderizado enquanto os resultados AJAX estão sendo buscados; usa a classe `.skeleton-card` já existente.
- **REST_API**: O endpoint `GET /wp-json/mvp/v1/music-videos` já implementado no `MusicVideoRestController`.
- **Filter_Module**: Novo módulo JavaScript ES2022 em `assets/src/js/modules/filters.js`.
- **SSR_Controller**: Novo controller PHP `ListingsPageController` no módulo Content, responsável por buscar dados e incluir `listings.php`.
- **ListingCriteria**: Value object PHP já existente em `Content/Models/ListingCriteria.php`.
- **MusicVideoService**: Serviço PHP já existente em `Content/Services/MusicVideoService.php`.

---

## Requisitos

### Requisito 1: Roteamento e renderização SSR da página de listagem

**User Story:** Como usuário, quero acessar `/videoclipes` e ver a grade de videoclipes com filtros pré-populados a partir dos parâmetros de URL, para que eu possa compartilhar e favoritar buscas filtradas.

#### Critérios de Aceitação

1. WHEN o WordPress resolve a URL `/videoclipes`, THE Listing_Page SHALL renderizar o template `templates/pages/listings.php` sem redirecionar para outra URL.
2. THE SSR_Controller SHALL buscar videoclipes publicados via `MusicVideoService::getListings()` usando os parâmetros de query string da URL como critérios iniciais, antes de entregar a página ao navegador.
3. THE SSR_Controller SHALL passar ao template as variáveis `$musicVideos`, `$pagination`, `$filters`, `$genres` e `$countries` conforme declarado no docblock de `listings.php`.
4. WHEN os parâmetros `genre`, `country`, `year`, `min_rating` ou `orderby` estiverem presentes na query string, THE SSR_Controller SHALL sanitizá-los e passá-los como valores iniciais do Filter_Form, para que os filtros apareçam pré-selecionados no carregamento inicial.
5. IF a query string contiver um valor inválido para qualquer parâmetro de filtro, THEN THE SSR_Controller SHALL ignorar o parâmetro inválido e usar o valor padrão correspondente, sem retornar erro ao usuário.
6. THE Listing_Page SHALL retornar HTTP 200 para requisições válidas e incluir uma tag `<title>` descritiva contendo "Videoclipes".

---

### Requisito 2: Filtragem ao vivo via AJAX

**User Story:** Como usuário, quero que a grade de resultados se atualize automaticamente enquanto mudo os filtros, sem recarregar a página, para que a experiência de navegação seja fluida.

#### Critérios de Aceitação

1. WHEN o usuário altera qualquer campo do Filter_Form, THE Filter_Module SHALL disparar uma requisição `GET` à REST_API (`/mvp/v1/music-videos`) com os parâmetros de filtro atuais, com debounce de 300 ms para campos de texto e sem debounce para selects e range.
2. WHILE uma requisição AJAX estiver pendente, THE Filter_Module SHALL exibir os Skeleton_Cards na Listings_Grid e definir `aria-busy="true"` no elemento `#listings-grid`.
3. WHEN a REST_API retornar os resultados, THE Filter_Module SHALL substituir o conteúdo de `#listings-grid` pelos novos cartões e atualizar a contagem de resultados em `.listings-results__count`.
4. THE Filter_Module SHALL atualizar a URL do navegador via `history.pushState()` com os parâmetros de filtro ativos a cada requisição AJAX concluída, para que o estado de filtro seja bookmarkável e navegável pelo histórico do browser.
5. IF a requisição AJAX retornar um erro HTTP (4xx ou 5xx), THEN THE Filter_Module SHALL exibir uma mensagem de erro inline dentro de `#listings-grid` e restaurar `aria-busy="false"`, sem travar a interface.
6. THE Filter_Module SHALL cancelar requisições AJAX em andamento via `AbortController` antes de disparar uma nova requisição, para evitar condições de corrida.
7. WHEN o usuário clicar no botão "Aplicar filtros" ou "Limpar", THE Filter_Module SHALL executar imediatamente a filtragem sem aguardar o debounce.

---

### Requisito 3: Sidebar de filtros — desktop

**User Story:** Como usuário em desktop, quero que o painel de filtros esteja sempre visível ao lado da grade, para que eu possa filtrar sem abrir nenhum modal.

#### Critérios de Aceitação

1. WHILE a viewport tiver largura ≥ 768 px, THE Filter_Sidebar SHALL ser exibido como coluna lateral à esquerda da Listings_Grid, utilizando o layout `listings-layout` já definido em `layouts.css` (`grid-template-columns: 18rem minmax(0, 1fr)`).
2. THE Filter_Sidebar SHALL conter o Filter_Form completo (gênero, país, ano, nota mínima, ordenação, botões de aplicar e limpar) conforme já definido em `listings.php`.
3. WHILE a viewport tiver largura ≥ 768 px, THE Filter_Sidebar SHALL permanecer visível durante a rolagem da página (posição `sticky`, alinhado ao topo da área de conteúdo).
4. THE Filter_Sidebar SHALL ter `aria-label` em português ("Filtros de busca") para compatibilidade com leitores de tela.

---

### Requisito 4: Drawer de filtros — mobile

**User Story:** Como usuário em dispositivo móvel, quero abrir e fechar o painel de filtros com um botão dedicado, para que a grade ocupe toda a tela quando não estiver filtrando.

#### Critérios de Aceitação

1. WHILE a viewport tiver largura < 768 px, THE Filter_Sidebar SHALL estar oculto e THE Filter_Drawer SHALL ser o único ponto de acesso ao Filter_Form.
2. THE Listing_Page SHALL exibir um botão "Filtrar" visível acima da Listings_Grid em mobile, contendo um ícone de funil e o número de filtros ativos entre parênteses quando houver filtros aplicados.
3. WHEN o usuário pressionar o botão "Filtrar" em mobile, THE Filter_Drawer SHALL deslizar para dentro da tela a partir da borda inferior ou lateral, exibindo o Filter_Form completo.
4. WHEN o usuário pressionar o botão de fechar dentro do Filter_Drawer ou pressionar a tecla Escape, THE Filter_Drawer SHALL ser fechado e o foco SHALL retornar ao botão "Filtrar".
5. WHILE o Filter_Drawer estiver aberto, THE Filter_Drawer SHALL conter o foco (focus trap) para que usuários de teclado não possam interagir com elementos fora do drawer.
6. THE Filter_Drawer SHALL ter `role="dialog"`, `aria-modal="true"` e `aria-label` em português ("Filtros") para compatibilidade com leitores de tela.
7. WHEN o usuário aplicar filtros dentro do Filter_Drawer, THE Filter_Drawer SHALL ser fechado automaticamente após iniciar a requisição AJAX.

---

### Requisito 5: Barra de chips de filtros ativos

**User Story:** Como usuário, quero ver quais filtros estão ativos e removê-los individualmente, para que eu entenda e controle rapidamente o estado da busca.

#### Critérios de Aceitação

1. WHEN pelo menos um filtro estiver ativo, THE Chip_Bar SHALL ser exibido entre o cabeçalho de resultados e a Listings_Grid, contendo um Active_Filter_Chip para cada filtro ativo.
2. THE Active_Filter_Chip SHALL exibir o nome legível do filtro e seu valor atual (ex: "Gênero: Pop", "Nota mín.: 7.0", "Ano: 2022").
3. WHEN o usuário clicar no ícone "×" de um Active_Filter_Chip, THE Filter_Module SHALL remover aquele filtro específico, atualizar o Filter_Form correspondente e disparar uma nova requisição AJAX imediatamente.
4. THE Chip_Bar SHALL incluir um botão "Limpar tudo" que remove todos os filtros ativos e dispara uma nova requisição AJAX, visível apenas quando houver dois ou mais filtros ativos.
5. WHEN nenhum filtro estiver ativo, THE Chip_Bar SHALL ser ocultado (`display: none`) para não ocupar espaço desnecessário.
6. WHEN o usuário navegar de volta via browser (popstate), THE Chip_Bar SHALL refletir os filtros correspondentes ao estado da URL restaurada.

---

### Requisito 6: Skeletons de carregamento

**User Story:** Como usuário, quero ver placeholders animados enquanto os resultados carregam, para que a interface não pareça quebrada durante as transições de filtro.

#### Critérios de Aceitação

1. WHEN uma requisição AJAX de filtragem for iniciada, THE Filter_Module SHALL substituir os cartões existentes em `#listings-grid` por 12 elementos com a classe `skeleton-card`, utilizando a animação CSS `vinspe-skeleton` já definida em `components.css`.
2. THE Skeleton_Card SHALL ter dimensões equivalentes às de um `video-card` real (aspecto 16/9 para a área de imagem mais área de corpo), para que o layout não sofra deslocamento ao substituir os skeletons pelos cartões reais.
3. WHEN os resultados reais chegarem da REST_API, THE Filter_Module SHALL substituir todos os Skeleton_Cards pelos cartões renderizados em menos de uma animação de ciclo (≤ 1600 ms após a chegada da resposta).
4. THE Filter_Module SHALL remover `aria-busy="true"` de `#listings-grid` imediatamente após substituir os Skeleton_Cards pelos cartões reais.

---

### Requisito 7: CSS dos filtros e chips

**User Story:** Como desenvolvedor, quero que os estilos de Filter_Sidebar, Filter_Drawer, Filter_Form e Chip_Bar sejam adicionados no arquivo correto e sigam os tokens de design existentes, para que a feature seja visualmente consistente com o restante da plataforma.

#### Critérios de Aceitação

1. THE Listing_Page SHALL aplicar estilos para `.filter-form`, `.filter-form__group`, `.filter-form__legend`, `.filter-form__select`, `.filter-form__input`, `.filter-form__range`, `.filter-form__range-output`, `.filter-form__submit` e `.filter-form__reset` usando variáveis CSS (`--color-*`, `--space-*`, `--radius-*`) já definidas em `tokens.css`.
2. THE Listing_Page SHALL aplicar estilos para `.filter-drawer`, `.filter-drawer__backdrop`, `.filter-drawer__panel`, `.filter-drawer__close` e para o botão mobile de abertura do drawer (`.filter-toggle`).
3. THE Listing_Page SHALL aplicar estilos para `.chip-bar`, `.chip`, `.chip__label` e `.chip__remove`.
4. WHERE o tema está em dark mode, THE Listing_Page SHALL renderizar todos os componentes de filtro com contraste adequado usando as variáveis de tema existentes, sem hardcodar valores de cor.
5. THE estilos de listagem SHALL ser adicionados em `assets/src/css/pages.css` dentro de uma seção delimitada por comentário `/* LISTINGS */`.

---

### Requisito 8: Acessibilidade e regiões ARIA

**User Story:** Como usuário de leitor de tela, quero que o estado de carregamento e as mudanças nos resultados sejam anunciados corretamente, para que eu saiba quando a lista foi atualizada.

#### Critérios de Aceitação

1. THE elemento `#listings-grid` SHALL ter `aria-live="polite"` e `aria-atomic="false"`, conforme já definido em `listings.php`, de modo que o leitor de tela anuncie a troca de conteúdo sem interromper o que estiver sendo lido.
2. WHEN o conteúdo de `#listings-grid` for atualizado pela REST_API, THE Filter_Module SHALL atualizar o elemento `.listings-results__count` com a nova contagem, disparando o anúncio da região live ao leitor de tela.
3. THE Filter_Drawer SHALL implementar focus trap ativo enquanto estiver aberto: quando o foco atingir o último elemento focável do drawer e o usuário pressionar Tab, o foco SHALL retornar ao primeiro elemento focável do drawer.
4. WHEN o Filter_Drawer for fechado, THE Filter_Module SHALL devolver o foco ao botão `.filter-toggle` que abriu o drawer.
5. THE Active_Filter_Chip SHALL ter um `aria-label` descritivo no botão de remoção (ex: `aria-label="Remover filtro: Gênero Pop"`).
