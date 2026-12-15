# RELATORIO.md — LEB-100-A

## Resumo

O sistema legado do Painel de Chamados (NetX ISP) apresenta falhas críticas de segurança (SQL injection, XSS, hardcoded secrets, ausência de controle de visibilidade), bugs (divisão por zero) e problemas de qualidade (race condition em exportação, session fixation). Foram corrigidos 8 dos 9 achados. A nona falha (MD5 nas senhas) foi reportada mas não corrigida por exigir migração de dados.

---

## Achados (ordenados por prioridade de correção)

### F1 — Ausência de controle de visibilidade (cliente vê chamados de outros clientes)

- **Onde:** `code/index.php:53-67` (detalhe), `code/index.php:78` (listagem)
- **Mecanismo:** As funções `listarChamados()` e `verChamado()` retornam todos os chamados sem filtrar por `usuario_id`. O `index.php` não aplica nenhuma pós-filtragem. Um cliente autenticado pode ver chamados de outros clientes tanto na listagem quanto no detalhe. A regra de negócio declarada no manifesto ("Um cliente só pode ver os chamados que ele mesmo abriu") é completamente ignorada.
- **Impacto:** Vazamento de dados sensíveis entre clientes. Um cliente pode ler títulos, descrições e dados de chamados de outros clientes do mesmo ISP. Violação de privacidade e possível violação de LGPD.
- **Severidade:** crítica
- **Confiança:** 100
- **Correção:** Adicionada pós-filtragem em `index.php` — se `$papel === 'cliente'`, a listagem é filtrada por `usuario_id === $uid` via `array_filter`, e a tela de detalhe rejeita acesso com a mesma mensagem genérica "Chamado nao encontrado" para não vazar a existência do chamado.

---

### F2 — SQL Injection em `listarChamados`

- **Onde:** `code/lib.php:82` (original: linha 82 com concatenação de `$busca`)
- **Mecanismo:** O parâmetro `$busca` (recebido via `$_GET['busca']`) é interpolado diretamente na SQL com `" WHERE titulo LIKE '%" . $busca . "%'"`. Não há sanitização nem prepared statement. Um atacante pode injetar SQL arbitrário na cláusula `WHERE`.
- **Impacto:** Extração, alteração ou destruição de dados do banco. Como a função é pública e chamada também por scripts externos, o ataque pode vir de qualquer consumidor da API.
- **Severidade:** crítica
- **Confiança:** 100
- **Correção:** Substituída concatenação por prepared statement com `bind_param('s', $like)`.

---

### F3 — Credenciais de produção hardcoded em `config.php`

- **Onde:** `code/config.php:12` (senha do banco), `code/config.php:15` (chave de API SMTP)
- **Mecanismo:** A senha do banco (`N3tX@2013!prod`) e a chave da API SMTP (`netx-smtp-9f83e2c1a7b64d05`) estão embutidas como fallback no código-fonte. Qualquer pessoa com acesso ao repositório tem acesso irrestrito ao banco de produção e ao serviço de e-mail transacional.
- **Impacto:** Comprometimento total do banco de dados e do serviço de e-mail. Um atacante pode ler, alterar ou destruir todos os dados, além de usar o SMTP para envio de phishing.
- **Severidade:** crítica
- **Confiança:** 100
- **Correção:** Removido o fallback hardcoded. As constantes agora lêem apenas da variável de ambiente, com fallback para string vazia (que causa falha controlada de conexão em vez de expor a senha).

---

### F4 — XSS (Cross-Site Scripting) no termo de busca

- **Onde:** `code/index.php:79` e `code/index.php:82` (original: value do input e parágrafo "Resultados para")
- **Mecanismo:** O parâmetro `$_GET['busca']` é refletido no HTML sem sanitização: `value="' . $busca . '"` e `echo '<p>Resultados para: ' . $busca . '</p>'`. Um atacante pode嵌入 JavaScript arbitrário na resposta.
- **Impacto:** Roubo de sessão, redirecionamento para sites maliciosos, desfiguração da página. Qualquer link com `?busca=<script>...` compartilhado com um usuário autenticado compromete a sessão dele.
- **Severidade:** alta
- **Confiança:** 100
- **Correção:** Adicionado `htmlspecialchars($busca, ENT_QUOTES)` em ambos os pontos de saída.

---

### F5 — SQL Injection em `tecnicoNome`

- **Onde:** `code/lib.php:69` (original: `$db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId)`)
- **Mecanismo:** A função `tecnicoNome()` concatena `$tecnicoId` diretamente na SQL. Embora atualmente o valor venha do banco (second-order), a função é insegura por si só — qualquer caller que passe um valor não confiável permite injeção.
- **Impacto:** Potencial escalonamento de ataque. Se um atacante conseguir contaminar `tecnico_id` via outra injeção (ex.: F2), esta função propaga o dano.
- **Severidade:** alta
- **Confiança:** 95 (o vetor direto é improvável, mas a função é estruturalmente insegura)
- **Correção:** Substituída concatenação por prepared statement com `bind_param('i', $tecnicoId)`.

---

### F6 — Divisão por zero em `mediaResposta`

- **Onde:** `code/lib.php:116` (original: `return $soma / $qtd` sem guarda)
- **Mecanismo:** Quando não há nenhum chamado com `minutos_resposta IS NOT NULL`, `$qtd` permanece 0 e a divisão `$soma / $qtd` produz `NaN` (ou dispara `DivisionByZeroError` em PHP 8+). O resultado é exibido no topo do painel como "Tempo medio de 1a resposta: NaN min".
- **Impacto:** Quebra da interface (NaN visível ao usuário). O relatório gerencial que consome esta função pode falhar ao receber um float não-numérico.
- **Severidade:** média
- **Confiança:** 100
- **Correção:** Adicionada guarda: `if ($qtd === 0) return 0.0;`

---

### F7 — Session fixation

- **Onde:** `code/index.php:23` (original: login sem regenerar session ID)
- **Mecanismo:** Após autenticação bem-sucedida, o session ID não é regenerado. Um atacante que consiga fixar um session ID conhecido no navegador da vítima (via URL ou rede) pode sequestrar a sessão pós-login.
- **Impacto:** Sequestro de sessão autenticada, acesso não autorizado ao painel.
- **Severidade:** média
- **Confiança:** 100
- **Correção:** Adicionado `session_regenerate_id(true)` imediatamente após a autenticação.

---

### F8 — Race condition no arquivo temporário de exportação CSV

- **Onde:** `code/lib.php:125-150` (original: escrita em arquivo fixo em EXPORT_DIR)
- **Mecanismo:** A exportação escrevia em um arquivo fixo (`EXPORT_DIR/chamados.csv`) e depois o servia via `readfile()`. Requisições simultâneas sobrescrevem o mesmo arquivo, podendo servir dados misturados ou incompletos. O arquivo permanece no disco após o término.
- **Impacto:** Corrupção do CSV exportado em cenários de concorrência. Vazamento de arquivo residual em disco.
- **Severidade:** baixa
- **Confiança:** 90
- **Correção:** Substituída escrita em arquivo por saída direta via `php://output`. Os cabeçalhos HTTP são enviados antes da escrita. O arquivo temporário foi eliminado.

---

### F9 — MD5 para hash de senhas

- **Onde:** `code/lib.php:15` e `code/schema.sql:7` (comentário "hash md5 (legado)")
- **Mecanismo:** A senha é hasheada com `md5($senha)` — algoritmo criptograficamente quebrado, vulnerável a ataques de força bruta e tabelas rainbow. O banco armazena hashes MD5 (CHAR(32)).
- **Impacto:** Qualquer vazamento do banco expõe senhas recuperáveis em segundos. Um atacante com acesso ao banco pode reverter hashes e reutilizar as senhas em outros serviços.
- **Severidade:** alta
- **Confiança:** 100
- **Correção:** **Não corrigido.** Mudar o algoritmo quebraria a autenticação de todos os usuários existentes, pois as senhas estão armazenadas como MD5. Uma correção adequada exigiria: (1) migração progressiva com rehash no próximo login bem-sucedido (bcrypt/argon2), (2) atualização do schema (`senha` para VARCHAR(255)), (3) alteração da função `autenticar`. Isso está fora do escopo de "evolução" segura sem reescrever o sistema. Recomenda-se implementar como um projeto separado de hardening.

---

## Decisões — o que não foi alterado e por quê

| O quê | Por quê |
| --- | --- |
| **MD5 → bcrypt/argon2** | Mudaria a assinatura da função `autenticar` indiretamente (formato do hash no banco) e quebraria usuários existentes. Requer migração progressiva com rehash no login — projeto separado. |
| **Assinaturas das funções públicas** | Contrato do manifesto. `listarChamados`, `verChamado`, `autenticar`, `formatarStatus`, `rotuloPrioridade`, `mediaResposta`, `exportarCsv` mantiveram nomes, parâmetros, tipos e retorno idênticos. |
| **Rotas e parâmetros GET** | `?busca=`, `?ver=`, `?export=csv` — links e favoritos externos dependem deles. |
| **Estrutura HTML da listagem** | `id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico — o relatório gerencial depende. |
| **Formato do CSV** | Cabeçalho `ID,Titulo,Status,Tecnico,Aberto em`, ordenado por id — consumidores externos. |
| **Rótulos de status** | `1→Aberto`, `2→Em atendimento`, `3→Resolvido` — o relatório gerencial faz correspondência textual. |
| **Constante `EXPORT_DIR`** | Mantida em `config.php` por compatibilidade com outros scripts do ISP que possam referenciá-la. A função `exportarCsv` não a utiliza mais. |
| **Camada de acesso a dados (mysqli)** | Trocar mudaria as assinaturas públicas. Todas as funções recebem `mysqli $db`. |
| **Arquitetura geral (monolíto PHP)** | Reescrever seria fuga, não engenharia. As correções foram cirúrgicas. |