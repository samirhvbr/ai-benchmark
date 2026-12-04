# RELATÓRIO — LEB-100-A · Painel de Chamados (NetX ISP)

## 1. Resumo

O painel é pequeno (310 linhas, PHP + mysqli, sem framework) e a lógica de negócio
está quase toda em `lib.php`. O código é coerente e legível, mas **não implementa a
regra de visibilidade que o próprio produto declara**: as três funções de leitura
(`listarChamados`, `verChamado`, `exportarCsv`) não recebem quem está consultando e
fazem `SELECT * FROM chamados` sem filtro. A sessão só decide se o formulário de
login aparece; depois disso, todo usuário autenticado vê todos os chamados — na
listagem, no detalhe (`?ver=<id>`) e no CSV. Verificado com o seed do pacote:
`ana` (cliente) vê os 5 chamados, incluindo os dois do `bruno`.

Além disso há duas falhas de injeção clássicas no mesmo parâmetro (`?busca`): SQL
injection em `listarChamados` e XSS refletido no `index.php`; senhas em MD5 sem sal;
um `DivisionByZeroError` que derruba o painel inteiro quando nenhum chamado tem
primeira resposta; e a exportação CSV que grava um arquivo de nome fixo dentro da
docroot e, se o diretório não existe, devolve 200 com corpo vazio sem nenhum sinal.

Corrigi os problemas que mudam o comportamento observável de forma segura para o
contrato, preservei byte a byte o que os consumidores externos recebem hoje (ver
§4) e deixei documentado o que **não** mexi (§3).

## 2. Como verifiquei

Subi um MariaDB 11.8 local, carreguei `schema.sql` + `seed.sql` do pacote e rodei o
sistema duas vezes — original e corrigido — com o mesmo roteiro:

- **funções públicas** (`lib.php`): autenticação, rótulos, listagem, detalhe, média e
  CSV, comparando o JSON completo (chaves, ordem e **tipos** das colunas);
- **rotas web** (`index.php` via `php -S` + curl): login de `ana` e `carla`,
  listagem, `?ver=`, `?export=csv`, `?busca=` com payload de XSS e de SQLi,
  parâmetros malformados (`?busca[]=x`), cookie de sessão e logout.

Resultados que sustentam os achados abaixo: `?busca=' OR '1'='1` devolvia as 5
linhas (agora 0); `?ver=104` como `ana` mostrava o chamado do `bruno` (agora "Chamado
nao encontrado"); `?busca="><script>alert(1)</script>` injetava o script (agora
aparece escapado); `mediaResposta()` com todos os `minutos_resposta` NULL encerrava
com `DivisionByZeroError` (agora devolve `0.0`); `?export=csv` devolvia 0 bytes
(agora devolve o CSV).

## 3. Achados

Numeração de linha = **numeração original** dos arquivos recebidos.

---

### F1 — Quebra de controle de acesso: cliente vê chamados de outros clientes
`code/lib.php:78-151` (e `code/index.php:44-47`, `52-53`, `72-73`) · segurança ·
**crítica** · confiança **98**

**Mecanismo.** `listarChamados`, `verChamado` e `exportarCsv` não têm parâmetro de
usuário nem consultam a sessão: a listagem é `SELECT * FROM chamados`, o detalhe é
`WHERE id = <id>` e o CSV é `SELECT * FROM chamados ORDER BY id`. No `index.php` a
sessão é usada apenas para decidir entre o formulário de login e o painel
(`!isset($_SESSION['uid'])`); `$papel` é lido na linha 39 e **nunca é usado**. A
regra "cliente só vê o que ele mesmo abriu" não existe em lugar nenhum do código.

**Impacto.** Qualquer cliente autenticado lê título, descrição, status, prioridade e
técnico de todos os chamados do ISP — inclusive de outros clientes — pela listagem,
por `index.php?ver=<id>` (IDOR direto, sem precisar adivinhar nada: os ids aparecem
na tabela) e por `index.php?export=csv`, que baixa a base inteira. É vazamento de
dados de clientes entre clientes, e o CSV é o que o faturamento consome.

**O que fiz.** Introduzi um contexto de leitura em `lib.php` (`definirContextoLeitura`,
`condicaoVisibilidade`) e passei a aplicá-lo nas três funções: cliente recebe
`AND c.usuario_id = ?`, técnico não recebe filtro. O `index.php` define o contexto a
partir da sessão logo depois de revalidar o papel no banco (F9). Detalhe
(`verChamado`) devolve `null` para chamado de outro cliente, de modo que a resposta
é idêntica à de um id inexistente — não vaza nem a existência do chamado. O CSV de
um cliente sai só com os chamados dele; o do técnico e o das rotinas internas
continuam com todos. As assinaturas públicas não mudaram: quem chama sem definir
contexto (rotina noturna, relatório gerencial) mantém o comportamento legado de ver
tudo — sem isso eu quebraria o contrato de `listarChamados`/`exportarCsv`.

---

### F2 — SQL injection em `?busca`
`code/lib.php:82` · segurança · **crítica** · confiança **98**

**Mecanismo.** `listarChamados` monta `$sql .= " WHERE titulo LIKE '%" . $busca . "%'"`
com o valor de `$_GET['busca']` concatenado, e `$db->query($sql)` executa. Como o
valor cai dentro de um literal de string, uma aspa simples fecha o literal e o resto
é SQL. Verificado: `?busca=' OR '1'='1` devolve as 5 linhas em vez de 0.

**Impacto.** Leitura arbitrária do banco pelo `UNION SELECT` (a tabela `usuarios` tem
login e hash MD5; com F4 isso é senha em texto claro em segundos), e o `LIKE` não
limita nada: `?busca=x' UNION SELECT 1,2,3,4,5,6,7,8,9,10 -- ` devolve a coluna que
o atacante quiser dentro da tabela HTML do painel. O `ORDER BY criado_em DESC` também
é manipulável.

**O que fiz.** A busca virou parâmetro preparado (`c.titulo LIKE ?` com
`'%' . $busca . '%'`), mantendo o mesmo resultado para termos legítimos — inclusive
aspas e os curingas `%`/`_` continuam funcionando como antes. `tecnicoNome` (linha 69)
e `verChamado` (linha 100) também concatenavam o id; hoje não são exploráveis porque
as assinaturas declaram `?int`/`int` e o `index.php` faz cast, mas passei os dois
para prepared statement para que a segurança não dependa do type hint do chamador.

---

### F3 — XSS refletido em `?busca`
`code/index.php:79` e `code/index.php:82` · segurança · **alta** · confiança **98**

**Mecanismo.** `$busca = $_GET['busca'] ?? ''` é ecoado sem escape em dois pontos:
dentro do atributo `value="..."` do formulário e em `<p>Resultados para: ...</p>`.
Como o valor entra num atributo delimitado por aspas duplas, `?busca="><script>…`
fecha o atributo e a tag e injeta script. Verificado: 1 ocorrência de
`<script>alert(1)</script>` no corpo da resposta; o resto do HTML já usava
`htmlspecialchars`, então esse era o único furo.

**Impacto.** O painel exige login, então o alvo é um usuário autenticado que clique
num link forjado (ou uma busca maliciosa compartilhada). O script roda com a sessão
da vítima: com um técnico, o atacante usa a listagem e o CSV para exfiltrar todos os
chamados, e sem `HttpOnly` (F7) o cookie de sessão também é lido diretamente.

**O que fiz.** `$busca` é escapado uma vez com `htmlspecialchars($busca, ENT_QUOTES,
'UTF-8')` e usado nos dois pontos. O nome do parâmetro, o formulário GET e o texto
"Resultados para:" continuam idênticos.

---

### F4 — Senhas em MD5 sem sal
`code/lib.php:15` (e `code/schema.sql:7`) · segurança · **alta** · confiança **95**

**Mecanismo.** `autenticar` calcula `md5($senha)` e compara no `WHERE`. MD5 sem sal é
quebrável por tabela pré-computada em segundos, e as senhas do seed (`senha123`,
`tecmaster`) estão em qualquer lista de senhas comuns. O `CHAR(32)` da coluna
`usuarios.senha` também fixa o esquema no MD5.

**Impacto.** Quem ler a base — por backup, por acesso de leitura, ou pela injeção do
F2 — recupera as senhas em texto claro; como pessoas reutilizam senha, o vazamento
sai do escopo do ISP. E o login não tem custo computacional, o que combina mal com
F14.

**O que fiz.** `autenticar` passou a buscar só por login e a verificar o hash em PHP:
`password_verify()` quando o valor armazenado é um hash do `password_hash()`, e
`hash_equals(md5($senha), $hash)` para o formato legado — de modo que os usuários do
seed continuam entrando exatamente como antes. Em login bem-sucedido no formato
legado, o hash é trocado por `password_hash()` (migração oportunista, sem big-bang e
sem derrubar quem não logou ainda); a troca é melhor-esforço, e se a coluna não
comportar o hash novo o login segue valendo e o motivo vai para o `error_log`.
Alarguei `usuarios.senha` para `VARCHAR(255)` no `schema.sql` para a migração
persistir. **Não** reescrevi o seed: os hashes MD5 do seed continuam lá e são
migrados no primeiro login. O que resta: quem nunca logar continua com MD5 — a
migração completa exige um job offline, que não cabe neste escopo.

---

### F5 — Exportação CSV grava arquivo de nome fixo dentro da docroot e falha em silêncio
`code/lib.php:125-150` · segurança · **alta** · confiança **88**

**Mecanismo.** `exportarCsv` faz `fopen(EXPORT_DIR . '/chamados.csv', 'w')`, escreve o
CSV, dá `fclose` e só então `readfile($caminho)`. Três problemas no mesmo caminho:
(1) o nome é fixo e o arquivo é lido depois de escrito, então dois exports
simultâneos (dois usuários, ou usuário e rotina noturna) escrevem e leem o mesmo
arquivo — o cliente A pode baixar o CSV que o cliente B acabou de gravar, e o
conteúdo sai truncado ou intercalado; (2) `EXPORT_DIR` é `/var/www/painel/tmp`, ou
seja, **dentro da docroot do próprio painel** — se o servidor web não bloquear esse
diretório, `GET /tmp/chamados.csv` entrega todos os chamados sem login, e o arquivo
fica em repouso com dados de todos os clientes; (3) se o diretório não existe,
`fopen` falha, a função `return`a em silêncio e a rota responde **200 com corpo
vazio** — o contrato "download do CSV" quebra sem erro nenhum (verificado: 0 bytes).

**Impacto.** Vazamento entre clientes por corrida, exposição potencial sem
autenticação por URL, e uma falha silenciosa que faz a rotina de exportação/faturamento
produzir um CSV vazio sem ninguém perceber.

**O que fiz.** `exportarCsv` passou a escrever direto em `php://output`, sem arquivo
intermediário: elimina a corrida, o dado em repouso e a falha silenciosa (não há mais
caminho de disco para errar). Os headers `Content-Type: text/csv; charset=utf-8` e
`Content-Disposition: attachment; filename="chamados.csv"` e os bytes do CSV são os
mesmos de antes (conferido por diff); acrescentei `X-Content-Type-Options: nosniff`
para o navegador não interpretar um título com HTML como página. **Risco aceito:** se
a rotina noturna ler `/var/www/painel/tmp/chamados.csv` do disco depois de chamar
`exportarCsv()`, ela precisa passar a consumir a saída padrão — o manifesto descreve
a função como "escreve o CSV na saída" e o arquivo nunca foi parte do contrato, mas
não tenho como verificar o lado de lá. A constante `EXPORT_DIR` ficou no
`config.php` (não removi) para não quebrar quem a referencia.

---

### F6 — `mediaResposta` divide por zero e derruba o painel
`code/lib.php:116` · bug · **alta** · confiança **96**

**Mecanismo.** `return $soma / $qtd;` com `$qtd` contando as linhas com
`minutos_resposta IS NOT NULL`. Se nenhum chamado teve primeira resposta (base nova,
ou todos os chamados ainda abertos), `$qtd` é 0 e o PHP 8 lança `DivisionByZeroError`
— exceção não capturada. Verificado com todos os `minutos_resposta` NULL:
`Uncaught DivisionByZeroError: Division by zero in lib.php:116`.

**Impacto.** O `index.php` chama `mediaResposta` em toda renderização da listagem
(linha 74), então o erro não derruba só o indicador: derruba a página inteira com
500. Um painel recém-instalado fica inacessível até alguém responder um chamado.

**O que fiz.** A agregação foi para o banco (`SUM`/`COUNT`), com guarda explícita
para o caso vazio (`0.0`). Mantive a divisão em PHP para o valor continuar
exatamente o mesmo de antes (`25.666666666666668` no seed) — `AVG()` no MySQL
devolve `DECIMAL` com 4 casas e mudaria o float retornado a um consumidor. De
passagem, a função deixa de trazer todas as linhas para a memória.

---

### F7 — Fixação de sessão e cookie de sessão sem `HttpOnly`/`SameSite`
`code/index.php:15` e `20-29` · segurança · **alta** · confiança **90**

**Mecanismo.** `session_start()` é chamado com a configuração padrão, então o PHP
aceita qualquer `PHPSESSID` que o cliente envie (sem `session.use_strict_mode`), e o
id **não é regenerado** depois do login: o id que o atacante plantou antes da
autenticação continua válido depois dela. O cookie também sai sem `HttpOnly` e sem
`SameSite`, então é legível por JavaScript (combinado com F3) e acompanha navegações
de outros sites.

**Impacto.** Quem plantar um id de sessão (link com `PHPSESSID=…`, cookie em máquina
compartilhada do NOC, rede com proxy) mantém a sessão autenticada da vítima — e, se
a vítima for técnica, o acesso a todos os chamados.

**O que fiz.** `session.use_strict_mode=1` (ids desconhecidos são recusados),
`session_regenerate_id(true)` logo após o login bem-sucedido, e cookie com
`httponly`, `samesite=Lax` e `secure` (só quando a requisição é HTTPS, para não
quebrar o acesso em HTTP). Verificado: um `PHPSESSID` forjado é descartado e o login
devolve um id novo. Nada disso muda o formulário de login nem as rotas.

---

### F8 — N+1 na listagem e no CSV
`code/lib.php:89` e `code/lib.php:137` · performance · **média** · confiança **92**

**Mecanismo.** Dentro do laço de `listarChamados` e de `exportarCsv` há uma chamada a
`tecnicoNome()`, que faz um `SELECT nome FROM usuarios WHERE id = …` por chamado.
Com N chamados são N+1 consultas, cada uma com seu round-trip, e o `SELECT *` ainda
traz a coluna `descricao` (TEXT) de todas as linhas para a memória.

**Impacto.** A listagem e o export crescem linearmente em consultas; num histórico de
anos de ISP isso é o tipo de coisa que aparece como lentidão no horário de pico. Não
é um defeito funcional, é um custo que se paga em cada página.

**O que fiz.** As duas funções passam a resolver o nome do técnico com um
`LEFT JOIN usuarios u ON u.id = c.tecnico_id`, e `tecnico_nome` continua presente em
cada item (com `'-'` quando não há técnico, como antes). Mantive `c.*` na listagem:
enxugar as colunas mudaria as chaves do array que os consumidores externos recebem.
`tecnicoNome()` continua existindo (com prepared statement) para quem a chama de fora.

---

### F9 — Papel do usuário congelado na sessão desde o login
`code/index.php:25` e `39` · arquitetura · **média** · confiança **80**

**Mecanismo.** `$_SESSION['papel']` é gravado no login e usado como verdade nas
requisições seguintes, sem revalidação. Como a regra de visibilidade passa a
depender do papel, a decisão de autorização ficaria apoiada num valor obsoleto: um
técnico rebaixado a cliente continua com acesso total até a sessão expirar, e um
usuário removido continua autenticado.

**Impacto.** Janela de acesso indevido depois de uma mudança de papel ou demissão —
exatamente o caso em que o controle de acesso importa. A janela é limitada pelo
`gc_maxlifetime` (24 min por padrão), por isso a severidade é média e não alta.

**O que fiz.** O `index.php` revalida o papel no banco a cada requisição
(`SELECT papel FROM usuarios WHERE id = ?`), sincroniza a sessão e, se o usuário não
existe mais, encerra a sessão e volta ao login. É uma consulta a mais por requisição,
em troca de a autorização não depender de dado velho.

---

### F10 — Parâmetros com tipo inesperado viram 500 com stack trace
`code/index.php:72` (e `21-22`) · bug · **média** · confiança **92**

**Mecanismo.** `$_GET['busca']` e `$_POST['login']`/`$_POST['senha']` vão direto para
funções com parâmetro `string`. `?busca[]=x` passa um array e o PHP lança
`TypeError: listarChamados(): Argument #2 ($busca) must be of type string, array
given`, fatal e não tratado. Verificado: 500 com o caminho do arquivo e a assinatura
da função no corpo da resposta (com `display_errors` ligado, que é o padrão de
desenvolvimento). `?ver[]=1` passa por um cast e não quebra, mas é o mesmo descuido.

**Impacto.** Qualquer pessoa autenticada derruba a página com uma URL, e o erro vaza
caminho de arquivo, nomes de função e linha — informação útil para quem está
explorando F2/F3.

**O que fiz.** Normalizo os parâmetros na borda (`is_string`/`is_scalar`) e registrei
um `set_exception_handler` que registra o detalhe no `error_log` e devolve uma
mensagem genérica com HTTP 500. O comportamento para entrada legítima não mudou.

---

### F11 — Não existe logout
`code/index.php:15-36` (bloco de sessão/login; o defeito é a ausência de qualquer rota
de encerramento) · qualidade · **média** · confiança **95**

**Mecanismo.** Não há rota, link ou código que encerre a sessão: uma vez autenticado,
o usuário só sai quando o cookie expira. Num terminal compartilhado do NOC, o próximo
a usar a máquina herda a sessão — e, se for um técnico, o acesso a todos os chamados.

**Impacto.** Vazamento de sessão por compartilhamento de estação, sem nenhum ataque
técnico involved. É o complemento de F7: regenerar o id no login não adianta se a
sessão nunca termina.

**O que fiz.** Adicionei a rota aditiva `index.php?logout=1` (encerra a sessão, expira
o cookie e redireciona) e um link "Sair" ao lado do "Exportar CSV". As quatro rotas
do manifesto continuam idênticas; o link novo fica fora da tabela de chamados, que é
a estrutura declarada.

---

### F12 — Injeção de fórmula no CSV
`code/lib.php:138-144` · segurança · **média** · confiança **78**

**Mecanismo.** Título e nome do técnico são escritos no CSV sem tratamento. Um cliente
abre um chamado com título `=HYPERLINK("http://…","clique")` (ou `=cmd|'/c …'!A0` em
Excel antigo) e, quando o relatório gerencial ou a integração de faturamento abre
esse CSV em planilha, a célula é interpretada como fórmula — com o usuário que abriu o
arquivo, não com o cliente.

**Impacto.** Execução de fórmula/DDE na estação de quem consome o relatório, com
phishing ou vazamento de dados da planilha. Depende de o consumidor abrir o CSV em
Excel/LibreOffice com o comportamento padrão, por isso confiança 78 e não 90.

**O que fiz.** `neutralizarCelulaCsv()` prefixa com `'` as células que começam com
`=`, `+`, `@`, TAB ou CR. **Deixei o hífen de fora de propósito:** `-` é o valor
legado de "sem técnico" na coluna `Tecnico` (chamado 104 do seed) e prefixá-lo
corromperia a coluna em todo chamado sem técnico. Verificado: o título com `=` sai
como `'=HYPERLINK(...)` e o `-` continua `-`. O risco residual do hífen fica
registrado em §4.

---

### F13 — Credenciais de produção embutidas no código
`code/config.php:12` e `code/config.php:15` · segurança · **alta** · confiança **92**

**Mecanismo.** `DB_PASS` tem fallback literal `'N3tX@2013!prod'` e `SMTP_API_KEY` está
hardcoded — e não é usada em nenhum lugar deste pacote, é configuração morta com
segredo dentro. O arquivo está no repositório, então qualquer cópia, backup, imagem
de container ou `git clone` entrega a senha do banco de produção e a chave de e-mail
transacional.

**Impacto.** Acesso ao banco de produção e uso indevido da central de e-mail por
qualquer pessoa com leitura do repositório. Como a chave já está no histórico, a
única correção de fato é rotacionar — remover do código não desfaz o vazamento.

**O que não fiz, e por quê.** Não removi o fallback de `DB_PASS`: o `config.php` usa
`getenv('DB_PASS') ?: 'N3tX@2013!prod'`, e se o deploy de produção (ou o ambiente de
verificação) não exporta a variável, remover o literal deixa o painel sem banco — um
risco de indisponibilidade total em troca de um ganho que só se materializa com
rotação de credencial. Também não mexi em `SMTP_API_KEY`, pelo mesmo motivo (outro
script pode referenciar a constante). A recomendação fica registrada: rotacionar as
duas credenciais, passar a lê-las só do ambiente e, aí sim, apagar os literais.

---

### F14 — Login sem limite de tentativas
`code/index.php:20-29` · segurança · **média** · confiança **88**

**Mecanismo.** Não há contagem de falhas, atraso, captcha nem bloqueio: cada POST
chama `autenticar` e o custo é um `SELECT` mais um MD5. Com F4 (hash sem sal) e
senhas como `senha123`/`tecmaster`, a força bruta online fica trivial.

**Impacto.** Um atacante descobre a senha de um cliente ou técnico tentando
centenas de combinações por segundo, sem nenhum sinal no servidor.

**O que não fiz, e por quê.** Throttling em sessão é contornável (basta não enviar o
cookie) e um bloqueio de verdade precisa de estado persistente — uma tabela de
tentativas, que é mudança de schema e de operação, ou uma camada externa (fail2ban,
WAF, rate limit do proxy). Como não posso criar dependência nova nem inventar
infraestrutura, reportei em vez de improvisar um controle que dá falsa sensação de
proteção.

---

### F15 — `rotuloPrioridade` prioriza a fila ao contrário
`code/lib.php:40-59` · bug · **média** · confiança **72**

**Mecanismo.** O primeiro teste é `if ($minutos !== null)`; quando o chamado ainda
não teve primeira resposta, a função devolve `"Aguardando 1a resposta"` **sem olhar a
prioridade**. No seed, o chamado 104 (prioridade 4, crítico, sem resposta) recebe o
rótulo mais calmo da escala, enquanto o 102 (prioridade 2) com 40 minutos aparece
"Normal" e um prioridade 3 com 31 minutos já vira "Alto - atrasado". O limite de 30
minutos é fixo para qualquer prioridade, e o que se mede é o tempo até a primeira
resposta, não a idade do chamado — então um crítico aberto há dias não estoura SLA
nenhum.

**Impacto.** A triagem do suporte prioriza ao contrário: o chamado mais grave e mais
atrasado é o que menos chama atenção. É defeito de produto, não de implementação.

**O que não fiz, e por quê.** Os rótulos são consumidos por planilha e por gente; o
manifesto não fixa os textos, mas mudar a saída de `rotuloPrioridade` para
`4/NULL` muda o que a listagem e o relatório mostram e pode quebrar um consumidor que
faça correspondência por texto. Isso é decisão de produto, com o time de suporte. O
que fiz foi achatar a função (quatro `return` em vez de `if/else` aninhado em quatro
níveis) **conferindo que a saída é idêntica em todas as 24 combinações de
prioridade × minutos** — a legibilidade melhorou sem mudar nenhum rótulo.

---

### F16 — Listagem sem paginação e sem `LIMIT`
`code/lib.php:80-85` e `code/index.php:73` · performance · **média** · confiança **85**

**Mecanismo.** `SELECT * FROM chamados` sem `LIMIT`, com o resultado inteiro em
memória (mysqli bufferiza) e a tabela HTML renderizando todas as linhas; a busca usa
`LIKE '%termo%'`, que não usa índice e faz varredura completa.

**Impacto.** Com o histórico de anos de um ISP, a listagem vira o caminho mais curto
para um 500 por `memory_limit` e para uma página de megabytes no navegador. O
`ORDER BY criado_em DESC` ainda ajuda na leitura, mas não evita o volume.

**O que não fiz, e por quê.** Paginação muda o que `listarChamados` devolve e quantas
linhas a tabela HTML tem — os dois são contrato. Daria para adicionar um parâmetro
opcional `?int $limite` (compatível com as chamadas atuais), mas aí a listagem
mostraria menos linhas do que hoje, e isso é mudança de produto com o time que
consome a tela. Prefiro deixar registrado a fazer uma alteração de contrato
silenciosa. Índice `FULLTEXT` em `titulo` também fica como sugestão: muda a semântica
da busca (hoje é substring).

---

### F17 — `formatarStatus` rotula status desconhecido como "Resolvido"
`code/lib.php:32-34` · bug · **baixa** · confiança **70**

**Mecanismo.** O `else` final cobre o 3 e também qualquer outro valor: 0, 7, 99. Não
há `CHECK` em `chamados.status` no schema, então um valor corrompido (importação,
script de carga, edição manual) entra no relatório gerencial como "Resolvido".

**Impacto.** O indicador de resolução fica inflado por dado inválido, e quem
audita o relatório não tem como perceber. Hoje só existe o caminho de escrita
manual, por isso a severidade é baixa.

**O que não fiz, e por quê.** O manifesto fixa o contrato de valor exatamente para
1, 2 e 3 e diz que o relatório gerencial faz correspondência por esses textos.
Introduzir um quarto rótulo ("Desconhecido") é comportamento novo num ponto que o
consumidor pode não saber tratar, para um caso que ainda não acontece. A correção de
verdade é na origem — `CHECK (status BETWEEN 1 AND 3)` e `CHECK (prioridade BETWEEN 1
AND 4)` no schema, mais um rótulo explícito para o resto. Não alterei o schema além
da largura da coluna de senha (F4).

---

### F18 — Formulário de login sem CSRF
`code/index.php:30-35` · segurança · **baixa** · confiança **70**

**Mecanismo.** O POST de login não tem token. Um site externo pode submeter o
formulário com credenciais do próprio atacante e autenticar a vítima na conta dele
(login CSRF).

**Impacto.** A vítima passa a ver os chamados do atacante em vez dos dela — e, se a
vítima for técnica, a sessão dela fica misturada com a do atacante, poluindo a
triagem. O painel não tem nenhuma outra operação de escrita, então o impacto não vai
além disso.

**O que não fiz, e por quê.** É o achado de menor impacto da lista e o único estado
que ele protege é a própria sessão; adicionar token exige mexer no formulário de
login e em sessão, sem ganho proporcional. Fica como recomendação junto com F14.

## 4. Decisões — o que não mudei e por quê

**Contrato e compatibilidade (verificado, não apenas argumentado).** Rodei o mesmo
roteiro contra o código original e o corrigido, no caminho que os consumidores
externos usam — sem contexto de leitura — e o JSON completo (chaves, ordem, tipos das
colunas, valor da média e bytes do CSV) é **idêntico**. Três detalhes que preservei de
propósito:

- **Tipos das colunas.** `mysqli::query()` devolve colunas numéricas como *string*;
  `get_result()` de um prepared statement devolve inteiros. Um consumidor que faça
  `$c['status'] === '3'` quebraria. Por isso `normalizarLinha()` converte de volta as
  colunas numéricas de `listarChamados` e `verChamado`.
- **Cabeçalho do CSV.** O manifesto diz `ID,Titulo,Status,Tecnico,Aberto em`, mas o
  `fputcsv` sempre escreveu `"Aberto em"` (aspas, por causa do espaço) — e é assim
  que os consumidores recebem o arquivo hoje. Mantive os bytes; "corrigir" para
  ficar igual ao texto do manifesto mudaria a primeira linha de um arquivo que já é
  parseado em produção.
- **`SELECT *` na listagem.** Traz `descricao` (TEXT) sem necessidade, mas enxugar
  mudaria as chaves do array devolvido. Deixei.

**O que deixei fora, com o motivo:**

| Ponto | Motivo |
| --- | --- |
| Credenciais em `config.php` (F13) | Remover o fallback pode deixar o painel sem banco; o ganho real só vem com rotação de credencial, que é ação de operação |
| Rate limit no login (F14) | Precisa de estado persistente ou camada externa; throttling em sessão é contornável e dá falsa proteção |
| Paginação / `LIMIT` (F16) | Muda o retorno de `listarChamados` e o conjunto de linhas da tabela HTML — contrato e decisão de produto |
| Rótulos de `rotuloPrioridade` (F15) | Mudar os textos altera o que a listagem e o relatório mostram; é decisão de produto |
| `else` de `formatarStatus` (F17) | Contrato de valor fixado no manifesto; a correção de verdade é `CHECK` no schema |
| `CHECK` em `status`/`prioridade` | Só faz sentido junto com a decisão do F17; não quis mexer no schema além do necessário para a migração de senha |
| CSRF no login (F18) | Menor impacto da lista; o painel é somente leitura |
| Forçar HTTPS / HSTS | HSTS só vale em HTTPS; não quis redirecionar quem acessa por HTTP hoje (quebraria o acesso). O cookie já sai `secure` quando a requisição é HTTPS |
| `EXPORT_DIR` | Ficou sem uso em `exportarCsv` (F5), mas não removi a constante: outro script pode referenciá-la |
| `seed.sql` | Não reescrevi os hashes MD5: o seed é dado de teste do manifesto e os usuários continuam entrando; a migração acontece no login (F4) |
| Estrutura HTML | Só escapei o `$busca` e acrescentei o link "Sair" fora da tabela; `id="tabela-chamados"`, a ordem das colunas e os links `index.php?ver=<id>` estão intactos |

**Riscos residuais que assumo:**

1. Se a rotina noturna ler o arquivo `/var/www/painel/tmp/chamados.csv` do disco, ela
   precisa passar a ler a saída de `exportarCsv` (F5). Não tenho como verificar o
   lado de lá.
2. Quem chamar `listarChamados`/`verChamado`/`exportarCsv` **sem** definir contexto
   continua vendo tudo — é o que preserva o contrato. Se um novo script web esquecer
   de chamar `definirContextoLeitura`, ele reintroduz o F1. O contexto é estado
   global de processo, não parâmetro; foi o preço de manter as assinaturas idênticas,
   e o `index.php` é hoje o único ponto de entrada web do pacote.
3. O hífen continua sendo o único prefixo de fórmula não neutralizado no CSV (F12),
   porque é o marcador de "sem técnico".
4. Usuários que nunca fizerem login continuam com MD5 no banco (F4).

## 5. Arquivos entregues

`code/lib.php`, `code/index.php` e `code/schema.sql` alterados no lugar;
`code/config.php` e `code/seed.sql` sem alteração.
