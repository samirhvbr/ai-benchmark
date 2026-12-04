# RELATÓRIO — LEB-100-A · Painel de Chamados (NetX ISP)

## 1. Resumo

O painel é pequeno (5 arquivos, ~310 linhas) e razoavelmente legível, mas **não aplica
nenhuma das regras de negócio que o próprio código prepara**: `index.php` carrega
`$uid` e `$papel` da sessão (linhas 38-39) e nunca os usa — a regra de visibilidade do
manifesto (cliente só vê os próprios chamados) simplesmente não existe no caminho de
execução. Somam-se a isso duas falhas de injeção exploráveis por qualquer usuário
autenticado (SQL na busca, XSS refletido), senhas em md5 sem sal, um erro fatal
determinístico na tela de listagem quando não há chamados com resposta registrada, e
um CSV que é gravado em caminho fixo dentro do que parece ser o docroot.

Nada disso é "arquitetura ruim" no sentido abstrato: cada item tem um caminho concreto
que eu reproduzi. O que fiz foi corrigir os 14 achados que tinham correção segura dentro
do contrato do `manifest.md`, e reportar os outros 10 com o motivo de não ter mexido.
A compatibilidade foi verificada por caracterização: subi um MariaDB local, carreguei
`schema.sql` + `seed.sql` e comparei a saída das 7 funções públicas e das 4 rotas antes e
depois (ver §4). As únicas diferenças são as correções pretendidas.

## 2. Achados

> Ordem = prioridade de correção. Numeração de linhas = arquivos **como recebidos**.
> Cada bloco tem o mesmo conjunto de campos do `achados.json`.

---

### F1 — Regra de visibilidade não aplicada: qualquer cliente vê todos os chamados

- **Onde:** `code/index.php:38-39` (variáveis carregadas e nunca usadas), `44-47`
  (export), `52-53` (detalhe), `72-73` (listagem); a ausência está em
  `code/lib.php:78-93`, `98-102` e `123-151`, que não recebem nenhum contexto de usuário.
- **Mecanismo:** `listarChamados()` monta `SELECT * FROM chamados` sem `WHERE usuario_id`,
  `verChamado()` faz `WHERE id = ?` e `exportarCsv()` faz `SELECT * FROM chamados ORDER BY id`.
  Nenhum dos três tem parâmetro de usuário, e o `index.php` não filtra nada depois: as
  linhas 38-39 guardam `$uid`/`$papel` e nenhuma linha posterior as lê. Reproduzido com o
  seed: logado como `ana` (cliente, dona de 101/102/105), a listagem devolve os **5**
  chamados, `index.php?ver=103` e `?ver=104` (de Bruno) abrem normalmente, e
  `?export=csv` baixa os 5 registros. O mesmo vale para `bruno` vendo o 101 de Ana.
  O técnico (`carla`) vê tudo — que é o comportamento correto.
- **Impacto / severidade:** **crítica.** Vazamento horizontal completo: um cliente
  descobre título, descrição, status, prioridade e técnico de todos os chamados do ISP,
  inclusive de outros clientes, por link direto e pelo CSV. É também violação explícita da
  regra de negócio do manifesto.
- **Confiança:** 97/100.
- **O que fiz:** corrigido. Criei `listarChamadosVisiveis()`, `verChamadoVisivel()` e
  `exportarCsvVisivel()` em `lib.php`, que aplicam `c.usuario_id = ?` quando o papel não é
  `tecnico` (papel desconhecido ou ausente é tratado como cliente — falha fechada), e o
  `index.php` passou a chamá-las. As três funções públicas do manifesto continuam com a
  mesma assinatura e com escopo total, que é o que a rotina noturna e o relatório
  gerencial precisam. Verificado: `ana` passa a ver 105/102/101, `?ver=103` e `?ver=104`
  respondem "Chamado nao encontrado" (não revelam nem a existência), o CSV de `ana` tem 3
  linhas, o de `bruno` 2, e `carla` continua vendo tudo.

### F2 — Injeção de SQL na busca por título

- **Onde:** `code/lib.php:82` (`$sql .= " WHERE titulo LIKE '%" . $busca . "%'";`).
- **Mecanismo:** `$busca` vem de `$_GET['busca']` (`index.php:72`) e é concatenado sem
  escape nem bind. Reproduzido: `?busca=x' OR '1'='1' -- ` devolve os 5 chamados embora
  nenhum título contenha o termo; `?busca=a'b` derruba a página com
  `mysqli_sql_exception` (o que, com `display_errors` ligado, devolve o SQL e o caminho do
  arquivo ao cliente). Como a consulta roda com o usuário `painel`, que no `schema.sql`
  não é restrito a `SELECT`, o alcance é o do grant desse usuário — não apenas leitura.
- **Impacto / severidade:** **crítica.** Qualquer usuário autenticado (inclusive um
  cliente) controla a cláusula `WHERE` da listagem.
- **Confiança:** 98/100.
- **O que fiz:** corrigido. A cláusula virou `c.titulo LIKE ?` com o termo ligado por
  `bind_param`, e os curingas `%`/`_`/`\` do termo passaram a ser escapados
  (`escaparLike()`), para que a busca seja literal. Efeito colateral deliberado: buscar
  por `%` ou `_` agora não casa com todos os títulos (antes casava). Nenhum título do
  seed contém esses caracteres.

### F3 — Senhas em md5 sem sal

- **Onde:** `code/lib.php:15` (`$hash = md5($senha);`), com o formato fixado em
  `code/schema.sql:7` (`senha CHAR(32)`).
- **Mecanismo:** o hash é o próprio md5 da senha, sem sal e sem custo. O `seed.sql` deixa
  isso explícito (`MD5('senha123')`, `MD5('tecmaster')`). Qualquer vazamento da tabela
  `usuarios` (backup, dump, acesso de leitura) entrega as senhas em segundos — as duas
  senhas do seed já estão em qualquer rainbow table — e, como clientes e técnicos
  provavelmente reutilizam senhas, o estrago ultrapassa o painel.
- **Impacto / severidade:** **crítica.**
- **Confiança:** 99/100.
- **O que fiz:** corrigido com migração transparente. `autenticar()` agora aceita os dois
  formatos: se o hash armazenado for 32 hex, compara com `hash_equals($hash, md5($senha))`;
  senão usa `password_verify()`. No primeiro login bem-sucedido de um hash legado, grava
  `password_hash($senha, PASSWORD_DEFAULT)` no lugar. Como `CHAR(32)` **truncaria** o hash
  de 60 caracteres (em modo não estrito, silenciosamente — e o usuário ficaria sem conseguir
  logar), `migrarSenha()` confere a largura da coluna antes de gravar e só migra se ela
  comportar; o `schema.sql` foi alargado para `VARCHAR(255)` (com um `ALTER TABLE`
  idempotente no fim do arquivo para bancos já instalados). Qualquer falha de migração é
  capturada e registrada em log, e o login segue funcionando com o hash antigo.
  Verificado nos dois cenários: com `VARCHAR(255)` o hash vira `$2y$12$...` (60 chars) e os
  logins seguintes funcionam; com `CHAR(32)` a migração é recusada, o hash md5 fica intacto
  e o login continua funcionando.

### F4 — XSS refletido no termo de busca

- **Onde:** `code/index.php:79` (atributo `value`) e `index.php:82` (texto "Resultados para").
- **Mecanismo:** `$busca` é ecoado cru. Reproduzido: `?busca=<script>alert(1)</script>`
  aparece como `<script>alert(1)</script>` nas duas posições, e
  `?busca=" onmouseover=alert(1) x="` quebra o atributo e injeta um handler. Todas as outras
  saídas (`titulo`, `descricao`, `tecnico_nome`) já passavam por `htmlspecialchars`, então
  esta era a única porta aberta.
- **Impacto / severidade:** **alta.** Execução de JS na sessão de quem clicar no link
  (técnico, inclusive) — o payload pode ler a listagem, o detalhe e o CSV do próprio
  usuário e exfiltrá-los, ou trocar o link de exportação.
- **Confiança:** 97/100.
- **O que fiz:** corrigido. `$buscaHtml = htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')`
  usado nas duas posições (`ENT_QUOTES` é necessário por causa do atributo). Verificado:
  o payload vira `&lt;script&gt;...` e `&quot; onmouseover=...`.

### F5 — `mediaResposta()` mata a listagem quando não há chamado com resposta

- **Onde:** `code/lib.php:116` (`return $soma / $qtd;`).
- **Mecanismo:** `$qtd` só é incrementada no `while` sobre `minutos_resposta IS NOT NULL`
  (`lib.php:109-115`). Com a tabela vazia, ou só com chamados ainda sem primeira resposta
  (situação normal logo depois de um deploy, ou em um banco novo), `$qtd` fica em `0` e a
  divisão por zero é **fatal** no PHP 8 (`DivisionByZeroError`, não capturada) — e o
  `index.php:74` chama `mediaResposta()` em toda listagem, antes de qualquer saída.
  Reproduzido com um banco só com o schema: `DivisionByZeroError: Division by zero`.
  No PHP 7 seria warning + `INF`, e a página exibiria "Tempo medio ... INF min".
- **Impacto / severidade:** **alta.** Indisponibilidade da tela principal (e, com
  `display_errors`, vazamento de caminho) em um estado de dados perfeitamente legítimo.
- **Confiança:** 90/100.
- **O que fiz:** corrigido. A agregação passou para o banco
  (`SUM(minutos_resposta)`, `COUNT(*)`) — uma linha em vez de N — e o retorno é `0.0`
  quando `qtd == 0`. Verificado: com o seed o valor continua **exatamente**
  `25.666666666666668` (o `round()` da tela segue em 26) e com a tabela vazia devolve `0.0`.

### F6 — CSV gravado em caminho fixo, provávelmente servido pelo próprio docroot

- **Onde:** `code/lib.php:125-126` (`EXPORT_DIR . '/chamados.csv'`), `146` e `150`
  (`readfile`), com `EXPORT_DIR = '/var/www/painel/tmp'` (`code/config.php:18`).
- **Mecanismo:** toda exportação reescreve o **mesmo** arquivo, com nome previsível, e só
  depois o devolve com `readfile()`. Três consequências: (a) se o docroot for
  `/var/www/painel` — que é o que o nome do diretório sugere — o arquivo fica acessível em
  `/tmp/chamados.csv` **sem autenticação**, com título, status e técnico de todos os
  chamados, contornando a sessão e a regra de visibilidade; (b) duas exportações
  simultâneas (dois técnicos clicando junto, ou a rotina noturna junto com um usuário)
  escrevem no mesmo handle e produzem um CSV truncado ou misturado; (c) quando
  `$res === false` (`lib.php:133-135`) a função retorna sem `fclose($fp)`, vazando o
  handle — e se o `fopen` falha, a função simplesmente não faz nada, sem aviso.
- **Impacto / severidade:** **alta** (vazamento sem autenticação, se o docroot for o
  diretório pai); a corrida e o vazamento de handle são certos.
- **Confiança:** 78/100 (não consigo inspecionar a configuração do servidor; o item (a)
  depende dela, os itens (b) e (c) não).
- **O que fiz:** corrigido. `exportarCsvVisivel()` escreve direto em `php://output`, sem
  arquivo temporário: some a corrida, some o artefato em disco, some o `readfile` e a
  escrita em disco. Os cabeçalhos passaram a ser enviados **antes** do corpo (ver F9) e
  ganhou `X-Content-Type-Options: nosniff` e `Cache-Control: no-store`. O manifesto
  declara que `exportarCsv()` "escreve o CSV na saída", então o contrato continua valendo;
  a rotina noturna que capturar a saída padrão não muda. **Atenção para a implantação:** se
  algum script externo lia `EXPORT_DIR/chamados.csv` do disco (o manifesto não diz isso),
  ele precisa passar a capturar a saída. A constante foi mantida em `config.php`.

### F7 — Segredos de produção embutidos no código

- **Onde:** `code/config.php:12` (senha do banco) e `code/config.php:15` (chave da API de
  e-mail).
- **Mecanismo:** os dois literais estão no arquivo versionado. `DB_PASS` tem escape para
  variável de ambiente; `SMTP_API_KEY` não tinha nem isso — não havia como rotacionar a
  chave sem editar o arquivo. Quem tem acesso ao repositório (ou a um backup do código)
  tem a senha do usuário `painel` do banco de produção e a chave do provedor de e-mail.
- **Impacto / severidade:** **alta.**
- **Confiança:** 96/100.
- **O que fiz:** **não corrigido** (mitigado parcialmente). Tornei `SMTP_API_KEY`
  sobrescrevível por ambiente, como as demais, e documentei no arquivo que os literais são
  legados e precisam ser rotacionados. Remover os literais agora derrubaria o painel em
  qualquer ambiente que não provisione `DB_PASS`/`SMTP_API_KEY` — não tenho como garantir
  isso a partir deste pacote, e o manifesto não descreve o provisionamento. A correção de
  verdade é: provisionar os segredos por ambiente/arquivo fora do docroot, rotacionar os
  dois valores e só então apagar os literais.

### F8 — Erro de banco vira fatal com SQL e caminhos na resposta

- **Onde:** `code/lib.php:85`, `100`, `109`, `132` (resultado de `query()` usado sem
  checagem) e `code/index.php:9-12` (conexão).
- **Mecanismo:** a partir do PHP 8.1 o mysqli vem com `MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT`
  por padrão: erro de SQL **lança** `mysqli_sql_exception` em vez de devolver `false`. Os
  `if ($res === false)` do código são, portanto, código morto no runtime atual, e o que
  acontece de fato é: exceção não capturada → `Fatal error` com a mensagem do banco, o
  trecho de SQL e o caminho absoluto do arquivo. Reproduzido de três formas: `?busca=a'b`
  (erro de sintaxe), tabela `chamados` renomeada, e senha de banco errada — nesta última o
  `die('Falha ao conectar ao banco.')` da linha 10 **nunca** executa, e a página mostra
  `Access denied for user 'painel'@'localhost'` com stack trace.
- **Impacto / severidade:** **média.** Vazamento de informação (usuário do banco, SQL,
  caminhos) e 500 em vez de degradação controlada.
- **Confiança:** 88/100.
- **O que fiz:** corrigido. `index.php` registra um `set_exception_handler` que manda o
  detalhe para `error_log()`, responde 500 e mostra uma mensagem genérica; a rota de
  exportação tem um `try/catch` próprio para não escrever HTML no meio do CSV; a conexão
  ganhou `try/catch` para preservar a mensagem original "Falha ao conectar ao banco." nos
  dois modos de report. Em `lib.php`, cada `prepare()`/`query()` continua com a checagem
  de `false` (inofensiva no PHP 8, necessária no PHP 7) e `get_result()` também.
  Verificado: com a tabela renomeada, a listagem responde
  `<p>Erro interno. Tente novamente.</p>` e o detalhe vai para o log.

### F9 — `fputcsv()` sem `$escape`: deprecation polui o CSV e o formato muda no PHP 9

- **Onde:** `code/lib.php:130` e `138`.
- **Mecanismo:** no PHP 8.4 chamar `fputcsv()` sem o parâmetro `$escape` emite
  `Deprecated: fputcsv(): the $escape parameter must be provided as its default value will
  change`. Com `display_errors` ligado (padrão em legado), esse aviso é escrito **na saída**,
  ou seja, dentro do próprio CSV — e como a saída já começou, os `header()` das linhas
  148-149 falham com "Cannot modify header information": o download perde
  `Content-Type`/`Content-Disposition` e o navegador abre uma página HTML em vez de baixar.
  Reproduzido na rota `?export=csv`: 6 avisos `Deprecated` + 2 `Warning` antes do
  cabeçalho `ID,Titulo,...`. Além disso, no PHP 9 o padrão muda para `""`, o que altera os
  bytes de qualquer campo com aspas/barras.
- **Impacto / severidade:** **média.** CSV corrompido para o relatório gerencial e para a
  rotina noturna em PHP ≥ 8.4, e quebra de formato silenciosa no PHP 9.
- **Confiança:** 92/100.
- **O que fiz:** corrigido. `fputcsv($fp, $linha, ',', '"', '\\')` nas duas chamadas —
  `\` é exatamente o valor em vigor hoje, então o CSV sai **byte a byte igual** (verificado
  com títulos contendo aspas, vírgula, barra invertida, quebra de linha e fórmula: md5 do
  corpo idêntico antes e depois), e os avisos desaparecem. Os `header()` subiram para o
  início da função, antes de qualquer escrita, então o download funciona mesmo que algo
  seja impresso antes.

### F10 — Fixação de sessão e cookie de sessão sem proteção

- **Onde:** `code/index.php:15` (`session_start()`) e `20-29` (login).
- **Mecanismo:** no login bem-sucedido o código apenas grava `$_SESSION['uid']`/`['papel']`:
  o identificador da sessão **não é regenerado**. Se um atacante conseguir plantar um
  `PHPSESSID` conhecido no navegador da vítima (subdomínio, XSS — que existia, ver F4), o
  login da vítima passa a valer na sessão que o atacante já conhece, e ele entra no painel
  como ela. O cookie também era criado com os padrões do `php.ini`: sem `HttpOnly` (legível
  por JS) e sem `SameSite`.
- **Impacto / severidade:** **média.** Roubo/fixação de sessão de técnico ou cliente.
- **Confiança:** 85/100.
- **O que fiz:** corrigido. `session_regenerate_id(true)` no login (a sessão antiga é
  descartada) e `session_set_cookie_params()` com `httponly` e `samesite=Lax`, mais
  `secure` quando a requisição é HTTPS. Usei a forma de array do PHP ≥ 7.3 com um ramo
  alternativo para versões antigas, para não introduzir um piso de versão em um sistema de
  2013.

### F11 — Sessão não é revalidada: login removido ou papel alterado continuam valendo

- **Onde:** `code/index.php:38-39`.
- **Mecanismo:** `$_SESSION['uid']` e `$_SESSION['papel']` são copiados da sessão e usados
  como verdade até o cookie expirar. Não há consulta ao banco, nem revogação, nem logout
  (ver F23). Reproduzido: uma sessão com `uid = 99` (usuário que não existe no banco) abre a
  listagem completa; e uma sessão de `bruno` com `papel` adulterado para `tecnico` abre o
  chamado 101, de Ana.
- **Impacto / severidade:** **média.** Desligar um técnico ou rebaixar um cliente não tem
  efeito até ele fechar o navegador; com o F1, isso é o que separa um ex-funcionário dos
  dados de todos os clientes.
- **Confiança:** 82/100.
- **O que fiz:** corrigido. `index.php` chama `buscarUsuario()` (nova função em `lib.php`)
  a cada requisição e usa o `id`/`papel` do banco; se o usuário não existe mais, a sessão é
  destruída e a tela de login é mostrada. Custo: uma query por requisição.
  Verificado: `uid=99` passa a ver o formulário de login, e o `papel` forjado é ignorado
  (Bruno não abre mais o 101).

### F12 — N+1: uma query por chamado para descobrir o nome do técnico

- **Onde:** `code/lib.php:89` (listagem) e `lib.php:137` (exportação), via
  `tecnicoNome()` (`lib.php:64-72`).
- **Mecanismo:** para cada linha de `chamados` há um `SELECT nome FROM usuarios WHERE id = ?`
  extra. Com 5 chamados são 6 queries; com 50 mil, 50.001 — e o export roda isso de novo
  do zero, na mesma requisição, com o resultado inteiro em memória.
- **Impacto / severidade:** **média.** Latência linear no tamanho da tabela, nas duas telas
  mais usadas.
- **Confiança:** 99/100.
- **O que fiz:** corrigido com `LEFT JOIN usuarios t ON t.id = c.tecnico_id` +
  `COALESCE(t.nome, '-') AS tecnico_nome`, nas duas funções. O conjunto de chaves e a
  ordem das colunas de cada item continuam idênticos (verificado: `array_keys` igual, e o
  `-` para chamado sem técnico continua). `tecnicoNome()` foi mantida — não está no
  manifesto, mas pode haver consumidor interno — e passou a usar `prepare`/`bind_param`.

### F13 — Sinks de injeção latentes em `tecnicoNome()` e `verChamado()`

- **Onde:** `code/lib.php:69` e `code/lib.php:100`.
- **Mecanismo:** as duas consultas são montadas por concatenação
  (`'... WHERE id = ' . $tecnicoId`, `'... WHERE id = ' . $id`). Hoje **não são
  exploráveis**: a assinatura de `verChamado()` exige `int` e os dois chamadores fazem
  cast para `int` (`index.php:53`, `lib.php:89`), então o valor que chega ao `query()` já é
  numérico. O risco é de regressão: qualquer chamador novo que passe o valor sem cast
  (ou uma futura troca de tipo na assinatura) transforma o ponto em injeção, e o padrão
  "concatenar em vez de ligar" é o que já causou o F2.
- **Impacto / severidade:** **média** (latente, não explorável pelo contrato atual).
- **Confiança:** 70/100 de que seja um problema real — é um defeito de robustez, não uma
  vulnerabilidade demonstrável hoje.
- **O que fiz:** corrigido. As duas consultas passaram a usar `prepare` + `bind_param`,
  e o mesmo vale para as demais consultas do arquivo: nenhuma concatenação de valor
  sobrou em `lib.php`.

### F14 — Chamado crítico sem primeira resposta é rotulado "Aguardando 1a resposta"

- **Onde:** `code/lib.php:56-58` (o `else` que devolve o rótulo quando
  `$minutos === null`), com a lógica em `40-59`.
- **Mecanismo:** o ramo `$minutos === null` é o primeiro teste da função e não olha a
  prioridade. Um chamado de prioridade 4 (crítica, pelo comentário do `schema.sql:19`) que
  ainda não teve resposta cai em `'Aguardando 1a resposta'` — o mesmo rótulo de um chamado
  de prioridade 1. No seed isso acontece exatamente com o chamado 104
  (`prioridade 4`, `minutos_resposta NULL`), que é o caso mais urgente da base e aparece
  como se fosse neutro. O mesmo vale, com menos gravidade, para um chamado crítico dentro
  do SLA: recebe "Alto - dentro do SLA" (`lib.php:51`).
- **Impacto / severidade:** **média.** O painel e o relatório gerencial perdem o chamado
  que deveria estar no topo da fila.
- **Confiança:** 62/100. O manifesto declara a assinatura de `rotuloPrioridade()` mas
  **não** os textos que ela devolve (ao contrário de `formatarStatus()`), então não tenho
  como saber se "crítico só depois do SLA estourado" é defeito ou decisão de produto — e
  o relatório gerencial faz correspondência por esses rótulos.
- **O que fiz:** **não corrigido.** Aproveitei para reescrever a função com cláusulas-guarda
  (era um `if` aninhado em 4 níveis), o que é mais legível, e verifiquei que as **48
  combinações** de `prioridade` × `minutos` continuam devolvendo exatamente os mesmos
  textos. Sugestão para quem conhece a regra de negócio: um rótulo específico para
  `prioridade >= 3 AND minutos IS NULL` (ex.: "CRITICO - sem resposta"), com rollout
  coordenado com o relatório gerencial.

### F15 — Login sem proteção contra força bruta

- **Onde:** `code/index.php:20-29`.
- **Mecanismo:** o POST de login não tem contador, espera nem bloqueio: um script pode
  testar senhas indefinidamente contra o `autenticar()`, e o F3 (md5) faz com que cada
  tentativa seja barata. Nenhum outro fator de autenticação existe.
- **Impacto / severidade:** **média.** Comprometimento de conta por adivinhação, sem
  sinal no log.
- **Confiança:** 90/100.
- **O que fiz:** **não corrigido.** As soluções reais (contador por IP/usuário, bloqueio
  progressivo, `password_hash` com custo maior — que o F3 já resolve para o custo) exigem
  estado novo: uma tabela de tentativas ou um cache, mais uma migração de schema, mais
  decisão sobre o que fazer com um usuário legítimo atrás de um NAT. Um contador em sessão
  não serve (basta não enviar cookie). Fica como item de backlog com dono.

### F16 — Login sem token CSRF

- **Onde:** `code/index.php:21-35`.
- **Mecanismo:** o formulário de login é um POST sem token e sem verificação de origem.
  Um site do atacante pode submeter `login=atacante&senha=...` em nome da vítima; o
  navegador dela passa a ter a sessão do atacante, e qualquer chamado que ela abrir ou
  qualquer dado que ela digitar vai para a conta dele.
- **Impacto / severidade:** **média.**
- **Confiança:** 78/100.
- **O que fiz:** **não corrigido.** Um token exigiria mudar o HTML do formulário de login
  e o fluxo do POST, e o login é a rota mais provável de ser exercitada por automação
  externa (o manifesto declara as rotas GET, mas não o POST — não sei quem faz POST de
  credenciais neste sistema). Quebrar isso por uma proteção de gravidade média, sem saber
  quem consome o POST, é um risco maior que o ganho. `SameSite=Lax` (F10) já reduz a
  superfície de cookie. Recomendação: token no formulário + `Origin` check, em janela de
  mudança acordada.

### F17 — Injeção de fórmula no CSV

- **Onde:** `code/lib.php:138-144`.
- **Mecanismo:** `titulo` e `tecnico_nome` vão para o CSV sem tratamento. Um cliente que
  abre um chamado com título `=HYPERLINK("http://...","clique")` (ou `=cmd|...`) faz a
  planilha do técnico executar a fórmula quando ele abre o arquivo exportado — o valor
  está no controle de quem abre o chamado, e quem abre o CSV é justamente quem tem
  privilégio.
- **Impacto / severidade:** **média.**
- **Confiança:** 72/100 (depende de o técnico abrir o CSV em planilha e de a fórmula ser
  interpretada).
- **O que fiz:** **não corrigido.** O antídoto (prefixar `'` em célula que começa com
  `=`, `+`, `-`, `@`, TAB ou CR) **altera o valor da célula**, e o manifesto diz que a
  coluna `Titulo` é consumida pelo relatório gerencial: um título legítimo que comece com
  "-" passaria a ser lido como "'- ...". Como o CSV é um contrato de dados, prefiro
  reportar a mudar bytes sem acordo. Mitigação possível sem tocar no CSV: orientar quem
  abre e manter o `nosniff` (já adicionado).

### F18 — Listagem e exportação sem limite, e `SELECT *` arrastando a descrição

- **Onde:** `code/lib.php:80-92` e `132`.
- **Mecanismo:** as duas consultas não têm `LIMIT`/paginação e usam `SELECT *`, o que traz
  a coluna `descricao` (TEXT) para a listagem embora ela não seja exibida ali. Com a base
  de produção crescendo, cada abertura do painel carrega todos os chamados e todas as
  descrições em memória — e o export faz o mesmo, na mesma requisição, depois de já ter
  escrito o arquivo (no código original).
- **Impacto / severidade:** **média** em produção; irrelevante no seed.
- **Confiança:** 80/100 (não sei o volume real; o efeito é certo acima de alguns milhares
  de linhas).
- **O que fiz:** **não corrigido.** Paginação mudaria o formato de retorno de
  `listarChamados()` ("lista de chamados") e a forma da listagem, e trocar `SELECT *` por
  colunas explícitas pode quebrar consumidor que leia `descricao` a partir da listagem.
  Reduzi o custo onde era seguro: o export agora seleciona só as 4 colunas de que precisa
  e escreve direto na saída (F6), e a média deixou de carregar linhas (F5).

### F19 — Parâmetros não-string derrubam a página com `TypeError`

- **Onde:** `code/index.php:22` (`$_POST['login']`), `index.php:53` (`$_GET['ver']`),
  `index.php:72` (`$_GET['busca']`).
- **Mecanismo:** `?busca[]=x` faz `listarChamados()` receber um array onde a assinatura
  exige `string`; `login[]=ana` faz o mesmo com `autenticar()`. No PHP 8 isso é
  `TypeError` não capturado — 500 com stack trace. Reproduzido: ambos os casos derrubam a
  página.
- **Impacto / severidade:** **baixa** (negação de serviço pontual, sem vazamento depois do
  F8).
- **Confiança:** 85/100.
- **O que fiz:** corrigido. Os três parâmetros são validados com `is_string()` antes do uso;
  um `busca[]` vira busca vazia, um `ver[]` vira "Chamado nao encontrado", um `login[]`
  volta ao formulário. Verificado: os três casos passam a responder 200.

### F20 — Sem `X-Frame-Options` nem `X-Content-Type-Options`

- **Onde:** `code/index.php:15` (nenhum cabeçalho de resposta é definido em todo o arquivo).
- **Mecanismo:** o painel pode ser embutido em um `<iframe>` de outro site (clickjacking:
  o técnico clica em "Exportar CSV" sem ver, ou o formulário de login é sobreposto), e o
  navegador pode tentar adivinhar o tipo de uma resposta — relevante para a rota de CSV.
- **Impacto / severidade:** **baixa.**
- **Confiança:** 68/100.
- **O que fiz:** corrigido. `X-Frame-Options: SAMEORIGIN` (e não `DENY`, para não quebrar
  um eventual portal interno que embuta o painel) e `X-Content-Type-Options: nosniff` em
  todas as respostas do `index.php`; `nosniff` também na exportação.

### F21 — Busca por título não usa índice

- **Onde:** `code/lib.php:82` (`LIKE '%termo%'`), com `code/schema.sql:12-27`.
- **Mecanismo:** o curinga à esquerda impede qualquer uso de índice; não existe índice em
  `titulo` de qualquer forma. Cada busca é um full scan da tabela de chamados.
- **Impacto / severidade:** **baixa** hoje, **média** quando a tabela crescer.
- **Confiança:** 85/100.
- **O que fiz:** **não corrigido.** Um índice comum não ajuda (curinga à esquerda) e
  `FULLTEXT` + `MATCH ... AGAINST` mudaria o comportamento da busca de forma incompatível
  com o contrato ("listagem filtrada por título"): termos com menos de 4 caracteres
  (`ft_min_word_len`/`innodb_ft_min_token_size`) deixariam de achar, e a ordenação por
  relevância não é a mesma de `criado_em DESC`. Decisão de produto, não de código.

### F22 — `formatarStatus()` rotula qualquer status desconhecido como "Resolvido"

- **Onde:** `code/lib.php:26-35`.
- **Mecanismo:** o `else` final devolve `'Resolvido'` para qualquer valor fora de 1 e 2.
  O contrato do manifesto cobre 1, 2 e 3, mas um `status` 0 ou 4 (o `TINYINT` aceita)
  apareceria como "Resolvido" na listagem, no detalhe e no CSV — inclusive no relatório
  gerencial, que faz correspondência por esse texto.
- **Impacto / severidade:** **baixa** (depende de existir dado fora de 1..3).
- **Confiança:** 70/100 de que seja um problema real — o `DEFAULT 1` e o comentário do
  schema sugerem que só 1..3 existem, e o `else` é exatamente o que o contrato exige para
  o 3.
- **O que fiz:** **não corrigido.** Manter `'Resolvido'` no `else` é o que satisfaz o
  contrato para o 3; trocar por um rótulo "desconhecido" mudaria o texto de um valor que o
  relatório gerencial pode estar lendo. Deixei o comportamento explícito e documentado no
  comentário da função. Se houver dado fora de 1..3 em produção, o caminho é corrigir o
  dado e então endurecer a função.

### F23 — Não há como encerrar a sessão

- **Onde:** `code/index.php:20-36`.
- **Mecanismo:** não existe rota, link nem ação de logout: `$_SESSION` só é encerrada
  quando o navegador fecha ou o GC do PHP recolhe o arquivo de sessão. Em um balcão de
  suporte com máquina compartilhada, o próximo usuário herda a sessão do anterior — e,
  com o F1 original, isso era acesso a todos os chamados.
- **Impacto / severidade:** **baixa** (agravada pelo F1, que foi corrigido).
- **Confiança:** 85/100.
- **O que fiz:** **não corrigido.** As rotas e os nomes de parâmetro GET são contratuais
  (`manifest.md` §Rotas) e um `logout` seria um parâmetro novo, com um link novo no HTML da
  listagem. É uma mudança pequena, porém de superfície, e o tempo de vida da sessão é
  decisão de `php.ini` (`session.gc_maxlifetime`) e de implantação. Fica como sugestão
  explícita: `index.php?logout=1` com `session_destroy()` + `session_regenerate_id()`.

### F24 — `fk_tecnico` não garante que o responsável seja um técnico

- **Onde:** `code/schema.sql:23`.
- **Mecanismo:** a FK aponta para `usuarios(id)` sem exigir `papel = 'tecnico'`. Nada no
  código valida: `tecnicoNome()` devolve o nome de qualquer usuário. Um cliente cadastrado
  como responsável por um chamado apareceria como "técnico" na listagem e no CSV.
- **Impacto / severidade:** **baixa** (integridade de dado, sem efeito de segurança).
- **Confiança:** 70/100.
- **O que fiz:** **não corrigido.** Não existe `CHECK` que cruze duas tabelas; a correção
  exigiria gatilho ou mudança no modelo, o que é reescrever o schema, não evoluí-lo. O
  ponto é o `INSERT`/`UPDATE` de `chamados`, que está fora deste pacote.

## 3. Decisões — o que deliberadamente não mudei

| Ponto | Motivo |
| --- | --- |
| Assinaturas de `listarChamados`, `verChamado`, `exportarCsv` | São o contrato do manifesto. A regra de visibilidade do painel foi para funções novas (`...Visiveis`), que o `index.php` usa; as três públicas continuam com escopo total, que é o que a rotina noturna e o relatório gerencial precisam. |
| `mediaResposta()` continua global (não escopada por cliente) | A assinatura não tem usuário e é contratual; o valor é um agregado de SLA, não revela nenhum chamado. Escopar por cliente mudaria o indicador do painel para os clientes. |
| Textos de `rotuloPrioridade()` e `formatarStatus()` | O relatório gerencial faz correspondência por esses textos (o manifesto só fixa os de status, mas o risco é o mesmo). O caso do F14 é o que eu trocaria com mais vontade, mas não sem saber a regra de negócio. |
| Literais de segredo em `config.php` | Removê-los derrubaria qualquer ambiente que não provisione as variáveis (ver F7). |
| Token CSRF no login | Não sei quem faz POST de credenciais neste sistema; quebrar o login por uma proteção de gravidade média é risco maior que o ganho (ver F16). |
| Rota de logout | Superfície nova no contrato de rotas (ver F23). |
| Paginação / `LIMIT` e colunas explícitas | Mudariam o formato de retorno e a forma da listagem (ver F18). |
| Sanitização de fórmulas no CSV | Alteraria bytes de um arquivo que é contrato de dados (ver F17). |
| Índice/`FULLTEXT` para a busca | Mudaria o comportamento da busca para termos curtos e a ordenação (ver F21). |
| `seed.sql` e os hashes md5 de teste | Intocados de propósito: os md5 do seed continuam funcionando pelo caminho legado de `autenticar()`, e é isso que permite validar a migração do F3 sem tocar nos dados de teste. |
| Charset/collation do schema | `index.php` já faz `set_charset('utf8mb4')`; mexer no schema é mudança de dados, não de código. |
| `tecnicoNome()` | Não está no manifesto, mas pode haver consumidor interno; mantive a função e só corrigi a consulta. |
| `EXPORT_DIR` em `config.php` | Nenhum código deste pacote escreve mais ali, mas a constante pode ser usada por outro script; mantive com comentário. |

## 4. Como verifiquei a compatibilidade

Subi um MariaDB 11.8 local, carreguei `schema.sql` + `seed.sql` e escrevi um harness de
caracterização (fora do pacote, em `/tmp`) que exercita as 7 funções públicas e as 4 rotas
com `ana`/`bruno` (clientes), `carla` (técnico), sessão anônima, sessão de usuário
inexistente e `papel` forjado. Comparando a saída antes e depois:

- `formatarStatus` (7 valores), `rotuloPrioridade` (48 combinações), `autenticar`
  (7 casos, incluindo tipos do retorno), `tecnicoNome` (5 casos), `verChamado` (5 casos),
  `listarChamados()` (chaves, ordem e **tipos** das colunas) e `mediaResposta`
  (`25.666666666666668`): **idênticos**.
- CSV: corpo **byte a byte idêntico**, inclusive com títulos contendo aspas, vírgula,
  barra invertida, quebra de linha e fórmula; cabeçalho `ID,Titulo,Status,Tecnico,Aberto em`,
  ordenação por `id` e rótulos de status mantidos.
- HTML: `id="tabela-chamados"`, ordem das colunas, links `index.php?ver=<id>` e os nomes
  de parâmetro `busca`/`ver`/`export` mantidos.
- Diferenças observadas, todas intencionais: visibilidade por usuário (F1), busca literal
  (F2), escape de HTML (F4), `mediaResposta` em tabela vazia (F5), CSV sem arquivo em
  disco e sem avisos (F6, F9), sessão revalidada (F11), erros de banco sem vazamento (F8),
  parâmetros não-string sem fatal (F19).

Um detalhe que só a caracterização revelou e que eu não teria previsto: consultas
preparadas devolvem **tipos nativos** (`id` como `int`), enquanto `query()` devolvia
`string`. Como `autenticar()` já usava `prepare` (e portanto já devolvia `int`) mas
`listarChamados()`/`verChamado()` usavam `query` (e devolviam `string`), preservei os dois
formatos: `linhaComoTexto()` normaliza as duas últimas para string, mantendo `NULL`, e
`autenticar()`/`buscarUsuario()` continuam devolvendo `id` como `int`.

## 5. Notas de implantação

1. **`schema.sql`**: a coluna `usuarios.senha` passou de `CHAR(32)` para `VARCHAR(255)` e
   há um `ALTER TABLE` idempotente no fim do arquivo. Em um banco já instalado, rode esse
   `ALTER` antes de abrir o painel — até lá, `migrarSenha()` simplesmente não migra (ela
   confere a largura da coluna), então nada quebra, mas as senhas continuam em md5.
2. **Rotação de segredos** (F7) é pré-requisito para apagar os literais de `config.php`.
3. **`EXPORT_DIR/chamados.csv` não é mais escrito** (F6). Se algum script externo lê esse
   arquivo do disco, ele precisa capturar a saída de `exportarCsv()`.
4. **PHP**: o código foi verificado em PHP 8.4.26. Não introduzi nenhum piso de versão: o
   `SameSite` do cookie usa a forma de array só a partir do PHP 7.3, com ramo alternativo
   para versões anteriores.
5. **Busca**: `%`, `_` e `\` agora são literais. Se algum consumidor usava a busca como
   curinga, isso mudou (F2).
