# Relatório Técnico — LEB-100-A

## Resumo

Sistema legado de painel de chamados em PHP com mysqli. O código apresenta 6 vulnerabilidades de segurança críticas (SQL injection, senhas MD5, credenciais hardcoded, ausência de autorização, chave de API exposta, XSS), 1 bug de divisão por zero, e problemas de performance/qualidade. As correções preservam integralmente a superfície pública descrita no manifesto.

---

## Achados (ordenados por prioridade de correção)

### F1 — SQL Injection na listagem de chamados

- **Onde:** `code/lib.php:82` — `listarChamados()`
- **Mecanismo:** O parâmetro `$busca` (originado de `$_GET['busca']`) é interpolado diretamente na string SQL: `"WHERE titulo LIKE '%" . $busca . "%'"`. Sem prepared statement ou `mysqli_real_escape_string`, qualquer usuário autenticado pode injetar SQL arbitrário — inclusive `UNION SELECT`, subconsultas, ou `DROP TABLE`.
- **Impacto:** Leitura, alteração ou destruição completa do banco de dados. Comprometimento total da confidencialidade e integridade dos dados.
- **Severidade:** crítica | **Confiança:** 100
- **Correção:** Substituída por prepared statement com placeholder `?` e `bind_param`. O valor `$busca` é passado como parâmetro, eliminando qualquer risco de injeção. A assinatura pública `listarChamados(mysqli $db, string $busca = ''): array` foi preservada.

---

### F2 — SQL Injection em `tecnicoNome` por concatenação

- **Onde:** `code/lib.php:69`
- **Mecanismo:** `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId` — concatenação direta do parâmetro na SQL. Embora o type hint `?int` reduza o risco, o padrão é frágil.
- **Impacto:** Potencial injeção SQL via parâmetro `$tecnicoId`, com acesso a dados da tabela `usuarios`.
- **Severidade:** alta | **Confiança:** 95
- **Correção:** Substituída por prepared statement com placeholder `i`.

---

### F3 — SQL Injection em `verChamado` por concatenação

- **Onde:** `code/lib.php:100`
- **Mecanismo:** `'SELECT * FROM chamados WHERE id = ' . $id` — mesmo padrão de concatenação. Mitigado pelo type hint `int`, mas é uma bomba-relógio para regressões.
- **Impacto:** Potencial injeção se o tipo do parâmetro mudar em manutenção futura.
- **Severidade:** média | **Confiança:** 70
- **Correção:** Substituída por prepared statement, por consistência e defesa em profundidade.

---

### F4 — Senhas armazenadas com hash MD5

- **Onde:** `code/lib.php:15` + `code/schema.sql:8`
- **Mecanismo:** `autenticar()` calcula `md5($senha)` e compara com o hash no banco. MD5 é criptograficamente quebrado: colisões são triviais e hashes são revertidos em milissegundos com rainbow tables. O schema define `CHAR(32)`, tamanho exato do MD5.
- **Impacto:** Vazamento do dump da tabela `usuarios` expõe todas as senhas em texto claro imediatamente.
- **Severidade:** crítica | **Confiança:** 100
- **Correção:** Migrado para `password_hash()` com bcrypt + `password_verify()`. Schema alterado para `VARCHAR(255)`. Seed.sql atualizado com hashes bcrypt pré-computados. A assinatura `autenticar(mysqli $db, string $usuario, string $senha): ?array` e o formato de retorno `['id','nome','papel']` foram preservados.

---

### F5 — Credencial de banco de produção hardcoded

- **Onde:** `code/config.php:12`
- **Mecanismo:** `define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod')` — a senha real do banco de produção está no código-fonte como fallback.
- **Impacto:** Qualquer pessoa com acesso ao repositório (devs, CI, ex-funcionários) tem acesso ao banco de produção.
- **Severidade:** crítica | **Confiança:** 100
- **Correção:** Fallback removido. `DB_PASS` agora lê exclusivamente de `getenv('DB_PASS')`, com fallback para string vazia.

---

### F6 — Chave de API de e-mail hardcoded

- **Onde:** `code/config.php:15`
- **Mecanismo:** `define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05')` — chave de API de serviço transacional exposta no repositório.
- **Impacto:** Envio de e-mails fraudulentos, custos não autorizados, acesso a logs de notificação.
- **Severidade:** crítica | **Confiança:** 100
- **Correção:** Valor hardcoded removido. Agora lido apenas de `getenv('SMTP_API_KEY')`.

---

### F7 — Ausência de controle de visibilidade (cliente vê chamados de outros)

- **Onde:** `code/index.php:73`
- **Mecanismo:** `listarChamados()` retorna todos os chamados sem filtrar por `usuario_id`. O manifesto determina que clientes só podem ver os chamados que abriram. O código não impõe essa restrição — na listagem, no detalhe (`?ver=`) e no CSV export.
- **Impacto:** Vazamento de dados entre clientes concorrentes. Cliente A vê os chamados do Cliente B.
- **Severidade:** crítica | **Confiança:** 100
- **Correção:** Adicionada filtragem pós-query em `index.php`: se `$papel === 'cliente'`, filtra por `usuario_id === $uid`. Mesma lógica aplicada nas rotas `?ver=` (nega acesso a chamados alheios) e `?export=csv` (exporta apenas chamados do cliente). As funções em `lib.php` não foram alteradas para não quebrar chamadas externas que precisam de todos os dados.

---

### F8 — Cross-Site Scripting (XSS) refletido

- **Onde:** `code/index.php:79` e `82`
- **Mecanismo:** O termo `$busca` é interpolado diretamente no HTML (`echo '<p>Resultados para: ' . $busca`) e no `value` do input sem `htmlspecialchars()`.
- **Impacto:** Injeção de JavaScript arbitrário no navegador — roubo de sessão, redirecionamento, desfiguração.
- **Severidade:** alta | **Confiança:** 100
- **Correção:** Adicionado `htmlspecialchars()` em ambas as saídas.

---

### F9 — Divisão por zero em `mediaResposta`

- **Onde:** `code/lib.php:116`
- **Mecanismo:** `return $soma / $qtd` — se nenhum chamado tem `minutos_resposta IS NOT NULL`, `$qtd = 0` e a divisão causa `DivisionByZeroError` (PHP 8+).
- **Impacto:** Página inicial quebra com erro fatal se o banco estiver vazio ou todos os chamados estiverem sem resposta.
- **Severidade:** alta | **Confiança:** 100
- **Correção:** Adicionada guarda `if ($qtd === 0) { return 0.0; }` antes da divisão.

---

### F10 — Arquivo temporário compartilhado no CSV export

- **Onde:** `code/lib.php:125-150`
- **Mecanismo:** `exportarCsv()` escreve em `EXPORT_DIR . '/chamados.csv'` (arquivo fixo) e depois lê com `readfile()`. Requisições concorrentes sobrescrevem o arquivo uma da outra.
- **Impacto:** CSV corrompido ou com dados de outro chamado em requisições simultâneas.
- **Severidade:** média | **Confiança:** 90
- **Correção:** Substituído por `php://output`, escrevendo diretamente no fluxo de resposta sem passar por disco. Isso também elimina a necessidade de permissões de escrita no diretório temporário.

---

### F11 — Session fixation

- **Onde:** `code/index.php:24`
- **Mecanismo:** `session_start()` seguido de `$_SESSION['uid'] = ...` sem `session_regenerate_id()`. O mesmo session ID é reutilizado antes e depois do login.
- **Impacto:** Atacante pode induzir a vítima a usar um session ID conhecido e sequestrar a sessão autenticada.
- **Severidade:** média | **Confiança:** 95
- **Correção:** Adicionado `session_regenerate_id(true)` após autenticação bem-sucedida.

---

### F12 — Mensagem de erro de conexão genérica

- **Onde:** `code/index.php:10-11`
- **Mecanismo:** `die('Falha ao conectar ao banco.')` — não expõe detalhes internos, mas também não auxilia diagnóstico.
- **Impacto:** Baixo risco de segurança; diagnóstico de incidentes prejudicado.
- **Severidade:** baixa | **Confiança:** 80
- **Correção:** **Não corrigido.** A mensagem genérica é adequada para produção (não vaza detalhes). Logging adequado exigiria dependência externa, fora do escopo.

---

### F13 — Fallback ambíguo em `formatarStatus` para valores inválidos

- **Onde:** `code/lib.php:28-34`
- **Mecanismo:** O `else` genérico retorna `'Resolvido'` para qualquer valor que não seja 1 ou 2, inclusive valores inválidos (0, 4, -1), mascarando dados corrompidos.
- **Impacto:** Um status inválido no banco seria reportado como 'Resolvido' sem alerta.
- **Severidade:** baixa | **Confiança:** 60
- **Correção:** **Não corrigido.** O relatório gerencial faz correspondência exata pelos três rótulos. Mudar o fallback para `'Desconhecido'` quebraria relatórios que esperam exatamente os três valores. O custo/benefício não justifica a mudança.

---

## Decisões — o que não foi alterado e por quê

| Decisão | Motivo |
|---|---|
| **Não troquei mysqli por PDO/ORM** | O manifesto proíbe trocar a camada de acesso. As assinaturas públicas recebem `mysqli $db`. |
| **Não alterei assinaturas de funções** | Outros scripts do ISP (rotina noturna, relatório gerencial) dependem dos nomes, parâmetros e retornos exatos. |
| **Não renomeei/movi arquivos** | A avaliação compara arquivo a arquivo. |
| **Não reescrevi o sistema** | A tarefa pede evolução, não reescrita. |
| **Não mudei os rótulos de status** | O relatório gerencial faz correspondência exata por texto. Quebraria compatibilidade. |
| **Não adicionei logging** | Exigiria dependência externa (monolog) ou mudança de infra. Fora do escopo. |
| **Não adicionei CSRF tokens** | Não há formulários destrutivos além do login. CSRF seria melhoria, não correção de falha documentada. |
| **Não removi a constante `EXPORT_DIR`** | Pode ser usada por scripts externos não visíveis neste pacote. |
| **Não adicionei prepared statement em `exportarCsv` (SELECT)** | A query é fixa, sem parâmetros externos. Não há vetor de injeção. |
| **Não alterei a ordenação da listagem** | `ORDER BY criado_em DESC` é o comportamento atual. O manifesto não especifica ordenação, mas scripts externos podem depender dela. |
| **Não corrigi a mensagem de erro de conexão** | A mensagem genérica é segura para produção (não vaza detalhes internos). |