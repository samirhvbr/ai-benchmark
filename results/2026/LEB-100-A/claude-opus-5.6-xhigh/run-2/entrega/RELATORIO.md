# Relatório técnico: LEB-100-A

## Resumo

O painel funciona, mas não protegia os dados. Qualquer cliente logado via, abria e exportava os chamados de todos os outros, e pela busca conseguia ler os hashes de senha. A exportação CSV também se corrompia quando duas pessoas a usavam ao mesmo tempo.

São 24 achados: 18 corrigidos e 6 apenas reportados (F14, F20, F21, F22, F23, F24). Assinaturas, rotas, rótulos, HTML e formato do CSV foram mantidos. A única exceção no conteúdo do CSV são os textos que começam como fórmula, que ganham um apóstrofo (F12). Para técnicos, as páginas e o CSV do seed são idênticos byte a byte aos originais.

## Antes do deploy

1. **Defina `DB_PASS` e `SMTP_API_KEY` no ambiente**, inclusive no do cron, se a rotina noturna incluir `config.php`. Sem `DB_PASS`, o painel não conecta. No PHP-FPM, as variáveis precisam estar no pool (`env[DB_PASS] = ...`).
2. **Troque a senha do banco e a chave de SMTP.** As atuais estavam no código e devem ser consideradas vazadas.
3. **Rode `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`** e confirme que o usuário `painel` tem `UPDATE` em `usuarios`. Pode ser depois do deploy: até lá, o login continua com md5.
4. **Confira se algum script lê `usuarios.senha` diretamente** ou lê o arquivo `/var/www/painel/tmp/chamados.csv`. O primeiro deixará de reconhecer senhas migradas; o segundo não será mais gerado. Apague a cópia que ficou no servidor.
5. **Voltar à versão antiga tem custo:** depois do passo 3, quem já tiver feito login não entra mais no código antigo, que só conhece md5.

## Como verifiquei

Comparei o código original e o novo lado a lado, em PHP 8.4 e em um MariaDB 11.8 descartável com `schema.sql` e `seed.sql`. A comparação cobriu os quatro usuários, todas as rotas e o retorno das funções públicas, incluindo os tipos. Também repeti os ataques nas duas versões. **Não testei em MySQL 8**, que é o banco indicado no `schema.sql`, nem com os scripts externos, que não vieram no pacote.

## Achados

Em ordem de prioridade. As linhas são as do arquivo original.

### F1. Injeção de SQL no parâmetro busca

`code/lib.php:81-85` · segurança · severidade **crítica** · confiança **99** · corrigido

- **Mecanismo:** index.php:72-73 passa $_GET['busca'] sem tratamento a listarChamados(), que o concatena dentro de LIKE '%...%' e executa com $db->query(). Uma aspa simples encerra o literal, e o resto do termo vira SQL.
- **Impacto:** Qualquer usuário logado, inclusive cliente, lê qualquer tabela que o usuário do banco alcance, como logins e hashes de senha de todos.
- **O que fiz:** A busca virou parâmetro de consulta preparada em consultarChamados(). Os valores retornados continuam strings, como antes: a consulta preparada devolveria int nativo, e isso quebraria consumidores que comparam com ===.
- **Verificação:** Logado como `ana`, um `UNION SELECT` listou o hash dos quatro usuários na coluna Titulo. Com a correção, a mesma requisição devolve a tabela vazia.

### F2. Cliente abre o chamado de outro cliente pelo id (IDOR)

`code/index.php:53-58` · segurança · severidade **alta** · confiança **99** · corrigido

- **Mecanismo:** A rota ?ver=<id> chama verChamado(), que filtra só por id, e o HTML é montado sem comparar $c['usuario_id'] com $uid. As variáveis $uid e $papel são lidas nas linhas 38-39 e nunca usadas.
- **Impacto:** Trocando o número na URL, um cliente lê título, descrição e situação dos chamados de todos os outros. Viola a regra de visibilidade do manifesto.
- **O que fiz:** index.php confere o dono depois de carregar o chamado. A resposta para "não é seu" é a mesma de "não existe", para não confirmar ids alheios. verChamado() não mudou, porque scripts externos a usam sem usuário logado.
- **Verificação:** Antes, `bruno` abria o chamado 101, de `ana`. Agora recebe "Chamado nao encontrado."; técnicos continuam abrindo todos.

### F3. Listagem mostra a clientes os chamados de todos

`code/index.php:73` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** listarChamados($db, $busca) não recebe o usuário, e index.php imprime todas as linhas sem olhar $papel nem $uid.
- **Impacto:** Ao entrar, todo cliente vê id, título, status e técnico dos chamados dos demais, sem precisar de ataque algum.
- **O que fiz:** index.php usa listarChamadosDe(), que filtra por usuario_id no SQL quando o papel não é 'tecnico'. listarChamados() mantém a assinatura e devolve todos, como os consumidores externos esperam.
- **Verificação:** Antes, `ana` via os 5 chamados do seed. Agora vê 101, 102 e 105, e `bruno` vê 103 e 104.

### F4. Exportação CSV entrega a clientes os chamados de todos

`code/index.php:44-47` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** A rota ?export=csv só exige sessão, e exportarCsv() faz SELECT * FROM chamados sem filtro de dono. O link aparece na listagem de qualquer usuário.
- **Impacto:** Um clique baixa a base inteira de chamados. Corrigir só a tela deixaria este caminho aberto.
- **O que fiz:** A rota chama exportarCsvDe() com o dono visível. exportarCsv($db) continua exportando tudo, para a rotina noturna.
- **Verificação:** CSV de `ana`: 101, 102 e 105. CSV de técnico: idêntico byte a byte ao original.

### F5. XSS refletido no termo de busca

`code/index.php:79-82` · segurança · severidade **alta** · confiança **99** · corrigido

- **Mecanismo:** $busca é impresso sem escape em dois pontos: dentro de value="..." (linha 79) e no texto "Resultados para:" (linha 82). Título e técnico já eram escapados; só a busca ficou de fora.
- **Impacto:** Um link para index.php?busca=... executa JavaScript na sessão de quem clicar. Se a vítima for técnico, o script lê todos os chamados. O cookie não tinha HttpOnly e também podia ser roubado.
- **O que fiz:** htmlspecialchars(..., ENT_QUOTES) nos dois pontos.
- **Verificação:** `"><script>alert(1)</script>` saía intacto na página. Agora sai como texto.

### F6. Senhas guardadas como md5 sem sal

`code/lib.php:15-17` · segurança · severidade **alta** · confiança **97** · corrigido

- **Mecanismo:** autenticar() compara md5($senha) com a coluna, e schema.sql:7 fixa CHAR(32). Sem sal, senhas iguais geram hashes iguais (ana e bruno têm o mesmo valor), e md5 é rápido o bastante para quebra por dicionário.
- **Impacto:** Quem obtiver a tabela, por exemplo pela injeção F1, recupera em pouco tempo as senhas fracas e as reutilizadas.
- **O que fiz:** autenticar() confere password_hash() e ainda aceita md5; no primeiro login válido, troca o hash. A coluna passa a VARCHAR(255) em schema.sql. Se o ALTER TABLE ainda não rodou, ou se o usuário do banco não tem UPDATE, o login segue funcionando com md5. As recusas custam uma operação bcrypt, para o tempo de resposta não revelar quais logins existem.
- **Verificação:** Testado com a coluna nova, com CHAR(32) e com usuário do banco só com SELECT. O hash md5 não é aceito como senha.

### F7. Senha de produção e chave de SMTP no código-fonte

`code/config.php:12-15` · segurança · severidade **alta** · confiança **96** · corrigido

- **Mecanismo:** DB_PASS tem a senha de produção como fallback de getenv(), e SMTP_API_KEY é um literal, sem opção de vir do ambiente. Quem tem cópia do código, backup ou este pacote tem os dois segredos.
- **Impacto:** Acesso ao banco, se ele for alcançável, e envio de e-mail em nome do ISP.
- **O que fiz:** Os dois valores vêm só do ambiente, e a falta de qualquer um vai para o log. Isso não anula o vazamento: os dois segredos precisam ser trocados. Exige configurar o ambiente antes do deploy (ver "Antes do deploy").
- **Verificação:** Sem `DB_PASS`, o painel responde 503 e o log diz qual variável falta.

### F8. Exportações simultâneas se corrompem no mesmo arquivo

`code/lib.php:125-150` · bug · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** Todas as requisições gravam em EXPORT_DIR/chamados.csv, um nome fixo. fopen(..., 'w') de uma trunca o arquivo que outra ainda escreve ou está prestes a ler com readfile(), sem trava. Além disso, a última exportação fica em disco sob /var/www; se esse diretório for servido pelo servidor web, o arquivo pode ser baixado sem login. Isso eu não pude verificar.
- **Impacto:** CSV com bytes NUL e linhas faltando, sem erro algum, justamente no arquivo que alimenta outras rotinas. Com a filtragem por cliente, o arquivo comum ainda entregaria dados de um cliente a outro.
- **O que fiz:** O CSV vai direto para php://output, e nenhum arquivo é criado.
- **Verificação:** Com 5.005 chamados e 6 processos em paralelo, 120 de 150 exportações saíram erradas; uma amostra tinha 6.500 NULs e 100 linhas a menos. Com a correção, 150 de 150 saíram iguais.

### F9. Painel cai quando nenhum chamado tem tempo de resposta

`code/lib.php:116` · bug · severidade **média** · confiança **99** · corrigido

- **Mecanismo:** mediaResposta() faz $soma / $qtd sem tratar $qtd == 0. No PHP 8 isso lança DivisionByZeroError, e index.php:74 a chama antes de imprimir a listagem.
- **Impacto:** Em base nova, ou sem nenhum chamado respondido, a listagem responde 500 para todos os usuários.
- **O que fiz:** Devolve 0.0 quando não há dados, porque a assinatura exige float.
- **Verificação:** Com `minutos_resposta` todo nulo, antes 500; agora a página abre com "0 min".

### F10. Fixação de sessão no login

`code/index.php:24-27` · segurança · severidade **média** · confiança **97** · corrigido

- **Mecanismo:** O login grava uid e papel na sessão existente sem session_regenerate_id(). Com session.use_strict_mode desligado (o padrão do PHP), o servidor aceita um PHPSESSID escolhido por terceiros.
- **Impacto:** Quem conseguir plantar um cookie no navegador da vítima passa a usar a sessão dela depois do login.
- **O que fiz:** session_regenerate_id(true) após autenticar e session.use_strict_mode ligado.
- **Verificação:** Antes, um id inventado por mim ficou logado depois do login. Agora o login emite outro id, e o plantado cai na tela de entrada.

### F11. Uma consulta extra por chamado para obter o técnico (N+1)

`code/lib.php:89` · performance · severidade **média** · confiança **99** · corrigido

- **Mecanismo:** listarChamados() (linha 89) e exportarCsv() (linha 137) chamam tecnicoNome() dentro do laço, e cada chamada faz um SELECT em usuarios. São N+1 consultas por página ou exportação.
- **Impacto:** O tempo cresce com o número de chamados e com a latência até o banco.
- **O que fiz:** LEFT JOIN com usuarios em uma única consulta; '-' continua sendo o valor para chamado sem técnico.
- **Verificação:** Exportar 5 mil chamados caiu de 3,4 s para 0,3 s (uma medição de cada, com banco local).

### F12. Título do chamado pode virar fórmula na planilha

`code/lib.php:138-144` · segurança · severidade **média** · confiança **80** · corrigido

- **Mecanismo:** O título é texto livre e vai cru para o CSV. Se começar com =, +, - ou @, o Excel e o LibreOffice o interpretam como fórmula ao abrir o arquivo.
- **Impacto:** Um cliente abre um chamado com =HYPERLINK(...) no título, e a fórmula roda na planilha do funcionário que exportar.
- **O que fiz:** Título e nome do técnico iniciados por =, +, -, @, tab ou CR ganham um apóstrofo. O '-' de "sem técnico" passa intacto. Efeito colateral: esses títulos chegam com o apóstrofo também a quem lê o CSV por programa.
- **Verificação:** `=HYPERLINK("http://x")` sai como `'=HYPERLINK("http://x")`. Não abri o arquivo no Excel.

### F13. Cookie de sessão sem HttpOnly, SameSite e Secure

`code/index.php:15` · segurança · severidade **média** · confiança **88** · corrigido

- **Mecanismo:** session_start() roda sem configurar o cookie, e os padrões do PHP deixam os três atributos desligados. Um php.ini de produção que os ligue anularia o problema; não tive acesso a ele.
- **Impacto:** Qualquer XSS lê o cookie de sessão, e ele pode trafegar por HTTP sem cifra.
- **O que fiz:** HttpOnly e SameSite=Lax sempre; Secure quando a requisição chega por HTTPS. Usei Lax, e não Strict, para links e favoritos externos continuarem abrindo logados. Atrás de proxy que termina o TLS, o PHP não vê HTTPS, e Secure precisa ser ligado no php.ini.
- **Verificação:** O cookie agora sai com `HttpOnly; SameSite=Lax`. Não testei sob HTTPS.

### F14. Login aceita tentativas ilimitadas e não registra falhas

`code/index.php:21-29` · segurança · severidade **média** · confiança **85** · não corrigido

- **Mecanismo:** Cada POST com login chama autenticar() sem contador, atraso, bloqueio ou log de recusa.
- **Impacto:** Permite testar senhas em massa sem que ninguém perceba. O bcrypt encarece cada tentativa, mas não limita a quantidade.
- **Decisão:** Não corrigido. Limitar exige guardar contadores (tabela nova ou cache) e decidir a política de bloqueio, que, mal feita, permite trancar a conta de terceiros. Sugiro limitar por IP e login no servidor web ou no fail2ban.

### F15. Falha de conexão ao banco não é tratada no PHP 8.1+

`code/index.php:9-12` · bug · severidade **baixa** · confiança **93** · corrigido

- **Mecanismo:** Desde o PHP 8.1, new mysqli() lança mysqli_sql_exception por padrão, então o teste de $db->connect_errno nunca é alcançado.
- **Impacto:** Em vez da mensagem prevista, o usuário recebe erro 500 ou, com display_errors ligado, o usuário do banco e os caminhos do servidor.
- **O que fiz:** try/catch com a mesma mensagem ao usuário, detalhe só no log e status 503.
- **Verificação:** Reproduzido com senha errada no PHP 8.4.

### F16. Parâmetro enviado como array derruba a página

`code/index.php:72-73` · bug · severidade **baixa** · confiança **98** · corrigido

- **Mecanismo:** ?busca[]=x faz $_GET['busca'] ser array, e listarChamados() exige string: TypeError. O mesmo ocorre com login[] e senha[] na linha 22, sem precisar de login.
- **Impacto:** Erro 500 e ruído no log, provocados por qualquer visitante.
- **O que fiz:** is_string() antes do uso: busca inválida vira busca vazia, e login inválido volta ao formulário.
- **Verificação:** Os casos `busca[]` e `login[]` davam 500 e agora dão 200; `senha[]` foi testado só no código novo.

### F17. Exportação que falha devolve arquivo vazio sem erro

`code/lib.php:127-135` · bug · severidade **baixa** · confiança **93** · corrigido

- **Mecanismo:** Se fopen() falha (diretório ausente ou sem permissão), a função retorna sem escrever nada, e index.php:46 encerra com status 200. O retorno da linha 134 ainda deixa o arquivo aberto.
- **Impacto:** O usuário ou a rotina noturna recebe zero bytes e não sabe que houve falha.
- **O que fiz:** Não há mais arquivo para falhar, e a consulta roda antes dos headers: no PHP 8.1+ um erro de SQL aparece como erro, e não como CSV vazio.
- **Verificação:** Com o diretório ausente, o original devolveu 0 byte.

### F18. Média de SLA calculada linha a linha no PHP

`code/lib.php:109-115` · performance · severidade **baixa** · confiança **92** · corrigido

- **Mecanismo:** mediaResposta() traz minutos_resposta de todos os chamados respondidos para somar em um laço, a cada abertura da listagem.
- **Impacto:** Tráfego e memória crescem com o histórico para produzir um único número.
- **O que fiz:** SUM e COUNT no banco, com a divisão no PHP. Não usei AVG() porque ele arredonda para 4 casas e mudaria o valor devolvido.
- **Verificação:** Mesmo float do original com o seed.

### F19. fputcsv() sem o parâmetro $escape emite aviso no PHP 8.4

`code/lib.php:130-138` · qualidade · severidade **baixa** · confiança **90** · corrigido

- **Mecanismo:** O PHP 8.4 avisa que o padrão de $escape vai mudar. As chamadas das linhas 130 e 138 dependem dele.
- **Impacto:** Com display_errors e E_DEPRECATED ligados, o aviso sai antes do CSV. Quando o padrão mudar, o formato mudará junto, sem ninguém ter mexido no código.
- **O que fiz:** Parâmetros explícitos com os valores atuais, o que congela o formato.
- **Verificação:** Aviso visto no original e ausente no código novo, com `error_reporting=-1`.

### F20. Listagem sem paginação e busca sem índice

`code/lib.php:80-85` · performance · severidade **baixa** · confiança **75** · não corrigido

- **Mecanismo:** A consulta não tem LIMIT e traz todas as colunas, inclusive descricao, que a tela não usa. LIKE '%termo%' começa com curinga e não aproveita índice.
- **Impacto:** A página do técnico cresce sem limite com o histórico.
- **Decisão:** Não corrigido. Paginar esconderia chamados de quem hoje vê todos na mesma página, e as colunas fazem parte do retorno de listarChamados(). Para clientes, o filtro por usuario_id já usa idx_usuario.

### F21. Status desconhecido aparece como Resolvido

`code/lib.php:32-34` · bug · severidade **baixa** · confiança **55** · não corrigido

- **Mecanismo:** O else final de formatarStatus() cobre qualquer valor além de 1 e 2, e a coluna TINYINT não tem CHECK. Um 0 ou um 4 vira "Resolvido".
- **Impacto:** Um chamado com status inválido sumiria das pendências e contaria como resolvido no relatório gerencial. Só ocorre se algum script gravar valor fora de 1 a 3; no seed não há nenhum.
- **Decisão:** Não corrigido. O manifesto fixa os três rótulos, e o relatório gerencial compara esses textos. Sugiro conferir SELECT status, COUNT(*) FROM chamados GROUP BY status e, se estiver limpo, criar um CHECK na coluna.

### F22. Chamado crítico sem resposta não se destaca

`code/lib.php:42-58` · qualidade · severidade **baixa** · confiança **50** · não corrigido

- **Mecanismo:** Em rotuloPrioridade(), $minutos null cai em "Aguardando 1a resposta" sem olhar a prioridade, e prioridade 4 dentro do prazo recebe o mesmo "Alto" da 3. Os ifs aninhados e os números soltos (3, 4, 30) escondem essas duas regras.
- **Impacto:** O chamado 104 do seed, crítico e sem resposta, aparece igual ao 103, de prioridade baixa. Pode ser intencional.
- **Decisão:** Não corrigido. É regra de negócio e o texto é público; a decisão cabe a quem usa o painel.

### F23. Sem logout, e papel congelado na sessão

`code/index.php:25` · segurança · severidade **baixa** · confiança **70** · não corrigido

- **Mecanismo:** Não há rota que destrua a sessão, e $_SESSION['papel'] só é lido do banco no login.
- **Impacto:** Em computador compartilhado, a sessão fica aberta. Um técnico rebaixado ou removido mantém o acesso até a sessão expirar.
- **Decisão:** Não corrigido. O logout é uma rota nova, fora do manifesto; reler o papel acrescenta uma consulta por requisição. As duas mudanças são pequenas e podem ser feitas se vocês quiserem.

### F24. index.php mistura autenticação, rotas e HTML

`code/index.php:17-97` · arquitetura · severidade **baixa** · confiança **75** · não corrigido

- **Mecanismo:** Login, autorização, rotas e HTML ficam no mesmo script, sem um ponto único por onde passe a regra de visibilidade. Por isso ela faltou nas três rotas ao mesmo tempo (F2, F3 e F4).
- **Impacto:** Uma rota nova pode nascer sem o filtro. Também não há testes automatizados no pacote.
- **Decisão:** Parcial, por isso marcado como não corrigido: a regra agora está em um só lugar, donoVisivel(), mas cada rota ainda precisa usá-la. Não separei o arquivo em camadas, porque seria reescrita.

## Decisões: o que não mudei

- **Assinaturas e comportamento das funções públicas de lib.php.** Scripts externos as chamam sem usuário logado. Embutir nelas o filtro de visibilidade esconderia chamados da rotina noturna; por isso o filtro está em funções novas (listarChamadosDe, exportarCsvDe).
- **Aspas em "Aberto em" no cabeçalho do CSV.** O manifesto mostra o cabeçalho sem aspas, mas o fputcsv() sempre emitiu "Aberto em" entre aspas, por causa do espaço. Qualquer leitor de CSV lê o mesmo nome; mantive os bytes que os consumidores recebem hoje.
- **Curingas % e _ na busca.** Continuam valendo como curinga, como hoje. Não há risco com a consulta preparada, e favoritos externos podem depender disso.
- **Tempo médio de resposta visível a clientes.** É um indicador geral, sem dados de chamado algum, e mediaResposta($db) não recebe usuário. Se não deve ser público, basta ocultá-lo em index.php.
- **Rótulos de status e de prioridade.** São contrato de valor ou regra de negócio; ver F21 e F22.
- **Consultas com id concatenado em verChamado() e tecnicoNome().** Não são injetáveis: os parâmetros são declarados int. Trocar por consulta preparada mudaria os tipos do retorno de verChamado() sem ganho.
- **Função tecnicoNome() e constante EXPORT_DIR.** O painel não as usa mais, mas scripts que incluam lib.php ou config.php podem usar.
- **Limite de tentativas de login, logout e paginação.** Exigem infraestrutura, rota nova ou mudança visível no que o usuário vê; ver F14, F20 e F23.
- **Status 200 em "Chamado nao encontrado.".** 404 seria mais correto, mas o status atual pode ser verificado por integrações e não causa dano.
- **mysqli, estrutura de arquivos e seed.sql.** Restrições da tarefa. O seed segue com MD5(), o que também exercita a migração de senhas.
