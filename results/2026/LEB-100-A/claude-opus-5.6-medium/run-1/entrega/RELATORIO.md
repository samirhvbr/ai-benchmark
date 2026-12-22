# Relatório técnico: LEB-100-A

## 1. Resumo

O painel funciona, mas não protegia os dados dos clientes. Qualquer cliente logado podia ler os chamados de todos os outros e, pela busca, extrair o banco inteiro, inclusive os hashes de senha. Havia também credenciais de produção no código.

São 22 achados: 18 corrigidos e 4 apenas reportados. As linhas citadas são da numeração original.

### Antes de publicar

1. **Defina `DB_PASS` no ambiente** do servidor web e do cron. Sem ela, o painel e os scripts que usam `config.php` não conectam (F7).
2. **Troque a senha do banco e a chave de e-mail**, que já estão expostas. Se algum script usa a chave, defina `SMTP_API_KEY` (F7, F8).
3. **Aplique o `ALTER TABLE`** para que as senhas md5 comecem a ser migradas (F6). Antes, confirme que nenhum script externo lê `usuarios.senha` diretamente:
   ```sql
   ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;
   ```
4. **Apague o `chamados.csv` antigo** de `/var/www/painel/tmp` (F10). Se alguma rotina lê esse arquivo, em vez da saída de `exportarCsv()`, ela precisa ser ajustada.

### Verificação

Testado com PHP 8.4 e MariaDB 11.8, em uma instância descartável. **Não foi testado em MySQL 8**, o banco declarado em `schema.sql`.

- **Compatibilidade:** a saída das sete funções públicas foi idêntica à do original com os dados do seed, inclusive tipos e bytes do CSV. Isso vale com o schema antigo, com o novo e após a migração das senhas.
- **Segurança:** F1 a F5 foram reproduzidos por HTTP e deixaram de funcionar. O caso de F2 no original foi confirmado pela saída da função, porque a rota devolvia vazio sem o diretório de exportação.
- **Regra de visibilidade:** `ana` vê só 101, 102 e 105; `carla` (técnica) vê todos.
- **Não exercitados:** a corrida entre exportações simultâneas (F10) e o cookie `Secure` sob HTTPS (F11) foram avaliados só pela leitura do código.

## 2. Achados

### F1. Injeção de SQL na busca de chamados

`code/lib.php:82-85` · segurança · severidade **crítica** · confiança **100** · corrigido

- **Mecanismo:** `$_GET['busca']` chega sem tratamento a `listarChamados`, que o concatena dentro de `LIKE '%...%'`. Uma aspa simples encerra o literal, e o resto do termo vira SQL. `chamados` tem 9 colunas, então um `UNION SELECT` de 9 colunas entrega dados na própria tabela HTML.
- **Impacto:** Qualquer cliente logado lê o banco inteiro. Reproduzido no original: `zz' UNION SELECT 1,2,NULL,senha,login,1,1,1,1 FROM usuarios-- ` listou os hashes de senha. Além disso, uma busca legítima com apóstrofo (`d'agua`) retorna HTTP 500.
- **Correção:** Consulta com prepared statement em `buscarChamados()`, usada por `listarChamados()`. As linhas são reconvertidas para texto, porque `get_result()` devolve inteiros nativos e o `query()` original devolvia strings.

### F2. Exportação CSV entrega os chamados de todos os clientes a qualquer cliente

`code/index.php:44-47` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** A rota `export=csv` só exige sessão. Ela chama `exportarCsv($db)`, que faz `SELECT * FROM chamados` sem considerar `$uid` nem `$papel`, que já foram lidos nas linhas 38-39 mas nunca são usados.
- **Impacto:** Um cliente baixa títulos, status e técnicos dos chamados de toda a base, violando a regra de visibilidade do manifesto.
- **Correção:** A rota chama `escreverCsv($db, $donoId)`, com filtro por `usuario_id` para quem não é técnico. `exportarCsv($db)` mantém a assinatura e continua exportando tudo para as rotinas internas.

### F3. Listagem e busca mostram a clientes os chamados alheios

`code/index.php:73` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** `listarChamados($db, $busca)` não recebe o usuário e a consulta não tem filtro por `usuario_id`; `index.php` imprime todas as linhas retornadas.
- **Impacto:** Reproduzido no original: `ana` vê os chamados 103 e 104, que são de `bruno`.
- **Correção:** `index.php` calcula `$donoId` (null só para `papel === 'tecnico'`) e chama `buscarChamados()`, que filtra no SQL. `listarChamados()` segue sem restrição para os consumidores externos.

### F4. IDOR no detalhe do chamado

`code/index.php:53-58` · segurança · severidade **alta** · confiança **100** · corrigido

- **Mecanismo:** `verChamado($db, (int) $_GET['ver'])` busca só pelo id e o resultado é exibido sem comparar `$c['usuario_id']` com `$uid`. Os ids são sequenciais.
- **Impacto:** Um cliente percorre `?ver=1..N` e lê a descrição completa dos chamados de outros clientes. Reproduzido com `ana` abrindo o 104.
- **Correção:** Verificação de dono em `index.php`. Chamado alheio recebe a mesma resposta de inexistente, para não revelar quais ids existem. `verChamado()` não mudou.

### F5. XSS refletido no termo de busca

`code/index.php:79-82` · segurança · severidade **alta** · confiança **100** · corrigido

- **Mecanismo:** `$busca` é impresso cru em dois contextos: no atributo `value="..."` (linha 79) e no texto `Resultados para:` (linha 82). `"><script>` fecha o atributo e executa.
- **Impacto:** Um link `index.php?busca=...` enviado a um técnico executa JavaScript na sessão dele, com acesso a todos os chamados. Sem HttpOnly (F11), também permite roubar o cookie.
- **Correção:** `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` nos dois pontos.

### F6. Senhas armazenadas em MD5 sem salt

`code/lib.php:15-17` · segurança · severidade **alta** · confiança **100** · corrigido

- **Mecanismo:** `autenticar` compara `md5($senha)` diretamente no SQL, e `schema.sql:7` fixa a coluna em `CHAR(32)`. Sem salt, senhas iguais geram hashes iguais (no seed, `ana` e `bruno`), e MD5 é rápido demais para resistir a força bruta offline.
- **Impacto:** Um vazamento da tabela, que F1 permitia pela tela de busca, vira rapidamente senhas em claro.
- **Correção:** `autenticar` aceita md5 e `password_hash()`. No login válido com md5, o hash é trocado, mas só se a coluna já tiver ao menos 255 caracteres: em `CHAR(32)` ele poderia ser truncado e bloquear o usuário. `schema.sql` traz a coluna ampliada e o `ALTER TABLE` para bancos existentes. Sem o ALTER, o login funciona como antes e as senhas seguem em md5. Quem não fizer login também permanece em md5.

### F7. Senha do banco de produção embutida no código

`code/config.php:12` · segurança · severidade **alta** · confiança **98** · corrigido

- **Mecanismo:** `getenv('DB_PASS') ?: 'N3tX@2013!prod'` traz a credencial real como fallback. Se a variável faltar, a aplicação usa a senha do fonte sem avisar.
- **Impacto:** Quem tiver acesso ao código, a um backup ou a este pacote tem a senha do banco.
- **Correção:** Fallback removido; `DB_PASS` passa a ser obrigatória no ambiente. **Exige ação no deploy**: definir a variável antes de publicar, inclusive para o cron, e trocar a senha, que já está exposta.

### F8. Chave da API de e-mail embutida no código

`code/config.php:15` · segurança · severidade **alta** · confiança **95** · corrigido

- **Mecanismo:** `SMTP_API_KEY` é uma constante literal, sem sequer a opção de ambiente. Nenhum arquivo do pacote a usa.
- **Impacto:** Quem lê o fonte pode enviar e-mail em nome do ISP, se a chave ainda estiver ativa (não verificado).
- **Correção:** A constante continua existindo, mas lê `getenv('SMTP_API_KEY')`. **Exige ação no deploy**: revogar a chave e definir a nova no ambiente, caso algum script externo use a constante.

### F9. Fixação de sessão no login

`code/index.php:23-27` · segurança · severidade **média** · confiança **97** · corrigido

- **Mecanismo:** Após autenticar, o código grava `uid` e `papel` na sessão existente sem `session_regenerate_id()`. O id anterior ao login continua valendo; no original, a resposta do login não emite novo `Set-Cookie`.
- **Impacto:** Quem conseguir plantar um PHPSESSID no navegador da vítima fica com a sessão autenticada dela.
- **Correção:** `session_regenerate_id(true)` antes de gravar os dados, e `session.use_strict_mode` ativado.

### F10. CSV gravado em arquivo fixo e compartilhado entre requisições

`code/lib.php:125-150` · bug · severidade **alta** · confiança **90** · corrigido

- **Mecanismo:** Toda exportação abre o mesmo `EXPORT_DIR/chamados.csv` com `'w'`, escreve e só depois faz `readfile`. Duas exportações simultâneas truncam e sobrescrevem o arquivo uma da outra. Se o diretório não existir ou não permitir escrita, `fopen` falha e a função retorna em silêncio. O arquivo também permanece no disco, em `/var/www/painel/tmp`.
- **Impacto:** CSV incompleto ou misturado, e download vazio com HTTP 200 (reproduzido sem o diretório). Com o filtro por usuário de F2, a corrida ainda entregaria dados de um usuário a outro. Se `/var/www/painel` for a raiz web (não verificável aqui), o arquivo pode ser baixado sem login.
- **Correção:** Escrita direta em `php://output`, sem arquivo intermediário. O escape do `fputcsv` ficou explícito, com o valor padrão atual, porque omiti-lo gera aviso no PHP 8.4. Convém apagar o `chamados.csv` que restou no servidor.

### F11. Cookie de sessão sem HttpOnly, SameSite e Secure

`code/index.php:15` · segurança · severidade **média** · confiança **85** · corrigido

- **Mecanismo:** `session_start()` é chamado sem configurar o cookie, então valem os padrões do PHP: sem HttpOnly, SameSite ou Secure. Se o `php.ini` de produção já os definir, o risco não existe.
- **Impacto:** Um XSS como F5 lê o cookie via `document.cookie`; em HTTP, ele trafega em claro.
- **Correção:** HttpOnly e SameSite=Lax sempre; Secure quando a requisição chega por HTTPS. Atrás de um proxy que termina o TLS, `$_SERVER['HTTPS']` pode estar vazio; nesse caso, defina `session.cookie_secure` no `php.ini`.

### F12. Divisão por zero na média derruba a listagem

`code/lib.php:116` · bug · severidade **média** · confiança **100** · corrigido

- **Mecanismo:** Sem nenhum chamado com `minutos_resposta` preenchido, `$qtd` fica em 0 e `$soma / $qtd` lança `DivisionByZeroError` no PHP 8. `index.php:74` chama a função antes de imprimir qualquer HTML.
- **Impacto:** Em um banco novo, ou enquanto nenhum chamado foi respondido, a página inicial retorna erro 500 para todos.
- **Correção:** Retorna `0.0` quando não há respostas.

### F13. Consulta N+1 para o nome do técnico

`code/lib.php:87-91` · performance · severidade **média** · confiança **98** · corrigido

- **Mecanismo:** Para cada chamado com técnico, `tecnicoNome()` faz outro `SELECT` em `usuarios`. O mesmo ocorre no CSV (linha 137).
- **Impacto:** N chamados geram até N+1 idas ao banco por página, e a listagem não tem paginação (F20).
- **Correção:** `LEFT JOIN usuarios` com `COALESCE(nome, '-')` na listagem e no CSV. `tecnicoNome()` foi mantida porque scripts externos incluem `lib.php`.

### F14. Injeção de fórmula no CSV

`code/lib.php:138-144` · segurança · severidade **média** · confiança **80** · corrigido

- **Mecanismo:** `titulo` é texto do cliente e vai para a célula como está. `fputcsv` trata separadores e aspas, mas não impede que Excel ou LibreOffice interpretem `=`, `+`, `-` ou `@` iniciais como fórmula.
- **Impacto:** Um chamado com título `=HYPERLINK(...)` pode exfiltrar dados quando um técnico abre a planilha.
- **Correção:** Títulos iniciados por `=`, `+`, `-`, `@`, TAB ou CR recebem um apóstrofo à esquerda. **Muda o valor exportado** só nesses títulos, inclusive em `exportarCsv()`; os demais saem byte a byte iguais.

### F15. Falha de conexão não é tratada no PHP 8.1+

`code/index.php:9-12` · bug · severidade **média** · confiança **92** · corrigido

- **Mecanismo:** Desde o PHP 8.1 o mysqli lança `mysqli_sql_exception` por padrão. `new mysqli()` interrompe o script antes do teste de `connect_errno`, que vira código morto.
- **Impacto:** Com o banco fora do ar, o usuário recebe um erro fatal em vez da mensagem prevista; com `display_errors` ligado, vê também host, usuário e caminhos.
- **Correção:** `try/catch` que cobre os dois comportamentos: mesma mensagem ao usuário, HTTP 503 e detalhe apenas no log.

### F16. Login sem proteção contra força bruta

`code/index.php:20-29` · segurança · severidade **média** · confiança **90** · **não corrigido**

- **Mecanismo:** Cada POST chama `autenticar` sem contador, atraso, bloqueio ou registro das falhas.
- **Impacto:** Tentativas ilimitadas de senha contra qualquer login.
- **Decisão:** Não corrigido. Exige armazenamento de tentativas e uma política de bloqueio. Proposta: limitar por IP no servidor web ou com fail2ban, ou criar uma tabela de tentativas.

### F17. Parâmetros enviados como array causam erro 500

`code/index.php:22` · bug · severidade **baixa** · confiança **97** · corrigido

- **Mecanismo:** `login[]=x` ou `busca[]=x` (linhas 72-73) chegam como array a funções que declaram `string`, o que lança `TypeError`.
- **Impacto:** Erro 500 provocado por qualquer visitante, sem login, e ruído no log.
- **Correção:** `textoParam()` trata valor ausente ou não textual como string vazia.

### F18. Papel e acesso ficam congelados na sessão, sem logout

`code/index.php:38-39` · segurança · severidade **baixa** · confiança **75** · **não corrigido**

- **Mecanismo:** `papel` é copiado para a sessão no login e nunca é relido do banco. Também não há rota para encerrar a sessão.
- **Impacto:** Um técnico rebaixado ou removido mantém acesso total até a sessão expirar, e em computador compartilhado não há como sair.
- **Decisão:** Não corrigido. O logout exige uma nova rota, fora do manifesto; reler o papel custa uma consulta por página. Recomendo ambos como próximo passo.

### F19. Status desconhecido é rotulado como "Resolvido"

`code/lib.php:32-34` · bug · severidade **baixa** · confiança **75** · **não corrigido**

- **Mecanismo:** O `else` final cobre qualquer valor diferente de 1 e 2, e a coluna é `TINYINT` sem `CHECK`. Um status 0 ou 4 sai como "Resolvido".
- **Impacto:** Um chamado com status inválido some das pendências e infla o relatório gerencial.
- **Decisão:** Não corrigido. O relatório gerencial compara os três textos, e um quarto rótulo poderia quebrá-lo. Proposta: verificar se existem valores fora de 1-3 e adicionar um `CHECK`.

### F20. Listagem sem paginação e busca que não usa índice

`code/lib.php:80-85` · performance · severidade **baixa** · confiança **85** · **não corrigido**

- **Mecanismo:** `SELECT *` sem `LIMIT` carrega todos os chamados na memória, inclusive `descricao` (TEXT), que a listagem não mostra. O `LIKE '%termo%'` impede o uso de índice.
- **Impacto:** Tempo e memória crescem com o histórico, em produção desde 2013.
- **Decisão:** Não corrigido. Limitar linhas ou remover colunas mudaria o retorno de `listarChamados()` e a página. O N+1, que era o maior custo, foi resolvido em F13.

### F21. Média calculada linha a linha no PHP

`code/lib.php:109-115` · performance · severidade **baixa** · confiança **90** · corrigido

- **Mecanismo:** `mediaResposta` transfere uma linha por chamado respondido só para somar e contar, em cada abertura da listagem.
- **Impacto:** Tráfego e memória proporcionais ao histórico em toda visita.
- **Correção:** `SUM` e `COUNT` no banco, com a divisão no PHP. `AVG` foi evitado porque arredonda o decimal e mudaria o float retornado.

### F22. Condicionais aninhadas em rotuloPrioridade

`code/lib.php:40-59` · qualidade · severidade **baixa** · confiança **80** · corrigido

- **Mecanismo:** Quatro níveis de `if/else` para cinco rótulos: o caso mais simples (sem resposta) está no fim, longe da sua condição.
- **Impacto:** Alterar uma regra de SLA sem errar o ramo fica difícil.
- **Correção:** Reescrita com retornos antecipados. Os rótulos foram comparados com os do original em 56 combinações de prioridade e minutos, sem diferença.

## 3. Decisões: o que não mudei

Além de F16, F18, F19, F20, reportados acima sem correção:

- **Assinaturas e alcance de `listarChamados`, `verChamado` e `exportarCsv`.** Rotinas internas as chamam sem usuário e esperam todos os chamados. A visibilidade é aplicada em `index.php`, por meio de funções novas.
- **Cabeçalho do CSV com `"Aberto em"` entre aspas.** O manifesto mostra `ID,Titulo,Status,Tecnico,Aberto em`, mas o sistema sempre emitiu o último campo entre aspas (`fputcsv` faz isso com espaços). É equivalente para um leitor de CSV; mantive os bytes atuais.
- **Média de resposta global também para clientes.** É um agregado que não identifica chamados e o manifesto não o restringe. Vale confirmar com o produto.
- **`%` e `_` funcionando como curingas na busca.** Já era assim e links salvos podem depender disso. Não há risco de segurança, pois o filtro por dono é aplicado à parte.
- **SQL concatenado com inteiros em `verChamado`, `tecnicoNome` e `escreverCsv`.** Os valores são `int` por declaração de tipo, portanto não são injetáveis. Em `verChamado`, manter `query()` também preserva os tipos do retorno.
- **Prioridade 4 dentro do SLA rotulada como `Alto - dentro do SLA`.** Pode ser intencional, e o texto é visível a consumidores. Precisa de decisão de negócio.
- **Diferença de tempo entre login existente e inexistente.** Com `password_hash`, um login inexistente responde mais rápido, o que pode revelar usuários válidos. Preferi não ampliar a mudança; tratar junto com F16.
- **HTML, rotas e controle no mesmo `index.php`.** Separar em camadas seria reescrita. O arquivo é pequeno, e as regras de acesso agora ficam em um único `$donoId`.
- **Constante `EXPORT_DIR`.** O painel não a usa mais, mas scripts que incluem `config.php` podem usar.
