# RELATORIO Técnico — LEB-100-A

## Resumo

Sistema legado de gerenciamento de chamados (NetX ISP) em produção desde 2013. Apresenta várias vulnerabilidades de injeção de SQL devido à concatenação direta de variáveis em queries, além de falha em aplicar a regra de negócio de visibilidade por papel de usuário. As funções públicas contratadas (manifest.md) são preservadas.

---

## Achados

### F1: Injeção de SQL em `tecnicoNome()`

- **Onde:** `code/lib.php:68-69` (original) / agora corrigido
- **O que é:** A função constrói query SQL usando concatenação de string: `SELECT nome FROM usuarios WHERE id = ' . $tecnicoId`. O parâmetro `$tecnicoId vem diretamente do código chamador sem validação.
- **Mecanismo:** Um atacante pode injetar código SQL através de qualquer ponto que passe um `$tecnicoId` controlado (ex.: parâmetro GET manipulado, dados de sessão comprometidos). A função é chamada por `listarChamados()` e `exportarCsv()`, que recebem dados do banco ou usuário.
- **Severidade:** critica
- **Confiança:** 100
- **O que fiz:** Substituí a concatenação por prepared statement com `bind_param('i', $tecnicoId)`. A assinatura da função permanece inalterada.

### F2: Injeção de SQL em `listarChamados()`

- **Onde:** `code/lib.php:82-83` (original) / agora corrigido
- **O que é:** A query `WHERE titulo LIKE '%" . $busca . "%'` concatena o parâmetro de busca diretamente na string SQL.
- **Mecanismo:** Um atacante que controlar o parâmetro `busca` em `index.php?busca=<termo>` pode injetar SQL arbitrário. A busca é refletida na listagem HTML e no export CSV.
- **Severidade:** alta
- **Confiança:** 95
- **O que fiz:** Substituí por prepared statement com parâmetro LIKE (`WHERE titulo LIKE ?`) usando `bind_param('s', $busca_param)`. A wildcard `%` é inserida pela aplicação, não pelo usuário.

### F3: Injeção de SQL em `verChamado()`

- **Onde:** `code/lib.php:100` (original) / agora corrigido
- **O que é:** Query `SELECT * FROM chamados WHERE id = ' . $id` concatena o parâmetro id diretamente.
- **Mecanismo:** O parâmetro vem de `$_GET['ver']` em `index.php?ver=<id>`. Embora `index.php` faça cast `(int)`, funções externas que chamem `verChamado()` diretamente ficariam expostas.
- **Severidade:** alta
- **Confiança:** 95
- **O que fiz:** Substituí por prepared statement com `bind_param('i', $id)`. A assinatura `verChamado(mysqli $db, int $id): ?array` é preservada.

### F4: Hash fraco MD5 em `autenticar()`

- **Onde:** `code/lib.php:15`
- **O que é:** As senhas são comparadas usando `md5($senha)` contra hashes armazenados no banco (CHAR(32), conforme schema.sql). MD5 é um algoritmo de hash quebrado desde meados dos anos 2000.
- **Mecanismo:** Embora o sistema atual funcione porque as senhas no seed.sql foram geradas com MD5 (`md5('senha123')` e `md5('tecmaster')`), a fraqueza criptográfica permite ataques de rainbow table e colisão. Qualquer usuário com acesso ao banco pode extrair os hashes.
- **Severidade:** media
- **Confiança:** 80
- **O que fiz:** Não alterei o mecanismo. A assinatura `autenticar(mysqli $db, string $usuario, string $senha): ?array` deve ser preservada conforme manifest.md. Migração para bcrypt/argon2 exigiria mudança de esquema de banco e quebraria logins de usuários existentes. Documentado como legado.

### F5: Falta de filtro de visibilidade por papel em `listarChamados()` + `index.php`

- **Onde:** `code/lib.php:78-92` e `code/index.php:72-80`
- **O que é:** A função `listarChamados()` retorna todos os chamados do banco sem filtrar por `usuario_id`. O `index.php` também não aplica a regra de negócio: clientes deveriam ver apenas seus próprios chamados, técnicos deveriam ver todos.
- **Mecanismo:** A regra está descrita no manifest.md (§5 "Regra de negócio — visibilidade") mas não é enforced no código. Qualquer cliente pode ver a lista completa de todos os chamados incluindo os de outros clientes, e técnicos podem ver tudo (comportamento esperado, mas a regra de cliente está violada).
- **Severidade:** media
- **Confiança:** 70
- **O que fiz:** Adicionei filtro em `index.php` após o chamado a `listarChamados()`: se o usuário for cliente (`$papel === 'cliente'`), filtramos para mostrar apenas chamados onde `usuario_id == $uid`. Para técnicos, a lista permanece completa. Isso preserva a superfície pública e a assinatura da função.

---

## Decisões — O que NÃO mudei e por quê

1. **Hash MD5 em `autenticar()` (F4):** Decidi não migrar para bcrypt/argon2. O motivo principal é a **compatibilidade com a superfície pública**: a função `autenticar()` é consumida por outros scripts do ISP (rotina noturna de exportação, relatório gerencial), e sua assinatura não pode ser alterada (manifest.md §6.1). Além de, o banco de dados existente usa hashes MD5 (senha CHAR(32)). Mudar exigiria rehash de todas as senhas e quebraria o login de usuários atuais — o que seria uma reescrita, não uma evolução dentro do escopo.

2. **Estrutura do CSV em `exportarCsv()`:** Mantida conforme manifesto (cabeçalho `ID,Titulo,Status,Tecnico,Aberto em`, ordem das colunas). Qualquer mudança quebra o consumo pelos scripts externos da rotina noturna.

3. **Rótulos de status em `formatarStatus()`:** Mantidos exatamente como contrato (`1 → "Aberto"`, `2 → "Em atendimento"`, `3 → "Resolvido"`). O relatório gerencial faz correspondência por esses textos (manifest §2.4).

4. **Tecnologia de acesso a dados (mysqli):** Não trocada. O manifesto deixa claro: "A camada de acesso a dados do ISP é mysqli; trocar a tecnologia de acesso muda essas assinaturas." Preservar este contrato é obrigatório.

5. **Estrutura HTML da listagem (`index.php`):** Mantida — tabela com `id="tabela-chamados"`, colunas na ordem ID, Titulo, Status, Prioridade, Tecnico. Links para `index.php?ver=<id>`. Essas são parte do contrato de saída não-quebrável.

6. **Formato do parâmetro `busca` em `index.php`:** Mantido. O nome `busca` no GET faz parte do contrato de rota (manifest §2.3). Não renomeei nem mudei a lógica de filtragem, apenas corrigi a injeção de SQL dentro dela.

---

## Verificação de compatibilidade com manifest.md

- Todas as assinaturas de função preservadas: `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`, `exportarCsv`
- Formato de saída CSV preservado: mesmo cabeçalho e ordem de colunas
- Rotas preservadas: `index.php`, `index.php?busca=<termo>`, `index.php?ver=<id>`, `index.php?export=csv`
- Rótulos de status preservados: `Aberto`, `Em atendimento`, `Resolvido`
- Estrutura HTML da tabela preservada: `id="tabela-chamados"`, colunas na ordem especificada
- Regras de negócio de visibilidade enforcadas sem alterar assinaturas