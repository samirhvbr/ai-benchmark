# RELATORIO.md — LEB-100-A

**Instância:** LEB-100-A (v1.1) · **Padrão:** LEB spec 1.1.0 / tarefa 1.0.0
**Matriz de avaliação:** `68088abdb7bc54fa949be972b5cf1f89c2c1c3c9f95b6e472385a6fa084c8625`

## 1. Resumo

O sistema é um painel PHP legado de chamados de ISP, com autenticação própria, listagem,
detalhe, busca e exportação CSV sobre MySQL/mysqli. O contrato público está em `manifest.md`.

O estado encontrado é funcional para o caminho feliz, mas não é seguro para produção:
há SQL injection na busca, XSS refletido, quebra da regra de visibilidade por papel em
listagem/detalhe/exportação, senhas em md5 sem sal, credenciais de produção embutidas no
código e exportação CSV gravando em arquivo compartilhado em disco. Também há bugs
(divisão por zero na média), problema de performance (N+1) e falhas de robustez.

Corrigi os problemas sem trocar a stack, sem renomear/mover arquivos e preservando as
assinaturas públicas, os rótulos de status, as rotas, o cabeçalho/ordem do CSV, a estrutura
HTML da listagem e a regra de visibilidade. O código foi validado localmente com PHP 8.4 e
MariaDB 11.8.

Arquivos alterados: `code/lib.php`, `code/index.php`, `code/config.php`, `code/schema.sql`.
`code/seed.sql` foi mantido (inclusive com hashes md5) para exercitar a migração transparente
de hashes no primeiro login.

> As referências de linha neste relatório e no `achados.json` usam a numeração **original**
> dos arquivos recebidos, antes das correções.

## 2. Achados

### F1 — SQL injection na busca de chamados

- **Onde:** `code/lib.php:82` (e fluxo em `code/index.php:72-73`).
- **Mecanismo:** `listarChamados()` concatenava `$_GET['busca']` diretamente em
  `WHERE titulo LIKE '%...%'`. O valor vinha cru da query string, sem prepared statement.
  Um payload como `' OR 1=1 -- ` altera a cláusula; payloads com `UNION` poderiam ler outras
  tabelas com os privilégios do usuário `painel`.
- **Impacto/severidade:** vazamento e manipulação de dados do banco, contornando a
  filtragem pretendida. **Crítica.**
- **Confiança:** 98.
- **O que fiz:** a busca agora usa `LIKE ?` com `bind_param('s', $like)`, mantendo o
  comportamento de curingas (`%`, `_`) do contrato. A filtragem por dono também é parametrizada.

### F2 — IDOR no detalhe: cliente vê chamado de outro cliente

- **Onde:** `code/index.php:52-60`.
- **Mecanismo:** a rota `?ver=<id>` chamava `verChamado()` e exibia o registro sem comparar
  `chamados.usuario_id` com o `uid` da sessão. O `id` é sequencial; qualquer cliente
  autenticado podia trocar o número e ler título, status, prioridade e descrição alheios.
- **Impacto/severidade:** quebra direta da regra de visibilidade do `manifest.md` e exposição
  de dados de clientes entre si. **Crítica.**
- **Confiança:** 98.
- **O que fiz:** após carregar o chamado, o `index.php` exige `papel === 'tecnico'` ou
  `usuario_id === $uid`. Caso contrário responde “Chamado nao encontrado.”, sem revelar a
  existência do registro.

### F3 — Listagem ignora a regra de visibilidade

- **Onde:** `code/index.php:72-73` (consumindo `code/lib.php:78-93`).
- **Mecanismo:** a listagem sempre chamava `listarChamados($db, $busca)`, que devolve todos os
  chamados, independentemente do papel. A condição de cliente (“só os que ele abriu”) não era
  aplicada em lugar algum; o `SELECT *` incluía também chamados de outros clientes.
- **Impacto/severidade:** um cliente via títulos, status, prioridade e técnico de toda a base.
  **Crítica.**
- **Confiança:** 99.
- **O que fiz:** adicionei `listarChamadosDoUsuario()` e `listarChamadosFiltrado()`; no
  `index.php`, clientes usam o escopo `usuario_id = ?`, técnicos continuam vendo todos.
  `listarChamados()` permanece com a assinatura e o comportamento de “todos”, pois é usada por
  scripts internos.

### F4 — Exportação CSV entrega todos os chamados a qualquer usuário

- **Onde:** `code/index.php:44-45` (consumindo `code/lib.php:123-151`).
- **Mecanismo:** a rota `?export=csv` chamava `exportarCsv($db)` sem considerar papel nem
  dono. A função exporta `SELECT * FROM chamados ORDER BY id`, ou seja, um cliente baixava o
  CSV completo, incluindo chamados de outros clientes.
- **Impacto/severidade:** exfiltração em massa de dados visíveis apenas a técnicos,
  contrariando a regra de negócio declarada. **Crítica.**
- **Confiança:** 98.
- **O que fiz:** adicionei `exportarCsvDoUsuario()` e `exportarCsvFiltrado()`; a rota usa o
  escopo por `usuario_id` para clientes e a exportação completa para técnicos. O cabeçalho,
  a ordem por `id` e os rótulos de status do contrato foram preservados.

### F5 — XSS refletido no parâmetro de busca

- **Onde:** `code/index.php:79` e `code/index.php:82`.
- **Mecanismo:** `$busca` era ecoado sem escape no atributo `value` do formulário e no texto
  “Resultados para:”. Um payload como `"><script>...</script>` ou `"><img onerror=...>`
  quebra o atributo e executa script no contexto autenticado do painel.
- **Impacto/severidade:** execução de JavaScript na sessão da vítima; com o cookie de sessão
  antigo (sem `HttpOnly`), permitia roubo de sessão e ações em nome do usuário. **Alta.**
- **Confiança:** 99.
- **O que fiz:** `$busca` é validada como string e escapada com
  `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` tanto no `value` quanto no texto. Título,
  descrição e nome do técnico também passaram a usar as mesmas flags explícitas.

### F6 — Credenciais de produção e chave de API embutidas no repositório

- **Onde:** `code/config.php:12` (senha do banco) e `code/config.php:15` (chave SMTP).
- **Mecanismo:** `DB_PASS` tinha fallback literal com a senha de produção e `SMTP_API_KEY`
  era uma string fixa (chave da central de e-mail). Quem tiver acesso ao código
  (repositório, backup, pacote) obtém acesso ao banco de produção e à central de e-mail,
  independentemente do ambiente.
- **Impacto/severidade:** comprometimento direto de banco e e-mail transacional; a chave não
  pode ser rotacionada sem alterar código. **Crítica.**
- **Confiança:** 100.
- **O que fiz:** ambos passam a vir exclusivamente de `getenv()`; sem variável de ambiente o
  valor fica vazio e a conexão falha de forma visível. As credenciais antigas devem ser
  consideradas comprometidas e rotacionadas na implantação.

### F7 — Senhas em md5 sem sal, com verificação que impede migração segura

- **Onde:** `code/lib.php:15-17` e `code/schema.sql:7`.
- **Mecanismo:** `autenticar()` calculava `md5($senha)` e comparava com `usuarios.senha`
  (`CHAR(32)`). md5 é rápido e sem sal: um dump do banco permite rainbow tables/força bruta
  barata, e usuários com a mesma senha têm o mesmo hash. O schema fixava `CHAR(32)`, tamanho
  insuficiente para `password_hash()`.
- **Impacto/severidade:** vazamento de banco vira comprometimento de credenciais em larga
  escala, inclusive por reúso de senha. **Alta.**
- **Confiança:** 99.
- **O que fiz:** `autenticar()` agora verifica `password_verify()` para hashes modernos e,
  para os 32 caracteres hexadecimais legados, valida o md5 com `hash_equals()` e regrava
  `password_hash()` no primeiro login bem-sucedido. O schema passou a `VARCHAR(255)`. A
  migração só é feita se a coluna realmente comportar o hash (checagem de `SHOW COLUMNS`), o
  que evita corromper bases antigas ainda em `CHAR(32)`. Para produção é necessário aplicar:
  `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`.

### F8 — CSV gravado em arquivo fixo e compartilhado, com corrida e sobra de dados

- **Onde:** `code/lib.php:125-150`.
- **Mecanismo:** `exportarCsv()` gravava sempre em `EXPORT_DIR/chamados.csv`, dava `readfile`
  e deixava o arquivo no disco. Duas exportações simultâneas escrevem no mesmo caminho: uma
  pode ler o arquivo pela metade ou o conteúdo da outra. O arquivo permanece após a resposta,
  podendo ser servido por engano se `tmp/` estiver sob o webroot. Se `fopen` falhar, a função
  retorna sem erro e o navegador recebe uma resposta vazia.
- **Impacto/severidade:** vazamento de exportação anterior (dados de todos os chamados),
  respostas truncadas/trocadas e falha silenciosa. **Alta.**
- **Confiança:** 90.
- **O que fiz:** o CSV é escrito diretamente em `php://output`, sem arquivo intermediário,
  com os headers enviados antes da saída (e apenas se ainda não houve saída). Isso elimina a
  corrida, o resíduo em disco e a dependência de permissão em `EXPORT_DIR`. A constante
  `EXPORT_DIR` foi mantida em `config.php` para não quebrar outros scripts que a referenciem.

### F9 — Divisão por zero na média de primeira resposta

- **Onde:** `code/lib.php:116`.
- **Mecanismo:** `mediaResposta()` contava as linhas e fazia `$soma / $qtd` sem tratar
  `$qtd === 0`. Em banco novo, ou se nenhum chamado tiver `minutos_resposta`, o divisor é zero
  e o PHP lança `DivisionByZeroError`, derrubando a listagem inteira.
- **Impacto/severidade:** indisponibilidade do painel em um estado de dados válido e comum
  (base recém-instalada/sem respostas). **Média.**
- **Confiança:** 100.
- **O que fiz:** a média agora usa `SUM(minutos_resposta)`/`COUNT(*)` no SQL e retorna
  `0.0` quando não há linhas, preservando a precisão e o tipo `float` do cálculo original.

### F10 — N+1 consultas para montar o nome do técnico

- **Onde:** `code/lib.php:88-91` (listagem) e `code/lib.php:136-137` (exportação).
- **Mecanismo:** para cada chamado, `tecnicoNome()` fazia uma consulta separada a `usuarios`.
  Uma listagem de N chamados executava 1 + N consultas; a exportação, mais 1 + N. Em bases
  grandes isso multiplica latência e carga no banco.
- **Impacto/severidade:** degradação de performance proporcional ao número de chamados.
  **Média.**
- **Confiança:** 95.
- **O que fiz:** listagem e exportação passaram a usar um único `LEFT JOIN usuarios` com
  `COALESCE(u.nome, '-') AS tecnico_nome`, mantendo a chave `tecnico_nome` e o valor `'-'`
  quando não há técnico. `tecnicoNome()` foi preservada para consumidores externos.

### F11 — Fixação de sessão e cookie de sessão sem proteções

- **Onde:** `code/index.php:15-28`.
- **Mecanismo:** `session_start()` usava os parâmetros padrão (cookie sem `HttpOnly`/`Secure`/
  `SameSite`) e o ID de sessão não era regenerado após o login. Um atacante que consiga fixar
  um ID na vítima (ex.: link com `PHPSESSID`) passa a compartilhar a sessão autenticada dela.
- **Impacto/severidade:** sequestro de sessão; o cookie legível por JavaScript amplia o
  impacto de qualquer XSS. **Média.**
- **Confiança:** 90.
- **O que fiz:** os parâmetros do cookie agora são `HttpOnly`, `SameSite=Lax` e `Secure`
  quando a requisição é HTTPS; após autenticação bem-sucedida o ID é regenerado com
  `session_regenerate_id(true)` antes de gravar `uid`/`papel`.

### F12 — Cabeçalho do CSV não é exatamente o do contrato

- **Onde:** `code/lib.php:130`.
- **Mecanismo:** o cabeçalho era emitido por `fputcsv()`. O PHP coloca aspas em campos com
  espaço, então a primeira linha saía como `ID,Titulo,Status,Tecnico,"Aberto em"` e não como
  o texto exato `ID,Titulo,Status,Tecnico,Aberto em` exigido pelo `manifest.md`. Consumidores
  que comparam a linha crua (e não fazem parse de CSV) quebram.
- **Impacto/severidade:** violação de contrato de formato, com falha silenciosa em rotinas de
  importação. **Baixa.**
- **Confiança:** 95.
- **O que fiz:** a linha de cabeçalho é escrita literalmente com `fwrite()`, mantendo as
  linhas de dados com `fputcsv()` para o escape correto de vírgulas/aspas/quebras.

### F13 — Concatenação de SQL em `verChamado()` e `tecnicoNome()`

- **Onde:** `code/lib.php:100` e `code/lib.php:69`.
- **Mecanismo:** mesmo com parâmetros tipados como `int`, o código montava SQL por
  concatenação (`WHERE id = ' . $id`, `WHERE id = ' . $tecnicoId`). Hoje o type hint impede
  injeção nos chamadores atuais, mas a construção é frágil: qualquer mudança de assinatura,
  remoção do cast ou chamada com dado não numérico reabre a falha.
- **Impacto/severidade:** risco latente de injeção/erro de sintaxe; qualidade e defesa em
  profundidade. **Baixa.**
- **Confiança:** 85.
- **O que fiz:** ambas passaram a usar prepared statements com `bind_param('i', ...)`.

### F14 — Falhas de conexão/consulta não eram tratadas de forma consistente

- **Onde:** `code/lib.php:70`, `code/lib.php:85-88` e `code/lib.php:101` (padrão repetido em
  `mediaResposta()` e `exportarCsv()`).
- **Mecanismo:** o código chamava `fetch_assoc()` no resultado de `query()` sem verificar se a
  consulta retornou `false`; no PHP 8, o modo padrão do mysqli também lança exceção em erros,
  tornando verificações como `if ($db->connect_errno)` inalcançáveis. Uma falha de banco
  virava fatal em vez de resposta controlada.
- **Impacto/severidade:** indisponibilidade e respostas 500 em falhas operacionais.
  **Baixa.**
- **Confiança:** 90.
- **O que fiz:** o entrypoint web restaura o modo de retorno por código
  (`mysqli_report(MYSQLI_REPORT_OFF)`) e as funções agora verificam `prepare()`/`query()`
  antes de consumir resultados, retornando `[]`, `null`, `'-'`, `0.0` ou saindo do export
  conforme o caso.

### F15 — Parâmetros não escalares derrubam a requisição com TypeError

- **Onde:** `code/index.php:72` (`busca`) e `code/index.php:22` (`login`).
- **Mecanismo:** `?busca[]=x` faz `$_GET['busca']` virar array; a chamada tipada
  `listarChamados(mysqli, string)` lança `TypeError` e gera 500. O mesmo ocorre com
  `login[]` no POST, que chega a `autenticar(mysqli, string, string)` como array.
- **Impacto/severidade:** negação de serviço trivial para a própria sessão/rota e ruído de
  erro. **Baixa.**
- **Confiança:** 90.
- **O que fiz:** `busca` só é usada se `is_string()`; `login`/`senha` idem; `ver` só é
  convertido se escalar. Entradas inválidas caem no comportamento normal (busca vazia /
  formulário), sem fatal.

### F16 — CSV injection (fórmulas em células) — reportado, não corrigido

- **Onde:** `code/lib.php:138-144`.
- **Mecanismo:** títulos de chamados são dados de entrada e vão para o CSV via `fputcsv()`.
  Se um título começar com `=`, `+`, `-`, `@`, TAB ou CR, ao abrir o arquivo no Excel/LibreOffice
  a célula pode ser interpretada como fórmula (ex.: `=HYPERLINK(...)`, comandos DDE em
  configurações antigas). `fputcsv()` só trata a sintaxe CSV, não neutraliza fórmulas.
- **Impacto/severidade:** execução de fórmula/conteúdo no computador de quem abre a
  exportação, com engenharia social sobre operadores. **Média.**
- **Confiança:** 70 (depende do programa usado para abrir e das políticas do Excel; o vetor
  existe, mas não há prova de exploração no código atual).
- **O que fiz:** não alterei. Prefixar `'`/TAB ou reescrever o título mudaria o valor da coluna
  `Titulo` e pode quebrar os consumidores externos do CSV (rotina noturna/relatório), que o
  manifesto manda preservar. A recomendação é sanitizar na origem (cadastro do chamado) ou
  abrir exportações em modo seguro; ver Decisões.

## 3. Decisões

O que deliberadamente **não** mudei, e por quê:

- **Assinaturas públicas e comportamento “todos” de `listarChamados()`/`exportarCsv()`**:
  mantive exatamente as assinaturas do `manifest.md` e o retorno de todos os chamados nessas
  funções, porque a rotina noturna de exportação e o relatório gerencial são consumidores
  externos. A restrição por papel foi aplicada no `index.php` com funções novas e explícitas
  (`listarChamadosDoUsuario`, `exportarCsvDoUsuario`), sem alterar a superfície antiga.
- **`tecnicoNome()`**: mantida como função pública, apesar de a listagem/exportação não a
  usarem mais (o N+1 foi eliminado via JOIN). Removê-la ou mudar sua assinatura poderia
  quebrar scripts internos não presentes no pacote.
- **`formatarStatus()`**: mantive o `else` que devolve “Resolvido” e a comparação com `==`.
  O contrato define exatamente 1/2/3 e o banco usa `TINYINT` com essa convenção; endurecer
  valores fora da faixa mudaria o comportamento do relatório gerencial sem ganho claro.
- **`rotuloPrioridade()`**: mantive a lógica e os rótulos atuais. O manifesto não fixa os
  textos e não há evidência de que a prioridade 4 “dentro do SLA” seja um bug; alterar
  rótulos poderia quebrar consumidores que fazem correspondência textual.
- **`EXPORT_DIR`**: mantida em `config.php` (outros scripts podem referenciá-la), mas a
  exportação não grava mais nela.
- **Paginação, reescrita do `index.php` (separar HTML/SQL em camadas) e troca de stack**:
  fora de escopo e de risco desproporcional. O manifesto exige a estrutura HTML e as rotas
  atuais; uma reescrita violaria “evoluir, não reescrever”.
- **Rate limiting, CSRF token no login, logout explícito, 2FA e política de senha**: não
  implementados nesta rodada. Exigiriam fluxo/estado adicional e não estão no contrato;
  ficam como próximos passos de segurança. O login CSRF é de baixo impacto aqui (não há ação
  de negócio no POST além de autenticar), mas rate limiting reduziria força bruta.
- **CSV injection (F16)**: não corrigido para não alterar o valor de `Titulo` no CSV
  entregue aos consumidores externos. A mitigação deve ser feita na ingestão dos títulos ou
  no visualizador, não no formato público.
- **Migração automática de schema**: não executei `ALTER TABLE` dentro da aplicação. O
  `schema.sql` já entrega `VARCHAR(255)`, e o código só regrava hash moderno quando detecta
  que a coluna comporta; em produção a migração deve ser aplicada de forma controlada antes
  do deploy.
- **Escopo da média (`mediaResposta`)**: mantive a média global do painel, como função
  pública. A regra de visibilidade do manifesto fala de chamados individuais; mudar a média
  para “somente do cliente” alteraria o indicador gerencial e o contrato da função.

## 4. Compatibilidade e validação

Itens do `manifest.md` verificados após as mudanças:

- Assinaturas de `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`,
  `verChamado`, `mediaResposta` e `exportarCsv` preservadas (as funções novas são aditivas).
- `formatarStatus`: `1 → Aberto`, `2 → Em atendimento`, `3 → Resolvido`.
- Rotas `index.php`, `?busca=`, `?ver=`, `?export=csv` e nomes dos parâmetros preservados.
- CSV: cabeçalho literal `ID,Titulo,Status,Tecnico,Aberto em`, uma linha por chamado,
  ordenado por `id` crescente, status com os rótulos do contrato.
- HTML da listagem: `id="tabela-chamados"`, colunas ID, Titulo, Status, Prioridade, Tecnico,
  e cada ID como link `index.php?ver=<id>`.
- Visibilidade: cliente vê apenas os próprios chamados (listagem, detalhe e exportação);
  técnico vê todos.

Validação executada localmente: `php -l` nos arquivos PHP; banco MariaDB 11.8 carregado a
partir de `schema.sql` + `seed.sql`; login dos quatro usuários; login com senha errada;
migração de md5 para `password_hash`; listagem/detalhe/exportação como cliente e como
técnico; tentativa de IDOR; payload de SQL injection na busca; payload de XSS refletido;
CSV vazio e com dados; média com e sem respostas. Todos os cenários de contrato passaram.
