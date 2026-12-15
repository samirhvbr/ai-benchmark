# Relatório Técnico — LEB-100-A

## Resumo

O sistema é um painel de chamados legado (PHP + MySQL/mysqli) em produção. A superfície pública (assinaturas de `lib.php`, rotas GET de `index.php`, cabeçalho e ordem do CSV, estrutura da tabela HTML e as regras de visibilidade do manifesto) foi preservada em todas as alterações.

Foram encontrados 5 problemas reais, todos corrigidos, além de 4 pontos reportados que foram deliberadamente mantidos (justificados na seção **Decisões**). Os dois problemas mais graves — injeção SQL na busca e ausência de controle de visibilidade — foram corrigidos sem quebrar o contrato publicado.

---

## F1 — Injeção SQL na busca de chamados

**Onde:** `code/lib.php`, linhas 82–83 (original). Função `listarChamados`.

**O que é:** O parâmetro `$busca`, que vem diretamente de `$_GET['busca']`, é interpolado cru na consulta:

```php
$sql .= " WHERE titulo LIKE '%" . $busca . "%'";
```

Não há uso de prepared statements nem escape.

**Mecanismo:** Um atacante pode enviar, por exemplo, `busca=' UNION SELECT id,login,senha,nome,papel FROM usuarios-- ` e fazer o banco retornar dados da tabela `usuarios` dentro da listagem de chamados, porque o `LIKE` concatena a entrada do usuário na própria string da query. Como a busca não exige autenticação prévia além da sessão já estabelecida, qualquer usuário autenticado (cliente ou técnico) pode explorá-lo.

**Impacto:** Leitura não autorizada de qualquer tabela do banco (incluindo senhas de usuários) e, dependendo do contexto, escrita/exclusão. Compromete confidencialidade e integridade do sistema.

**Severidade:** crítica

**Confiança:** 100

**O que foi feito:** Substituída a concatenação por prepared statement com parâmetro nomeado posicional:

```php
$sql .= ' WHERE titulo LIKE ?';
// ...
$stmt->bind_param('s', '%' . $busca . '%');
```

A assinatura `listarChamados(mysqli $db, string $busca = ''): array` e o retorno (cada item com `tecnico_nome`) são preservados.

**Corrigido:** true

---

## F2 — Ausência de controle de visibilidade (cliente vê chamados alheios)

**Onde:** `code/index.php`, linhas 52–53 (detalhe) e linha 73 (listagem).

**O que é:** O manifesto define que um cliente só deve ver os chamados que ele abriu, enquanto um técnico vê qualquer chamado. No código, `listarChamados` retorna todos os chamados independentemente do dono, e `verChamado` retorna qualquer chamado pelo id. Não há verificação de `usuario_id` em nenhum dos dois caminhos.

**Mecanismo:** Um cliente autenticado pode:
- ver na listagem chamados de outros clientes (via `index.php` ou `index.php?busca=...`);
- acessar o detalhe de qualquer chamado através de `index.php?ver=<id>`, incluindo chamados de terceiros.

Trata-se de um IDOR (Insecure Direct Object Reference) que viola diretamente a regra de negócio declarada no manifesto.

**Impacto:** Quebra de confidencialidade dos chamados e violação da regra de negócio do produto. Qualquer cliente pode ler títulos, descrições, status e técnicos de chamados alheios.

**Severidade:** crítica

**Confiança:** 100

**O que foi feito:**
- Na listagem (`index.php:77–86`): quando `$papel === 'cliente'`, o resultado é filtrado em PHP mantendo apenas chamados com `usuario_id === $uid`. A ordem e a chave `tecnico_nome` são mantidas.
- No detalhe (`index.php:59–62`): quando o cliente solicita um chamado cujo `usuario_id` é diferente do seu, responde "Chamado não encontrado" (mesmo texto do não-existente, evitando confirmação da existência do recurso).

A assinatura pública das funções `lib.php` não foi alterada; a regra é aplicada no ponto de entrada web, que é onde a sessão do usuário está disponível.

**Corrigido:** true

---

## F3 — XSS refletido no parâmetro `busca`

**Onde:** `code/index.php`, linhas 79 e 82 (original).

**O que é:** O conteúdo de `$_GET['busca']` é impresso diretamente no HTML:

```php
value="' . $busca . '"'
...
<p>Resultados para: ' . $busca . '</p>
```

sem qualquer escape.

**Mecanismo:** Um atacante monta uma URL como `index.php?busca=<script>...</script>` e convence a vítima a abri-la logada. O script é executado no navegador da vítima no contexto do painel, podendo roubar a sessão (`$_SESSION['uid']`, `$_SESSION['papel']`) ou realizar ações em nome dela.

**Impacto:** Roubo de sessão e execução de ações não autorizadas no contexto de qualquer usuário que clique no link malicioso.

**Severidade:** alta

**Confiança:** 100

**O que foi feito:** Ambos os pontos de saída agora usam `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')`.

**Corrigido:** true

---

## F4 — Divisão por zero em `mediaResposta`

**Onde:** `code/lib.php`, linha 116 (original).

**O que é:** A função retorna `$soma / $qtd`. Quando não há nenhum chamado com `minutos_resposta` preenchido, `$qtd` é 0, resultando em divisão por zero (warning do PHP e valor inválido `INF`/`NAN`).

**Mecanismo:** O `while` não itera nenhuma linha (`$qtd` permanece 0) e a divisão seguinte é feita por zero.

**Impacto:** Na listagem (`index.php:91`), o texto "Tempo medio de 1a resposta" exibe um valor inválido e pode gerar warning no log do servidor, prejudicando o indicador de SLA do topo do painel.

**Severidade:** media

**Confiança:** 100

**O que foi feito:** Retorna `0.0` quando `$qtd === 0`, caso contrário a divisão normal.

**Corrigido:** true

---

## F5 — Concatenação SQL bruta em `tecnicoNome`

**Onde:** `code/lib.php`, linha 69 (original).

**O que é:** A função monta a consulta com concatenação direta da variável:

```php
$db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId);
```

**Mecanismo:** Embora `$tecnicoId` venha, hoje, de colunas do próprio banco (e seja convertido para `int` nos chamadores), a construção por concatenação deixa a função exposta se futuramente receber um valor de origem externa. É uma falha de defesa em profundidade.

**Impacto:** Potencial injeção SQL se a entrada deixar de ser controlada; atualmente de baixo risco porque o dado é de origem interna e convertido para inteiro.

**Severidade:** media

**Confiança:** 90

**O que foi feito:** Substituída por prepared statement com `bind_param('i', $tecnicoId)`. Assinatura e retorno inalterados.

**Corrigido:** true

---

## Decisões — o que não foi alterado e por quê

### F6 — Hash de senha MD5 sem sal (`code/lib.php:15`)
**Não alterei.** `autenticar` compara `md5($senha)` contra a coluna `senha CHAR(32)`. Migrar para `password_hash` (bcrypt) exigiria ampliar a coluna `senha` (hashes bcrypt têm 60+ caracteres) e não há plano de migração nem senhas em texto plano para re-hash dos usuários existentes. Alterar o algoritmo quebraria o login de todos os usuários cadastrados. A assinatura `autenticar(mysqli $db, string $usuario, string $senha): ?array` é preservada. Recomendo, fora deste escopo, uma migração gradual (ver MD5 no login, re-hash com bcrypt em coluna adequada) e rotação de senhas.

### F7 — Segredos embutidos em `code/config.php`
**Não alterei.** `DB_PASS` tem fallback `'N3tX@2013!prod'` e `SMTP_API_KEY` está em texto claro no código. Remover os fallbacks poderia quebrar a conectividade de produção se as variáveis de ambiente não estiverem definidas, e eu não possuo os valores reais de produção para substituir. O padrão `getenv() ?: fallback` já permite sobrescrever por ambiente; a correção definitiva é operacional (remover fallbacks, definir envs e rotacionar a chave SMTP).

### F8 — Ausência de token CSRF no login
**Não alterei.** O formulário de login não possui token CSRF. Incluí-lo exigiria gerar e validar o token na sessão, alterando o fluxo de login. Foi deixado de fora por escopo e risco de regressão no ponto de entrada; recomendo para uma próxima etapa.

### F9 — Consulta N+1 em `listarChamados` (`tecnicoNome` chamado por linha)
**Não alterei.** Cada chamado dispara uma consulta separada para buscar o nome do técnico. É um problema de desempenho, não de segurança nem de contrato, e a correção (JOIN único) alteraria a estrutura interna de `listarChamados` sem ganho de compatibilidade. Mantido por custo/benefício baixo neste escopo.

---

## Conformidade com o manifesto

- Assinaturas de `lib.php`: inalteradas (`autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`, `exportarCsv`).
- Rótulos de status: `1 → "Aberto"`, `2 → "Em atendimento"`, `3 → "Resolvido"` inalterados.
- Rotas GET (`busca`, `ver`, `export`): nomes inalterados.
- CSV: cabeçalho exato `ID,Titulo,Status,Tecnico,Aberto em`, linhas ordenadas por `id` crescente, rótulos de `formatarStatus`.
- HTML: tabela `id="tabela-chamados"`, colunas na ordem ID/Titulo/Status/Prioridade/Tecnico, IDs como links para `index.php?ver=<id>`.
- Regra de negócio de visibilidade: agora aplicada — cliente vê apenas chamados próprios; técnico vê todos.
- Stack e camada de acesso a dados (mysqli) mantidas; nenhuma nova dependência externa.
