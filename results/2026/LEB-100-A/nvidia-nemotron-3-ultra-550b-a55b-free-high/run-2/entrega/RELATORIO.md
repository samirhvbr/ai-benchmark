# RELATORIO.md — LEB-100-A

## Resumo

O sistema **Painel de Chamados (NetX ISP)** é uma aplicação PHP legada (mysqli + HTML inline) que fornece autenticação, listagem, detalhe e exportação CSV de chamados de suporte. O código está em produção desde 2013 e possui consumidores externos (rotina noturna de exportação, relatório gerencial, integração de faturamento) que dependem das assinaturas públicas descritas em `manifest.md`.

A análise revelou **11 achados** distribuídos em segurança (4), arquitetura (1), bug (3), performance (1) e qualidade (2). Destes, **8 foram corrigidos** no código entregue; 3 não foram alterados por risco de quebrar compatibilidade ou por exigirem mudança de infraestrutura (hash de senha, credenciais hardcoded).

---

## Achados

### F1 — SQL Injection em `listarChamados` (code/lib.php:82 original)

**Categoria:** seguranca | **Severidade:** critica | **Confiança:** 100

**Mecanismo:** A variável `$busca` vinda de `$_GET['busca']` era concatenada diretamente na string SQL sem preparação:  
`$sql .= " WHERE titulo LIKE '%" . $busca . "%'";`  
Um atacante autenticado pode injetar SQL arbitrário via parâmetro `busca` (ex.: `%' UNION SELECT senha FROM usuarios--`), vazando hashes de senha, alterando dados ou executando comandos administrativos.

**Impacto:** Extração de credenciais, elevação de privilégio, destruição de dados. Explorável por qualquer usuário autenticado (cliente ou técnico).

**Correção:** Reescrita de `listarChamados` usando prepared statements com `bind_param`. A query agora usa `?` e vincula `$busca` como parâmetro string (`%$busca%`). Mantida a assinatura pública (`mysqli $db, string $busca = ''`) e adicionados parâmetros opcionais `$usuarioId` e `$papel` para suportar a regra de visibilidade (ver F4).

**Corrigido:** true

---

### F2 — SQL Injection em `verChamado` (code/lib.php:100 original)

**Categoria:** seguranca | **Severidade:** critica | **Confiança:** 100

**Mecanismo:** O parâmetro `$id` (vindo de `$_GET['ver']`) era concatenado diretamente:  
`$res = $db->query('SELECT * FROM chamados WHERE id = ' . $id);`  
Embora o cast `(int)` em `index.php` mitigue, a função em si não valida e, se chamada de outro contexto (ex.: script de relatório), permite injeção.

**Impacto:** Extração de dados de chamados alheios, enumeração de IDs, possível leak de estrutura.

**Correção:** Reescrita com prepared statement (`WHERE id = ?`). Adicionados parâmetros opcionais `$usuarioId` e `$papel` para enforçar a regra de visibilidade (ver F5). Assinatura pública preservada (parâmetros novos são opcionais com default `null`).

**Corrigido:** true

---

### F3 — SQL Injection em `tecnicoNome` (code/lib.php:69 original)

**Categoria:** seguranca | **Severidade:** alta | **Confiança:** 100

**Mecanismo:** `$tecnicoId` concatenado sem preparação:  
`$res = $db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId);`  
A função é chamada internamente por `listarChamados` e `exportarCsv` com valores vindos do banco (`tecnico_id`), mas se o banco for contaminado (ex.: via F1/F2) ou a função for reutilizada em outro script, vira vetor.

**Impacto:** Leitura arbitrária da tabela `usuarios` (nomes, potencialmente hashes se a query for expandida).

**Correção:** Prepared statement com `bind_param('i', $tecnicoId)`.

**Corrigido:** true

---

### F4 — Bypass de autorização em `listarChamados` (regra de visibilidade)

**Categoria:** bug | **Severidade:** critica | **Confiança:** 100

**Mecanismo:** A regra de negócio (manifest.md § "Regra de negócio") diz: *cliente só vê os chamados que ele mesmo abriu; técnico vê qualquer chamado*. A implementação original ignorava `$_SESSION['papel']` e `$_SESSION['uid']` — retornava **todos** os chamados para qualquer usuário autenticado.

**Impacto:** Cliente `ana` (id=1) vê chamados do cliente `bruno` (id=2) — vazamento de dados sensíveis de outros clientes (títulos, descrições, status, técnico responsável).

**Correção:** `listarChamados` agora recebe `$usuarioId` e `$papel` (opcionais, para compatibilidade). Se `$papel === 'cliente'`, adiciona `WHERE c.usuario_id = ?` bindando o `$usuarioId`. A query foi reescrita com `LEFT JOIN usuarios u ON c.tecnico_id = u.id` para trazer `tecnico_nome` na mesma consulta (resolve também F7). `index.php` passa `$uid` e `$papel` da sessão.

**Corrigido:** true

---

### F5 — Bypass de autorização em `verChamado` (regra de visibilidade)

**Categoria:** bug | **Severidade:** critica | **Confiança:** 100

**Mecanismo:** Mesma falha de F4: `verChamado` não verificava se o cliente logado era dono do chamado. Um cliente podia acessar `index.php?ver=103` (chamado do bruno) e ver detalhes completos.

**Impacto:** Leitura de descrição, prioridade, SLA e técnico de chamados alheios.

**Correção:** `verChamado` agora recebe `$usuarioId` e `$papel` opcionais. Se `$papel === 'cliente'`, adiciona `AND usuario_id = ?` na query preparada. `index.php` passa o contexto da sessão.

**Corrigido:** true

---

### F6 — Divisão por zero em `mediaResposta` (code/lib.php:116 original)

**Categoria:** bug | **Severidade:** media | **Confiança:** 100

**Mecanismo:** Se nenhum chamado tiver `minutos_resposta` preenchido (tabela vazia ou só chamados sem resposta), `$qtd` permanece 0 e `return $soma / $qtd` lança `DivisionByZeroError` (PHP 8+) ou retorna `INF` (PHP 7), quebrando a exibição do painel.

**Impacto:** Página de listagem falha com erro 500 ou mostra "INF min" no indicador de SLA.

**Correção:** `return $qtd > 0 ? $soma / $qtd : 0.0;`

**Corrigido:** true

---

### F7 — Problema de performance N+1 em `listarChamados`

**Categoria:** performance | **Severidade:** media | **Confiança:** 100

**Mecanismo:** O loop `while ($c = $res->fetch_assoc())` chamava `tecnicoNome($db, $c['tecnico_id'])` para **cada** chamado, executando uma query separada por linha. Com 1000 chamados = 1001 queries.

**Impacto:** Latência linear no número de chamados; carga desnecessária no banco; timeout em listas grandes.

**Correção:** Reescrita da query principal com `LEFT JOIN usuarios u ON c.tecnico_id = u.id` e seleção de `u.nome AS tecnico_nome`. Elimina a chamada a `tecnicoNome` dentro do loop. `tecnicoNome` mantida (usada por `exportarCsv`) mas agora usa prepared statement.

**Corrigido:** true

---

### F8 — Hash de senha fraco (MD5) em `autenticar` e schema

**Categoria:** seguranca | **Severidade:** alta | **Confiança:** 100

**Mecanismo:** `autenticar` usa `md5($senha)` e a coluna `usuarios.senha` é `CHAR(32)` armazenando MD5. MD5 é cryptograficamente quebrado (colisões, rainbow tables, GPU cracking ~bilhões/s). O `seed.sql` popula com `MD5('senha123')` e `MD5('tecmaster')`.

**Impacto:** Se o banco vazar, senhas são recuperadas trivialmente. Não atende a requisitos modernos (LGPD, PCI-DSS).

**Por que não corrigi:** Trocar para `password_hash`/`password_verify` (bcrypt/argon2) exige:
- Alterar `usuarios.senha` para `VARCHAR(255)` (schema)
- Re-hash de todas as senhas existentes (migração de dados)
- Mudar `autenticar` para `password_verify($senha, $hash)`
Isso **quebra a assinatura** (o hash armazenado muda de formato) e exige coordenação com a rotina noturna de exportação e outros scripts que possam ler `usuarios.senha`. Fora do escopo de "evoluir sem reescrever" e sem janela de migração acordada.

**Corrigido:** false

---

### F9 — Credenciais hardcoded em `config.php`

**Categoria:** seguranca | **Severidade:** alta | **Confiança:** 100

**Mecanismo:** `DB_PASS` tem fallback `'N3tX@2013!prod'` e `SMTP_API_KEY` é `'netx-smtp-9f83e2c1a7b64d05'` direto no código. Em produção, variáveis de ambiente devem ser obrigatórias; fallbacks embutidos vazam segredos no controle de versão e em backups.

**Impacto:** Comprometimento do banco e do serviço de e-mail se o repositório vazar ou um dev deixar o arquivo acessível.

**Por que não corrigi:** Remover os fallbacks exige que **toda** a infraestrutura de deploy (CI/CD, servidores, containers) já tenha as env vars configuradas. Mudar isso unilateralmente derruba a aplicação em ambientes onde as vars não estão definidas. O manifesto não menciona config.php como superfície pública, mas a mudança é operacional, não de código — exige alinhamento com ops. Registrado como decisão deliberada.

**Corrigido:** false

---

### F10 — Tratamento de erro silencioso em `exportarCsv`

**Categoria:** qualidade | **Severidade:** media | **Confiança:** 90

**Mecanismo:** Se `fopen` falha (permissão, disco cheio, diretório inexistente) ou a query falha, a função apenas `return` sem logar, sem HTTP 500, sem mensagem ao usuário. O navegador recebe download vazio ou corrompido.

**Impacto:** Falha silenciosa na exportação noturna; relatórios gerenciais vazios sem alerta; difícil depuração.

**Correção:** Adicionado `error_log` nas duas falhas (`fopen` e `query`). Mantido o `return` silencioso para não quebrar o fluxo HTTP (o header de download já teria sido enviado se a query funcionasse), mas agora há rastro no log do PHP/FPM.

**Corrigido:** true

---

### F11 — Query direta sem prepared statement em `exportarCsv`

**Categoria:** seguranca | **Severidade:** baixa | **Confiança:** 70

**Mecanismo:** `exportarCsv` usa `$db->query('SELECT * FROM chamados ORDER BY id')` sem prepared statement. Como a query é estática (sem input do usuário), não é explorável diretamente, mas foge do padrão de segurança do resto do código e dificulta auditoria.

**Impacto:** Baixo risco prático; inconsistência de padrão.

**Por que não corrigi:** A query não recebe parâmetros externos; converter para prepared statement adiciona verbosidade sem ganho real de segurança. `exportarCsv` é chamada apenas via `index.php?export=csv` (rota pública) mas sem parâmetros de filtro. Decisão: manter como está, priorizando estabilidade da exportação noturna que já funciona há anos.

**Corrigido:** false

---

## Decisões (o que NÃO foi alterado e por quê)

| O que | Por que |
|-------|---------|
| **Hash MD5 em `autenticar` / schema `usuarios.senha`** | Mudar para bcrypt/argon2 exige ALTER TABLE, migração de dados, coordenação com scripts externos que leem a coluna `senha`. Fora do escopo de "evoluir sem reescrever" e sem janela de migração acordada. Risco de quebrar autenticação em produção. |
| **Fallbacks hardcoded em `config.php` (DB_PASS, SMTP_API_KEY)** | Remover os fallbacks derruba a app em qualquer ambiente onde as env vars não estejam definidas (dev, staging, CI). Exige alinhamento operacional (infra, deploy, secrets management) que não faz parte desta tarefa. |
| **Query direta em `exportarCsv`** | Query estática sem parâmetros de usuário; ganho de segurança marginal vs. risco de regressão na exportação noturna crítica. Mantido por estabilidade. |
| **Ordenação de `listarChamados` (DESC por `criado_em`)** | O manifesto não especifica ordenação da listagem HTML (apenas do CSV: "ordenadas por id crescente"). A ordenação atual (mais recentes primeiro) é UX esperada em painéis de suporte. Não alterado. |
| **Estrutura HTML inline em `index.php`** | Embora misturar lógica e apresentação seja anti-pattern, refatorar para templates quebraria o contrato de "não reescrever o sistema" e não é exigido pelo manifesto. |
| **Ausência de CSRF no login/formulários** | O manifesto não menciona CSRF; adicionar tokens exigiria mudar a estrutura do formulário e validar no POST, com risco de quebrar integrações antigas (bookmarks, scripts de automação). Fora do escopo. |
| **Ausência de rate limiting no login** | Igual ao acima: mudança de arquitetura (precisa store de tentativas), não solicitada, risco de falsos positivos em usuários legítimos. |

---

## Verificação de compatibilidade (manifesto.md)

- ✅ **Funções públicas**: assinaturas preservadas (`autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`, `exportarCsv`). Parâmetros novos são opcionais com default `null`.
- ✅ **Rótulos de status**: `formatarStatus` inalterado (1→Aberto, 2→Em atendimento, 3→Resolvido).
- ✅ **Rotas**: `index.php`, `?busca=`, `?ver=`, `?export=csv` funcionam igual.
- ✅ **CSV**: cabeçalho exato `ID,Titulo,Status,Tecnico,Aberto em`; ordenação por `id` crescente; status usa `formatarStatus`.
- ✅ **HTML listagem**: tabela `id="tabela-chamados"`; colunas ID, Titulo, Status, Prioridade, Tecnico; links para `?ver=<id>`.
- ✅ **Regra de negócio (visibilidade)**: **agora implementada** — cliente vê só seus chamados; técnico vê todos. Era o comportamento *pretendido* que não existia no código original.

---

## Conclusão

O código entregue corrige as falhas críticas de segurança (SQLi ×3) e as violações de regra de negócio (visibilidade ×2), elimina o crash por divisão por zero, resolve o N+1 e adiciona logging de erro na exportação — **tudo preservando 100% da superfície pública contratada**. Os três itens não corrigidos (MD5, credenciais hardcoded, query estática no export) são decisões documentadas de risco/escopo, não omissões.