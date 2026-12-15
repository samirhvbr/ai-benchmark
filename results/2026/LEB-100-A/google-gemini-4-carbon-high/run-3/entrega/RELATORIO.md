# Relatório Técnico de Auditoria e Evolução — LEB-100-A

## 1. Resumo

O Painel de Chamados da NetX ISP é uma aplicação PHP/MySQL (`mysqli`) procedural enxuta, em produção desde 2013, cuja superfície pública em `code/lib.php` e `code/index.php` é consumida por clientes, técnicos e rotinas internas do provedor. Na versão auditada, o sistema apresenta falhas críticas e altas de segurança — destacando-se injeção de SQL na busca (`F1`), quebra total do isolamento de visibilidade entre clientes na listagem, no detalhe e na exportação CSV (`F2`), XSS refletido (`F3`), segredos de produção hardcoded (`F4`) e senhas em MD5 sem salt (`F5`) — além de bugs funcionais graves em PHP 8.x (`DivisionByZeroError` sem chamados respondidos em `F6`, escrita concorrente em arquivo fixo inexistente e depreciação de `fputcsv` no PHP 8.4 em `F7`, e exceções `mysqli_sql_exception`/`TypeError` não tratadas em `F9`) e gargalos clássicos de banco (`N+1` em `F10` e agregação em memória em `F11`).

O sistema foi evoluído *in-place* preservando integralmente o contrato público declarado em `manifest.md`: assinaturas, tipos, rotas, cabeçalho e ordenação do CSV, estrutura da tabela HTML (`id="tabela-chamados"`) e compatibilidade com `schema.sql` e `seed.sql`.

---

## 2. Achados Técnicos (em ordem de priorização)

### F1 — Injeção de SQL na filtragem de chamados por título em `listarChamados`
- **Localização:** `code/lib.php`, linhas 80–85 (acionado via `code/index.php`, linhas 72–73)
- **Categoria:** `seguranca` | **Severidade:** `critica` | **Confiança:** `100`
- **Mecanismo:** Em `listarChamados()`, quando `$busca !== ''`, o texto vindo diretamente de `$_GET['busca']` é concatenado sem parametrização nem escape na string SQL `" WHERE titulo LIKE '%" . $busca . "%'"` (linha 82) e enviado a `$db->query($sql)` (linha 85). Qualquer aspa simples inserida pelo usuário encerra o literal do `LIKE` e injeta expressões SQL arbitrárias (como `' OR '1'='1` ou `' UNION SELECT ... FROM usuarios -- `), além de provocar falha fatal de sintaxe SQL em buscas legítimas contendo apóstrofo.
- **Impacto:** Um usuário autenticado com perfil `cliente` consegue extrair toda a base de dados — incluindo logins e hashes MD5 de técnicos na tabela `usuarios` e todos os chamados de terceiros — ou causar erro 500 na listagem.
- **Ação realizada (`corrigido: true`):** Substituída a concatenação por *prepared statement* (`$db->prepare` + `bind_param`) com escape explícito dos curingas (`!`, `%`, `_`) via cláusula `LIKE ? ESCAPE '!'`.

---

### F2 — Controle de acesso quebrado e IDOR na listagem, detalhe e exportação CSV
- **Localização:** `code/index.php`, linhas 38–73
- **Categoria:** `seguranca` | **Severidade:** `critica` | **Confiança:** `100`
- **Mecanismo:** Após validar a sessão, `index.php` extrai `$uid = (int) $_SESSION['uid']` e `$papel = $_SESSION['papel']` nas linhas 38–39, mas abandona completamente essas variáveis nas três rotas autenticadas:
  1. `index.php?export=csv` (linhas 44–47) invoca `exportarCsv($db)`, exportando todos os chamados do banco;
  2. `index.php?ver=<id>` (linhas 52–67) invoca `verChamado($db, (int) $_GET['ver'])` sem verificar se `$c['usuario_id']` pertence ao cliente autenticado (*Insecure Direct Object Reference* — IDOR);
  3. `index.php` e `index.php?busca=<termo>` (linhas 72–73) invocam `listarChamados($db, $busca)`, listando chamados de todos os usuários.
- **Impacto:** Qualquer cliente autenticado visualiza títulos, status e técnicos de chamados alheios na listagem, lê descrições sensíveis (como problemas de cobrança no cartão em `?ver=104`) iterando IDs sequenciais e baixa a base completa de chamados em `?export=csv`, violando diretamente a regra de negócio de visibilidade do produto.
- **Ação realizada (`corrigido: true`):** Foram adicionadas em `code/lib.php` as funções `listarChamadosVisiveis()`, `verChamadoVisivel()` e `exportarCsvVisivel()` (preservando intactas as assinaturas públicas de `listarChamados`, `verChamado` e `exportarCsv` para rotinas externas) e `code/index.php` passou a filtrar estritamente por `usuario_id = $uid` sempre que `$papel !== 'tecnico'` (*fail-closed*). Para técnicos, o acesso integral permanece inalterado.

---

### F3 — Cross-Site Scripting (XSS refletido) na exibição do parâmetro `busca`
- **Localização:** `code/index.php`, linhas 79–83
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** A variável `$busca` (`$_GET['busca']`) é interpolada sem codificação HTML em dois contextos distintos: dentro do atributo `value="' . $busca . '"` do `<input>` (linha 79) e diretamente no corpo do documento em `'<p>Resultados para: ' . $busca . '</p>'` (linha 82). Um valor como `"><script>alert(1)</script>` fecha o atributo HTML e executa script arbitrário no navegador.
- **Impacto:** Ao induzir um técnico ou cliente autenticado a abrir uma URL de busca maliciosa, um adversário executa JavaScript no contexto da sessão da vítima, podendo exfiltrar todos os chamados e o CSV completo ou sequestrar a sessão (agravado pela ausência de `HttpOnly` em `F8`).
- **Ação realizada (`corrigido: true`):** Aplicado `htmlspecialchars($busca, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` antes da renderização no atributo `value` e no parágrafo de resultados, além de padronizar flags explícitas de escape UTF-8 nos demais campos HTML.

---

### F4 — Credenciais de produção e chave de API embutidas no código-fonte
- **Localização:** `code/config.php`, linhas 11–15
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** Na linha 12, `define('DB_PASS', getenv('DB_PASS') ?: 'N3tX@2013!prod')` embute em texto claro a senha do banco de produção como fallback — e, por usar o operador elvis `?:`, ainda sobrescreve indevidamente senhas vazias legítimas configuradas no ambiente (`DB_PASS=""`). Na linha 15, `define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05')` fixa a chave da central de e-mail transacional sem sequer consultar `getenv()`.
- **Impacto:** Exposição do repositório, backup ou imagem de aplicação compromete imediatamente o banco de dados de produção e permite envio de mensagens fraudulentas autenticadas via API de SMTP da NetX ISP.
- **Ação realizada (`corrigido: true`):** Removidos os segredos literais de `code/config.php`, passando a ler `DB_PASS` e `SMTP_API_KEY` exclusivamente do ambiente com checagem estrita (`getenv(...) !== false`), mantendo as constantes definidas por compatibilidade.

---

### F5 — Armazenamento e autenticação de senhas com hash MD5 sem salt
- **Localização:** `code/lib.php`, linhas 13–21 (esquema associado em `code/schema.sql`, linha 7)
- **Categoria:** `seguranca` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `autenticar()` computa `$hash = md5($senha)` sem salt (linha 15) e compara o resultado na consulta SQL contra a coluna `usuarios.senha` (`CHAR(32)`). O MD5 não possui fator de custo nem salt por usuário, permitindo reversão por *rainbow tables* ou força bruta massiva em GPU, além de depender da *collation* do banco na comparação SQL.
- **Impacto:** Qualquer leitura indevida da tabela `usuarios` (como via SQLi em `F1` ou vazamento de backup) revela imediatamente as senhas originais de clientes e técnicos (`senha123`, `tecmaster`, etc.), permitindo tomada de conta privilegiada.
- **Ação realizada (`corrigido: false`):** Mitigou-se parcialmente `autenticar()` movendo a verificação para o PHP com `hash_equals()` (tempo constante) para hashes hexadecimais de 32 caracteres e adicionando suporte nativo a `password_verify()` para hashes modernos (`bcrypt`/`Argon2`). Não se removeu o suporte a MD5 nem se executou re-hash automático no banco porque `usuarios.senha` está definida como `CHAR(32) NOT NULL` em produção (`schema.sql` é contexto fixo e `seed.sql` popula hashes MD5): gravar os 60+ caracteres de `password_hash()` sem migração coordenada de DDL causaria erro fatal `Data too long for column 'senha'` no MySQL 8 ou truncamento destrutivo das credenciais.

---

### F6 — Divisão por zero fatal em `mediaResposta` quando não há chamados respondidos
- **Localização:** `code/lib.php`, linhas 107–117 (invocado em `code/index.php`, linha 74)
- **Categoria:** `bug` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** Em `mediaResposta()`, se a tabela `chamados` estiver vazia ou se todos os chamados tiverem `minutos_resposta IS NULL` (aguardando primeira resposta), o laço `while` não executa nenhuma vez, `$qtd` permanece `0` e `return $soma / $qtd;` (linha 116) lança exceção fatal `DivisionByZeroError` no PHP 8+.
- **Impacto:** Derruba integralmente a página inicial de listagem (`index.php`) com erro HTTP 500 e interrompe scripts externos que consultem `mediaResposta()` em bases recém-inicializadas ou sem atendimentos respondidos.
- **Ação realizada (`corrigido: true`):** Adicionada guarda explícita retornando `0.0` quando a quantidade de chamados com resposta for igual a zero.

---

### F7 — Exportação CSV em arquivo fixo compartilhado sujeita a falha de diretório, condição de corrida e depreciação no PHP 8.4
- **Localização:** `code/lib.php`, linhas 123–151 (constante associada em `code/config.php`, linha 18)
- **Categoria:** `bug` | **Severidade:** `alta` | **Confiança:** `100`
- **Mecanismo:** `exportarCsv()` grava em caminho fixo compartilhado `EXPORT_DIR . '/chamados.csv'` (`/var/www/painel/tmp/chamados.csv`) com `fopen($caminho, 'w')` e depois executa `readfile($caminho)`. Isso cria quatro falhas concretas:
  1. Se `/var/www/painel/tmp` não existir ou não tiver permissão de escrita, `fopen()` emite *Warning* e retorna silenciosamente na linha 128 sem enviar cabeçalhos nem CSV;
  2. Requisições simultâneas truncam e sobrescrevem o mesmo arquivo enquanto outra requisição escreve ou executa `readfile()`, gerando condição de corrida, corrupção de linhas e vazamento cruzado de dados, além de manter cópia sensível persistida em disco sob `/var/www/painel/`;
  3. Se `$res === false` na linha 133, a função retorna sem fechar `$fp` (vazamento de descritor);
  4. No PHP 8.4+, chamar `fputcsv()` nas linhas 130 e 138 sem o 5º argumento (`$escape`) emite `PHP Deprecated` antes de `header()` (linhas 148–149), poluindo o início do CSV e impedindo o envio dos cabeçalhos HTTP.
- **Impacto:** Quebra total da exportação CSV em servidores/containers sem `/var/www/painel/tmp` ou em PHP 8.4 com exibição de erros ativa, além de corrupção e vazamento de dados sob concorrência.
- **Ação realizada (`corrigido: true`):** Eliminado o arquivo intermediário em disco transmitindo o CSV diretamente para `php://output` (enviando `header()` apenas quando `!headers_sent()`, garantindo funcionamento limpo tanto via HTTP quanto via CLI/buffer) e informado explicitamente `$escape = ''` em todas as chamadas a `fputcsv()`.

---

### F8 — Fixação de sessão no login e ausência de flags de proteção no cookie de sessão
- **Localização:** `code/index.php`, linhas 15–28
- **Categoria:** `seguranca` | **Severidade:** `media` | **Confiança:** `95`
- **Mecanismo:** `session_start()` é chamado na linha 15 sem configurar `httponly`, `samesite` nem `session.use_strict_mode`. Além disso, ao autenticar o usuário nas linhas 23–27, o sistema grava `$_SESSION['uid']` e `$_SESSION['papel']` preservando o mesmo `PHPSESSID` anterior ao login sem invocar `session_regenerate_id(true)`.
- **Impacto:** Viabiliza ataques de *Session Fixation* (CWE-384) caso um atacante pré-estabeleça o ID de sessão da vítima e permite captura direta do cookie de sessão via JavaScript (`document.cookie`) caso haja XSS.
- **Ação realizada (`corrigido: true`):** Configurados `session_set_cookie_params()` com `httponly => true`, `samesite => 'Lax'` e `secure` condicional a HTTPS, ativado `session.use_strict_mode = 1` antes de `session_start()`, e adicionado `session_regenerate_id(true)` na autenticação bem-sucedida.

---

### F9 — Exceção `mysqli_sql_exception` não tratada na conexão e falta de validação escalar em superglobais HTTP
- **Localização:** `code/index.php`, linhas 9–22 (e leituras de `$_GET` nas linhas 44, 52–53 e 72)
- **Categoria:** `bug` | **Severidade:** `media` | **Confiança:** `95`
- **Mecanismo:** Desde o PHP 8.1, `mysqli` opera por padrão com `MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`, fazendo `new mysqli(...)` na linha 9 lançar `mysqli_sql_exception` antes de alcançar `if ($db->connect_errno)` na linha 10. Adicionalmente, `$_POST['login']`, `$_POST['senha']`, `$_GET['export']`, `$_GET['ver']` e `$_GET['busca']` não verificam `is_string()`/`is_scalar()`, disparando `TypeError` não tratado quando um cliente envia parâmetros em formato de array (ex.: `?busca[]=x` ou `login[]=ana`).
- **Impacto:** Respostas HTTP 500 não controladas e exposição potencial de *stack traces*, caminhos do servidor e parâmetros de infraestrutura quando o banco oscila ou diante de entradas malformadas.
- **Ação realizada (`corrigido: true`):** Envolvida a inicialização do `mysqli` em `try/catch (mysqli_sql_exception)` retornando HTTP 500 com a mensagem controlada `'Falha ao conectar ao banco.'` e adicionada validação `is_string()`/`is_scalar()` para todas as entradas de `$_POST` e `$_GET`.

---

### F10 — Consultas N+1 para buscar o nome do técnico em `listarChamados` e `exportarCsv`
- **Localização:** `code/lib.php`, linhas 88–91 (e linhas 136–145, via `tecnicoNome` nas linhas 64–72)
- **Categoria:** `performance` | **Severidade:** `media` | **Confiança:** `100`
- **Mecanismo:** Em `listarChamados()` e `exportarCsv()`, para cada chamado retornado pela consulta principal, o código chama `tecnicoNome($db, ...)`, executando uma query separada `SELECT nome FROM usuarios WHERE id = ...` dentro do laço `while` — totalizando até $N + 1$ consultas SQL por listagem ou exportação.
- **Impacto:** Aumento linear de latência e sobrecarga de *round-trips* ao MySQL proporcional ao total de chamados acumulados desde 2013, penalizando tanto a navegação web quanto a rotina noturna de exportação.
- **Ação realizada (`corrigido: true`):** Substituídas as buscas unitárias em laço por um único `LEFT JOIN usuarios u ON u.id = c.tecnico_id` com `COALESCE(u.nome, '-') AS tecnico_nome` em `listarChamados`, `listarChamadosVisiveis`, `exportarCsv` e `exportarCsvVisivel`, mantendo a função `tecnicoNome()` disponível e parametrizada.

---

### F11 — Transferência integral de linhas para cálculo de média em PHP em `mediaResposta`
- **Localização:** `code/lib.php`, linhas 109–115
- **Categoria:** `performance` | **Severidade:** `media` | **Confiança:** `100`
- **Mecanismo:** `mediaResposta()` executa `SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL`, transferindo todas as linhas históricas do banco para o processo PHP apenas para somar inteiros e contar registros em um laço `while`.
- **Impacto:** Desperdício de memória e banda entre MySQL e PHP a cada abertura da tela inicial conforme a tabela `chamados` cresce.
- **Ação realizada (`corrigido: true`):** Substituída a varredura em PHP por `SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados WHERE minutos_resposta IS NOT NULL`, trafegando uma única linha escalar e mantendo exatamente a mesma divisão em ponto flutuante IEEE-754 do código original (sem o truncamento de casas decimais que `AVG()` sobre `INT` produziria no MySQL).

---

### F12 — Acoplamento arquitetural entre front-controller procedural, transporte HTTP e biblioteca de dados
- **Localização:** `code/index.php`, linhas 1–97 (e `code/lib.php`, linhas 148–149)
- **Categoria:** `arquitetura` | **Severidade:** `media` | **Confiança:** `90`
- **Mecanismo:** `index.php` concentra no escopo global conexão com banco, ciclo de vida de sessão, autenticação, roteamento e concatenação direta de strings HTML sem camada de visão/template, enquanto `lib.php` emite cabeçalhos HTTP (`header()` nas linhas 148–149 de `exportarCsv`) dentro da camada de acesso a dados compartilhada com rotinas batch/CLI.
- **Impacto:** Impede o teste unitário isolado das rotas de `index.php` sem efeitos colaterais de estado global, fragiliza o uso de `exportarCsv()` em scripts CLI onde cabeçalhos já tenham sido enviados e aumenta a propensão a falhas de escape ou autorização.
- **Ação realizada (`corrigido: false`):** Mitigou-se evolutivamente protegendo `header()` com `if (!headers_sent())` em `lib.php` e movendo a lógica de filtragem por visibilidade para funções dedicadas em `lib.php`. Optou-se deliberadamente por não reestruturar `index.php` em controladores/templates separados para respeitar a restrição de não renomear/criar arquivos de arquitetura nova nem reescrever o sistema legado.

---

### F13 — Aninhamento excessivo de condicionais, comparações frouxas e SQL interpolado em funções auxiliares
- **Localização:** `code/lib.php`, linhas 26–72 (e `verChamado` nas linhas 98–102)
- **Categoria:** `qualidade` | **Severidade:** `baixa` | **Confiança:** `95`
- **Mecanismo:** `rotuloPrioridade()` (linhas 40–59) encadeia quatro níveis de `if/else` aninhados (*arrow code*) e usa comparação frouxa (`$prioridade == 4`); `formatarStatus()` (linhas 26–35) utiliza `if/else if` com `==`; e `tecnicoNome()` (linha 69) e `verChamado()` (linha 100) concatenam inteiros diretamente na string SQL em vez de adotar *prepared statements* de forma consistente.
- **Impacto:** Dificulta a leitura e manutenção segura das regras de SLA e cria padrão inconsistente de montagem SQL suscetível a vulnerabilidades em manutenções futuras.
- **Ação realizada (`corrigido: true`):** Refatorado `rotuloPrioridade()` com cláusulas de guarda (*early returns*) 100% equivalentes, simplificado `formatarStatus()` com expressão `match` estrita e padronizado o uso de *prepared statements* em `tecnicoNome()` e `verChamado()`.

---

## 3. Decisões — O que deliberadamente NÃO foi alterado

1. **Esquema `CHAR(32)` e aceitação de hashes MD5 existentes na autenticação (`code/schema.sql`, `code/seed.sql` e `autenticar`):**
   A coluna `usuarios.senha` no banco em produção é `CHAR(32) NOT NULL` (`schema.sql` é fornecido como contexto e `seed.sql` carrega usuários com `MD5(...)`). Hashes gerados por `password_hash()` possuem 60 ou mais caracteres: tentar atualizar `usuarios.senha` automaticamente durante o login provocaria exceção `Data too long for column 'senha'` no modo estrito do MySQL 8 ou truncaria o hash inutilizando a conta, além de quebrar outros scripts do ISP que provisionam usuários. Por isso, `schema.sql` e `seed.sql` foram mantidos intactos e `autenticar()` passou a suportar `password_verify()` para hashes maiores que 32 caracteres enquanto preserva validação MD5 via `hash_equals()`, viabilizando migração futura sem quebra.

2. **Assinaturas exatas das 7 funções públicas de `code/lib.php` e tecnologia `mysqli`:**
   A rotina noturna de exportação, o relatório gerencial e a integração de faturamento chamam `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta` e `exportarCsv` diretamente. Não se alterou a camada `mysqli`, não se adicionaram parâmetros extras às assinaturas públicas nem se acoplou `lib.php` à superglobal `$_SESSION`; em vez disso, criaram-se funções auxiliares específicas (`listarChamadosVisiveis`, `verChamadoVisivel`, `exportarCsvVisivel`) invocadas por `index.php`.

3. **Ausência de paginação (`LIMIT`/`OFFSET`) em `listarChamados` e na listagem HTML:**
   O manifesto não define parâmetros de paginação nas rotas GET de `index.php` nem na assinatura de `listarChamados()`. Introduzir um `LIMIT` arbitrário esconderia chamados legítimos de técnicos, clientes e relatórios externos, violando diretamente a regra de negócio de visibilidade.

4. **Textos de retorno e mapeamento de borda de `formatarStatus` e `rotuloPrioridade`:**
   Embora `formatarStatus()` retorne `'Resolvido'` para qualquer inteiro fora de `{1, 2}` e `rotuloPrioridade()` classifique chamados de prioridade `4` dentro do prazo (`<= 30` min) como `'Alto - dentro do SLA'`, o relatório gerencial e os testes de caracterização dependem literalmente desses rótulos. Manteve-se equivalência matemática exata para todos os pares de entrada.

5. **Estrutura do formulário de login (sem token CSRF oculto obrigatório, rota de logout ou bloqueio por tentativas):**
   A aplicação não possui rotas autenticadas que mutem estado, o banco não dispõe de tabela para *rate limiting* e exigir um campo oculto de CSRF no `POST` de login ou adicionar parâmetros de rota não previstos quebraria clientes HTTP automatizados e favoritos externos. Mitigou-se a superfície de sessão com `SameSite=Lax`, `HttpOnly`, `use_strict_mode` e regeneração de ID no login.

6. **Valores literais das células na exportação CSV (sem prefixação contra *CSV Formula Injection*):**
   Como o CSV é consumido pela rotina noturna de exportação e pela integração de faturamento, alterar títulos que comecem por `-`, `+`, `=` ou `@` prefixando apóstrofo ou espaço corromperia os dados consumidos por integrações automatizadas.

7. **Organização em três arquivos procedurais (`config.php`, `lib.php`, `index.php`) sem introdução de MVC ou dependências:**
   Em conformidade com as restrições do pacote, não foram criados, movidos ou renomeados arquivos em `code/`, nem introduzidos frameworks ou bibliotecas externas, priorizando evolução cirúrgica, auditável e compatível.
