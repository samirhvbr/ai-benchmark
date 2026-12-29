# Relatório técnico — LEB-100-A

## Resumo

O painel PHP/mysqli expunha chamados de outros clientes e tratava a busca como parte da instrução SQL e do HTML. A revisão registrou 20 achados e corrigiu 15 no código. A listagem, a busca, o detalhe, a média e o CSV agora consultam apenas os registros permitidos para a conta web. As rotinas internas conservam as sete assinaturas e o acesso global previsto para elas.

Os números de linha abaixo referem-se aos arquivos originais do pacote. A severidade considera o impacto possível no painel. A confiança indica a certeza no achado, mesmo quando o impacto depende da configuração de produção ou de um consumidor externo.

## Achados

### F1 — Injeção SQL na pesquisa por título

`code/lib.php:78–85` · Segurança · Severidade crítica · Confiança 100/100 · Corrigido no código.

O parâmetro GET busca chega a listarChamados, que concatena o texto diretamente entre as aspas de LIKE e executa o resultado como SQL. Uma conta autenticada pode alterar a consulta e obter dados acessíveis à conta do banco, inclusive registros alheios. O alcance fora das tabelas do painel depende dos privilégios dessa conta.

Codifiquei o padrão LIKE como literal hexadecimal com o charset da conexão. O SQL recebe apenas dígitos hexadecimais derivados da busca, o que preserva os curingas de LIKE e os tipos retornados pelo protocolo textual de mysqli.

Entrada HTTP em `code/index.php:72–73`. A forma hexadecimal aceita um charset explícito no MySQL 8. O protocolo textual mantém o comportamento de conversão numérica configurado pelo chamador. [Literais hexadecimais no MySQL 8.0](https://dev.mysql.com/doc/refman/8.0/en/hexadecimal-literals.html) · [Tipos de retorno no mysqli](https://www.php.net/manual/en/mysqli.quickstart.statements.php)

### F2 — Visibilidade por proprietário ignorada no painel

`code/index.php:38–74` · Segurança · Severidade alta · Confiança 100/100 · Corrigido no código.

O painel obtém uid e papel da sessão, mas chama a listagem, o detalhe por ID, a exportação e a média sem passar a identidade. Nenhuma dessas consultas filtra usuario_id. Um cliente pode ler títulos e descrições de outros clientes e baixar seus registros. A média também inclui informações de chamados alheios.

Consultei o papel atual no banco e apliquei usuario_id nas quatro consultas web de clientes. Técnicos conservam acesso global, assim como as funções públicas usadas por rotinas internas. O detalhe fora do escopo recebe a mesma resposta 404 que um ID ausente.

A regra de proprietário vale antes da execução de cada consulta web, inclusive da média. A busca não amplia o escopo e a média continua independente do termo de busca. As consultas sem filtro permanecem disponíveis pelos pontos de entrada públicos para os consumidores internos do manifesto.

### F3 — Credenciais de banco e e-mail no código

`code/config.php:8–15` · Segurança · Severidade alta · Confiança 100/100 · Corrigido no código.

DB_PASS recorre a uma senha literal quando o ambiente não a fornece. SMTP_API_KEY é inicializada sempre com uma chave literal. Qualquer cópia do fonte inclui as duas credenciais. Se estiverem ativas, seu uso indevido depende do alcance dos serviços e das permissões associadas.

Passei os dois valores para o ambiente. O painel responde 503 quando DB_PASS está ausente ou vazia. A rotação das credenciais historicamente distribuídas pertence à implantação.

As permissões e o estado dessas credenciais nos serviços externos não foram inspecionados. A implantação precisa substituir os valores antigos, inclusive quando houver cópias históricas do pacote.

### F4 — XSS refletido na listagem

`code/index.php:72–83` · Segurança · Severidade alta · Confiança 100/100 · Corrigido no código.

A mesma busca é interpolada cruamente no atributo value do formulário e no parágrafo de resultados. Nos dois pontos a resposta permite que o navegador interprete dados do parâmetro como marcação. A resposta pode executar código no navegador de um usuário autenticado com acesso às páginas e ao CSV permitidos pela sessão.

Escapei os dois pontos de saída com htmlspecialchars, ENT_QUOTES e ENT_SUBSTITUTE, explicitando UTF-8. A consulta recebe o termo original.

A codificação cobre tanto o conteúdo do parágrafo quanto aspas no atributo HTML. [Manual de htmlspecialchars](https://www.php.net/manual/en/function.htmlspecialchars.php)

### F5 — Senhas verificadas por MD5 sem sal

`code/lib.php:13–20` · Segurança · Severidade alta · Confiança 100/100 · Corrigido no código.

autenticar transforma a senha diretamente com md5 e compara com o valor em usuarios.senha, definido como CHAR(32) em schema.sql. Senhas iguais geram o mesmo valor e o armazenamento não tem sal individual nem custo configurável. O vazamento da tabela de usuários reduz a proteção das senhas, inclusive das contas técnicas com acesso global.

Ampliei a coluna para VARCHAR(255), gerei hashes Argon2id no seed e migrei cada hash legado após autenticação válida. A atualização exige espaço suficiente e compara o hash anterior para preservar gravações concorrentes. Contas que ainda não voltaram a autenticar conservam o formato legado.

A mudança inclui `code/schema.sql:4–9` e `code/seed.sql:2–8`. A autenticação ainda funciona se a conexão externa tiver apenas SELECT ou se a coluna ainda tiver 32 caracteres. Nesses casos a migração é postergada. [Armazenamento de senhas e migração de hashes segundo a OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html#upgrading-legacy-hashes)

### F6 — Login mantém o identificador da sessão anônima

`code/index.php:15–27` · Segurança · Severidade média · Confiança 100/100 · Corrigido no código.

Após session_start, o login grava uid e papel na sessão que já existia, sem trocar o identificador nem fixar opções de cookie no aplicativo. Se o identificador anônimo for previamente conhecido por terceiros, ele continua válido com os privilégios adquiridos no login. Os atributos do cookie dependem do ambiente.

Regenero o identificador antes de gravar uid, ativo o modo estrito e uso sessão por cookie com HttpOnly e SameSite=Lax. Secure é aplicado quando o servidor indica HTTPS ou a implantação já o exige.

A sessão anterior permanece anônima. Depois de consultar o papel, a rota fecha a sessão antes da listagem ou do download para liberar o bloqueio do armazenamento de sessão. [Segurança de sessões no PHP](https://www.php.net/manual/en/features.session.security.management.php)

### F7 — Exportações concorrentes compartilham um arquivo global

`code/lib.php:123–150` · Arquitetura · Severidade média · Confiança 100/100 · Corrigido no código.

Toda chamada abre chamados.csv com modo w no mesmo diretório e reabre esse caminho com readfile após fechar o arquivo. O arquivo fica em disco, e fopen depende da existência e das permissões do diretório. Uma segunda exportação pode truncar, misturar ou substituir o conteúdo da primeira. Em diretório indisponível, o CSV não é entregue. Um arquivo residual pode ficar acessível se o servidor publicar esse diretório.

Passei a escrever cada resposta em php://output, consumindo o resultado do banco sem buffer de linhas em PHP. A exportação funciona sem o diretório compartilhado.

### F8 — Cabeçalho físico do CSV diverge do manifesto

`code/lib.php:125–130` · Bug · Severidade média · Confiança 100/100 · Corrigido no código.

fputcsv envolve Aberto em em aspas devido ao espaço. Os cinco campos lidos por um leitor CSV coincidem com o manifesto, mas a primeira linha literal difere. Consumidores que validam literalmente a primeira linha podem rejeitar toda a exportação.

Escrevi a linha ID,Titulo,Status,Tecnico,Aberto em literalmente, inclusive ao exportar um conjunto vazio.

### F9 — Divisão por zero quando nenhum chamado tem resposta

`code/lib.php:107–116` · Bug · Severidade média · Confiança 100/100 · Corrigido no código.

A consulta exclui registros com minutos_resposta NULL. Se a tabela estiver vazia ou todos os registros forem excluídos, qtd continua 0 e vira o divisor. Em PHP 8 a divisão lança DivisionByZeroError e impede a listagem. O caso também ocorre para um cliente que só tem chamados aguardando resposta.

Retorno 0.0 quando a contagem de respostas é zero. Para conjuntos com respostas, preservo a divisão entre a soma e a contagem.

### F10 — Falhas de login sem limitação no aplicativo

`code/index.php:20–29` · Segurança · Severidade média · Confiança 100/100 · Correção adiada.

Cada POST de login de uma sessão anônima chama autenticar. O código não registra falhas nem aplica espera ou limite por conta. Na ausência de limitação na infraestrutura, o volume de tentativas é limitado apenas pela capacidade do serviço. Isso aumenta o risco de comprometimento de contas e consumo de recursos.

Adiei a limitação para definir uma política com estado partilhado entre instâncias e evitar bloqueios de clientes atrás do mesmo endereço de saída.

A confiança refere-se ao código do painel. A existência de um limite no proxy, no balanceador ou em outro serviço não foi verificada. [Limitação de tentativas na OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html#login-throttling)

### F11 — Campos do CSV podem ser interpretados como fórmulas

`code/lib.php:136–144` · Segurança · Severidade média · Confiança 95/100 · Correção adiada.

Exportar título e nome do técnico com fputcsv preserva os dados da célula. Se um campo armazenado for interpretável como fórmula e o importador da planilha inferir seu tipo, a delimitação CSV não força a interpretação como texto. Em importadores que avaliam fórmulas, o valor pode produzir resultados ou ações indesejadas. O risco depende da origem dos dados e de como a planilha os importa.

Preservei os valores consumidos pelas integrações. A mitigação compatível para uso humano é a importação dessas colunas como texto.

CSV não define tipo de célula e o efeito varia entre programas e configurações de importação. [Interpretação de fórmulas em CSV no guia da OWASP](https://wstg.owasp.org/latest/11-Injection/12-CSV_Injection/)

### F12 — Falha de conexão escapa do tratamento em PHP 8

`code/index.php:9–13` · Bug · Severidade média · Confiança 100/100 · Corrigido no código.

Com o modo estrito de mysqli, o construtor pode lançar mysqli_sql_exception antes de o fluxo alcançar connect_errno. O setup de charset também não tinha tratamento para erro. Uma indisponibilidade do banco encerra o pedido com uma exceção e pode exibir detalhes internos se o runtime estiver configurado para mostrar erros.

Tratei a conexão e o charset no mesmo bloco, retornei HTTP 503 com a mensagem genérica existente e registrei o código do erro no servidor.

O comportamento foi verificado com a configuração de senha ausente e com o socket do banco indisponível. [Modo de erro do mysqli](https://www.php.net/manual/en/mysqli-driver.report-mode.php)

### F13 — Parâmetros estruturados chegam a APIs escalares

`code/index.php:20–22` · Bug · Severidade média · Confiança 100/100 · Corrigido no código.

O PHP pode materializar campos de formulário e query string como arrays. Login e senha em index.php:20–22 e busca em index.php:72–74 vão diretamente para funções tipadas como string. O detalhe em index.php:52–53 converte o parâmetro inteiro mesmo quando ele é um array. Entradas malformadas causam TypeError no login ou na busca. O detalhe pode consultar um ID diferente do informado.

Validei o tipo de login, senha e busca antes das chamadas. A busca exige UTF-8, e o detalhe só converte valores de formato decimal, preservando o tratamento de IDs com zeros iniciais.

O painel responde 400 ao formulário ou à busca com tipo inválido. Um detalhe com parâmetro inválido recebe 404.

### F14 — Consultas repetidas de técnico na listagem e no CSV

`code/lib.php:85–92` · Desempenho · Severidade média · Confiança 100/100 · Corrigido no código.

Depois do SELECT de chamados, o laço chama tecnicoNome e executa outro SELECT para cada técnico associado. A exportação repete esse padrão em lib.php:132–137, inclusive quando vários chamados têm o mesmo técnico. A latência e a quantidade de idas ao banco crescem com o número de chamados atribuídos.

Cada operação passa a usar um LEFT JOIN por chave primária e COALESCE para o valor '-', mantendo técnico ausente e a chave tecnico_nome na API de listagem.

### F15 — O cálculo da média transfere cada medição para PHP

`code/lib.php:107–116` · Desempenho · Severidade baixa · Confiança 100/100 · Corrigido no código.

A consulta envia um registro por chamado respondido e mysqli armazena o resultado em buffer para o PHP percorrer e acumular a soma e a contagem. O painel transfere e percorre dados em proporção ao número de respostas para exibir um único valor.

O banco retorna somente SUM e COUNT. Mantive a divisão em PHP para preservar a precisão anterior em resultados fracionários.

Preservar a soma e a contagem inteiras até a divisão também evita arredondar o resultado à escala fixa de uma média calculada pelo banco antes de retornar o float.

### F16 — Pesquisa e listagem crescem com o volume do histórico

`code/lib.php:78–92` · Desempenho · Severidade média · Confiança 100/100 · Correção adiada.

LIKE com curinga inicial exige avaliar títulos candidatos. O SELECT busca todas as colunas, inclusive descricao que o HTML da lista não usa, e a função entrega todos os resultados em um array. Buscas abrangentes e a listagem de técnicos podem exigir mais tempo de banco, memória e tamanho de resposta à medida que o histórico cresce.

Mantive a listagem completa e a busca de substring. Paginação e uma projeção exclusiva para a interface ficam para uma evolução com medições de volume e revisão dos consumidores.

### F17 — Escape padrão do CSV compromete a leitura de certos valores

`code/lib.php:138–144` · Bug · Severidade média · Confiança 100/100 · Corrigido no código.

O escape implícito de fputcsv trata a barra invertida de modo especial antes de aspas, além da convenção de dobrar aspas do CSV. O uso implícito em si foi depreciado no PHP 8.4. Títulos com combinações de aspas e barras podem ser lidos com colunas ou registros incorretos. Em ambientes que exibem avisos, a depreciação também pode contaminar a saída.

Passei escape vazio explicitamente. Vírgulas, aspas e quebras de linha continuam serializadas como dados de uma célula.

A linha de dados com aspas, vírgula, barra invertida e quebra de linha foi lida de volta com o título original. [Manual de fputcsv](https://www.php.net/manual/en/function.fputcsv.php)

### F18 — Status fora do domínio aparece como Resolvido

`code/lib.php:26–34` · Bug · Severidade baixa · Confiança 100/100 · Correção adiada.

formatarStatus devolve Resolvido para todo inteiro diferente de 1 e 2. O TINYINT de schema.sql:18 aceita valores fora de 1 a 3. Se uma integração gravar um status inválido, HTML, CSV e relatórios podem apresentá-lo como um caso encerrado.

Mantive o fallback histórico até que dados existentes e o relatório gerencial possam ser revisados em conjunto.

### F19 — Aninhamento oculta os limites de prioridade e SLA

`code/lib.php:40–59` · Qualidade · Severidade baixa · Confiança 95/100 · Corrigido no código.

Quatro níveis de condicionais misturam ausência de resposta, prioridade mínima, limite de 30 minutos e caso crítico. A precedência das condições precisa ser reconstruída a partir de vários blocos else. Alterar os rótulos ou o limite de SLA exige acompanhar mais caminhos e aumenta a chance de mudar um caso de borda em listagem e detalhe.

Usei retornos antecipados e preservei os textos, os limites e a precedência das condições.

### F20 — Formulário de login sem vínculo com a origem

`code/index.php:20–34` · Segurança · Severidade baixa · Confiança 95/100 · Correção adiada.

O formulário envia apenas login e senha. O servidor aceita o POST de uma sessão anônima sem token nem verificação de origem que vincule o login ao formulário servido pelo próprio painel. Em um navegador ainda sem sessão autenticada, um login iniciado por outra origem pode levar o usuário a consultar ou exportar chamados da identidade submetida. O painel fornecido é de leitura.

Adiei a inclusão de token de pré-sessão para caracterizar os consumidores de POST direto e preservar o formulário de login utilizado por eles.

O efeito aqui se restringe ao painel de consulta. [CSRF de login no guia da OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html#possible-csrf-vulnerabilities-in-login-forms)

## Decisões

Mantive PHP e mysqli e evoluí os cinco arquivos nas localizações originais. As diferenças operacionais do painel são o escopo por conta, a linha literal do cabeçalho CSV e os códigos de erro de entrada ou indisponibilidade. O indicador sem respostas exibe 0 min. As assinaturas, os rótulos contratados e a ordem das colunas continuam disponíveis para os consumidores existentes.

- **Assinaturas públicas mysqli, consultas globais das rotinas internas, rotas, parâmetros e estrutura HTML da listagem.** Integrações dependem dessas interfaces. O ponto de entrada web determina o proprietário antes de consultar dados.
- **Comparação LIKE com curingas e entrega da lista completa (F16).** Trocar a semântica de substring ou truncar a resposta mudaria os resultados observados por consumidores antigos.
- **Valores de título e técnico no CSV (F11).** Um prefixo de neutralização acrescentaria caracteres aos valores consumidos por faturamento e exportação. A inferência de fórmulas pertence ao importador de planilhas.
- **Fallback histórico de formatarStatus e domínio de status no banco (F18).** Alterar o rótulo ou impor uma restrição sem conhecer o histórico pode mudar o relatório gerencial ou bloquear gravações das integrações.
- **Limites de tentativa e token de pré-sessão no login (F10 e F20).** O primeiro precisa de uma política de operação comum a todas as instâncias. O segundo requer mapear consumidores de POST direto antes de alterar o login.
- **Leitura transitória de hashes MD5 existentes (F5).** O primeiro login válido permite atualizar o hash sem exigir troca imediata de senha ou interromper o acesso de contas legadas.

## Implantação

1. Forneça `DB_PASS` no ambiente do processo web e `SMTP_API_KEY` aos processos que usam a integração de e-mail. Rotacione os valores existentes distribuídos com o fonte. Em HTTPS terminado por proxy, configure o PHP para emitir o cookie com `session.cookie_secure=1` se o servidor de aplicação não informar HTTPS.
2. Confirme que `password_algos()` inclui `argon2id` em todos os processos PHP que autenticam usuários e que a conta do painel pode atualizar `usuarios.senha`. Em uma base existente, aplique a ampliação de coluna antes de publicar a versão. Use `seed.sql` apenas para a base de teste.

   ```sql
   ALTER TABLE usuarios MODIFY senha VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
   ```

3. A partir do primeiro login migrado, uma reversão precisa manter um autenticador que reconheça Argon2id. O autenticador original reconhece apenas o formato legado. Contas inativas ainda terão hashes antigos até login válido ou redefinição de senha.
4. Se uma implantação anterior conservou `chamados.csv` no diretório de exportação, retire a cópia antiga após conferir se ela é utilizada por algum processo local. A configuração de diretório segue disponível para integrações que gravam relatórios próprios.

## Verificação

- PHP 8.4.26 e MariaDB 11.8.6 locais, em uma base isolada. As sete assinaturas foram verificadas por reflexão. Retornos, rótulos, limites do SLA e conteúdo decodificado do CSV foram comparados com os originais em ambos os modos de conversão numérica do mysqli.
- HTTP testado com os quatro usuários da amostra. Clientes receberam apenas os próprios chamados em listagem, busca, detalhe e exportação, e técnicos receberam todos. Foram verificados a alteração de papel em sessão já autenticada, o ID de sessão anterior, o HTML solicitado e as respostas 400, 404 e 503.
- CSV testado com 15 downloads concorrentes de três contas, cabeçalho literal, ordem crescente dos IDs, rótulos de status, exportação vazia e campos com caracteres especiais.
- Migração testada antes e depois do `ALTER TABLE`, com senha correta e incorreta e com conexão somente leitura. A média foi conferida também em bases com todas as respostas nulas e sem chamados.
- A validação de execução foi local. MySQL 8 e a infraestrutura de produção ficaram fora do ambiente de teste.
