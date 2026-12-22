# Relatório técnico — Painel de Chamados NetX (LEB-100-A)

## 1. Resumo

O sistema original não aplicava em lugar nenhum a regra de visibilidade: qualquer cliente autenticado lia, listava e exportava os chamados de todos. A busca permitia injeção de SQL (com leitura da tabela `usuarios`) e XSS refletido. Havia credenciais de produção no código, senhas em MD5 sem sal e um erro fatal quando nenhum chamado tinha resposta.

Foram 23 achados: 18 corrigidos no código entregue (o F7 depende de uma migração no banco) e 5 apenas reportados. Assinaturas públicas, rotas, rótulos, cabeçalho e ordem do CSV e estrutura da tabela foram preservados.

### Antes de publicar

1. **Definir `DB_PASS` no ambiente do servidor web e do cron.** O valor padrão saiu do código; sem a variável o painel responde HTTP 500. No PHP-FPM é preciso `env[DB_PASS]` no pool. O mesmo vale para `SMTP_API_KEY`, se algum script externo a usa: sem a variável ela fica vazia, sem erro.
2. **Trocar as duas credenciais.** Elas estiveram no código-fonte; removê-las não as torna secretas de novo.
3. **Apagar o `chamados.csv` que sobrou em `EXPORT_DIR`** e confirmar que nada lê esse arquivo (ver F8).
4. **Confirmar PHP 7.4 ou superior** (exigido pelo `fputcsv` com escape vazio, F17).
5. **Opcional, para ativar a troca dos hashes (F7):** `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`, somente depois de confirmar que nenhum outro sistema valida essa coluna por MD5.

### Como foi verificado

PHP 8.4.26 e MariaDB 11.8.6 numa instância temporária (o `schema.sql` cita MySQL 8, que **não** foi testado).

- Os defeitos F1 a F5, F9, F10, F12 e F15 foram reproduzidos no código original. De F8, reproduzi a permanência do arquivo, não a concorrência nem o acesso pela web.
- Os retornos das funções públicas, antes e depois, são idênticos (inclusive os tipos), com a coluna `senha` antiga e com a nova. `rotuloPrioridade` foi comparada em todas as combinações de prioridade de -3 a 12 e minutos nulo, de -2 a 90 e 100000.
- HTML e CSV vistos por um técnico são idênticos byte a byte nas rotas e buscas testadas.
- Depois da correção, cada cliente vê só os próprios chamados e os ataques testados não funcionam mais.

Linhas citadas abaixo seguem a numeração **original**.

## 2. Achados, em ordem de prioridade

### F1 — Injeção de SQL na busca
- **Onde:** `code/lib.php:81-83` · segurança · **crítica** · confiança **99**
- **Mecanismo:** `$_GET['busca']` chega a `listarChamados` e é concatenado dentro de `LIKE '%…%'`. Um apóstrofo fecha o literal. Um `UNION SELECT` de 9 colunas devolveu os logins de `usuarios` na própria tabela da listagem; o mesmo caminho serve para os hashes. `O'Brien` já causava HTTP 500.
- **Impacto:** qualquer usuário autenticado lê o banco que a conta `painel` alcança.
- **Correção:** prepared statement com o termo como parâmetro. Como o protocolo binário devolve inteiros nativos, os valores são convertidos para string, mantendo o formato de retorno atual.

### F2 — Cliente abre qualquer chamado por `?ver=<id>`
- **Onde:** `code/index.php:52-64` · segurança · **crítica** · confiança **99**
- **Mecanismo:** `verChamado` busca só por id e a rota exibe o resultado sem comparar `usuario_id` com `$_SESSION['uid']`. Os ids são sequenciais.
- **Impacto:** um cliente lê título e descrição dos chamados de outros clientes (a Ana abria o #103, do Bruno).
- **Correção:** para quem não é técnico, chamado alheio recebe a mesma resposta de inexistente. A assinatura de `verChamado` não mudou.

### F3 — Listagem e busca mostram os chamados de todos a clientes
- **Onde:** `code/index.php:72-73` · segurança · **alta** · confiança **98**
- **Mecanismo:** a rota chama `listarChamados($db, $busca)`, que não tem noção de usuário, e imprime tudo.
- **Impacto:** violação direta da regra de visibilidade: títulos, status e técnico de terceiros.
- **Correção:** nova função `consultarChamados($db, $busca, $donoId)`, com o filtro no SQL. `listarChamados` a chama com `null` e continua devolvendo tudo aos scripts internos.

### F4 — Export CSV entrega todos os chamados a clientes
- **Onde:** `code/index.php:44-47` · segurança · **alta** · confiança **98**
- **Mecanismo:** a rota chama `exportarCsv($db)` para qualquer sessão; a função faz `SELECT * FROM chamados`.
- **Impacto:** um clique em "Exportar CSV" leva a base inteira.
- **Correção:** a rota web exporta com o recorte do usuário. Preferi isso a bloquear o export para clientes, que tiraria deles o acesso aos próprios dados. `exportarCsv(mysqli)` segue exportando tudo, para a rotina noturna.

### F5 — XSS refletido no parâmetro `busca`
- **Onde:** `code/index.php:79-82` · segurança · **alta** · confiança **99**
- **Mecanismo:** `$busca` é escrito sem escape dentro de `value="…"` e no parágrafo "Resultados para:". `"><script>` sai do atributo e executa.
- **Impacto:** um link enviado a um técnico executa script na sessão dele; o cookie não tinha `HttpOnly` (F10).
- **Correção:** `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` nos dois pontos.

### F6 — Credenciais de produção no código
- **Onde:** `code/config.php:11-15` · segurança · **alta** · confiança **97**
- **Mecanismo:** a senha do banco é o valor padrão quando `DB_PASS` não existe, e a chave SMTP é um literal.
- **Impacto:** quem lê o repositório, um backup ou uma cópia do deploy obtém acesso ao banco e ao envio de e-mail em nome do ISP.
- **Correção:** ambas vêm só do ambiente; as constantes continuam definidas. Exige os passos 1 e 2 acima.

### F7 — Senhas em MD5 sem sal
- **Onde:** `code/lib.php:15-18` (e `code/schema.sql:7`) · segurança · **alta** · confiança **97**
- **Mecanismo:** `md5($senha)` comparado no `WHERE`. É rápido de quebrar, e senhas iguais têm hashes iguais (no seed, `ana` e `bruno`).
- **Impacto:** um vazamento da tabela (possível via F1) revela as senhas em pouco tempo.
- **Correção:** `autenticar` aceita `password_hash` e MD5 legado (comparação com `hash_equals`). Após um login válido com MD5, o hash é trocado, **somente se** a coluna já for `VARCHAR(255)`; numa `CHAR(32)` o hash seria truncado e o usuário ficaria trancado para fora. Falha no `UPDATE` não impede o login. Senhas com mais de 72 bytes ou com byte nulo permanecem em MD5, por limite do bcrypt.
- **Ressalva:** em produção só há efeito depois do `ALTER TABLE`, e só para quem fizer login. Contas inativas continuam em MD5 até uma redefinição de senha.

### F8 — Export grava num arquivo fixo e compartilhado
- **Onde:** `code/lib.php:125-150` (`code/config.php:18`) · segurança · **média** · confiança **90**
- **Mecanismo:** todo export escreve em `EXPORT_DIR/chamados.csv`, relê e não apaga. Dois exports simultâneos se sobrescrevem. O arquivo fica em `/var/www/painel/tmp`; se estiver sob o document root (não pude confirmar), é baixável sem login. Se `fopen` falha, a resposta sai vazia e sem erro.
- **Impacto:** CSV truncado ou de outro pedido (com recorte por cliente, um cliente poderia receber o de um técnico) e cópia da base em disco.
- **Correção:** escrita direta em `php://output`.
- **Risco assumido:** o manifesto diz que a função "escreve o CSV na saída". Se algum consumidor não declarado lê o arquivo em disco, passará a ver dados velhos.

### F9 — Fixação de sessão
- **Onde:** `code/index.php:23-27` · segurança · **média** · confiança **90**
- **Mecanismo:** o id de sessão anterior ao login continua valendo depois dele, e `use_strict_mode` estava desligado neste PHP.
- **Impacto:** quem conseguir plantar um `PHPSESSID` no navegador da vítima entra na conta após o login dela.
- **Correção:** `session_regenerate_id(true)` no login e `session.use_strict_mode=1`.

### F10 — Cookie de sessão sem proteções
- **Onde:** `code/index.php:15` · segurança · **média** · confiança **85**
- **Mecanismo:** `session_start()` com os padrões; o `Set-Cookie` saía só com `path=/`. O `php.ini` de produção pode diferir.
- **Impacto:** o cookie fica legível por JavaScript e é enviado em requisições de outros sites conforme o padrão de cada navegador.
- **Correção:** `HttpOnly`, `SameSite=Lax` (ou o valor já configurado) e `Secure` quando a requisição é HTTPS. Atrás de um proxy que termina TLS, configurar `session.cookie_secure` no `php.ini`.

### F11 — Login sem limite de tentativas
- **Onde:** `code/index.php:20-29` · segurança · **média** · confiança **80**
- **Mecanismo:** cada POST chama `autenticar` sem contagem, atraso ou bloqueio, e falhas não são registradas.
- **Impacto:** força bruta contra contas de técnico, que veem tudo.
- **Não corrigido:** um contador na sessão é contornado descartando o cookie. Uma solução real precisa de armazenamento compartilhado ou de regra no proxy/fail2ban, decisão de infraestrutura.

### F12 — Divisão por zero na média de resposta
- **Onde:** `code/lib.php:116` · bug · **média** · confiança **99**
- **Mecanismo:** sem nenhum `minutos_resposta` preenchido, `$qtd` é 0 e o PHP 8 lança `DivisionByZeroError`.
- **Impacto:** a listagem inteira cai (instalação nova ou após limpeza de dados).
- **Correção:** retorna `0.0` quando não há amostras.

### F13 — Injeção de fórmula no CSV
- **Onde:** `code/lib.php:138-144` · segurança · **média** · confiança **80**
- **Mecanismo:** `titulo` e nome do técnico vão crus para o arquivo. Um título começado por `=`, `+`, `-` ou `@` é avaliado por planilhas.
- **Impacto:** um título malicioso executa fórmula (por exemplo, `HYPERLINK` que vaza células) na máquina de quem abre o export.
- **Correção:** apóstrofo na frente desses valores (e dos que começam com tab ou quebra de linha). O marcador `-` de "sem técnico" não muda.
- **Efeito colateral:** um título legítimo como `- sem sinal` sai no CSV como `'- sem sinal`, também na rotina noturna. A tela e `listarChamados` não mudam.

### F14 — Uma consulta por chamado para o nome do técnico (N+1)
- **Onde:** `code/lib.php:88-91` e `136-137` · performance · **média** · confiança **97**
- **Mecanismo:** `tecnicoNome` é chamada dentro dos dois laços.
- **Impacto:** com N chamados, até N+1 consultas por listagem ou export.
- **Correção:** um `LEFT JOIN` com `COALESCE(u.nome, '-')`.

### F15 — Parâmetro em forma de array derruba a página
- **Onde:** `code/index.php:22` e `72-73` · bug · **baixa** · confiança **99**
- **Mecanismo:** `busca[]=x` ou `login[]=x` entrega array a um parâmetro `string`, gerando `TypeError`. No login não é preciso estar autenticado.
- **Impacto:** HTTP 500 provocado à vontade e ruído no log.
- **Correção:** `is_string` antes de chamar as funções.

### F16 — Tratamento de falha de conexão não funciona no PHP 8.1+
- **Onde:** `code/index.php:9-12` · bug · **baixa** · confiança **90**
- **Mecanismo:** `new mysqli` lança exceção, então o `if ($db->connect_errno)` nunca é alcançado.
- **Impacto:** erro fatal no lugar da mensagem; com `zend.exception_ignore_args` desligado, o trace registraria os argumentos da conexão, inclusive a senha.
- **Correção:** `try/catch` com `error_log` e resposta 500, mantendo o teste antigo.

### F17 — Escape não padrão do `fputcsv`
- **Onde:** `code/lib.php:130-144` · bug · **baixa** · confiança **80**
- **Mecanismo:** com o escape padrão `\`, uma aspa precedida de barra não é duplicada, o que desalinha colunas em leitores RFC 4180. O PHP 8.4 também marca o padrão como obsoleto.
- **Impacto:** um título com `\"` corrompe a linha na integração consumidora.
- **Correção:** escape `''`. A saída só muda em campos com barra invertida.

### F18 — Média calculada em PHP sobre todas as linhas
- **Onde:** `code/lib.php:109-115` · performance · **baixa** · confiança **90**
- **Mecanismo:** transfere cada `minutos_resposta` a cada carregamento da listagem.
- **Impacto:** custo que cresce com o histórico.
- **Correção:** `SUM` e `COUNT` no banco. Não usei `AVG`, que arredonda em 4 casas e mudaria o `float` retornado.

### F19 — Condicionais aninhadas em `rotuloPrioridade`
- **Onde:** `code/lib.php:42-58` · qualidade · **baixa** · confiança **75**
- **Mecanismo:** quatro níveis de `if/else` escondem que há só cinco resultados.
- **Impacto:** mudar a regra de SLA é propenso a erro.
- **Correção:** retornos antecipados; equivalência testada.

### F20 — Status desconhecido aparece como "Resolvido"
- **Onde:** `code/lib.php:28-34` · bug · **baixa** · confiança **65**
- **Mecanismo:** o `else` final cobre qualquer valor diferente de 1 e 2, e o `schema.sql` não restringe `status`.
- **Impacto:** um dado inválido (0, 4) esconde um chamado como encerrado.
- **Não corrigido:** o manifesto define três rótulos e o relatório gerencial casa por texto; um quarto rótulo poderia quebrá-lo. Sugiro uma restrição `CHECK` no banco, após conferir os dados existentes.

### F21 — Listagem sem paginação e com `SELECT *`
- **Onde:** `code/lib.php:80-85` · performance · **baixa** · confiança **70**
- **Mecanismo:** carrega todos os chamados, incluindo `descricao`, que a listagem não usa.
- **Impacto:** memória e tempo de resposta crescem sem limite.
- **Não corrigido:** `listarChamados` devolve a lista completa com todas as colunas, e consumidores podem depender disso. Paginar a tela é mudança de produto.

### F22 — Curingas do `LIKE` não são escapados
- **Onde:** `code/lib.php:82` · bug · **baixa** · confiança **55**
- **Mecanismo:** `%` e `_` digitados na busca funcionam como curinga.
- **Impacto:** resultados a mais; sem efeito de segurança depois de F1 e F3.
- **Não corrigido:** pode haver script ou favorito que use curinga de propósito.

### F23 — `index.php` concentra autenticação, roteamento, autorização e HTML
- **Onde:** `code/index.php:38-97` · arquitetura · **baixa** · confiança **65**
- **Mecanismo:** a camada de dados não sabe quem está pedindo, e cada rota precisa lembrar de filtrar. F2, F3 e F4 nasceram disso.
- **Impacto:** uma rota nova pode repetir o vazamento.
- **Não corrigido:** centralizei a regra em `$donoId`, mas separar camadas seria reescrever.

## 3. Decisões: o que não mudei, e por quê

- **Autorização dentro das funções públicas.** `listarChamados`, `verChamado` e `exportarCsv` continuam sem filtro, porque as assinaturas não recebem usuário e os scripts internos precisam de tudo. **Se algum script externo as usa para mostrar dados a clientes, precisa filtrar por conta própria.**
- **SQL concatenado em `verChamado` e `tecnicoNome`.** O parâmetro é tipado como `int`, portanto não há injeção.
- **`tecnicoNome`** ficou sem uso interno, mas não a removi: um script externo pode chamá-la.
- **`EXPORT_DIR`** continua definida pelo mesmo motivo.
- **Cabeçalho do CSV.** O `fputcsv` emite `"Aberto em"` entre aspas. O valor lido é o do manifesto e os bytes são os que a produção já entrega, então mantive.
- **Média de resposta visível a clientes.** É um agregado global, não um chamado. Vale confirmar com o produto.
- **Chamado sem primeira resposta nunca aparece como SLA estourado** (o #104, crítico, mostra "Aguardando 1a resposta"). É regra de negócio, e mudá-la exige um limite de tempo definido pelo produto. Não contei como achado.
- **CSRF no login e logout.** Um token quebraria clientes que façam o POST de login por script. Logout é funcionalidade nova; vale incluir.
- **Enumeração de usuários por tempo.** Com bcrypt, um login inexistente responde mais rápido que um existente. É um efeito residual da correção F7, a tratar junto com o limite de tentativas (F11).
- **Cabeçalhos como CSP e `X-Frame-Options`:** melhor configurar no servidor web.
- **Migração do banco.** Não é executada pelo código; fica a cargo de quem opera.
- **`seed.sql`:** senhas fracas são dados de teste.
