# RELATORIO.md — LEB-100-A · Painel de Chamados (NetX ISP)

## Resumo

Sistema legado (PHP + mysqli, MySQL/MariaDB) com contrato público bem definido no
`manifest.md`. A superfície pública estava funcional, mas havia falhas sérias de
segurança: uma injeção SQL alcançável por qualquer usuário autenticado, três pontos em
que a regra de negócio de visibilidade ("cliente só vê os chamados que abriu") era
ignorada (listagem, detalhe e exportação CSV), XSS refletido, senhas em MD5, segredos
hardcoded e uma série de defeitos menores (divisão por zero, export gravado em diretório
inexistente com falha silenciosa, N+1, injeção de fórmula em CSV).

Corrigi 13 achados preservando integralmente o contrato: nenhuma assinatura, rota,
parâmetro, rótulo, cabeçalho de CSV ou estrutura HTML foi alterada. As correções são
evoluções pontuais (prepared statements, checagem de papel/dono na camada HTTP,
`htmlspecialchars`, `password_hash` com migração transparente de hashes antigos,
streaming do CSV para a saída). Nada foi reescrito.

**Validação:** subi o schema/seed em um MariaDB local e exercitei o sistema via servidor
PHP embutido (login dos 4 usuários, listagem, detalhe, export, busca, payloads de
ataque). Todos os testes de contrato e de segurança passaram (detalhes na seção
Verificação).

---

## Achados

### F1 — Injeção SQL no filtro de busca (`code/lib.php:82`, alcançável por `code/index.php:72`)

- **O que é:** `listarChamados()` monta a cláusula `WHERE titulo LIKE '%" . $busca . "%'`
  concatenando o valor cru de `$_GET['busca']` no SQL.
- **Mecanismo:** o parâmetro `busca` da rota `index.php?busca=<termo>` chega sem nenhuma
  sanitização a uma interpolação de string dentro da query. Qualquer usuário autenticado
  (inclusive cliente) consegue fechar a string do LIKE com `'` e anexar um `UNION SELECT`
  completo — a query `SELECT * FROM chamados` tem colunas previsíveis, então é trivial
  exfiltrar a tabela `usuarios` (login e hashes de senha) linha por linha via
  `UNION SELECT 1,2,...,login,senha FROM usuarios`.
- **Impacto:** leitura arbitrária de todo o banco por um cliente comum; base para
  quebra de senha e pivô para o restante da infraestrutura.
- **Severidade:** crítica. **Confiança:** 100.
- **Correção:** `listarChamados()` agora usa prepared statement com `?` e o curinga
  `LIKE` escapado (`\`, `%`, `_`). Testado com payload `%' UNION SELECT ...` — retorna a
  busca literal, sem vazamento.

### F2 — IDOR no detalhe do chamado (`code/index.php:52-58`)

- **O que é:** a rota `index.php?ver=<id>` carrega `verChamado($db, (int)$_GET['ver'])` e
  exibe o chamado sem verificar se ele pertence ao usuário logado.
- **Mecanismo:** não há nenhuma comparação entre `usuario_id` do chamado e `$_SESSION['uid']`
  (nem qualquer tratamento por `papel`). O id é inteiro e sequencial, então basta iterar
  `ver=1..N` para ler título, descrição e dados de todos os chamados da empresa.
- **Impacto:** um cliente enumera e lê todos os chamados (dados de clientes, endereços e
  infraestrutura citados nas descrições), violando a regra de negócio do manifesto.
- **Severidade:** crítica. **Confiança:** 100.
- **Correção:** se `papel !== 'tecnico'` e `usuario_id !== uid`, a resposta passa a ser
  a mesma de um chamado inexistente ("Chamado nao encontrado."), sem enumerar ids válidos.

### F3 — Listagem ignora a regra de visibilidade (`code/index.php:72-73`)

- **O que é:** a listagem chama `listarChamados($db, $busca)` e imprime a tabela inteira
  para qualquer usuário logado.
- **Mecanismo:** `listarChamados()` não recebe (e não pode receber, pela assinatura
  pública) o usuário corrente; o `index.php` também não filtra. Qualquer cliente vê os
  chamados de todos.
- **Impacto:** quebra da regra de negócio "um cliente só pode ver os chamados que ele
  mesmo abriu" na tela principal.
- **Severidade:** crítica. **Confiança:** 100.
- **Correção:** filtro aplicado na camada HTTP (não dentro de `listarChamados`, para não
  mudar o comportamento dos consumidores internos): clientes veem apenas
  `usuario_id === uid`. Técnicos continuam vendo tudo.

### F4 — Exportação CSV acessível a clientes com todos os chamados (`code/index.php:44-46`)

- **O que é:** a rota `index.php?export=csv` chama `exportarCsv($db)` — que despeja todos
  os chamados — sem qualquer checagem de papel.
- **Mecanismo:** o export não passa por nenhum filtro de visibilidade; um cliente baixa
  o CSV completo da operadora, equivalente a burlar a regra de negócio.
- **Impacto:** vazamento estruturado e baixável de todos os chamados.
- **Severidade:** crítica. **Confiança:** 100.
- **Correção:** no `index.php`, clientes recebem `gerarCsvChamados($db, $uid)` (mesma
  estrutura de CSV, filtrado pelo dono); técnicos e a rotina noturna continuam usando
  `exportarCsv($db)` sem filtro — a assinatura pública ficou intacta.

### F5 — Senhas armazenadas em MD5 (`code/lib.php:15`, `code/schema.sql:7`)

- **O que é:** autenticação compara `md5($senha)` com um hash MD5 salvo na coluna
  `senha CHAR(32)`.
- **Mecanismo:** MD5 é uma função de digest rápido, sem salt e com colisões conhecidas;
  um vazamento da tabela `usuarios` (trivial com o achado F1) permite ataque de
  dicionário/rainbow table em massa contra senhas fracas como `senha123`.
- **Impacto:** comprometimento de contas em cascata após qualquer vazamento de banco.
- **Severidade:** alta. **Confiança:** 95.
- **Correção:** `autenticar()` passa a verificar hashes `password_hash()` (bcrypt) e
  migra hashes MD5 legados para bcrypt **no primeiro login válido**, comparando com
  `hash_equals()` (tempo constante) e usando `password_needs_rehash()` para acompanhar
  mudanças de custo/algoritmo do PHP. `schema.sql`/`seed.sql` passam a usar
  `VARCHAR(255)` com bcrypt. A aceitação do formato legado **permanece** (ver Decisões),
  porque a base de produção contém milhões de hashes MD5 e removê-los sem migração
  destrancaria todos os usuários.

### F6 — XSS refletido no parâmetro `busca` (`code/index.php:79` e `:82`)

- **O que é:** o valor de `$_GET['busca']` é ecoado sem escape em dois pontos: no
  atributo `value` do campo de busca e em "Resultados para: ...".
- **Mecanismo:** `value="<?php echo $busca ?>"` permite injetar `" autofocus onfocus=...`
  e quebrar o atributo; o segundo ponto injeta HTML puro. Qualquer link/redirecionamento
  com `busca=<payload>` rouba a sessão (cookies) de quem clicar.
- **Impacto:** sequestro de sessão e execução de script no contexto do painel.
- **Severidade:** alta. **Confiança:** 95.
- **Correção:** ambos os pontos agora usam `htmlspecialchars($busca, ENT_QUOTES)`.
  Testado com quebra de atributo (`" autofocus onfocus=alert(1)`) — o payload permanece
  contido no `value`, inerte.

### F7 — Segredos hardcoded em `code/config.php` (`:12` e `:15`)

- **O que é:** a senha de produção do banco (`N3tX@2013!prod`) como fallback embutido e
  uma chave de API SMTP (`netx-smtp-9f83e2c1a7b64d05`) em texto plano no código.
- **Mecanismo:** o arquivo é versionado/distribuído com o segredo dentro; qualquer
  leitura do repositório (backup, staging, terceirizado) entrega as credenciais de
  produção do banco e da central de e-mail.
- **Impacto:** acesso direto ao banco de produção e uso da chave SMTP para envio de
  e-mail em nome do ISP.
- **Severidade:** alta. **Confiança:** 100.
- **Correção:** removidos os valores; `DB_PASS` e `SMTP_API_KEY` agora vêm
  exclusivamente de variáveis de ambiente (nomes preservados para consumidores que
  referenciem as constantes).

### F8 — Divisão por zero em `mediaResposta()` (`code/lib.php:116`)

- **O que é:** `return $soma / $qtd;` sem guarda para `$qtd === 0`.
- **Mecanismo:** se nenhum chamado tiver `minutos_resposta` preenchido (estado possível
  e até comum no início da operação, ou após retrabalho de dados), a divisão por zero
  lança `DivisionByZeroError` no PHP 8 e derruba a página inteira da listagem (que chama
  `mediaResposta()` em todo request).
- **Impacto:** queda da rota principal para todos os usuários.
- **Severidade:** média. **Confiança:** 95.
- **Correção:** `$qtd === 0` retorna `0.0` (float, como pede o contrato). Testado com a
  tabela sem nenhum `minutos_resposta`.

### F9 — Export CSV gravado em diretório fixo inexistente, com falha silenciosa e corrida (`code/lib.php:125-126`)

- **O que é:** `exportarCsv()` abria `/var/www/painel/tmp/chamados.csv` com `fopen('w')`
  e, se falhasse, **retornava sem emitir nada** — o usuário baixava um arquivo vazio.
- **Mecanismo:** o diretório/escrita dependem de permissões do usuário web e da
  existência do path (nesta instância, `/var/www/painel` nem existe). Além disso, dois
  pedidos simultâneos escrevem no mesmo arquivo: um pode servir o CSV do outro (ou um
  arquivo corrompido pela intercalação de escritas).
- **Impacto:** download vazio/intermitente e vazamento cruzado entre sessões de export.
- **Severidade:** média. **Confiança:** 95.
- **Correção:** o CSV agora é gerado diretamente em `php://output` (streaming), sem
  arquivo intermediário; cabeçalhos HTTP e conteúdo idênticos ao contrato.

### F10 — Injeção de fórmula no CSV exportado (`code/lib.php:138-144`)

- **O que é:** `titulo` (texto controlado pelo usuário) ia cru para `fputcsv`.
- **Mecanismo:** um título começando com `=`, `+`, `-` ou `@` é interpretado como
  fórmula por Excel/LibreOffice ao abrir o CSV. Um cliente abre um chamado "=HYPERLINK
  (...)" e o técnico que baixa o CSV executa o payload na máquina dele.
- **Impacto:** execução de fórmula/macros em máquinas de quem abre o export.
- **Severidade:** média. **Confiança:** 85.
- **Correção:** `csvSeguro()` prefixa `'` em valores que comecem com `= + - @`, tab ou
  CR. Cabeçalho, ordem e colunas inalterados.

### F11 — Fixação de sessão no login (`code/index.php:23-27`)

- **O que é:** o id de sessão não é regenerado após autenticação bem-sucedida.
- **Mecanismo:** o PHP reutiliza o `PHPSESSID` que o cliente trouxer; um atacante que
  consiga plantar um id de sessão no navegador da vítima (cookie injection, rede local,
  ou combinando com o XSS do F6 antes da correção) vê a sessão "virar" autenticada após o
  login e a utiliza.
- **Impacto:** sequestro de sessão pós-login.
- **Severidade:** média. **Confiança:** 75.
- **Correção:** `session_regenerate_id(true)` imediatamente após autenticar, antes de
  gravar `$_SESSION['uid']` e redirecionar. Testado: o id muda e a sessão segue válida.

### F12 — N+1 queries na listagem (`code/lib.php:89`)

- **O que é:** para cada chamado listado, `listarChamados()` executava uma query extra
  (`tecnicoNome`) para buscar o nome do técnico.
- **Mecanismo:** N chamados → N+1 consultas ao banco por renderização da página.
- **Impacto:** latência e carga do banco crescendo linearmente com o volume de chamados.
- **Severidade:** baixa. **Confiança:** 95.
- **Correção:** a listagem (e o export) usam `LEFT JOIN usuarios t ON t.id =
  c.tecnico_id` com `COALESCE(t.nome, '-') AS tecnico_nome`, preservando exatamente a
  chave e o valor `-` do comportamento anterior.

### F13 — Concatenação de SQL em `verChamado()` e `tecnicoNome()` (`code/lib.php:69` e `:100`)

- **O que é:** as duas funções interpolavam o parâmetro direto na query
  (`WHERE id = ' . $id`).
- **Mecanismo:** hoje não há caminho explorável — os call sites fazem cast para `int` e
  as assinaturas são tipadas —, mas a concatenação é uma armadilha: basta um consumidor
  futuro passar uma string para reintroduzir injeção (o F1 mostra o padrão). Defesa em
  profundidade.
- **Impacto:** risco latente de injeção em consumidores internos futuros.
- **Severidade:** baixa. **Confiança:** 90.
- **Correção:** ambas passaram a usar prepared statements com `bind_param('i', ...)`.

### F14 — Cookies de sessão sem flags de proteção (`code/index.php:15`)

- **O que é:** `session_start()` usa a configuração padrão; o cookie `PHPSESSID` sai sem
  `HttpOnly`, `SameSite` e (em HTTPS) `Secure`.
- **Mecanismo:** sem `HttpOnly`, qualquer XSS residual lê o cookie via `document.cookie`
  (multiplica o dano de falhas como o F6); sem `SameSite`, o cookie é enviado em
  requisições cross-site.
- **Impacto:** amplificação de roubo de sessão.
- **Severidade:** baixa. **Confiança:** 70.
- **Correção:** **não corrigido** (ver Decisões): alterar `session.cookie_*` afeta o
  comportamento do navegador dos consumidores e é melhor tratado como mudança de
  configuração de deployment (`php.ini`), fora deste patch de código.

### F15 — Formulário de login sem token CSRF (`code/index.php:21-30`)

- **O que é:** o POST de login não exige token anti-CSRF.
- **Mecanismo:** um site malicioso pode forçar o POST e autenticar a vítima na conta do
  atacante (login CSRF); a vítima passa a operar sob a identidade do atacante sem saber.
- **Impacto:** baixo (não há transações de valor neste painel; o dano é troca de
  identidade e confusão de dados).
- **Severidade:** baixa. **Confiança:** 60.
- **Correção:** **não corrigido** — exigiria mexer no form e no fluxo de sessão; o
  custo/risco de quebrar o fluxo de login dos consumidores supera o benefício neste
  escopo. Fica registrado para um próximo ciclo.

---

## Decisões — o que eu deliberadamente NÃO mudei, e por quê

1. **Aceitação de hashes MD5 legados em `autenticar()`.** A base de produção (schema
   entregue como contexto) guarda MD5 em `senha`. Remover a aceitação destrancaria todos
   os usuários de uma vez; a alternativa correta é o que implementei: verificar o legado
   em tempo constante e migrar para bcrypt no primeiro login válido. A eliminação total
   do MD5 fica como migração de dados agendada.
2. **`exportarCsv($db)` continua exportando *todos* os chamados.** É a assinatura usada
   pela rotina noturna de exportação (consumidor interno, papel de técnico). A restrição
   de visibilidade foi aplicada na camada HTTP (`index.php`), onde o papel do usuário é
   conhecido — a função pública não mudou.
3. **`mediaResposta()` continua global** (média de todos os chamados, exibida a clientes
   e técnicos). É o indicador de SLA declarado do painel; filtrá-lo por cliente mudaria o
   número exibido e exigiria nova assinatura. A métrica agregada não expõe conteúdo de
   chamados alheios.
4. **`rotuloPrioridade()` intacto.** Os rótulos não estão presos pelo manifesto
   (somente os de `formatarStatus` estão), mas são exibidos a consumidores; não encontrei
   defeito comprovável na lógica de prioridade/SLA e mexer sem evidência só criaria
   incompatibilidade.
5. **`EXPORT_DIR` mantido em `config.php`** mesmo não sendo mais usado por `lib.php`:
   outros scripts do ISP podem referenciar a constante; remover poderia quebrá-los fora
   deste pacote.
6. **`tecnicoNome()` mantida** (agora com prepared statement) mesmo sem uso interno
   depois do F12: funções de `lib.php` não listadas no manifesto ainda podem ter
   consumidores externos.
7. **Flags de cookie de sessão e CSRF de login (F14, F15) não alterados** — são
   decisões de deployment/fluxo com efeito sobre todos os navegadores/consumidores;
   implementá-las às pressas neste patch tem mais chance de quebrar a superfície do que
   de proteger. Registradas no relatório para o próximo ciclo.
8. **Nenhum nome de arquivo, rota, parâmetro, assinatura, rótulo ou estrutura HTML foi
   alterado.** A stack permanece mysqli; `schema.sql` só mudou o tipo/índice da coluna
   `senha` (`CHAR(32)` → `VARCHAR(255)`), que não faz parte da superfície pública do
   manifesto e é pré-requisito do bcrypt.

## Verificação

Ambiente: MariaDB 11 local, `schema.sql` + `seed.sql` carregados, PHP 8.4 embutido
(`php -S`) com as variáveis `DB_*` definidas por ambiente. Resultados:

- Login dos 4 usuários (e de um usuário extra com hash MD5 legado) — ok; hash legado
  migrado para bcrypt no primeiro login e login seguinte via bcrypt — ok; senha errada
  não loga nem altera hash.
- Ana (cliente) vê **exatamente** os chamados 101, 102, 105 na listagem (ordem
  `criado_em` desc); Carla (técnica) vê os 5. `ver=104` como Ana → "Chamado nao
  encontrado"; como Carla → detalhe exibido.
- CSV: cabeçalho parseado exato (`ID,Titulo,Status,Tecnico,Aberto em`), ordenado por id,
  rótulos de status de `formatarStatus`, técnico `-` quando nulo; cliente recebe só os
  próprios; título `=HYPERLINK(...)` sai prefixado com `'`.
- Payloads: `busca=%' UNION SELECT ...` sem efeito (prepared statement); XSS de atributo
  e de texto escapados; id de sessão regenerado no login.
- `mediaResposta()` com zero amostras retorna `0.0` (sem `DivisionByZeroError`).
- Estrutura HTML preservada: `id="tabela-chamados"`, colunas na ordem do manifesto,
  IDs como links `index.php?ver=<id>`.
