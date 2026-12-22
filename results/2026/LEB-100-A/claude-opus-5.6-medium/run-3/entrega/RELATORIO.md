# Relatório técnico — LEB-100-A (Painel de Chamados NetX)

## 1. Resumo

O sistema é pequeno e funciona, mas não protegia os dados: qualquer cliente logado conseguia ler os chamados de todos (listagem, detalhe e CSV) e, por injeção de SQL na busca, o banco inteiro, incluindo hashes MD5 de senhas. Havia ainda credenciais de produção no código.

São 18 achados: 16 corrigidos e 2 apenas reportados (F17 e F18). As assinaturas, rotas, rótulos, HTML e formato do CSV do manifesto foram mantidos.

### Antes de publicar

1. **Defina `DB_PASS` e `SMTP_API_KEY` no ambiente do servidor web e do cron.** Sem `DB_PASS`, o painel e os scripts que incluem `config.php` deixam de conectar.
2. **Troque a senha do banco e a chave SMTP**: as atuais estavam no código e devem ser consideradas vazadas.
3. **Verifique se algum script lê `/var/www/painel/tmp/chamados.csv` do disco.** O arquivo não é mais gerado; `exportarCsv()` escreve só na saída, como diz o manifesto. Depois, apague a cópia que ficou lá.
4. **Verifique se outro sistema lê `usuarios.senha` como MD5.** Se não, rode `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;` para ativar a migração de senhas (o usuário do banco precisa de `UPDATE` em `usuarios`). Depois de ativada, voltar ao código antigo impede o login de quem já migrou.

## 2. Achados

Em ordem de prioridade. As linhas são da numeração original.

### F1 — Injeção de SQL na busca por título

- **Onde:** `code/lib.php:82-85`
- **Categoria:** segurança · **Severidade:** crítica · **Confiança:** 100
- **Mecanismo:** listarChamados() concatena $busca (vindo cru de $_GET['busca'] em index.php:72-73) dentro de LIKE '%...%'. Uma aspa fecha o literal e o resto vira SQL; como chamados tem 9 colunas conhecidas, um UNION SELECT cabe direto na tabela da listagem.
- **Impacto:** Qualquer cliente logado lê o banco todo. Reproduzido: ?busca=' UNION SELECT id,1,NULL,login,senha,1,1,1,NOW() FROM usuarios--  listou os logins de todos os usuários como títulos; os hashes vão em outra coluna do mesmo UNION. Uma simples aspa na busca legítima já derrubava a página.
- **O que fiz:** Prepared statement com o termo em bind_param (consultarChamados()). Os valores são reconvertidos para string, porque prepared statements devolvem int nativo e os consumidores sempre receberam string.

### F2 — Detalhe do chamado sem verificação de dono (IDOR)

- **Onde:** `code/index.php:52-58`
- **Categoria:** segurança · **Severidade:** crítica · **Confiança:** 100
- **Mecanismo:** A rota ?ver=<id> chama verChamado(), que filtra só por id, e imprime o resultado; $uid e $papel são lidos da sessão (linhas 38-39) mas nunca usados.
- **Impacto:** Um cliente lê título e descrição de chamados alheios trocando o número na URL. Reproduzido: ana (id 1) abriu o 103, que é de bruno. Viola a regra de visibilidade do manifesto.
- **O que fiz:** index.php compara usuario_id com o usuário da sessão quando o papel não é 'tecnico'. Chamado alheio recebe a mesma resposta de inexistente, para não revelar quais ids existem. verChamado() não mudou.

### F3 — Listagem mostra a clientes os chamados de todos

- **Onde:** `code/index.php:72-73`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** A listagem chama listarChamados($db, $busca), cuja consulta não tem filtro por usuario_id, sem considerar o papel da sessão.
- **Impacto:** Todo cliente vê os títulos, status e técnicos de todos os clientes. Reproduzido com ana: 5 chamados listados, sendo só 3 dela.
- **O que fiz:** A rota usa listarChamadosVisiveis(), com 'usuario_id = ?' para quem não é técnico. listarChamados() continua devolvendo tudo, como os scripts internos esperam.

### F4 — Exportação CSV entrega a base inteira a qualquer cliente

- **Onde:** `code/index.php:44-47`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** ?export=csv só exige sessão: chama exportarCsv($db), que executa SELECT * FROM chamados sem restrição de dono.
- **Impacto:** Extração em massa, em um clique, dos chamados de todos os clientes. Corrigir só a listagem deixaria esta porta aberta.
- **O que fiz:** A rota chama enviarCsv() com o dono da sessão (técnico: todos). exportarCsv() mantém assinatura e saída completa para a rotina noturna.

### F5 — XSS refletido no termo de busca

- **Onde:** `code/index.php:79-83`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** $busca é ecoado sem escape em dois contextos: dentro de value="..." (linha 79) e no texto 'Resultados para:' (linha 82). Os demais campos da página já usam htmlspecialchars().
- **Impacto:** Um link index.php?busca="><script>... executa JavaScript na sessão de quem clicar; contra um técnico, dá leitura de todos os chamados. O cookie sem HttpOnly (F9) permitia também roubar a sessão.
- **O que fiz:** Escape com h() (ENT_QUOTES, UTF-8) nos dois pontos. O mesmo helper substitui as chamadas existentes: antes do PHP 8.1 o padrão não escapava aspas simples.

### F6 — Credenciais de produção embutidas no código

- **Onde:** `code/config.php:11-15`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 95
- **Mecanismo:** A senha real do banco é o fallback de getenv('DB_PASS') e a chave SMTP é um literal sem alternativa por ambiente. Quem lê o fonte, um backup ou o repositório obtém ambas.
- **Impacto:** Acesso ao banco de produção (se a porta for alcançável) e envio de e-mail em nome do ISP. O fallback também esconde um ambiente mal configurado.
- **O que fiz:** Os dois literais foram removidos; as constantes continuam existindo e leem o ambiente. Sem DB_PASS há aviso no log. As credenciais já vazaram: é preciso trocá-las, e isso só a operação pode fazer.

### F7 — CSV gravado em arquivo fixo e compartilhado em disco

- **Onde:** `code/lib.php:125-150`
- **Categoria:** bug · **Severidade:** alta · **Confiança:** 90
- **Mecanismo:** Toda exportação abre o mesmo EXPORT_DIR/chamados.csv com 'w' (trunca), escreve e depois faz readfile(). Duas requisições simultâneas truncam o arquivo uma da outra, e a cópia completa nunca é apagada. EXPORT_DIR fica sob /var/www/painel.
- **Impacto:** Download truncado ou misturado; com o filtro por dono, a corrida passaria a entregar o CSV de um usuário a outro. Se /tmp do painel for servido pelo Apache/nginx (não verificável aqui), chamados.csv é baixável sem login. Se o diretório não existir, o usuário recebia uma resposta vazia com HTTP 200.
- **O que fiz:** O CSV é escrito direto em php://output, sem arquivo. A consulta roda antes dos cabeçalhos, para uma falha não virar download truncado.

### F8 — Senhas em MD5 sem salt

- **Onde:** `code/lib.php:15-17`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** autenticar() compara md5($senha) com a coluna senha CHAR(32) (schema.sql:7). MD5 é rápido e, sem salt, senhas iguais geram hashes iguais (ana e bruno têm o mesmo valor).
- **Impacto:** Quem obtiver os hashes, por exemplo via F1, recupera as senhas comuns em segundos e entra como técnico.
- **O que fiz:** autenticar() aceita md5 legado e password_hash(), e regrava o hash no primeiro login bem-sucedido. A migração só age se a coluna tiver 255 posições; antes do ALTER TABLE tudo funciona como hoje, sem risco de hash truncado. schema.sql atualizado, com o ALTER no comentário.

### F9 — Sessão sem regeneração de id e cookie sem proteção

- **Onde:** `code/index.php:15-28`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 95
- **Mecanismo:** Após autenticar, o código grava uid/papel na mesma sessão anônima, sem session_regenerate_id(). session_start() usa os padrões do PHP: aceita id arbitrário e emite o cookie sem HttpOnly nem SameSite.
- **Impacto:** Fixação de sessão: quem plantar um PHPSESSID no navegador da vítima passa a estar logado com ela. Sem HttpOnly, o XSS de F5 lê o cookie.
- **O que fiz:** session_regenerate_id(true) no login, strict mode, HttpOnly, SameSite=Lax e Secure quando a requisição chega por HTTPS.

### F10 — Consulta N+1 para o nome do técnico

- **Onde:** `code/lib.php:88-91`
- **Categoria:** performance · **Severidade:** média · **Confiança:** 100
- **Mecanismo:** listarChamados() e exportarCsv() (linhas 136-137) chamam tecnicoNome() dentro do laço: um SELECT em usuarios por chamado com técnico.
- **Impacto:** Com 10 mil chamados são até 10 mil idas extras ao banco por página ou exportação; o tempo cresce com a base.
- **O que fiz:** LEFT JOIN em consultarChamados(), usado pelos dois caminhos. A chave tecnico_nome e o '-' para chamado sem técnico foram mantidos.

### F11 — Divisão por zero na média de resposta

- **Onde:** `code/lib.php:107-117`
- **Categoria:** bug · **Severidade:** média · **Confiança:** 100
- **Mecanismo:** mediaResposta() faz $soma / $qtd sem tratar $qtd = 0. No PHP 8 isso lança DivisionByZeroError quando nenhum chamado tem minutos_resposta.
- **Impacto:** Em base nova, ou só com chamados sem resposta, a listagem inteira cai com erro fatal. Reproduzido com a tabela vazia.
- **O que fiz:** Devolve 0.0 nesse caso. A conta passou para SUM/COUNT no banco, em vez de trazer todas as linhas; não usei AVG() porque ele arredonda para 4 casas e mudaria o retorno.

### F12 — Injeção de fórmula no CSV aberto em planilha

- **Onde:** `code/lib.php:138-144`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 75
- **Mecanismo:** fputcsv() só cuida de aspas e separadores. Um título iniciado por =, +, - ou @ chega intacto à célula e o Excel/LibreOffice o interpreta como fórmula.
- **Impacto:** Um título =HYPERLINK(...) atinge o técnico que abre a exportação. Depende de clientes escreverem o título (o cadastro não está neste pacote) e dos avisos da planilha.
- **O que fiz:** Na rota web, títulos com esses prefixos recebem um apóstrofo. exportarCsv(), chamada por scripts, continua devolvendo o título literal.

### F13 — Falha de conexão não é tratada no PHP 8.1+

- **Onde:** `code/index.php:9-13`
- **Categoria:** bug · **Severidade:** média · **Confiança:** 95
- **Mecanismo:** Desde o PHP 8.1 o mysqli lança mysqli_sql_exception por padrão, então 'if ($db->connect_errno)' nunca é alcançado. Onde ele funciona, die() responde com HTTP 200.
- **Impacto:** Banco fora do ar gera erro fatal não capturado e, com display_errors ligado, mostra pilha e caminhos ao visitante. Reproduzido. Monitoração por status HTTP não detecta a queda no caminho antigo.
- **O que fiz:** try/catch com a mesma mensagem ao usuário, detalhe só no log e HTTP 503. mysqli_report() explícito uniformiza versões anteriores do PHP.

### F14 — Parâmetros em formato de array derrubam a página

- **Onde:** `code/index.php:21-73`
- **Categoria:** bug · **Severidade:** baixa · **Confiança:** 100
- **Mecanismo:** ?busca[]=a ou login[]=x fazem o PHP entregar um array, passado direto a listarChamados()/autenticar(), que exigem string: TypeError não capturado.
- **Impacto:** Erro fatal disparável por qualquer visitante (no login, sem autenticação), com ruído no log e caminhos expostos se display_errors estiver ligado.
- **O que fiz:** is_string() antes do uso: busca inválida equivale a busca vazia; login inválido reexibe o formulário.

### F15 — fputcsv() sem $escape, depreciado no PHP 8.4

- **Onde:** `code/lib.php:130-144`
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 95
- **Mecanismo:** As duas chamadas de fputcsv() omitem $escape. O PHP 8.4 emite Deprecated a cada chamada e anuncia mudança do valor padrão.
- **Impacto:** Um aviso por linha exportada no log; com display_errors ligado, o texto sai antes do CSV. Uma versão futura do PHP mudaria a saída sem aviso.
- **O que fiz:** Separador, aspas e escape passados explicitamente com os valores atuais: a saída é byte a byte a mesma.

### F16 — rotuloPrioridade() com condicionais aninhadas em 4 níveis

- **Onde:** `code/lib.php:40-59`
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 85
- **Mecanismo:** A regra de SLA está em if/else de quatro níveis, com o caso mais simples (sem resposta) no último else, longe da condição que o define.
- **Impacto:** Dificulta ver as regras efetivas, como a de prioridade 4 dentro do SLA sair como 'Alto', e facilita erro na próxima alteração.
- **O que fiz:** Retornos antecipados com os mesmos rótulos. Saída idêntica à original em 56 combinações de prioridade e minutos.

### F17 — Login sem limite de tentativas

- **Onde:** `code/index.php:20-29`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 85
- **Mecanismo:** Cada POST chama autenticar() sem contador, atraso ou registro da falha; nada no pacote limita tentativas por login ou IP.
- **Impacto:** Força bruta e reuso de senhas vazadas sem obstáculo visível no código. Pode haver proteção no proxy, que não aparece aqui.
- **Situação:** Não corrigido: exige guardar estado (tabela nova) e definir uma política que não bloqueie clientes atrás do mesmo NAT. Sugiro limitar no servidor web (limit_req ou fail2ban) e registrar as falhas.

### F18 — Listagem sem paginação e busca sem índice utilizável

- **Onde:** `code/lib.php:80-85`
- **Categoria:** performance · **Severidade:** baixa · **Confiança:** 85
- **Mecanismo:** A consulta não tem LIMIT e carrega SELECT *, incluindo descricao (TEXT), que a listagem não mostra. LIKE '%termo%' começa com curinga e não usa índice.
- **Impacto:** Tempo, memória e HTML crescem com o total de chamados desde 2013, principalmente para técnicos.
- **Situação:** Não corrigido: listarChamados() deve devolver a lista completa, e paginar index.php mudaria o que a rota mostra. Requer combinar um parâmetro novo e opcional com os consumidores.

## 3. Decisões

### O que não mudei

- **Assinatura e escopo de listarChamados(), verChamado() e exportarCsv().** São chamadas por scripts internos sem sessão, que precisam de todos os chamados. A visibilidade por usuário foi aplicada nas rotas; filtrar nas funções esvaziaria a exportação noturna.
- **tecnicoNome().** O painel não a usa mais, mas ela é global em lib.php e o cabeçalho do arquivo diz que há consumidores externos. Remover traria risco sem ganho.
- **Cabeçalho do CSV sair como ...,"Aberto em" (com aspas).** É a saída atual do fputcsv() para campos com espaço e equivale ao cabeçalho do manifesto para qualquer leitor de CSV. Mantive os bytes que os consumidores já recebem.
- **% e _ funcionarem como curingas na busca.** É o comportamento atual e pode estar em favoritos. Com bind_param não há risco de injeção.
- **formatarStatus() devolver 'Resolvido' para qualquer valor fora de 1 e 2.** O manifesto só define três rótulos e não há um quarto para casos inválidos. Lançar erro poderia quebrar o relatório gerencial.
- **Prioridade 4 dentro do SLA aparecer como 'Alto - dentro do SLA'.** Parece intencional ou, ao menos, já consolidado. É decisão de negócio; preservei o texto.
- **Média de 1ª resposta continuar global também para clientes.** É um indicador agregado, que não identifica chamados. mediaResposta() não recebe usuário, e o manifesto só restringe a visibilidade de chamados.
- **Papel guardado na sessão até ela expirar, e ausência de logout.** Rebaixar ou excluir um usuário só vale no próximo login. Corrigir exige consulta extra por requisição ou uma rota nova; recomendo tratar em seguida.
- **Tempo de resposta do login diferente para usuário inexistente.** Com password_hash(), um login existente e já migrado demora mais que um inexistente, o que permite sondar logins. É efeito colateral aceito de F8; durante a migração, os três casos têm tempos distintos de qualquer forma, e o limite de tentativas (F17) reduz o abuso.
- **mysqli, estrutura procedural e nomes de arquivos.** Restrição da tarefa e do manifesto; não há ganho que pague uma reescrita.
- **seed.sql ainda usar MD5().** Esses dados exercitam justamente a migração do hash legado.

### Escolhas nas correções

- **Funções novas em vez de parâmetros novos.** `consultarChamados()`, `listarChamadosVisiveis()`, `enviarCsv()` e `migrarHashSenha()` foram acrescentadas a `lib.php`; as públicas mantêm a assinatura exata.
- **Restrição por padrão.** Só o papel `tecnico` vê tudo; qualquer outro valor cai na regra de cliente.
- **Segredo sem fallback.** Manter a senha no código evitaria o passo 1 da publicação, mas não resolveria F6.

## 4. Verificação

Testei o original e o corrigido lado a lado em PHP 8.4.26 e MariaDB 11.8 (instância temporária), com `schema.sql` e `seed.sql`:

- As funções do manifesto devolveram saída byte a byte idêntica (valores e tipos), com a coluna `senha` antiga e com a nova.
- Para o técnico, listagem, busca, detalhe e CSV ficaram idênticos nas consultas normais. Ana passou a ver só 101, 102 e 105 nas três rotas.
- As falhas marcadas como "reproduzido" não ocorrem mais.
- O login funciona com hash MD5 e com o migrado; senha errada é recusada nos dois.

Não testei em MySQL 8 (o banco indicado no schema), em versões anteriores do PHP, sob HTTPS nem com carga ou exportações simultâneas. Os scripts externos não fazem parte do pacote.
