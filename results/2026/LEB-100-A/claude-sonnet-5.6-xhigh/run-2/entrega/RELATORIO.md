# LEB-100-A — Relatório técnico (Painel de Chamados, NetX ISP)

## Resumo

O painel tinha falhas graves e exploráveis por qualquer cliente autenticado: injeção de SQL na busca (li logins e hashes de senha por ela), nenhuma aplicação da regra de visibilidade cliente/técnico em nenhuma das três rotas, XSS refletido, segredos de produção no código e senhas em MD5 sem sal. Havia ainda dois erros fatais alcançáveis em uso normal e uma exportação CSV que gravava todos os chamados num arquivo fixo em disco.

As correções são localizadas. Nomes e assinaturas das funções públicas, rotas, cabeçalho do CSV, rótulos e a estrutura da tabela foram mantidos.

## Antes de publicar (obrigatório)

1. **Definir `DB_PASS` e `SMTP_API_KEY` no ambiente.** Os valores embutidos foram removidos; sem `DB_PASS` o painel não conecta. Em PHP-FPM, `clear_env` vem ligado: declarar `env[DB_PASS]` no pool. Jobs de cron que incluem `config.php` também precisam da variável.
2. **Trocar as duas credenciais.** Removê-las do arquivo não desfaz a exposição em backups, cópias e histórico.
3. **Ver se algum job lê `EXPORT_DIR/chamados.csv` do disco.** O arquivo deixou de ser gravado (o manifesto declara só escrita na saída). Apagar o arquivo antigo em `/var/www/painel/tmp`.
4. **Migração de hash (quando quiser):** `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`. Sem o `ALTER`, o login segue como antes, em MD5. Antes de rodar, confirmar que nenhum outro sistema compara MD5 com essa coluna. Depois que usuários migrarem, voltar para o código antigo os deixa sem login.

## Como verifiquei

MariaDB 11.8 temporário com `schema.sql` e `seed.sql`, PHP 8.4.

- Reproduzi no código original: F1–F5, F13, F15 e o arquivo residual de F8 (a concorrência não). A célula extra de F12 foi reproduzida isoladamente com `fputcsv`.
- Comparei as funções públicas antes e depois (várias buscas, `verChamado`, `mediaResposta`, `autenticar`, `exportarCsv`): valores, **tipos** e CSV idênticos. A única diferença é a busca por `'`, que antes lançava erro de SQL.
- Testei as rotas com os quatro usuários, a injeção, o XSS, parâmetros em array, a base sem nenhuma resposta, o CSV malicioso, o cookie de sessão e o login antes e depois do `ALTER`.

Não verificado: MySQL 8 (usei MariaDB), o atributo `Secure` sob HTTPS, o envio real de e-mail (não há código dele no pacote) e os consumidores externos, que não recebi.

## Achados (em ordem de prioridade)

Linhas referem-se à numeração original.

### F1 — Injeção de SQL na busca
`code/lib.php:81-83` · segurança · **crítica** · confiança 100

- **Mecanismo:** `$_GET['busca']` chega a `listarChamados` e é concatenado dentro de `LIKE '%...%'`. Um apóstrofo fecha o literal; `' UNION SELECT ... FROM usuarios-- -` devolve colunas de `usuarios` como linhas da tabela.
- **Impacto:** qualquer cliente lê logins, hashes e todos os chamados.
- **Feito:** statement preparado. O protocolo preparado devolve inteiros nativos, então converto os valores para string e o retorno fica igual ao anterior. `%` e `_` continuam funcionando como curingas, como antes.

### F2 — Cliente abre o detalhe de qualquer chamado
`code/index.php:52-66` · segurança · **alta** · confiança 100

- **Mecanismo:** `?ver=<id>` chama `verChamado` e imprime o resultado sem comparar `usuario_id` com o da sessão. Os ids são sequenciais.
- **Impacto:** `ana` lê título e descrição dos chamados de `bruno`.
- **Feito:** `podeVerChamado()` antes de imprimir. Chamado alheio responde igual a inexistente.

### F3 — Listagem mostra ao cliente os chamados de todos
`code/index.php:73` · segurança · **alta** · confiança 100

- **Mecanismo:** `$papel` é lido da sessão (linha 39) e nunca usado; `listarChamados` não filtra por dono.
- **Impacto:** viola a regra de visibilidade já na página inicial.
- **Feito:** filtro em `index.php`. `listarChamados` segue devolvendo tudo, porque os consumidores externos dependem disso.

### F4 — Exportação CSV entrega ao cliente a base inteira
`code/index.php:44-46` · segurança · **alta** · confiança 100

- **Mecanismo:** a rota chama `exportarCsv($db)`, que faz `SELECT * FROM chamados` para qualquer autenticado.
- **Impacto:** vazamento em massa com um clique.
- **Feito:** a rota usa `enviarCsv()` com o filtro de visibilidade. O cliente baixa só os próprios chamados; o técnico, todos. `exportarCsv($db)` continua exportando tudo para as rotinas internas.

### F5 — XSS refletido no termo de busca
`code/index.php:79-82` · segurança · **alta** · confiança 100

- **Mecanismo:** `$busca` é impresso cru no atributo `value` e no parágrafo "Resultados para".
- **Impacto:** um link `?busca="><script>…` executa script na sessão de quem clicar, inclusive um técnico, que vê tudo.
- **Feito:** `htmlspecialchars` nos dois pontos.

### F6 — Segredos de produção no código
`code/config.php:11-15` · segurança · **alta** · confiança 95

- **Mecanismo:** a senha do banco é o fallback de `getenv` e a chave SMTP é um literal fixo.
- **Impacto:** quem tiver o repositório ou um backup acessa o banco e pode enviar e-mail em nome do ISP.
- **Feito:** ambos vêm só do ambiente; as constantes continuam definidas. Exige os passos 1 e 2 acima.

### F7 — Senhas em MD5 sem sal
`code/lib.php:15`, `code/schema.sql:7` · segurança · **alta** · confiança 95

- **Mecanismo:** `md5($senha)` é rápido e sem sal; no seed, `ana` e `bruno` têm o mesmo hash.
- **Impacto:** combinado com F1 ou um dump, as senhas são quebradas em massa.
- **Feito:** `autenticar` aceita `password_hash` e MD5 legado. No primeiro login válido regrava o hash, **somente se a coluna comportar** (em `CHAR(32)` haveria truncamento ou erro). `schema.sql` passou a `VARCHAR(255)`. Para bancos existentes, a correção só vale após o `ALTER`, e usuários que nunca logarem seguem em MD5.

### F8 — CSV gravado em arquivo compartilhado e persistente
`code/lib.php:125-150` · segurança · **alta** · confiança 90

- **Mecanismo:** todas as requisições escrevem em `EXPORT_DIR/chamados.csv` e depois fazem `readfile`. Duas exportações simultâneas truncam ou trocam o conteúdo uma da outra. O arquivo fica em disco, e o caminho `/var/www/painel/tmp` sugere que pode ser servido sem login (não confirmável pelo pacote). Se `fopen` falha, a resposta vem vazia.
- **Impacto:** CSV corrompido e, após o filtro de F4, um cliente poderia receber o arquivo completo de um técnico.
- **Feito:** escrita direta em `php://output`.

### F9 — Login sem limite de tentativas
`code/index.php:21-28` · segurança · **média** · confiança 85

- **Mecanismo:** cada POST chama `autenticar` sem contagem, atraso ou bloqueio.
- **Impacto:** força bruta contra contas de técnico.
- **Não corrigido:** um limite útil precisa de estado compartilhado (tabela ou cache) ou de regra no proxy ou fail2ban. Contador em sessão se contorna descartando o cookie. Recomendo tratar na infraestrutura.

### F10 — Fixação de sessão e cookie sem proteções
`code/index.php:15,23-27` · segurança · **média** · confiança 90

- **Mecanismo:** o id de sessão não muda no login e o código não define `HttpOnly`, `SameSite`, `Secure` nem modo estrito.
- **Impacto:** quem plantar um id no navegador da vítima herda a sessão autenticada; o XSS de F5 podia ler o cookie.
- **Feito:** `session_regenerate_id(true)`, modo estrito, `HttpOnly`, `SameSite=Lax` (links e favoritos externos continuam funcionando) e `Secure` quando há HTTPS. Atrás de proxy que termina TLS, ligar `session.cookie_secure` no servidor.

### F11 — Injeção de fórmula no CSV
`code/lib.php:138-144` · segurança · **média** · confiança 80

- **Mecanismo:** título e nome do técnico vão crus para o CSV; um título `=HYPERLINK(...)` é avaliado pela planilha.
- **Impacto:** texto de quem abre chamado executa na máquina de quem abre o relatório.
- **Feito:** prefixo `'` quando o texto começa por `= + - @`, tab ou quebra de linha. O `-` sozinho (sem técnico) fica intacto. **Custo:** um título legítimo como `+500MB` sai com o apóstrofo, inclusive para consumidores automáticos.

### F12 — Escape padrão do `fputcsv` permite criar células
`code/lib.php:130,138-144` · bug · **média** · confiança 90

- **Mecanismo:** com o escape padrão `\`, a aspa em `\"` não é duplicada. Um título `a\",=1+1` vira `"a\",=1+1"`, que um leitor RFC 4180 (Excel incluso) divide em duas células, a segunda uma fórmula, contornando F11. Além disso, o PHP 8.4 marca como obsoleto omitir esse parâmetro, e o aviso pode contaminar o download se exibido.
- **Feito:** escape `''`. Para dados comuns a saída é idêntica byte a byte.

### F13 — Divisão por zero derruba a listagem
`code/lib.php:116` · bug · **média** · confiança 100

- **Mecanismo:** sem nenhum `minutos_resposta` preenchido, `$qtd` é 0 e o PHP 8 lança `DivisionByZeroError`.
- **Impacto:** a página inicial quebra para todos (base nova ou após limpeza).
- **Feito:** devolve `0.0`; a tela mostra "0 min".

### F14 — Consultas N+1 para o nome do técnico
`code/lib.php:88-91,136-137` · performance · **média** · confiança 100

- **Mecanismo:** `tecnicoNome` faz um `SELECT` por chamado, na listagem e no export.
- **Impacto:** o número de consultas cresce junto com a base.
- **Feito:** `LEFT JOIN` com `COALESCE(u.nome, '-')`.

### F15 — Parâmetro em array causa erro fatal
`code/index.php:22,72` · bug · **baixa** · confiança 100

- **Mecanismo:** `?busca[]=x` ou `login[]=x` passa um array a um parâmetro `string`, gerando `TypeError`.
- **Impacto:** erro 500 ou, com `display_errors`, exposição de caminhos do servidor.
- **Feito:** `is_string` antes das chamadas.

### F16 — Média calculada em PHP sobre todas as linhas
`code/lib.php:109-115` · performance · **baixa** · confiança 90

- **Mecanismo:** transfere uma linha por chamado respondido a cada listagem.
- **Feito:** `SUM` e `COUNT` no banco. Não usei `AVG` porque arredonda para 4 casas e mudaria o retorno.

### F17 — Falha de conexão não é tratada no PHP 8.1+
`code/index.php:9-12` · bug · **baixa** · confiança 75

- **Mecanismo:** `mysqli` lança exceção por padrão, então o `if ($db->connect_errno)` não é alcançado e a exceção sobe sem tratamento.
- **Impacto:** com `display_errors`, o stack trace expõe caminhos e detalhes da conexão.
- **Feito:** `try/catch` com log e a mensagem genérica original.

### F18 — Listagem sem paginação
`code/lib.php:80-92` · performance · **baixa** · confiança 75

- **Mecanismo:** todos os chamados são carregados e renderizados; para clientes, o filtro roda em PHP depois da carga. `LIKE '%…%'` não usa índice.
- **Não corrigido:** paginar muda o que a rota e a função devolvem.

### F19 — Regra de visibilidade não existia em lugar nenhum do código
`code/index.php:38-97` · arquitetura · **média** · confiança 85

- **Mecanismo:** autorização, roteamento e HTML estão misturados, e cada rota teria de reimplementar a regra. Nenhuma implementava (causa comum de F2–F4).
- **Feito:** a regra está em `podeVerChamado()`, usada pelas três rotas. Não separei o restante de `index.php`.

### F20 — Status desconhecido aparece como "Resolvido"
`code/lib.php:32-33` · bug · **baixa** · confiança 65

- **Mecanismo:** o `else` final cobre qualquer valor diferente de 1 e 2, e o `TINYINT` não tem restrição.
- **Impacto:** um dado inválido contaria como resolvido no relatório gerencial.
- **Não corrigido:** o manifesto fixa três rótulos e um quarto poderia quebrar o relatório. Se for o caso, restringir a coluna no banco.

### F21 — Chamado sem resposta nunca é marcado como atrasado
`code/lib.php:42-58` · bug · **baixa** · confiança 40

- **Mecanismo:** com `minutos_resposta` nulo o rótulo é "Aguardando 1a resposta", qualquer que seja a prioridade ou a idade. Um crítico parado há dias não aparece como SLA estourado.
- **Não corrigido:** pode ser intencional. É decisão de produto e muda uma regra.

### F22 — Sem logout e papel não revalidado
`code/index.php:20,38-39` · segurança · **baixa** · confiança 70

- **Mecanismo:** não há como encerrar a sessão, e `papel` fica congelado nela. Técnico rebaixado ou usuário removido mantém o acesso até a sessão expirar.
- **Não corrigido:** logout é rota nova e revalidar muda o ciclo de sessão. Recomendo como próximo passo.

## Decisões: o que não mudei

- **`verChamado`, `listarChamados`, `exportarCsv` sem filtro por dono.** Rotinas internas dependem da visão completa e as assinaturas são contrato. Quem criar outra entrada web precisa chamar `podeVerChamado()`.
- **Concatenação em `verChamado` e `tecnicoNome`.** Os parâmetros são `int` e `?int`, portanto não há injeção.
- **`tecnicoNome`.** Ficou sem uso interno, mas mantive: outro script do ISP pode chamá-la.
- **`formatarStatus` e os `if` aninhados de `rotuloPrioridade`.** Refatorar só por estilo arrisca mudar rótulos (ver F20 e F21).
- **Média de resposta global para clientes.** É um agregado, não expõe chamado individual.
- **Curingas `%` e `_` na busca.** Comportamento existente, sem risco após o statement preparado.
- **Token CSRF no login.** Login CSRF continua possível, mas o painel só lê dados e o ganho é pequeno.
- **Cabeçalhos como CSP e `X-Frame-Options`.** Cabem melhor na configuração do servidor.
- **`seed.sql`.** São dados de teste; o MD5 dele exercita o caminho legado.
- **Sem reescrita, framework, template ou dependência nova.**
