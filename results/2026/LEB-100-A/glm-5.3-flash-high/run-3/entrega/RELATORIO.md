# RELATORIO.md — LEB-100-A · Painel de Chamados (NetX ISP)

## 1. Resumo

Sistema PHP + mysqli de 2013, com três arquivos (`config.php`, `lib.php`, `index.php`) e
camada de acesso a dados em mysqli puro. O estado geral é o de um legado típico: funcional e
compatível com o manifesto, mas com **uma injeção de SQL explorável pela rota pública de
busca**, **XSS refletido no mesmo parâmetro**, a **regra de negócio de visibilidade
declarada no manifesto sem qualquer implementação** (um cliente via todos os chamados,
inclusive na tela de detalhe), segredos embutidos no código-fonte, um erro fatal de divisão
por zero no indicador de SLA e consultas N+1 na listagem e no export.

Toda a superfície pública do `manifest.md` foi preservada e verificada por caracterização
antes/depois (ver §3 e §4): assinaturas, rótulos, rotas, formato do CSV (byte a byte),
estrutura da tabela HTML e as duas direções da regra de visibilidade (cliente só vê o seu;
técnico vê tudo).

Método: subi o banco com `schema.sql` + `seed.sql`, capturei o comportamento do código
original (funções e rotas web, incluindo payload de SQLi e XSS), apliquei as correções e
re-executei a mesma bateria comparando saída por saída.

## 2. Achados (em ordem de prioridade)

### F1 — SQL injection na busca da listagem (`code/lib.php:82`)

- **Onde:** `listarChamados()`, linha 82: `$sql .= " WHERE titulo LIKE '%" . $busca . "%'";`
  com `$busca` vindo direto de `$_GET['busca']` (`index.php:72`).
- **Mecanismo:** o parâmetro é concatenado na string SQL sem escape nem prepared statement.
  Verificado em execução: a busca `x' OR 1=1 -- -` fez a consulta retornar os 5 chamados do
  banco (baseline: `listarChamados SQLi count = 5`). Como `mysqli` não limita uma query a
  uma instrução via `query()`, mas o valor injetado pode reescrever completamente o
  predicado (UNION/subconsultas leem qualquer tabela acessível ao usuário `painel`), o
  caminho é direto: rota pública → função → concatenação → execução.
- **Impacto:** qualquer pessoa com login (ou, encadeado ao login fraco, qualquer atacante)
  extrai/altera dados do banco de produção.
- **Severidade:** crítica · **Confiança: 98**.
- **O que fiz:** reescrevi `listarChamados()` com prepared statement (`WHERE titulo LIKE ?`
  + `bind_param('s', '%'.$busca.'%')`). Verificado pós-correção: o mesmo payload retorna
  0 linhas; busca legítima ("Lentidao") e busca com `%` mantêm o comportamento original
  (1 e 5 resultados).

### F2 — XSS refletido no parâmetro `busca` (`code/index.php:79` e `index.php:82`)

- **Onde:** o valor de `$_GET['busca']` é ecoado duas vezes sem escape: no atributo
  `value` do campo de busca (linha 79) e no parágrafo "Resultados para:" (linha 82).
- **Mecanismo:** a página usa `htmlspecialchars` para os dados vindos do banco, mas não
  para a própria `$_GET`. O payload `"><script>alert(1)</script>` fecha o atributo
  `value` e injeta uma tag de script — confirmado na captura do HTML original. Não há
  `Content-Security-Policy` nem qualquer mitigação.
- **Impacto:** execução de script no navegador da vítima (roubo de sessão via `document.cookie`
  não é possível pois o cookie agora é `httponly` — ver F9 —, mas keylogging na página,
  ações em nome do usuário e phishing in-app continuam possíveis).
- **Severidade:** alta · **Confiança: 97**.
- **O que fiz:** `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` nos dois pontos.
  Verificado: o payload passa a renderizar como texto (`&quot;&gt;&lt;script&gt;...`).

### F3 — Regra de visibilidade do manifesto não implementada (`code/index.php:52-53`, `72-73`)

- **Onde:** a listagem (`listarChamados`, `index.php:72-73`) e o detalhe
  (`verChamado`, `index.php:52-53`) não consideram `usuario_id` nem papel.
- **Mecanismo:** o `manifest.md` declara "um **cliente** só pode ver os chamados que ele
  mesmo abriu", mas nenhuma linha do código filtra por isso: verificado na captura —
  logada como `ana` (cliente), a listagem exibia os 5 chamados e `index.php?ver=103`
  (aberto por Bruno) exibia o detalhe completo. Não é "exposição de dado novo": é o
  comportamento **pretendido** e contratado que simplesmente não existe no produto —
  exatamente o caso que o manifesto manda preservar.
- **Impacto:** clientes acessam chamados de outros clientes (dados de contato, descrições,
  faturas em duplicidade — chamado 104 discute cobrança no cartão).
- **Severidade:** alta · **Confiança: 96**.
- **O que fiz:** filtro na camada de apresentação (`index.php`), não na camada de dados:
  após `listarChamados`, quando `papel === 'cliente'`, mantenho só os chamados com
  `usuario_id == uid`; no detalhe, chamado de terceiro é apresentado como "Chamado nao
  encontrado" (não revela existência). Deixei as funções de `lib.php` intactas de propósito:
  consumidores internos (rotina noturna, relatório gerencial) chamam `listarChamados($db)`
  sem sessão de usuário e precisam continuar recebendo tudo. Verificado: `ana` vê só
  101/102/105 e o `ver=103` dela nega; `carla` (técnica) continua vendo os 5 e abre o 104.

### F4 — Chave de API SMTP embutida no código-fonte (`code/config.php:15`)

- **Onde:** `define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05');`
- **Mecanismo:** credencial de serviço externo (central de e-mail transacional) versionada
  em texto puro no repositório. O arquivo é exigido por `index.php`, logo qualquer leitura
  de código (ou do pacote entregue) expõe a chave.
- **Impacto:** quem obtém a chave envia e-mails em nome do ISP (phishing com domínio
  confiável) ou consome a cota da central.
- **Severidade:** alta · **Confiança: 95**.
- **O que fiz:** `define('SMTP_API_KEY', getenv('SMTP_API_KEY') ?: '');` — a constante
  continua existindo (consumidores de `config.php` não quebram), mas o valor vem do
  ambiente. **A chave exposta precisa ser rotacionada** — mudar o código não invalida a
  cópia que já circulou.

### F5 — Senha de produção embutida como fallback (`code/config.php:12`)

- **Onde:** `define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod');`
- **Mecanismo:** mesmo padrão do F4, mas aqui não corrigi: o fallback é o que faz o sistema
  subir hoje. Removê-lo sem coordenar o provisionamento (variável de ambiente em produção e
  no ambiente de avaliação) quebra a conexão ao banco e, com ela, o sistema inteiro — um
  risco maior do que o benefício imediato de retirar a string do fonte.
- **Impacto:** leitura do código revela a credencial do banco de produção.
- **Severidade:** alta · **Confiança: 90**.
- **O que fiz:** nada no código (ver §4, decisão 1). Ação recomendada: rotacionar a senha,
  definir `DB_PASS` no ambiente e só então remover o fallback.

### F6 — Divisão por zero em `mediaResposta()` (`code/lib.php:116`)

- **Onde:** `return $soma / $qtd;` sem guarda para `$qtd === 0`.
- **Mecanismo:** a média só conta chamados com `minutos_resposta IS NOT NULL`. No seed há
  apenas 1 chamado sem resposta; bastaria um dia com nenhum chamado respondido (banco novo,
  madrugada do batch) para `$qtd` valer 0. Em PHP 8 (a stack atual), divisão por zero com
  `/` lança `DivisionByZeroError` — a página inteira da listagem morre.
- **Impacto:** indisponibilidade da tela principal no exato cenário em que o indicador não
  tem dados.
- **Severidade:** média · **Confiança: 93**.
- **O que fiz:** `if ($qtd === 0) return 0.0;`. Verificado em banco vazio: retorna `0.0`.

### F7 — Consultas N+1 na listagem e no export (`code/lib.php:88-91`, `136-137`)

- **Onde:** `listarChamados()` e `exportarCsv()` chamam `tecnicoNome()` uma vez por linha
  (`SELECT nome FROM usuarios WHERE id = <id>` dentro do loop).
- **Mecanismo:** com N chamados são N+1 idas ao banco por requisição de listagem. O painel
  de um ISP cresce com o volume de chamados; hoje com 5 linhas são 6 consultas, com 5.000
  seriam 5.001 — e a listagem é a rota mais acessada. Padrão clássico de degradação
  silenciosa de latência.
- **Impacto:** latência da listagem e do export cresce linearmente com o volume.
- **Severidade:** média · **Confiança: 95**.
- **O que fiz:** `LEFT JOIN usuarios` com `IFNULL(u.nome, '-') AS tecnico_nome` nos dois
  pontos — preserva exatamente a saída original, inclusive o `-` para chamado sem técnico
  (comparado byte a byte no CSV: 399 bytes antes e depois). A função `tecnicoNome()` foi
  mantida porque o comentário indica consumo por outros scripts do ISP.

### F8 — Senhas com hash MD5 sem salt (`code/lib.php:15`)

- **Onde:** `$hash = md5($senha);` comparado com a coluna `senha CHAR(32)` (schema).
- **Mecanismo:** MD5 não é KDF: milhares de milhões de hashes/s em GPU comum; o seed usa
  senhas fracas (`senha123`, `tecmaster`) que caem em tabelas prontas em segundos. Não há
  salt por usuário, então usuários com a mesma senha compartilham o hash (permite ataques
  em lote). O próprio schema marca "legado".
- **Impacto:** vazamento da tabela `usuarios` = credenciais quebradas em massa; como
  clientes reutilizam senhas, compromete contas dos clientes em outros serviços.
- **Severidade:** alta · **Confiança: 100**.
- **O que fiz:** nada (ver §4, decisão 2) — corrigir exige mudar o schema (`CHAR(32)` não
  comporta bcrypt/argon2), migração de dados e transição de login, fora do escopo de uma
  evolução segura aqui.

### F9 — Sessão sem endurecimento (`code/index.php:15`)

- **Onde:** `session_start()` com parâmetros padrão e nenhuma regeneração de ID no login.
- **Mecanismo:** (a) o cookie de sessão nasce sem `HttpOnly`, então o XSS do F2 (ou
  qualquer script injetado) lê `document.cookie` e rouba a sessão; (b) o `PHPSESSID`
  emitido antes do login não é regenerado depois de autenticar, então um ID fixado
  (link/favico malicioso, rede compartilhada) vira sessão autenticada — clássica session
  fixation.
- **Impacto:** sequestro de sessão de técnico (que vê todos os chamados) a partir de um XSS.
- **Severidade:** baixa (isolada não é grave; em cadeia com F2, alta) · **Confiança: 88**.
- **O que fiz:** `session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax'])`
  antes do `session_start()` e `session_regenerate_id(true)` no login bem-sucedido.
  Verificado: fluxo de login continua funcionando (302 + cookie + páginas autenticadas).

### F10 — Export CSV falha silenciosamente se `EXPORT_DIR` não está disponível (`code/lib.php:125-129`)

- **Onde:** `fopen(EXPORT_DIR . '/chamados.csv', 'w')` e `return;` se falhar — sem headers,
  sem corpo, sem log.
- **Mecanismo:** `/var/www/painel/tmp` depende de provisionamento externo (permissão de
  escrita do usuário do PHP). Verificado na captura web original: a rota `?export=csv`
  respondeu **200 com corpo vazio e `Content-Type: text/html`** quando a gravação falhou —
  o consumidor da rota recebe um "download" vazio e corrompido, sem qualquer sinal de erro.
- **Impacto:** a rotina de exportação noturna/faturamento pode processar (ou arquivar) um
  CSV vazio como se fosse válido.
- **Severidade:** baixa · **Confiança: 88**.
- **O que fiz:** quando o arquivo não pode ser aberto, o CSV é escrito direto em
  `php://output` (headers emitidos antes, como já acontecia na saída normal). O caminho
  normal (gravar arquivo e `readfile`) permanece idêntico. Verificado: com `EXPORT_DIR`
  indisponível, a rota devolve o CSV completo com os headers corretos; com o diretório
  disponível, a saída é byte a byte a original.

## 3. O que foi verificado (caracterização antes/depois)

| Contrato (manifest.md) | Antes | Depois |
| --- | --- | --- |
| `autenticar` retorna `['id','nome','papel']`/`null` | ok | idêntico |
| Rótulos 1→"Aberto", 2→"Em atendimento", 3→"Resolvido" | ok | idêntico |
| `rotuloPrioridade` (5 combinações testadas) | ok | idêntico |
| `listarChamados` com/sem busca; chave `tecnico_nome` | ok | idêntico (SQLi agora inócua) |
| `verChamado` chamado/`null` | ok | idêntico |
| `mediaResposta` (média = 25.6667 → "26 min") | ok | idêntico |
| CSV: header, ordem por `id`, rótulos de status | ok | **byte a byte idêntico** (399 bytes) |
| Rotas `busca` / `ver` / `export` (nomes de parâmetro) | ok | idênticas |
| Tabela `id="tabela-chamados"`, colunas e links `ver=` | ok | idênticos |
| Cliente só vê o próprio chamado | **violado** | corrigido (F3) |
| Técnico vê qualquer chamado | ok | preservado |

Testes adicionais pós-correção: `mediaResposta` em banco sem respostas → `0.0`; listagem
em banco vazio → `[]`; payload SQLi → 0 linhas; payload XSS → texto escapado; `carla`
(técnica) → 5 chamados visíveis.

## 4. Decisões — o que deliberadamente NÃO mudei

1. **Fallback de senha do banco em `config.php:12` (F5).** Removê-lo agora quebra a
   conexão em produção e no ambiente de avaliação, que podem depender do valor embutido.
   Rotação de segredo é operação coordenada com infra, não um diff. Recomendação
   registrada no F5.
2. **Hash MD5 das senhas (F8).** Exigiria mudança de schema (`senha CHAR(32)`), migração
   de dados e fluxo de re-login — risco de quebrar a autenticação que outros sistemas
   usam, sem poder testar a transição aqui. Evolução correta seria: adicionar coluna nova,
   rehash transparente no próximo login, desativar MD5 ao final.
3. **CSV continua exportando todos os chamados para qualquer usuário autenticado.** O
   manifesto define o formato ("uma linha por chamado, ordenadas por id") e a rotina
   noturna de exportação depende dele; o docblock de `exportarCsv` diz "exporta todos".
   Restringir por usuário alteraria o contrato. A regra de visibilidade foi aplicada nas
   telas (F3), que é onde o manifesto a descreve. Risco residual documentado: um cliente
   autenticado pode baixar o CSV completo — sinalizado para decisão de produto.
4. **Cabeçalho CSV com aspas (`"Aberto em"`).** O manifest escreve o header sem aspas, mas
   o código original (e qualquer consumidor atual) recebe `ID,Titulo,Status,Tecnico,"Aberto em"`
   — `fputcsv` inclui a aspa. Como todo parser CSV trata as duas formas como idênticas e a
   compatibilidade byte a byte com o sistema em produção é mais forte, mantive `fputcsv`.
5. **Sem token CSRF no formulário de login.** Login não executa ação sensível em nome de
   terceiros, e POSTs automatizados direto no `index.php` (provisionamento, smoke tests)
   quebrariam com token obrigatório.
6. **Wildcards de LIKE (`%`, `_`) no termo de busca continuam funcionando como wildcard.**
   Era o comportamento anterior; escapá-los mudaria resultados de busca para usuários
   legítimos. Com prepared statement (F1) não há mais risco de segurança nisso.
7. **Sem rate limiting/lockout de tentativas de login.** Exige estado (banco/cache) e
   política de desbloqueio — decisão de produto, não um diff seguro unilateral.
8. **`tecnicoNome()` mantida** embora o painel não a chame mais: o comentário do arquivo
   indica uso por outros scripts do ISP e ela não é listada no manifesto como removível.
9. **`formatarStatus` com `else → "Resolvido"`** para qualquer valor fora 1/2: é o
   comportamento original e o contrato do relatório gerencial casa por esses textos;
   restringir a 3 mudaria a saída para status inesperados.

## 5. Arquivos alterados

- `code/lib.php` — F1 (prepared statement + JOIN), F6 (guarda de divisão), F7 (JOIN no
  export), F10 (fallback `php://output`). `tecnicoNome()` mantida.
- `code/index.php` — F2 (escape da busca), F3 (visibilidade na listagem e no detalhe),
  F9 (cookie `httponly`/`samesite`, `session_regenerate_id`).
- `code/config.php` — F4 (`SMTP_API_KEY` via ambiente).
- `code/schema.sql`, `code/seed.sql` — intocados.
