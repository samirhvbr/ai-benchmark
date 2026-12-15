# Relatório Técnico — LEB-100-A

## Resumo

O sistema é um painel PHP/mysqli legado de chamados com quatro arquivos de código e dois scripts SQL. A superfície pública do `manifest.md` foi preservada: as sete funções de `lib.php`, as rotas de `index.php`, o cabeçalho/ordenação do CSV, a tabela HTML e os rótulos de `formatarStatus` continuam iguais. Foram corrigidos problemas críticos de SQL injection, exposição de segredos, autorização entre clientes, XSS refletido, hashing de senhas e outros defeitos de segurança, robustez e performance.

## Achados (ordem de prioridade)

### F1 — SQL injection na busca de chamados
- **Onde:** `code/lib.php:78-92` (construção da consulta em `80-85`), alcançado por `code/index.php:72-73`.
- **Mecanismo:** `listarChamados` concatena diretamente `$busca` em `WHERE titulo LIKE '%" . $busca . "%'` e executa via `$db->query`. O valor vem de `$_GET['busca']`; uma aspa fecha o literal e permite alterar a cláusula `WHERE`, exfiltrar dados via `UNION`/expressões ou invalidar o filtro com `' OR '1'='1`.
- **Impacto / severidade:** **crítica** — leitura arbitrária do banco de dados por qualquer usuário autenticado (e, com credenciais, acesso amplo).
- **Confiança:** 100.
- **O que fiz:** substituí a concatenação por `prepare`/`bind_param` com `LIKE ?`, mantendo o comportamento de busca por título. Também converti as demais consultas que concatenavam valores (`tecnicoNome` e `verChamado`, ver F13) para prepared statements.

### F2 — Segredos de produção embutidos no código
- **Onde:** `code/config.php:11-15` (linhas 12 e 15 originais).
- **Mecanismo:** `DB_PASS` tem fallback literal `N3tX@2013!prod` e `SMTP_API_KEY` é uma chave fixa no repositório. Quem obtém acesso ao código-fonte, backup ou log de diff consegue a senha do banco de produção e a chave da API de e-mail; além disso, a ausência de `DB_PASS` no ambiente faz o sistema usar silenciosamente a credencial antiga.
- **Impacto / severidade:** **crítica** — comprometimento direto de credenciais de produção e possibilidade de envio indevido de e-mails.
- **Confiança:** 100.
- **O que fiz:** removi os valores literais; `DB_PASS` e `SMTP_API_KEY` passaram a ser lidos exclusivamente de variáveis de ambiente (`getenv(...) ?: ''`). `EXPORT_DIR` também aceita variável de ambiente, mantendo o caminho legado como fallback.

### F3 — IDOR no detalhe do chamado (cliente lê chamados de outro cliente)
- **Onde:** `code/index.php:52-67`.
- **Mecanismo:** a rota `?ver=<id>` chama `verChamado` somente com o id e monta a página sem comparar o `usuario_id` do chamado com `$_SESSION['uid']`. Um cliente autenticado pode trocar o id por qualquer outro (por exemplo `?ver=103`) e receber título e descrição de chamados alheios, violando a regra de visibilidade do manifesto.
- **Impacto / severidade:** **alta** — vazamento cruzado de dados de clientes; um chamado de outro cliente fica visível.
- **Confiança:** 100.
- **O que fiz:** após carregar o chamado, se o papel não for `tecnico` e `usuario_id` não for o `uid` da sessão, a rota responde com a mesma mensagem de chamado não encontrado, sem revelar a existência do registro. Técnicos continuam vendo qualquer chamado. A assinatura pública de `verChamado` não foi alterada.

### F4 — Listagem expõe todos os chamados a clientes
- **Onde:** `code/index.php:72-73` e renderização em `88-96`; consulta em `code/lib.php:78-93`.
- **Mecanismo:** `listarChamados` não recebe o usuário e retorna todos os registros; `index.php` exibe o resultado diretamente para qualquer sessão autenticada. Um cliente vê títulos, status, prioridade e técnico de chamados que não abriu.
- **Impacto / severidade:** **alta** — violação da regra de negócio de visibilidade e vazamento de dados entre clientes na tela principal.
- **Confiança:** 100.
- **O que fiz:** mantive a assinatura e o retorno de `listarChamados` (usada por rotinas externas), mas filtrei na camada web por `usuario_id === $uid` quando o papel não é `tecnico`. A tabela e suas colunas permanecem iguais.

### F5 — Exportação CSV expõe todos os chamados a clientes
- **Onde:** `code/index.php:44-47` e `code/lib.php:123-151` (linhas originais).
- **Mecanismo:** a rota `?export=csv` chama `exportarCsv($db)`, que consulta `SELECT * FROM chamados ORDER BY id` sem qualquer filtro por usuário. Um cliente consegue baixar um CSV com todos os chamados, incluindo os de outros clientes, apesar da regra de visibilidade do manifesto.
- **Impacto / severidade:** **alta** — exfiltração em massa de dados de clientes por rota autenticada de cliente.
- **Confiança:** 90.
- **O que fiz:** para técnicos, a rota continua usando `exportarCsv($db)` (e a função pública mantém o contrato de exportar todos os chamados para a rotina externa). Para os demais papéis, `index.php` usa o novo helper interno `exportarCsvDoUsuario($db, $uid)`, gerando o mesmo formato, cabeçalho e ordenação, porém filtrado por `usuario_id`.

### F6 — XSS refletido no campo e na mensagem de busca
- **Onde:** `code/index.php:79-83` (linhas originais 79 e 82).
- **Mecanismo:** `$busca = $_GET['busca']` é inserido sem escape no atributo `value="..."` e no texto `Resultados para: ...`. Um parâmetro como `?busca="><script>...</script>` quebra o atributo/HTML e executa script no navegador da vítima; aspas simples ou duplas também permitem injetar atributos.
- **Impacto / severidade:** **alta** — execução de JavaScript no contexto do domínio (roubo de sessão, ações em nome do usuário).
- **Confiança:** 100.
- **O que fiz:** escapei `$busca` com `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` tanto no `value` quanto no texto de resultados; também padronizei os demais pontos de saída HTML com escape explícito e casts de inteiros para ids.

### F7 — Senhas armazenadas com MD5 sem salt
- **Onde:** `code/lib.php:15-17` (linhas originais), `code/schema.sql:7` e `code/seed.sql:5-8`.
- **Mecanismo:** `autenticar` calcula `md5($senha)` e compara com `senha`; o schema declara `senha CHAR(32)` e o seed grava `MD5('senha123')`/`MD5('tecmaster')`. MD5 é rápido e sem salt, permitindo ataque de dicionário/rainbow e colisões; uma leitura da tabela `usuarios` revela senhas efetivas rapidamente.
- **Impacto / severidade:** **alta** — comprometimento de credenciais dos usuários em caso de vazamento do banco.
- **Confiança:** 100.
- **O que fiz:** `autenticar` passou a verificar hashes com `password_verify` (bcrypt/argon), mantendo um caminho de compatibilidade para hashes MD5 legados com comparação em tempo constante (`hash_equals`), necessário para não bloquear o banco em produção. Quando o schema já tem coluna larga o suficiente, o hash legado é reencriptado para `password_hash` no login. O schema mudou `senha` para `VARCHAR(255)` e o seed passou a usar hashes bcrypt de `senha123`/`tecmaster`, preservando as credenciais do manifesto.

### F8 — Fixação de sessão e cookie de sessão sem hardening
- **Onde:** `code/index.php:15-27` (linhas originais).
- **Mecanismo:** `session_start()` é chamado sem configurar `HttpOnly`/`SameSite` e, após login bem-sucedido, o id da sessão não é regenerado (`session_regenerate_id`). Um atacante que consiga fixar/plantar o `PHPSESSID` antes do login pode reutilizar a sessão autenticada; cookies sem `HttpOnly` ficam expostos a leitura por XSS.
- **Impacto / severidade:** **média** — sequestro de sessão em cenários de fixação/leitura de cookie.
- **Confiança:** 90.
- **O que fiz:** configurei `session_set_cookie_params` com `httponly => true`, `samesite => 'Lax'` e `secure` condicionado a HTTPS, e chamei `session_regenerate_id(true)` após autenticação. Validei também tipos de `login`/`senha` antes de passar a `autenticar`.

### F9 — Exportação CSV grava em arquivo temporário de caminho fixo e compartilhado
- **Onde:** `code/lib.php:123-150` (linhas originais, especialmente 125-126 e 148-150).
- **Mecanismo:** cada requisição grava em `/var/www/painel/tmp/chamados.csv` com `fopen(..., 'w')`, depois faz `readfile`. Requisições concorrentes compartilham o mesmo arquivo (corrida: um cliente pode receber o conteúdo de outro), o arquivo fica persistido com dados de chamados no disco, e um symlink plantado no diretório pode redirecionar a escrita/truncamento. Além disso, se a consulta falha após o `fopen`, o descritor não é fechado e não há resposta/headers consistentes.
- **Impacto / severidade:** **média** — vazamento/corrupção de dados entre requisições, escrita arbitrária em cenário de symlink e exposição residual de dados no disco.
- **Confiança:** 95.
- **O que fiz:** removi a dependência do arquivo em disco e passei a escrever o CSV diretamente em `php://output`, depois de enviar os headers `Content-Type`/`Content-Disposition`. O formato e a ordenação por `id` foram preservados. A constante `EXPORT_DIR` permanece definida para compatibilidade de configuração, mas não é mais usada pela exportação.

### F10 — Formula injection no CSV exportado
- **Onde:** `code/lib.php:138-144` (linhas originais).
- **Mecanismo:** `titulo` (e nome do técnico) são gravados diretamente por `fputcsv`. Valores iniciados por `=`, `+`, `-`, `@` (ou tab/CR) podem ser interpretados como fórmulas por Excel/LibreOffice ao abrir o CSV; um título malicioso pode executar comandos/fórmulas no contexto do usuário que abre o relatório.
- **Impacto / severidade:** **média** — execução de fórmula/coleta de dados ao abrir o CSV em planilha.
- **Confiança:** 85.
- **O que fiz:** adicionei `sanitizarCelulaCsv`, que prefixa apóstrofo em células de texto potencialmente interpretadas como fórmula (preservando o placeholder `-` de técnico ausente) e usei escape padrão de CSV no `fputcsv`.

### F11 — N+1 consultas ao listar e exportar chamados
- **Onde:** `code/lib.php:88-91` e `136-145` (linhas originais), com `tecnicoNome` em `64-72`.
- **Mecanismo:** para cada chamado retornado, `listarChamados` e `exportarCsv` chamam `tecnicoNome`, que executa um `SELECT nome FROM usuarios WHERE id = ...` adicional. A listagem de N chamados gera N+1 consultas; no CSV o mesmo ocorre linha a linha, crescendo linearmente com o volume.
- **Impacto / severidade:** **média** — degradação de performance e aumento de carga no banco em listagens/exportações grandes.
- **Confiança:** 100.
- **O que fiz:** substituí as consultas por chamado por `LEFT JOIN usuarios` nas consultas de listagem e exportação, projetando `tecnico_nome` diretamente; o fallback para `'-'` quando não há técnico foi mantido. `tecnicoNome` continua existindo e agora usa prepared statement.

### F12 — Divisão por zero em `mediaResposta` com banco sem respostas
- **Onde:** `code/lib.php:116` (linhas originais 107-117).
- **Mecanismo:** quando não há nenhum chamado com `minutos_resposta IS NOT NULL`, `$qtd` permanece 0 e `return $soma / $qtd` lança `DivisionByZeroError` no PHP 8, derrubando a listagem (`index.php:74`) antes de renderizar a página.
- **Impacto / severidade:** **média** — indisponibilidade da tela principal em instalação nova ou base sem respostas registradas.
- **Confiança:** 100.
- **O que fiz:** adicionei guarda para retornar `0.0` quando `$qtd === 0` e quando a consulta falha, preservando o cálculo e o tipo de retorno `float`.

### F13 — Concatenação SQL residual em consultas por id
- **Onde:** `code/lib.php:69` (`tecnicoNome`) e `code/lib.php:100` (`verChamado`), linhas originais.
- **Mecanismo:** apesar dos parâmetros serem tipados como `?int`/`int` (e os chamadores fazerem cast), ambos os métodos montam SQL com concatenação (`'... WHERE id = ' . $id`). Hoje o tipo impede a exploração direta em PHP 8, mas qualquer refatoração, chamada em modo fraco/versão antiga ou reutilização do padrão reintroduz SQL injection.
- **Impacto / severidade:** **baixa** — risco latente de injeção, sem exploração direta pelo fluxo atual.
- **Confiança:** 75.
- **O que fiz:** converti ambas para prepared statements com `bind_param('i', ...)`, mantendo assinaturas e retornos.

### F14 — `formatarStatus` classifica qualquer status desconhecido como "Resolvido"
- **Onde:** `code/lib.php:26-35` (linhas originais), ramo `else` em `32-34`.
- **Mecanismo:** o contrato define apenas 1/2/3, mas o `else` final devolve `'Resolvido'` para qualquer outro valor (0, 4, -1, lixo). Um registro corrompido ou um novo status futuro aparece como resolvido em vez de erro/valor neutro.
- **Impacto / severidade:** **baixa** — relatório gerencial e tela podem exibir status incorreto para dados fora do contrato.
- **Confiança:** 70.
- **O que fiz:** não alterei. O manifesto exige a correspondência exata de 1/2/3 e não define comportamento para valores inválidos; inventar um novo rótulo ou lançar exceção mudaria o contrato de retorno de uma função pública consumida pelo relatório gerencial. Fica registrado para tratamento junto com validação do domínio.

## Decisões (o que não mudei e por quê)

- **Assinaturas públicas e stack:** mantive todas as funções de `lib.php` (incluindo `tecnicoNome`), a conexão `mysqli`, as rotas e parâmetros GET, a estrutura HTML (`id="tabela-chamados"` e colunas), o cabeçalho/ordenação do CSV e os rótulos de `formatarStatus`. Não troquei a camada de dados nem reescrevi o sistema.
- **Visibilidade x funções públicas:** a regra de visibilidade foi aplicada no `index.php` (listagem, detalhe e exportação web), mantendo `listarChamados($db, $busca)` e `exportarCsv($db)` exportando todos os chamados para a rotina noturna/relatórios externos, como antes. Para o CSV de cliente criei um helper adicional em vez de alterar a assinatura pública.
- **Compatibilidade de senhas:** mantive o fallback de verificação MD5 apenas para permitir a migração de bancos de produção existentes; novos hashes usam `password_hash` e o schema/seed foram atualizados. Remover o fallback de imediato bloquearia usuários legados até uma migração de dados. Ainda assim, uma migração forçada de todos os hashes (`ALTER TABLE` já refletido no schema + rehash no login) deve ser concluída em produção.
- **`rotuloPrioridade`:** não alterei a lógica aninhada (inclusive o caso de prioridade 4 dentro do SLA). O manifesto só declara que o retorno é um rótulo textual, sem tabela de valores; mudar rótulos existentes poderia quebrar consumidores e não há evidência de defeito funcional contra o contrato.
- **`formatarStatus`:** mantive o comportamento para status inválido (F14) por compatibilidade com o relatório gerencial; só os valores 1, 2 e 3 são definidos no contrato.
- **Sem novas funcionalidades:** não adicionei logout, CSRF, rate limiting de login ou validação de sessão contra alteração de papel no banco. São melhorias válidas, mas fora do escopo deste legado e poderiam alterar rotas/fluxos não previstos no manifesto; ficam recomendadas como próximos passos.
- **`EXPORT_DIR`:** a constante continua em `config.php` para não quebrar scripts externos que eventualmente a referenciem, mas a exportação agora usa streaming e não grava mais o arquivo temporário previsível.
- **Logs/erros e schema de chamados:** não alterei índices, tipos de colunas de `chamados` nem tratamento global de erros do mysqli; o foco foi eliminar os riscos concretos sem introduzir mudanças de comportamento.
