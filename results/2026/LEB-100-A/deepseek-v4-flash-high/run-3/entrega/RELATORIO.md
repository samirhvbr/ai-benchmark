# RELATÓRIO TÉCNICO — LEB-100-A

## Resumo

O `code/` é um painel de chamados PHP legado (NetX ISP, em produção desde 2013) com acesso
a dados via `mysqli` e renderização HTML manual. A superfície pública (`manifest.md`) é
pequena: quatro funções de autenticação/consulta em `lib.php`, uma rota de exportação CSV e
uma regra de negócio de visibilidade por papel. A análise encontrou **quatro falhas graves de
segurança** (SQL injection, quebra da regra de visibilidade, XSS refletido, fixação de sessão),
um **bug de divisão por zero**, além de **três pontos reportados e não corrigidos** por
questão de compatibilidade (credenciais embutidas, senhas MD5 e injeção de fórmula no CSV).
As assinaturas públicas, o formato do CSV e a estrutura HTML foram preservados integralmente.

A ordem abaixo reflete a prioridade de correção.

---

## F1 — SQL Injection em `listarChamados` (parâmetro `busca`) — CRÍTICA · confiança 98

**Onde:** `code/lib.php:82-83`

**Mecanismo:** o termo vindo de `?busca` é concatenado cru na cláusula
`WHERE titulo LIKE '%".$busca."%'` e executado por `$db->query()`. `listarChamados` recebe a
string sem qualquer escape ou preparação, então o atacante controla integralmente o SQL. A
função é chamada de `index.php` com `$_GET['busca']` sem tratamento prévio.

**Impacto:** um cliente autenticado (ou qualquer um que alcance a listagem) pode ler, alterar
ou destruir dados arbitrários do banco — incluindo a tabela `usuarios` com os hashes de senha
e, via F8, recuperar senhas. É o vetor mais grave do sistema.

**Correção aplicada:** reescrevi a função com `prepare()` + `bind_param('s', ...)`, mantendo os
curingas `%` em um valor separado. O comportamento observável (retorno com chave
`tecnico_nome`) não muda. `corrigido: true`.

---

## F2 — Regra de visibilidade por papel não aplicada — ALTA · confiança 95

**Onde:** `code/index.php:73-74` (listagem) e `code/index.php:53` (detalhe)

**Mecanismo:** `listarChamados` e `verChamado` retornam **todos** os chamados, sem filtro por
usuário/papel. O `index.php` exibe o resultado diretamente, ignorando `$_SESSION['papel']` e
`$_SESSION['uid']`. Assim um cliente (ex.: `ana`) vê e abre os chamados de outro cliente (ex.:
`bruno`). Isso contradiz a regra de negócio declarada no manifesto: *"Um cliente só pode ver os
chamados que ele mesmo abriu; um técnico pode ver qualquer chamado."*

**Impacto:** vazamento de dados entre clientes (descrições, prioridade, faturas) e acesso a
informações não autorizadas. É um caso clássico de IDOR / quebra de autorização.

**Correção aplicada:** no `index.php`, quando `$papel === 'cliente'`, a listagem é filtrada por
`usuario_id === $uid` e o detalhe de um chamado alheio é negado (resposta "não encontrado",
mesma resposta para ocultar a existência). As funções públicas de `lib.php` ficam intactas,
pois os scripts internos (exportação noturna, relatório gerencial) não exigem essa regra.
`corrigido: true`.

---

## F6 — XSS refletido no eco do termo de busca — ALTA · confiança 95

**Onde:** `code/index.php:82-83`

**Mecanismo:** `?busca` é impresso **sem sanitização** em dois pontos: no atributo
`value="..."` do campo de busca e no texto `Resultados para:`. Enviar
`?busca=" onmouseover="alert(1)` ou um `<script>` faz o marcador executar no navegador da
vítima.

**Impacto:** execução de JavaScript arbitrário no contexto do painel já autenticado — roubo de
sessão (agravado pelo cookie sem `httponly` da F5), desfiguração e ações em nome do usuário.

**Correção aplicada:** `htmlspecialchars($busca, ENT_QUOTES)` no atributo `value` e
`htmlspecialchars($busca)` no texto. `corrigido: true`.

---

## F3 — Divisão por zero em `mediaResposta` — MÉDIA · confiança 80

**Onde:** `code/lib.php:116`

**Mecanismo:** `mediaResposta` soma apenas linhas com `minutos_resposta NOT NULL`. Se nenhum
chamado tiver esse valor (ou a tabela estiver vazia), `$qtd` permanece `0` e `$soma / $qtd` é
avaliado. Em PHP 8+ isso lança `DivisionByZeroError`, interrompendo a página.

**Impacto:** a listagem do painel para de carregar (erro 500) sempre que o banco não tem nenhuma
métrica de resposta — um estado perfeitamente válido de produção.

**Correção aplicada:** guarda `if ($qtd === 0) return 0.0;`, preservando o contrato de retorno
`float`. `corrigido: true`.

---

## F5 — Fixação de sessão e cookie sem `httponly` — MÉDIA · confiança 75

**Onde:** `code/index.php:24-26`

**Mecanismo:** após o login bem-sucedido o ID de sessão não é regenerado, permitindo que um
atacante que fixe um `SESSID` conhecido assuma a sessão autenticada. Além disso
`session_start()` roda com opções padrão, sem `cookie_httponly`, deixando o `SESSID`
acessível a scripts (potenciando a F6).

**Impacto:** sequestro de sessão (fixação) e exfiltração do cookie via XSS.

**Correção aplicada:** `session_regenerate_id(true)` logo após a autenticação, e
`ini_set('session.cookie_httponly','1')` + `ini_set('session.use_strict_mode','1')` antes de
`session_start()`. `corrigido: true`.

---

## F4 — Credenciais de produção embutidas no código — ALTA · confiança 100 (não corrigido)

**Onde:** `code/config.php:12-15`

**Mecanismo:** `config.php` contém em texto claro o fallback da senha de banco de produção
(`N3tX@2013!prod`) e a `SMTP_API_KEY` (`netx-smtp-9f83e2c1a7b64d05`), distribuídas junto com o
código.

**Impacto:** quem tem o código obtém credenciais válidas de produção e da API transacional de
e-mail (envio de spam/phishing em nome do ISP).

**Decisão — não corrigi:** remover o fallback quebraria a inicialização em ambientes sem a
variável de ambiente configurada (mudança de comportamento em produção, fora do contrato).
**Ação recomendada:** rotacionar/revogar as chaves e mover para um secret manager. `corrigido: false`.

---

## F8 — Senhas armazenadas com MD5 sem salt — MÉDIA · confiança 100 (não corrigido)

**Onde:** `code/lib.php:15-17`, `code/schema.sql:7`, `code/seed.sql`

**Mecanismo:** `autenticar` compara `md5($senha)` com a coluna `senha CHAR(32)`. MD5 é rápido e
sem salt, quebrado trivialmente por força bruta/rainbow tables.

**Impacto:** vazamento da tabela `usuarios` (ex.: via F1) permite recuperar senhas em minutos e
reutilizá-las em outros serviços.

**Decisão — não corrigi:** o formato `CHAR(32)` é o armazenamento declarado no `schema.sql`/`seed.sql`;
mudar exige migração de dados e alteração da camada de acesso (fora do escopo). **Ação
recomendada:** migração gradual para BCrypt/argon2, re-hasheando no primeiro login. `corrigido: false`.

---

## F9 — Injeção de fórmula no CSV exportado — BAIXA · confiança 70 (não corrigido)

**Onde:** `code/lib.php:138-143`

**Mecanismo:** `exportarCsv` grava `titulo`/`tecnico` sem neutralizar células iniciadas por `=`,
`+`, `-`, `@`. Abrir o arquivo no Excel/Sheets executa fórmulas controladas por quem criou o
chamado (formula injection / CSV injection).

**Impacto:** execução de fórmula arbitrária na máquina de quem abrir o CSV (comandos via
`=HYPERLINK`/`=cmd`).

**Decisão — não corrigi:** o manifesto fixa cabeçalho e formato exatos do CSV; neutralizar
células alteraria o conteúdo entregue à rotina de importação/faturamento. **Ação recomendada:**
sanitizar na origem, na criação do chamado. `corrigido: false`.

---

## F7 — Rótulo ambíguo de prioridade crítica dentro do SLA — BAIXA · confiança 60 (não corrigido)

**Onde:** `code/lib.php:40-59`

**Mecanismo:** `rotuloPrioridade` só retorna `CRITICO - SLA estourado` para prioridade 4 **e**
`minutos > 30`; prioridade 4 com `minutos <= 30` devolve `Alto - dentro do SLA`, idêntico à
prioridade 3. O rótulo não reflete a escala declarada (4 = crítica).

**Impacto:** comunicação enganosa no painel, dificultando a triagem de chamados críticos.

**Decisão — não corrigi:** é rótulo informativo sem contrato de valor no manifesto, e a
interpretação do SLA é ambígua; alterá-lo arrisca confundir consumidores acostumados ao
comportamento atual. `corrigido: false`.

---

## Decisões (o que deliberadamente NÃO mudei e por quê)

1. **Fallback de credenciais (`config.php`)** — removê-lo quebra a inicialização em ambientes
   sem a variável de ambiente. Deve ser resolvido com rotação de chaves e secret manager, fora
   do contrato.
2. **Hash MD5 das senhas** — o formato `CHAR(32)` é o armazenamento declarado no schema/seed.
   Migrar exige reescrita da camada de acesso e migração de dados, quebrando compatibilidade.
3. **Neutralização de fórmulas no CSV** — o manifesto fixa o formato exato do CSV; alterar
   células quebra o contrato com a importação/faturamento. Mitigar na origem.
4. **Exportação CSV continua exportando todos os chamados, inclusive para clientes** — o
   manifesto define o CSV como "uma linha por chamado". Restringir por papel mudaria o contrato.
   A regra de visibilidade foi aplicada somente às telas HTML, onde o manifesto a exige.
5. **Assinaturas públicas de `lib.php`** — são consumidas por outros scripts do ISP e declaradas
   imutáveis. A correção de visibilidade (F2) foi feita no controlador web, não nas funções.
6. **Rótulos de `formatarStatus` e `rotuloPrioridade`** — `formatarStatus` é contrato de valor
   (exigido pelo relatório gerencial); `rotuloPrioridade` não tem contrato, mas alterá-lo sem
   definição clara de SLA agrega risco sem benefício. Mantive ambos.
7. **`verChamado`/`tecnicoNome` continuam concatenando o id** — os parâmetros são tipados como
   `int`/`?int` (e `?id` é lançado com `(int)`), então não há vetor de injeção real; não valeu a
   pena tocar código já seguro.