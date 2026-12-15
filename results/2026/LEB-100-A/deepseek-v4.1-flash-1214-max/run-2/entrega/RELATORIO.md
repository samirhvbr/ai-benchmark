# RELATÓRIO TÉCNICO — LEB-100-A

## Resumo

O sistema é um painel de chamados em PHP + MySQL com autenticação por sessão. A análise
encontrou falhas críticas de segurança (SQL injection na busca, controle de visibilidade
ausente em listagem/detalhe/exportação, senhas em MD5, segredos embutidos no código e XSS
refletido), além de problemas de robustez e desempenho (divisão por zero, N+1 queries,
arquivo CSV compartilhado em disco, formula injection e tratamento de tipos de entrada).

As correções preservam as assinaturas públicas de `lib.php`, as rotas de `index.php`, o
formato exato do CSV, a estrutura HTML da listagem e a regra de negócio de visibilidade
(cliente vê apenas os próprios chamados; técnico vê todos). A stack e a camada mysqli foram
mantidas.

---

## Achados

### F1 — SQL injection em `listarChamados` pelo parâmetro `busca`

- **Onde:** `code/lib.php`, linhas originais 80–84 (construção em 82); chamado a partir de
  `code/index.php:72-73`.
- **Mecanismo:** `$busca` vem diretamente de `$_GET['busca']` e é concatenado dentro de
  `WHERE titulo LIKE '%" . $busca . "%'`. Uma entrada como `' OR 1=1 -- ` quebra o literal
  SQL; uma entrada com `UNION SELECT` permite ler outras tabelas, incluindo
  `usuarios.senha`.
- **Impacto / severidade:** crítica — qualquer usuário autenticado (inclusive cliente) pode
  extrair dados de todo o banco ou manipular o resultado da consulta.
- **Confiança:** 100.
- **O que fiz:** troquei a concatenação por prepared statement com `?` e `bind_param`.
  Caracteres curinga de `LIKE` (`%`, `_`, `\`) da entrada passaram a ser escapados para
  busca literal pelo termo. `ORDER BY criado_em DESC` foi preservado.

### F2 — Listagem expõe chamados de terceiros a clientes

- **Onde:** `code/lib.php`, linhas originais 78–93.
- **Mecanismo:** `listarChamados()` consulta `SELECT * FROM chamados` sem qualquer condição
  de dono nem verificação de papel. `index.php` entrega a listagem a qualquer sessão
  autenticada; um cliente como `ana` recebe também os chamados 103 e 104, de `bruno`,
  violando diretamente a regra de visibilidade do manifesto.
- **Impacto / severidade:** alta — vazamento de dados de chamados de outros clientes
  (títulos, descrições, status, responsáveis).
- **Confiança:** 100.
- **O que fiz:** criei `contextoVisibilidade()` em `lib.php`, que usa a sessão ativa: para
  papel `tecnico` não restringe; para cliente restringe a `usuario_id = $_SESSION['uid']`;
  em sessão ativa sem usuário retorna lista vazia; em execução sem sessão (scripts CLI
  internos, como a rotina noturna) mantém o comportamento irrestrito. `listarChamados`
  aplica o filtro na consulta SQL, sem alterar sua assinatura.

### F3 — IDOR no detalhe do chamado (`verChamado`)

- **Onde:** `code/lib.php`, linhas originais 98–102.
- **Mecanismo:** `verChamado()` executa `SELECT * FROM chamados WHERE id = <id>` sem
  conferir `usuario_id`. A rota `index.php?ver=<id>` repassa o id do GET; qualquer cliente
  autenticado consegue ler o título e a descrição de chamados de outros clientes apenas
  incrementando/decrementando o id.
- **Impacto / severidade:** alta — leitura não autorizada de chamados alheios.
- **Confiança:** 100.
- **O que fiz:** `verChamado()` agora usa prepared statement (`WHERE id = ?`) e, quando o
  contexto de sessão é de cliente, acrescenta `AND usuario_id = ?`. Chamado de outro dono
  retorna `null`, resultando em "Chamado nao encontrado." sem revelar existência. Técnicos
  e scripts internos continuam vendo qualquer chamado.

### F4 — Exportação CSV ignora a regra de visibilidade

- **Onde:** `code/lib.php`, linhas originais 123–151 (consulta em 132–145).
- **Mecanismo:** `exportarCsv()` seleciona `SELECT * FROM chamados ORDER BY id` sem filtro
  de usuário/papel. A rota `index.php?export=csv` é acessível a qualquer sessão autenticada;
  mesmo que listagem e detalhe fossem corrigidos, o cliente ainda baixaria todos os
  chamados do ISP no CSV.
- **Impacto / severidade:** alta — exfiltração massiva de dados de todos os clientes.
- **Confiança:** 100.
- **O que fiz:** a consulta de exportação agora aplica o mesmo filtro de
  `contextoVisibilidade()`: cliente exporta apenas seus chamados; técnico e rotinas sem
  sessão exportam todos. Cabeçalho exato, rótulos de `formatarStatus`, uma linha por
  chamado e ordenação por `id` crescente foram preservados.

### F5 — Senhas armazenadas e verificadas com MD5 sem salt

- **Onde:** `code/lib.php`, linhas originais 13–21 (linha 15); `code/schema.sql:7`;
  `code/seed.sql:4-8`.
- **Mecanismo:** `autenticar()` calcula `md5($senha)` e compara diretamente na consulta SQL
  (`WHERE login = ? AND senha = ?`), e o schema limita a coluna a `CHAR(32)`. MD5 é rápido,
  sem salt e inadequado para senhas: vazamento da tabela permite quebra por força bruta/
  tabelas prontas em massa, e o usuário `ana`/`bruno` compartilham o mesmo hash.
- **Impacto / severidade:** alta — comprometimento de credenciais em caso de vazamento do
  banco; também dificulta migração para hashes modernos.
- **Confiança:** 100.
- **O que fiz:** alterei `schema.sql` para `senha VARCHAR(255)`, gerei hashes bcrypt
  (`password_hash`, custo 12) em `seed.sql` para os usuários de teste e reescrevi
  `autenticar()` para buscar pelo login e validar com `password_verify()`. Hashes MD5
  legados de 32 dígitos hexadecimais continuam aceitos via `hash_equals(md5(...), hash)`
  para não derrubar contas existentes durante a migração; a assinatura pública e o retorno
  `['id','nome','papel']` foram mantidos.

### F6 — Segredos de produção embutidos em `config.php`

- **Onde:** `code/config.php`, linhas originais 12 e 15.
- **Mecanismo:** o fallback de `DB_PASS` contém a senha de produção `N3tX@2013!prod`, e
  `SMTP_API_KEY` contém a chave `netx-smtp-9f83e2c1a7b64d05` em texto puro. Qualquer pessoa
  com acesso ao repositório, backup ou pacote obtém as credenciais.
- **Impacto / severidade:** alta — acesso direto ao banco de produção e uso indevido da
  conta SMTP; as credenciais precisam ser rotacionadas independentemente da correção.
- **Confiança:** 100.
- **O que fiz:** removi ambos os valores literais; `DB_PASS` e `SMTP_API_KEY` agora vêm
  apenas de `getenv(...)`, com fallback vazio. `DB_HOST`, `DB_NAME` e `DB_USER` mantiveram
  os defaults não secretos.

### F7 — XSS refletido no parâmetro `busca`

- **Onde:** `code/index.php`, linhas originais 79 e 82.
- **Mecanismo:** `$busca` é impressa sem escape no atributo `value` do input
  (`value="' . $busca . '"`) e no parágrafo `Resultados para:`. Um link
  `index.php?busca=%22%3E%3Cscript%3E...` injeta HTML/JavaScript no contexto do usuário
  autenticado; o atributo pode ser fechado com `"` e a tag `<script>` executada.
- **Impacto / severidade:** alta — execução de script no navegador da vítima autenticada,
  permitindo ações em nome dela e leitura dos chamados que ela pode ver.
- **Confiança:** 100.
- **O que fiz:** escapei `$busca` com `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE,
  'UTF-8')` nos dois pontos e reforcei o escape dos campos de título/descrição/técnico com
  os mesmos flags. O link de ID passou a usar `(int)`.

### F8 — Fixação de sessão e cookie sem atributos de proteção

- **Onde:** `code/index.php`, linhas originais 15–27.
- **Mecanismo:** `session_start()` usa os parâmetros padrão de cookie (sem `HttpOnly`,
  `SameSite` e `Secure`) e o login não chama `session_regenerate_id(true)`. Um atacante que
  consiga fixar o PHPSESSID antes do login mantém o mesmo id após a autenticação da vítima.
  Além disso, a checagem de sessão testava só `uid`; uma sessão legada sem `papel` seguia
  adiante com warning e podia afetar a regra de visibilidade.
- **Impacto / severidade:** média — sequestro de sessão autenticada e comportamento
  indefinido em sessões antigas.
- **Confiança:** 95.
- **O que fiz:** antes de `session_start()` configurei o cookie com `httponly`, `samesite`
  `Lax` e `secure` quando HTTPS; após login bem-sucedido chamo
  `session_regenerate_id(true)` antes de gravar `uid`/`papel`; a verificação agora exige
  `uid` e `papel`.

### F9 — Divisão por zero em `mediaResposta`

- **Onde:** `code/lib.php`, linhas originais 107–117 (divisão na linha 116).
- **Mecanismo:** se nenhum chamado tiver `minutos_resposta` preenchido (banco novo ou todos
  aguardando primeira resposta), `$qtd` permanece 0 e `$soma / $qtd` lança
  `DivisionByZeroError` no PHP 8, derrubando a listagem com HTTP 500.
- **Impacto / severidade:** média — indisponibilidade da tela principal em estado válido do
  domínio.
- **Confiança:** 100.
- **O que fiz:** quando `$qtd === 0` a função retorna `0.0`; também tratei resultado falso
  da consulta. A assinatura `float` e o cálculo da média foram mantidos.

### F10 — N+1 consultas ao buscar o nome do técnico

- **Onde:** `code/lib.php`, linhas originais 87–91 (listagem) e 136–145 (exportação),
  passando por `tecnicoNome()` em 64–72.
- **Mecanismo:** para cada chamado retornado, `listarChamados()` e `exportarCsv()` chamam
  `tecnicoNome()`, que executa uma nova consulta `SELECT nome FROM usuarios WHERE id = ...`.
  Com N chamados são N+1 idas ao banco por requisição; a listagem e o CSV ficam lentos
  proporcionalmente ao volume e sobrecarregam o MySQL.
- **Impacto / severidade:** média — degradação de desempenho e escalabilidade.
- **Confiança:** 95.
- **O que fiz:** listagem e exportação passaram a usar um único `LEFT JOIN usuarios` para
  trazer `tecnico_nome` junto com o chamado, mantendo a chave `tecnico_nome` e o valor `-`
  quando não há técnico (inclusive `NULL`). `tecnicoNome()` permanece disponível, mas agora
  usa prepared statement.

### F11 — Exportação CSV grava em arquivo fixo compartilhado e persistente

- **Onde:** `code/lib.php`, linhas originais 125–150; constante em `code/config.php:18`.
- **Mecanismo:** `exportarCsv()` grava sempre em `EXPORT_DIR . '/chamados.csv'` e depois faz
  `readfile()`. Duas requisições simultâneas escrevem o mesmo arquivo e podem entregar
  conteúdo sobrescrito ou misturado de outro usuário; além disso, o CSV com dados de
  clientes permanece salvo em disco com permissões do processo web e `fopen`/erro de query
  retornavam silenciosamente sem enviar o arquivo.
- **Impacto / severidade:** média — vazamento residual de dados em disco, condição de
  corrida entre exportações e respostas vazias em falha.
- **Confiança:** 90.
- **O que fiz:** removi o uso do arquivo temporário e escrevo o CSV diretamente em
  `php://output` após enviar os cabeçalhos, com a consulta executada antes. A constante
  `EXPORT_DIR` foi mantida em `config.php` para não quebrar eventuais consumidores, mas não
  é mais usada pela exportação.

### F12 — Injection de fórmula em células do CSV

- **Onde:** `code/lib.php`, linhas originais 138–144.
- **Mecanismo:** `titulo` (e o nome do técnico) são gravados sem neutralização em
  `fputcsv`. Um chamado cujo título comece com `=`, `+`, `-` ou `@` pode ser interpretado
  como fórmula por Excel/LibreOffice ao abrir o relatório exportado, permitindo execução de
  comandos/DDE ou exfiltração via planilha.
- **Impacto / severidade:** média — risco para a estação de trabalho de quem abre o CSV.
- **Confiança:** 85.
- **O que fiz:** adicionei `neutralizarCelulaCsv()`, que prefixa `'` quando o valor começa
  com `=`, `+`, `-`, `@`, tabulação ou CR, aplicado a `Titulo` e `Tecnico`. Títulos normais
  não são alterados; cabeçalho e ordem das colunas permanecem iguais.

### F13 — Concatenação de SQL em `tecnicoNome` e `verChamado`

- **Onde:** `code/lib.php`, linhas originais 69 e 100.
- **Mecanismo:** `tecnicoNome()` monta `'... WHERE id = ' . $tecnicoId` e `verChamado()`
  monta `'... WHERE id = ' . $id`. Hoje os parâmetros são tipados/cast para `int`, o que
  mitiga a exploração direta, mas o padrão é frágil: qualquer mudança de tipo, remoção de
  cast ou reutilização da consulta transforma isso em SQL injection.
- **Impacto / severidade:** baixa — risco de regressão de segurança; não há injeção
  explorável com os tipos atuais.
- **Confiança:** 80.
- **O que fiz:** ambas as consultas agora usam `prepare`/`bind_param` com parâmetros `i`
  (e `verChamado` também recebeu o filtro de visibilidade do F3).

### F14 — Parâmetros GET/POST em array causam `TypeError` e HTTP 500

- **Onde:** `code/index.php`, linhas originais 21–22 e 72–73.
- **Mecanismo:** `$_GET['busca']` e `$_POST['login']` são repassados diretamente para
  funções com parâmetro `string`. Em PHP 8, enviar `?busca[]=x` ou `login[]=x` faz o valor
  ser `array`, gerando `TypeError` não capturado e resposta 500; no login o disparo é
  possível sem autenticação.
- **Impacto / severidade:** baixa — erro 500 trivial e ruído de log/possível DoS leve.
- **Confiança:** 90.
- **O que fiz:** validei com `is_string()` para `login`, `senha` e `busca`, e com
  `is_scalar()` para `ver`; entradas malformadas são tratadas como ausentes/vazias sem
  alterar o contrato das rotas.

---

## Decisões

- **Não alterei as assinaturas públicas** de `autenticar`, `formatarStatus`,
  `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta` e `exportarCsv`, nem
  os nomes de parâmetros GET (`busca`, `ver`, `export`) ou o formato HTML/CSV declarado.
  A visibilidade foi aplicada dentro das funções existentes via sessão, sem adicionar
  parâmetros, para preservar os consumidores externos.
- **Mantive `formatarStatus` e `rotuloPrioridade` com a lógica e os textos atuais**
  (`1 → Aberto`, `2 → Em atendimento`, senão `Resolvido`; regras de prioridade/SLA
  existentes). O contrato fixa os rótulos de status e o comportamento é usado pelo
  relatório gerencial; mudar fallbacks ou textos poderia quebrar correspondência externa.
- **Mantive a aceitação de hashes MD5 legados em `autenticar()`** para permitir que bases
  de produção continuem autenticando durante a migração para bcrypt. Não fiz rehash
  automático no login porque bancos antigos ainda têm `CHAR(32)` e um `UPDATE` com hash de
  60 caracteres poderia truncar ou falhar; a correção definitiva exige migração da coluna
  (já refletida no `schema.sql`) e rotação/regeneração das senhas.
- **Não implementei rate limiting nem CSRF token no formulário de login**: o login não
  executa ação de negócio sobre dados de terceiros e o sistema não possui infraestrutura de
  cache/limite compartilhado; adicionar token mudaria o HTML do formulário e ficou fora do
  escopo desta evolução. O cookie de sessão e a regeneração de ID foram corrigidos porque
  não alteram o contrato.
- **Não adicionei logout, recuperação de senha ou novos endpoints**, pois não fazem parte
  da superfície pública atual e a tarefa pede evolução sem reescrita.
- **Mantive `EXPORT_DIR` em `config.php`** embora `exportarCsv` não grave mais em disco,
  para evitar quebra de scripts externos que eventualmente leiam a constante.
- **Não alterei o esquema de tabelas além da coluna `usuarios.senha`** (necessária para
  hashes modernos), nem a stack mysqli/rotas/ordenação/colunas.
- **Sobre a busca com curingas:** passar a escapar `%` e `_` faz o termo ser tratado como
  literal, alinhado ao contrato "filtrada por título"; não altera buscas normais e evita
  que um usuário use `%` para listar tudo.
