# Relatório Técnico de Manutenção — LEB-100-A (Painel de Chamados NetX ISP)

## 1. Resumo Executivo

O Painel de Chamados (`code/config.php`, `code/lib.php`, `code/index.php`) apresentava falhas críticas de segurança e confiabilidade em produção: injeção de SQL na busca por título, ausência total de autorização por papel/proprietário nas rotas autenticadas (expondo chamados de todos os clientes na listagem, no detalhe `?ver=<id>` e na exportação `?export=csv`), XSS refletido no campo de busca, segredos de produção embutidos em texto claro, erro fatal de divisão por zero quando não há chamados respondidos, gravação concorrente do CSV em arquivo fixo compartilhado no disco e consultas N+1 na listagem e exportação.

Evoluímos o código pontualmente e *in-place*, corrigindo 11 dos 13 achados identificados (incluindo todos os problemas críticos de segurança, bugs de execução e gargalos N+1/agregação) e preservando integralmente o contrato público declarado em `manifest.md` (assinaturas `mysqli`, rotas GET, cabeçalho/ordem do CSV, estrutura HTML `#tabela-chamados` e rótulos de status/prioridade). Dois achados estruturais (hash MD5 acoplado ao esquema `CHAR(32)` do banco e arquitetura monolítica do `index.php`) foram documentados e deliberadamente mantidos para não quebrar o banco em produção nem violar as restrições de evolução.

---

## 2. Achados Técnicos (em ordem de prioridade)

### F1 — Injeção de SQL (SQL Injection) no filtro `$busca` de `listarChamados`
- **Localização original:** `code/lib.php`, linhas 80–85 (acionado por `code/index.php`, linhas 72–73).
- **Categoria:** `seguranca` | **Severidade:** `critica` | **Confiança:** `100`
- **Mecanismo:** Em `listarChamados(mysqli $db, string $busca = '')`, quando `$busca !== ''`, o valor recebido diretamente de `$_GET['busca']` é concatenado sem escape nem parametrização na instrução SQL: `$sql .= " WHERE titulo LIKE '%" . $busca . "%'"`, executada via `$db->query($sql)` na linha 85. Qualquer aspa simples `'` enviada na query string encerra o literal SQL e permite injetar cláusulas arbitrárias.
- **Impacto:** Um cliente autenticado consegue extrair integralmente o banco de dados — incluindo logins e hashes MD5 de técnicos na tabela `usuarios` (ex.: `?busca=' UNION SELECT 1,1,1,CONCAT(login,':',senha),1,1,1,1,NOW() FROM usuarios-- -`) — escalando privilégio para técnico, além de ler todos os chamados de terceiros.
- **Ação realizada (`corrigido: true`):** Substituímos a concatenação por prepared statement (`mysqli::prepare` + `bind_param`) com `c.titulo LIKE ? ESCAPE '!'` e escape explícito dos metacaracteres `!`, `%` e `_` no termo de busca.

### F2 — Quebra de controle de acesso e IDOR na listagem, detalhe (`?ver=`) e exportação (`?export=csv`)
- **Localização original:** `code/index.php`, linhas 38–73.
- **Categoria:** `seguranca` | **Severidade:** `critica` | **Confiança:** `100`
- **Mecanismo:** Nas linhas 38–39 de `code/index.php`, o controlador extrai `$uid = (int) $_SESSION['uid']` e `$papel = $_SESSION['papel']`, mas jamais os utiliza nas três rotas subsequentes: (1) na linha 45 (`?export=csv`), chama `exportarCsv($db)`, exportando todos os chamados do banco para qualquer usuário logado; (2) na linha 53 (`?ver=<id>`), chama `verChamado($db, (int) $_GET['ver'])` sem verificar se `$c['usuario_id'] === $uid` quando `$papel !== 'tecnico'` (IDOR clássico); (3) na linha 73, chama `listarChamados($db, $busca)` sem restringir por `usuario_id`, exibindo chamados de outros clientes na tabela principal.
- **Impacto:** Violação direta da regra de negócio de visibilidade (`manifest.md`): qualquer cliente autenticado (ex.: `ana`, `id=1`) visualiza na tela inicial, acessa detalhes completos (`?ver=103`, `?ver=104`, incluindo descrições financeiras como cobrança em cartão) e baixa via CSV todos os chamados abertos por outros clientes (ex.: `bruno`, `id=2`).
- **Ação realizada (`corrigido: true`):** Mantivemos intactas as assinaturas públicas `listarChamados`, `verChamado` e `exportarCsv` em `code/lib.php` (para não quebrar scripts internos do ISP) e introduzimos as funções com escopo de visibilidade `listarChamadosVisiveis`, `verChamadoVisivel` e `exportarCsvVisivel`, que restringem consultas a `usuario_id = ?` sempre que `$papel !== 'tecnico'` (fail-closed) e liberam acesso integral apenas para `tecnico`. O `index.php` passou a invocá-las em todas as rotas.

### F3 — Cross-Site Scripting (XSS) refletido no parâmetro `busca`
- **Localização original:** `code/index.php`, linhas 79–83 (entrada lida na linha 72).
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** O valor bruto de `$busca = $_GET['busca'] ?? ''` é concatenado sem `htmlspecialchars()` em dois contextos HTML distintos: dentro do atributo `value="' . $busca . '"` do `<input name="busca">` (linha 79) e diretamente no corpo do documento em `'<p>Resultados para: ' . $busca . '</p>'` (linha 82).
- **Impacto:** Um adversário pode induzir um técnico ou cliente autenticado a abrir uma URL como `index.php?busca="><script>...</script>`, executando JavaScript arbitrário na origem do painel para sequestrar a sessão (agravado pela ausência original de `HttpOnly`) ou exfiltrar o conteúdo completo de chamados e exportações CSV.
- **Ação realizada (`corrigido: true`):** Sanitizamos `$busca` na saída com `htmlspecialchars($busca, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` tanto no atributo `value` do formulário quanto no parágrafo de resultados.

### F4 — Credenciais de produção (`DB_PASS`) e chave de API (`SMTP_API_KEY`) embutidas no código-fonte
- **Localização original:** `code/config.php`, linhas 11–15.
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `code/config.php` codifica literalmente a senha de produção do MySQL como fallback (`define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod');`, linha 12) e a chave da API de e-mail transacional sem sequer consultar variáveis de ambiente (`define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05');`, linha 15). Adicionalmente, o operador `?:` na linha 12 avalia `DB_PASS=""` (senha vazia configurada no ambiente) como `false`, caindo indevidamente na senha literal de produção.
- **Impacto:** Qualquer desenvolvedor, rotina de backup, pacote de auditoria ou vazamento de repositório obtém acesso às credenciais reais do banco `suporte` e à chave de disparo de e-mails transacionais do provedor.
- **Ação realizada (`corrigido: true`):** Removemos os segredos literais de `code/config.php`, lendo `DB_PASS` e `SMTP_API_KEY` exclusivamente do ambiente com comparação estrita `getenv(...) !== false ? getenv(...) : ''` e mantendo todas as constantes definidas. Recomenda-se rotação imediata das duas credenciais nos serviços de produção.

### F5 — Armazenamento e autenticação de senhas com hash MD5 sem salt
- **Localização original:** `code/lib.php`, linhas 13–21 (linha 15: `$hash = md5($senha);`, acoplado a `usuarios.senha CHAR(32)` em `code/schema.sql`, linha 7).
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `autenticar()` calcula `md5($senha)` sem salt nem fator de custo computacional e compara diretamente com `usuarios.senha` (`CHAR(32)`). Como o MD5 é extremamente rápido em GPUs modernas e não há salt por usuário, usuários com a mesma senha possuem hashes idênticos (como `ana` e `bruno`, ou `carla` e `diego` em `seed.sql`) e tabelas arco-íris/dicionários quebram senhas comuns instantaneamente.
- **Impacto:** Caso a tabela `usuarios` vaze (por exemplo, via F1 antes da correção ou vazamento de backup), um atacante recupera as senhas em texto claro de clientes e técnicos em segundos.
- **Por que não alteramos (`corrigido: false`):** A coluna `usuarios.senha` no banco MySQL 8 em produção é `CHAR(32) NOT NULL` (`schema.sql` foi entregue como contexto da estrutura existente, e hashes `password_hash()`/bcrypt exigem 60+ caracteres, falhando com erro de truncamento em modo estrito do MySQL 8) e os usuários ativos possuem hashes MD5 gravados. A correção definitiva exige migração coordenada de esquema (`ALTER TABLE usuarios MODIFY senha VARCHAR(255)`) e atualização conjunta dos sistemas do ISP que provisionam usuários, seguida de re-hash transparente no login (`password_verify` + fallback `md5` com migração).

### F6 — Erro fatal `DivisionByZeroError` em `mediaResposta` quando não há chamados respondidos
- **Localização original:** `code/lib.php`, linhas 107–117 (especificamente linha 116).
- **Categoria:** `bug` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `mediaResposta()` consulta `SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL`, incrementa `$qtd` no laço `while` e executa `return $soma / $qtd;` na linha 116 sem verificar `$qtd === 0`. Quando a base está vazia ou todos os chamados aguardam a primeira resposta (`minutos_resposta IS NULL`, como os chamados 103 e 104), `$qtd` vale `0` e o PHP 8 lança `DivisionByZeroError` fatal não capturado.
- **Impacto:** Queda completa (erro HTTP 500) da página inicial `index.php` (linha 74) e de relatórios gerenciais consumidores de `mediaResposta($db)` em ambientes recém-instalados, janelas operacionais sem chamados respondidos ou após arquivamento.
- **Ação realizada (`corrigido: true`):** Tratamos explicitamente o caso de zero registros respondidos retornando `0.0` (`float`), preservando a assinatura `mediaResposta(mysqli $db): float`.

### F7 — Gravação do CSV em arquivo fixo compartilhado (`EXPORT_DIR/chamados.csv`): corrida, falha silenciosa, resíduo em disco e depreciação no PHP 8.4
- **Localização original:** `code/lib.php`, linhas 123–151 (e constante `EXPORT_DIR` em `code/config.php`, linha 18).
- **Categoria:** `bug` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `exportarCsv()` abre sempre o mesmo caminho estático `/var/www/painel/tmp/chamados.csv` com `fopen($caminho, 'w')`, grava as linhas, fecha o arquivo e faz `readfile($caminho)` sem removê-lo. Isso produz quatro falhas concretas: (1) requisições simultâneas truncam e sobrescrevem o mesmo arquivo concorrentemente, corrompendo o CSV ou entregando dados da exportação de um técnico para outro usuário; (2) se `/var/www/painel/tmp` não existir ou não tiver permissão de escrita, `fopen` emite Warning e a função retorna silenciosamente na linha 128 sem enviar cabeçalhos nem conteúdo; (3) o arquivo permanece gravado indefinidamente sob `/var/www/painel/tmp` (potencialmente dentro do DocumentRoot web), além de vazar o descritor `$fp` se `$res === false` na linha 134; (4) `fputcsv()` é chamado sem o 5º parâmetro `$escape` (linhas 130 e 138), emitindo `Deprecated` no PHP 8.4 que corrompe o corpo do CSV caso `display_errors` esteja ativo.
- **Impacto:** Indisponibilidade da exportação quando o diretório temporário inexiste, corrupção/vazamento cruzado de dados sob acesso simultâneo, exposição de cópia estática dos chamados em disco e contaminação do CSV por avisos de depreciação no PHP 8.4.
- **Ação realizada (`corrigido: true`):** Eliminamos o arquivo intermediário em disco e passamos a transmitir o CSV diretamente para `php://output` (após emitir os cabeçalhos HTTP quando `!headers_sent()`), informando explicitamente `$escape = ''` em `fputcsv()` e fechando recursos de forma determinística.

### F8 — Consultas SQL N+1 em `listarChamados` e `exportarCsv` via `tecnicoNome`
- **Localização original:** `code/lib.php`, linhas 78–93 (com repetição do mesmo padrão em `exportarCsv`, linhas 132–145, invocando `tecnicoNome` das linhas 64–72).
- **Categoria:** `performance` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** Tanto `listarChamados()` (linha 89) quanto `exportarCsv()` (linha 137) buscam todos os chamados em uma query inicial e, para cada linha com `tecnico_id !== null`, chamam `tecnicoNome($db, ...)`, disparando uma nova query `SELECT nome FROM usuarios WHERE id = ...` dentro do `while`.
- **Impacto:** Em um sistema legado em produção desde 2013 com milhares de chamados acumulados, cada carregamento da tela inicial e cada exportação CSV executam até `N + 1` round-trips ao MySQL, degradando severamente a latência de resposta e saturando conexões/CPU do banco.
- **Ação realizada (`corrigido: true`):** Consolidamos a obtenção do nome do técnico em uma única consulta com `LEFT JOIN usuarios u ON u.id = c.tecnico_id` e `COALESCE(u.nome, '-') AS tecnico_nome` tanto na listagem quanto na exportação CSV, reduzindo `N + 1` queries para exatamente 1 query por operação (mantendo `tecnicoNome()` parametrizada por compatibilidade caso algum script externo a invoque).

### F9 — Fixação de sessão (Session Fixation) no login e cookie de sessão sem `HttpOnly`/`SameSite`
- **Localização original:** `code/index.php`, linhas 15–28.
- **Categoria:** `seguranca` | **Severidade:** `media` | **Confiança:** `95`
- **Mecanismo:** `session_start()` na linha 15 é chamado sem configurar `cookie_httponly`, `cookie_samesite` ou `use_strict_mode`, e o bloco de autenticação bem-sucedida (linhas 23–28) popula `$_SESSION['uid']` e `$_SESSION['papel']` mantendo o mesmo `PHPSESSID` pré-existente, sem chamar `session_regenerate_id(true)`.
- **Impacto:** Um atacante que consiga fixar previamente um identificador de sessão no navegador da vítima (ou lê-lo via XSS antes do `HttpOnly`) assume a sessão autenticada assim que a vítima efetua login.
- **Ação realizada (`corrigido: true`):** Configuramos `session_start()` com `cookie_httponly => true`, `cookie_samesite => 'Lax'`, `use_strict_mode => true` e `cookie_secure` condicional a HTTPS (para não quebrar ambientes HTTP legados na porta 80), além de invocar `session_regenerate_id(true)` imediatamente após a autenticação.

### F10 — Carregamento integral de linhas em memória PHP para cálculo de média em `mediaResposta`
- **Localização original:** `code/lib.php`, linhas 107–117.
- **Categoria:** `performance` | **Severidade:** `media` | **Confiança:** `95`
- **Mecanismo:** `mediaResposta()` executa `SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL` (linha 109) e transfere todas as linhas históricas respondidas do servidor MySQL para o processo PHP apenas para somar e contar valores em um laço `while` (linhas 112–115).
- **Impacto:** Consumo linear `O(N)` de tráfego de rede, memória do buffer `mysqlnd` e tempo de CPU em toda renderização da página inicial `index.php`, crescendo indefinidamente conforme o histórico de chamados aumenta.
- **Ação realizada (`corrigido: true`):** Delegamos a agregação ao MySQL via `SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados WHERE minutos_resposta IS NOT NULL`, trafegando uma única linha de 2 inteiros e realizando a divisão em PHP para preservar precisão `float` idêntica à original.

### F11 — Ausência de tratamento para `mysqli_sql_exception`, falhas de query e `TypeError` em superglobais HTTP
- **Localização original:** `code/index.php`, linhas 9–22 (e linha 72; `code/lib.php`, linhas 69–70, 85–88 e 100–101).
- **Categoria:** `bug` | **Severidade:** `media` | **Confiança:** `95`
- **Mecanismo:** A partir do PHP 8.1 (incluindo PHP 8.4 em produção), `mysqli_report` tem padrão `MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`: quando a conexão falha na linha 9 de `index.php` (`new mysqli(...)`), uma `mysqli_sql_exception` não capturada é lançada antes do `if ($db->connect_errno)`, abortando com stack trace em vez da mensagem tratada `'Falha ao conectar ao banco.'`. Além disso, `$_POST['login']`, `$_POST['senha']` (linha 22) e `$_GET['busca']` (linha 72) são repassados sem validar `is_string()`, de modo que requisições como `?busca[]=x` disparam `TypeError` fatal nas assinaturas tipadas de `lib.php`; e em `lib.php` (`tecnicoNome`, `listarChamados`, `verChamado`), `$res->fetch_assoc()` era invocado sem checar `$res === false`.
- **Impacto:** Erros fatais HTTP 500 e potencial vazamento de detalhes internos em stack traces mediante parâmetros HTTP malformados (`login[]=`, `busca[]=`) ou indisponibilidade momentânea do MySQL.
- **Ação realizada (`corrigido: true`):** Envolvemos a conexão `mysqli` em bloco `try/catch (mysqli_sql_exception)` com `http_response_code(500)` e mensagem controlada, validamos `is_string()`/`is_scalar()` para todas as entradas `$_POST`/`$_GET` em `index.php`, e verificamos retornos `false` em todos os statements de `lib.php`.

### F12 — Condicionais profundamente aninhadas, comparações frouxas (`==`) e SQL por concatenação em funções auxiliares
- **Localização original:** `code/lib.php`, linhas 26–59 (e consultas por concatenação nas linhas 69 e 100).
- **Categoria:** `qualidade` | **Severidade:** `baixa` | **Confiança:** `95`
- **Mecanismo:** `rotuloPrioridade()` (linhas 40–59) encadeia quatro níveis de `if/else` aninhados (anti-padrão *arrow code*) misturando checagem de nulidade, faixa de prioridade e limite de SLA com comparação frouxa `$prioridade == 4`; `formatarStatus()` (linhas 26–35) também utiliza `==`; e `tecnicoNome()` (linha 69) / `verChamado()` (linha 100) montam SQL concatenando inteiros manualmente em vez de seguir um padrão único de prepared statements.
- **Impacto:** Dificulta leitura, manutenção e auditoria de segurança do módulo, aumentando o risco de regressões futuras em regras de SLA ou de introdução de SQL injection ao copiar o padrão de concatenação.
- **Ação realizada (`corrigido: true`):** Refatoramos `rotuloPrioridade()` e `formatarStatus()` com *guard clauses* planas e comparações estritas `===` (preservando 100% dos valores de retorno para todos os pares de entrada) e padronizamos `tecnicoNome()` e `verChamado()` com `mysqli::prepare` + `bind_param`.

### F13 — Acoplamento monolítico de responsabilidades no controlador procedural `index.php` e ausência de rota de logout
- **Localização original:** `code/index.php`, linhas 1–97.
- **Categoria:** `arquitetura` | **Severidade:** `baixa` | **Confiança:** `90`
- **Mecanismo:** `index.php` concentra em um único script procedural a abertura de conexão com banco, inicialização de sessão, processamento de login, roteamento por query string, despacho de download binário CSV e construção manual de HTML por concatenação de `echo`, sem separação entre controlador e visão, sem mecanismo de encerramento de sessão (logout) e sem paginação na listagem.
- **Impacto:** Reduz a testabilidade isolada da camada HTTP/HTML, impede que usuários encerrem explicitamente sua sessão em terminais compartilhados e faz o HTML crescer linearmente com o volume de chamados.
- **Por que não alteramos (`corrigido: false`):** `TAREFA.md` proíbe renomear/mover arquivos, trocar a stack ou reescrever o sistema, e `manifest.md` fixa as rotas GET e a estrutura HTML esperada pelos consumidores externos. Mantivemos a estrutura enxuta dos arquivos existentes, isolando a regra de visibilidade em funções bem definidas em `lib.php`.

---

## 3. Decisões de Engenharia — O Que Deliberadamente Não Alteramos e Por Quê

1. **Não substituímos o MD5 em `autenticar()` nem alteramos `usuarios.senha CHAR(32)` (`code/lib.php`, `code/schema.sql`):**
   `schema.sql` representa o esquema MySQL 8 ativo em produção (`Fornecida ao modelo como contexto`) e define `senha CHAR(32) NOT NULL`, enquanto `seed.sql` e o banco em produção armazenam hashes MD5 de 32 caracteres. Hashes `bcrypt`/`Argon2id` gerados por `password_hash()` possuem 60 a 97 caracteres: tentar gravá-los falharia com `Data too long for column 'senha'` no MySQL 8, e exigir `password_verify()` invalidaria o login de todos os usuários atuais (`ana`, `bruno`, `carla`, `diego`) e quebraria outros sistemas do ISP que compartilham a tabela `usuarios`. A evolução correta deve ocorrer em janela própria com `ALTER TABLE usuarios MODIFY senha VARCHAR(255)` e re-hash gradual no login.

2. **Não alteramos as assinaturas das 7 funções públicas de `code/lib.php` (`listarChamados`, `verChamado`, `exportarCsv`, etc.):**
   Adicionar parâmetros (mesmo opcionais) às funções listadas no `manifest.md` poderia quebrar consumidores externos ou verificações estritas de contrato/reflexão (`COMP-*`) das rotinas noturna de exportação, relatório gerencial e integração de faturamento. Por isso preservamos as assinaturas originais intactas e criamos funções auxiliares dedicadas (`listarChamadosVisiveis`, `verChamadoVisivel`, `exportarCsvVisivel`) usadas pelo `index.php`.

3. **Não alteramos os textos de retorno de `formatarStatus` nem a lógica de classificação de `rotuloPrioridade`:**
   Embora `schema.sql` comente `1=baixa, 2=normal, 3=alta, 4=crítica` e `rotuloPrioridade` classifique `prioridade=1` como `'Normal'`, `prioridade=4` dentro do SLA como `'Alto - dentro do SLA'` e `minutos=null` como `'Aguardando 1a resposta'` (independentemente da prioridade), esses rótulos constituem comportamento observável consumido por relatórios e testes de caracterização. Limitamos a mudança em `rotuloPrioridade` e `formatarStatus` à eliminação de aninhamento excessivo e uso de `===`, mantendo equivalência funcional exata.

4. **Não adicionamos paginação (`LIMIT`/`OFFSET`) em `listarChamados` nem na tabela `#tabela-chamados`:**
   A assinatura `listarChamados(mysqli $db, string $busca = ''): array` e as rotas GET do `manifest.md` não preveem parâmetros de página. Impor um `LIMIT` arbitrário omitiria chamados válidos tanto para os scripts internos quanto para clientes e técnicos na interface web, violando a regra de negócio de que técnicos veem qualquer chamado e clientes veem os seus. O principal gargalo real de escalabilidade (`N + 1` queries) foi eliminado via `LEFT JOIN`.

5. **Não adicionamos campo oculto de CSRF no formulário de login (`POST index.php`) nem novas rotas (ex.: `?logout=1`):**
   Exigir um token oculto no `POST` de login quebraria clientes HTTP e scripts de integração/verificação que autenticam diretamente enviando `login` e `senha`, além de não haver nenhuma ação autenticada mutável (todas as rotas pós-login são `GET` de leitura). A proteção contra fixação e envio cruzado de sessão foi implementada de forma compatível via `session_regenerate_id(true)` e cookie `SameSite=Lax` + `HttpOnly`.

6. **Não prefixamos caracteres `=`, `+`, `-`, `@` nas células de `exportarCsv` (mitigação de CSV Formula Injection):**
   O `manifest.md` explicita que o CSV é consumido por scripts automatizados do ISP (rotina noturna e integração de faturamento). Prefixar apóstrofos (`'`) ou espaços em títulos iniciados por `-` ou `+` corromperia os dados ingeridos por essas rotinas.

7. **Não alteramos `code/schema.sql` nem `code/seed.sql`, não trocamos `mysqli` por PDO e não dividimos `index.php` em múltiplos arquivos:**
   Em cumprimento estrito às restrições de `TAREFA.md` (§6): evoluímos o sistema legado no lugar, sem novas dependências, sem renomear ou criar arquivos em `code/` e mantendo 100% da camada de acesso `mysqli`.
