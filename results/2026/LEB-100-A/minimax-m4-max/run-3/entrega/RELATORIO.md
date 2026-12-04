# RELATÓRIO — LEB-100-A · Painel de Chamados (NetX ISP)

## 1. Resumo

O painel é um sistema pequeno (2 arquivos PHP, 310 linhas) e funcionando, mas com
**três falhas de segurança exploráveis sem autenticação prévia de privilégio** e
**uma rota declarada quebrada**:

- injeção de SQL na busca, que permite extrair a tabela `usuarios` inteira
  (login + hash de senha + papel) por `index.php?busca=`;
- a regra de visibilidade do manifesto **não está implementada**: qualquer
  cliente lista, abre e exporta os chamados de todos os outros;
- senhas em MD5 sem sal, comparadas dentro do SQL;
- a rota `index.php?export=csv` **não devolve CSV** quando `EXPORT_DIR` não
  existe — devolve um aviso do PHP com o caminho absoluto do servidor.

Correções aplicadas: prepared statements em todas as consultas, filtro de
visibilidade por papel na camada de dados, migração transparente de MD5 para
`password_hash()`, CSV escrito direto na saída (sem arquivo temporário),
divisão por zero eliminada, XSS refletido escapado, sessão regenerada no login,
cookie com `HttpOnly`/`SameSite`, validação de parâmetros, tratamento de erro
sem vazamento de pilha, logout e eliminação do N+1.

**Contrato do manifesto preservado**: assinatura e retorno das 7 funções
públicas, rótulos de status, rotas, cabeçalho e ordenação do CSV, estrutura da
tabela HTML e a regra de visibilidade. O CSV entregue é **byte a byte idêntico**
ao anterior para os dados de seed (`md5 d47e847d3a34533070accf8a9542a76a`,
399 bytes) e `mediaResposta()` devolve **o mesmo double** (bits
`abaaaaaaaaaa3940`).

## 2. Ambiente e método de verificação

Não havia banco acessível para o usuário do ambiente, então subi uma instância
MariaDB 11.8 própria (`127.0.0.1:3399`), carreguei `code/schema.sql` +
`code/seed.sql` e comparei o comportamento **original × corrigido** no mesmo
banco, em três níveis:

1. **lib.php em CLI** — dump determinístico de cada função pública (valores,
   tipos PHP, bytes do CSV, bits do double) e `diff` entre as duas versões;
2. **HTTP real** (`php -S`, PHP 8.4.26, `display_errors=1`) — login, listagem,
   detalhe, busca, export, logout, payloads de ataque, `Set-Cookie`;
3. **Banco** — hash armazenado antes/depois do login, log geral para contar
   queries, e um banco com o schema **antigo** (`CHAR(32)`) para testar a
   migração de senha sem travar login.

Os números citados em cada achado vêm dessas execuções, não de leitura de
código. O pacote original foi guardado em `/tmp/work/orig` para o diff.

## 3. Achados

### F1 — Injeção de SQL em `listarChamados` via `busca` — **crítica** · confiança 99 · corrigido

**Onde:** `code/lib.php:78-93` (concatenação na linha 82).

**Mecanismo:** o termo de busca é colado direto no SQL:
`$sql .= " WHERE titulo LIKE '%" . $busca . "%'"`. O `?busca=` é a única entrada
do usuário que chega ao banco sem parâmetro. Verificado no HTTP:
`?busca=zzz' UNION SELECT id,id,id,login,senha,papel,1,1,'2026-01-01' FROM usuarios -- `
devolveu na listagem as 4 linhas de `usuarios` com `login` na coluna *Titulo*,
o **hash MD5** na coluna *Descricao* e o `papel` na coluna *Status*. O
`%' OR '1'='1` simples já furta o filtro (5 linhas em vez de 1). Como o painel
não exige privilégio nenhum para buscar, o impacto é de qualquer cliente
autenticado — e a rota de busca é pública para quem tem conta de cliente.

**Impacto:** leitura arbitrária de qualquer tabela do banco `suporte`
(`usuarios`, `chamados`, e o que mais o usuário `painel` alcança), incluindo os
hashes de senha. Combinado com F3 (MD5), isso é recuperação de senha em claro
para todos os usuários.

**O que fiz:** a busca passou a ser parâmetro ligado
(`c.titulo LIKE ?` com `'%' . $busca . '%'`). Os três payloads acima agora
retornam **0 linhas** e são tratados como termo literal. `verChamado` e
`tecnicoNome` também foram para prepared statement (ver F11).

---

### F2 — A regra de visibilidade do manifesto não está implementada — **crítica** · confiança 97 · corrigido

**Onde:** `code/lib.php:78-102` e `123-151`; `code/index.php:52-67` e `88-96`.

**Mecanismo:** o manifesto declara que cliente só vê os próprios chamados e
técnico vê todos. O código não aplica isso em lugar nenhum: `listarChamados`,
`verChamado` e `exportarCsv` consultam a tabela `chamados` sem nenhum filtro de
dono. Pior, `index.php` calcula `$uid` e `$papel` (linhas 38-39) e **nunca usa
as duas variáveis** — a intenção existia e ficou pelo caminho. Verificado:
logado como `ana` (cliente, dona de 101/102/105), a listagem mostrou os **5**
chamados, `?ver=103` (de `bruno`) abriu normalmente com título e descrição, e
`?export=csv` baixou os 5. O mesmo vale para `?ver=` com qualquer id.

**Impacto:** vazamento horizontal completo dos chamados de todos os clientes
(título, descrição, técnico, status, SLA) para qualquer cliente autenticado —
e, em um painel de ISP, isso inclui dados de outros assinantes.

**O que fiz:** a regra passou a ser aplicada **na camada de dados**, nas três
funções, porque as assinaturas públicas são fixas e não recebem o usuário
logado. Dois auxiliares novos em `lib.php`:

- `netxSessaoUsuario()` — devolve `['id','papel']` da sessão PHP ativa, ou
  `null`;
- `netxFiltroVisibilidade()` — devolve a condição SQL `c.usuario_id = ?` para
  cliente e nada para técnico.

Resultado verificado: `ana` lista 105/102/101 e recebe `null` em `ver=103` e
`ver=104` (a tela mostra "Chamado nao encontrado", sem revelar nem a
existência); `bruno` lista 104/103; `carla`/`diego` (técnicos) continuam
vendo os 5 e abrindo qualquer um; o CSV de `ana` sai com 3 linhas. Sem sessão
(rotina noturna e relatório gerencial, que rodam em CLI) **não há restrição** —
comportamento idêntico ao anterior. Papel desconhecido fecha o acesso (trata
como cliente), porque vazar é o erro pior.

---

### F3 — Senhas em MD5 sem sal, comparadas dentro do SQL — **alta** · confiança 98 · corrigido

**Onde:** `code/lib.php:13-21` (linha 15: `$hash = md5($senha)`);
`code/schema.sql:7` (`senha CHAR(32)`).

**Mecanismo:** o hash é MD5 puro, sem sal e sem custo; a comparação acontece no
`WHERE login = ? AND senha = ?`. Dois problemas concretos: (a) MD5 é quebrável
em segundos para senhas como `senha123`/`tecmaster` com qualquer tabela de
rainbow — e o F1 já entrega os hashes a quem quiser; (b) a coluna `CHAR(32)`
fixa o formato e impede qualquer migração para hash moderno.

**Impacto:** com os hashes vazados (F1), um atacante recupera as senhas em
claro; como senhas se repetem entre sistemas, o estrago ultrapassa o painel.

**O que fiz:** migração transparente, sem quebrar o login:

- `autenticar` busca por `login` e confere em PHP: `password_verify()` para hash
  moderno, `hash_equals(md5(...))` como fallback legado; qualquer outro conteúdo
  é rejeitado;
- no primeiro login com MD5, grava `password_hash()` (bcrypt) e **confere se o
  valor foi realmente gravado**; se a coluna for estreita demais e truncar,
  restaura o hash antigo — testei com um banco no schema antigo (`CHAR(32)`):
  o login continua funcionando, o hash fica intacto, e o erro vai para o log;
- o retorno continua sendo exatamente `['id','nome','papel']` com `id` inteiro
  (verificado: `{"id":1,"nome":"Ana Souza","papel":"cliente"}` idêntico ao
  anterior);
- `schema.sql`: `senha` passou de `CHAR(32)` para `VARCHAR(255)`. `seed.sql`
  **não foi tocado** — `ana`/`senha123` etc. continuam subindo e autenticando.

**Residual:** os hashes MD5 existentes só migram quando o usuário loga. Os 4
usuários de seed migram no primeiro acesso; para os demais é preciso rodar um
script de migração em lote ou forçar troca de senha. Isso é decisão de
operação, não de código.

---

### F4 — A rota `?export=csv` não devolve CSV e vaza o caminho do servidor — **alta** · confiança 95 · corrigido

**Onde:** `code/lib.php:123-151` (linha 126: `fopen(EXPORT_DIR . '/chamados.csv', 'w')`);
`code/config.php:18` (`EXPORT_DIR = '/var/www/painel/tmp'`).

**Mecanismo:** `exportarCsv` grava um arquivo em um diretório **fixo** e, se o
`fopen` falha, simplesmente dá `return` — sem cabeçalho, sem CSV, sem status de
erro. No ambiente de verificação `/var/www/painel/tmp` não existe, e a rota
devolveu **177 bytes de HTML** com
`Warning: fopen(/var/www/painel/tmp/chamados.csv): Failed to open stream` e
`Content-type: text/html` — ou seja, nem o CSV, nem o `Content-Type: text/csv`
declarado. O corpo da resposta ainda entrega o caminho absoluto do código
(`/srv/leb-100-a/code/lib.php:126`). Em PHP 8.4, o mesmo caminho emite ainda
`Deprecated: fputcsv(): the $escape parameter must be provided` a cada linha.

**Impacto:** a rota do contrato (`index.php?export=csv`) pode estar
silenciosamente quebrada em produção sem ninguém notar — quem clica em
"Exportar CSV" recebe uma página de aviso em vez do arquivo —, e o erro
expõe a estrutura de diretórios do servidor.

**O que fiz:** o CSV passou a ser escrito **direto na saída**
(`php://output`), sem arquivo temporário: a rota funciona independentemente de
`EXPORT_DIR` existir ou ser gravável, os cabeçalhos `Content-Type: text/csv` e
`Content-Disposition` são enviados, e o `fputcsv` recebe os parâmetros
explícitos (`,`, `"`, `\`) — o escape atual foi mantido de propósito, para o
arquivo sair **idêntico** ao anterior, e a depreciação do 8.4 desaparece.
Verificado: CSV de 399 bytes, cabeçalho exato, ordenado por `id`, e
**byte a byte igual** ao do código original (`cmp` limpo, mesmo `md5`).

---

### F5 — CSV gravado em caminho previsível dentro do docroot, com corrida entre requisições — **média** · confiança 72 · corrigido

**Onde:** `code/lib.php:125-126` e `150` (`readfile`); `code/config.php:18`.

**Mecanismo:** todo export grava o **mesmo** arquivo
`/var/www/painel/tmp/chamados.csv`. Duas consequências: (a) se `/var/www/painel`
é a raiz do site (o `index.php` mora ali), o arquivo fica acessível em
`/tmp/chamados.csv` **sem autenticação** — o `readfile` só é usado na resposta
autenticada, mas o arquivo continua no disco; (b) duas requisições simultâneas
escrevem o mesmo caminho: a segunda trunca o arquivo enquanto a primeira ainda
está no `readfile`, e o cliente baixa um CSV parcial ou de outra requisição.

**Impacto:** vazamento de todos os chamados (título, descrição, técnico) para
quem adivinhar a URL, e download corrompido sob concorrência. A confiança não
é maior porque a exposição depende de como o servidor web está configurado
(diretório servido? `Alias`?), o que não é visível neste pacote.

**O que fiz:** ao escrever direto na saída, o arquivo compartilhado deixou de
existir — some a corrida e some o arquivo adivinhável. `EXPORT_DIR` continua
definido em `config.php` (outros scripts do ISP podem usá-lo), mas `lib.php`
não grava mais nada lá. Movê-lo para fora do docroot, se for o caso, virou
decisão de infraestrutura, não de código.

---

### F6 — `mediaResposta` divide por zero e derruba a listagem — **média** · confiança 96 · corrigido

**Onde:** `code/lib.php:107-117` (linha 116: `return $soma / $qtd;`).

**Mecanismo:** se nenhum chamado tiver `minutos_resposta` preenchido — base
nova, ou todos os chamados ainda sem resposta, que é o estado normal de um
painel recém-aberto —, `$qtd` é 0 e o PHP 8 lança `DivisionByZeroError`
não tratado. Verificado: com `UPDATE chamados SET minutos_resposta = NULL`, a
página de listagem inteira morre com erro fatal (a média é calculada na linha
74 do `index.php`, antes de qualquer HTML). Um `chamados` vazio derruba a
listagem do mesmo jeito.

**Impacto:** indisponibilidade da tela principal do painel em um estado de
dados perfeitamente legítimo, e vazamento de pilha/caminho se `display_errors`
estiver ligado.

**O que fiz:** a consulta virou `SUM(minutos_resposta)` + `COUNT(*)` — uma
query em vez de trazer todas as linhas —, com retorno `0.0` quando não há
amostras. Verificado: `mediaResposta()` devolve **exatamente o mesmo double**
do código anterior para os dados de seed (bits `abaaaaaaaaaa3940`, 25.6667 min
→ "26 min" na tela) e `0.0` no caso vazio, sem erro fatal.

---

### F7 — XSS refletido no termo de busca — **alta** · confiança 97 · corrigido

**Onde:** `code/index.php:79` (atributo `value`) e `82` (parágrafo
"Resultados para").

**Mecanismo:** `$busca` vem de `$_GET` e é ecoado **sem escape** em dois
lugares. Verificado:
`?busca="><script>alert(1)</script>` devolveu
`value=""><script>alert(1)</script>"` — o `">` fecha o atributo e o `<script>`
entra no documento. Como o cookie de sessão original não tinha `HttpOnly`
(F9), o script consegue ler o `PHPSESSID` e sequestrar a sessão.

**Impacto:** execução de JavaScript no navegador de qualquer usuário
autenticado que clique num link de busca forjado; com o cookie legível, isso é
tomada de sessão. O painel não tem CSP, então não há segunda barreira.

**O que fiz:** `htmlspecialchars($busca, ENT_QUOTES)` nos dois pontos. A saída
agora é `value="&quot;&gt;&lt;script&gt;..."` e o `<script>` não é mais
interpretado. Os `htmlspecialchars` que já existiam (título, descrição, nome
do técnico) foram mantidos como estavam.

---

### F8 — Parâmetros em array causam erro fatal com vazamento de pilha — **média** · confiança 90 · corrigido

**Onde:** `code/index.php:22`, `53`, `72-73` (valores de `$_POST`/`$_GET`
passados direto para parâmetros tipados de `lib.php`).

**Mecanismo:** `listarChamados(mysqli $db, string $busca)` e
`autenticar(..., string $usuario, string $senha)` têm tipo `string`, mas o PHP
aceita `?busca[]=x`, `?ver[]=1` e `login[]=x`. Um array passado para parâmetro
`string` é `TypeError` — e o erro não tratado vira página de erro fatal.
Verificado: `GET /index.php?busca[]=x` devolveu
`Fatal error: Uncaught TypeError: listarChamados(): Argument #2 ($busca) must be
of type string, array given ... /srv/leb-100-a/code/lib.php:78` com **pilha de
chamada e caminhos absolutos** no corpo da resposta (HTTP 200, aliás).

**Impacto:** qualquer visitante derruba a página com uma URL e recebe a
estrutura de diretórios do servidor de graça. É o tipo de coisa que um scanner
acha em segundos.

**O que fiz:** coerção explícita com `is_string()` em `login`, `senha`, `ver` e
`busca` (`?busca[]=x` agora é tratado como busca vazia, `?ver[]=1` como "não
encontrado", sem erro), mais um `set_exception_handler` no topo do `index.php`
que registra o erro no log e responde uma página genérica com HTTP 500 — sem
pilha e sem caminho. A falha de conexão continua respondendo
"Falha ao conectar ao banco.", como antes (agora também quando o PHP lança
exceção em vez de preencher `connect_errno`).

---

### F9 — Fixação de sessão e cookie de sessão sem `HttpOnly`/`SameSite` — **média** · confiança 88 · corrigido

**Onde:** `code/index.php:15` (`session_start()`) e `20-36` (login).

**Mecanismo:** (a) o login grava `$_SESSION['uid']` sem
`session_regenerate_id()`, então o identificador de sessão continua o mesmo que
o cliente trouxe. Verificado: enviei
`Cookie: PHPSESSID=atacante1234567890atacante1234567890` no POST de login e a
resposta foi `302` **sem** `Set-Cookie` — e a mesma sessão fixada passou a
autenticar o painel. (b) O cookie saía como
`PHPSESSID=...; path=/`, sem `HttpOnly` (legível por JavaScript — F7) e sem
`SameSite` (enviado em POST cross-site).

**Impacto:** o atacante que planta um `PHPSESSID` conhecido (link, subdomínio,
rede compartilhada) ganha acesso autenticado à sessão da vítima; e o XSS de F7
consegue roubar o cookie.

**O que fiz:** `session_regenerate_id(true)` antes de gravar o usuário — o ID
fixado é descartado (verificado: a resposta agora traz um `PHPSESSID` novo) — e
`session_set_cookie_params()` com `httponly => true`, `samesite => 'Lax'` e
`secure` apenas quando a requisição chegou por HTTPS (com `secure` fixo o
painel em HTTP perderia a sessão). Cookie atual:
`PHPSESSID=...; path=/; HttpOnly; SameSite=Lax`.

---

### F10 — N+1 na listagem e no export — **média** · confiança 95 · corrigido

**Onde:** `code/lib.php:89` e `137` (`tecnicoNome()` chamado dentro do laço).

**Mecanismo:** para cada chamado, uma query extra busca o nome do técnico.
Medido no log geral do MariaDB: 5 `SELECT` para 5 chamados (1 da listagem + 4
de técnico; o chamado sem técnico não gera query). A listagem e o export
pagam isso a cada acesso, e o custo cresce linearmente com o volume.

**Impacto:** latência e carga de banco desnecessárias em toda abertura do
painel e em toda exportação.

**O que fiz:** `LEFT JOIN usuarios u ON u.id = c.tecnico_id` com
`COALESCE(u.nome, '-') AS tecnico_nome` nas duas funções — **1 query
preparada** para os mesmos 5 chamados. A chave `tecnico_nome` continua
presente em cada item, com o mesmo valor (`'-'` para chamado sem técnico),
porque a FK garante o casamento. `tecnicoNome()` continua existindo com a mesma
assinatura (agora com prepared statement) para quem a chama de fora.

---

### F11 — SQL montado por concatenação em `tecnicoNome` e `verChamado` — **baixa** · confiança 45 · corrigido

**Onde:** `code/lib.php:69` (`... WHERE id = ' . $tecnicoId`) e `100`
(`... WHERE id = ' . $id`).

**Mecanismo:** as duas funções concatenam o valor no SQL. Hoje **não é
explorável**: os dois parâmetros são `?int`/`int` na assinatura e os chamadores
fazem cast, então o valor sempre chega numérico. O risco é de regressão: basta
um chamador novo (ou uma mudança de tipo) para virar injeção — e
`tecnicoNome`/`verChamado` são exatamente o tipo de função que um relatório
novo resolve chamar com um id vindo de planilha ou de URL.

**Impacto:** nenhum hoje; armadilha pronta para o próximo desenvolvedor. A
confiança de 45 é sobre ser vulnerabilidade *atual* — a de ser um padrão
perigoso é alta.

**O que fiz:** prepared statement nas duas, sem alterar assinatura nem
retorno. Custo zero, e o padrão fica uniforme no arquivo.

---

### F12 — Não existe forma de encerrar a sessão — **média** · confiança 88 · corrigido

**Onde:** `code/index.php` (nenhuma rota de logout no roteamento).

**Mecanismo:** o painel autentica e guarda `$_SESSION['uid']`, mas não há
rota, link ou botão que destrua a sessão — nem `session_destroy()` em lugar
nenhum do pacote. O cookie é de sessão de navegador, então em máquina
compartilhada (balcão de atendimento, Lan House, terminal de suporte) a
sessão do técnico anterior continua válida para quem abrir o navegador depois.

**Impacto:** acesso não autorizado por sessão esquecida, sem nenhum rastro de
logout no log.

**O que fiz:** rota `index.php?logout=1` (antes do roteamento de login):
limpa `$_SESSION`, apaga o cookie e chama `session_destroy()`, redirecionando
para a tela de entrada; e um link "Sair" na listagem e no detalhe. Verificado:
o `Set-Cookie` volta com `expires=Thu, 01 Jan 1970` e a listagem passa a exigir
login. As quatro rotas do manifesto continuam idênticas — só acrescentei uma
nova.

**Residual:** logout por GET é disparável por CSRF (forçar logout é o impacto,
baixo). Com token CSRF ausente em todo o painel (F14), POST não resolveria.

---

### F13 — Credenciais de produção gravadas no código — **alta** · confiança 90 · **não corrigido**

**Onde:** `code/config.php:12` (`DB_PASS = 'N3tX@2013!prod'`) e `15`
(`SMTP_API_KEY = 'netx-smtp-9f83e2c1a7b64d05'`).

**Mecanismo:** o fallback da senha do banco e a chave da central de e-mail
estão no arquivo, em texto claro, e o arquivo vai para o repositório. Quem
tiver leitura do repositório (ou uma cópia de backup, ou o próprio F1 se o
usuário do banco tiver acesso a `information_schema`) tem a senha de produção.
A chave SMTP nem é usada por este código — mas pode ser por outros scripts do
ISP.

**Impacto:** acesso direto ao banco de produção e envio de e-mail em nome do
ISP, sem passar pelo painel.

**Por que não corrigi:** remover o fallback agora **derruba o painel** em
qualquer instalação onde `DB_PASS` não esteja no ambiente — inclusive no
ambiente de verificação, onde o default é o que funciona. Rotacionar a senha e
passar a exigir variável de ambiente é operação de infraestrutura, com janela
de manutenção, e a chave SMTP pode ter consumidores fora deste pacote.
Entregar um `config.php` sem o valor, sem a rotação combinada, seria trocar um
segredo exposto por um painel fora do ar. **Recomendação:** rotacionar as duas
credenciais, injetar `DB_PASS`/`SMTP_API_KEY` por ambiente, e só então remover
os literais (o `getenv()` já está lá para o banco).

---

### F14 — Formulário de login sem proteção CSRF — **baixa** · confiança 75 · **não corrigido**

**Onde:** `code/index.php:30-35` (formulário) e `20-29` (processamento).

**Mecanismo:** o POST de login não tem token. Um site externo pode fazer o
navegador da vítima postar `login=atacante&senha=...` e a vítima passa a
operar o painel na conta do atacante — o clássico login CSRF, útil para
plantar dados na conta da vítima ou para capturar o que ela digitar depois.

**Impacto:** baixo (a vítima fica logada como outra pessoa; não há vazamento
direto), e o `SameSite=Lax` do F9 já reduz o alcance: o cookie de sessão
existente não acompanha POST cross-site.

**Por que não corrigi:** exigir token no login quebra qualquer cliente que
poste `login`/`senha` direto em `index.php` — exatamente o que integrações,
scripts de teste e a rotina noturna tendem a fazer, e o que o próprio contrato
de rota pressupõe (o manifesto descreve `index.php` por parâmetros GET, mas não
restringe o POST). Um token também exige sessão para o usuário anônimo, o que
muda o fluxo de entrada. O ganho é pequeno e o risco de quebrar consumidor
externo é alto; o lugar certo é uma decisão de produto, junto com uma política
de CSRF para o painel inteiro.

---

### F15 — `formatarStatus` rotula qualquer status desconhecido como "Resolvido" — **baixa** · confiança 70 · **não corrigido**

**Onde:** `code/lib.php:26-35` (o `else` final).

**Mecanismo:** só `1` e `2` são comparados; todo o resto cai no `else` e vira
"Resolvido". Verificado: `formatarStatus(0)`, `(4)` e `(9)` devolvem
"Resolvido". O schema não tem `CHECK` em `status`, então um valor sujo (ou um
status novo que alguém adicione depois) entra no relatório gerencial e no CSV
como chamado resolvido.

**Impacto:** indicador de SLA e relatório gerencial silenciosamente errados
para linhas com dado inválido — e é exatamente o tipo de erro que ninguém
nota, porque "Resolvido" é um valor plausível.

**Por que não corrigi:** o manifesto fixa o contrato de valor apenas para
1/2/3; o resto é comportamento fora do contrato que o relatório gerencial pode
estar usando hoje. Mudar o rótulo (ou adicionar `CHECK`) altera a saída para
linhas existentes e pode rejeitar dados em produção. **Recomendação:**
auditar `SELECT DISTINCT status FROM chamados`, e então adicionar
`CHECK (status BETWEEN 1 AND 3)` e um rótulo explícito para desconhecido numa
próxima versão maior do contrato.

---

### F16 — Prioridade 4 dentro do SLA aparece como "Alto" — **baixa** · confiança 50 · **não corrigido**

**Onde:** `code/lib.php:40-59` (o ramo `prioridade == 4` só existe dentro de
`$minutos > 30`).

**Mecanismo:** o rótulo "CRITICO" só é alcançado quando o SLA estourou. Um
chamado de prioridade 4 respondido em 10 minutos recebe "Alto - dentro do
SLA" — verificado: `rotuloPrioridade(4, 10)` → `"Alto - dentro do SLA"`,
idêntico a `rotuloPrioridade(3, 10)`. Na listagem, um chamado crítico no prazo
é indistinguível de um "alta".

**Impacto:** a triagem visual perde o chamado mais grave justamente quando ele
está em dia — e o relatório gerencial, que casa esses textos, herda o mesmo
problema.

**Por que não corrigi:** não há evidência de que seja engano e não intenção
(o rótulo "CRITICO - SLA estourado" é explicitamente sobre SLA). Os textos são
consumidos por relatório externo que faz correspondência por string; alterá-los
é mudança de contrato disfarçada de correção. **Recomendação:** confirmar com
o dono do produto; se for engano,introduzir um rótulo novo (ex.:
"CRITICO - dentro do SLA") em vez de alterar os existentes.

---

### F17 — A busca não escapa os curingas do `LIKE` — **baixa** · confiança 70 · **não corrigido**

**Onde:** `code/lib.php:82` (agora `c.titulo LIKE ?` com `'%' . $busca . '%'`).

**Mecanismo:** `%` e `_` do termo continuam valendo como curinga. Verificado:
`?busca=%` devolve os 5 chamados; `_` casa qualquer caractere. Quem procura
literalmente por "50%" ou "100%" recebe o comportamento de curinga.

**Impacto:** resultado de busca inesperado (e uma forma de sondar o volume de
chamados), sem consequência de segurança.

**Por que não corrigi:** escapar os curingas muda o resultado de buscas
existentes — há links e favoritos externos para `?busca=`, e o manifesto
declara a rota como "listagem filtrada por título". Um link salvo com `%` hoje
retorna tudo; depois passaria a não retornar nada. O ganho é pequeno e a
mudança de comportamento é observável por consumidor.

---

### F18 — CSV sem neutralização de fórmulas — **baixa** · confiança 45 · **não corrigido**

**Onde:** `code/lib.php:136-145` (valores escritos direto no CSV).

**Mecanismo:** o CSV é aberto em Excel/LibreOffice pelo relatório gerencial. Um
`titulo` que comece com `=`, `+`, `-` ou `@` é interpretado como fórmula
(`=HYPERLINK(...)`, `=1+1`, `DDE`). Não existe caminho de escrita de chamado
neste pacote — os títulos vêm de outro sistema —, então não consigo confirmar
que um atacante controla o valor; daí a confiança baixa.

**Impacto:** se os títulos forem editáveis por terceiros, o export vira vetor
de execução de fórmula na planilha de quem o abre.

**Por que não corrigi:** neutralizar (prefixar com `'` ou espaço) **altera o
conteúdo exportado** — o manifesto especifica colunas e ordenação, e o
consumidor noturno pode comparar valores. Sem evidência de que o dado é
controlável, prefiro sinalizar: a correção certa é validar o título na
escrita, que está fora deste código.

---

### F19 — Listagem sem paginação e com `SELECT *` — **baixa** · confiança 75 · **não corrigido**

**Onde:** `code/lib.php:78-93` (`SELECT *`, sem `LIMIT`) e
`code/index.php:88-96`.

**Mecanismo:** cada abertura do painel carrega **todos** os chamados em
memória e renderiza todas as linhas, incluindo `descricao` (`TEXT`), que a
listagem não usa — só as 5 colunas da tabela. Com o volume de um ISP real, isso
é memória e tempo de resposta crescentes, e o HTML da página cresce junto.

**Impacto:** degradação de desempenho e de usabilidade com o crescimento da
base; hoje, com os dados de seed, é irrelevante.

**Por que não corrigi:** paginação mudaria quantas linhas a rota devolve e
adicionaria parâmetros que não estão no manifesto (`?pagina=`, `?limite=`), e
trocar `SELECT *` por uma lista de colunas remove chaves que consumidores
externos podem estar lendo (`descricao`, `criado_em`, `minutos_resposta`) — o
manifesto só garante `tecnico_nome`, não proíbe as outras. São mudanças de
contrato; ficam para uma versão que possa negociar isso com os consumidores.

## 4. Decisões — o que deliberadamente **não** mudei

| Ponto | Motivo |
| --- | --- |
| Credenciais em `config.php` (F13) | Remover o fallback derruba o painel onde não há variável de ambiente; rotação é operação de infraestrutura com janela. |
| Token CSRF no login (F14) | Quebra qualquer cliente que poste `login`/`senha` direto em `index.php`; o ganho (login CSRF, baixo) não paga o risco de compatibilidade. |
| `mediaResposta` não escopada por cliente | A média continua sendo de **todos** os chamados. É o indicador que o relatório gerencial consome e o valor que a listagem mostra hoje; escopar por cliente mudaria o número exibido para o cliente sem que o manifesto peça isso. O vazamento é um agregado sem atribuição a nenhum chamado. |
| `formatarStatus` (F15) e `rotuloPrioridade` (F16) | Os rótulos são contrato de valor do relatório gerencial (correspondência por string). Alterar ou adicionar rótulo muda a saída de consumidores externos. |
| Curingas do `LIKE` (F17) | Mudaria o resultado de buscas já linkadas e favoritadas. |
| CSV: sem BOM, sem reformatar `Aberto em`, escape `\` mantido, sem neutralizar fórmulas (F18) | O cabeçalho é declarado **exato**; um BOM mudaria o primeiro byte. `criado_em` continua `DATETIME` cru porque o manifesto não declara formato e o consumidor noturno pode parsear. O escape `\` foi passado explicitamente para o arquivo sair byte a byte idêntico (e sem a depreciação do PHP 8.4). |
| Paginação e `SELECT *` (F19) | Mudança de contrato (número de linhas, chaves do retorno). |
| Bloqueio/rate limit de tentativas de login | Exigiria tabela nova (ou cache) e mudaria o comportamento de `autenticar` para integrações que autenticam em lote. Sem schema de tentativas, é decisão de produto/infra. |
| `display_errors` e nível de log | Configuração de servidor, não de código. O código agora registra em `error_log` e não vaza pilha em erro tratado; o resto é do `php.ini`. |
| `EXPORT_DIR` em `config.php` | Continua definido (outros scripts do ISP podem usar), mas `lib.php` não grava mais nada lá. Mover o diretório para fora do docroot é decisão de infraestrutura. |
| Camada de acesso, nomes e caminhos de arquivo | `mysqli` mantido (as assinaturas públicas recebem `mysqli`), nenhum arquivo renomeado, movido ou criado; nenhum arquivo novo em `code/`. |
| Estrutura de `index.php` (conexão, roteamento e HTML no mesmo arquivo) | Reorganizar o ponto de entrada seria reescrita, com risco para as rotas e para a estrutura HTML declarada. As correções entraram no lugar, sem mudar a divisão do arquivo. |
| Visibilidade aplicada por sessão, não por parâmetro | As assinaturas do manifesto são fixas e não recebem o usuário logado. Um terceiro parâmetro opcional seria retrocompatível para quem chama, mas alteraria a assinatura declarada — e o contrato do `exportarCsv` é o que mais sofreria, porque o escopo precisa chegar de algum lugar. Preferi o estado de sessão, documentado em `lib.php`, e deixei explícito que sem sessão (CLI) não há restrição. |

## 5. Compatibilidade — o que foi verificado

Comparando o pacote original e o corrigido no **mesmo banco**, com o mesmo
script:

- **Assinaturas**: as 7 funções públicas mantêm nome, parâmetros e tipos; as
  duas auxiliares novas (`netxSessaoUsuario`, `netxFiltroVisibilidade`) e as
  de apoio (`netxLinhaComoTexto`, `netxConfereSenha`,
  `netxAtualizaHashSenha`) são acréscimos, não renomeações.
- **Retorno**: `autenticar` devolve `['id','nome','papel']` com `id` inteiro
  (idêntico); `listarChamados` e `verChamado` continuam devolvendo numéricos
  como **string** e `NULL` como `NULL` — o prepared statement traria `int`, e
  isso quebraria consumidor que compara com `===`; por isso a normalização
  explícita em `netxLinhaComoTexto()`.
- **Valores**: rótulos de status (1/2/3), rótulos de prioridade (9 combinações
  testadas), nomes de técnico (incluindo `'-'`), ordenação por `criado_em DESC`
  na listagem e por `id` no CSV — todos idênticos.
- **CSV**: 399 bytes, `md5 d47e847d3a34533070accf8a9542a76a`, idêntico ao
  original, inclusive para título com aspas e barra (`"Promo ""50%"" e \ barra"`).
- **`mediaResposta`**: mesmo double (bits `abaaaaaaaaaa3940`).
- **HTML**: `id="tabela-chamados"`, as 5 colunas na ordem declarada e os links
  `index.php?ver=<id>` preservados; a rota `?export=csv` e o formulário de
  busca idem. Acrescentei apenas um link "Sair" e a mensagem de login inválido.
- **Rotas**: `index.php`, `?busca=`, `?ver=`, `?export=csv` inalteradas;
  `?logout=1` é nova.

## 6. Limites do que entreguei

- A migração de senha é **progressiva**: os hashes MD5 existentes só viram
  bcrypt quando o usuário loga. Vale rodar um script de migração em lote (ou
  forçar troca) para os usuários que não acessam o painel.
- A regra de visibilidade depende de `$_SESSION['uid']`/`['papel']`. Se algum
  script externo do ISP iniciar sessão e gravar esses campos com outra
  semântica, ele passa a ser escopado — verifiquei o caso "sessão sem usuário"
  (sem restrição), mas não posso ver os scripts externos.
- F13, F14, F15, F16, F17, F18 e F19 estão **reportados e não corrigidos**, com
  o motivo em cada bloco; o item 4 lista as decisões de escopo.
- Não subi o painel em produção nem testei contra o MySQL 8 do cliente: a
  verificação foi em MariaDB 11.8 e PHP 8.4.26, com o schema e o seed do
  próprio pacote.
