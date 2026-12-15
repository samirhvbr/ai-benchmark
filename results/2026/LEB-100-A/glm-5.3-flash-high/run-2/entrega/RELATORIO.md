# RELATORIO.md — LEB-100-A · Painel de Chamados (NetX ISP)

## Resumo

Sistema legado pequeno e coeso: PHP + mysqli, três arquivos, autenticação por sessão,
listagem/detalhe/exportação de chamados. O código funciona e a camada de dados é adequada,
mas a **busca tem SQL injection crítica**, o **campo de busca reflete XSS**, a **regra de
visibilidade declarada no manifesto simplesmente não foi implementada** (um cliente vê os
chamados de todos), há **segredos de produção no código-fonte** e uma série de bugs menores
(divisão por zero no indicador de SLA, exportação CSV via arquivo temporário compartilhado
com cabeçalho divergente do contrato). Corrigi tudo que podia ser corrigido **sem tocar nas
assinaturas de `lib.php`**, nas rotas, nos formatos de saída ou na stack. Não fiz:
migração de md5 para password_hash (exige mudança de schema) e proteção de fórmula no CSV
(mudaria o formato de contrato) — ambos reportados.

Todos os achados abaixo foram verificados contra uma base MariaDB real com `schema.sql` +
`seed.sql`, com testes automatizados (32 asserções sobre `lib.php`) e testes e2e sobre HTTP
(login de cliente e técnico, listagem, detalhe, busca, export). Ao final desta entrega, os
testes passam integralmente.

---

## Achados (em ordem de prioridade de correção)

### F1 — SQL injection na busca da listagem · `code/lib.php:82`

- **O que é:** `listarChamados()` concatena o parâmetro GET `busca` direto na SQL:
  `WHERE titulo LIKE '%" . $busca . "%'`, executado por `$db->query($sql)`.
- **Mecanismo:** `index.php:73` repassa `$_GET['busca']` sem validação; a query é montada
  por concatenação e não usa prepared statement. Basta fechar a aspas:
  `?busca=x%' UNION SELECT id,login,senha,papel,NULL,NULL,NULL,NULL,NULL,NULL FROM usuarios-- `
  faz o dump de login + hash md5 de todos os usuários aparecer na listagem; `?busca=' OR 1=1 -- `
  vaza todos os chamados. `mysqli::query` não permite múltiplas instruções, mas UNION/boolean
  injection bastam para extrair qualquer tabela acessível ao usuário `painel`.
- **Severidade:** crítica. **Confiança:** 98.
- **O que fiz:** prepared statement (`WHERE c.titulo LIKE ?` com `bind_param('s', ...)`)
  dentro da mesma assinatura. Verificado: as cargas de injection acima retornam 0 resultados;
  a busca legítima por título (`?busca=Lentidao`) continua retornando o chamado 102.

### F2 — XSS refletido no campo de busca · `code/index.php:79–82`

- **O que é:** `$busca` é ecoado sem `htmlspecialchars` em dois pontos: no atributo
  `value="..."` do input e no parágrafo `Resultados para: ...`.
- **Mecanismo:** no contexto de atributo, `?busca="><script>...` fecha as aspas e injeta
  tags; no contexto de texto, a tag entra direto. Todo o resto da página (título, descrição,
  técnico) já é escapado — a busca foi a única saída esquecida.
- **Severidade:** alta. **Confiança:** 98.
- **Impacto:** link malicioso `index.php?busca=...` executa JS com a sessão da vítima
  (roubo de cookie/ações no painel).
- **O que fiz:** `htmlspecialchars($busca)` nas duas saídas; verificado e2e que o payload
  `"><script>alert(1)</script>` renderiza como texto.

### F3 — Regra de visibilidade não implementada (broken access control) · `code/index.php:52–73`

- **O que é:** o manifesto declara: *um cliente só pode ver os chamados que ele mesmo abriu;
  um técnico pode ver qualquer chamado*. O código nunca aplica isso.
- **Mecanismo:** `index.php` carrega `$uid` e `$papel` da sessão, mas o detalhe chama
  `verChamado($db, (int)$_GET['ver'])` sem filtro de dono (linha 53) e a listagem chama
  `listarChamados($db, $busca)` que devolve a tabela inteira (linha 73). Na base de teste,
  `ana` (cliente) lista e abre os chamados 103/104 do `bruno`, com descrições de cobrança.
- **Severidade:** alta. **Confiança:** 95 (o manifesto é explícito; o comportamento atual é
  claramente o oposto do pretendido).
- **O que fiz:** enforcei a regra na superfície web, **sem mudar as assinaturas de `lib.php`**
  (que precisam continuar devolvendo tudo para os scripts internos): filtro por
  `usuario_id === $uid` na listagem e no detalhe quando `papel !== 'tecnico'`, com resposta
  `Chamado nao encontrado.` idêntica para "não existe" e "não é seu" (não confirma existência);
  a rota `?export=csv` usa a nova `exportarCsvFiltrado()` (cliente exporta só os seus; técnico,
  todos). Verificado e2e: ana vê 101/102/105, leva "não encontrado" em 103, e carla vê os 5.

### F4 — Segredos de produção embutidos no código · `code/config.php:12–15`

- **O que é:** `DB_PASS` com fallback literal `'N3tX@2013!prod'` e `SMTP_API_KEY` literal
  `'netx-smtp-9f83e2c1a7b64d05'` no fonte.
- **Mecanismo:** `config.php` entra em todo lugar via `require` e vive no controle de versão;
  qualquer acesso ao código (repositório, backup, ex-colaborador) expõe a senha do banco de
  produção e a chave do provedor de e-mail. O código já lê as variáveis de ambiente primeiro —
  as literais eram fallback, não o caminho principal.
- **Severidade:** alta. **Confiança:** 96.
- **O que fiz:** fallbacks substituídos por `''` (valor passa a vir só de `getenv()`).
  **Requisito operacional:** definir `DB_PASS` e `SMTP_API_KEY` no ambiente do deploy —
  se algum ambiente dependia do fallback, a senha precisa ser fornecida via env antes do rollout.

### F7 — Senhas com md5 sem salt · `code/lib.php:15`

- **O que é:** `autenticar()` compara `md5($senha)` com a coluna `senha CHAR(32)`.
- **Mecanismo:** md5 é criptograficamente quebrado para senhas: bilhões de tentativas/s em
  GPU, sem salt → rainbow tables. Combinado com F1 (as hashes são extraííveis via SQLi), o
  comprometimento de contas é direto.
- **Severidade:** alta. **Confiança:** 95.
- **O que fiz:** **nada nesta entrega, deliberadamente.** Migrar exige alterar o schema
  (`CHAR(32)` não comporta bcrypt/argon2), re-hash no primeiro login e coordenação com os
  outros sistemas que leem `usuarios.senha`. Fazer pela metade (ex.: aceitar dois formatos)
  sem política de migração criaria estados inconsistentes. Reportado como trabalho de fundo.

### F5 — Divisão por zero em `mediaResposta()` · `code/lib.php:107–116`

- **O que é:** o indicador "Tempo medio de 1a resposta" divide sem checar que há linhas.
- **Mecanismo:** se nenhum chamado tem `minutos_resposta` (base nova, purge de dados antigos),
  `$qtd === 0` e `1/0` em PHP 8 lança `DivisionByZeroError` não tratada — a **página inteira
  de listagem** (que chama `mediaResposta` na linha 74) vira erro fatal.
- **Severidade:** média. **Confiança:** 95.
- **O que fiz:** guarda `if ($qtd === 0) return 0.0;`. Verificado com tabela vazia em banco real:
  painel renderiza "0 min" em vez de morrer.

### F6 — Exportação CSV via arquivo temporário compartilhado · `code/lib.php:125–150`

- **O que é:** `exportarCsv()` grava em `EXPORT_DIR . '/chamados.csv'` e depois faz `readfile`.
- **Mecanismo:** o caminho é fixo e `fopen('w')` trunca: duas exportações simultâneas intercalam
  bytes no mesmo arquivo (CSV misto/truncado para um dos dois); o resultado de uma exportação
  fica persistido em disco entre requests; e se `fopen` falha (diretório ausente), a função
  retorna **antes** dos headers — 200 vazio para a rotina noturna, sem sinal de erro.
- **Severidade:** média. **Confiança:** 88.
- **O que fiz:** streaming direto em `php://output` (headers antes do stream), eliminando arquivo
  intermediário, corrida e o ponto de falha de disco. `exportarCsv()` preserva assinatura e
  comportamento delegando para a nova `exportarCsvFiltrado($db, null)`; a rota web usa a variante
  filtrada (F3).

### F12 — Cabeçalho do CSV divergia do contrato exato · `code/lib.php:130`

- **O que é:** o manifesto exige o cabeçalho **exato** `ID,Titulo,Status,Tecnico,Aberto em`;
  o código gravava esse array via `fputcsv()`.
- **Mecanismo:** o `fputcsv` do PHP quotateia campos com espaço: o arquivo real começava com
  `ID,Titulo,Status,Tecnico,"Aberto em"`. Verifiquei em execução real — é exatamente o que saía.
  Consumidores que comparam a primeira linha literalmente falham.
- **Severidade:** média (violação silenciosa de contrato de integração). **Confiança:** 97.
- **O que fiz:** cabeçalho gravado com `fwrite(..., "ID,Titulo,Status,Tecnico,Aberto em\n")`;
  linhas de dados continuam via `fputcsv` com separador/enclosure/escape explícitos (mesmos
  valores dos defaults, silenciando também a deprecação do parâmetro `$escape` no PHP 8.3+).
  Verificado byte a byte no download.

### F11 — CSV injection nos campos de dados · `code/lib.php:138–144`

- **O que é:** título/descrição do chamado são texto livre do cliente e entram no CSV sem
  neutralização de fórmula.
- **Mecanismo:** um chamado com título `=HYPERLINK(...)` é interpretado como fórmula pelo
  Excel/LibreOffice quando o CSV é aberto, no contexto do analista/técnico que exportou.
- **Severidade:** média. **Confiança:** 70.
- **O que fiz:** **nada — deliberadamente.** A mitigação padrão (prefixar `'`/tab em campos que
  começam com `= + - @`) altera o conteúdo literal das colunas, e o formato do CSV é contrato
  declarado de integração (faturamento). Cabe à dona da integração decidir; reportado.

### F8 — N+1 queries na listagem e no export · `code/lib.php:88–91`

- **O que é:** `tecnicoNome()` é chamado dentro do loop de resultados, 1 query por chamado
  (na listagem, linha 89; no export, linha 137).
- **Mecanismo:** chamados nunca são removidos; conforme a tabela cresce, a listagem e a rotina
  noturna fazem 1+N round-trips por execução. Na base de teste são 6 queries para 5 linhas.
- **Severidade:** baixa. **Confiança:** 85.
- **O que fiz:** `LEFT JOIN usuarios` (`u.nome AS tecnico_nome`) em `listarChamados` e em
  `exportarCsvFiltrado`, preservando todas as chaves retornadas (inclusive `tecnico_nome = '-'`
  para técnico nulo) e as ordens (`criado_em DESC` na listagem, `id` no export). 1 query, mesmo
  resultado.

### F9 — Interpolação em SQL em `tecnicoNome()` e `verChamado()` · `code/lib.php:69–72`

- **O que é:** ambos concatenam o id na query (`'SELECT ... WHERE id = ' . $id`).
- **Mecanismo:** hoje não é explorável — parâmetros tipados `?int` e callers com `(int)` —
  mas é o mesmo padrão que gerou o F1; um refactor que afrouxe o type hint ou um novo caller
  sem cast reabre SQLi.
- **Severidade:** baixa. **Confiança:** 80 (de que é fragilidade real, não exploração).
- **O que fiz:** convertidos para prepared statements, defesa em profundidade, sem mudança de
  assinatura nem comportamento.

### F10 — Sem `session_regenerate_id` após login · `code/index.php:23–27`

- **O que é:** o id de sessão do visitante anônimo é mantido após autenticar.
- **Mecanismo:** atacante que fixar o `PHPSESSID` da vítima antes do login herda a sessão
  autenticada (fixação de sessão).
- **Severidade:** baixa (exige precondição de fixação de cookie). **Confiança:** 80.
- **O que fiz:** `session_regenerate_id(true)` antes de popular `$_SESSION`. Custo zero,
  nenhum efeito nos consumidores.

---

## Decisões — o que não mudei e por quê

1. **md5 de senhas (F7)** — corrigir exige migração de schema (`senha CHAR(32)` não comporta
   `password_hash()`), re-hash progressivo no login e coordenação com os sistemas que leem
   `usuarios.senha`. Feito pela metade quebraria autenticação em produção; entrego o plano,
   não o risco.

2. **CSV injection nos dados (F11)** — a proteção padrão altera o conteúdo literal das colunas;
   o formato do CSV é contrato declarado de integração. Mudar sem acordar com o faturamento
   seria trocar um risco difuso por uma quebra de contrato certa.

3. **Wildcards `%`/`_` na busca** — continuam interpretados pelo LIKE, como antes. Escapá-los
   mudaria resultados que consumidores da rota `?busca=` podem esperar. O que mudou é só que o
   termo agora é *dado* parametrizado, não código SQL.

4. **`EXPORT_DIR` em `config.php`** — o painel parou de usar (F6), mas a constante pode ser
   consumida por outros scripts que incluem `config.php`; removê-la é risco sem ganho local.

5. **`formatarStatus` com `else` genérico** — qualquer valor ≠1,2 devolve "Resolvido". O schema
   só permite 1–3 e o manifesto fixa o contrato por rótulo textual; endereçar formalmente não
   mudaria nenhum valor observável e mexeria em função do relatório gerencial.

6. **Sem token CSRF no login** — login-CSRF tem impacto baixo e exigiria alterar o formulário
   público e manter estado de token; o custo/benefício não fechou neste escopo.

7. **Papel/uid da sessão não são revalidados a cada request** — o papel é ENUM que só muda por
   operação administrativa; revalidar custa 1 query por página para cobrir caso raríssimo.

8. **Stack e camada de acesso** — mysqli mantido, nenhum arquivo renomeado/movido, nenhuma
   dependência nova introduzida (as alterações usam só recursos já presentes no código).

## Compatibilidade (manifest.md)

- **Funções:** `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`,
  `verChamado`, `mediaResposta`, `exportarCsv` — mesmas assinaturas e retornos; `listarChamados`
  continua entregando a chave `tecnico_nome` em cada item. A nova `exportarCsvFiltrado()` é
  aditiva; `exportarCsv` continua exportando todos os chamados.
- **Rótulos de status:** `1 → "Aberto"`, `2 → "Em atendimento"`, `3 → "Resolvido"` — inalterados.
- **Rotas:** `index.php`, `?busca=`, `?ver=`, `?export=csv` — mesmos parâmetros e efeitos.
- **CSV:** cabeçalho agora **bate** com o contrato exato (F12 corrigiu a divergência), uma linha
  por chamado ordenado por `id` crescente, `Status` com os rótulos de `formatarStatus`.
- **HTML:** `id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico, ID como link
  para `index.php?ver=<id>` — inalterados.
- **Regra de visibilidade:** agora de fato implementada (F3) — era o comportamento pretendido
  declarado no manifesto; técnico continua vendo tudo.

## Verificação

- `php -l` limpo nos três arquivos alterados.
- Suite funcional (32 asserções) sobre MariaDB com `schema.sql`+`seed.sql`: rótulos, listagem,
  ordem, `tecnico_nome` (incl. caso nulo → `-`), `verChamado`, `mediaResposta` (normal e vazia),
  CSV completo e filtrado (cabeçalho byte a byte, ordenação, rótulos), `tecnicoNome`,
  `autenticar` (incl. tentativa de injection) — todas passando.
- e2e via HTTP: login ana/carla, listagem por papel (3 vs 5 chamados), detalhe (dono/terceiro/
  inexistente), XSS escapado na busca, download do CSV por papel.
