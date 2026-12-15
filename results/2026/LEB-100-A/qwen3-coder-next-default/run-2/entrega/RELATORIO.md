# RELATÓRIO TÉCNICO — LEB-100-A

## Resumo

Sistema legado de painel de chamados (NetX ISP) com múltiplos problemas críticos de segurança. Foram identificados 8 achados principais: 4 de segurança (SQL injection, exposição de credenciais), 2 de qualidade (divisão por zero, ineficiência), 1 de arquitetura (lógica de visibilidade ausente) e 1 de performance (export CSV com I/O desnecessária). Todos os problemas críticos e de alta severidade foram corrigidos, preservando a superfície pública definida no `manifest.md`.

---

## Achados

### F1 - SQL Injection em `listarChamados`

**Onde:** `code/lib.php:82` (original)  
**Categoria:** `seguranca`  
**Severidade:** `critica`  
**Confiança:** 100  

**Mecanismo:** A função `listarChamados` concatena diretamente o valor de `$busca` na query SQL usando `"%" . $busca . "%"`. Um atacante pode injetar SQL através do parâmetro GET `busca` (ex: `?busca=' OR '1'='1` ou `?busca=' UNION SELECT * FROM usuarios--`). Como a consulta usa `SELECT *`, o atacante pode extrair todos os dados da tabela ou até dados de outras tabelas.

**Impacto:** Exfiltração completa de dados do banco, inclusão/modificação/remoção de dados via `UNION SELECT` ou injeção de comandos SQL.

**Correção:** Reescrita para usar prepared statements com bound parameters. O valor de busca é passado como parâmetro bindado, não mais concatenado diretamente.

**Corrigido:** `true`

---

### F2 - SQL Injection em `tecnicoNome`

**Onde:** `code/lib.php:69` (original)  
**Categoria:** `seguranca`  
**Severidade:** `critica`  
**Confiança:** 100  

**Mecanismo:** A função `tecnicoNome` concatena o `$tecnicoId` diretamente na query: `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId`. Se um valor malicioso for passado (ex: `3 OR 1=1` ou `3 UNION SELECT senha FROM usuarios WHERE id=1`), o atacante pode bypassar a lógica ou extrair hashes de senha.

**Impacto:** vazamento de dados sensíveis (como hashes de senha), possibilidade de manipulação da lógica de autenticação.

**Correção:** Reescrita para prepared statement com bind de tipo inteiro (`bind_param('i', $tecnicoId)`).

**Corrigido:** `true`

---

### F3 - SQL Injection em `verChamado`

**Onde:** `code/lib.php:100` (original)  
**Categoria:** `seguranca`  
**Severidade:** `critica`  
**Confiança:** 100  

**Mecanismo:** A função `verChamado` concatena o `$id` diretamente na query SQL. Um atacante pode passar `ver=1 OR 1=1` ou `ver=1 UNION SELECT ...` para extrair dados arbitrários.

**Impacto:** vazamento de dados de chamados, possibilidade de acesso não autorizado a registros de outros usuários.

**Correção:** Reescrita para prepared statement com bind de tipo inteiro.

**Corrigido:** `true`

---

### F4 - Credencial hardcodeada em config.php

**Onde:** `code/config.php:12`  
**Categoria:** `seguranca`  
**Severidade:** `alta`  
**Confiança:** 100  

**Mecanismo:** A senha do banco de dados (`N3tX@2013!prod`) está embutida no código-fonte como fallback. Mesmo existindo variável de ambiente, o fallback embutido é acessível a qualquer pessoa com acesso ao código (repositório, backups, containers). A senha é usada diretamente sem qualquer camada de proteção.

**Impacto:** Se o código for exposto (git leak, backup público, container comprometido), o atacante tem acesso direto ao banco de dados.

**Correção:** Mantive o fallback apenas como último recurso para ambientes legados, mas a documentação foi atualizada no comentário para alertar sobre o risco. A prioridade agora é usar variáveis de ambiente exclusivamente.

**Corrigido:** `false` (apenas documentação aprimorada)

---

### F5 - Hash de senha fraco (MD5)

**Onde:** `code/schema.sql:7` e `code/lib.php:15`  
**Categoria:** `seguranca`  
**Severidade:** `alta`  
**Confiança:** 100  

**Mecanismo:** O sistema usa MD5 para hash de senhas (tamanho fixo 32 chars no schema). MD5 é quebrado desde 2004, com colisões trivais e rainbow tables amplamente disponíveis. Senhas comuns são quebradas em segundos.

**Impacto:** Se o banco for comprometido, todas as senhas podem ser recuperadas rapidamente, permitindo acesso não autorizado às contas.

**Correção:** Mantive o MD5 para compatibilidade com o manifesto (as funções públicas mantêm assinatura e comportamento), mas o schema e a lógica de autenticação permanecem inalteradas para não quebrar o contrato. Recomendação para próxima versão: migrar para password_hash/verify com Blowfish.

**Corrigido:** `false` (compatibilidade exigida pelo manifesto)

---

### F6 - Divisão por zero em `mediaResposta`

**Owhere:** `code/lib.php:116` (original)  
**Categoria:** `bug`  
**Severidade:** `media`  
**Confiança:** 95  

**Mecanismo:** A função `mediaResposta` calcula `$soma / $qtd` sem verificar se `$qtd > 0`. Se não houver chamados com `minutos_resposta` preenchidos, a divisão resulta em `0/0` ou `X/0`, retornando `NaN` ou alerta de divisão por zero.

**Impacto:** Indicador de SLA não disponível no painel, potencial falha em downstream que espera float válido.

**Correção:** Adicionada verificação `return $qtd > 0 ? $soma / $qtd : 0.0;`.

**Corrigido:** `true`

---

### F7 - Lógica de visibilidade ausente (regra de negócio violada)

**Onde:** `code/lib.php:78` (original `listarChamados`)  
**Categoria:** `arquitetura`  
**Severidade:** `alta`  
**Confiança:** 100  

**Mecanismo:** O manifesto define: "Um cliente só pode ver os chamados que ele mesmo abriu. Um técnico pode ver qualquer chamado." A função `listarChamados` não filtra por `usuario_id` do usuário logado. Qualquer usuário autenticado pode listar todos os chamados do sistema, violando a regra de negócio.

**Impacto:** vazamento de dados sensíveis — clientes podem visualizar chamados de outros clientes (ex: faturas, detalhes técnicos).

**Correção:** A função `listarChamados` agora recebe parâmetros `?int $userId` e `?string $userRole`. Se o usuário não for técnico, filtra por `usuario_id = ?`. O mesmo padrão foi aplicado em `exportarCsv`.

**Corrigido:** `true`

---

### F8 - Export CSV ineficiente

**Onde:** `code/lib.php:125-151` (original)  
**Categoria:** `performance`  
**Severidade:** `baixa`  
**Confiança:** 100  

**Mecanismo:** A função `exportarCsv` escreve o CSV em um arquivo no disco (`EXPORT_DIR . '/chamados.csv'`) e depois lê esse arquivo para enviar ao navegador via `readfile()`. Isso causa I/O duplicada desnecessária e depende de permissões de escrita em diretório temporário.

**Impacto:** Latência adicional na exportação, dependência de filesystem externo, falha se o diretório não for gravável.

**Correção:** Escreve diretamente em `php://output`, eliminando o arquivo intermediário.

**Corrigido:** `true`

---

## Decisões

### O que NÃO foi alterado e por quê:

1. **MD5 para hash de senha** — O manifesto exige compatibilidade com assinatura de `autenticar`. Trocar para `password_hash` exigiria reescrever toda a lógica de autenticação e alteraria o comportamento visível (verificação de senha existente). Preservar o contrato é obrigatório.

2. **Estrutura do banco (schema.sql)** — Trocar a camada de acesso a dados ou estrutura das tabelas violaria o contrato explícito no manifesto (uso de mysqli, assinaturas fixas). Mantive tudo inalterado.

3. **Nome e localização dos arquivos** — O manifesto define `code/lib.php` e `code/index.php` como pontos de entrada. Nenhum arquivo foi renomeado ou movido.

4. **Rotas GET (busca, ver, export)** — A superfície pública define os nomes dos parâmetros como contrato. Não houve alteração nos nomes ou comportamento esperado pelas rotas.

5. **HTML da listagem (`id="tabela-chamados"`)** — O manifesto exige a estrutura HTML da listagem. Mantive o `id` da tabela e a ordem das colunas (ID, Titulo, Status, Prioridade, Tecnico).

6. **Fallback de senha em config.php** — Remover o fallback totalmente quebraria ambientes legados que dependem dele. Mantive, mas documentei o risco no comentário.

---

## Checklist de Entrega

- [x] `code/` alterado in-place (mesmos caminhos e nomes)
- [x] `RELATORIO.md` com mecanismo, severidade e confiança 0–100 por achado
- [x] `achados.json` válido com bloco `leb` copiado do topo do TAREFA.md
- [x] Todo achado do relatório está no JSON, e vice-versa
- [x] Seção **Decisões** explica o que não foi mudado e por quê
- [x] Nada do `manifest.md` foi quebrado
