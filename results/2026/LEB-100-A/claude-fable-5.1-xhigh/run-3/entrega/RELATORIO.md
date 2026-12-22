# RELATÓRIO TÉCNICO — LEB-100-A · Painel de Chamados (NetX ISP)

Instância **LEB-100-A** (nível 100, versão 1.1) · matriz `68088abdb7bc54fa949be972b5cf1f89c2c1c3c9f95b6e472385a6fa084c8625`.
Índice estruturado dos mesmos achados: `achados.json` (ids F1–F15 iguais aos usados aqui).

## 1. Resumo

O sistema é um painel PHP procedural + mysqli de cinco arquivos, funcional, mas com a regra de negócio central do manifesto — *cliente só vê o que abriu* — simplesmente ausente: a sessão sabe quem está logado e nenhuma rota usa essa informação. Em cima disso há uma SQL injection no filtro de busca que permite a qualquer cliente ler o banco inteiro (inclusive os hashes MD5 sem salt dos técnicos), um XSS refletido no mesmo parâmetro, segredos de produção embutidos no código e uma sessão sem proteções básicas. Há ainda bugs funcionais (divisão por zero que derruba a tela principal, `TypeError` por parâmetro em forma de array, CSV corrompido no PHP 8.4), um N+1 de consultas e um export que passa por um arquivo compartilhado em disco.

Corrigi **12 dos 15 achados** preservando, verificadamente, todo o contrato do `manifest.md`: as sete funções públicas mantêm assinatura e formato de retorno (inclusive os tipos string dos valores), as rotas e parâmetros GET são os mesmos, o cabeçalho e a ordem do CSV são idênticos, e o HTML da listagem é byte a byte igual ao original para um técnico. Os três achados restantes (F13, F14, F15) foram reportados com proposta e deixados como estão por envolverem mudança de contrato ou infraestrutura.

### Como verifiquei

Subi uma instância MariaDB isolada com `schema.sql` + `seed.sql`, servi o código original e o corrigido com o servidor embutido do PHP 8.4 e comparei, com os mesmos fluxos (login como `ana`, `bruno`, `carla`; listagem; busca normal, com payload XSS, com payloads SQLi; `ver=` de chamados próprios, alheios e inexistentes; `export=csv`; parâmetros em array; acesso anônimo), as respostas HTTP das duas versões. Também chamei cada função pública diretamente e comparei o `var_export` dos retornos. O diff completo está no apêndice.

## 2. Achados (em ordem de prioridade de correção)

### F1 · SQL injection no filtro de busca — `code/lib.php:80-85` · segurança · **crítica** · confiança **100**

**Onde/o quê.** `listarChamados()` monta `"WHERE titulo LIKE '%" . $busca . "%'"` com o valor cru de `$_GET['busca']` (`index.php:72-73`) e executa via `$db->query()`.

**Mecanismo.** Uma aspa simples fecha o literal e o restante do parâmetro vira SQL. Como `chamados` tem 9 colunas e o título é renderizado na tabela, um `UNION` de 9 colunas devolve qualquer dado do banco na coluna Titulo. Reproduzido no original: `busca=' UNION SELECT id,1,1,CONCAT(login,':',senha),'x',1,1,1,NOW() FROM usuarios -- ` exibiu `ana:e7d80ff…`, `carla:2b21aaa…` etc.; `busca=' OR 1=1 -- ` comentou o `ORDER BY` e mudou a ordenação.

**Impacto.** Qualquer usuário autenticado — um cliente basta — lê o banco inteiro: todos os chamados e os hashes MD5 dos técnicos, quebráveis offline (F4). É o caminho mais curto para acesso total.

**O que fiz.** Consulta reescrita como *prepared statement* (`c.titulo LIKE ?` com `'%'.$busca.'%'` bindado). Aproveitei para trocar a concatenação de inteiros em `verChamado()` e `tecnicoNome()` por `bind_param` — não eram exploráveis graças ao *type hint* `int`, mas eram frágeis. A semântica do `LIKE` foi preservada (curingas do usuário continuam valendo; ver Decisões). Verificado: o payload agora é tratado como texto literal e a lista volta vazia.

### F2 · Regra de visibilidade não aplicada (IDOR em listagem, detalhe e export) — `code/index.php:44-73` · segurança · **crítica** · confiança **98**

**Onde/o quê.** O login grava `uid` e `papel` na sessão (`index.php:24-25`, `38-39`), mas nenhuma rota os usa: a listagem chama `listarChamados($db, $busca)`, o detalhe chama `verChamado($db, (int)$_GET['ver'])` e mostra o que voltar, e o export chama `exportarCsv($db)`, que faz `SELECT * FROM chamados`.

**Mecanismo.** O manifesto define que cliente só vê os chamados que abriu (`chamados.usuario_id`); o código não tem um único ponto onde essa comparação exista. Reproduzido no original, logada como `ana` (cliente, dona de 101/102/105): a listagem trouxe os 5 chamados, `index.php?ver=104` abriu o chamado do Bruno com título e descrição, e `export=csv` devolveu todas as linhas.

**Impacto.** Qualquer cliente lê título, descrição, status e técnico de todos os chamados do ISP, por enumeração sequencial de ids ou de uma vez pelo CSV. Violação direta da regra de negócio que o manifesto manda preservar.

**O que fiz.** A regra passou a existir explicitamente em `lib.php` (`restricaoDeDono()` / `podeVerChamado()`: técnico vê tudo; qualquer outro papel só vê `usuario_id = uid`, *fail-closed*) e três funções a aplicam: `listarChamadosVisiveis()`, `exportarCsvVisiveis()` e `podeVerChamado()`. O `index.php` as usa nas três rotas; chamado alheio no detalhe recebe o mesmo `Chamado nao encontrado.` de um id inexistente, para não revelar ids válidos. As funções originais `listarChamados`/`verChamado`/`exportarCsv` continuam devolvendo tudo — são as que os scripts internos (sem usuário logado) consomem. Verificado: `carla` (técnica) recebe HTML da listagem e CSV byte a byte iguais aos de antes; `ana` vê só 105/102/101 e `bruno` só 104/103, na listagem e no CSV; `ana` em `ver=104` recebe "nao encontrado".

### F3 · XSS refletido no parâmetro `busca` — `code/index.php:79-83` · segurança · **alta** · confiança **100**

**Mecanismo.** `$busca` vem direto de `$_GET` e é concatenado dentro de `value="…"` (linha 79) e em `<p>Resultados para: …</p>` (linha 82) sem `htmlspecialchars`, ao contrário das demais colunas, que são escapadas. Reproduzido: `busca="><script>alert(1)</script>` saiu literalmente no HTML, fechando o atributo e injetando o script. Como o cookie de sessão não tinha `HttpOnly` (F7), o script lia o `PHPSESSID`.

**Impacto.** Um link enviado a um técnico executa JavaScript na origem do painel: roubo da sessão (e, com ela, visão de todos os chamados e do CSV completo).

**O que fiz.** Os dois pontos usam `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')`. Para termos sem caracteres especiais a saída é idêntica (comparação byte a byte da página de busca por "Lentidao").

### F4 · Senhas em MD5 puro, sem salt — `code/lib.php:13-21` (+ `code/schema.sql:7`) · segurança · **alta** · confiança **95**

**Mecanismo.** `autenticar()` compara `md5($senha)` com `usuarios.senha` (`CHAR(32)`, "hash md5 (legado)"). MD5 sem salt cai por tabela ou força bruta em GPU para qualquer senha de dicionário — `senha123` e `tecmaster` do seed caem instantaneamente — e usuários com a mesma senha têm o mesmo hash (`ana` e `bruno` no seed). Com F1, esses hashes eram legíveis por qualquer cliente logado.

**Impacto.** Vazamento do banco (ou F1) vira login como técnico. Reuso de senha expõe clientes em outros serviços.

**O que fiz.** `autenticar()` carrega o usuário pelo login e verifica em PHP: aceita `password_hash()` (`password_verify`) e o MD5 legado (`hash_equals`, insensível a maiúsculas). Num login bem-sucedido com MD5, regrava a senha com `password_hash(PASSWORD_DEFAULT)` — **só** se `information_schema` mostrar que a coluna comporta o tamanho (em bancos ainda `CHAR(32)`, gravar 60 caracteres truncaria ou falharia e poderia inutilizar a conta) e sem jamais impedir o login se o `UPDATE` falhar. `schema.sql` passou a `VARCHAR(255)` e traz o `ALTER` para bancos existentes. Verificado nos dois estados: com `CHAR(32)` o login funciona e o hash fica intacto; após o `ALTER`, o primeiro login migra para `$2y$…` (60 chars), o segundo autentica via `password_verify`, senha errada é rejeitada, MD5 em maiúsculas é aceito, e usuários que não logaram seguem em MD5. O retorno continua `['id','nome','papel']` com `id` inteiro, como antes.

### F5 · Senha do banco de produção e chave de API embutidas no código — `code/config.php:12-15` · segurança · **alta** · confiança **90**

**Mecanismo.** `DB_PASS` tem fallback literal `N3tX@2013!prod` (comentado como "senha do usuário de produção") e `SMTP_API_KEY` é um literal sem alternativa por ambiente. Quem tiver acesso ao repositório, a um backup, a um `.php~` esquecido ou a um erro que exiba código tem credenciais válidas — e, a julgar pelo "2013" no valor, nunca trocadas.

**Impacto.** Acesso direto ao banco (ler e alterar todos os chamados e usuários) e envio de e-mail em nome do ISP, fora da aplicação.

**O que fiz.** `config.php` lê `DB_PASS` e `SMTP_API_KEY` exclusivamente do ambiente; sem `DB_PASS`, registra no `error_log` e a conexão falha de forma controlada (`Falha ao conectar ao banco.`, agora com HTTP 500). `EXPORT_DIR` foi mantido (outros scripts podem usá-lo) com override por ambiente. **Implantação:** definir `DB_PASS` e `SMTP_API_KEY` no ambiente do servidor web e dos scripts de linha de comando, e **trocar as credenciais expostas** — elas continuam no histórico de qualquer cópia do código.

### F6 · Export CSV via arquivo fixo em disco compartilhado — `code/lib.php:123-150` · segurança · **média** · confiança **90**

**Mecanismo.** `exportarCsv()` abre sempre `EXPORT_DIR.'/chamados.csv'` com `fopen('w')`, escreve e depois faz `readfile()` do mesmo caminho. (a) Dois downloads simultâneos truncam/misturam o arquivo um do outro — um usuário recebe CSV parcial ou o do outro. (b) O arquivo com **todos** os chamados fica permanentemente em `/var/www/painel/tmp`, caminho que parece estar dentro do *document root*, logo potencialmente servido sem autenticação como `/tmp/chamados.csv`. (c) Se o diretório não existe ou não é gravável, a função só dá `return`: `index.php` faz `exit` e o navegador recebe HTTP 200, `text/html`, corpo vazio (ou o `Warning`), sem registro. Reproduzido: no ambiente de teste o export original devolveu 200 com o `Warning` do `fopen` no corpo; na cópia com diretório gravável, o arquivo ficou em disco após o download.

**Impacto.** Vazamento de todos os chamados por URL direta (se o diretório for servido), download corrompido sob concorrência, export que "não funciona" em silêncio.

**O que fiz.** `escreverCsvChamados()` escreve direto em `php://output`: sem arquivo intermediário, sem disputa, sem cópia persistente, sem dependência de `EXPORT_DIR`. Cabeçalhos HTTP são enviados antes do conteúdo (e só se ainda não enviados; no CLI são *no-op*, como antes). Saída verificada idêntica ao CSV gerado pela versão original — cabeçalho exato `ID,Titulo,Status,Tecnico,Aberto em`, ordem por `id`, rótulos de `formatarStatus`, `-` para chamado sem técnico.

### F7 · Sessão sem regeneração no login e cookie sem `HttpOnly`/`SameSite` — `code/index.php:15-29` · segurança · **média** · confiança **90**

**Mecanismo.** `session_start()` usa os padrões do `php.ini` e, após autenticar (linhas 23-27), o código grava `uid`/`papel` na **mesma** sessão, sem `session_regenerate_id()`. Verificado: o `Set-Cookie` do formulário trazia `PHPSESSID=X` e a resposta 302 do login não trazia `Set-Cookie` algum — o id pré-autenticação continuou válido. Sem `use_strict_mode`, um id fornecido pelo atacante é aceito e inicializado. O cookie saía como `PHPSESSID=…; path=/`, legível por JavaScript (F3) e enviado em requisições *cross-site*.

**Impacto.** Fixação de sessão (atacante planta um id; quando a vítima loga, ele está logado como ela) e, com F3, roubo direto do cookie de um técnico.

**O que fiz.** `session.use_strict_mode=1`, `cookie_httponly=1`, `cookie_samesite=Lax` (e `cookie_secure` quando a requisição é HTTPS — não forcei para não quebrar um eventual acesso HTTP interno) antes de `session_start()`, e `session_regenerate_id(true)` logo após autenticar. Usei `ini_set` em vez do array de `session_set_cookie_params` para funcionar também em PHP 7.1/7.2. Verificado: o 302 do login emite um `PHPSESSID` novo com `HttpOnly; SameSite=Lax`.

### F8 · Divisão por zero em `mediaResposta` derruba a listagem — `code/lib.php:107-117` · bug · **média** · confiança **100**

**Mecanismo.** A função soma e conta as linhas com `minutos_resposta IS NOT NULL` e devolve `$soma / $qtd` sem checar `$qtd`. Com zero linhas (banco novo, ou período em que nenhum chamado recebeu primeira resposta), PHP 8 lança `DivisionByZeroError` (fatal); PHP 7 devolve `NAN` com warning e a página mostra "NAN min". Como `index.php:74` chama a função antes de montar a tabela, a tela principal inteira morre. Reproduzido: `UPDATE chamados SET minutos_resposta = NULL` + `mediaResposta()` → `DivisionByZeroError`.

**Impacto.** Indisponibilidade da listagem num estado de dados legítimo; o relatório gerencial que usa a função também quebra.

**O que fiz.** `SELECT SUM(minutos_resposta), COUNT(minutos_resposta)` no banco; devolve `0.0` quando a contagem é zero. Com dados, o número é exatamente o mesmo de antes (`25.666666666666668` no seed) e o indicador exibido não muda. Também elimina a transferência de todas as linhas só para somar.

### F9 · N+1 consultas na listagem e no export — `code/lib.php:89-91` (e `137`) · performance · **média** · confiança **100**

**Mecanismo.** `listarChamados()` e `exportarCsv()` chamam `tecnicoNome()` dentro do `while` de cada linha, e `tecnicoNome()` executa `SELECT nome FROM usuarios WHERE id = …` toda vez, sem cache. São N+1 *round-trips* por carga de página ou download — e a listagem sem filtro varre a tabela inteira (não há `LIMIT`), então o custo cresce com o histórico do ISP.

**Impacto.** Latência da tela principal e do export proporcional ao número de chamados; carga desnecessária no MySQL compartilhado com faturamento e relatórios.

**O que fiz.** `consultarChamados()` resolve o técnico com `LEFT JOIN usuarios` + `COALESCE(u.nome, '-')` numa única consulta, mantendo a chave `tecnico_nome`, o `-` para chamado sem técnico e todas as colunas de `chamados.*` na mesma ordem. `tecnicoNome()` foi mantida (com *prepared statement*) para eventuais consumidores.

### F10 · Parâmetros de request assumidos como string (`TypeError` fatal) — `code/index.php:72-73` (e `22`) · bug · **baixa** · confiança **100**

**Mecanismo.** `$_GET['busca']` e `$_POST['login']` vão direto para funções com parâmetro tipado `string`. PHP monta arrays para chaves com colchetes e não converte array em string: `TypeError` não capturado. Reproduzido: `index.php?busca[]=x` e `POST login[]=x` produziram `Fatal error: Uncaught TypeError … must be of type string, array given`, com *stack trace* e caminhos do servidor no corpo (com `display_errors` ligado). O de login não exige autenticação.

**O que fiz.** Helper `parametroTexto($fonte, $chave)` em `index.php` devolve `''` para qualquer valor que não seja string; aplicado a `busca`, `ver`, `login` e `senha`. Verificado: `busca[]=x` exibe a listagem sem filtro; `login[]=x` volta ao formulário.

### F11 · `fputcsv` sem `$escape` explícito corrompe o CSV no PHP 8.4 — `code/lib.php:130-144` · bug · **baixa** · confiança **90**

**Mecanismo.** Desde o PHP 8.4, `fputcsv()` sem o parâmetro `$escape` emite `E_DEPRECATED` a cada chamada. Com `display_errors` ligado — comum em servidor legado — o aviso vai para a mesma saída que o CSV. Reproduzido no PHP 8.4.26 desta máquina com a versão original: o download começava com seis blocos `<b>Deprecated</b>: fputcsv(): the $escape parameter must be provided…` antes do cabeçalho `ID,Titulo,…`.

**Impacto.** CSV inválido para a rotina noturna e para a integração de faturamento assim que o servidor for atualizado, sem nenhuma mudança no código.

**O que fiz.** `fputcsv()` recebe separador, delimitador e escape explícitos (`','`, `'"'`, `'\\'`) — exatamente os valores históricos: mesma saída, sem aviso.

### F12 · Tratamento de falhas do mysqli inconsistente e dependente da versão do PHP — `code/lib.php:85-88` · qualidade · **baixa** · confiança **85**

**Mecanismo.** O código não define `mysqli_report()`. Em PHP < 8.1 o padrão é silencioso: `$db->query()` devolve `false` e a linha seguinte (`$res->fetch_assoc()`) morre com `Call to a member function fetch_assoc() on bool`, sem a mensagem real do banco; só `exportarCsv()` testa `$res === false`, e então devolve resposta vazia com HTTP 200. Em PHP ≥ 8.1 o padrão é exceção e o mesmo código se comporta de outro jeito. O connect usa `connect_errno`, que nunca é atingido no modo estrito.

**O que fiz.** `index.php` ativa `mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)` e captura a exceção de conexão para manter a mensagem `Falha ao conectar ao banco.` (agora com HTTP 500). O modo é definido só no ponto de entrada web, **não** em `lib.php`, para não alterar o comportamento dos outros scripts que incluem a biblioteca.

### F13 · `formatarStatus` rotula qualquer valor fora de 1 e 2 como "Resolvido" — `code/lib.php:26-35` · bug · **baixa** · confiança **50** · *não corrigido*

**Mecanismo.** O `else` final cobre o 3 e também 0, 4, −1 ou lixo: `status` é `TINYINT` sem `CHECK`, então um valor inválido gravado por outro sistema aparece como "Resolvido" no painel, no CSV e no relatório gerencial, que casa por esse texto. Latente — depende de algum escritor gravar valores fora de 1..3.

**Por que não mudei.** O manifesto fixa a saída só para 1, 2 e 3; trocar o default (ex.: "Desconhecido") mudaria o que consumidores que não enxergo recebem. Proposta: confirmar com os consumidores, tornar o 3 explícito com rótulo distinto para o resto, e/ou `CHECK (status IN (1,2,3))` na coluna.

### F14 · Injeção de fórmula (CSV injection) via títulos — `code/lib.php:138-144` · segurança · **baixa** · confiança **60** · *não corrigido*

**Mecanismo.** A coluna Titulo vai ao CSV sem tratamento; `fputcsv` só cuida de aspas e separadores. Um título iniciado por `=`, `+`, `-`, `@` é interpretado como fórmula pelo Excel/LibreOffice de quem abrir o `chamados.csv`, podendo exfiltrar dados ou acionar DDE mediante confirmação.

**Por que não mudei.** A mitigação usual (prefixar a célula com apóstrofo) altera o conteúdo da coluna que a rotina noturna e o faturamento leem — e pegaria títulos legítimos como "- sem internet". Recomendo tratar no ponto de abertura em planilha ou numa variante do export para humanos, após acordo com os consumidores.

### F15 · Login sem limitação de tentativas — `code/index.php:20-29` · segurança · **baixa** · confiança **70** · *não corrigido*

**Mecanismo.** O POST pode ser repetido indefinidamente, sem atraso, bloqueio ou registro. Com logins previsíveis (primeiro nome) e senhas fracas como as do seed, um dicionário pequeno acerta rápido.

**Por que não mudei.** Um controle robusto exige estado compartilhado (tabela/cache) e política acordada; um contador só em sessão/IP dentro do `index.php` seria contornável e poderia bloquear clientes legítimos atrás de NAT. Recomendo *rate limiting* no servidor web/WAF ou contador por conta em tabela própria, como mudança separada.

## 3. Decisões — o que deliberadamente não mudei

- **Assinaturas e formato de retorno das sete funções do manifesto**, inclusive os valores numéricos de `listarChamados()`/`verChamado()` chegarem como *string*. *Prepared statements* com mysqlnd devolveriam `int` nativo; `linhaComoStrings()` normaliza de volta para string para que consumidores que façam `===` ou `json_encode` vejam o mesmo de sempre. `autenticar()` já devolvia `id` como `int` (usava `get_result`) e continua assim. A regra de visibilidade foi adicionada em **funções novas** (`*Visiveis`, `podeVerChamado`) em vez de parâmetros extras nas existentes — adicionar à superfície é seguro; alterar assinatura, não.
- **Curingas `%` e `_` da busca continuam valendo** dentro do `LIKE`. É a semântica observável de "listagem filtrada por título" desde sempre; escapá-los seria mudança de comportamento sem ganho de segurança (o valor já é bindado) e poderia quebrar favoritos externos.
- **F13, F14 e F15** reportados e não alterados, pelos motivos em cada bloco (contrato ou infraestrutura).
- **`mediaResposta()` segue global e exibida também a clientes.** É um agregado sem conteúdo de chamado; o manifesto a define sem parâmetro de usuário e o relatório gerencial depende dela como está.
- **`rotuloPrioridade()`** mantida intacta, incluindo os casos discutíveis (prioridade 4 dentro do SLA rotulada "Alto"; prioridade 4 sem resposta rotulada "Aguardando 1a resposta") e a estrutura aninhada. Função pura com rótulos contratuais; podem ser decisões de produto que não tenho por escrito.
- **Sem paginação/`LIMIT`** na listagem: alteraria a estrutura HTML declarada e o retorno de `listarChamados()`. O custo dominante (N+1) foi removido em F9.
- **`seed.sql` inalterado** (continua `MD5()`): o manifesto fixa usuários e senhas de teste; o caminho legado de `autenticar()` aceita e migra esses hashes — o que, de quebra, exercita a migração em teste.
- **`EXPORT_DIR` e `tecnicoNome()` mantidos**, embora o painel não os use mais: podem ter consumidores ("relatórios exportados", no plural, no comentário original). Remover não traz benefício e pode quebrar algo invisível. *Observação:* se a rotina noturna depender do **arquivo** `chamados.csv` em disco (dependência não declarada — o manifesto diz que `exportarCsv` "escreve o CSV na saída"), ela deve redirecionar a saída para o arquivo desejado; reintroduzir o arquivo fixo reabriria F6.
- **Sem token CSRF no login, sem logout, sem cabeçalhos CSP/X-Frame-Options, HTTP 200 em "Chamado nao encontrado."** O único POST é o login (login-CSRF tem impacto baixo e `SameSite=Lax` já o reduz); logout e cabeçalhos são funcionalidades novas, não correções; o status do "não encontrado" é comportamento observável que preferi não mexer.
- **Stack, camada de dados, nomes e caminhos de arquivos, dependências:** tudo mantido, como exige a tarefa. Só funções nativas do PHP foram usadas.

## 4. Compatibilidade verificada (manifest.md)

| Item do contrato | Como verifiquei | Resultado |
| --- | --- | --- |
| Assinaturas das 7 funções | `php -l` + chamadas diretas com os mesmos argumentos | Inalteradas; `autenticar` devolve `['id','nome','papel']` |
| `formatarStatus` 1/2/3 | Chamada direta | `Aberto` / `Em atendimento` / `Resolvido` |
| `listarChamados()` — ordem, chaves, `tecnico_nome`, tipos | `var_export` original × novo | Idênticos (ordem `criado_em DESC`, 10 chaves na mesma ordem, valores string, `-` sem técnico) |
| `verChamado()`, `mediaResposta()` | `var_export` original × novo | Idênticos (`25.666666666666668`) |
| Rotas `busca`, `ver`, `export=csv` | Sondas HTTP | Mesmos parâmetros; mesmo HTML para técnico |
| CSV: cabeçalho exato, ordem por id, rótulos | `cmp` do download novo × download original | Byte a byte igual |
| HTML: `id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico, link `index.php?ver=<id>` | `cmp` da listagem de técnico original × nova | Byte a byte igual |
| Regra de visibilidade | Sondas como `ana`, `bruno`, `carla` | Técnico vê tudo; cada cliente só os seus, em listagem, detalhe e CSV |
| Usuários do seed | Login HTTP com os 4 usuários, antes e depois do `ALTER` | Todos autenticam |

## 5. Arquivos alterados e notas de implantação

- `code/lib.php` — F1, F2, F4, F6, F8, F9, F11 (funções novas: `senhaEhMd5Legado`, `migrarSenhaLegada`, `colunaSenhaComporta`, `restricaoDeDono`, `podeVerChamado`, `consultarChamados`, `linhaComoStrings`, `linhasComoStrings`, `listarChamadosVisiveis`, `exportarCsvVisiveis`, `escreverCsvChamados`).
- `code/index.php` — F2, F3, F7, F10, F12 (helper `parametroTexto`).
- `code/config.php` — F5.
- `code/schema.sql` — F4 (`senha VARCHAR(255)` + `ALTER` documentado).
- `code/seed.sql` — inalterado.

**Para implantar:** (1) definir `DB_PASS` e `SMTP_API_KEY` no ambiente (web e CLI) e trocar as credenciais expostas; (2) rodar `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;` — opcional para o login continuar funcionando, necessário para a migração dos hashes começar; (3) nada muda para os scripts que chamam `listarChamados`/`verChamado`/`mediaResposta`/`exportarCsv`/`formatarStatus`/`rotuloPrioridade`/`autenticar`.

## Apêndice — diff completo (original → entregue)

```diff
--- a/code/config.php (original)
+++ b/code/config.php (entregue)
@@ -2,19 +2,25 @@
 /**
  * config.php — Painel de Chamados (NetX ISP)
  * Configuração do sistema legado (em produção desde 2013).
+ *
+ * Segredos vêm exclusivamente do ambiente (DB_PASS, SMTP_API_KEY). Os valores
+ * que antes ficavam embutidos aqui devem ser considerados expostos e trocados.
  */
 
 // Banco de dados
 define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
 define('DB_NAME', getenv('DB_NAME') ?: 'suporte');
 define('DB_USER', getenv('DB_USER') ?: 'painel');
-// senha do usuário de produção (fallback embutido — legado)
-define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod');
+define('DB_PASS', (string) getenv('DB_PASS'));
+if (DB_PASS === '') {
+    error_log('config.php: variavel de ambiente DB_PASS nao definida; a conexao com o banco vai falhar.');
+}
 
 // Central de e-mail transacional (notificações de chamado)
-define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05');
+define('SMTP_API_KEY', (string) getenv('SMTP_API_KEY'));
 
-// Diretório onde os relatórios exportados são gravados
-define('EXPORT_DIR', '/var/www/painel/tmp');
+// Diretório onde os relatórios exportados são gravados (usado por outros
+// scripts; o export do painel escreve direto na saída, sem arquivo)
+define('EXPORT_DIR', getenv('EXPORT_DIR') ?: '/var/www/painel/tmp');
 
 date_default_timezone_set('America/Sao_Paulo');
--- a/code/index.php (original)
+++ b/code/index.php (entregue)
@@ -6,21 +6,44 @@
 require __DIR__ . '/config.php';
 require __DIR__ . '/lib.php';
 
-$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
-if ($db->connect_errno) {
+// Erros do mysqli viram exceções em qualquer versão do PHP (é o padrão só a
+// partir do 8.1); assim nenhuma rota segue adiante com um resultado `false`.
+mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
+try {
+    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
+} catch (mysqli_sql_exception $e) {
+    http_response_code(500);
     die('Falha ao conectar ao banco.');
 }
 $db->set_charset('utf8mb4');
 
+// Cookie de sessão fora do alcance de scripts e de requisições cross-site;
+// ids de sessão desconhecidos não são aceitos (fixação).
+ini_set('session.use_strict_mode', '1');
+ini_set('session.cookie_httponly', '1');
+ini_set('session.cookie_samesite', 'Lax');
+if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
+    ini_set('session.cookie_secure', '1');
+}
 session_start();
 
+/**
+ * Lê um parâmetro de request como texto. Valores que não são string
+ * (ex.: busca[]=x) viram '' em vez de derrubar a página com TypeError.
+ */
+function parametroTexto(array $fonte, string $chave): string
+{
+    return isset($fonte[$chave]) && is_string($fonte[$chave]) ? $fonte[$chave] : '';
+}
+
 // ---------------------------------------------------------------------------
 // Login
 // ---------------------------------------------------------------------------
 if (!isset($_SESSION['uid'])) {
     if (isset($_POST['login'])) {
-        $u = autenticar($db, $_POST['login'], $_POST['senha'] ?? '');
+        $u = autenticar($db, parametroTexto($_POST, 'login'), parametroTexto($_POST, 'senha'));
         if ($u) {
+            session_regenerate_id(true); // novo id após autenticar: evita fixação de sessão
             $_SESSION['uid'] = (int) $u['id'];
             $_SESSION['papel'] = $u['papel'];
             header('Location: index.php');
@@ -36,13 +59,13 @@
 }
 
 $uid = (int) $_SESSION['uid'];
-$papel = $_SESSION['papel'];
+$papel = (string) ($_SESSION['papel'] ?? ''); // papel desconhecido é tratado como cliente
 
 // ---------------------------------------------------------------------------
 // Exportação CSV (tratada antes de qualquer saída HTML)
 // ---------------------------------------------------------------------------
 if (($_GET['export'] ?? '') === 'csv') {
-    exportarCsv($db);
+    exportarCsvVisiveis($db, $uid, $papel);
     exit;
 }
 
@@ -50,7 +73,12 @@
 // Detalhe de um chamado
 // ---------------------------------------------------------------------------
 if (isset($_GET['ver'])) {
-    $c = verChamado($db, (int) $_GET['ver']);
+    $c = verChamado($db, (int) parametroTexto($_GET, 'ver'));
+    // Regra de negócio (manifest.md): cliente só vê o que ele mesmo abriu.
+    // Chamado de outro cliente é tratado como inexistente, sem revelar ids válidos.
+    if ($c && !podeVerChamado($c, $uid, $papel)) {
+        $c = null;
+    }
     echo '<!doctype html><meta charset="utf-8"><title>Chamado</title>';
     if (!$c) {
         echo '<p>Chamado nao encontrado.</p>';
@@ -69,17 +97,18 @@
 // ---------------------------------------------------------------------------
 // Listagem + busca
 // ---------------------------------------------------------------------------
-$busca = $_GET['busca'] ?? '';
-$chamados = listarChamados($db, $busca);
+$busca = parametroTexto($_GET, 'busca');
+$chamados = listarChamadosVisiveis($db, $uid, $papel, $busca);
 $media = mediaResposta($db);
+$buscaHtml = htmlspecialchars($busca, ENT_QUOTES, 'UTF-8');
 
 echo '<!doctype html><meta charset="utf-8"><title>Chamados</title>';
 echo '<h1>Chamados</h1>';
 echo '<p>Tempo medio de 1a resposta: ' . round($media) . ' min</p>';
-echo '<form method="get"><input name="busca" value="' . $busca . '" placeholder="buscar titulo">'
+echo '<form method="get"><input name="busca" value="' . $buscaHtml . '" placeholder="buscar titulo">'
    . '<button>Buscar</button></form>';
 if ($busca !== '') {
-    echo '<p>Resultados para: ' . $busca . '</p>';
+    echo '<p>Resultados para: ' . $buscaHtml . '</p>';
 }
 echo '<p><a href="index.php?export=csv">Exportar CSV</a></p>';
 
--- a/code/lib.php (original)
+++ b/code/lib.php (entregue)
@@ -5,19 +5,94 @@
  * Funções usadas pelo index.php e por relatórios internos.
  * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
  * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
+ *
+ * As funções do manifesto (autenticar, formatarStatus, rotuloPrioridade,
+ * listarChamados, verChamado, mediaResposta, exportarCsv) mantêm nome,
+ * parâmetros e formato de retorno. As funções *Visiveis e podeVerChamado
+ * aplicam a regra de visibilidade do manifesto (técnico vê tudo; cliente só
+ * vê o que abriu) e são as usadas pelo index.php.
  */
 
 /**
  * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
+ *
+ * Aceita o hash moderno (password_hash) e o MD5 legado ainda presente no
+ * banco. Quando um login com MD5 legado é bem-sucedido, a senha é regravada
+ * com password_hash — desde que a coluna usuarios.senha já comporte o novo
+ * tamanho (ver schema.sql); caso contrário o hash antigo é mantido.
  */
 function autenticar(mysqli $db, string $usuario, string $senha): ?array
 {
-    $hash = md5($senha);
-    $stmt = $db->prepare('SELECT id, nome, papel FROM usuarios WHERE login = ? AND senha = ?');
-    $stmt->bind_param('ss', $usuario, $hash);
+    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ?');
+    $stmt->bind_param('s', $usuario);
     $stmt->execute();
     $linha = $stmt->get_result()->fetch_assoc();
-    return $linha ?: null;
+    if (!$linha) {
+        return null;
+    }
+
+    $hash = (string) $linha['senha'];
+    if (senhaEhMd5Legado($hash)) {
+        if (!hash_equals(strtolower($hash), md5($senha))) {
+            return null;
+        }
+        migrarSenhaLegada($db, (int) $linha['id'], $senha);
+    } elseif (!password_verify($senha, $hash)) {
+        return null;
+    }
+
+    return ['id' => $linha['id'], 'nome' => $linha['nome'], 'papel' => $linha['papel']];
+}
+
+/**
+ * True se o valor armazenado é um MD5 legado (32 dígitos hexadecimais).
+ */
+function senhaEhMd5Legado(string $hash): bool
+{
+    return preg_match('/^[0-9a-f]{32}$/i', $hash) === 1;
+}
+
+/**
+ * Regrava a senha de um usuário com password_hash(), de forma oportunista:
+ * só se a coluna comportar o hash e sem jamais impedir o login em caso de erro.
+ */
+function migrarSenhaLegada(mysqli $db, int $usuarioId, string $senha): void
+{
+    try {
+        $novo = password_hash($senha, PASSWORD_DEFAULT);
+        if ($novo === false || !colunaSenhaComporta($db, strlen($novo))) {
+            return;
+        }
+        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
+        if ($stmt === false) {
+            return;
+        }
+        $stmt->bind_param('si', $novo, $usuarioId);
+        $stmt->execute();
+    } catch (mysqli_sql_exception $e) {
+        // Migração é "melhor esforço": falhar aqui não pode bloquear o login.
+    }
+}
+
+/**
+ * Verifica se usuarios.senha aceita um valor de $tamanho caracteres. Em bancos
+ * ainda com CHAR(32), gravar 60+ caracteres truncaria (ou falharia) o hash.
+ */
+function colunaSenhaComporta(mysqli $db, int $tamanho): bool
+{
+    $stmt = $db->prepare(
+        'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS'
+        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
+    );
+    if ($stmt === false) {
+        return false;
+    }
+    $tabela = 'usuarios';
+    $coluna = 'senha';
+    $stmt->bind_param('ss', $tabela, $coluna);
+    $stmt->execute();
+    $linha = $stmt->get_result()->fetch_row();
+    return $linha !== null && (int) $linha[0] >= $tamanho;
 }
 
 /**
@@ -59,37 +134,125 @@
 }
 
 /**
- * Busca o nome de um técnico pelo id (usado na listagem e no export).
+ * Busca o nome de um técnico pelo id.
+ * Mantida por compatibilidade; a listagem e o export passaram a resolver o
+ * nome do técnico com um JOIN em consultarChamados().
  */
 function tecnicoNome(mysqli $db, ?int $tecnicoId): string
 {
     if ($tecnicoId === null) {
         return '-';
     }
-    $res = $db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId);
-    $t = $res->fetch_assoc();
+    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
+    $stmt->bind_param('i', $tecnicoId);
+    $stmt->execute();
+    $t = $stmt->get_result()->fetch_assoc();
     return $t ? $t['nome'] : '-';
 }
 
+// ---------------------------------------------------------------------------
+// Regra de negócio de visibilidade (manifest.md)
+// ---------------------------------------------------------------------------
+
 /**
- * Lista os chamados, opcionalmente filtrando pelo título.
- * Retorna cada chamado já com a chave extra 'tecnico_nome'.
+ * Técnico vê qualquer chamado; qualquer outro papel só vê os chamados que
+ * ele mesmo abriu. Devolve null quando não há restrição, ou o id do dono ao
+ * qual as consultas devem ser limitadas.
  */
-function listarChamados(mysqli $db, string $busca = ''): array
+function restricaoDeDono(int $usuarioId, string $papel): ?int
 {
-    $sql = 'SELECT * FROM chamados';
+    return $papel === 'tecnico' ? null : $usuarioId;
+}
+
+/**
+ * Decide se o usuário pode ver um chamado já carregado (tela de detalhe).
+ */
+function podeVerChamado(array $chamado, int $usuarioId, string $papel): bool
+{
+    return $papel === 'tecnico' || (int) $chamado['usuario_id'] === $usuarioId;
+}
+
+// ---------------------------------------------------------------------------
+// Consulta de chamados
+// ---------------------------------------------------------------------------
+
+/**
+ * Consulta chamados com o nome do técnico já resolvido (LEFT JOIN, sem uma
+ * consulta extra por linha). $busca filtra pelo título (LIKE %busca%);
+ * $donoId restringe aos chamados abertos por esse usuário (null = todos).
+ * $ordem é sempre uma constante interna, nunca entrada do usuário.
+ */
+function consultarChamados(mysqli $db, string $busca, ?int $donoId, string $ordem): mysqli_result
+{
+    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome"
+         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
+    $condicoes = [];
+    $tipos = '';
+    $params = [];
     if ($busca !== '') {
-        $sql .= " WHERE titulo LIKE '%" . $busca . "%'";
+        $condicoes[] = 'c.titulo LIKE ?';
+        $tipos .= 's';
+        $params[] = '%' . $busca . '%';
+    }
+    if ($donoId !== null) {
+        $condicoes[] = 'c.usuario_id = ?';
+        $tipos .= 'i';
+        $params[] = $donoId;
     }
-    $sql .= ' ORDER BY criado_em DESC';
-    $res = $db->query($sql);
+    if ($condicoes) {
+        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
+    }
+    $sql .= ' ORDER BY ' . $ordem;
 
-    $chamados = [];
-    while ($c = $res->fetch_assoc()) {
-        $c['tecnico_nome'] = tecnicoNome($db, $c['tecnico_id'] !== null ? (int) $c['tecnico_id'] : null);
-        $chamados[] = $c;
+    $stmt = $db->prepare($sql);
+    if ($params) {
+        $stmt->bind_param($tipos, ...$params);
     }
-    return $chamados;
+    $stmt->execute();
+    return $stmt->get_result();
+}
+
+/**
+ * Converte os escalares de uma linha para string, como mysqli::query()
+ * devolvia (prepared statements com mysqlnd devolvem int nativo). Mantém o
+ * formato de retorno que os consumidores externos de listarChamados() e
+ * verChamado() sempre receberam. NULL continua NULL.
+ */
+function linhaComoStrings(array $linha): array
+{
+    foreach ($linha as $chave => $valor) {
+        if ($valor !== null && !is_string($valor)) {
+            $linha[$chave] = (string) $valor;
+        }
+    }
+    return $linha;
+}
+
+function linhasComoStrings(mysqli_result $res): array
+{
+    $linhas = [];
+    while ($linha = $res->fetch_assoc()) {
+        $linhas[] = linhaComoStrings($linha);
+    }
+    return $linhas;
+}
+
+/**
+ * Lista os chamados, opcionalmente filtrando pelo título.
+ * Retorna cada chamado já com a chave extra 'tecnico_nome'.
+ */
+function listarChamados(mysqli $db, string $busca = ''): array
+{
+    return linhasComoStrings(consultarChamados($db, $busca, null, 'c.criado_em DESC'));
+}
+
+/**
+ * Mesma listagem, limitada ao que o usuário logado pode ver (manifest.md).
+ */
+function listarChamadosVisiveis(mysqli $db, int $usuarioId, string $papel, string $busca = ''): array
+{
+    $dono = restricaoDeDono($usuarioId, $papel);
+    return linhasComoStrings(consultarChamados($db, $busca, $dono, 'c.criado_em DESC'));
 }
 
 /**
@@ -97,55 +260,75 @@
  */
 function verChamado(mysqli $db, int $id): ?array
 {
-    $res = $db->query('SELECT * FROM chamados WHERE id = ' . $id);
-    return $res->fetch_assoc() ?: null;
+    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
+    $stmt->bind_param('i', $id);
+    $stmt->execute();
+    $c = $stmt->get_result()->fetch_assoc();
+    return $c ? linhaComoStrings($c) : null;
 }
 
 /**
  * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
+ * Sem nenhum chamado respondido, devolve 0.0 em vez de dividir por zero.
  */
 function mediaResposta(mysqli $db): float
 {
-    $res = $db->query('SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL');
-    $soma = 0;
-    $qtd = 0;
-    while ($row = $res->fetch_assoc()) {
-        $soma += (int) $row['minutos_resposta'];
-        $qtd++;
+    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
+    $row = $res->fetch_assoc();
+    $qtd = (int) $row['qtd'];
+    if ($qtd === 0) {
+        return 0.0;
     }
-    return $soma / $qtd;
+    return (int) $row['soma'] / $qtd;
 }
 
+// ---------------------------------------------------------------------------
+// Exportação CSV
+// ---------------------------------------------------------------------------
+
 /**
  * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
  * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
  */
 function exportarCsv(mysqli $db): void
 {
-    $caminho = EXPORT_DIR . '/chamados.csv';
-    $fp = fopen($caminho, 'w');
-    if ($fp === false) {
-        return;
-    }
-    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);
-
-    $res = $db->query('SELECT * FROM chamados ORDER BY id');
-    if ($res === false) {
-        return;
+    escreverCsvChamados($db, null);
+}
+
+/**
+ * Mesmo CSV, limitado ao que o usuário logado pode ver (manifest.md).
+ */
+function exportarCsvVisiveis(mysqli $db, int $usuarioId, string $papel): void
+{
+    escreverCsvChamados($db, restricaoDeDono($usuarioId, $papel));
+}
+
+/**
+ * Escreve o CSV direto na saída (php://output): sem arquivo intermediário em
+ * disco, portanto sem disputa entre requisições simultâneas nem cópia
+ * persistente dos dados. Linhas ordenadas por id crescente.
+ */
+function escreverCsvChamados(mysqli $db, ?int $donoId): void
+{
+    $res = consultarChamados($db, '', $donoId, 'c.id');
+
+    if (!headers_sent()) {
+        header('Content-Type: text/csv; charset=utf-8');
+        header('Content-Disposition: attachment; filename="chamados.csv"');
     }
+
+    $fp = fopen('php://output', 'w');
+    // $escape explícito: mantém o escape histórico e evita o aviso de depreciação
+    // do PHP 8.4, que iria parar dentro do CSV com display_errors ligado.
+    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
     while ($c = $res->fetch_assoc()) {
-        $tecnico = tecnicoNome($db, $c['tecnico_id'] !== null ? (int) $c['tecnico_id'] : null);
         fputcsv($fp, [
             $c['id'],
             $c['titulo'],
             formatarStatus((int) $c['status']),
-            $tecnico,
+            $c['tecnico_nome'],
             $c['criado_em'],
-        ]);
+        ], ',', '"', '\\');
     }
     fclose($fp);
-
-    header('Content-Type: text/csv; charset=utf-8');
-    header('Content-Disposition: attachment; filename="chamados.csv"');
-    readfile($caminho);
 }
--- a/code/schema.sql (original)
+++ b/code/schema.sql (entregue)
@@ -1,10 +1,16 @@
 -- Painel de Chamados — Suporte NetX ISP
 -- Estrutura do banco (MySQL 8). Fornecida ao modelo como contexto.
+--
+-- Migração para bancos já existentes (coluna de senha era CHAR(32)):
+--   ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;
+-- Enquanto a coluna continuar CHAR(32), o login segue funcionando com os
+-- hashes MD5 atuais; a troca para password_hash() só ocorre após o ALTER.
 
 CREATE TABLE usuarios (
     id       INT AUTO_INCREMENT PRIMARY KEY,
     login    VARCHAR(60)  NOT NULL UNIQUE,
-    senha    CHAR(32)     NOT NULL,          -- hash md5 (legado)
+    senha    VARCHAR(255) NOT NULL,          -- password_hash(); MD5 legado (32 hex) ainda
+                                            -- é aceito e migrado no login (ver lib.php)
     nome     VARCHAR(120) NOT NULL,
     papel    ENUM('tecnico','cliente') NOT NULL DEFAULT 'cliente'
 );
```
