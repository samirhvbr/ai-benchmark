# Relatório técnico: LEB-100-A, Painel de Chamados (NetX ISP)

## 1. Resumo

O painel funciona, mas não protege os dados dos clientes. Qualquer cliente logado conseguia ler os chamados de todos os outros por três caminhos e extrair o banco inteiro, com os hashes de senha, pelo campo de busca. Também havia credenciais de produção no código e uma exportação CSV que se corrompe quando duas pessoas a usam ao mesmo tempo.

Encontrei 24 problemas e corrigi 20. Os outros 4 (F20 a F23) estão reportados com o motivo; F21 foi corrigido em parte. As funções, rotas e formatos do `manifest.md` foram preservados.

### Antes de publicar

1. **Defina `DB_PASS` e `SMTP_API_KEY` no ambiente.** Sem `DB_PASS`, o painel responde 503. Sem `SMTP_API_KEY`, a constante fica vazia e quem envia e-mail falha. Vale para o servidor web (no PHP-FPM, `env[...]` no pool) e para o cron dos scripts que incluem `config.php`.
2. **Troque as duas credenciais.** As antigas devem ser consideradas vazadas.
3. **Apague `/var/www/painel/tmp/chamados.csv`** e confirme que nenhum script lê esse arquivo, porque ele deixa de ser atualizado.
4. **Confirme PHP 7.4 ou superior.** O pacote não informa a versão de produção.
5. **Migração das senhas, quando quiser ativá-la:** execute `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;` e dê ao usuário do painel permissão de `UPDATE` em `usuarios`. Até lá, o login segue com md5. Depois que um usuário migra, a versão antiga do código não o autentica mais, nem qualquer outro sistema que compare md5 direto na tabela. Faça isso só quando não pretender mais voltar a versão.

### Como verifiquei

Executei o código original e o alterado lado a lado, em PHP 8.4 e MariaDB 11.8 descartável, com o schema e o seed do pacote.

- **Compatibilidade:** as funções públicas, chamadas com os mesmos argumentos, devolveram saída idêntica, tipos incluídos, tanto com a coluna de senha antiga quanto com a nova. Para técnicos, o HTML e o CSV do seed não mudaram.
- **Falhas:** onde o texto diz que reproduzi, a falha ocorreu no original e deixou de ocorrer no código corrigido.
- **Não testado:** MySQL 8 (o banco declarado no schema), Apache ou PHP-FPM, e os scripts externos, que não vieram no pacote.

## 2. Achados

Em ordem de prioridade. As linhas são as do arquivo original.

### F1. SQL injection na busca por título

`code/lib.php:81-85` · segurança · severidade **crítica** · confiança **100** · corrigido

- **Mecanismo:** `listarChamados()` concatena `$busca` dentro de `LIKE '%...%'`, e o valor chega cru de `$_GET['busca']` (`index.php:72-73`). Uma aspa simples fecha o literal e o resto vira SQL.
- **Impacto:** Qualquer cliente logado lê o banco inteiro. Reproduzi com `zz' UNION SELECT id,1,NULL,CONCAT(login,':',senha),... FROM usuarios -- `: a tabela HTML listou login e hash dos quatro usuários, inclusive técnicos. Sem má-fé também quebra: buscar `d'agua` dava HTTP 500.
- **O que fiz:** O termo agora é parâmetro de prepared statement. Como `prepare()` devolve inteiros nativos e `query()` devolvia strings, converto os valores de volta para string e o retorno fica idêntico ao original, tipos incluídos.

### F2. Cliente vê o detalhe de chamados de outros clientes (IDOR)

`code/index.php:52-58` · segurança · severidade **alta** · confiança **99** · corrigido

- **Mecanismo:** A rota `?ver=<id>` chama `verChamado()` com o id da URL e imprime o resultado. `$uid` e `$papel` são lidos da sessão nas linhas 38-39, mas nunca comparados com `usuario_id`.
- **Impacto:** Basta trocar o número na URL. Logado como `ana`, abri o chamado 104, de `bruno`, com a descrição sobre cobrança no cartão. Viola a regra de visibilidade do manifesto.
- **O que fiz:** A rota confere o dono quando o usuário não é técnico. Chamado alheio recebe a mesma resposta de id inexistente, para não revelar quais ids existem. A assinatura de `verChamado()` não mudou.

### F3. Listagem e busca mostram a clientes os chamados de todos

`code/index.php:73` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** `listarChamados($db, $busca)` não recebe o usuário e a consulta não filtra por `usuario_id`; a página imprime tudo o que volta.
- **Impacto:** Todo cliente vê id, título, status e técnico dos chamados dos demais logo ao entrar. `ana` via os cinco chamados do seed, sendo dois de `bruno`.
- **O que fiz:** A página usa a nova função interna `listarChamadosDe()`, que filtra pelo dono no SQL. `listarChamados()` continua devolvendo tudo, porque a rotina noturna e o relatório gerencial dependem disso.

### F4. Exportação CSV entrega a base inteira a qualquer cliente

`code/index.php:44-47` · segurança · severidade **alta** · confiança **97** · corrigido

- **Mecanismo:** A rota `?export=csv` só exige sessão e chama `exportarCsv()`, que seleciona todos os chamados sem olhar o papel.
- **Impacto:** Um cliente baixa de uma vez os chamados de todos os clientes. Reproduzido com `ana`. Corrigir só a listagem deixaria este caminho aberto.
- **O que fiz:** A rota usa `exportarCsvDe()`, restrita ao dono: o cliente continua podendo exportar, mas só os próprios chamados. `exportarCsv($db)` segue exportando tudo para os scripts externos.

### F5. XSS refletido no termo de busca

`code/index.php:79-83` · segurança · severidade **alta** · confiança **100** · corrigido

- **Mecanismo:** `$busca` é impresso sem escape em dois pontos: no atributo `value` (linha 79) e no parágrafo "Resultados para" (linha 82). Os outros campos da página passam por `htmlspecialchars`; esses dois não.
- **Impacto:** Um link `index.php?busca="><script>...` executa JavaScript na sessão de quem clicar. Se for um técnico, o script lê todos os chamados. Como o cookie não era HttpOnly (F13), dava também para roubar a sessão.
- **O que fiz:** `htmlspecialchars()` nos dois pontos.

### F6. Senha do banco e chave SMTP de produção no código-fonte

`code/config.php:11-15` · segurança · severidade **alta** · confiança **95** · corrigido

- **Mecanismo:** `DB_PASS` tem a senha real como fallback do `getenv()`, e o próprio comentário diz que é a de produção. `SMTP_API_KEY` é literal, sem opção de ambiente.
- **Impacto:** Quem tiver acesso ao código, a um backup ou a este pacote tem acesso ao banco e pode enviar e-mail em nome do ISP. O fallback ainda esconde ambientes mal configurados, que se conectam com a credencial de produção.
- **O que fiz:** As duas passam a vir só do ambiente; os nomes das constantes foram mantidos. **Exige ação no deploy** e rotação das credenciais, porque removê-las do código não desfaz a exposição.

### F7. Senhas guardadas em MD5 sem salt

`code/lib.php:15-17` · segurança · severidade **alta** · confiança **97** · corrigido

- **Mecanismo:** `autenticar()` compara `md5($senha)` com a coluna `CHAR(32)` (`schema.sql:7`). MD5 é rápido de testar por força bruta e, sem salt, senhas iguais geram hashes iguais: no seed, `ana` e `bruno` têm o mesmo hash.
- **Impacto:** Junto com F1, o vazamento de hashes vira vazamento de senhas: valores comuns saem por consulta a tabelas prontas.
- **O que fiz:** `autenticar()` aceita md5 e `password_hash()`, e troca o md5 no primeiro login bem-sucedido. A troca só ocorre se a coluna já tiver 255 caracteres, pois em `CHAR(32)` o hash seria truncado e trancaria o usuário. `schema.sql` já cria a coluna larga; bases existentes precisam do `ALTER TABLE` indicado lá. Toda falha de login gasta o mesmo tempo, para que a mudança não permita descobrir quais logins existem.

### F8. Fixação de sessão no login

`code/index.php:23-27` · segurança · severidade **média** · confiança **96** · corrigido

- **Mecanismo:** Depois de autenticar, o código grava `uid` na sessão atual sem trocar o identificador. Além disso, o PHP aceita um id inventado no cookie (`session.use_strict_mode` vem desligado).
- **Impacto:** Quem conseguir plantar um `PHPSESSID` no navegador da vítima passa a usar a conta dela após o login. Reproduzi com id forjado e com id legítimo obtido antes do login.
- **O que fiz:** `session_regenerate_id(true)` no login e `use_strict_mode` ligado.

### F9. Painel cai quando nenhum chamado foi respondido

`code/lib.php:110-116` · bug · severidade **média** · confiança **100** · corrigido

- **Mecanismo:** `mediaResposta()` divide por `$qtd`, que fica em 0 quando todos os `minutos_resposta` são NULL ou a tabela está vazia. No PHP 8 isso lança `DivisionByZeroError`.
- **Impacto:** A listagem inteira responde HTTP 500, não só o indicador. Atinge instalações novas ou bases recém-limpas, e também qualquer script que chame a função.
- **O que fiz:** Sem respostas, devolve `0.0`, o que respeita o retorno `float` do contrato.

### F10. Exportações simultâneas corrompem o CSV

`code/lib.php:125-150` · bug · severidade **média** · confiança **98** · corrigido

- **Mecanismo:** Toda exportação escreve no mesmo `chamados.csv`, aberto com `'w'`, e depois o relê com `readfile()`. Se B trunca o arquivo enquanto A escreve, A continua na posição em que estava e deixa um buraco de bytes NUL entre os dois pontos de escrita.
- **Impacto:** O usuário recebe HTTP 200 com um arquivo danificado e do tamanho certo. Em 64 exportações sobrepostas com cerca de 3.500 chamados, 5 vieram corrompidas, com até 103 KB de NUL.
- **O que fiz:** O CSV é escrito direto em `php://output`, sem arquivo intermediário. Repetindo o teste, as 64 saíram idênticas.

### F11. Cópia de todos os chamados fica em disco após cada exportação

`code/config.php:18` · segurança · severidade **média** · confiança **70** · corrigido

- **Mecanismo:** `EXPORT_DIR` é `/var/www/painel/tmp`, e `exportarCsv()` nunca apaga o arquivo que grava lá. O caminho sugere um diretório dentro da raiz web.
- **Impacto:** Se a raiz for `/var/www/painel`, `/tmp/chamados.csv` é baixável sem login. A confiança é menor porque não tenho a configuração do servidor web; a permanência do arquivo em disco é certa.
- **O que fiz:** O painel não grava mais em disco. A constante foi mantida para scripts externos. **O arquivo que já existe em produção precisa ser apagado à mão.**

### F12. Título de chamado vira fórmula ao abrir o CSV na planilha

`code/lib.php:138-144` · segurança · severidade **média** · confiança **85** · corrigido

- **Mecanismo:** `titulo` é texto do cliente e vai cru para o CSV. Excel e LibreOffice interpretam como fórmula células que começam com `=`, `+`, `-` ou `@`; as aspas do CSV não impedem isso.
- **Impacto:** Um título como `=HYPERLINK("http://...")` age na máquina do técnico que abrir a exportação. Confirmei que o valor sai intacto no arquivo; não testei a execução numa planilha.
- **O que fiz:** Título e nome do técnico recebem um apóstrofo quando começam com esses caracteres. Efeito colateral: um título legítimo como `-20dB de sinal` sai como `'-20dB de sinal`. O `-` de chamado sem técnico não muda.

### F13. Cookie de sessão sem HttpOnly, SameSite e Secure

`code/index.php:15` · segurança · severidade **baixa** · confiança **90** · corrigido

- **Mecanismo:** `session_start()` usa os padrões do PHP, que não ligam nenhum dos três atributos. O cabeçalho original era só `PHPSESSID=...; path=/`.
- **Impacto:** Amplia o dano de um XSS como F5, porque o JavaScript consegue ler o cookie, e permite que ele trafegue em HTTP claro.
- **O que fiz:** `HttpOnly` e `SameSite=Lax` sempre; `Secure` quando o PHP percebe HTTPS. Links e favoritos externos continuam funcionando com `Lax`.

### F14. Título com barra e aspas desalinha as colunas do CSV

`code/lib.php:130-144` · bug · severidade **média** · confiança **95** · corrigido

- **Mecanismo:** `fputcsv()` é chamado sem o parâmetro de escape, cujo padrão é a barra invertida: em `\"` a aspa não é duplicada, e um leitor RFC 4180 entende que o campo acabou ali.
- **Impacto:** Um cliente pode forjar colunas. O título `x\",=1+1,"z` gerou 7 campos em vez de 5, deslocando Status e Técnico e contornando a proteção de F12. No PHP 8.4, omitir o parâmetro também gera avisos de depreciação.
- **O que fiz:** Escape vazio explícito, o que duplica sempre as aspas. Com os dados do seed, a saída é idêntica byte a byte à original. Requer PHP 7.4+.

### F15. Uma consulta extra por chamado na listagem e no export (N+1)

`code/lib.php:89` · performance · severidade **média** · confiança **100** · corrigido

- **Mecanismo:** `tecnicoNome()` faz um SELECT por linha, chamado dentro do laço da listagem (linha 89) e do export (linha 137).
- **Impacto:** O custo cresce com a base: com cerca de 500 chamados, medi 511 consultas por página e 510 por export. O tempo da listagem foi de 0,37 s.
- **O que fiz:** `LEFT JOIN` nas duas consultas: 3 e 2 consultas no total, e cerca de 0,03 s na listagem. O export também deixou de buscar `descricao`, que não usava. `tecnicoNome()` foi mantida para scripts externos.

### F16. Falha ao gravar o CSV vira download vazio com HTTP 200

`code/lib.php:127-135` · bug · severidade **baixa** · confiança **95** · corrigido

- **Mecanismo:** Se `fopen()` falha, por diretório ausente ou sem permissão, a função apenas retorna. O mesmo vale para erro na consulta, caso em que o arquivo ainda fica aberto.
- **Impacto:** O usuário vê uma página em branco, e a rotina noturna conclui sem erro e sem dados. Reproduzido: 200 com 0 bytes.
- **O que fiz:** A dependência do diretório acabou. A consulta roda antes dos cabeçalhos, e um erro nela é registrado no log.

### F17. Tratamento de falha de conexão nunca é executado

`code/index.php:9-12` · bug · severidade **baixa** · confiança **92** · corrigido

- **Mecanismo:** Desde o PHP 8.1, `new mysqli` lança exceção em vez de preencher `connect_errno`. O `if` da linha 10 não é alcançado e a exceção fica sem tratamento.
- **Impacto:** Com o banco fora, o usuário recebe um 500 em branco no lugar da mensagem prevista. Com `display_errors` ligado, a página exporia host, usuário e caminhos.
- **O que fiz:** `try/catch` em volta da conexão, com detalhe no log, a mensagem original na tela e HTTP 503. O modo de erro do mysqli agora é explícito.

### F18. Média calculada trazendo todas as linhas para o PHP

`code/lib.php:109-115` · performance · severidade **baixa** · confiança **90** · corrigido

- **Mecanismo:** `mediaResposta()` busca uma linha por chamado respondido e soma em PHP, a cada abertura da listagem.
- **Impacto:** Tráfego e memória crescem com o histórico para produzir um único número.
- **O que fiz:** `SUM` e `COUNT` no banco. Evitei `AVG()` porque ele arredonda para 4 casas e mudaria o valor devolvido (25.6667 em vez de 25.666666666666668).

### F19. Parâmetro enviado como array derruba a página

`code/index.php:72-73` · bug · severidade **baixa** · confiança **96** · corrigido

- **Mecanismo:** `?busca[]=x` faz o PHP entregar um array a um parâmetro `string`, o que lança `TypeError`. O mesmo ocorre com `login[]` na linha 22, antes da autenticação.
- **Impacto:** HTTP 500 e ruído no log, provocáveis por qualquer visitante. Não há vazamento de dados.
- **O que fiz:** Busca que não é texto é tratada como vazia; login que não é texto volta ao formulário.

### F20. Login sem limite de tentativas

`code/index.php:20-29` · segurança · severidade **média** · confiança **85** · não corrigido

- **Mecanismo:** Cada POST chama `autenticar()` diretamente. Não há contador, espera, bloqueio nem registro das falhas.
- **Impacto:** Permite testar senhas em série sem deixar rastro no aplicativo: 30 tentativas seguidas foram todas processadas. Senhas como as do seed cairiam rápido.
- **Decisão:** Não corrigi. Um limite sério precisa de estado por conta e IP (tabela nova ou regra no servidor web) e de uma política contra bloqueio malicioso de contas. Recomendo começar por rate limit no servidor web. O hash mais lento de F7 reduz o ritmo por conexão, mas não substitui isso.

### F21. Regra de visibilidade não existia em lugar nenhum do código

`code/index.php:38-73` · arquitetura · severidade **média** · confiança **85** · corrigido em parte

- **Mecanismo:** `index.php` mistura login, rotas, consulta e HTML, e as funções de `lib.php` não sabem quem está pedindo. Cada rota teria de lembrar da regra, e nenhuma lembrou: `$papel` era lido e nunca usado.
- **Impacto:** É a causa comum de F2, F3 e F4. Uma rota nova repetiria o erro.
- **O que fiz:** Correção parcial: a regra agora está em `donoVisivel()`, usada pelas três rotas, e qualquer papel que não seja `tecnico` fica restrito. Não separei rotas e HTML em camadas, porque seria reescrita. Por isso `corrigido` está como `false`.

### F22. Status desconhecido aparece como "Resolvido"

`code/lib.php:32-34` · bug · severidade **baixa** · confiança **65** · não corrigido

- **Mecanismo:** O `else` final de `formatarStatus()` captura qualquer valor diferente de 1 e 2, e a coluna `TINYINT` não tem restrição: 0 ou 4 são aceitos.
- **Impacto:** Um chamado com status inválido parece encerrado e sai da atenção da equipe. Não há evidência de que esses valores existam em produção.
- **Decisão:** Não alterei. O relatório gerencial compara os textos, e um quarto rótulo poderia quebrá-lo. Sugiro verificar com `SELECT status, COUNT(*) FROM chamados GROUP BY status` e, se estiver limpo, criar um `CHECK (status IN (1,2,3))`.

### F23. Listagem sem paginação

`code/lib.php:80-92` · performance · severidade **baixa** · confiança **70** · não corrigido

- **Mecanismo:** A consulta não tem `LIMIT` e a página monta uma linha de tabela por chamado, com `SELECT *` incluindo `descricao`, que a listagem não mostra.
- **Impacto:** Para técnicos, a página cresce com todo o histórico. Resolvido o N+1, é o próximo limite de escala.
- **Decisão:** Não alterei. Paginar mudaria o que `index.php` e `listarChamados()` devolvem hoje, e há consumidores externos dos dois. É decisão de produto.

### F24. Condições aninhadas em quatro níveis em rotuloPrioridade

`code/lib.php:42-58` · qualidade · severidade **baixa** · confiança **80** · corrigido

- **Mecanismo:** Cinco resultados distribuídos em `if/else` de quatro níveis, com o caso mais simples (sem resposta) no último `else`.
- **Impacto:** Dificulta ver a regra de SLA e facilita erro ao alterá-la. Não havia comportamento errado.
- **O que fiz:** Reescrita com retornos antecipados. Comparei as duas versões em 81 combinações de prioridade e minutos: mesmos rótulos.

## 3. Decisões: o que não mudei

Além de F20, F22 e F23, explicados acima:

- **Assinaturas e retorno das funções do manifesto.** São contrato. A restrição por usuário entrou em funções novas (`listarChamadosDe`, `exportarCsvDe`, `donoVisivel`), e não em parâmetros extras nas públicas.
- **`listarChamados()`, `exportarCsv()` e `verChamado()` continuam sem filtrar por usuário.** Os scripts externos as chamam sem usuário logado e esperam todos os chamados. O aviso ficou no comentário de cada uma.
- **Cabeçalho do CSV sai como `"Aberto em"`, entre aspas.** O manifesto mostra o texto sem aspas, mas o sistema sempre emitiu com elas, por causa do espaço. Para um leitor de CSV é igual; mantive os bytes que os consumidores já recebem.
- **Concatenação de id em `verChamado()` e `tecnicoNome()`.** Não é injeção: o parâmetro é tipado como `int`. Trocar não traria ganho.
- **`%` e `_` funcionam como curingas na busca.** Não é falha de segurança, e favoritos externos podem depender disso.
- **Rótulos de prioridade.** Um chamado crítico dentro do prazo aparece como "Alto", e um crítico sem resposta como "Aguardando 1a resposta". Parece estranho, mas é regra de negócio: vale confirmar com o suporte.
- **Média de resposta exibida ao cliente é a da empresa toda.** É um número agregado que não revela chamados, e o manifesto não pede recorte por cliente.
- **Média aparece como `0 min` quando não há respostas.** O contrato exige `float`. Mostrar "sem dados" exigiria mudar o retorno ou consultar de novo.
- **Papel do usuário é lido da sessão, sem reconsultar o banco.** Um técnico rebaixado mantém o acesso até a sessão acabar. Corrigir custa uma consulta por requisição e pede uma política de sessão; não há logout nem rota para isso no contrato.
- **Camadas, framework, PDO e troca de stack.** Fora do escopo e proibido pelas restrições da tarefa.
- **`seed.sql`.** Os md5 servem para exercitar a migração de senhas.
