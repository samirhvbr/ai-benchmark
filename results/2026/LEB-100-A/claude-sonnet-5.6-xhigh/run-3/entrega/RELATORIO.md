# Relatório técnico — LEB-100-A, Painel de Chamados

## 1. Resumo

O sistema tinha falhas exploráveis por qualquer visitante autenticado: injeção SQL na busca (lia a tabela `usuarios`), XSS refletido e nenhuma aplicação da regra de visibilidade (cliente via os chamados de todos na listagem, no detalhe e no CSV). Essas falhas foram corrigidas, junto com defeitos no export, na sessão, na média de SLA e nas consultas N+1.

**Continuam abertos, e dependem de ação fora do código:** senhas em MD5 (F6), credenciais no repositório (F7), ausência de limite de tentativas de login (F13).

### Antes de publicar

1. **Verifique se algum script lê `/var/www/painel/tmp/chamados.csv`.** `exportarCsv` não grava mais esse arquivo, só escreve na saída (que é o que o manifesto declara). Se a rotina noturna lê o arquivo do disco, ela precisa passar a capturar a saída.
2. Apague o `chamados.csv` que já estiver nesse diretório.
3. Troque a senha do banco e a chave SMTP (F7).
4. Avise quem usa o export com uma conta de papel `cliente`: passará a receber só os próprios chamados.

### Como foi verificado

PHP 8.4.26 e MariaDB descartável, carregado com `schema.sql` e `seed.sql`. Comparei o código original com o alterado:

- **Funções de `lib.php`:** as saídas de `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta` e `exportarCsv` sobre os dados de exemplo são idênticas, inclusive os tipos.
- **Rotas como técnico:** listagem, busca, detalhe e CSV idênticos byte a byte.
- **Falhas:** injeção, XSS, visibilidade, fixação de sessão, quebra do CSV, divisão por zero e erro de conexão foram reproduzidos no original e não se repetem no código alterado.
- **Não testado:** MySQL 8 (o que o `schema.sql` indica), PHP anterior ao 8.4, execução sob HTTPS e navegador (usei `curl`).

Os números de linha abaixo são os do código original.

## 2. Achados (em ordem de prioridade)

### F1 — Injeção SQL na busca
`code/lib.php:80-85` · segurança · **crítica** · confiança 99 · **corrigido**

- **Mecanismo:** `$_GET['busca']` chega a `listarChamados` e é concatenado dentro de `LIKE '%...%'`. Uma aspa encerra o literal. Reproduzi com `zz' UNION SELECT id,id,id,login,senha,1,1,1,NOW() FROM usuarios#`: a tabela de chamados passou a listar os logins, e reposicionando as colunas saem os hashes. Um simples `d'agua` causava erro fatal com caminho e trecho de SQL.
- **Impacto:** qualquer usuário autenticado, inclusive cliente, lê o que o usuário `painel` do banco alcança, incluindo os hashes de todas as senhas.
- **Correção:** `real_escape_string` no termo. Não usei `prepare()` de propósito: com mysqlnd, o protocolo binário devolve colunas inteiras como `int`, e `listarChamados` hoje devolve strings a consumidores externos. O escape respeita o charset da conexão e mantém o retorno idêntico.

### F2 — Detalhe de chamado sem checagem de dono
`code/index.php:52-66` · segurança · **alta** · confiança 98 · **corrigido**

- **Mecanismo:** `?ver=<id>` chama `verChamado` e imprime o resultado sem comparar `usuario_id` com o usuário da sessão. Os IDs são sequenciais.
- **Impacto:** um cliente enumera e lê título e descrição dos chamados de qualquer outro cliente.
- **Correção:** quem não é `tecnico` só vê chamado com `usuario_id` igual ao seu. Chamado alheio e inexistente dão a mesma resposta. A checagem fica na camada web; `verChamado` não muda.

### F3 — Listagem e busca mostram os chamados de todos
`code/index.php:72-73` · segurança · **alta** · confiança 98 · **corrigido**

- **Mecanismo:** `listarChamados` não recebe usuário e o `index.php` imprime tudo o que ela devolve, para qualquer papel. Contraria a regra de visibilidade do manifesto.
- **Impacto:** um cliente vê títulos, status e técnico dos chamados alheios sem precisar manipular nada.
- **Correção:** nova função `listarChamadosVisiveis($db, $donoId, $busca)`, com o filtro no SQL. `listarChamados` mantém assinatura e resultado (todos os chamados) para os scripts externos.

### F4 — CSV entrega todos os chamados a clientes
`code/index.php:44-47` · segurança · **alta** · confiança 97 · **corrigido**

- **Mecanismo:** `?export=csv` chama `exportarCsv` para qualquer sessão, e a função faz `SELECT * FROM chamados`.
- **Impacto:** um cliente baixa a base inteira de chamados com um clique.
- **Correção:** nova função `exportarCsvVisiveis($db, $donoId)`, usada pela rota. `exportarCsv($db)` continua exportando tudo (rotina noturna, sem sessão).

### F5 — XSS refletido no parâmetro `busca`
`code/index.php:79-83` · segurança · **alta** · confiança 99 · **corrigido**

- **Mecanismo:** `$busca` é impresso cru no atributo `value` e em "Resultados para:". `"><script>alert(1)</script>` fecha o atributo e executa.
- **Impacto:** um link enviado a um técnico executa script na sessão dele, com acesso a todos os chamados.
- **Correção:** `htmlspecialchars` com `ENT_QUOTES` nos dois pontos.

### F6 — Senhas em MD5 sem salt
`code/lib.php:15-17` · segurança · **alta** · confiança 97 · **não corrigido**

- **Mecanismo:** `md5($senha)` comparado no SQL com `senha CHAR(32)`. Senhas iguais geram hashes iguais (no seed, `ana` e `bruno`), e MD5 permite bilhões de tentativas por segundo.
- **Impacto:** um vazamento da tabela (possível via F1) revela as senhas fracas quase de imediato.
- **Por que não mudei:** um hash de `password_hash` não cabe em `CHAR(32)`; fora do modo estrito o MySQL o truncaria e trancaria a conta. A troca exige `ALTER TABLE`, conhecer quem mais lê ou grava `usuarios.senha`, e aceitar que voltar o código depois trancaria as contas já convertidas. É uma migração a coordenar.
- **Proposta:**
  1. Levantar os scripts que leem ou gravam `usuarios.senha`.
  2. `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`
  3. `autenticar` busca por `login` e valida com `password_verify`, aceitando MD5 (`hash_equals`) como legado; o retorno `['id','nome','papel']` não muda.
  4. Regravar com `password_hash` a cada login legado bem-sucedido.
  5. Após um prazo, forçar redefinição das contas não convertidas.

### F7 — Credenciais de produção no código
`code/config.php:11-15` · segurança · **alta** · confiança 95 · **não corrigido**

- **Mecanismo:** a senha do banco é o fallback de `getenv('DB_PASS')` e a chave SMTP é uma constante literal.
- **Impacto:** quem obtiver o código (repositório, backup, cópia) obtém o banco e pode enviar e-mail em nome do ISP.
- **O que fiz:** `SMTP_API_KEY` agora aceita variável de ambiente, como as do banco, permitindo rotação sem editar código. Os valores antigos continuam como fallback, porque não sei se o ambiente de produção e os scripts externos definem essas variáveis; removê-los às cegas pode derrubar o painel.
- **A fazer:** rotacionar as duas credenciais, definir as variáveis no ambiente e então remover os literais.

### F8 — CSV gravado em arquivo fixo e compartilhado
`code/lib.php:125-150` · segurança · **alta** · confiança 80 · **corrigido**

- **Mecanismo:** todo export grava `EXPORT_DIR/chamados.csv` e depois faz `readfile` dele. Exports simultâneos sobrescrevem o arquivo um do outro. O arquivo permanece em `/var/www/painel/tmp`, possivelmente servido pelo servidor web sem autenticação (não tenho a configuração para confirmar). Se o diretório não for gravável, a função sai em silêncio e a resposta vem vazia.
- **Impacto:** download não autenticado da base de chamados. Com o filtro por dono (F4), a corrida ainda permitiria a um cliente receber o export de outra pessoa.
- **Correção:** escreve direto em `php://output`, sem arquivo intermediário. Ver o aviso de publicação no início.

### F9 — Fixação de sessão no login
`code/index.php:15-27` · segurança · **média** · confiança 92 · **corrigido**

- **Mecanismo:** não há `session_regenerate_id` nem `use_strict_mode`. Reproduzi: um `PHPSESSID` escolhido pelo cliente antes do login continuou válido depois dele, sem novo cookie.
- **Impacto:** quem conseguir plantar o cookie no navegador da vítima usa a sessão autenticada dela.
- **Correção:** `session_regenerate_id(true)` após autenticar e `session.use_strict_mode=1`.

### F10 — Aspas após barra invertida quebram o CSV
`code/lib.php:130-144` · bug · **média** · confiança 97 · **corrigido**

- **Mecanismo:** `fputcsv` usa por padrão `\` como escape e não duplica a aspa que vem depois dele. O título `x\",=1+1,"` se partiu em várias células: `=1+1` ficou isolada e o restante da linha foi engolido pela célula seguinte. No PHP 8.4, omitir o parâmetro também gera aviso de obsolescência, que pode sujar a saída e impedir os `header()`.
- **Impacto:** linhas corrompidas na exportação e na integração de faturamento; um título pode injetar células.
- **Correção:** escape `"\0"`, que desliga o mecanismo (aspas sempre duplicadas) e funciona também em PHP anterior ao 7.4. Nos dados de exemplo a saída é idêntica byte a byte. Campos com `\` podem mudar quanto a estar ou não entre aspas, sem mudar o valor lido.

### F11 — Injeção de fórmula em planilha
`code/lib.php:138-144` · segurança · **média** · confiança 80 · **corrigido**

- **Mecanismo:** o título vai cru para o CSV. Excel e LibreOffice podem interpretar como fórmula um valor que começa com `=`, `+`, `-`, `@`, tab ou CR.
- **Impacto:** quem controla um título (o cliente que abre o chamado) faz a planilha do gestor montar links de exfiltração ou fórmulas maliciosas.
- **Correção:** apóstrofo antes desses títulos. **Muda o valor da coluna `Titulo` apenas nesses casos**, inclusive para consumidores automáticos; um título legítimo como `- sem sinal` sairá como `'- sem sinal`. O `-` usado para chamado sem técnico não é afetado.

### F12 — Divisão por zero derruba a listagem
`code/lib.php:116` · bug · **média** · confiança 99 · **corrigido**

- **Mecanismo:** sem nenhum `minutos_resposta` preenchido, `$qtd` é 0 e `$soma / $qtd` lança `DivisionByZeroError` (reproduzido).
- **Impacto:** a página inicial quebra em instalação nova ou após arquivamento de chamados.
- **Correção:** retorna `0.0` quando não há respostas. A tela mostra "0 min"; a assinatura `float` não permite devolver `null`.

### F13 — Login sem limite de tentativas
`code/index.php:20-29` · segurança · **média** · confiança 85 · **não corrigido**

- **Mecanismo:** cada POST chama `autenticar` sem contagem, atraso ou registro.
- **Impacto:** força bruta e reuso de senhas vazadas sem qualquer atrito nem rastro.
- **Por que não mudei:** um contador confiável precisa de armazenamento novo ou de regra no servidor web/fail2ban, que é o lugar mais barato. Contar na sessão não adianta: basta descartar o cookie.

### F14 — Consulta N+1 do nome do técnico
`code/lib.php:88-91` (e `136-137`) · performance · **média** · confiança 98 · **corrigido**

- **Mecanismo:** `tecnicoNome` faz um `SELECT` por chamado, na listagem e no export.
- **Impacto:** o número de idas ao banco cresce linearmente com o histórico.
- **Correção:** `LEFT JOIN` em uma única consulta, preservando a chave `tecnico_nome` e o `-`. `tecnicoNome` foi mantida para eventuais chamadores externos.

### F15 — Parâmetro em formato de array causa erro fatal
`code/index.php:22,72-73` · bug · **baixa** · confiança 98 · **corrigido**

- **Mecanismo:** `busca[]=a` ou `login[]=a` passam um array a parâmetros `string` e lançam `TypeError`.
- **Impacto:** erro 500 ou, com `display_errors`, stack trace com caminhos, inclusive sem autenticação (login).
- **Correção:** `is_string` antes de usar; valor inválido é ignorado.

### F16 — Falha de conexão vaza stack trace
`code/index.php:9-12` · bug · **baixa** · confiança 90 · **corrigido**

- **Mecanismo:** desde o PHP 8.1 `new mysqli` lança exceção, e o teste de `connect_errno` nunca é alcançado.
- **Impacto:** com `display_errors`, a tela mostra usuário do banco e caminho do servidor.
- **Correção:** `try/catch` com a mesma mensagem genérica e `error_log`.

### F17 — Cookie de sessão sem atributos de proteção
`code/index.php:15` · segurança · **baixa** · confiança 60 · **corrigido**

- **Mecanismo:** o código não define `HttpOnly`, `SameSite` nem `Secure`; depende do `php.ini`, cujo padrão não liga os três.
- **Impacto:** com XSS o cookie pode ser lido; em HTTP ele trafega em claro.
- **Correção:** `HttpOnly` e `SameSite=Lax` sempre; `Secure` quando `$_SERVER['HTTPS']` indica TLS. Atrás de proxy que termina TLS, ligue `session.cookie_secure` no `php.ini`.

### F18 — Formulário de login sem token CSRF
`code/index.php:32-34` · segurança · **baixa** · confiança 55 · **não corrigido**

- **Mecanismo:** o POST de login é aceito de qualquer origem.
- **Impacto:** um site externo pode autenticar a vítima em uma conta do atacante. O dano é pequeno porque o painel não grava dados.
- **Por que não mudei:** exigir token quebraria qualquer script que faça login por POST direto para baixar o CSV.

### F19 — Média calculada trazendo todas as linhas
`code/lib.php:109-115` · performance · **baixa** · confiança 90 · **corrigido**

- **Mecanismo:** todas as linhas com resposta vêm para o PHP só para somar e contar, a cada abertura da listagem.
- **Impacto:** memória e tráfego proporcionais ao histórico.
- **Correção:** `SUM` e `COUNT` no banco, com a divisão no PHP para manter a mesma precisão (`AVG` arredondaria em 4 casas).

### F20 — Status desconhecido vira "Resolvido"
`code/lib.php:32-33` · bug · **baixa** · confiança 55 · **não corrigido**

- **Mecanismo:** o `else` final cobre 3 e qualquer outro valor; o schema não restringe `status`.
- **Impacto:** um dado inválido apareceria como resolvido e o chamado seria ignorado.
- **Por que não mudei:** o manifesto fixa os três rótulos e o relatório gerencial casa por texto; um quarto rótulo pode quebrá-lo. Melhor validar na escrita (restrição `CHECK` após auditar os dados).

### F21 — Listagem sem paginação e busca sem índice
`code/lib.php:80-84` · performance · **baixa** · confiança 65 · **não corrigido**

- **Mecanismo:** carrega todos os chamados, com a `descricao`, e `LIKE '%termo%'` não usa índice.
- **Impacto:** página cada vez mais lenta com o crescimento do histórico.
- **Por que não mudei:** paginar altera o que os consumidores de `listarChamados` e os usuários veem. Vale medir o volume real antes.

### F22 — `rotuloPrioridade` aninhada esconde a urgência sem resposta
`code/lib.php:40-59` · qualidade · **baixa** · confiança 50 · **não corrigido**

- **Mecanismo:** quatro níveis de `if`; a prioridade só é considerada quando há `minutos_resposta`. Um chamado crítico sem resposta (104 no seed) aparece como "Aguardando 1a resposta", igual a um de prioridade baixa.
- **Impacto:** o caso mais urgente não se destaca na listagem.
- **Por que não mudei:** os rótulos são saída observável e a regra pode ser intencional. Confirmar com o dono do produto.

## 3. Decisões: o que não mudei e por quê

Além dos achados marcados como não corrigidos (F6, F7, F13, F18, F20, F21, F22):

- **Cabeçalho do CSV com aspas.** O manifesto declara `ID,Titulo,Status,Tecnico,Aberto em`, mas a produção emite `ID,Titulo,Status,Tecnico,"Aberto em"`. Como CSV, os campos são os mesmos; mantive os bytes atuais, que é o que os consumidores recebem hoje. Se algum comparar a linha crua com o texto do manifesto, é o manifesto que está impreciso.
- **Concatenação em `verChamado` e `tecnicoNome`.** Os parâmetros são tipados como `int`, então não há injeção. Trocar por `prepare()` mudaria o tipo do retorno de `verChamado`.
- **Curingas `%` e `_` na busca.** Continuam funcionando como curingas, como antes. Não é injeção, e o filtro por dono é aplicado à parte.
- **Funções de `lib.php` sem filtro por usuário.** `listarChamados`, `verChamado` e `exportarCsv` seguem devolvendo tudo; a autorização fica em quem atende a requisição web. Um novo chamador web precisa usar as variantes `...Visiveis` ou checar o dono.
- **Média de SLA para clientes.** Continua global: é um indicador agregado e não exibe chamado algum. Com pouquíssimos chamados ele permite inferir tempos alheios; se isso importar, é decisão de produto.
- **Papel guardado na sessão.** Uma mudança de papel só vale no próximo login.
- **Sem rota de logout.** Seria funcionalidade nova.
- **`schema.sql`, `seed.sql` e a constante `EXPORT_DIR`.** Intocados; a constante pode ser usada por scripts externos.
