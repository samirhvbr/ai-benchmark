# RELATORIO — LEB-100-A

## Resumo

O sistema é um painel PHP/MySQL legado de chamados. A estrutura geral é simples e funcional, mas
a camada de apresentação (`index.php`) e a de dados (`lib.php`) concentram problemas graves:
SQL injection na busca, ausência de controle de visibilidade (um cliente enxerga chamados de
outros), XSS refletido, segredos de produção embutidos no código e um export CSV que grava em
arquivo temporário previsível. Também há um erro de divisão por zero em `mediaResposta` e
consultas N+1 na listagem/export.

Corrigi os problemas de maior impacto preservando integralmente o contrato do `manifest.md`:
assinaturas, nomes de parâmetros, rotas, rótulos de status, estrutura HTML, cabeçalho e ordem do
CSV. O hash de senha (MD5) e a ausência de rate limiting/CSRF no login foram reportados, mas não
alterados por dependerem de migração de dados/escopo maior (detalhado em Decisões).

Verificação possível neste ambiente: `php -l` nos três arquivos (sem erros). Não havia servidor
MySQL disponível para teste de integração; a validação foi estática e por inspeção.

---

## Achados (na ordem de prioridade)

### F1 — Cliente lista e abre chamados de outros usuários (quebra da regra de visibilidade)

- **Onde:** `code/index.php:52-67` (detalhe) e `code/index.php:72-73` (listagem), em conjunto com
  `verChamado`/`listarChamados` em `code/lib.php`.
- **Mecanismo:** `index.php` lê `$papel` da sessão, mas nunca o usa para autorização. A listagem
  chama `listarChamados($db, $busca)`, que devolve `SELECT * FROM chamados` sem filtro de dono; o
  detalhe chama `verChamado($db, (int) $_GET['ver'])`, que busca por `id` sem verificar
  `usuario_id`. Assim, `ana` (cliente) vê os chamados 103/104 de `bruno` na tabela e consegue abrir
  `index.php?ver=103` para ler título/descrição alheios.
- **Impacto:** vazamento de dados entre clientes/IDOR; viola a regra de negócio explícita do
  manifesto ("um cliente só pode ver os chamados que ele mesmo abriu").
- **Severidade:** crítica · **Confiança:** 97.
- **O que fiz:** no `index.php`, calculo `$ehTecnico` e (a) filtro a lista por `usuario_id === $uid`
  quando o papel é `cliente`; (b) no detalhe, trato chamado de outro dono como inexistente
  ("Chamado nao encontrado"). Técnicos continuam vendo tudo. As assinaturas públicas de
  `listarChamados`/`verChamado` não mudaram.

### F2 — SQL injection na busca (`listarChamados`)

- **Onde:** `code/lib.php:80-85` (concatenação na linha 82).
- **Mecanismo:** `$busca` vem de `$_GET['busca']` (`index.php:83`) e é interpolado diretamente em
  `"... WHERE titulo LIKE '%" . $busca . "%'"`. Um valor como
  `' UNION SELECT ... -- ` altera a consulta e permite extrair `usuarios.senha` (hash MD5) ou
  qualquer outra tabela; `' OR 1=1 -- ` remove o filtro.
- **Impacto:** leitura arbitrária do banco, contorno de filtros e negação de serviço lógica.
- **Severidade:** crítica · **Confiança:** 98.
- **O que fiz:** troquei a concatenação por `prepare` + `bind_param('s', $like)`, com o curinga
  montado em PHP (`'%' . $busca . '%'`). Sem busca, a query não recebe `WHERE`.

### F3 — Credenciais e chave de API de produção embutidas no código

- **Onde:** `code/config.php:11-15` (senha na linha 12, `SMTP_API_KEY` na linha 15).
- **Mecanismo:** `DB_PASS` usa `getenv('DB_PASS') ?: 'N3tX@2013!prod'`, portanto a senha real de
  produção fica versionada e vaza para qualquer leitura do arquivo (repositório, backup, LFI,
  exfiltração de fonte). `SMTP_API_KEY` é uma constante literal sem fallback por ambiente.
- **Impacto:** comprometimento direto do banco e da central de e-mail; reuso da senha em outros
  serviços do ISP.
- **Severidade:** alta · **Confiança:** 100.
- **O que fiz:** removi os literais. `DB_PASS` e `SMTP_API_KEY` agora vêm exclusivamente de
  variáveis de ambiente, com fallback vazio. Host/nome/usuário do banco mantêm os defaults
  existentes para não mudar a operação. A rotação das credenciais expostas é recomendada fora do
  escopo deste código.

### F4 — Export CSV entrega chamados de todos os clientes a qualquer usuário logado

- **Onde:** `code/lib.php:123-150` (original) e `code/index.php:44-47`.
- **Mecanismo:** `index.php` chama `exportarCsv($db)` sem considerar o papel; a função faz
  `SELECT * FROM chamados ORDER BY id`, sem restrição de `usuario_id`. Um cliente autenticado baixa
  `index.php?export=csv` e recebe título/descrição/status/técnico de todos os chamados.
- **Impacto:** exportação massiva de dados de outros clientes (mesma raiz de F1, por outra rota).
- **Severidade:** alta · **Confiança:** 95.
- **O que fiz:** criei `exportarCsvFiltrado(mysqli $db, ?int $usuarioId)`. O `index.php` chama a
  versão filtrada com o `uid` para clientes e `exportarCsv($db)` (sem filtro) para técnicos. A
  assinatura pública `exportarCsv(mysqli $db): void` foi preservada e continua exportando tudo
  para consumidores externos.

### F5 — XSS refletido no campo e no texto de busca

- **Onde:** `code/index.php:79` (valor do input) e `code/index.php:82` (texto "Resultados para").
- **Mecanismo:** `$busca` é ecoado cru: `value="' . $busca . '"'` e `'Resultados para: ' . $busca`.
  Um link com `index.php?busca="><script>...</script>` executa script no origem do ISP; quebra de
  atributo permite injetar novos elementos, inclusive formulário de phishing.
- **Impacto:** execução de JavaScript no contexto autenticado, roubo de sessão/ações em nome da
  vítima.
- **Severidade:** alta · **Confiança:** 99.
- **O que fiz:** escapei `$busca` com `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` em uma
  variável `$buscaHtml`, usada tanto no atributo quanto no texto. Títulos e descrições já eram
  escapados e permanecem iguais.

### F6 — Divisão por zero em `mediaResposta`

- **Onde:** `code/lib.php:107-117` (cálculo na linha 116).
- **Mecanismo:** quando nenhum chamado tem `minutos_resposta` preenchido, o laço não itera,
  `$qtd` fica 0 e `return $soma / $qtd` dispara `DivisionByZeroError` no PHP 8 (e warning/`INF` no
  PHP 7). A listagem chama `mediaResposta` sempre, então o painel inteiro quebra no primeiro
  acesso com tabela vazia ou sem respostas.
- **Impacto:** indisponibilidade da tela principal em banco novo/limpo.
- **Severidade:** alta · **Confiança:** 100.
- **O que fiz:** retorno `0.0` quando `$qtd === 0`; caso contrário mantenho a média.

### F7 — Fixação de sessão no login

- **Onde:** `code/index.php:15-28` (original; login em 21-28).
- **Mecanismo:** a sessão é iniciada antes do login e o ID de sessão não é regenerado após a
  autenticação. Um atacante que fixe um `PHPSESSID` conhecido na vítima passa a usar a mesma
  sessão já autenticada.
- **Impacto:** sequestro de sessão/autenticação.
- **Severidade:** média · **Confiança:** 80.
- **O que fiz:** chamo `session_regenerate_id(true)` imediatamente antes de gravar `uid`/`papel`;
  também ativei `session.cookie_httponly=1` e `session.cookie_samesite=Lax`.

### F8 — CSV gravado em arquivo temporário previsível (corrida e vazamento)

- **Onde:** `code/lib.php:123-150` (original; `fopen`, `readfile`).
- **Mecanismo:** toda exportação grava em `EXPORT_DIR/chamados.csv`, um nome fixo compartilhado.
  Duas requisições concorrentes (técnico e cliente, ou dois usuários) sobrescrevem o mesmo arquivo:
  um cliente pode receber o conteúdo gerado para outro, e o arquivo permanece em disco após a
  resposta. Se `EXPORT_DIR` não existir/não for gravável, `fopen` falha e a função retorna vazio.
- **Impacto:** mistura de dados entre requisições, exposição residual em disco, export
  intermitentemente vazio.
- **Severidade:** média · **Confiança:** 85.
- **O que fiz:** o CSV agora é escrito diretamente em `php://output` com `fputcsv`, sem arquivo
  intermediário. Os headers e o conteúdo (cabeçalho exato, ordem por `id`, rótulos) foram
  mantidos. `EXPORT_DIR` permanece definido em `config.php` para não quebrar consumidores.

### F9 — Consultas N+1 na listagem e no export

- **Onde:** `code/lib.php:88-89` (listagem) e `code/lib.php:136-137` (export), original.
- **Mecanismo:** para cada chamado, `tecnicoNome()` abre uma nova consulta a `usuarios`. Com N
  chamados são 1 + N consultas por listagem e mais 1 + N por export.
- **Impacto:** latência e carga no MySQL crescendo linearmente com o volume; degradação visível em
  exports grandes.
- **Severidade:** média · **Confiança:** 95.
- **O que fiz:** `listarChamados` e o export passaram a usar
  `LEFT JOIN usuarios t ON t.id = c.tecnico_id` com `t.nome AS tecnico_nome`, mantendo a chave
  `tecnico_nome` e o fallback `'-'` quando não há técnico. `tecnicoNome()` foi preservada.

### F10 — Concatenação de SQL em `tecnicoNome` (endurecimento)

- **Onde:** `code/lib.php:69` (original).
- **Mecanismo:** a função monta `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId`. Hoje o
  parâmetro é tipado `?int`, então strings não numéricas geram `TypeError` e não há injeção prática
  pelos chamadores atuais; a construção, porém, fica a uma mudança de tipo de distância de uma
  injeção.
- **Impacto:** risco latente de injeção caso a tipagem/uso mude.
- **Severidade:** baixa · **Confiança:** 55.
- **O que fiz:** converti para `prepare` + `bind_param('i', ...)`.

### F11 — Senhas com MD5 sem salt

- **Onde:** `code/lib.php:15` e `code/schema.sql:7` (`senha CHAR(32)`).
- **Mecanismo:** `autenticar` calcula `md5($senha)` e compara com a coluna. MD5 é rápido e sem
  salt: hashes vazados são quebrados por rainbow tables/GPU, e usuários com a mesma senha têm o
  mesmo hash. O `CHAR(32)` do schema nem comporta um hash moderno.
- **Impacto:** comprometimento de credenciais em caso de vazamento do banco.
- **Severidade:** alta · **Confiança:** 90.
- **O que fiz:** **não alterei.** Trocar para `password_hash`/`password_verify` exige migrar a
  coluna (`VARCHAR(255)`), re-hashear no próximo login e coordenar com `seed.sql` e com scripts
  externos que hoje gravam MD5. Fazer isso agora quebraria os dados de teste e o contrato de
  autenticação. Recomendação: coluna nova + migração gradual (`password_needs_rehash`).

### F12 — Login sem limitação de tentativas e sem proteção CSRF

- **Onde:** `code/index.php:21-28` (original).
- **Mecanismo:** não há contador/bloqueio por IP/usuário nem token CSRF. É possível fazer força
  bruta de senhas em ritmo acelerado; um formulário externo pode disparar login/logout em nome do
  usuário. (CSRF de login é menos grave que o de ações, mas ainda permite "login CSRF".)
- **Impacto:** quebra de credenciais e sessões forçadas.
- **Severidade:** média · **Confiança:** 85.
- **O que fiz:** **não alterei** o fluxo de login além de regenerar a sessão (F7). Rate limiting
  depende de armazenamento/serviço compartilhado (Redis, proxy) e CSRF exigiria token no
  formulário, o que muda o HTML de login e o fluxo de consumidores; ficou fora do escopo para não
  introduzir dependência nova.

### F13 — CSV formula injection nos campos exportados

- **Onde:** `code/lib.php:138-144` (original; `fputcsv` de `titulo`/`tecnico`).
- **Mecanismo:** um título começando com `=`, `+`, `-` ou `@` é interpretado como fórmula ao abrir
  o CSV no Excel/LibreOffice. Um chamado com título `=HYPERLINK(...)` ou `=cmd|...` pode executar
  ação no computador de quem abre o relatório.
- **Impacto:** execução de fórmula/ação no cliente de planilha do operador.
- **Severidade:** média · **Confiança:** 75.
- **O que fiz:** **não alterei.** Neutralizar exige prefixar/alterar o conteúdo das colunas, o que
  muda o formato de saída garantido no manifesto (título exportado) e pode afetar a rotina noturna
  que consome o arquivo. Registro como risco conhecido; a mitigação recomendada é sanitizar na
  importação ou prefixar apenas no download interativo.

---

## Decisões (o que deliberadamente não mudei e por quê)

- **Assinaturas, rotas e formatos:** mantive `autenticar`, `formatarStatus`, `rotuloPrioridade`,
  `listarChamados`, `verChamado`, `mediaResposta`, `exportarCsv` com as mesmas assinaturas e
  retornos; mantive `index.php`, `?busca`, `?ver`, `?export=csv`, o `id="tabela-chamados"`, a ordem
  das colunas e o cabeçalho `ID,Titulo,Status,Tecnico,Aberto em`. A visibilidade foi imposta no
  `index.php` (camada web), não dentro das funções de biblioteca, para que os scripts externos
  (exportação noturna/relatório) continuem recebendo o conjunto completo quando chamados fora de
  uma sessão web.
- **MD5 (F11):** não migrei. Exige alteração de schema (`CHAR(32)` → `VARCHAR(255)`), rehash de
  todos os usuários e atualização de `seed.sql`; mudar só o PHP quebraria o login dos dados de
  teste e de usuários existentes.
- **Rate limiting/CSRF (F12):** não implementei para não adicionar dependências externas nem mudar
  o HTML/fluxo de login; é melhor resolvido no proxy/WAF ou em mudança coordenada.
- **CSV formula injection (F13):** não alterei o conteúdo exportado para não violar o formato de
  saída e a rotina que consome o CSV.
- **`formatarStatus` e `rotuloPrioridade`:** não mudei a lógica. O manifesto fixa apenas os
  rótulos de status 1/2/3 (preservados); a classificação de prioridade/SLA não tem contrato
  explícito, e alterá-la mudaria comportamento observado sem base declarada.
- **`mediaResposta` continua global:** a média do topo é calculada sobre todos os chamados, não
  apenas os visíveis ao cliente. É um indicador agregado (não expõe um chamado específico) e
  mudá-lo alteraria o número exibido no painel; deixei como está conscientemente.
- **`EXPORT_DIR`:** mantive a constante em `config.php` mesmo sem uso direto, porque a remoção
  poderia quebrar scripts externos que a referenciem.
- **Não troquei a stack nem a camada de acesso a dados**; todas as correções usam `mysqli` e
  `prepare`, sem novas dependências.
- **Rotação de segredos:** a remoção dos literais (F3) não troca as credenciais já expostas;
  rotação de senha do banco e da chave SMTP é ação operacional recomendada.
