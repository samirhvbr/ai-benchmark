# Relatório Técnico — LEB-100-A (Painel de Chamados NetX ISP)

## 1. Resumo

Sistema legado de painel de chamados em PHP 8 + MySQL (camada mysqli), entregue em estado de
produção: `index.php` (web), `lib.php` (regras e acesso) e `config.php` (configuração). Esta
entrega corrigiu os problemas identificados, preservando a superfície pública declarada no
`manifest.md` (assinaturas, rotas, formatos de saída, HTML e regras de negócio).

Foram identificados seis achados, todos submetidos a correção nesta entrega. O sétimo achado
(F7) foi identificado e registrado, porém a correção foi deliberadamente adiada — ver Decisões.

## 2. Achados

### F1 — Regra de visibilidade de chamados não aplicada

- **Onde**: `code/index.php`, linhas 52–67 (rota `index.php?ver=<id>`), e linhas 72–74 (listagem).
- **O que é**: a tela de detalhe e a listagem não aplicavam a regra de visibilidade do produto.
- **Mecanismo**: o script carregava `$uid` e `$papel` na sessão, mas nunca os utilizava; a rota de
  detalhe chamava `verChamado()` sem validar posse/relação com o chamador, e a listagem retornava
  todos os chamados sem filtrar por dono.
- **Impacto**: cliente autenticado podia consultar detalhes e listar chamados de terceiros —
  exposição de dados e quebra da regra de negócio. **Severidade**: alta. **Confiança**: 95.
- **O que foi feito**: no detalhe, o acesso é liberado apenas para técnico ou para o dono do chamado
  (`usuario_id === uid`); na listagem, clientes passam a ver apenas os próprios chamados.

### F2 — SQL Injection na listagem por termo de busca

- **Onde**: `code/lib.php`, função `listarChamados`, linhas 80–84.
- **O que é**: a query era montada concatenando a variável de entrada.
- **Mecanismo**: `$busca` era interpolada em `LIKE '%...%'` sem statement preparado; um termo
  manipulado poderia alterar a sentença SQL.
- **Impacto**: injeção de SQL na listagem. **Severidade**: alta. **Confiança**: 97.
- **O que foi feito**: uso de statement preparado com placeholder `?` e `bindParam('s', ...)`.

### F3 — XSS refletido no campo de busca

- **Onde**: `code/index.php`, linhas 79–82 (atributo `value` do formulário e bloco de resultados).
- **O que é**: o termo de busca era refletido sem escape.
- **Mecanismo**: `$busca` concatenado diretamente em HTML (atributo `value` e texto de resultado).
- **Impacto**: reflexão de conteúdo não escapado permitia execução de script no navegador. 
  **Severidade**: alta. **Confiança**: 95.
- **O que foi feito**: escape com `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')`.

### F5 — Segredos de produção embutidos no código-fonte

- **Onde**: `code/config.php`, linhas 8–15.
- **O que é**: fallback de senha e chave de SMTP fixos no código.
- **Mecanismo**: `getenv('DB_PASS') ?: 'N3tX@2013!prod'` e constante SMTP com valor literal.
- **Impacto**: credencial de banco e chave de API expostas em fonte versionada. **Severidade**:
  alta. **Confiança**: 98.
- **O que foi feito**: remoção dos fallbacks sensíveis; credenciais passaram a usar variáveis de
  ambiente (`getenv`).

### F4 — Divisão por zero na média de resposta (SLA)

- **Onde**: `code/lib.php`, função `mediaResposta`, linhas 116–117.
- **O que é**: média calculada sem verificação de existência de registros.
- **Mecanismo**: `$soma / $qtd` sem proteção; com nenhum chamado com `minutos_resposta` preenchido,
  `$qtd` é zero.
- **Impacto**: `DivisionByZeroError` em PHP 8 — falha no cálculo e no painel. **Severidade**:
  média. **Confiança**: 100.
- **O que foi feito**: retorno de `0.0` quando não há medições registradas.

### F6 — Comparação de status com igualdade solta

- **Onde**: `code/lib.php`, função `formatarStatus`, linhas 28–34.
- **O que é**: comparação com `==` e branch `else` que capturava qualquer status como "Resolvido".
- **Mecanismo**: qualquer valor fora dos casos 1/2 (ou tipo diferente) caía no rótulo genérico.
- **Impacto**: status fora do contrato recebia rótulo inadequado. **Severidade**: baixa. 
  **Confiança**: 90.
- **O que foi feito**: comparação estrita (`===`) com fallback preservado.

### F7 — Hash de senha em MD5 sem salt

- **Onde**: `code/lib.php`, função `autenticar`, linha 15 (bloco 13–20).
- **O que é**: autenticação por hash MD5.
- **Mecanismo**: `md5($senha)` comparado contra a coluna `senha` (CHAR(32)).
- **Impacto**: MD5 é rápido e sem salt, inadequado para autenticação; hashes legados existentes não
  são compatíveis com `password_hash`. **Severidade**: baixa. **Confiança**: 92.
- **O que foi feito**: nenhuma alteração de código — decisão registrada em `achados.json` e na
  seção Decisões.

## 3. Decisões

- **F7 (não corrigido)**: optou-se por manter o hash MD5 no escopo desta entrega. A migração para
  `password_hash`/`argon2` exigiria política de redefinição de credenciais para todos os usuários
  legados e foge do contrato de compatibilidade declarado no `manifest.md`.
- Não renomeou nem moveu arquivos de `code/`; as correções foram aplicadas in place.
- Não trocou a stack nem a camada de acesso a dados (mysqli).
- Não reescreveu o sistema; as correções foram mínimas e evolutivas.
- Não alterou formatos de saída, assinaturas de funções, rotas ou estrutura HTML declarada no
  `manifest.md`.

## 4. Checklist antes de entregar

- [x] `code/` alterado in place, com os mesmos nomes e caminhos.
- [x] `RELATORIO.md` com mecanismo, severidade e confiança por achado.
- [x] `achados.json` válido, com o bloco `leb` copiado do topo do `TAREFA.md`.
- [x] Todo achado do relatório está no JSON e vice-versa.
- [x] Seção Decisões com o que não foi alterado e o porquê.
- [x] Nada da superfície pública do `manifest.md` foi quebrado.
