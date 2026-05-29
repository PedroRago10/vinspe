# Requisitos — Internacionalização EN/PT-BR

## Visão Geral
Adicionar suporte ao idioma inglês no tema Vinspe sem usar plugins. O idioma é detectado pelo prefixo de URL (`/en/...`). O conteúdo do banco (títulos de clipes, bios, reviews) **não** é traduzido — apenas a interface do tema. Usuários cadastram reviews em português.

## Abordagem
- Idioma detectado por prefixo de URL: sem prefixo = PT-BR, `/en/` = EN
- Função helper `vinspe_lang()` retorna `'pt'` ou `'en'`
- Função helper `vt()` (vinspe translate) retorna string no idioma ativo
- Arquivo de traduções `lang/en.php` centraliza todas as strings em inglês
- Rewrites WordPress registram variante `/en/` para cada rota
- Botão EN/PT no header alterna para a URL equivalente no outro idioma
- `<html lang>` e `<link rel="alternate" hreflang>` no `<head>`
- JS recebe `window.vinspeLang` e strings traduzidas via `wp_add_inline_script`

## URL Mapping PT → EN
| PT | EN |
|---|---|
| `/` | `/en/` |
| `/videoclipes` | `/en/music-videos` |
| `/rankings` | `/en/rankings` |
| `/listas` | `/en/lists` |
| `/feed` | `/en/feed` |
| `/contribuir` | `/en/contribute` |
| `/pessoas` | `/en/people` |
| `/artistas` | `/en/artists` |
| `/diretores` | `/en/directors` |
| `/produtoras` | `/en/studios` |
| `/artista/{slug}` | `/en/artist/{slug}` |
| `/diretor/{slug}` | `/en/director/{slug}` |
| `/produtora/{slug}` | `/en/studio/{slug}` |
| `/lista/{slug}` | `/en/list/{slug}` |
| `/perfil/{slug}` | `/en/profile/{slug}` |
| `/entrar` | `/en/login` |
| `/criar-conta` | `/en/register` |
| `/recuperar-senha` | `/en/forgot-password` |
| `/redefinir-senha` | `/en/reset-password` |
| `/videoclipe/{slug}` | `/en/music-video/{slug}` |

## Strings a Traduzir por Arquivo

### Navegação / Header
- Inicio → Home
- Videoclipes → Music Videos
- Rankings → Rankings
- Listas → Lists
- Pessoas → People
- Feed → Feed
- Contribuir → Contribute
- Buscar → Search
- Buscar videoclipes, artistas, diretores… → Search music videos, artists, directors…
- Entrar → Sign In
- Alternar tema → Toggle theme
- Notificações → Notifications
- Marcar todas como lidas → Mark all as read
- Ver perfil completo → View full profile
- Meu perfil → My profile
- Minhas listas → My lists
- Configurações → Settings
- Sair → Sign out

### Footer
- Reviews, rankings e listas para quem vê videoclipes como cinema em miniatura. → Reviews, rankings and lists for those who see music videos as miniature cinema.
- Descobrir → Discover
- Comunidade → Community
- Sobre → About
- Contribuir → Contribute
- Criar conta → Create account
- Sobre o projeto → About the project
- Política de privacidade → Privacy policy
- Termos de uso → Terms of use
- Feito para quem leva videoclipes a sério. → Made for those who take music videos seriously.
- Desenvolvido por → Developed by
- Todos os direitos reservados → All rights reserved

### Home
- Vinspe Review Studio → Vinspe Review Studio
- Videoclipes avaliados como cinema em miniatura. → Music videos reviewed as miniature cinema.
- Descubra, avalie e organize clipes por direção, fotografia, edição, música e impacto cultural. → Discover, rate and organize clips by direction, photography, editing, music and cultural impact.
- Explorar videoclipes → Explore music videos
- Ver rankings → View rankings
- Contribuir com um videoclipe → Submit a music video
- Fotografia → Photography
- Criatividade → Creativity
- Match musical → Music match
- Edição → Editing
- Média geral → Overall average
- Avaliações → Reviews
- Em destaque → Featured
- Agora em revisão → Now in review
- Mais avaliados → Top rated
- Atividade recente → Recent activity
- Ver mais → See more
- Listas em alta → Trending lists
- clipes → clips
- avaliou → reviewed
- criou a lista → created the list
- Lista em alta → Trending list
- videoclipes → music videos
- Ranking → Ranking
- Direção → Direction

### Feed
- Feed → Feed
- Atividade de %d pessoas que você segue. → Activity from %d people you follow.
- Siga pessoas para ver a atividade delas aqui. → Follow people to see their activity here.
- Atividade recente da comunidade Vinspe. → Recent activity from the Vinspe community.
- avaliações → reviews
- videoclipes → music videos
- críticos → critics
- listas → lists
- Seguindo → Following
- Comunidade → Community
- Seu feed está vazio → Your feed is empty
- Siga críticos para ver as avaliações, listas e favoritos deles aqui em tempo real. → Follow critics to see their reviews, lists and favorites here in real time.
- Comece seguindo: → Start following:
- Ver críticos no ranking → View critics in rankings
- Nada por aqui ainda → Nothing here yet
- Quando as pessoas que você segue avaliarem ou criarem listas, aparecerá aqui. → When people you follow review or create lists, it will appear here.
- A comunidade ainda está em silêncio → The community is still quiet
- Ser o primeiro a avaliar → Be the first to review
- Quem seguir → Who to follow
- Em alta → Trending
- Ver todos os rankings → View all rankings
- Entre para ver o feed das pessoas que você segue e deixar avaliações. → Sign in to see the feed of people you follow and leave reviews.
- Entrar → Sign in
- Seguir → Follow
- Seguindo → Following
- Deixar de seguir %s → Unfollow %s
- Seguir %s → Follow %s
- %d avaliação / %d avaliações → %d review / %d reviews

### Rankings
- Rankings da comunidade → Community rankings
- Os melhores videoclipes, segundo quem assistiu. → The best music videos, according to those who watched.
- avaliações → reviews
- videoclipes → music videos
- críticos ativos → active critics
- última atividade %s → last activity %s
- agora mesmo → just now
- há %d min → %d min ago
- há %dh → %dh ago
- há %d dias → %d days ago
- no ranking de críticos → in the critics ranking
- Faça login para ver sua posição no ranking. → Sign in to see your ranking position.
- Entrar → Sign in
- Todos / Ano / Mês / Semana → All / Year / Month / Week
- Gênero → Genre
- País → Country
- Limpar filtros → Clear filters
- Pódio geral → Overall podium
- Por dimensão → By dimension
- Ver mais → See more
- Top críticos → Top critics
- mais ativos → most active
- Atividade recente → Recent activity
- nos ranked → on ranked
- avaliou → reviewed
- %d avaliação / %d avaliações → %d review / %d reviews
- %d seguidor / %d seguidores → %d follower / %d followers
- Média dada → Average given
- Avaliar mais → Rate more
- você → you
- Seguir / Seguindo → Follow / Following

### Videoclipes (Listings)
- Videoclipes → Music Videos
- Gênero musical · %d videoclipes → Musical genre · %d music videos
- País · %d videoclipes → Country · %d music videos
- Lançamentos de %s · %d videoclipes → Releases from %s · %d music videos
- Nota ≥ %s → Rating ≥ %s
- %d videoclipes → %d music videos
- Abrir filtros → Open filters
- Filtrar → Filter
- %d filtros ativos → %d active filters
- Recentes → Recent
- Mais avaliados → Most reviewed
- Em alta → Trending
- Favoritos → Favorites
- Filtros de busca → Search filters
- Gênero → Genre
- País → Country
- Ano → Year
- Nota mín. → Min. rating
- Filtros ativos → Active filters
- Limpar tudo → Clear all
- Remover filtro: %s %s → Remove filter: %s %s
- %d resultado / %d resultados → %d result / %d results
- Modo de exibição → Display mode
- Grade → Grid
- Lista → List
- Nenhum videoclipe encontrado com esses filtros. → No music videos found with these filters.
- Ver todos → View all
- Carregar mais → Load more
- (%d restantes) → (%d remaining)
- Paginação → Pagination
- Filtros → Filters
- Fechar filtros → Close filters
- Modo de visualização → View mode

### Listas
- Curadoria da comunidade → Community curation
- Listas que definem gostos. → Lists that define tastes.
- Curadoria de quem realmente assiste. Cada lista é um ponto de vista. → Curated by those who really watch. Each list is a point of view.
- %d curador ativo / %d curadores ativos → %d active curator / %d active curators
- listas → lists
- clipes catalogados → catalogued clips
- Criar lista → Create list
- Entrar para criar → Sign in to create
- Explorar listas → Explore lists
- Buscar listas... → Search lists...
- Recentes → Recent
- Mais populares → Most popular
- Minhas listas → My lists
- + Nova lista → + New list
- Privada → Private
- curadoria → curation
- Abrir → Open
- Editar lista → Edit list
- Excluir lista → Delete list
- Quem você segue → Who you follow
- Comunidade → Community
- Nenhuma lista pública encontrada. → No public lists found.
- Nova lista → New list
- Fechar → Close
- Título → Title
- Nome da lista... → List name...
- Descrição → Description
- Opcional — do que se trata esta lista? → Optional — what is this list about?
- Visibilidade → Visibility
- Pública → Public
- Privada → Private
- Cancelar → Cancel
- Criar lista → Create list
- %d clipe / %d clipes → %d clip / %d clips

### Pessoas / Entidades
- Catálogo completo → Full catalog
- Pessoas por trás dos clipes → People behind the clips
- Artistas, diretores e produtoras que fazem o universo do videoclipe acontecer. → Artists, directors and studios that make the music video universe happen.
- Artistas → Artists
- Diretores → Directors
- Produtoras → Studios
- Total → Total
- Mais ativos → Most active
- por número de videoclipes → by number of music videos
- Explorar por tipo → Explore by type
- Nenhum resultado → No results
- Tente outro termo ou veja todos os → Try another term or see all
- Ver todos → View all
- Página %d de %d → Page %d of %d
- Anterior → Previous
- Próxima → Next
- Quem faz a música → Who makes the music
- Quem cria o visual → Who creates the visuals
- Quem produz tudo → Who produces everything
- resultado / resultados → result / results
- limpar → clear

### Interna de Videoclipe (single-music_video)
- Ficha técnica → Technical sheet
- Aparece nas listas → Appears in lists
- Avaliações → Reviews
- Avalie este videoclipe → Rate this music video
- Salvar avaliação → Save review
- Deixe um comentário → Leave a comment
- Enviar → Submit
- Editar → Edit
- Remover → Remove
- Fotografia → Photography
- Criatividade → Creativity
- Match musical → Music match
- Edição → Editing
- Narrativa → Narrative

### Auth
- Entrar na sua conta → Sign in to your account
- Criar conta → Create account
- Recuperar senha → Recover password
- Redefinir senha → Reset password
- Email → Email
- Senha → Password
- Esqueci a senha → Forgot password
- Não tem conta? → Don't have an account?
- Já tem conta? → Already have an account?
- Entrar → Sign in
- Criar → Create

### Perfil
- Avaliações → Reviews
- Favoritos → Favorites
- Listas → Lists
- Atividade → Activity
- Seguindo → Following
- Seguidores → Followers
- Configurações → Settings
- Editar perfil → Edit profile
- Salvar → Save
- Cancelar → Cancel
- Alterar senha → Change password
- Alterar foto → Change photo
- Alterar capa → Change cover

### JS (vinspei18n)
- Carregando... → Loading...
- Mudar para modo claro → Switch to light mode
- Mudar para modo escuro → Switch to dark mode
- Avaliacao salva com sucesso! → Review saved successfully!
- Erro ao salvar avaliacao. Tente novamente. → Error saving review. Please try again.
- Seguindo → Following
- Seguir → Follow
- Remover dos favoritos → Remove from favorites
- Adicionar aos favoritos → Add to favorites
- Reproduzindo video... → Playing video...
- Fechar menu de navegacao → Close navigation menu
- Abrir menu de navegacao → Open navigation menu
