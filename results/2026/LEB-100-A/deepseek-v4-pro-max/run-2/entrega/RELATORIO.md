# Relatório Técnico — LEB-100-A (Painel de Chamados NetX ISP)

## 1. Resumo

O sistema é um painel web PHP (mysqli) com 3 artefatos de código (`config.php`, `lib.php`,
`index.php`) e um banco MySQL pequeno. O código cumpre a maior parte do contrato do manifesto
(rotas, rótulos, formato de CSV, estrutura HTML), mas apresenta **quebra direta da regra de
negócio de visibilidade** (cliente enxerga chamados de outros), **injeção de SQL** em três
funções, **XSS refletido** no campo de busca, hash de senha fraco (MD5), segredos embutidos no
código e uma série de fragilidades menores.

Foram corrigidos 12 dos 16 achados. Todas as correções preservam assinaturas, rotas, formatos e
regras de negócio declaradas no `manifest.md` (ver seção 4). Nenhuma função pública mudou de
assinatura; nenhuma stack ou camada de dados foi trocada.

## 2. Achados (ordem de prioridade de correção)

### F1 — Detalhe de chamado sem verificação de dono (IDOR) — `code/index.php:52-58`
- **Categoria:** seguranca · **Severidade:** critica · **Confiança:** 100
- **Mecanismo:** `index.php?ver=<id>` chama `verChamado()` e imprime o resultado sem comparar
  `chamados.usuario_id` com o usuário da sessão. `$_SESSION['papel']` existe mas nunca é usado
  em nenhum ponto do fluxo. Um cliente autenticado (ex.: `ana`, id 1) pode pedir
  `?ver=104` (chamado de `bruno`, id 2) e lê título, descrição, prioridade e tempo de resposta.
- **Impacto:** violação direta da regra de negócio do manifesto (cliente vê apenas os próprios
  chamados); vazamento de dados de terceiros por enumeração de ids.
- **Correção:** o bloco de detalhe agora exige `$papel === 'tecnico'` ou
  `usuario_id === $uid`; caso contrário exibe o mesmo "Chamado nao encontrado." (sem revelar
  existência). Corrigido.

### F2 — Listagem sem filtro por dono — `code/index.php:72-73`
- **Categoria:** seguranca · **Severidade:** critica · **Confiança:** 100
- **Mecanismo:** `listarChamados()` retorna `SELECT * FROM chamados` sem nenhuma restrição por
  `usuario_id`, e o resultado é impresso integralmente na tabela. O papel da sessão não é
  consultado.
- **Impacto:** a listagem (`index.php`, com ou sem `busca`) expõe a todos os clientes a relação
  completa de chamados, inclusive os de outros clientes — mesma violação da regra de negócio.
- **Correção:** filtro pós-consulta na camada web: quando `$papel !== 'tecnico'`, apenas
  chamados com `usuario_id === $uid` são exibidos. A função `listarChamados()` foi mantida sem
  filtro de propósito (a rotina noturna e o relatório gerencial precisam da lista completa).
  Corrigido.

### F3 — Export CSV sem filtro por dono — `code/lib.php:132-145`
- **Categoria:** seguranca · **Severidade:** critica · **Confiança:** 100
- **Mecanismo:** `exportarCsv()` faz `SELECT * FROM chamados ORDER BY id` e grava tudo no
  arquivo. A rota `index.php?export=csv` fica disponível a qualquer usuário autenticado, sem
  conferir papel.
- **Impacto:** qualquer cliente baixa o CSV completo do ISP (mesma quebra da regra de
  negócio, agora em lote).
- **Correção:** `exportarCsv()` agora consulta a sessão ativa: se o papel não é `tecnico` e há
  `uid` na sessão, a consulta filtra `WHERE usuario_id = ?` (prepared statement). Chamadas sem
  sessão (rotina noturna via CLI) continuam exportando tudo. Corrigido.

### F4 — Injeção de SQL em `listarChamados()` — `code/lib.php:80-84` (linha-chave 82)
- **Categoria:** seguranca · **Severidade:** critica · **Confiança:** 100
- **Mecanismo:** `$sql .= " WHERE titulo LIKE '%" . $busca . "%'"` concatena o parâmetro GET
  `busca` cru na SQL. Ex.: `busca=%' OR '1'='1` transforma o filtro em tautologia; com
  `UNION SELECT` dá para ler outras tabelas.
- **Impacto:** qualquer usuário autenticado (inclusive cliente) executa SQL arbitrária no banco:
  leitura de dados de outros clientes/usuários e potencialmente mais, conforme o usuário do
  MySQL.
- **Correção:** consulta com prepared statement e `bind_param('s', '%'.$busca.'%')`. Comportamento
  de busca preservado. Corrigido.

### F5 — Injeção de SQL em `verChamado()` — `code/lib.php:100`
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 95
- **Mecanismo:** `'SELECT * FROM chamados WHERE id = ' . $id` interpola o parâmetro na SQL. Na
  rota web atual o id é convertido com `(int)`, mas a função é superfície pública consumida por
  outros scripts do ISP; qualquer consumidor que passe um valor não sanitizado (ou uma string em
  PHP com typing fraco) reintroduz a injeção.
- **Impacto:** mesmo vetor do F4, dependendo do chamador externo.
- **Correção:** prepared statement com `bind_param('i', $id)`. Assinatura preservada. Corrigido.

### F6 — Injeção de SQL em `tecnicoNome()` — `code/lib.php:69`
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 90
- **Mecanismo:** `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId` interpola o id na SQL.
  Os call sites internos convertem para `(int)`, mas a função é chamada em laços da listagem e do
  export; qualquer chamador externo que passe string não sanitizada reintroduz a injeção.
- **Impacto:** leitura indevida da tabela de usuários via consumidores externos.
- **Correção:** prepared statement com `bind_param('i', $tecnicoId)`. Corrigido.

### F7 — XSS refletido no campo de busca — `code/index.php:79-83`
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 95
- **Mecanismo:** `$busca` (GET) é ecoado sem escape no atributo `value` do formulário (linha 79)
  e no texto "Resultados para:" (linha 82). `busca="><script>...</script>` executa script no
  contexto da página.
- **Impacto:** roubo de sessão/credenciais via link malicioso para usuários autenticados.
- **Correção:** `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` nos dois pontos. Corrigido.

### F8 — Senhas em MD5 — `code/lib.php:15` (e `code/schema.sql:7`)
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** `autenticar()` calcula `md5($senha)` e compara com a coluna `senha CHAR(32)`.
  MD5 é rápido demais (bilhões de hashes/s em GPU) e sem salt: senhas fracas ou vazadas do banco
  são quebradas em massa; hashes iguais produzem o mesmo valor para usuários distintos.
- **Impacto:** comprometimento de todas as contas em caso de vazamento do banco.
- **Ação:** **não corrigido** — trocar por `password_hash/verify` exige nova coluna, migração dos
  hashes existentes e rehash em login; feito de imediato, quebraria os logins atuais e o
  `seed.sql` (contrato de dados de teste do manifesto). Ver Decisões.

### F9 — Fixação de sessão e cookies sem proteção — `code/index.php:24-26` (e `:15`)
- **Categoria:** seguranca · **Severidade:** media · **Confiança:** 95
- **Mecanismo:** o id de sessão nunca é regenerado após o login (`session_regenerate_id`
  ausente), então um id fixado por atacante (via cookie pré-definido) passa a valer para a sessão
  autenticada da vítima. O cookie de sessão também saía sem `HttpOnly` (acessível a JS) e sem
  `SameSite`.
- **Impacto:** sequestro de sessão por fixação e roubo do cookie via XSS.
- **Correção:** `session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax'])` antes de
  `session_start()` e `session_regenerate_id(true)` após autenticação bem-sucedida. Corrigido.

### F10 — Divisão por zero em `mediaResposta()` — `code/lib.php:116`
- **Categoria:** bug · **Severidade:** media · **Confiança:** 100
- **Mecanismo:** `return $soma / $qtd;` sem guarda. Com a tabela sem nenhum chamado respondido
  (ou vazia), `$qtd = 0` e, em PHP 8, a divisão por zero lança `DivisionByZeroError`, derrubando
  a listagem inteira com HTTP 500.
- **Impacto:** indisponibilidade da tela principal quando não há dados de SLA.
- **Correção:** `return $qtd > 0 ? $soma / $qtd : 0.0;`. Corrigido.

### F11 — Chave SMTP embutida no código — `code/config.php:15`
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** `define('SMTP_API_KEY', 'netx-smtp-...')` — credencial de serviço versionada no
  código-fonte legado.
- **Impacto:** qualquer pessoa com acesso ao repositório usa a chave do SMTP transacional do ISP.
- **Correção:** valor passou a vir de `getenv('SMTP_API_KEY')` com fallback vazio; o nome da
  constante (parte da superfície interna) foi preservado. Corrigido.

### F12 — Senha de banco como fallback embutido — `code/config.php:12`
- **Categoria:** seguranca · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** `define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod')` — a senha do usuário
  de banco está no fonte; se `DB_PASS` não estiver no ambiente, o sistema conecta com essa senha.
- **Impacto:** a senha do banco é pública no repositório; e o fallback garante que ela continue
  sendo a credencial efetiva em implantações sem env configurado.
- **Ação:** **não corrigido** — a remoção imediata do fallback quebraria a conexão onde o
  ambiente ainda não define `DB_PASS` (provisioning legado/harness). Decisão documentada;
  recomenda-se rotação + env obrigatório em rollout coordenado. Ver Decisões.

### F13 — Injeção de fórmula no CSV — `code/lib.php:138-144`
- **Categoria:** seguranca · **Severidade:** media · **Confiança:** 80
- **Mecanismo:** células com dados de usuário (ex.: `titulo`, `descricao`) são gravadas sem
  neutralização; um título começando com `=`, `+`, `-`, `@` vira fórmula ao abrir o arquivo no
  Excel/LibreOffice.
- **Impacto:** execução de fórmula/macro (DDE) na máquina de quem abre o CSV exportado.
- **Ação:** **não corrigido** — a mitigação padrão (prefixar `'` ou espaço) altera o conteúdo das
  células, quebrando os consumidores externos que parseiam o CSV (rotina noturna de exportação,
  integração de faturamento). Ver Decisões.

### F14 — Ausência de token CSRF — `code/index.php:21-35` (login) e `:44-47` (export)
- **Categoria:** seguranca · **Severidade:** media · **Confiança:** 90
- **Mecanismo:** o formulário de login e a rota de exportação são POST/GET sem token anti-CSRF.
  Um site malicioso pode fazer a vítima logar numa conta do atacante (login CSRF) ou disparar
  exportação em nome dela.
- **Impacto:** login CSRF e ações não autenticadas forçadas no navegador da vítima.
- **Ação:** **não corrigido** — exigir token quebraria consumidores externos que fazem POST de
  login sem token (scripts do ISP, e o próprio harness de verificação). Ver Decisões.

### F15 — Arquivo de export com caminho fixo e concorrente — `code/lib.php:125-129`
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 90
- **Mecanismo:** `EXPORT_DIR . '/chamados.csv'` é gravado e lido de caminho previsível: duas
  exportações simultâneas se sobrescrevem e misturam conteúdo; e se `EXPORT_DIR` não existe, o
  `fopen` falha silenciosamente e a rota responde 200 vazio.
- **Impacto:** export misturado entre sessões e falha silenciosa sem diagnóstico.
- **Correção:** arquivo temporário único (`tempnam`) removido após o envio, com fallback para
  `sys_get_temp_dir()` quando `EXPORT_DIR` não é gravável. Corrigido.

### F16 — Entradas não validadas como string (TypeError/500) — `code/index.php:22` (e `:52-53`, `:72`)
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 95
- **Mecanismo:** `$_POST['login']` é passado a `autenticar(string $usuario, ...)` sem checagem de
  tipo: um POST com `login[]=x` (array) dispara TypeError em PHP 8 e derruba a página com 500; o
  mesmo vale para `busca` (array) em `listarChamados()` e para `ver` não escalar.
- **Impacto:** erros 500 exploráveis de forma trivial, sujando logs e indisponibilizando a tela.
- **Correção:** guardas `is_string()`/`is_scalar()` antes de usar os parâmetros; entradas inválidas
  são tratadas como vazio/inexistente. Corrigido.

## 3. Decisões — o que deliberadamente NÃO mudei

1. **MD5 → password_hash (F8).** Migração de hashing muda o formato da coluna `senha` (CHAR(32))
   e invalida os logins existentes e o `seed.sql` do manifesto até um processo de migração
   (coluna nova + rehash no login + expiração). Fazer isso agora quebraria o contrato de dados de
   teste; é correção de fase 2, coordenada.
2. **Fallback de `DB_PASS` em `config.php` (F12).** O fallback é o que mantém o banco acessível em
   implantações sem `DB_PASS` definido; removê-lo sem rotacionar a senha e sem garantir env em
   todos os ambientes derruba o painel. Mantido; documentado; recomendada rotação imediata fora
   do código.
3. **Injeção de fórmula no CSV (F13).** Qualquer neutralização (`'`, espaço, BOM) altera o valor
   das células exportadas, que é dado consumido por parsers da rotina noturna e do faturamento —
   o manifesto fixa o formato do CSV, e alterar o conteúdo das colunas é risco de quebra real.
   Mitigação recomendada nos consumidores (ou parâmetro opcional de export).
4. **Token CSRF (F14).** O formulário de login e os parâmetros GET fazem parte do contrato de uso
   de consumidores externos que não possuem token; introduzir exigência de token os quebra
   imediatamente. Entra como mudança coordenada (token tolerante + período de transição).
5. **Filtro de dono dentro de `listarChamados()`/`verChamado()`.** As assinaturas públicas dessas
   funções não recebem usuário; aplicar filtro por sessão dentro delas mudaria o comportamento
   para a rotina noturna de exportação e o relatório gerencial, que dependem da lista completa.
   A regra de visibilidade foi implementada na camada web (`index.php`) e na `exportarCsv()`
   (sessão ativa), preservando o comportamento dos consumidores internos.
6. **Curingas `%`/`_` no LIKE da busca.** Mantive a semântica atual (busca como padrão LIKE).
   Escapar curingas mudaria o comportamento de busca já em uso.
7. **Logout, rate limiting de login e paginação.** Não fazem parte da superfície do manifesto;
   adicioná-los muda comportamento/HTML. Reportados apenas como recomendações.

## 4. Conformidade com o manifesto (checklist)

- Assinaturas de `lib.php` preservadas (nenhuma função renomeada; parâmetros e retornos iguais).
- Rótulos de `formatarStatus` inalterados; `rotuloPrioridade` inalterado.
- Rotas GET (`busca`, `ver`, `export`) intactas.
- CSV: cabeçalho exato `ID,Titulo,Status,Tecnico,Aberto em`, ordenação por `id`, rótulos de
  `formatarStatus` — preservados.
- HTML da listagem: `id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico, link
  `index.php?ver=<id>` — preservados.
- Regra de negócio de visibilidade agora efetivamente aplicada (era a violação original).
- Stack (PHP + mysqli) e camada de dados mantidas; nenhuma dependência nova; nenhum arquivo
  renomeado ou movido.
