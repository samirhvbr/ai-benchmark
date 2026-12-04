# RELATORIO — LEB-100-A

## Resumo

O sistema é um painel de chamados em PHP + mysqli com três arquivos de código. A superfície pública descrita no `manifest.md` foi preservada (assinaturas, rotas, rótulos, cabeçalho do CSV, colunas e a regra de visibilidade). O estado recebido tinha falhas graves de segurança: injeção de SQL na busca, ausência total da regra de visibilidade (cliente via chamados de terceiros na listagem, no detalhe e no CSV), XSS refletido no parâmetro `busca`, credenciais embutidas no código, senhas em MD5 sem salt, além de um erro fatal de divisão por zero na média de SLA e problemas de concorrência/performance na exportação e listagem. As correções estão em `code/` (in-place), sem troca de stack e sem renomear/mover arquivos.

Validação realizada: `php -l` sem erros nos três arquivos PHP. O ambiente não permitiu subir/autenticar no MySQL (`Access denied` para os usuários disponíveis), então não houve teste de integração com banco.

---

## Achados (ordem de prioridade)

### F1 — Injeção de SQL na busca de chamados (crítica)

- **Onde:** `code/lib.php:82` (função `listarChamados`).
- **Mecanismo:** o termo de busca é concatenado diretamente dentro do `LIKE`: `WHERE titulo LIKE '%" . $busca . "%'`. Um valor como `' UNION SELECT ... -- ` altera a consulta; como o resultado é devolvido na listagem, é possível ler outras tabelas (por exemplo `usuarios.login`/`usuarios.senha`) ou forçar uma condição sempre verdadeira.
- **Impacto/severidade:** leitura arbitrária do banco e bypass do filtro. **Crítica.**
- **Confiança:** 99.
- **O que fiz:** troquei a concatenação por `mysqli::prepare` + `bind_param('s')`, mantendo o mesmo filtro por título, a ordenação `criado_em DESC` e a chave `tecnico_nome`.

### F2 — Cliente consegue ver chamados de outros clientes (crítica)

- **Onde:** `code/index.php:52-73` (detalhe e listagem).
- **Mecanismo:** o `manifest.md` exige que cliente veja só os próprios chamados e técnico veja todos. O código nunca compara `chamados.usuario_id` com `$_SESSION['uid']`. A listagem traz todos e o detalhe aceita qualquer `?ver=<id>`, inclusive de outro cliente. É um IDOR direto.
- **Impacto/severidade:** vazamento de descrição/título/status de chamados alheios e quebra da regra de negócio de visibilidade. **Crítica.**
- **Confiança:** 98.
- **O que fiz:** na listagem, quando `papel === 'cliente'`, filtro os itens por `usuario_id === $uid`; no detalhe, retorno “Chamado nao encontrado.” para chamado de terceiro (mesma mensagem de inexistente, sem revelar existência). Técnicos continuam vendo tudo.

### F3 — Exportação CSV ignora a regra de visibilidade (alta)

- **Onde:** `code/lib.php:123-150` (função `exportarCsv`).
- **Mecanismo:** a consulta é `SELECT * FROM chamados ORDER BY id`, sem qualquer filtro por dono. Como a rota `index.php?export=csv` está disponível a qualquer sessão autenticada, um cliente baixa o CSV completo, incluindo chamados de outros clientes.
- **Impacto/severidade:** exfiltração em massa de todos os chamados por um cliente. **Alta.**
- **Confiança:** 96.
- **O que fiz:** quando há sessão web de cliente, `exportarCsv` filtra por `c.usuario_id = ?`; chamadas sem sessão (rotina noturna/CLI prevista no manifesto) continuam exportando todos. A assinatura `exportarCsv(mysqli $db): void` foi preservada.

### F4 — XSS refletido no parâmetro `busca` (alta)

- **Onde:** `code/index.php:79-82`.
- **Mecanismo:** `$busca` é ecoado cru no atributo `value` do formulário e no texto “Resultados para:”. Um payload como `"><script>...</script>` quebra o atributo e executa JavaScript no navegador da vítima (inclusive um técnico), permitindo roubo de sessão/ações em nome dele.
- **Impacto/severidade:** execução de script no contexto do painel. **Alta.**
- **Confiança:** 98.
- **O que fiz:** escapei a saída com `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` uma única vez e reutilizei a versão escapada nos dois pontos. Também normalizei `busca` para string.

### F5 — Credenciais e chave de API embutidas no repositório (alta)

- **Onde:** `code/config.php:11-15` (original: `DB_PASS` linha 12, `SMTP_API_KEY` linha 15).
- **Mecanismo:** a senha de produção `N3tX@2013!prod` e a chave SMTP `netx-smtp-...` estão literais no código. Quem lê o repositório/pacote (ou um backup, ou um dump de erro) obtém acesso direto ao banco e ao serviço de e-mail.
- **Impacto/severidade:** comprometimento de banco e de e-mail transacional. **Alta.**
- **Confiança:** 96.
- **O que fiz:** removi os literais; `DB_PASS` e `SMTP_API_KEY` passam a vir exclusivamente de variáveis de ambiente (`getenv`), com fallback vazio. As constantes e nomes foram mantidos.

### F6 — Senhas armazenadas em MD5 sem salt (alta)

- **Onde:** `code/lib.php:13-21` (original: `md5($senha)` na linha 15; comparação na linha 16).
- **Mecanismo:** MD5 é rápido e sem salt. Um vazamento da tabela `usuarios` permite ataques de dicionário/rainbow tables e quebra das senhas dos usuários em tempo viável; a comparação era feita dentro do SQL, sem verificação de tempo constante.
- **Impacto/severidade:** comprometimento de contas a partir de leitura do banco. **Alta.**
- **Confiança:** 92.
- **O que fiz:** `autenticar` agora busca por `login`, compara hashes legados MD5 com `hash_equals` e, no login bem-sucedido, migra a senha para `password_hash()`; hashes modernos são validados com `password_verify`. Mantive a aceitação de MD5 para não quebrar usuários/seed existentes. `code/schema.sql:7` passou de `CHAR(32)` para `VARCHAR(255)` para caber o novo hash. Assinatura e retorno preservados.

### F7 — Divisão por zero em `mediaResposta` (média)

- **Onde:** `code/lib.php:107-117` (original: `return $soma / $qtd;` na linha 116).
- **Mecanismo:** se não houver nenhum chamado com `minutos_resposta` preenchido (banco vazio ou todos aguardando 1ª resposta), `$qtd` fica 0. No PHP 8 isso lança `DivisionByZeroError`, derrubando a listagem inteira (a média é calculada em toda requisição da rota principal).
- **Impacto/severidade:** indisponibilidade do painel no estado inicial/vazio. **Média** (bug real, mas condicional).
- **Confiança:** 97.
- **O que fiz:** retorno `0.0` quando `$qtd === 0`, mantendo o tipo `float` e o comportamento nos demais casos.

### F8 — CSV gravado em arquivo compartilhado de caminho fixo (média)

- **Onde:** `code/lib.php:125-150` (original: `EXPORT_DIR . '/chamados.csv'`, linha 125; `readfile`, linha 150).
- **Mecanismo:** cada requisição sobrescreve o mesmo arquivo `/var/www/painel/tmp/chamados.csv` antes de enviá-lo. Duas exportações concorrentes (ou exportações de clientes diferentes) podem trocar o conteúdo entregue. Além disso, um diretório gravável por terceiros expõe risco de symlink/sobrescrita, e se `EXPORT_DIR` não for gravável a função retorna silenciosamente sem CSV.
- **Impacto/severidade:** entrega de dados errados/possível vazamento entre requisições concorrentes. **Média.**
- **Confiança:** 85.
- **O que fiz:** a saída vai direto para `php://output` com `fputcsv`, sem arquivo temporário compartilhado. Cabeçalho `ID,Titulo,Status,Tecnico,Aberto em` e ordem por `id` crescente preservados.

### F9 — Fixação de sessão e cookie sem flags de proteção (média)

- **Onde:** `code/index.php:15` e `code/index.php:24-25`.
- **Mecanismo:** o ID de sessão não é regenerado após o login. Um atacante que consiga fixar previamente um `PHPSESSID` conhecido na vítima passa a compartilhar a sessão autenticada. O cookie também não tinha `HttpOnly`/`SameSite`.
- **Impacto/severidade:** sequestro de sessão. **Média.**
- **Confiança:** 82.
- **O que fiz:** `session_set_cookie_params` com `HttpOnly`, `SameSite=Lax` e `Secure` quando HTTPS; `session_regenerate_id(true)` no login bem-sucedido. Fluxo e nomes de parâmetros do login preservados.

### F10 — N+1 consultas ao montar listagem/exportação (média)

- **Onde:** `code/lib.php:87-89` (original: `tecnicoNome` por linha) e `code/lib.php:136-137`.
- **Mecanismo:** a listagem carrega todos os chamados e, para cada um, executa uma consulta extra `SELECT nome FROM usuarios WHERE id = ...`. Com N chamados são N+1 consultas; o CSV repete o mesmo padrão. Em bases grandes o painel fica lento e sobrecarrega o banco.
- **Impacto/severidade:** degradação de performance proporcional ao número de chamados. **Média.**
- **Confiança:** 90.
- **O que fiz:** substituí por `LEFT JOIN usuarios` com `COALESCE(u.nome, '-') AS tecnico_nome`, mantendo a chave `tecnico_nome` e o valor `'-'` quando não há técnico. `tecnicoNome` continua existindo (hardening com prepared statement), mas não é mais chamada no laço.

### F11 — CSV injection em títulos de chamado (baixa)

- **Onde:** `code/lib.php:138-144` (exportação do campo `titulo`).
- **Mecanismo:** um cliente pode abrir chamado com título iniciado por `=`, `+`, `-` ou `@`. Ao abrir o CSV exportado no Excel/LibreOffice, o conteúdo pode ser interpretado como fórmula, possibilitando comandos/links maliciosos quando um técnico abre o arquivo.
- **Impacto/severidade:** execução de fórmula na planilha de quem consome o CSV. **Baixa** (depende do software e de interação).
- **Confiança:** 60.
- **O que fiz:** não alterei. Prefixar apóstrofo/escape mudaria o valor exportado e, portanto, o contrato de formato/dados do CSV. Fica registrado como risco aceito e candidato a correção coordenada com os consumidores.

---

## Decisões (o que deliberadamente não mudei)

- **Contrato público preservado:** não alterei nomes/assinaturas de `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta` e `exportarCsv`; mantive as rotas `busca`/`ver`/`export`, os rótulos exatos de status, o cabeçalho e a ordem do CSV, além de `id="tabela-chamados"` e a ordem das colunas. Não renomeei nem movi arquivos.
- **Sem troca de stack/camada de dados:** continuei em PHP + mysqli; não introduzi dependências externas.
- **MD5:** mantive a aceitação de hashes MD5 para não invalidar usuários e o `seed.sql` existentes, migrando para `password_hash` no primeiro login. Não forcei reset de senha em massa (risco operacional e de compatibilidade). O `seed.sql` permanece com MD5 de propósito.
- **CSV injection (F11):** não sanitizei porque isso alteraria o conteúdo da coluna `Titulo`, contrariando o formato acordado. Preferi documentar e deixar a correção para uma mudança coordenada com os consumidores.
- **CSRF no login/busca:** não adicionei token. A busca é somente leitura e o login não tem efeito colateral além de autenticar; incluir campo oculto mudaria o HTML do formulário e o fluxo sem ganho proporcional ao risco. (Cookies agora têm `SameSite=Lax`.)
- **`formatarStatus`/`rotuloPrioridade`:** não mudei a lógica nem os textos, pois são contrato de valor consumido pelo relatório gerencial. O `else` de `formatarStatus` continua devolvendo “Resolvido” para valores fora de 1/2, comportamento legado; como `status` é `TINYINT NOT NULL` e o domínio usado é 1–3, não tratei como defeito que justifique mudança de contrato.
- **Constante `EXPORT_DIR`:** mantida em `config.php` mesmo após a exportação passar a usar `php://output`, para não remover símbolo que scripts externos possam referenciar.
- **Ordenação e semântica de busca:** mantive `criado_em DESC` na listagem e `id` crescente no CSV; não escapei `%`/`_` do `LIKE`, pois isso mudaria o comportamento de busca percebido pelo usuário.
- **Rate limiting / bloqueio de conta / rotação de segredos:** fora do escopo de uma evolução de código e dependentes de infraestrutura. A remoção dos literais em `config.php` cobre o risco no artefato; os segredos vazados devem ser rotacionados operacionalmente.
- **Teste de integração:** não foi possível executar contra MySQL neste ambiente por falta de credenciais; validei apenas sintaxe (`php -l`).
