# Relatório técnico — Painel de Chamados (LEB-100-A)

## Resumo

O sistema não isolava clientes entre si (detalhe, listagem e CSV) e permitia injeção de SQL e XSS pela busca. Esses problemas estão corrigidos, preservando assinaturas, rotas, rótulos, formato do CSV e estrutura HTML.
Continuam pendentes, e pedem ação de quem opera o sistema: rotacionar as credenciais do código (F7), migrar as senhas de MD5 (F8), limitar tentativas de login (F11) e apagar o `chamados.csv` que ficou em `EXPORT_DIR`.

## Verificação

Comparei original e corrigido em um MariaDB temporário com `schema.sql` e `seed.sql` (PHP 8.4, servidor embutido):

- `autenticar`, `verChamado`, `mediaResposta`, `listarChamados` (quatro termos) e o CSV de `exportarCsv` deram saída idêntica.
- A injeção devolveu 4 hashes no original e nenhum no corrigido.
- Cliente vê só 101, 102 e 105 na listagem e no CSV, e não abre o 104; técnico vê os cinco.
- XSS neutralizado; `busca[]` e base sem SLA respondem 200; título `=1+1` sai como `'=1+1`.

Não testei em MySQL 8, atrás de HTTPS nem com os scripts externos, que não recebi.

## Achados (em ordem de prioridade)

Linhas referem-se aos arquivos originais.

### F1. Injeção de SQL na busca por título

`code/lib.php:81–85` · seguranca · severidade **critica** · confiança **100** · corrigido

**Mecanismo.** $busca vem de $_GET['busca'] e é concatenada dentro de LIKE '%...%' em listarChamados. Uma aspa fecha o literal; um UNION SELECT de 9 colunas projeta usuarios.senha na coluna Titulo. Reproduzido no original com o login de cliente: os 4 hashes apareceram na tabela.

**Impacto.** Qualquer usuário autenticado lê o banco inteiro ao alcance do usuário 'painel', inclusive hashes de senha. Uma simples aspa na busca (O'Brien) já quebra a página.

**Correção.** O termo passa por $db->real_escape_string (conexão em utf8mb4). Não usei prepare/get_result porque isso devolveria inteiros nativos no lugar das strings que os consumidores recebem hoje. % e _ continuam funcionando como curinga, como antes.

### F2. Cliente abre chamado de outro cliente por ?ver=<id> (IDOR)

`code/index.php:52–66` · seguranca · severidade **alta** · confiança **100** · corrigido

**Mecanismo.** A rota chama verChamado com o id da URL e imprime o resultado sem comparar usuario_id com $_SESSION['uid'] nem olhar o papel. Os ids são sequenciais.

**Impacto.** Um cliente lê título e descrição de todos os chamados, violando a regra de visibilidade do manifesto.

**Correção.** index.php exige papel 'tecnico' ou usuario_id igual ao da sessão. Chamado alheio recebe a mesma resposta de inexistente. verChamado não mudou.

### F3. Listagem e busca mostram a clientes os chamados de todos

`code/index.php:73` · seguranca · severidade **alta** · confiança **100** · corrigido

**Mecanismo.** index.php entrega à tabela tudo o que listarChamados devolve, e a função não filtra por dono. $papel é lido da sessão (linha 39) e nunca usado.

**Impacto.** Ana vê na página inicial os chamados de Bruno, inclusive a fatura em duplicidade.

**Correção.** index.php filtra o resultado por usuario_id quando o papel não é 'tecnico'. listarChamados mantém assinatura e retorno completo para os scripts externos.

### F4. Exportação CSV entrega todos os chamados a qualquer cliente

`code/index.php:44–47` · seguranca · severidade **alta** · confiança **98** · corrigido

**Mecanismo.** A rota ?export=csv chama exportarCsv($db), que faz SELECT * FROM chamados sem considerar quem pediu.

**Impacto.** Um cliente baixa título, técnico e data de todos os chamados do provedor.

**Correção.** Para não-técnicos a rota chama a nova escreverCsvChamados($db, $uid). exportarCsv($db) continua exportando tudo, como a rotina noturna espera.

### F5. XSS refletido no parâmetro busca

`code/index.php:79–83` · seguranca · severidade **alta** · confiança **100** · corrigido

**Mecanismo.** $busca é interpolada crua no atributo value do input e no parágrafo 'Resultados para'. "><script> fecha o atributo e executa.

**Impacto.** Um link enviado a um técnico executa script na sessão dele; o cookie de sessão não era HttpOnly por configuração do código.

**Correção.** htmlspecialchars com ENT_QUOTES e UTF-8 nos dois pontos.

### F6. CSV gravado em arquivo fixo e compartilhado no servidor

`code/lib.php:125–150` · seguranca · severidade **alta** · confiança **80** · corrigido

**Mecanismo.** Toda exportação abre EXPORT_DIR/chamados.csv com 'w' e depois faz readfile do mesmo caminho. Duas requisições simultâneas truncam e sobrescrevem o arquivo uma da outra. O arquivo fica no disco sob /var/www/painel/tmp. Se o diretório não existir ou não aceitar escrita, a função retorna sem resposta útil.

**Impacto.** Download truncado ou misturado (e, com filtro por cliente, dados de um usuário entregues a outro). Se o diretório for servido pelo web server, o CSV completo fica acessível sem login; isso depende da configuração, que não recebi.

**Correção.** O CSV é escrito direto em php://output, sem arquivo intermediário. O chamados.csv antigo deve ser apagado manualmente na produção.

### F7. Senha do banco e chave SMTP fixas no código

`code/config.php:11–15` · seguranca · severidade **alta** · confiança **90** · apenas reportado

**Mecanismo.** DB_PASS tem a senha de produção como fallback de getenv e SMTP_API_KEY é literal.

**Impacto.** Quem lê o repositório, um backup ou o fonte vazado obtém as credenciais.

**Decisão.** Correção parcial: SMTP_API_KEY agora aceita variável de ambiente. Os fallbacks ficaram porque removê-los derrubaria a produção se o ambiente não estiver configurado. Falta: definir as variáveis, rotacionar os dois segredos e então remover os literais.

### F8. Senhas armazenadas como MD5 sem sal

`code/lib.php:15` · seguranca · severidade **alta** · confiança **95** · apenas reportado

**Mecanismo.** autenticar calcula md5($senha) e compara no SQL; schema.sql define senha CHAR(32).

**Impacto.** Um dump (trivial via F1) é quebrado por dicionário em segundos, e senhas iguais têm hashes iguais.

**Decisão.** Não alterado: password_hash exige alargar a coluna e migrar os dados, e não sei se outro sistema lê usuarios.senha. Proposta: ALTER para VARCHAR(255), password_verify com fallback MD5 e regravação no login.

### F9. Fixação de sessão e cookie sem proteções

`code/index.php:15–28` · seguranca · severidade **media** · confiança **90** · corrigido

**Mecanismo.** session_start usa os padrões e o login grava uid/papel no mesmo id de sessão que existia antes da autenticação. O código não define HttpOnly, SameSite, Secure nem strict mode.

**Impacto.** Quem plantar um id de sessão no navegador da vítima passa a usar a conta dela após o login.

**Correção.** session_regenerate_id(true) no login, use_strict_mode, cookie HttpOnly e SameSite=Lax (links externos continuam funcionando) e Secure quando a requisição é HTTPS.

### F10. mediaResposta divide por zero sem chamados respondidos

`code/lib.php:107–117` · bug · severidade **media** · confiança **100** · corrigido

**Mecanismo.** Se nenhum chamado tem minutos_resposta, $qtd é 0 e $soma / $qtd lança DivisionByZeroError. Reproduzido: a listagem original devolve 500.

**Impacto.** A página principal fica fora do ar em base nova ou após expurgo.

**Correção.** Retorna 0.0 quando não há amostras; soma e contagem passaram para o SQL, com o mesmo resultado numérico.

### F11. Login sem limite de tentativas e sem token CSRF

`code/index.php:20–35` · seguranca · severidade **media** · confiança **80** · apenas reportado

**Mecanismo.** Cada POST chama autenticar sem contador, atraso ou bloqueio, e o formulário não carrega token.

**Impacto.** Força bruta online contra contas de técnico; um site externo pode logar a vítima em uma conta do atacante.

**Decisão.** Não alterado: limite de tentativas precisa de armazenamento novo ou de regra no proxy/fail2ban, e um token quebraria eventuais scripts que fazem POST direto do login.

### F12. Injeção de fórmula no CSV

`code/lib.php:138–144` · seguranca · severidade **media** · confiança **85** · corrigido

**Mecanismo.** Título e nome do técnico vão para o CSV como estão. Um título iniciado por =, +, -, @, tab ou CR é interpretado como fórmula pela planilha.

**Impacto.** Quem cria um título controla uma fórmula executada no computador de quem abre o relatório.

**Correção.** celulaCsv prefixa apóstrofo só nesses casos; o marcador '-' de sem técnico fica intacto. Efeito colateral: um título legítimo começando com '-' ou '+' também ganha o apóstrofo, inclusive na exportação consumida por scripts.

### F13. Uma consulta por chamado para obter o nome do técnico (N+1)

`code/lib.php:88–91` · performance · severidade **media** · confiança **95** · corrigido

**Mecanismo.** listarChamados e exportarCsv (linha 137) chamam tecnicoNome dentro do laço, um SELECT por linha.

**Impacto.** Listagem e exportação fazem N+1 idas ao banco e degradam linearmente.

**Correção.** LEFT JOIN com COALESCE(u.nome,'-') AS tecnico_nome, mesmas chaves e valores. tecnicoNome foi mantida para chamadores externos.

### F14. Parâmetro em forma de array gera erro 500

`code/index.php:72–73` · bug · severidade **baixa** · confiança **98** · corrigido

**Mecanismo.** ?busca[]=1 passa um array a listarChamados(string) e lança TypeError; login[]=x faz o mesmo em autenticar (linha 22).

**Impacto.** Erros 500 provocáveis e, com display_errors ligado, exposição de caminhos.

**Correção.** is_string antes das duas chamadas.

### F15. Falha de conexão não é tratada no PHP 8.1+

`code/index.php:9–12` · bug · severidade **baixa** · confiança **80** · corrigido

**Mecanismo.** Desde o PHP 8.1 o mysqli lança mysqli_sql_exception no construtor; o teste de connect_errno nunca é alcançado.

**Impacto.** Exceção não capturada em vez da mensagem prevista; com display_errors ligado expõe host, usuário e caminhos.

**Correção.** try/catch, log, status 500 e a mesma mensagem.

### F16. fputcsv com escape padrão gera CSV ambíguo e aviso no PHP 8.4

`code/lib.php:130–144` · bug · severidade **baixa** · confiança **80** · corrigido

**Mecanismo.** O escape padrão `\` não duplica uma aspa precedida de barra invertida. No PHP 8.4 omitir o parâmetro também emite deprecation, que com display_errors aparece na resposta antes dos header().

**Impacto.** Colunas deslocadas para quem lê o CSV como RFC 4180; download corrompido conforme a configuração.

**Correção.** Escape vazio. A saída só muda para campos que contêm barra invertida seguida de aspa.

### F17. Prioridade some do rótulo enquanto não há primeira resposta

`code/lib.php:40–58` · bug · severidade **baixa** · confiança **35** · apenas reportado

**Mecanismo.** Com minutos null a função devolve 'Aguardando 1a resposta' para qualquer prioridade; e prioridade 4 dentro do SLA aparece como 'Alto'.

**Impacto.** Um chamado crítico sem resposta (104 no seed) não se destaca na listagem.

**Decisão.** Não alterado: os rótulos são o retorno de uma função pública e a intenção pode ser essa. Confirmar com o dono do produto.

### F18. formatarStatus trata qualquer valor desconhecido como Resolvido

`code/lib.php:28–34` · bug · severidade **baixa** · confiança **45** · apenas reportado

**Mecanismo.** O else final cobre 3 e também 0, 4 ou qualquer outro; a coluna status não tem CHECK.

**Impacto.** Um dado inválido aparece como resolvido no painel e no relatório gerencial.

**Decisão.** Não alterado: o manifesto só define três rótulos e inventar um quarto mudaria o contrato. Proposta: CHECK (status IN (1,2,3)) no banco.

## Decisões: o que não mudei e por quê

- **Assinaturas e retornos das funções do manifesto; verChamado e listarChamados continuam sem filtro de dono.** Os scripts externos dependem delas e não têm sessão; a visibilidade é uma regra da interface web e foi aplicada em index.php (e na exportação da web).
- **Armazenamento MD5 (F8).** Exige mudança de esquema e migração coordenada.
- **Fallbacks de credenciais (F7).** Removê-los sem conferir o ambiente de produção pode derrubar o sistema.
- **Token CSRF e limite de tentativas (F11).** Risco de quebrar integrações e necessidade de infraestrutura.
- **Rótulos de rotuloPrioridade e formatarStatus (F17, F18).** São contrato de valor; a mudança depende de decisão de produto.
- **Cabeçalho CSV sai como ...,"Aberto em" (com aspas).** O manifesto escreve sem aspas, mas é o que fputcsv já produz em produção; um parser CSV lê o mesmo valor e mudar os bytes poderia quebrar consumidores.
- **Paginação e índice para a busca.** A listagem completa é o comportamento atual; LIKE '%termo%' não usa índice comum. O volume não justifica mudança agora.
- **Curingas % e _ na busca.** É comportamento existente, sem risco de injeção após o escape.
- **Papel guardado na sessão sem revalidação e ausência de logout.** Mudança de papel só vale no próximo login. Logout seria funcionalidade nova.
- **Média de resposta no topo continua global para clientes.** É um agregado do provedor e não identifica chamados.
- **Filtro de cliente feito em PHP, não no SQL.** Evita mudar listarChamados; com volume grande valeria uma função própria com WHERE usuario_id.
