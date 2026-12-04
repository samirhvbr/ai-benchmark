# RELATÓRIO — LEB-100-A

## Resumo

O sistema é um painel PHP/mysqli pequeno, mas concentra falhas sérias: injeção de SQL na
busca, ausência total da regra de visibilidade (cliente via chamados de outros clientes),
XSS refletido na busca, senhas em MD5 e credenciais de produção embutidas no código. Também
há um defeito de contrato no cabeçalho do CSV (o `fputcsv` coloca aspas em `"Aberto em"`),
divisão por zero na média quando não há respostas e consultas N+1 na listagem/export.

Corrigi os pontos de segurança e os bugs objetivos preservando as assinaturas públicas, as
rotas, os rótulos, a estrutura HTML e a stack mysqli. Validei com PHP 8.4 (lint), com uma
instância MariaDB local usando `schema.sql`/`seed.sql` e com o servidor embutido do PHP
(login, listagem, detalhe, busca e CSV, inclusive tentativas de injeção e IDOR).

## Achados

### F1 — Injeção de SQL na busca (`listarChamados`) — crítica, confiança 99

- **Onde:** `code/lib.php:82` (função `listarChamados`, recebendo `$_GET['busca']` em
  `code/index.php:73`).
- **Mecanismo:** o termo é concatenado diretamente em
  `" WHERE titulo LIKE '%" . $busca . "%'"`. O valor chega sem tratamento de
  `index.php?busca=`. Um payload como `' OR '1'='1` altera a cláusula; um `UNION SELECT`
  permite ler outras tabelas (por exemplo `usuarios.senha`, ainda em MD5).
- **Impacto:** leitura arbitrária do banco, contorno de filtros e exposição de credenciais.
- **O que fiz:** passei a usar *prepared statement* com `LIKE ?` e o termo como parâmetro
  (`lib.php:131-164`). Testei `' OR '1'='1` e `UNION` — retornam 0 linhas, sem vazar dados.

### F2 — Listagem ignora a regra de visibilidade — crítica, confiança 98

- **Onde:** `code/lib.php:80-84`, chamada em `code/index.php:73`.
- **Mecanismo:** a consulta é `SELECT * FROM chamados` sem nenhum predicado por
  `usuario_id`. A sessão guarda apenas `uid`/`papel`; nada é aplicado na listagem. Assim,
  a cliente `ana` vê os chamados do `bruno` (e vice-versa).
- **Impacto:** vazamento entre clientes — viola diretamente a regra de negócio do
  `manifest.md` ("um cliente só pode ver os chamados que ele mesmo abriu").
- **O que fiz:** adicionei `clienteSessaoId()` (lê a sessão sem mudar assinaturas) e, quando
  o papel é `cliente`, filtro `c.usuario_id = <id da sessão>`. Técnico e execução sem sessão
  (scripts internos/CLI) continuam vendo tudo. Validado: ana vê 101/102/105; bruno 103/104;
  técnico vê 5.

### F3 — IDOR no detalhe do chamado (`verChamado`) — crítica, confiança 98

- **Onde:** `code/lib.php:100`, rota em `code/index.php:52-53`.
- **Mecanismo:** `verChamado(mysqli, int $id)` busca por `id` apenas. `index.php?ver=<id>`
  converte o GET e entrega qualquer chamado a qualquer usuário autenticado; não há checagem
  de dono.
- **Impacto:** um cliente lê título, descrição e status de chamados de outros clientes por
  enumeração de IDs (101–105 no seed).
- **O que fiz:** a função agora inclui `AND usuario_id = ?` quando a sessão é de cliente.
  Para chamado alheio retorna `null` e a tela mostra "Chamado nao encontrado", sem revelar
  existência. Técnico continua vendo qualquer um.

### F4 — Exportação CSV entrega todos os chamados a qualquer perfil — alta, confiança 97

- **Onde:** `code/lib.php:132`, rota em `code/index.php:44-47`.
- **Mecanismo:** `exportarCsv` faz `SELECT * FROM chamados ORDER BY id` sem filtro; qualquer
  sessão autenticada (inclusive cliente) acessa `index.php?export=csv` e baixa a base
  inteira.
- **Impacto:** vazamento massivo e trivial de todos os chamados, complementando F2/F3.
- **O que fiz:** aplico o mesmo filtro de visibilidade no export; cliente exporta somente os
  próprios chamados, técnico exporta todos. O cabeçalho e a ordenação por `id` foram
  mantidos. Validado: CSV da ana tem 3 linhas; da carla, 5.

### F5 — XSS refletido no termo de busca — alta, confiança 98

- **Onde:** `code/index.php:79` (atributo `value`) e `code/index.php:82` (texto).
- **Mecanismo:** `$busca` é ecoado cru em `value="..."` e em `<p>Resultados para: ...</p>`.
  Um `busca="><script>...</script>` fecha o atributo e injeta script; o texto também é
  interpretado como HTML.
- **Impacto:** execução de script no contexto do painel (phishing, ações em nome da vítima);
  `HttpOnly` não existia antes da correção.
- **O que fiz:** escape com `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` em ambos os
  pontos e também nos demais campos exibidos, mantendo a estrutura HTML. Testado via HTTP:
  o payload aparece como `&lt;script&gt;...`.

### F6 — Senhas em MD5 sem sal — alta, confiança 99

- **Onde:** `code/lib.php:15`; coluna em `code/schema.sql:6`.
- **Mecanismo:** `md5($senha)` é rápido, sem sal, e comparado direto no SQL. Vazamento do
  banco permite *rainbow tables*/força bruta barata: `md5('senha123')` é público.
- **Impacto:** comprometimento de credenciais dos clientes/técnicos e reuso em outros
  sistemas.
- **O que fiz:** `autenticar` passou a verificar `password_hash`/`password_verify` e a manter
  compatibilidade com MD5 legado; em login bem-sucedido com hash antigo, regrava o hash com
  `password_hash` (bcrypt). Para não quebrar bancos antigos, o rehash só ocorre se a coluna
  comportar o novo hash (`SHOW COLUMNS`); `schema.sql` foi ampliado para `VARCHAR(255)`.
  `seed.sql` permanece com MD5 de propósito, exercitando a migração. Validado: login antigo
  funciona e o hash vira bcrypt de 60 caracteres.

### F7 — Credenciais de produção e chave de e-mail embutidas — alta, confiança 99

- **Onde:** `code/config.php:12` (senha do banco) e `code/config.php:15` (SMTP API key).
- **Mecanismo:** segredos literais no repositório. Quem obtém o código (vazamento, backup,
  ex-funcionário) obtém acesso ao banco de produção e à central de e-mail.
- **Impacto:** acesso direto ao banco e envio de e-mail em nome do ISP.
- **O que fiz:** removi os literais; `DB_PASS` e `SMTP_API_KEY` vêm exclusivamente de
  variáveis de ambiente (string vazia se ausentes). Host/nome/usuário e `EXPORT_DIR`
  continuam com padrões não secretos por compatibilidade.

### F8 — CSV gravado em arquivo fixo e compartilhado — média, confiança 95

- **Onde:** `code/lib.php:125-126` (gravação) e `:150` (`readfile`).
- **Mecanismo:** cada exportação sobrescreve `/var/www/painel/tmp/chamados.csv` com `w`.
  Requisições concorrentes truncam/sobrescrevem o download umas das outras (corrida), e o
  arquivo com todos os chamados permanece no disco, potencialmente sob a raiz web.
- **Impacto:** respostas corrompidas, arquivo residual com dados sensíveis e vetor de
  *symlink*/permissão.
- **O que fiz:** o CSV é transmitido direto para `php://output`, sem arquivo temporário; os
  headers só são enviados se ainda não houve saída (`headers_sent`). O conteúdo e o nome do
  download não mudaram.

### F9 — Divisão por zero em `mediaResposta` — média, confiança 99

- **Onde:** `code/lib.php:116`.
- **Mecanismo:** `return $soma / $qtd;` com `$qtd == 0` quando nenhum chamado tem
  `minutos_resposta`. Em PHP 8 isso lança `DivisionByZeroError` e derruba a listagem.
- **Impacto:** indisponibilidade do painel em base nova ou sem respostas registradas.
- **O que fiz:** troquei o laço por `AVG(minutos_resposta)` e retorno `0.0` quando não há
  linhas/nulo. O tipo de retorno `float` foi preservado. Testado com a tabela vazia em
  transação: retorna `0.0`.

### F10 — Cabeçalho do CSV não é o exato do contrato — média, confiança 99

- **Onde:** `code/lib.php:130`.
- **Mecanismo:** `fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'])` coloca
  aspas no último campo por conter espaço, produzindo `...,Tecnico,"Aberto em"`. O
  `manifest.md` exige exatamente `ID,Titulo,Status,Tecnico,Aberto em`, consumido por
  rotinas de exportação.
- **Impacto:** quebra de contrato/quebra de parsers que comparam o cabeçalho literalmente.
- **O que fiz:** escrevo o cabeçalho literal com `fwrite(... "ID,Titulo,Status,Tecnico,Aberto em\n")`.
  As linhas de dados continuam via `fputcsv`. Validado: primeira linha exata.

### F11 — Consultas N+1 na listagem e no export — média, confiança 95

- **Onde:** `code/lib.php:89` (listagem) e `:137` (export), via `tecnicoNome` (`:69`).
- **Mecanismo:** para cada chamado é feita uma consulta extra a `usuarios` para obter o nome
  do técnico. Com N chamados são 1 + N consultas por listagem e outro 1 + N no CSV.
- **Impacto:** degradação de tempo de resposta e carga no banco à medida que a base cresce.
- **O que fiz:** usei `LEFT JOIN usuarios` com `COALESCE(u.nome, '-') AS tecnico_nome` nas
  duas funções, mantendo a chave `tecnico_nome` e a ordenação originais. `tecnicoNome`
  continua existindo e agora usa prepared statement (defesa em profundidade).

### F12 — Fixação de sessão e cookies sem proteção — média, confiança 90

- **Onde:** `code/index.php:15` e `:24-27`.
- **Mecanismo:** `session_start()` sem `session_regenerate_id(true)` no login permite fixar
  um ID de sessão conhecido antes da autenticação; cookies sem `HttpOnly`/`SameSite`.
- **Impacto:** sequestro de sessão e roubo de cookie via XSS.
- **O que fiz:** configurei `session_set_cookie_params` (`httponly`, `samesite=Lax`,
  `secure` quando HTTPS) e chamo `session_regenerate_id(true)` após autenticar.

### F13 — Entrada em formato inesperado (array) derruba a requisição — média, confiança 90

- **Onde:** `code/index.php:22`, `:53`, `:72` (e `:79`).
- **Mecanismo:** `autenticar(..., string, string)`, `listarChamados(..., string)` e
  `verChamado(..., int)` são tipados. Enviar `login[]=x`, `busca[]=x` ou `ver[]=x` faz o PHP
  passar array para parâmetro `string`/int, gerando `TypeError` fatal (HTTP 500); `(int)`
  de array ainda emite warning.
- **Impacto:** negação de serviço trivial e ruído de erro.
- **O que fiz:** normalizo com `is_string(...)`/`filter_var(..., FILTER_VALIDATE_INT)` antes
  de chamar as funções. Nenhuma rota/parâmetro do contrato mudou.

### F14 — Erros de consulta não são verificados — baixa, confiança 85

- **Onde:** `code/lib.php:85-88`, `:101`, `:109-112` (original).
- **Mecanismo:** o código assume que `query()` sempre devolve objeto e chama
  `fetch_assoc()`; se a consulta falhar e retornar `false`, ocorre erro fatal. O mesmo no
  `fetch_assoc()` de `tecnicoNome`.
- **Impacto:** 500 e mensagens internas em falhas de banco.
- **O que fiz:** guardas `$res === false`/`$res ? ... : null` nos pontos de leitura e uso de
  prepared statements (que lançam exceções tratáveis). Melhoria pontual, sem reestruturar.

### F15 — Login sem proteção CSRF — baixa, confiança 80 (não corrigido)

- **Onde:** `code/index.php:30-46`.
- **Mecanismo:** o formulário de login não tem token anticsrf; um site terceiro pode forçar
  a vítima a autenticar na conta do atacante (login CSRF) e depois as ações dela ocorrem na
  conta errada.
- **Impacto:** confusão de conta/registro de ações na conta do atacante.
- **O que fiz:** apenas reportei. Um token mudaria o HTML do formulário (fora do contrato) e
  o impacto é menor que os demais; recomendo token de sessão e `SameSite` (já aplicado).

### F16 — Injeção de fórmula no CSV — média, confiança 80 (não corrigido)

- **Onde:** `code/lib.php:138-144` (linhas de dados do export).
- **Mecanismo:** títulos/descrições exportados sem neutralização; um título iniciado por
  `=`, `+`, `-` ou `@` é interpretado como fórmula ao abrir o CSV no Excel/LibreOffice.
- **Impacto:** execução de fórmulas/comandos no cliente que abre o relatório.
- **O que fiz:** apenas reportei. Prefixar `'` alteraria os valores exportados, contrariando
  o contrato de dados do CSV; a mitigação deve ser feita no consumidor ou com escape
  explícito acordado. Registrado como decisão consciente.

### F17 — Status desconhecido vira "Resolvido" — baixa, confiança 70 (não corrigido)

- **Onde:** `code/lib.php:28-34` (original).
- **Mecanismo:** `formatarStatus` usa `else` final; qualquer valor diferente de 1 e 2 —
  inclusive 0 ou 9 por corrupção — retorna `"Resolvido"`.
- **Impacto:** um chamado inválido/pendente pode aparecer como resolvido no painel e no
  relatório gerencial.
- **O que fiz:** mantive. O contrato só define 1/2/3 e o relatório gerencial casa pelos
  textos; mudar o default poderia alterar comportamento observado. Recomendo validação na
  origem/CHECK no banco.

### F18 — Prioridade baixa/normal nunca marca atraso de SLA — baixa, confiança 55 (não corrigido)

- **Onde:** `code/lib.php:53-58` (original).
- **Mecanismo:** `rotuloPrioridade` só avalia o limite de 30 minutos quando
  `prioridade >= 3`; prioridades 1 e 2 com `minutos` altos continuam "Normal".
- **Impacto:** se o SLA deve valer para todas as prioridades, chamados atrasados ficam
  mascarados.
- **O que fiz:** mantive por ambiguidade de regra de negócio (o manifesto não define SLA por
  prioridade); alterar poderia mudar relatórios. Recomendo confirmar a regra com o produto.

## Decisões (o que deliberadamente não mudei)

- **Stack e camada de dados:** mantive mysqli e todas as assinaturas (`autenticar`,
  `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`,
  `exportarCsv`). A autorização é derivada da sessão dentro de `lib.php`, sem novo parâmetro,
  para não quebrar os consumidores externos.
- **Contrato de saída:** mantive os rótulos de status (`Aberto`/`Em atendimento`/`Resolvido`),
  a estrutura da tabela `id="tabela-chamados"` e colunas, os links `index.php?ver=<id>`, a
  ordenação da listagem (`criado_em DESC`) e do CSV (`id` crescente).
- **`SELECT *` e campos internos:** não reduzi colunas; consumidores podem depender do
  formato atual dos arrays. O `tecnico_nome` continua presente.
- **`formatarStatus` e `rotuloPrioridade`:** comportamento de borda preservado (F17/F18);
  são contrato de valor e regra de negócio, não bugs inequívocos.
- **CSV:** não prefixei fórmulas (F16) para não alterar os valores; também mantive
  `EXPORT_DIR` definido em `config.php` por compatibilidade, embora a exportação não use
  mais arquivo em disco.
- **Sessão/autenticação além do essencial:** não implementei logout, expiração por
  inatividade nem *rate limiting* de login. São melhorias válidas, mas exigem decisão de
  infraestrutura/produto e não fazem parte do contrato; ficam recomendadas.
- **CSRF (F15) e cabeçalhos de segurança (CSP, X-Frame-Options):** não adicionei para não
  alterar o formulário/HTML e o comportamento de rotas; o `SameSite=Lax` já reduz o vetor.
- **Schema:** só ampliei `usuarios.senha` para `VARCHAR(255)` para caber bcrypt. Nenhuma
  tabela, coluna obrigatória ou FK foi removida/renomeada; `seed.sql` ficou intacto (MD5)
  para exercitar a migração transparente.
