# Remediation Plan - Vinspe Music Video Platform

Este plano guia as correcoes para levar a plataforma a um estado comercial,
seguro, escalavel e aderente a `requirements.md` e `design.md`.

## Principios

- Requirements e design sao a fonte da verdade.
- Cada fase deve deixar o sistema em estado executavel.
- Rotas REST, front-end e testes devem falar o mesmo contrato.
- Toda escrita autenticada deve exigir nonce valido.
- Cache deve priorizar consistencia observavel e invalidacao confiavel.
- Fluxos de alta frequencia nao devem depender de WP-Cron por evento.

## Fase 1 - Runtime e configuracao global

Objetivo: eliminar fatais no WordPress local e permitir que o front-end fale com
a REST API correta.

Tarefas:
- Registrar infraestrutura compartilhada no container, incluindo `AuditLogger`.
- Injetar `window.vinspeCfg` com `restUrl`, `nonce`, `isLoggedIn` e preferencias.
- Injetar `window.vinspei18n` para labels usados pelo JS.
- Validar `/wp-json/` e `?rest_route=/` sem HTTP 500.

Criterios de aceite:
- REST index responde JSON.
- Admin nao gera fatal por `AuditLogger`.
- JS possui nonce e URL REST vindos do WordPress.

## Fase 2 - Contrato REST e front-end

Objetivo: alinhar rotas reais, JS e Requirement 9.

Tarefas:
- Completar rotas de reviews: criar, editar e excluir review.
- Expor likes para music videos, reviews e listas.
- Expor favoritos.
- Corrigir follow para usar `/users/{id}/follow` ou criar compatibilidade.
- Corrigir JS para usar rotas canonicas do design.
- Adicionar/ajustar testes para os controllers.

Criterios de aceite:
- Nenhum modulo JS chama endpoint inexistente.
- Rotas documentadas no design existem ou possuem decisao explicita.
- Respostas usam envelope `data`, `meta`, `errors`.

## Fase 3 - Seguranca

Objetivo: fechar CSRF/auth conforme Requirement 12.

Tarefas:
- Fazer `AuthMiddleware` rejeitar POST/PUT/PATCH/DELETE sem nonce.
- Manter GET/HEAD/OPTIONS sem exigencia de nonce.
- Atualizar testes que hoje aceitam falta de nonce.
- Revisar permissoes WordPress para usar capabilities, nao nomes de role.
- Validar payload maximo e rate limit depois das mudancas.

Criterios de aceite:
- Escrita sem `X-WP-Nonce` retorna 401/403.
- Escrita com nonce valido continua funcionando.
- Testes de propriedade refletem o design.

## Fase 4 - Cache e consistencia

Objetivo: fazer invalidacao funcionar em Redis/Memcached e fallback.

Tarefas:
- Corrigir `CacheManager::flushGroup()` para lidar com backends sem flush real.
- Incorporar versao de grupo nas chaves do fallback.
- Invalidar detalhe de music video mesmo quando so ha `mvId`.
- Adicionar testes unitarios para invalidacao de grupo e detalhe.

Criterios de aceite:
- Cache antigo nao sobrevive a writes relevantes.
- Listagens, rankings e detalhes convergem apos reviews/likes/imports.

## Fase 5 - Escala para eventos e ads

Objetivo: remover gargalos obvios de alta frequencia.

Tarefas:
- Substituir um WP-Cron por impressao por gravacao direta segura ou fila em lote.
- Definir camada recomendada para producao: Redis stream, Action Scheduler em lote
  ou fila externa.
- Garantir atualizacao atomica de counters e limite de impressao.
- Adicionar testes para nao agendar evento por impressao.

Criterios de aceite:
- Endpoint de impressao nao cria uma tarefa cron por request.
- Counters continuam consistentes.

## Fase 6 - Validacao final

Objetivo: provar que a entrega esta integrada.

Tarefas:
- Rodar `composer validate --strict`.
- Rodar `composer audit`.
- Rodar lint PHP em `src`, `templates`, `tests`.
- Rodar PHPUnit Unit e Integration.
- Rodar `npm run build`.
- Rodar `npm audit --audit-level=moderate` e documentar/mitigar Vite/esbuild.
- Validar REST local com Docker.

Criterios de aceite:
- Build e testes passam.
- Falhas remanescentes sao documentadas com decisao tecnica.
- Produto fica pronto para proxima rodada: carga, seguranca e observabilidade.
