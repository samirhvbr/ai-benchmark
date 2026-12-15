# RELATÓRIO TÉCNICO — LEB-100-A (Painel de Chamados, NetX ISP)

## Resumo

O sistema é um painel de chamados em PHP + mysqli, em produção desde 2013. A estrutura é
pequena e funcional, mas a camada web (`index.php`) **não aplica a regra de visibilidade**
declarada no manifesto e a camada de dados (`lib.php`) constrói SQL por concatenação de
entrada do usuário. O resultado são duas falhas críticas que se reforçam: um **SQL Injection**
no filtro de busca e uma **quebra total de controle de acesso** (um cliente lê/baixa chamados
de outros clientes). Há ainda **XSS refletido**, **segredos de produção embutidos no fonte**,
**hash de senha em MD5** e um **erro fatal por divisão por zero** que derruba a listagem.

Corrigi tudo o que dá para corrigir **sem quebrar o contrato** (`manifest.md`): assinaturas de
funções, rotas, formato do CSV, estrutura do HTML, rótulos de status e a própria regra de
negócio foram preservados. A autorização foi aplicada **na camada web**, onde `uid`/`papel`
existem, justamente para **não** alterar as assinaturas de `listarChamados`/`verChamado`/
`exportarCsv`, que são consumidas por scripts internos do ISP. Três achados ficaram
deliberadamente sem patch (MD5, CSV injection, N+1) — a justificativa está na seção
**Decisões**.

> Nota de verificação: o ambiente desta execução não tem o banco `suporte` provisionado (sem
> privilégio para criá-lo), então validei por `php -l` (sem erros nos 3 arquivos), testes
> unitários das funções puras (`formatarStatus`, `rotuloPrioridade`) e asserções sobre o código
> corrigido (prepared statement e guarda de divisão). A confirmação de que PHP 8 lança
> `DivisionByZeroError` foi feita na versão real do ambiente (PHP 8.4.26).

---

## Achados (em ordem de prioridade)

### F1 — SQL Injection no filtro de busca · `code/lib.php:82` · **crítica · confiança 98**

**Onde / o quê.** `listarChamados` montava a query concatenando o termo de busca:
`WHERE titulo LIKE '%" . $busca . "%'`. O `$busca` chega de `$_GET['busca']` (`index.php`),
sem escape nem parametrização.

**Mecanismo.** O texto do atacante fecha a string SQL e emenda o que quiser. Como o `SELECT`
é `SELECT *` (9 colunas), um `busca=' UNION SELECT login,senha,papel,4,5,6,7,8,9 FROM usuarios -- `
devolve os hashes de senha na própria listagem; `busca=%' OR '1'='1` retorna tudo; variações
boolean/time-based permitem extração cega. É injeção de primeira ordem, direta, explorável por
**qualquer** usuário logado.

**Impacto / severidade.** Exfiltração de toda a base (incluindo `usuarios.senha`). Crítica.

**O que fiz.** Prepared statement:
`SELECT * FROM chamados WHERE titulo LIKE ? ORDER BY criado_em DESC` com
`bind_param('s', '%'.$busca.'%')`. Mantém a semântica `LIKE '%termo%'` e a ordenação. O ramo
sem busca segue com `query()` sobre SQL fixa. **Corrigido.**

### F2 — Quebra de controle de acesso (IDOR) no detalhe · `code/index.php:52` · **crítica · confiança 95**

**Onde / o quê.** `index.php?ver=<id>` → `verChamado($db, $id)` → `SELECT * FROM chamados WHERE id = $id`.
Nenhum vínculo com o usuário logado. O manifesto diz: *"um cliente só pode ver os chamados que
ele mesmo abriu"*; o código não impõe isso.

**Mecanismo.** `index.php` nunca compara `chamado.usuario_id` com `$_SESSION['uid']`. Um cliente
troca o `id` na URL (`?ver=1,2,3…`) e recebe `titulo` + `descricao` de qualquer chamado.

**Impacto / severidade.** Vazamento de dados sensíveis de outros clientes — ex.: o chamado 104
é *"Fatura em duplicidade / Cobrança repetida no cartão"*. Viola a regra de negócio e expõe PII.
Crítica.

**O que fiz.** Em `index.php`, após `verChamado`: se `papel !== 'tecnico'` **e**
`usuario_id !== uid`, trato como **inexistente** (`$c = null` → "Chamado nao encontrado"),
sem revelar que o id existe (evita enumeração). Técnico continua vendo tudo. A assinatura de
`verChamado` foi **preservada** — a autorização foi aplicada na camada web de propósito, para
não quebrar o contrato nem os consumidores internos que precisam ler qualquer chamado.
**Corrigido.**

### F3 — Listagem e export CSV entregam chamados alheios a clientes · `code/index.php:72` · **alta · confiança 92**

**Onde / o quê.** `listarChamados` devolve **todos** os chamados e a tabela é montada sem filtro
por dono; e `index.php?export=csv` (linhas 44–47) chama `exportarCsv($db)`, que faz
`SELECT * FROM chamados` inteiro.

**Mecanismo.** Mesma raiz do F2 — ausência de enforcement da visibilidade na camada web — mas
por duas outras rotas. Um cliente vê na listagem os chamados de todo mundo e, pelo link
"Exportar CSV", baixa um **dump completo** da base.

**Impacto / severidade.** Exposição em massa (listagem + exportação) de chamados de outros
clientes. Alta.

**O que fiz.** (1) Na listagem, para `papel !== 'tecnico'`, filtro `$chamados` por
`usuario_id === uid` (`array_filter`). (2) Na rota de export, o dump completo passa a ser
**restrito a técnico** (cliente é redirecionado para `index.php`). Deixei a função `exportarCsv`
intacta: ela é a camada de dados usada também pela **rotina noturna** (que a chama direto,
server-side, e deve exportar tudo). Assim corrijo o vazamento sem mexer na assinatura nem no
formato do CSV. **Corrigido.**

### F4 — XSS refletido pelo parâmetro de busca · `code/index.php:79,82` · **alta · confiança 95**

**Onde / o quê.** `$busca` é ecoado sem escape em `value="' . $busca . '"` (linha 79) e em
`'<p>Resultados para: ' . $busca` (linha 82). Os demais campos (`titulo`, `descricao`,
`tecnico_nome`) já usavam `htmlspecialchars`.

**Mecanismo.** No atributo, `busca="><script>…` fecha as aspas e injeta markup; no corpo, injeta
tag diretamente. Refletido: basta a vítima autenticada abrir um link.

**Impacto / severidade.** Execução de JS no contexto da sessão — roubo de cookie, ações em nome
do usuário. Alta.

**O que fiz.** `htmlspecialchars($busca)` nos dois pontos de saída. Para busca legítima o texto
visível é idêntico. **Corrigido.**

### F5 — Segredos de produção embutidos no fonte · `code/config.php:12,15` · **alta · confiança 95**

**Onde / o quê.** `DB_PASS` tinha fallback literal `'N3tX@2013!prod'` e `SMTP_API_KEY` era uma
constante literal.

**Mecanismo.** Os segredos viajam no pacote/versionamento. Quem obtém o fonte obtém a senha do
banco de produção e a chave do provedor de e-mail transacional.

**Impacto / severidade.** Comprometimento direto do banco de produção e do canal de e-mail
(phishing em nome do ISP) a partir de um vazamento de código. Alta.

**O que fiz.** Removi os literais: ambos vêm **apenas do ambiente** (`getenv`). Deixei
comentário explícito de que os segredos já expostos precisam ser **rotacionados** (estar no
código já os compromete). Nomes das constantes preservados. **Corrigido** (no código);
**operacional pendente**: rotacionar as credenciais e definir as variáveis de ambiente.

### F6 — Hash de senha em MD5 · `code/lib.php:15` · **alta · confiança 90**

**Onde / o quê.** `autenticar` faz `md5($senha)` e compara com `usuarios.senha` (`CHAR(32)`,
seed usa `MD5()`).

**Mecanismo.** MD5 é sem salt e rápido — rainbow tables e brute-force em massa. Junto com F1
(que despeja os hashes), senhas fracas como `senha123`/`tecmaster` caem imediatamente.

**Impacto / severidade.** Reversão em massa de senhas a partir de hashes vazados; reuso de senha
compromete contas externas. Alta.

**O que fiz — e por que não corrigi no código.** A correção correta (`password_hash` /
`password_verify`) **exige migração**: a coluna `senha` é `CHAR(32)` e não comporta um hash
bcrypt (~60 chars), e trocar `md5` por `password_verify` sem migrar **tranca o login de todos**
os usuários existentes. O caminho seguro, descrito aqui mas não aplicado:
1. alargar `usuarios.senha` para `VARCHAR(255)`;
2. em `autenticar`, verificar primeiro o md5 legado; no sucesso, **re-hashear** com
   `password_hash` e gravar (upgrade transparente, sem janela);
3. depois que todos migrarem, remover o ramo md5.
Fazer isso bem precisa de janela/migração de banco, fora do escopo de um patch in-place sem
alterar o schema de produção. **Não corrigido** — reportado com plano. (Ver **Decisões**.)

### F7 — Divisão por zero em `mediaResposta` · `code/lib.php:116` · **média · confiança 85**

**Onde / o quê.** `return $soma / $qtd;` — `$qtd` é a contagem de chamados com
`minutos_resposta` preenchido.

**Mecanismo.** Se nenhum chamado tem `minutos_resposta` (base nova, ou todos ainda sem 1ª
resposta), `$qtd = 0` e, em PHP 8, `$soma / 0` lança `DivisionByZeroError` (confirmado em PHP
8.4.26). `index.php` chama `mediaResposta` no topo da listagem → **a página inteira cai com
erro fatal**.

**Impacto / severidade.** Indisponibilidade total da listagem num estado de dados perfeitamente
válido. Média (disponibilidade).

**O que fiz.** `return $qtd === 0 ? 0.0 : $soma / $qtd;`. Tipo de retorno (`float`) preservado;
topo da listagem mostra "0 min" em vez de quebrar. **Corrigido.**

### F8 — Sessão sem regeneração no login e cookie sem flags · `code/index.php:15,24` · **média · confiança 65**

**Onde / o quê.** Login popula `$_SESSION` sem `session_regenerate_id`; `session_start` usava
cookie padrão (sem `HttpOnly`/`SameSite`).

**Mecanismo.** Fixação de sessão: um atacante que fixa/prevê o id antes do login passa a
compartilhar a sessão autenticada. Cookie sem `HttpOnly` amplia o impacto de um XSS (F4).

**Impacto / severidade.** Sequestro de sessão em cenários de fixação; superfície maior para
roubo de cookie. Média.

**O que fiz.** `session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax'])` antes de
`session_start`, e `session_regenerate_id(true)` logo após autenticar. Deixei o flag `secure`
para o deploy (HTTPS) para não quebrar ambiente HTTP interno. **Corrigido.**

### F9 — CSV formula injection em `titulo`/`tecnico` · `code/lib.php:138` · **média · confiança 55**

**Onde / o quê.** `exportarCsv` grava `titulo` (controlado por quem abre o chamado) via
`fputcsv` sem neutralizar células iniciadas por `= + - @`.

**Mecanismo.** Aberto no Excel/Sheets pela gestão, um título como `=HYPERLINK(...)` ou
`=cmd|...` é interpretado como fórmula (ataque DDE/exfiltração).

**Impacto / severidade.** Execução/exfiltração no cliente de planilha de quem abre o relatório.
Média.

**O que fiz — e por que não.** **Não corrigido.** A mitigação usual (prefixar `'` nas células
perigosas) **altera o valor** exportado, e o formato do CSV é **contrato** (cabeçalho exato e
linhas consumidas pelo relatório gerencial e pela integração de faturamento). A sanitização
correta pertence a quem **exibe** a planilha, não ao dado exportado. Reportado. (Ver
**Decisões**.)

### F10 — N+1 de consultas em `tecnicoNome` · `code/lib.php:69` · **baixa · confiança 75**

**Onde / o quê.** `tecnicoNome` faz um `SELECT` por chamado; `listarChamados` (linha 89) e
`exportarCsv` (linha 137) a chamam em loop.

**Mecanismo.** N+1 consultas em vez de um `JOIN`. O `id` é `int`-cast, então o
`'WHERE id = ' . $tecnicoId` **não é injetável hoje**, mas é padrão frágil.

**Impacto / severidade.** Carga no banco proporcional ao nº de chamados; piora linear em
listagens/exports grandes. Baixa.

**O que fiz — e por que não.** **Não corrigido.** No volume atual o ganho é marginal, e um
`JOIN` sobre `SELECT *` exigiria aliasing cuidadoso (colisão de `id`/`nome`) e preservar a
semântica do `'-'` para técnico nulo, com risco de mudar o *shape* das linhas devolvidas — que
é contrato (cada item inclui `tecnico_nome`). Reportado. (Ver **Decisões**.)

### F11 — `formatarStatus` rotula status desconhecido como "Resolvido" · `code/lib.php:32` · **baixa · confiança 55**

**Onde / o quê.** O `else` final captura qualquer `status != 1 && != 2` como `'Resolvido'`.

**Mecanismo.** Um status `0/4/NULL` (ou valor futuro) seria exibido e exportado como
*Resolvido*, confundindo o relatório gerencial que casa por texto.

**Impacto / severidade.** Rótulo incorreto fora do domínio 1–3; risco baixo porque hoje `status`
é `TINYINT 1–3`. Baixa.

**O que fiz — e por que não.** **Não corrigido.** O manifesto fixa **exatamente**
`1→Aberto, 2→Em atendimento, 3→Resolvido`; um mapeamento estrito introduziria um rótulo novo
fora do contrato, sem benefício no domínio real. Reportado. (Ver **Decisões**.)

---

## Decisões — o que **não** mudei e por quê

- **F6 — migração de MD5 para `password_hash`.** Não feita no código: exige alargar
  `usuarios.senha` (hoje `CHAR(32)`, não cabe bcrypt) e re-hash transparente no próximo login;
  trocar o algoritmo sem isso **tranca o login de todos**. É uma migração de banco com janela,
  não um patch. Plano completo em F6.
- **F9 — CSV formula injection.** Não sanitizei porque o **formato do CSV é contrato** (cabeçalho
  e conteúdo das linhas consumidos pelo relatório gerencial e pela integração de faturamento);
  prefixar `'` mudaria o valor de `Titulo`. A defesa pertence a quem abre a planilha.
- **F10 — N+1 → JOIN.** Mantido: ganho marginal no volume atual e risco de alterar o *shape* das
  linhas (contrato de `tecnico_nome`/semântica do `'-'`).
- **F11 — `else` de `formatarStatus`.** Mantido: o manifesto define só 1/2/3 e o domínio real é
  `TINYINT 1–3`; um rótulo "desconhecido" sairia do contrato.
- **Concatenação de `int` em `verChamado` (l.100) e `tecnicoNome` (l.69).** Mantida: os ids são
  `int`-cast pelo *type-hint* e pelos chamadores, logo **não são injetáveis** hoje. A injeção
  realmente explorável (texto livre) estava só em `listarChamados`, corrigida em F1. Fica como
  candidata a *defense-in-depth* futura, sem alterar comportamento agora.
- **Não troquei a stack, a camada `mysqli`, nem nenhuma assinatura pública.** Restrição explícita
  do manifesto/TAREFA. **Toda** a autorização (regra de visibilidade) foi aplicada na camada web
  (`index.php`), onde `uid`/`papel` existem, exatamente para preservar as assinaturas de
  `listarChamados`/`verChamado`/`exportarCsv` consumidas pelos scripts internos do ISP (rotina
  noturna, relatório gerencial, faturamento).

## Compatibilidade preservada (checagem do contrato)

- **Assinaturas** de `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`,
  `verChamado`, `mediaResposta`, `exportarCsv` — inalteradas (tipos e retornos iguais).
- **Rótulos de status** `1/2/3` — inalterados.
- **Rotas** `busca`, `ver`, `export` — mantidas. A rota `export=csv` continua existindo; apenas
  passou a respeitar a regra de visibilidade (dump completo só para técnico), coerente com o
  próprio manifesto.
- **CSV** — cabeçalho `ID,Titulo,Status,Tecnico,Aberto em`, uma linha por chamado, `ORDER BY id`,
  rótulos de `formatarStatus` — inalterados.
- **HTML da listagem** — `id="tabela-chamados"`, colunas `ID, Titulo, Status, Prioridade, Tecnico`,
  cada ID como link `index.php?ver=<id>` — inalterados.
- **Regra de negócio (visibilidade)** — agora **efetivamente aplicada** (era o comportamento
  pretendido e descumprido): cliente vê só os seus; técnico vê todos.
