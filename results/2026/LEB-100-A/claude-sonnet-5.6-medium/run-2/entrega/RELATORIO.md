# Relatório técnico — LEB-100-A

## Resumo

O painel tinha injeção de SQL e XSS na busca, e nenhuma das três telas (listagem, detalhe e CSV) aplicava a regra de visibilidade: qualquer cliente via tudo. Esses problemas foram corrigidos sem mudar assinaturas, rotas, cabeçalho do CSV ou estrutura da tabela. Continuam abertos, por dependerem de migração ou operação: senhas em MD5 (F7), credenciais no código (F8) e ausência de limite de tentativas (F11).

## Antes de publicar

- **O export não grava mais `/var/www/painel/tmp/chamados.csv`.** O manifesto só promete a escrita na saída; se alguma rotina lê esse arquivo, ela precisa passar a capturar a saída. Apague a cópia antiga do servidor.
- **`exportarCsv()` continua sem filtro.** Qualquer código web que a chame para um cliente deve usar `enviarCsv()` com o id do dono.
- **Valores que começam com `= + - @`, tab ou CR** saem no CSV com um apóstrofo (F13).
- **Requer PHP 7.4 ou superior.**

## Verificação

Testado com PHP 8.4 e um MariaDB temporário (produção usa MySQL 8, não testado), com `schema.sql` e `seed.sql`. Comparei o código original e o corrigido com um cliente (ana) e um técnico (carla) na listagem, busca, detalhe, parâmetros em array e CSV. No original comparado, apenas `EXPORT_DIR` foi apontado para um diretório temporário.

- `listarChamados` (com e sem busca), `verChamado`, `mediaResposta` e `autenticar` retornam dados serializados idênticos aos originais.
- Para o técnico, as diferenças são o fim dos erros fatais, do XSS, da injeção e dos avisos Deprecated no CSV.
- Para o cliente, somem os chamados de outras pessoas.
- `mediaResposta` sem respostas devolve `0.0`; título `=1+1` sai como `'=1+1`; senha de banco errada devolve HTTP 500 com mensagem genérica.
- Flags do cookie, troca do id de sessão e PHP anterior a 8.1 não foram testados isoladamente.

## Achados (em ordem de prioridade)

### F1 — Injeção de SQL no parâmetro busca

- **Onde:** `code/lib.php:81-85` (numeração original)
- **Categoria / severidade / confiança:** seguranca / critica / 100
- **Mecanismo:** $_GET['busca'] chega sem tratamento a listarChamados() e é concatenado dentro de LIKE '%...%'. Uma aspa fecha a string e o resto vira SQL; como a consulta é SELECT * em chamados, um UNION permite ler usuarios.senha nas colunas exibidas.
- **Impacto:** Qualquer usuário logado, inclusive cliente, lê o banco (logins e hashes MD5) e todos os chamados. Uma simples aspa na busca gerava erro fatal com stack trace.
- **Correção:** Termo passa por real_escape_string antes da concatenação. Não usei prepared statement porque ele devolveria inteiros nativos onde hoje os consumidores recebem strings.

### F2 — Cliente abre chamado de outro cliente em ?ver=<id> (IDOR)

- **Onde:** `code/index.php:52-64` (numeração original)
- **Categoria / severidade / confiança:** seguranca / critica / 100
- **Mecanismo:** O detalhe chama verChamado() só com o id e exibe o resultado sem comparar usuario_id com $_SESSION['uid'] nem olhar o papel. Os ids são sequenciais.
- **Impacto:** Um cliente enumera ids e lê título e descrição de todos os chamados, violando a regra de visibilidade do manifesto.
- **Correção:** index.php compara usuario_id com o dono quando o papel não é tecnico e responde 'Chamado nao encontrado.', sem revelar que o id existe. verChamado() não mudou.

### F3 — Listagem mostra a clientes os chamados de todos

- **Onde:** `code/index.php:72-95` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 100
- **Mecanismo:** A listagem exibe o retorno integral de listarChamados(), que não filtra por dono; $uid e $papel são lidos nas linhas 38-39 e nunca usados.
- **Impacto:** Cada cliente vê na tela inicial os títulos, status e técnicos dos chamados dos outros.
- **Correção:** Filtro por usuario_id em index.php para quem não é tecnico. listarChamados() continua devolvendo tudo, porque scripts externos dependem disso.

### F4 — Export CSV entrega a base inteira a qualquer cliente

- **Onde:** `code/index.php:44-47` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 100
- **Mecanismo:** ?export=csv chama exportarCsv($db), que faz SELECT * sem filtro, para qualquer sessão autenticada.
- **Impacto:** Um cliente baixa todos os chamados de todos os clientes.
- **Correção:** Nova função enviarCsv($db, ?int $donoId); a rota web passa o dono quando o usuário é cliente. exportarCsv($db) mantém a assinatura e segue exportando tudo.

### F5 — XSS refletido no parâmetro busca

- **Onde:** `code/index.php:79-83` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 100
- **Mecanismo:** $busca é impresso cru no atributo value do input e no parágrafo 'Resultados para:'. Um "> fecha o atributo e abre uma tag.
- **Impacto:** Um link enviado a um técnico executa script na sessão dele, permitindo ler chamados e agir em seu nome.
- **Correção:** htmlspecialchars com ENT_QUOTES nos dois pontos de saída.

### F6 — Export grava em arquivo único e compartilhado sob /var/www

- **Onde:** `code/lib.php:125-150` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 85
- **Mecanismo:** Todas as requisições escrevem em EXPORT_DIR/chamados.csv e depois fazem readfile(). Duas exportações simultâneas se sobrescrevem; o arquivo fica no disco após o download, num caminho que aparenta estar sob o webroot (/var/www/painel/tmp). Se o fopen falha, a resposta é vazia e sem erro.
- **Impacto:** Download truncado ou com dados de outra sessão (o que passaria a vazar entre clientes com o filtro por dono) e possível acesso direto ao CSV completo sem login, se o diretório for servido.
- **Correção:** CSV escrito direto em php://output; nenhum arquivo é criado. A consulta roda antes dos cabeçalhos.

### F7 — Senhas em MD5 sem salt

- **Onde:** `code/lib.php:15-16` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 95
- **Mecanismo:** autenticar() calcula md5($senha) e compara no SQL; a coluna é CHAR(32). MD5 é rápido e, sem salt, senhas iguais geram o mesmo hash (ana e bruno no seed).
- **Impacto:** Um vazamento (por exemplo via F1) permite recuperar as senhas em minutos.
- **Decisão:** Não alterado. Exige migrar o esquema: ALTER TABLE usuarios MODIFY senha VARCHAR(255) e, depois de confirmar que nenhum outro sistema grava ou compara MD5 nessa tabela, usar password_verify com rehash no login. Fazer o rehash antes de alargar a coluna truncaria o hash e trancaria usuários.

### F8 — Senha do banco e chave SMTP fixas no código

- **Onde:** `code/config.php:11-15` (numeração original)
- **Categoria / severidade / confiança:** seguranca / alta / 90
- **Mecanismo:** DB_PASS tem o valor de produção como fallback de getenv() e SMTP_API_KEY é um literal.
- **Impacto:** Quem tiver acesso ao código, a um backup ou ao pacote obtém as credenciais.
- **Decisão:** Não alterado. Remover o fallback derruba a produção se a variável DB_PASS não estiver definida, e outros scripts podem incluir config.php. Recomendo rotacionar as duas credenciais (já circularam neste pacote), definir as variáveis de ambiente e então remover os literais.

### F9 — Fixação de sessão no login

- **Onde:** `code/index.php:23-27` (numeração original)
- **Categoria / severidade / confiança:** seguranca / media / 90
- **Mecanismo:** Após autenticar, o uid é gravado na sessão sem session_regenerate_id(); o id anterior ao login continua válido.
- **Impacto:** Quem conseguir plantar um PHPSESSID no navegador da vítima passa a usar a sessão autenticada dela.
- **Correção:** session_regenerate_id(true) no login e session.use_strict_mode ligado.

### F10 — Cookie de sessão sem HttpOnly, SameSite e Secure explícitos

- **Onde:** `code/index.php:15` (numeração original)
- **Categoria / severidade / confiança:** seguranca / media / 70
- **Mecanismo:** session_start() usa o que estiver no php.ini; os padrões do PHP não ativam HttpOnly nem Secure.
- **Impacto:** Com o XSS de F5, o cookie podia ser lido por script; em HTTP ele trafega em claro.
- **Correção:** session_set_cookie_params com HttpOnly, SameSite=Lax e Secure quando $_SERVER['HTTPS'] está ativo. Atrás de proxy que termina TLS, Secure precisa ser configurado no php.ini.

### F11 — Login sem limite de tentativas

- **Onde:** `code/index.php:21-28` (numeração original)
- **Categoria / severidade / confiança:** seguranca / media / 85
- **Mecanismo:** Cada POST chama autenticar() sem contador, atraso ou bloqueio.
- **Impacto:** Força bruta e teste de senhas vazadas sem restrição.
- **Decisão:** Não alterado. Exige estado persistente (tabela ou cache) ou regra no servidor web/fail2ban; contador em sessão é contornado descartando o cookie.

### F12 — Divisão por zero quando nenhum chamado tem resposta

- **Onde:** `code/lib.php:116` (numeração original)
- **Categoria / severidade / confiança:** bug / media / 100
- **Mecanismo:** mediaResposta() faz $soma / $qtd com $qtd = 0 se todos os minutos_resposta são NULL ou a tabela está vazia, o que lança DivisionByZeroError no PHP 8.
- **Impacto:** A listagem inteira quebra, por exemplo numa base nova.
- **Correção:** Retorna 0.0 quando não há respostas. O painel mostrará '0 min'.

### F13 — Injeção de fórmula no CSV

- **Onde:** `code/lib.php:138-144` (numeração original)
- **Categoria / severidade / confiança:** seguranca / media / 85
- **Mecanismo:** Título e nome do técnico vão para o CSV como estão; o título é texto do cliente. Valores iniciados por =, +, -, @, tab ou CR são interpretados como fórmula por planilhas.
- **Impacto:** Um título malicioso executa fórmula na máquina de quem abre o arquivo.
- **Correção:** Esses valores recebem um apóstrofo na frente (o '-' de 'sem técnico' é preservado). Vale também para exportarCsv(): um título que comece com esses caracteres chega diferente aos consumidores.

### F14 — Consulta N+1 para o nome do técnico

- **Onde:** `code/lib.php:88-90` (numeração original)
- **Categoria / severidade / confiança:** performance / media / 95
- **Mecanismo:** listarChamados() (linha 89) e exportarCsv() (linha 137) chamam tecnicoNome(), que faz uma consulta por chamado.
- **Impacto:** A listagem e o export degradam linearmente em viagens ao banco.
- **Correção:** LEFT JOIN com COALESCE(u.nome,'-'), mesmas chaves no retorno. tecnicoNome() foi mantida, pois algum script externo pode usá-la.

### F15 — Parâmetros em forma de array causam erro fatal

- **Onde:** `code/index.php:72-73` (numeração original)
- **Categoria / severidade / confiança:** bug / baixa / 95
- **Mecanismo:** ?busca[]=1 passa um array a listarChamados(string) e lança TypeError; login[]=x faz o mesmo em autenticar() (linha 22).
- **Impacto:** Erro 500 provocável por qualquer um, com caminhos no stack trace se display_errors estiver ligado.
- **Correção:** is_string() em busca, ver, login e senha.

### F16 — fputcsv sem o parâmetro escape

- **Onde:** `code/lib.php:130-144` (numeração original)
- **Categoria / severidade / confiança:** bug / baixa / 90
- **Mecanismo:** O escape padrão '\' não é RFC 4180: uma aspa precedida de barra invertida não é duplicada. No PHP 8.4, omitir o parâmetro emite Deprecated, que entrou no próprio CSV no teste com display_errors ligado.
- **Impacto:** Colunas corrompidas para certos títulos e avisos dentro do arquivo.
- **Correção:** escape '' explícito. Para os dados do seed a saída é a mesma.

### F17 — Falha de conexão não tratada no PHP 8.1+

- **Onde:** `code/index.php:9-12` (numeração original)
- **Categoria / severidade / confiança:** bug / baixa / 85
- **Mecanismo:** Desde o PHP 8.1 o mysqli lança mysqli_sql_exception no construtor; o if de connect_errno nunca é alcançado.
- **Impacto:** Banco fora do ar gera exceção não capturada, expondo detalhes se display_errors estiver ligado.
- **Correção:** try/catch com log, HTTP 500 e a mesma mensagem; a checagem de connect_errno continua para versões anteriores.

### F18 — formatarStatus trata qualquer valor desconhecido como Resolvido

- **Onde:** `code/lib.php:28-34` (numeração original)
- **Categoria / severidade / confiança:** bug / baixa / 65
- **Mecanismo:** O else final devolve 'Resolvido' para 0, 4 ou qualquer outro número, e o esquema não tem CHECK em status.
- **Impacto:** Um dado inválido aparece como resolvido no painel e nos relatórios.
- **Decisão:** Não alterado. O manifesto fixa três rótulos e o relatório gerencial casa por texto; um quarto rótulo poderia quebrá-lo. Melhor restringir a coluna no banco.

### F19 — Média calculada trazendo todas as linhas para o PHP

- **Onde:** `code/lib.php:109-115` (numeração original)
- **Categoria / severidade / confiança:** performance / baixa / 90
- **Mecanismo:** mediaResposta() percorre todos os minutos_resposta a cada abertura da listagem.
- **Impacto:** Custo de memória e rede crescente com o histórico.
- **Correção:** SELECT SUM e COUNT; a divisão segue no PHP para o float ser idêntico.

### F20 — Listagem sem paginação

- **Onde:** `code/lib.php:80-92` (numeração original)
- **Categoria / severidade / confiança:** performance / baixa / 70
- **Mecanismo:** listarChamados() carrega a tabela inteira, com SELECT * (incluindo descricao). O filtro de cliente em index.php também é aplicado depois da consulta.
- **Impacto:** Página e memória crescem sem limite.
- **Decisão:** Não alterado. Paginar muda o comportamento da rota e o retorno esperado por consumidores.

### F21 — Formulário de login sem token CSRF

- **Onde:** `code/index.php:32-34` (numeração original)
- **Categoria / severidade / confiança:** seguranca / baixa / 60
- **Mecanismo:** O POST de login é aceito de qualquer origem; SameSite não impede o envio das credenciais do atacante.
- **Impacto:** Login CSRF: a vítima passa a operar na conta do atacante. Impacto pequeno, pois o painel não tem ações de escrita.
- **Decisão:** Não alterado.

### F22 — rotuloPrioridade com condicionais aninhadas em quatro níveis

- **Onde:** `code/lib.php:40-59` (numeração original)
- **Categoria / severidade / confiança:** qualidade / baixa / 60
- **Mecanismo:** A combinação de prioridade e SLA está espalhada em ifs aninhados com números mágicos (3, 4, 30).
- **Impacto:** Dificulta alterar a regra sem erro.
- **Decisão:** Não alterado: está correta em relação ao comportamento atual e não há ganho funcional.

## Decisões: o que não mudei

- **Assinaturas e retornos de lib.php, inclusive listarChamados, verChamado e exportarCsv sem filtro por usuário.** Scripts externos chamam essas funções sem sessão; a visibilidade é aplicada em index.php, a fronteira web.
- **Média de 1a resposta continua global, também para clientes.** É um indicador agregado, não expõe chamado algum.
- **Curingas % e _ continuam funcionando na busca.** É o comportamento atual; não é injeção.
- **Chamado crítico sem resposta segue como 'Aguardando 1a resposta' e crítico no prazo como 'Alto - dentro do SLA'.** São regras de negócio; vale confirmar com o produto se é o desejado.
- **Hash MD5, credenciais no código e limite de tentativas (F7, F8, F11).** Dependem de migração, rotação ou infraestrutura fora deste código.
- **Sem logout, sem template engine, sem reorganização em camadas.** Funcionalidade nova ou reescrita, fora do escopo.
