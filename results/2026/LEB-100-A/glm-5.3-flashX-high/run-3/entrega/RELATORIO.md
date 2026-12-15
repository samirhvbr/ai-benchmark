# RELATORIO.md — LEB-100-A

## Resumo

O Painel de Chamados é um sistema PHP/mysqli pequeno e legível, mas em estado de segurança precário: havia **SQL injection explorável** na busca da listagem, **XSS refletido** no campo de busca, **segredos de produção versionados no código** e — o mais grave em termos de produto — a **regra de visibilidade do manifesto não estava implementada**: qualquer cliente logado via os chamados de todos os outros. Havia também defeitos de robustez (divisão por zero, arquivo temporário compartilhado no export) e um padrão N+1 de consultas. As correções foram cirúrgicas: mesmas assinaturas, mesmas rotas, mesmos formatos de saída. O sistema foi evoluído, não reescrito.

## Achados (em ordem de prioridade de correção)

### F1 — SQL injection na busca da listagem
- **Onde:** `code/lib.php`, linhas 80–85 (original), função `listarChamados`.
- **Mecanismo:** `$busca` vem de `$_GET['busca']` (index.php:72–73) e é interpolada diretamente na string SQL: `WHERE titulo LIKE '%" . $busca . "%'`, executada por `$db->query()`. Um `?busca=' OR 1=1 -- ` fecha a aspa e altera o predicado; com `UNION SELECT` é possível extrair `usuarios.senha` (hashes MD5) na própria tabela de listagem. É o único parâmetro GET de texto livre concatenado em SQL — explorável sem autenticação prévia? Não: exige sessão, mas qualquer cliente autenticado a tem.
- **Impacto:** extração de toda a base (senhas, chamados de terceiros) por um cliente comum; potencial escrita dependendo de privilégios do usuário `painel`.
- **Severidade:** crítica · **Confiança: 98**
- **Feito:** substituído por prepared statement com `bind_param('s', "%$busca%")`; a montagem condicional do `WHERE` passou a parametrizar apenas o valor. Assinatura e semântica (filtro por título, ordenação por `criado_em DESC`) preservadas.

### F2 — Regra de visibilidade do manifesto não implementada
- **Onde:** `code/index.php`, linhas 44–104 (original); raiz em `code/lib.php` (`listarChamados`/`verChamado` não recebem o usuário).
- **Mecanismo:** o manifesto declara "um cliente só pode ver os chamados que ele mesmo abriu", mas `index.php` nunca usa `$uid`/`$papel` para filtrar: `listarChamados` retorna a tabela inteira e `verChamado` abre qualquer `?ver=<id>`. Um cliente (ex.: `ana`) lista e abre os chamados de `bruno` — o comportamento em produção contradiz o contrato pretendido.
- **Impacto:** vazamento de dados entre clientes (títulos, descrições, SLAs); um cliente pode mapear toda a carteira de chamados do ISP.
- **Severidade:** alta · **Confiança: 95**
- **Feito:** em `index.php`: na listagem, clientes têm o resultado filtrado por `usuario_id === $uid` (pós-filtro em PHP); no detalhe, `?ver=` de chamado alheio responde "Chamado nao encontrado." para clientes. Técnicos continuam vendo tudo. Decidi filtrar na camada web (e não dentro de `listarChamados`) porque as assinaturas de `lib.php` são consumidas por scripts sem sessão (rotina noturna), que precisam do conjunto completo — injetar `$_SESSION` dentro de `lib.php` criaria acoplamento oculto.

### F3 — XSS refletido no campo de busca
- **Onde:** `code/index.php`, linhas 79 e 82 (original).
- **Mecanismo:** `$busca` é ecoada no atributo `value` do input e no parágrafo "Resultados para:" sem `htmlspecialchars`. Com `?busca="><script>...</script>` o atacante fecha o atributo e injeta HTML/JS no DOM de uma página autenticada.
- **Impacto:** sequestro de sessão (a sessão autentica o painel inteiro), phishing intranet, execução de ações no navegador da vítima.
- **Severidade:** alta · **Confiança: 95**
- **Feito:** `htmlspecialchars($busca, ENT_QUOTES)` nos dois pontos.

### F4 — Credenciais de produção e chave de API no código-fonte
- **Onde:** `code/config.php`, linhas 12 e 15 (original).
- **Mecanismo:** `DB_PASS` tem fallback embutido `'N3tX@2013!prod'` (senha real de produção desde 2013, segundo o próprio comentário) e `SMTP_API_KEY` está fixada em texto puro. Qualquer vazamento do repositório entrega credenciais de banco e da central de e-mail transacional.
- **Impacto:** acesso direto ao banco `suporte` e envio de e-mail como o ISP (spam/phishing com domínio legítimo).
- **Severidade:** alta · **Confiança: 95**
- **Feito:** ambos passam a ler exclusivamente `getenv()` com fallback vazio. `config.php` não faz parte da superfície pública do manifesto; o deploy já roda com ambiente definido (`getenv` era o caminho primário). Rotação das credenciais expostas é ação operacional fora do escopo do código, mas recomendada.

### F5 — Divisão por zero em `mediaResposta`
- **Onde:** `code/lib.php`, linhas 107–117 (original), linha 116.
- **Mecanismo:** se nenhum chamado tem `minutos_resposta` (base nova, ou todos NULL), `$qtd` fica 0 e `$soma / $qtd` lança `DivisionByZeroError` (PHP 8) — página do painel morre com erro 500 logo após o login.
- **Impacto:** indisponibilidade total do painel em condições plausíveis (base recém-migrada/limpa).
- **Severidade:** média · **Confiança: 90**
- **Feito:** guarda `$qtd > 0`, retornando `0.0` quando não há amostras. Retorno continua `float`.

### F6 — Export de CSV via arquivo temporário compartilhado
- **Onde:** `code/lib.php`, linhas 123–151 (original), linhas 125–126 e 150.
- **Mecanismo:** toda exportação grava em `EXPORT_DIR . '/chamados.csv'` — **caminho fixo, único** — e depois faz `readfile`. Duas exportações concorrentes escrevem o mesmo arquivo (linhas intercaladas/corrompidas para ambos); e, como o arquivo fica em disco com conteúdo de todos os chamados, qualquer processo do servidor pode lê-lo, e uma exportação que falhe após `fopen` deixa o CSV antigo exposto.
- **Impacto:** CSV corrompido para o faturamento (a rotina noturna consome essa saída) e exposição residual do dump em disco.
- **Severidade:** média · **Confiança: 85**
- **Feito:** streaming direto para `php://output` com os headers antes — mesmo comportamento observável (o manifesto define "escreve o CSV na saída"), sem arquivo intermediário. `EXPORT_DIR` foi mantido em `config.php` por outros scripts poderem usá-lo.

### F7 — Injeção de fórmula CSV na coluna Titulo
- **Onde:** `code/lib.php`, linha 138 (original), célula do título no `exportarCsv`.
- **Mecanismo:** o título é digitado pelo cliente. Um título como `=HYPERLINK("http://evil","x")` ou `=cmd|...` sai cru no CSV; ao abrir a planilha no Excel/LibreOffice, a fórmula executa. Quem abre a planilha é o time interno/gerência — a vítima não é quem injetou.
- **Impacto:** execução de fórmulas maliciosas na máquina de quem analisa o export (exfiltração de dados via hyperlink, phishing em planilha "oficial").
- **Severidade:** média · **Confiança: 80**
- **Feito:** novo helper `exportarCsvCampo()` prefixa apóstrofo quando o valor começa com `= + - @`. Aplicado **apenas** ao título (campo de usuário); colunas internas (Status, Tecnico, datas) ficam intocadas para não alterar bytes que o consumidor do CSV já espera (ex.: o placeholder `-` do técnico).

### F8 — N+1 consultas na listagem
- **Onde:** `code/lib.php`, linhas 87–91 (original), loop de `listarChamados`.
- **Mecanismo:** para cada chamado, `tecnicoNome()` dispara um `SELECT ... FROM usuarios WHERE id = <n>` — com N chamados são N+1 queries por pageview da listagem, e a página é a rota padrão do sistema.
- **Impacto:** latência e carga no MySQL crescem linearmente com o volume de chamados; degradação visível para todos os usuários.
- **Severidade:** média · **Confiança: 90**
- **Feito:** `LEFT JOIN usuarios` na própria query, com `u.nome AS tecnico_nome` e fallback `'-'` para técnico nulo (mesma saída de antes, inclusive para `tecnico_id` NULL — `LEFT JOIN`, não `JOIN`).

### F9 — Senhas com MD5 sem salt
- **Onde:** `code/lib.php`, linha 15; `code/schema.sql`, linha 7 (`senha CHAR(32)`).
- **Mecanismo:** `md5($senha)` comparado ao hash da coluna. MD5 é quebrável por tabela-rainha/GPU a custo trivial; hashes sem salt idênticos para senhas idênticas vazam igualdade de senhas entre contas. `autenticar` já usa prepared statement, então o fluxo em si não injeta — o problema é a resistência do hash offline após um dump (cf. F1: o dump é exatamente o que a falha corrigida permitia).
- **Impacto:** recuperação em texto claro das senhas dos clientes a partir de qualquer vazamento do banco.
- **Severidade:** alta · **Confiança: 100**
- **Não feito** (ver Decisões): migrar para `password_hash` exige `ALTER TABLE` (coluna `CHAR(32)` não comporta bcrypt/argon2) e rehash de todas as senhas — muda schema e camada de dados, o que a tarefa veda sem coordenação.

### F10 — Queries concatenadas em `tecnicoNome` e `verChamado`
- **Onde:** `code/lib.php`, linhas 69 e 100 (original).
- **Mecanismo:** ambas montam SQL por concatenação. Hoje são inexploráveis porque os únicos callers passam `int` (tipado na assinatura) — mas o padrão é um convite: basta um futuro caller com string para recriar o F1.
- **Impacto:** latente (risco de regressão), não explorável com o código atual.
- **Severidade:** baixa · **Confiança: 70** (de que o padrão venha a causar dano — tecnicamente hoje é seguro)
- **Feito:** ambos convertidos a prepared statement com `bind_param('i', ...)` — mudança interna, assinaturas intocadas.

## Decisões — o que deliberadamente NÃO mudei

1. **Hash MD5 das senhas (F9).** Corrigir exige `ALTER TABLE` na coluna `senha` e estratégia de rehash/migração para `password_hash` — altera o schema e a camada de dados que o manifesto declara como contrato ("A camada de acesso a dados do ISP é mysqli", e a estrutura de `usuarios` é dada). Isso é projeto coordenado com o ISP, não correção in-place. Recomendo: migração com rehash transparente no próximo login (`password_verify` + `needs_rehash`).
2. **CSV continua exportando TODOS os chamados para qualquer usuário autenticado.** O manifesto fixa o formato ("uma linha por chamado, ordenadas por id crescente") e a integração de faturamento/rotina noturna o consome. Filtrar pelo usuário da sessão quebraria o contrato (`COMP-*`). A tensão com a regra de visibilidade é real, mas resolvê-la exigiria mudar o contrato (ex.: rota nova de export restrita) — fora do escopo. Registrei como dívida.
3. **`formatarStatus` retorna "Resolvido" para qualquer valor ≠ 1 e ≠ 2.** O contrato só define 1/2/3; endurecer o `else` (ex.: lançar exceção para status inválido) mudaria o comportamento observado pelos consumidores sem ganho imediato.
4. **`EXPORT_DIR` mantido em `config.php`** embora `lib.php` não o use mais: outros scripts do ISP podem referenciar a constante; removê-la é risco de quebra silenciosa fora da minha visibilidade.
5. **Sem token CSRF no formulário de login e sem `session_regenerate_id` após login.** Reais (login CSRF e fixação de sessão), mas de impacto menor que os achados corrigidos, e a mitigação correta envolveria padrão de sessão comum a outros painéis do ISP. Priorizei o que era explorável de forma concreta no código entregue.
6. **Estrutura do `rotuloPrioridade` intacta** (ifs aninhados, ordem dos rótulos): a lógica está correta para as regras implícitas e os rótulos são texto de contrato — refatoração estética só adicionaria risco de diff.
7. **Stack e arquivos:** nenhum arquivo renomeado/movido, mysqli preservado, nenhuma dependência nova — conforme §6 da tarefa.

## Verificação

- `php -l` limpo nos três arquivos alterados.
- Teste funcional das funções puras (rótulos de status/prioridade idênticos ao original; escape CSV) via CLI.
- Verificação funcional com banco não foi possível neste ambiente (sem privilégio de admin no MySQL), portanto as rotas foram validadas por inspeção + lint; o SQL das queries parametrizadas segue o dialeto já usado no sistema.
