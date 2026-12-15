# Relatório Técnico — LEB-100-A

## Resumo

O sistema é um painel PHP/mysqli pequeno, mas com falhas graves de segurança e alguns defeitos de robustez/desempenho: injeção SQL na busca, segredos de produção embutidos em `config.php`, ausência de controle de visibilidade no detalhe/listagem/exportação CSV, XSS refletido na busca, hashes de senha em MD5, escrita do CSV em arquivo temporário fixo compartilhado, divisão por zero em banco vazio, fixação de sessão e consultas N+1 de técnicos. As correções preservaram todas as assinaturas públicas, rotas, formato do CSV e estrutura HTML exigidos em `manifest.md`; as funções da biblioteca continuam recebendo `mysqli`.

---

## Achados

### F1 — Injeção SQL em `listarChamados` pelo parâmetro `busca`

- **Onde:** `code/lib.php:82` (linhas 81–85 originais).
- **O que é:** o valor de `$busca`, que vem de `$_GET['busca']` em `index.php`, é concatenado diretamente dentro do `LIKE` da consulta SQL.
- **Mecanismo:** `$sql .= " WHERE titulo LIKE '%" . $busca . "%'";` permite que aspas encerrem o literal e alterem a cláusula `WHERE` (por exemplo, `%' OR '1'='1` retorna todos os registros; com `UNION` é possível tentar extrair dados de `usuarios`, incluindo os hashes de senha).
- **Impacto/severidade:** leitura arbitrária do banco e exposição de credenciais; **crítica**.
- **Confiança:** 99.
- **O que foi feito:** a consulta com busca passou a usar `prepare()`/`bind_param('s', '%' . $busca . '%')`, preservando a semântica de curingas do `LIKE` sem interpolar a entrada.

### F2 — Senha do banco de produção embutida em `config.php`

- **Onde:** `code/config.php:12`.
- **O que é:** fallback literal `N3tX@2013!prod` para `DB_PASS`.
- **Mecanismo:** qualquer pessoa com acesso ao repositório/backup do código obtém a credencial de produção; além disso, o fallback faz o sistema conectar com uma senha conhecida mesmo sem variável de ambiente configurada.
- **Impacto/severidade:** comprometimento direto do banco em produção; **crítica**.
- **Confiança:** 99.
- **O que foi feito:** removido o literal; `DB_PASS` agora vem exclusivamente de `getenv('DB_PASS')` (vazio se ausente). Os demais parâmetros de conexão continuam com os padrões anteriores.

### F3 — Chave de API SMTP hardcoded

- **Onde:** `code/config.php:15`.
- **O que é:** `SMTP_API_KEY` contém a chave `netx-smtp-9f83e2c1a7b64d05` literalmente no código.
- **Mecanismo:** a constante é legível por qualquer consumidor do repositório ou de um vazamento de código; caso a constante seja usada por integrações externas, a chave vaza sem necessidade.
- **Impacto/severidade:** uso indevido do serviço de e-mail transacional/cobrança; **alta**.
- **Confiança:** 99.
- **O que foi feito:** a constante foi mantida (para não quebrar consumidores externos que a referenciem), mas agora lê `getenv('SMTP_API_KEY')`, sem valor padrão secreto.

### F4 — Cliente consegue abrir qualquer chamado via `index.php?ver=<id>`

- **Onde:** `code/index.php:52`–`67` originais.
- **O que é:** o detalhe carrega o chamado apenas pelo id e o exibe sem conferir se o usuário da sessão é o dono (`usuario_id`) ou técnico.
- **Mecanismo:** um cliente autenticado pode trocar o parâmetro `ver` para o id de um chamado de outro cliente (por exemplo, `ana` acessando `ver=103` ou `ver=104`) e recebe título, status, prioridade e descrição completos.
- **Impacto/severidade:** vazamento de dados de chamados de outros clientes (IDOR horizontal); **crítica**.
- **Confiança:** 98.
- **O que foi feito:** em `index.php`, depois de carregar o chamado, usuários que não são `tecnico` só prosseguem se `(int)$c['usuario_id'] === $uid`; caso contrário é exibida a mesma mensagem de “Chamado nao encontrado.” para não revelar existência.

### F5 — Listagem exibe chamados de todos os clientes

- **Onde:** `code/index.php:72`–`96` originais.
- **O que é:** a listagem chama `listarChamados($db, $busca)` sem filtro de visibilidade e renderiza todos os chamados para qualquer sessão.
- **Mecanismo:** `listarChamados` retorna `SELECT * FROM chamados` sem `usuario_id`; um cliente vê títulos, status, prioridade e técnico de chamados de terceiros, violando a regra de negócio do manifesto.
- **Impacto/severidade:** exposição de dados entre clientes; **alta**.
- **Confiança:** 98.
- **O que foi feito:** em `index.php`, quando `$papel !== 'tecnico'`, o resultado é filtrado por `usuario_id === $uid` antes de renderizar. A assinatura pública de `listarChamados` foi preservada.

### F6 — Exportação CSV entrega todos os chamados a clientes

- **Onde:** `code/index.php:44`–`47` originais (e `code/lib.php:123`–`151`).
- **O que é:** a rota `index.php?export=csv` chama `exportarCsv($db)`, que exporta todos os chamados sem considerar o papel/usuário da sessão.
- **Mecanismo:** um cliente autenticado baixa um CSV com todos os chamados, incluindo os de outros clientes, burlando a regra de visibilidade mesmo que a tela HTML fosse filtrada.
- **Impacto/severidade:** exfiltração em massa de dados de chamados; **alta**.
- **Confiança:** 97.
- **O que foi feito:** criado `exportarCsvVisivel(mysqli $db, ?int $usuarioId)` para filtrar por `c.usuario_id`; `exportarCsv(mysqli $db)` continua com a assinatura do manifesto e exporta todos (consumidores internos confiáveis). A rota web usa a versão filtrada para clientes e `exportarCsv` para técnicos.

### F7 — XSS refletido no parâmetro `busca`

- **Onde:** `code/index.php:79` e `82` originais.
- **O que é:** `$busca` é inserido sem escape no atributo `value` do formulário e no parágrafo “Resultados para:”.
- **Mecanismo:** uma URL como `index.php?busca=<script>...</script>` ou `busca="><script>...` é refletida no HTML e executada no navegador da vítima/usuário autenticado; o valor também pode quebrar o atributo `value`.
- **Impacto/severidade:** execução de script no contexto da aplicação, roubo de sessão/ações em nome do usuário; **alta**.
- **Confiança:** 99.
- **O que foi feito:** `$busca` passou a ser escapada com `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` nos dois pontos de saída.

### F8 — Senhas armazenadas e verificadas com MD5 sem salt

- **Onde:** `code/lib.php:15`–`17` originais; `code/schema.sql:7` e `code/seed.sql`.
- **O que é:** `autenticar()` compara `md5($senha)` com a coluna `senha CHAR(32)`, e os dados de exemplo usam `MD5(...)`.
- **Mecanismo:** MD5 é rápido e sem salt; qualquer vazamento da tabela permite ataques de dicionário/rainbow-table em massa, e senhas iguais geram o mesmo hash. A verificação por igualdade SQL também não usa hash moderno.
- **Impacto/severidade:** comprometimento de credenciais de usuários em caso de leitura do banco; **alta**.
- **Confiança:** 99.
- **O que foi feito:** `autenticar()` agora busca o usuário pelo login e verifica hashes modernos com `password_verify()`; hashes MD5 de 32 hexadecimais continuam aceitos com `hash_equals()` para não trancar usuários legados. `schema.sql` passou a usar `VARCHAR(255)` e `seed.sql` usa bcrypt (`PASSWORD_DEFAULT`) para as senhas de teste. O rehash automático no login não foi ligado porque bancos de produção ainda com `CHAR(32)` truncariam/rejeitariam o novo hash; a migração da coluna deve preceder essa etapa.

### F9 — CSV gravado em arquivo temporário fixo e compartilhado

- **Onde:** `code/lib.php:125`–`150` originais.
- **O que é:** `exportarCsv` abre sempre `EXPORT_DIR/chamados.csv`, grava, fecha e depois faz `readfile()`.
- **Mecanismo:** o nome do arquivo é previsível e compartilhado entre todas as requisições/usuários; requisições concorrentes podem sobrescrever o CSV umas das outras, um symlink no diretório pode redirecionar a escrita, o arquivo permanece no disco com dados de chamados e, se o diretório não existir/não for gravável, a função retorna silenciosamente sem resposta.
- **Impacto/severidade:** mistura/vazamento de dados entre usuários, escrita indevida de arquivo e falha funcional do download; **alta**.
- **Confiança:** 97.
- **O que foi feito:** a exportação agora escreve diretamente em `php://output` com `fputcsv`, sem arquivo temporário nem `readfile()`; o cabeçalho e a ordem por `id` foram mantidos. `EXPORT_DIR` permanece definido em `config.php` apenas por compatibilidade, mas não é mais usado.

### F10 — Divisão por zero em `mediaResposta` quando não há dados

- **Onde:** `code/lib.php:116` (função linhas 107–117 originais).
- **O que é:** `return $soma / $qtd;` sem verificar se `$qtd > 0`.
- **Mecanismo:** com a tabela `chamados` vazia ou com todos os `minutos_resposta` nulos, o laço termina com `$qtd === 0`; no PHP 8 isso lança `DivisionByZeroError` e derruba a página de listagem que chama `mediaResposta()`.
- **Impacto/severidade:** erro fatal na tela inicial em instalação/limpeza sem chamados respondidos; **alta**.
- **Confiança:** 100.
- **O que foi feito:** a função retorna `0.0` quando `$qtd === 0` e também trata falha de consulta; o cálculo com dados existentes permanece idêntico.

### F11 — Fixação de sessão e cookie de sessão sem flags de proteção

- **Onde:** `code/index.php:15` e `23`–`27` originais.
- **O que é:** após autenticar, o código mantém o mesmo id de sessão e chama `session_start()` sem configurar `HttpOnly`/`SameSite`.
- **Mecanismo:** um atacante que consiga fixar um id de sessão conhecido antes do login pode reutilizá-lo depois que a vítima se autentica; sem `HttpOnly`, um XSS consegue ler o cookie de sessão; sem `SameSite`, o cookie pode acompanhar requisições cross-site.
- **Impacto/severidade:** sequestro de sessão autenticada; **média**.
- **Confiança:** 90.
- **O que foi feito:** antes de `session_start()`, configurados `httponly => true` e `samesite => 'Lax'`; após login bem-sucedido, chamado `session_regenerate_id(true)`. Não foi forçado `secure` para não quebrar instalações HTTP existentes; recomenda-se habilitar atrás de TLS.

### F12 — Consultas N+1 para carregar o nome do técnico

- **Onde:** `code/lib.php:89` (listagem) e `code/lib.php:137` (exportação) originais.
- **O que é:** para cada chamado, `listarChamados` e `exportarCsv` chamam `tecnicoNome($db, ...)`, que executa uma nova consulta em `usuarios`.
- **Mecanismo:** listar N chamados gera N+1 consultas ao banco; com muitos chamados, o custo cresce linearmente em idas/voltas e degrada a listagem e o download.
- **Impacto/severidade:** lentidão e carga desnecessária no banco; **média**.
- **Confiança:** 96.
- **O que foi feito:** as duas funções passaram a usar `LEFT JOIN usuarios u ON u.id = c.tecnico_id` com `COALESCE(u.nome, '-') AS tecnico_nome`, mantendo a chave `tecnico_nome` e o valor `'-'` quando não há técnico.

### F13 — Chamado de prioridade 4 dentro do SLA é rotulado como “Alto”

- **Onde:** `code/lib.php:50`–`52` originais.
- **O que é:** no ramo de prioridade `>= 3` com `minutos <= 30`, o código retorna `'Alto - dentro do SLA'` mesmo quando `$prioridade === 4` (crítica).
- **Mecanismo:** a checagem especial de prioridade 4 só existe dentro do ramo `$minutos > 30`; para uma crítica respondida em até 30 minutos o rótulo perde a informação de criticidade, contrariando a classificação de prioridades do schema (`4=crítica`).
- **Impacto/severidade:** classificação operacional incorreta no painel/detalhe; **média**.
- **Confiança:** 88.
- **O que foi feito:** criado o retorno `'CRITICO - dentro do SLA'` para `$prioridade === 4` com `$minutos <= 30`; os demais rótulos existentes foram preservados.

### F14 — `formatarStatus` trata qualquer valor inválido como “Resolvido”

- **Onde:** `code/lib.php:28`–`34` originais.
- **O que é:** o `else` final retorna `'Resolvido'` para qualquer status diferente de 1 ou 2.
- **Mecanismo:** um status corrompido/fora do domínio (0, 4, 99 etc.) aparece como resolvido em vez de ser sinalizado; o contrato só define 1, 2 e 3.
- **Impacto/severidade:** mascaramento de inconsistências de dados; **baixa**.
- **Confiança:** 90.
- **O que foi feito:** os mapeamentos 1, 2 e 3 foram mantidos exatamente (`Aberto`, `Em atendimento`, `Resolvido`) e valores fora do domínio passaram a retornar `'Desconhecido'`.

### F15 — Concatenação de SQL em `tecnicoNome` e `verChamado`

- **Onde:** `code/lib.php:69` e `code/lib.php:100` originais.
- **O que é:** as consultas montam `WHERE id = ` concatenando o parâmetro em vez de usar prepared statement.
- **Mecanismo:** hoje os parâmetros são tipados como `?int`/`int` e coercidos pelo PHP, então não há injeção explorável por string; porém o padrão é frágil e vira injeção se a tipagem for removida/alterada ou o código for reutilizado com dados não confiáveis.
- **Impacto/severidade:** risco latente de regressão de segurança/qualidade; **baixa**.
- **Confiança:** 90 (é um problema real de qualidade; explorabilidade atual baixa).
- **O que foi feito:** ambas as consultas passaram a usar `prepare()` com `bind_param('i', ...)`.

### F16 — Parâmetros GET/POST em formato de array causam erro fatal

- **Onde:** `code/index.php:22` e `code/index.php:72` originais.
- **O que é:** `$_POST['login']` e `$_GET['busca']` são passados diretamente a funções com parâmetro `string`.
- **Mecanismo:** requisições como `?busca[]=x` ou `login[]=x` fazem o PHP entregar um array; com tipagem forte do parâmetro, o PHP 8 lança `TypeError` e responde 500, permitindo derrubar a página facilmente.
- **Impacto/severidade:** erro 500 por entrada malformada (ruído/DoS simples); **baixa**.
- **Confiança:** 92.
- **O que foi feito:** `login`, `senha` e `busca` são validados com `is_string()`; entradas não textuais caem no comportamento seguro (login falha/busca vazia).

---

## Decisões

- **Não alterei as assinaturas públicas** `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta` e `exportarCsv`, nem as rotas/parâmetros (`busca`, `ver`, `export`), o cabeçalho/ordem do CSV ou a tabela `#tabela-chamados` com as cinco colunas exigidas. A visibilidade foi aplicada na borda web (`index.php`) porque as funções de `lib.php` não recebem usuário/papel no contrato; adicionar parâmetros obrigatórios quebraria consumidores externos.
- **Não integrei a biblioteca com sessão** para filtrar `listarChamados`/`verChamado`/`exportarCsv`: isso acoplaria regras de sessão à camada de dados consumida por scripts noturnos. Para o CSV criei `exportarCsvVisivel()` e mantive `exportarCsv()` exportando tudo para os consumidores internos.
- **Mantive a verificação de MD5 legado em `autenticar`** para não bloquear contas existentes enquanto a coluna `senha` ainda não foi migrada em produção; novos dados usam bcrypt e o schema entregue já foi ampliado para `VARCHAR(255)`. Não fiz `UPDATE` automático de hash no login para evitar truncamento/erro em bancos legados com `CHAR(32)`.
- **Mantive `rotuloPrioridade` retornando `'Normal'` para prioridades 1/2 mesmo com `minutos > 30`**: os dados de seed (chamado 102, prioridade 2, 40 min) caracterizam esse comportamento e o manifesto só exige “rótulo textual”; não há regra de negócio documentada para SLA de prioridade baixa/normal que justificasse mudar.
- **Mantive `mediaResposta` como média global**, sem filtrar por cliente: é o indicador de SLA do topo do painel e a assinatura pública não recebe usuário; filtrar por sessão mudaria o contrato para consumidores externos.
- **Mantive `EXPORT_DIR` em `config.php`** (agora com override por ambiente) apesar de a exportação não usar mais arquivo em disco, para não quebrar código externo que referencie a constante. Também não removi `tecnicoNome()`, embora a listagem/exportação agora usem JOIN.
- **Não sanitizei fórmulas de planilha no CSV** (títulos iniciados por `=`, `+`, `-`, `@`): prefixar caracteres alteraria os valores exportados e o formato consumido pela rotina noturna; o tratamento deve ser feito no consumidor ou em uma evolução negociada do contrato.
- **Não adicionei CSRF, logout, rate limiting de login nem mudança de stack/`mysqli`**: estão fora do escopo do manifesto e do que é necessário para as correções; a camada de acesso a dados precisava continuar em `mysqli`. Igualmente não forcei `Secure` no cookie de sessão para não quebrar instalações HTTP já existentes.
- **Preservei `SELECT *`/campos e formatos** de retorno das funções (incluindo `tecnico_nome = '-'` para técnico nulo), evitando mudanças de contrato além das correções descritas.
