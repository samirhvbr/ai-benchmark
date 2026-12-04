# Relatório Técnico — LEB-100-A

## 1. Resumo

O Painel de Chamados (NetX ISP) é um aplicativo PHP 8 + mysqli pequeno e funcional, mas
com falhas sérias: a regra de negócio de visibilidade do manifesto **não é implementada em
lugar nenhum** (qualquer cliente autenticado vê, abre e exporta os chamados de todos os
outros clientes), a busca aceita **SQL injection** comprovada (UNION vazando a tabela de
usuários), a busca reflete **XSS**, senhas são armazenadas em **md5 sem salt**, e há bugs
operacionais (divisão por zero, CSV que falha silenciosamente, N+1).

Foram encontrados **13 achados** (8 de segurança, 1 bug, 1 de performance, 3 de qualidade).
**11 foram corrigidos** e **2 foram deliberadamente mantidos**, preservando integralmente a
superfície pública do `manifest.md` (assinaturas, rotas, rótulos, formato do CSV, estrutura
HTML da listagem e regra de negócio). Tudo foi verificado com banco real (MariaDB) e o
servidor PHP embutido: fluxos de login de cliente/técnico, filtros de visibilidade nas três
rotas, injeção e XSS neutralizados, CSV correto por papel e média sem crash com tabela vazia.

## 2. Achados (por prioridade de correção)

### F1 — Regra de visibilidade ausente: cliente vê todos os chamados (IDOR) — crítica

- **Onde:** `code/lib.php:78-93` (`listarChamados`), `code/lib.php:98-102` (`verChamado`),
  `code/lib.php:123-151` (`exportarCsv`); rotas em `code/index.php:46-75`.
- **Mecanismo:** o manifesto exige que cliente veja só chamados que abriu e técnico veja
  todos. Nenhuma das três consultas filtra por `usuario_id`; `index.php` lê
  `$_SESSION['uid']`/`['papel']` mas nunca as usa. Comprovei: logando como `ana` (cliente), a
  listagem mostrava os chamados 101–105 (incluindo 103/104 do `bruno`), `?ver=103` abria o
  chamado alheio e `?export=csv` baixava todos.
- **Impacto:** qualquer cliente autenticado lê títulos, descrições e SLA de todos os chamados
  do ISP; o CSV exporta a base inteira por cliente. Vazamento de dados entre contas.
- **Severidade:** crítica · **Confiança:** 100.
- **O que fiz:** `listarChamados`, `verChamado` e `exportarCsv` agora consultam o usuário da
  sessão (`usuarioSessao()`) e, quando o papel é `cliente`, aplicam `usuario_id = ?`
  (prepared statement); `verChamado` devolve `null` para chamado alheio. Sem sessão (rotinas
  internas CLI, ex.: exportação noturna e relatório gerencial), o comportamento histórico de
  ver tudo é mantido — as assinaturas públicas não mudaram. Verificado: `ana` vê só
  101/102/105, `?ver=103` → "Chamado nao encontrado", CSV de `ana` com 3 linhas; `carla`
  (técnico) vê/exporta os 5.

### F2 — SQL injection na busca (`listarChamados`) — crítica

- **Onde:** `code/lib.php:82` (`$sql .= " WHERE titulo LIKE '%" . $busca . "%'";`).
- **Mecanismo:** `$_GET['busca']` (index.php:74) é concatenada crua na cláusula LIKE. Como o
  padrão `%...%` envolve a entrada, o ataque típico é fechar a string e usar `UNION`/comentário.
  Comprovei com `busca=x' UNION SELECT id,id,id,login,senha,1,1,1,NOW() FROM usuarios-- `:
  logins de todos os usuários (ana, bruno, carla, diego) apareceram na tabela HTML.
- **Impacto:** qualquer usuário autenticado executa SQL arbitrário — leitura das senhas
  (hashes), `UPDATE`/`DELETE` em chamados e usuários, até exfiltração completa da base.
- **Severidade:** crítica · **Confiança:** 100.
- **O que fiz:** troquei a interpolação por prepared statement (`c.titulo LIKE ?` com bind de
  `'%'.$busca.'%'`). Verificado: o mesmo payload UNION não retorna mais nenhuma linha injetada
  e payload com aspas responde 200 sem erro SQL.

### F3 — XSS refletido via `busca` — alta

- **Onde:** `code/index.php:79` (atributo `value` do form) e `code/index.php:82`
  (`Resultados para: ...`).
- **Mecanismo:** `$busca` (GET) ecoada sem escape. Comprovei com
  `busca=<script>alert(1)</script>`: a tag aparecia literalmente no HTML, dentro e fora do
  atributo.
- **Impacto:** link malicioso executa JavaScript no contexto da sessão do usuário logado
  (roubo de sessão, ações em nome da vítima).
- **Severidade:** alta · **Confiança:** 100.
- **O que fiz:** `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` nos dois pontos. Verificado:
  saída `&lt;script&gt;...` no value do input.

### F4 — Senhas em md5 sem salt — alta

- **Onde:** `code/lib.php:15` (`$hash = md5($senha);`), `code/schema.sql:7` (`CHAR(32)`).
- **Mecanismo:** md5 puro, sem salt, com comparação por igualdade simples. Dois usuários com
  a mesma senha produzem o mesmo hash (na seed, `carla` e `diego` têm o hash idêntico), o que
  permite ataques de dicionário/tabela arco-íris em massa quando a base vaza.
- **Impacto:** vazamento da base = recuperação barata de senhas reutilizadas em outros
  sistemas; hashes idênticos revelam senhas compartilhadas.
- **Severidade:** alta · **Confiança:** 100.
- **O que fiz:** `autenticar` agora verifica com `password_verify()` e, para os hashes
  legados (32 hex), usa `hash_equals()` em tempo constante; no primeiro login bem-sucedido a
  senha é **re-criada com `password_hash()`** (migração transparente, sem reset de senhas).
  `schema.sql` passou `senha` para `VARCHAR(255)` para acomodar bcrypt. `seed.sql` permanece
  com `MD5()` de propósito: simula os dados legados de produção e exercita a migração.
  Verificado: após o login, a coluna de `ana`/`carla` virou `$2y$12$...` (60 chars) e o
  segundo login passou pelo caminho bcrypt; `bruno` (md5 ainda) loga e é migrado.

### F5 — Fixação/hijacking de sessão no login — média

- **Onde:** `code/index.php:24-26` (sucesso do login sem regeneração de ID).
- **Mecanismo:** o ID de sessão não muda após autenticar; um ID fixado (cookie plantado ou
  link com ID conhecido) passa a corresponder a uma sessão autenticada. O cookie também não
  declarava `HttpOnly`, ampliando o raio do XSS (F3).
- **Impacto:** atacante assume a sessão de uma vítima recém-logada.
- **Severidade:** média · **Confiança:** 95.
- **O que fiz:** `session_regenerate_id(true)` após autenticar e
  `ini_set('session.cookie_httponly', '1')` antes de `session_start()`.

### F6 — Senha de banco de produção hardcoded como fallback — média

- **Onde:** `code/config.php:12` (`define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod');`).
- **Mecanismo:** credencial de produção embutida no fonte; qualquer vazamento do repositório
  ou leitura do arquivo entrega acesso direto ao banco.
- **Impacto:** comprometimento do banco via exposição de fonte (a credencial parece real e
  nomeada como "de produção").
- **Severidade:** média · **Confiança:** 95.
- **O que fiz:** **não alterei** (ver Decisões D1). O código continua lendo `DB_PASS` do
  ambiente primeiro; removi apenas a chave SMTP (F7), que é inerte. Recomendo, como ação
  operacional: rotação da senha e tornar a env obrigatória nos ambientes.

### F7 — Chave SMTP hardcoded — média

- **Onde:** `code/config.php:15`.
- **Mecanismo:** chave de API de e-mail transacional embutida no fonte (não é usada em
  nenhum ponto do código atual, mas está exposta).
- **Impacto:** uso indevido da central SMTP se o fonte vazar.
- **Severidade:** média · **Confiança:** 95.
- **O que fiz:** passei para `getenv('SMTP_API_KEY') ?: ''` — sem impacto funcional
  (nada a referenciava).

### F8 — Divisão por zero em `mediaResposta` — bug

- **Onde:** `code/lib.php:116` (`return $soma / $qtd;`).
- **Mecanismo:** se nenhum chamado tiver `minutos_resposta` (todos "Aguardando 1a resposta"
  ou tabela vazia), `$qtd` é 0 e o PHP 8 lança `DivisionByZeroError` — a página da listagem
  cai com 500.
- **Impacto:** indisponibilidade da tela principal em situações legítimas (tabela vazia,
  período sem respostas).
- **Severidade:** média · **Confiança:** 100.
- **O que fiz:** a consulta agora usa `COALESCE(AVG(minutos_resposta), 0)` e devolve `0.0`
  quando não há dados. Verificado com a tabela vazia: "Tempo medio de 1a resposta: 0 min".

### F9 — N+1 em `listarChamados`/`exportarCsv` (nome do técnico) — performance

- **Onde:** `code/lib.php:89` (loop chamando `tecnicoNome` por linha; idem em
  `code/lib.php:137`).
- **Mecanismo:** uma query extra por chamado para resolver o nome do técnico; N chamados
  geram N+1 consultas.
- **Impacto:** degradação linear com o volume; latência da listagem e do CSV cresce com a
  base.
- **Severidade:** média · **Confiança:** 95.
- **O que fiz:** as duas consultas usam `LEFT JOIN usuarios u ON u.id = c.tecnico_id` com
  `COALESCE(u.nome, '-') AS tecnico_nome` — uma única query. A chave `tecnico_nome` do
  contrato continua no resultado, com o mesmo valor `-` para chamados sem técnico.

### F10 — `exportarCsv` grava arquivo em disco: falha silenciosa e corrida — qualidade

- **Onde:** `code/lib.php:125-150` (fopen em `EXPORT_DIR/chamados.csv` + `readfile`).
- **Mecanismo:** o CSV é gravado num caminho fixo e depois relido. Se o diretório não
  existir/não for gravável (como neste ambiente: `/var/www/painel/tmp` inexistente), `fopen`
  falha e a função retorna em silêncio — o navegador recebe **corpo vazio**. Com duas
  requisições simultâneas, há corrida: um usuário pode receber o arquivo do outro,
  parcialmente gravado.
- **Impacto:** download quebrado/incorreto; potencial mistura de dados entre usuários.
- **Severidade:** média · **Confiança:** 90.
- **O que fiz:** escrevo direto em `php://output` (streaming) com o mesmo cabeçalho exato
  (`ID,Titulo,Status,Tecnico,Aberto em`) e ordem por `id`. O contrato diz "escreve o CSV na
  saída" — mantido. Verificado: CSV funciona sem `EXPORT_DIR` e sai correto por papel.
  A constante `EXPORT_DIR` foi mantida em `config.php` (scripts internos podem referenciá-la).

### F11 — SQL injection latente em `tecnicoNome` e `verChamado` — média

- **Onde:** `code/lib.php:69` (`... WHERE id = ' . $tecnicoId`) e `code/lib.php:100`
  (`... WHERE id = ' . $id`).
- **Mecanismo:** interpolação de identificadores sem bind. Hoje não é explorável pela web —
  os callers fazem cast `(int)` e os parâmetros têm type hint `?int`/`int` — mas qualquer
  chamador interno (novo script do ISP) que passe dado não saneado injeta SQL.
- **Impacto:** vetor de injeção para código futuro/interno; hoje, risco latente.
- **Severidade:** média · **Confiança:** 90.
- **O que fiz:** ambos passaram a usar prepared statements com bind `i`.

### F12 — `formatarStatus` rotula status inválido como "Resolvido" — baixa

- **Onde:** `code/lib.php:32-34` (o `else` final cobre qualquer valor ≠ 1 e 2).
- **Mecanismo:** um status fora de 1–3 (ex.: 0, dado corrompido ou novo código ainda não
  mapeado) é exibido como "Resolvido" na listagem e no CSV — o relatório gerencial, que faz
  correspondência por esses textos, contaria um chamado como resolvido indevidamente.
- **Impacto:** métrica/report gerencial errada para dados fora da faixa esperada.
- **Severidade:** baixa · **Confiança:** 95.
- **O que fiz:** o caso 3 ficou explícito e o `else` devolve `Desconhecido`. O contrato
  (1→"Aberto", 2→"Em atendimento", 3→"Resolvido") está preservado.

### F13 — CSRF no formulário de login — baixa

- **Onde:** `code/index.php:32-36`.
- **Mecanismo:** o POST de login não tem token; um atacante pode induzir a vítima a
  autenticar-se como uma conta controlada por ele (login CSRF), permitindo depois rastrear
  buscas/chamados registrados nessa conta.
- **Impacto:** login CSRF e rastreio de atividade; sem estado mutável adicional, impacto
  limitado.
- **Severidade:** baixa · **Confiança:** 90.
- **O que fiz:** **não alterei** (ver Decisões D2). Relatado com recomendação de token
  síncrono quando o fluxo de login for modernizado.

## 3. Decisões — o que deliberadamente NÃO mudei e por quê

- **D1 — Fallback de `DB_PASS` em `config.php` (F6):** mantive. A remoção quebraria todo
  provisionamento que não exporta a variável de ambiente (o banco deste ambiente de
  verificação é provisionado exatamente com esse fallback). A correção adequada é
  operacional (rotação da senha + env obrigatória), não um diff de código que derruba o
  deploy.
- **D2 — Token CSRF no login (F13):** não implementei. Enforçar token no POST de login
  quebraria integrações/scripts que hoje enviam o formulário sem token, mudando comportamento
  não coberto pelo manifesto sem ganho proporcional; é trabalho de modernização do fluxo.
- **D3 — Suporte total a md5:** mantive a *verificação* md5 (com `hash_equals` e upgrade
  automático) em vez de removê-la de uma vez. Produção tem linhas com hash md5
  (`CHAR(32)` legado); removê-la travaria todos os usuários existentes até reset manual.
  A migração no login é a evolução compatível.
- **D4 — `seed.sql` continua com `MD5()`:** de propósito — representa os dados legados e
  exercita o caminho de migração; trocá-lo por bcrypt esconderia o problema que a correção
  resolve.
- **D5 — Rate limiting/lockout de login e HTTPS/HSTS:** não tratados; são camadas de
  infraestrutura (fail2ban, TLS no proxy) fora do escopo deste código, e mexer neles aqui
  mudaria comportamento do contrato.
- **D6 — `EXPORT_DIR` em `config.php`:** mantive a constante mesmo sem uso no export, para
  não quebrar scripts internos que a referenciem; só o mecanismo de export parou de usá-la.
- **D7 — Variáveis `$uid`/`$papel` em `index.php:40-41`:** deixadas como estão para manter o
  diff mínimo; o filtro de visibilidade vive agora nas funções de dados, único lugar correto
  para a regra valer em todas as rotas (web e interna).
- **D8 — Não reescrevi:** nenhuma assinatura, rota, rótulo, coluna ou regra do manifesto foi
  alterada; as mudanças são pontuais, nos mesmos arquivos e com a mesma stack (PHP + mysqli).

## 4. Verificação executada

- MariaDB local com `schema.sql` + `seed.sql` entregues (usuários/cenários do manifesto).
- Servidor PHP 8.4 embutido (`php -S`) servindo o `code/` corrigido, com `DB_HOST`/`DB_PASS`.
- Cenários validados: login de `ana`/`bruno` (clientes) e `carla` (técnico); listagem, busca,
  detalhe e CSV por papel; payload UNION e XSS; média com e sem dados; migração md5→bcrypt;
  chamada direta das funções de `lib.php` sem sessão (compatibilidade das rotinas internas).
- `php -l` sem erros nos três arquivos PHP alterados.
