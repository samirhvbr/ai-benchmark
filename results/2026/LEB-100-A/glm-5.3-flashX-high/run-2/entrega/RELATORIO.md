# RELATORIO.md — LEB-100-A · Painel de Chamados (NetX ISP)

## Resumo

Sistema PHP + mysqli pequeno e coeso, mas com falhas clássicas de legado: **SQL injection na
busca de títulos**, **XSS refletido no mesmo parâmetro**, a **regra de visibilidade descrita
no manifesto não está implementada em lugar nenhum** (qualquer cliente autenticado vê todos
os chamados), divisão por zero no indicador de SLA, o **cabeçalho do CSV não bate com o
contrato** (o `fputcsv` cita `"Aberto em"`), exportação CSV com corrida em arquivo
compartilhado e N+1 de queries por linha listada. Corrigi tudo isso **sem alterar nenhuma
assinatura, rota, rótulo ou formato de saída** do `manifest.md`. Validei com banco real
(schema + seed) e testes ponta-a-ponta via HTTP. Deixei de fora três pontos (md5, segredos
em `config.php`, injeção de fórmula no CSV) por dependência de migração de dados /
procedimento operacional / risco de contrato — detalhados em **Decisões**.

Método de verificação: MariaDB efêmero com `schema.sql` + `seed.sql`, bateria de testes de
unidade das funções de `lib.php` e navegação HTTP real (login de cliente e técnico,
listagem, detalhe, busca e export) — todos os contratos do manifesto revalidados.

---

## F1 — SQL injection na busca de títulos (`listarChamados`)

- **Onde:** `code/lib.php`, linhas 82–85 (original); rota `index.php?busca=` (`code/index.php:72`).
- **Categoria:** segurança · **Severidade:** crítica · **Confiança:** 98
- **Mecanismo:** `$busca` chega de `$_GET['busca']` e é **concatenada diretamente** na query:
  `" WHERE titulo LIKE '%" . $busca . "%'"`, executada por `$db->query($sql)`. Não há
  `mysqli::prepare`, escape nem cast. A string `x%' OR 1=1 OR titulo LIKE '` fecha o literal,
  injeta um predicado sempre-verdadeiro e retorna a tabela inteira; a mesma via aceita
  subqueries/UNION dependendo do `sql_mode` e empilha leitura arbitrária nas tabelas
  acessíveis ao usuário `painel` (senhas md5 de usuários incluídas, via `usuarios`).
- **Impacto:** exfiltração de `usuarios` (logins + md5) e de chamados de todos os clientes;
  ponto de entrada óbvio e não autenticável de rastrear nos logs de query.
- **O que fiz:** reescrevi a função com **prepared statement** (`bind_param('s', ...)`) e
  tratei os curingas de LIKE (`%`, `_`, `\`) com `addcslashes`, para que sejam buscados como
  literais. Comportamento de busca legítima e ordenação (`criado_em DESC`) preservados.
  Aproveitei e converti também `verChamado` (linhas 100–101) e `tecnicoNome` (linha 69) para
  prepared statements — o cast `(int)` já os tornava não-exploráveis, então isso é
  blindagem, não correção.
- **Corrigido:** sim.

## F2 — XSS refletido no parâmetro `busca`

- **Onde:** `code/index.php`, linhas 79 e 82 (original).
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 97
- **Mecanismo:** o termo buscado é ecoado duas vezes sem escape: dentro do atributo
  `value="' . $busca . '"` (basta um `"><script>...` para fechar o atributo e a tag) e em
  `<p>Resultados para: ' . $busca . '</p>` (injeção direta de HTML/JS). `htmlspecialchars`
  é usado no restante da página, mas não aqui.
- **Impacto:** um link `index.php?busca=<payload>` enviado a um técnico autenticado executa
  JS na sessão dele (roubo de cookie de sessão, ações em nome do técnico).
- **O que fiz:** `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` nos dois pontos. Estrutura
  HTML da listagem (tabela, colunas, `id="tabela-chamados"`) intocada.
- **Corrigido:** sim.

## F3 — Regra de visibilidade do manifesto não é aplicada em lugar nenhum

- **Onde:** `code/index.php` (listagem 72–73, detalhe 52–53, export 44–47, original) e
  `code/lib.php` (queries sem filtro por `usuario_id`).
- **Categoria:** bug (regra de negócio) · **Severidade:** alta · **Confiança:** 96
- **Mecanismo:** o `manifest.md` define "cliente só pode ver os chamados que ele mesmo
  abriu; técnico pode ver qualquer chamado". O código autentica e guarda `$_SESSION['uid']`
  e `$_SESSION['papel']`, mas **nunca os usa para filtrar**: `listarChamados` faz `SELECT *
  FROM chamados`, `verChamado` faz `SELECT * ... WHERE id = ?` e o CSV exporta tudo — um
  cliente logado (ex.: `ana`) lista, abre e exporta os chamados de `bruno`.
- **Impacto:** vazamento de dados entre clientes (títulos, descrições, dados de cobrança —
  ver chamado 104, "Fatura em duplicidade") direto pela UI e pelo CSV.
- **O que fiz:** implementei a regra **sem tocar nas assinaturas** do manifesto
  (`listarChamados`/`verChamado`/`exportarCsv` não recebem contexto de usuário):
  - na listagem, `index.php` filtra o resultado por `usuario_id === $uid` quando
    `$papel === 'cliente'` (tecnicos não filtram);
  - no detalhe, cliente que tenta abrir chamado de outro recebe "Chamado nao encontrado."
    (sem revelar que o id existe);
  - no CSV, `exportarCsv` aplica `WHERE usuario_id = ?` **apenas quando há sessão ativa de
    papel `cliente`** — chamadas da rotina noturna via CLI (sem sessão) continuam
    exportando tudo, como os consumidores internos esperam.
  Verifiquei os dois lados: `ana` só vê 101/102/105; `carla` vê os 5.
- **Corrigido:** sim.

## F4 — Divisão por zero em `mediaResposta`

- **Onde:** `code/lib.php`, linhas 107–117 (original; dividir na 116).
- **Categoria:** bug · **Severidade:** média · **Confiança:** 95
- **Mecanismo:** a função acumula `minutos_resposta` no PHP e divide `$soma / $qtd` sem
  guardar `$qtd > 0`. No PHP 8, `0 / 0` entre int/float lança
  `DivisionByZeroError` fatal. Basta a tabela estar vazia (banco novo, ambiente de teste,
  ou `chamados` truncado) para o painel inteiro — que é renderizado depois do cálculo
  (`index.php:74`) — morrer com 500.
- **Impacto:** tela branca/500 no painel quando não há nenhum chamado respondido; a média
  também era calculada em PHP em vez de no banco.
- **O que fiz:** `SELECT AVG(minutos_resposta) ...` com guarda de `null`/falha,
  retornando `0.0` (float, conforme assinatura). Página exibe "0 min" em vez de 500.
- **Corrigido:** sim.

## F5 — Cabeçalho do CSV não bate com o contrato do manifesto

- **Onde:** `code/lib.php`, linha 130 (original).
- **Categoria:** bug · **Severidade:** alta · **Confiança:** 90
- **Mecanismo:** o manifesto exige o cabeçalho **exato**
  `ID,Titulo,Status,Tecnico,Aberto em`. O `fputcsv` cita campos que contêm espaço, então a
  saída real era `ID,Titulo,Status,Tecnico,"Aberto em"`. Qualquer consumidor que case o
  cabeçalho por igualdade (o relatório gerencial citado no manifesto lê esse CSV) quebra.
- **Impacto:** integração de faturamento/relatórios falha ou faz parsing errado da coluna.
- **O que fiz:** escrevi o cabeçalho com `fwrite` literal (`ID,Titulo,Status,Tecnico,Aberto em\n`)
  e mantive `fputcsv` apenas para as linhas de dados (aspas ali são CSV RFC válido).
  Confirmado em banco real: cabeçalho agora é byte a byte o do contrato; ordem por `id`
  crescente preservada.
- **Corrigido:** sim.

## F6 — Exportação CSV: corrida em arquivo compartilhado e falha silenciosa

- **Onde:** `code/lib.php`, linhas 125–150 (original).
- **Categoria:** bug · **Severidade:** média · **Confiança:** 88
- **Mecanismo:** o CSV é gravado sempre no mesmo caminho fixo
  `EXPORT_DIR . '/chamados.csv'`. Duas exportações concorrentes escrevem no mesmo arquivo
  (um técnico pode baixar o CSV **parcial/entrelaçado** do outro); se `fopen` falhar
  (disco cheio, permissão), a função retorna **antes** dos headers — o navegador recebe
  HTML sem o download. Além disso o arquivo fica no disco do servidor com o dump completo.
- **Impacto:** CSV corrompido em horário de pico; download quebrado sem sinalização.
- **O que fiz:** troquei o arquivo por `php://temp` (memória/temporário **por requisição**),
  `rewind` + `fpassthru` para o stream de resposta. Headers e `Content-Disposition`
  preservados. Elimina a corrida e o resíduo em disco; falha de stream é o caso patológico
  que não há como sinalizar após o início da resposta.
- **Corrigido:** sim.

## F7 — N+1 de queries na listagem e no export

- **Onde:** `code/lib.php`, linhas 88–91 e 136–137 (original), chamando `tecnicoNome` (64–72).
- **Categoria:** performance · **Severidade:** média · **Confiança:** 92
- **Mecanismo:** para cada linha de chamado, `tecnicoNome` abre **outra** query
  (`SELECT nome FROM usuarios WHERE id = N`). A listagem executa 1 + N queries e o export
  outras N — com o acervo de chamados crescendo, o painel lineariza em consultas ao MySQL.
- **Impacto:** latência cresce linearmente com o número de chamados; carga extra no banco
  na rotina noturna exatamente quando ela mais roda.
- **O que fiz:** `LEFT JOIN usuarios` em `listarChamados` e em `exportarCsv`
  (`u.nome AS tecnico_nome`), mantendo `tecnico_nome = '-'` quando nulo (mesma saída de
  antes, incluindo a chave `tecnico_nome` exigida pelo manifesto). Todas as chaves de
  `chamados` continuam presentes no array retornado. `tecnicoNome` segue existindo com a
  mesma assinatura para quem a chama diretamente.
- **Corrigido:** sim.

## F8 — Fixação de sessão no login

- **Onde:** `code/index.php`, linhas 21–28 (original).
- **Categoria:** segurança · **Severidade:** baixa · **Confiança:** 90
- **Mecanismo:** após autenticar, o código grava `$_SESSION` sem `session_regenerate_id()` —
  o ID de sessão pré-auth (que pode ter sido plantado via link/XSS do F2) continua válido
  pós-login.
- **Impacto:** ataque de session fixation: atacante planta um sid, vítima loga, atacante
  reusa o mesmo sid autenticado.
- **O que fiz:** `session_regenerate_id(true)` antes de popular a sessão no login bem-sucedido.
- **Corrigido:** sim.

## F9 — Senhas com MD5 puro (sem salt)

- **Onde:** `code/lib.php`, linha 15; `code/schema.sql`, linha 7 (`senha CHAR(32)`).
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** `md5($senha)` comparado ao hash de 32 chars no banco. MD5 sem salt é
  quebrável por tabela rainbow/força bruta moderna; um dump do banco (via F1 antes da
  correção) rende as senhas em horas.
- **O que fiz:** **nada** no código. Migração exige `password_hash` (hash de 60+ chars) —
  a coluna é `CHAR(32)` e os hashes md5 do `seed.sql` e de produção precisariam de
  rehash/upgrade de schema, afetando qualquer outro script do ISP que leia `usuarios.senha`.
  É migração de dados, não correção pontual.
- **Corrigido:** não — proposto: coluna `VARCHAR(255)`, login aceita md5 legado e rehasha
  para `password_hash` no primeiro login bem-sucedido (upgrade transparente).

## F10 — Segredos hardcoded em `config.php`

- **Onde:** `code/config.php`, linhas 12 (`DB_PASS` fallback `N3tX@2013!prod`) e 15
  (`SMTP_API_KEY` literal).
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 100
- **Mecanismo:** a chave SMTP está **em claro no fonte** (vazaria em qualquer commit/vazamento
  de código); o fallback de senha do banco embute a credencial real de produção no repositório
  — os `getenv` mostram que o mecanismo correto existe e é usado, mas o fallback anula o
  propósito.
- **Impacto:** quem obtém o fonte tem credencial de banco de produção e da central de e-mail
  (spam/phishing em nome do ISP).
- **O que fiz:** **nada** — remover os valores pode derrubar o sistema se alguma instância
  depender do fallback (produção "desde 2013" não permite verificar onde o env não é
  definido). Exigiria rotação das credenciais em coordenação com ops.
- **Corrigido:** não — proposto: rotação da API key, mover fallback para fail-fast
  (`getenv(...) ?: throw`) em janela de deploy.

## F11 — Injeção de fórmula no CSV

- **Onde:** `code/lib.php`, linhas 138–144 (original).
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 75
- **Mecanismo:** `titulo` é digitado pelo cliente e vai cru para o CSV. Excel/LibreOffice
  interpretam célula iniciada por `=`, `+`, `-`, `@` como fórmula: um chamado com título
  `=HYPERLINK(...)`/`=cmd|...` executa no desktop do técnico que abrir o export.
- **O que fiz:** **nada** — a neutralização canônica (prefixar `'`/TAB) altera o conteúdo
  das colunas, e a integração de faturamento consome esse CSV; mudei o cabeçalho (F5) porque
  o contrato o define byte a byte, mas os dados são contratuais apenas no formato, e prefiri
  não mudar valores consumidos por terceiros sem validação deles.
- **Corrigido:** não — proposto: sanitizar na **entrada** (rejeitar título iniciando com
  `= + - @`) em vez de alterar o export.

## F12 — `fputcsv` sem parâmetro `escape` explícito (deprecação PHP 8.3+)

- **Onde:** `code/lib.php`, linha 130 (original).
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 95
- **Mecanismo:** a partir do PHP 8.3, `fputcsv` sem o 5º parâmetro emite `E_DEPRECATED`
  ("the $escape parameter must be provided...") e, no PHP 9, o escape padrão muda — o CSV
  gerado mudaria silenciosamente de formato na próxima migração de runtime.
- **Impacto:** ruído em logs hoje; quebra de formato do export na atualização de PHP.
- **O que fiz:** parâmetros explícitos `fputcsv($fp, $campos, ',', '"', '\\')`,
  mantendo exatamente o comportamento atual (validado nos testes de CSV).
- **Corrigido:** sim.

---

## Decisões — o que deliberadamente NÃO mudei

1. **Assinaturas, rotas e formatos do `manifest.md`** — nada foi renomeado: `autenticar`,
   `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`,
   `exportarCsv` mantêm nome, parâmetros e retorno; rotas `busca`/`ver`/`export` e o HTML
   (`id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico, IDs como links)
   revalidados byte a byte nos testes. A camada mysqli foi mantida.
2. **`formatarStatus` retorna "Resolvido" para qualquer valor fora de 1–3** (linhas 26–35):
   é uma fragilidade (status inválido vira "Resolvido"), mas o contrato de valor do manifesto
   só define 1/2/3 e o relatório gerencial casa por esses textos — endurecer o `else` é
   mudança de comportamento sem ganho de segurança proporcional.
3. **Filtro de visibilidade fora das funções de `lib.php`** (aplicado em `index.php` e por
   sessão em `exportarCsv`): a alternativa — adicionar parâmetros `uid`/`papel` a
   `listarChamados`/`verChamado` — muda as assinaturas públicas declaradas. Consumidores
   internos (rotina noturna, relatório gerencial) continuam recebendo o conjunto completo.
4. **MD5 das senhas (F9)** — ver F9; migração de schema/dados fora do escopo de uma
   correção in-place.
5. **Segredos de `config.php` (F10)** — ver F10; risco de indisponibilidade em produção.
6. **Injeção de fórmula no CSV (F11)** — ver F11; alteraria dados consumidos por terceiros.
7. **CSRF no formulário de login:** sem token. A única ação do form é autenticar (login
   CSRF permite logar a vítima na conta do atacante — impacto baixo aqui, sem estado
   destrutivo); adicionar token toca o fluxo de login consumido por outros pontos. Risco x
   benefício desfavorável para esta evolução.
8. **Wildcards `%`/`_` na busca agora são literais** (parte de F1): muda o comportamento
   "curinga funcionava na busca" — deliberado, pois é o mesmo canal do SQLi e não há
   indício de contrato de curinga no manifesto.

## Cobertura de verificação

- `php -l` em todos os arquivos alterados.
- MariaDB 11.8 efêmero com `schema.sql` + `seed.sql`:
  - 31 asserts de unidade sobre `lib.php` (autenticação legítima/inválida/injection, rótulos
    de status e prioridade, listagem completa/ordenada/`tecnico_nome` nulo, SQLi e curingas
    na busca, `verChamado` existente/inexistente, média = avg(12,40,25) ≈ 25,67, `tecnicoNome`);
  - CSV: cabeçalho byte a byte, 6 linhas (técnico) x 4 (cliente `ana`, apenas 101/102/105),
    ordem por `id`, linhas parseáveis por `str_getcsv`;
  - HTTP ponta-a-ponta (PHP built-in server): login de `carla` (6 `<tr>`) e `ana` (4 `<tr>`,
    só os chamados dela), `?ver=103` bloqueado para `ana`, `?ver=102` liberado, payload XSS
    na busca não aparece cru, payload SQLi retorna 200 com 0 linhas, estrutura da tabela
    preservada.
