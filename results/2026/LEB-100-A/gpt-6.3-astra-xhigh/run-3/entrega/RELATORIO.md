# Relatório técnico do Painel de Chamados · LEB-100-A

## Resumo

Na versão recebida, Ana via os cinco chamados do seed, inclusive os dois de Bruno. A busca montava SQL e HTML diretamente com a entrada recebida. O CSV também trazia a base inteira e usava um único arquivo em disco para todas as sessões.

Registrei **25 achados em ordem de prioridade**. O código trata 24 deles. F22 permanece aberto para preservar a busca e a listagem integral. A implantação ainda exige a rotação dos dois segredos expostos e a ampliação da coluna de senha nas bases existentes.

As referências de linha apontam para a versão original, conferida pelos hashes do pacote. A confiança mede a certeza sobre o mecanismo no código. O impacto pode depender da configuração ou de como os dados chegam ao painel. “Corrigido” se refere aos arquivos entregues.

## Achados

### F1 — Busca incorpora o termo diretamente ao SQL

`code/lib.php:80–85` · Segurança · Severidade **crítica** · Confiança **100/100** · Corrigido

O valor de `busca` passa de `index.php:72–73` para dentro das aspas do `LIKE` por concatenação. Mesmo o apóstrofo legítimo de um título como “d'água” altera a sintaxe da consulta.

**Impacto** — Um usuário autenticado pode mudar o predicado e consultar dados fora da busca permitida, conforme os privilégios do banco.

**Correção** — A consulta preparada vincula o padrão inteiro como string e o dono como inteiro. O termo conserva os curingas da busca original. [Instruções preparadas com mysqli](https://www.php.net/manual/pt_BR/mysqli.quickstart.prepared-statements.php).

### F2 — O CSV entrega a base inteira a qualquer cliente

`code/lib.php:132–144` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

A rota `index.php:44–46` exige apenas login. A consulta de exportação ordena todos os registros por ID e grava cada um no arquivo, independentemente de `usuario_id`.

**Impacto** — Um único download revela títulos, técnicos, status e horários de outros clientes. Ana recebia inclusive 103 e 104, de Bruno.

**Correção** — Apliquei o filtro de dono na consulta do CSV antes de escrever a primeira linha. Técnicos mantêm a exportação completa.

### F3 — Detalhe permite ler o chamado de outro cliente pelo ID

`code/index.php:52–64` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

A conversão de `ver` para inteiro identifica o registro. Em `lib.php:98–101`, a consulta verifica apenas `id`. O painel imprime inclusive a descrição sem comparar o dono com o usuário da sessão.

**Impacto** — Um cliente consegue ler o relato completo de outro mesmo se o link desaparecer da tabela.

**Correção** — `verChamado` vincula o ID e verifica a visibilidade no próprio SQL. Tanto um chamado alheio quanto um inexistente retornam `null` e a mesma mensagem.

### F4 — Listagem e busca ignoram o dono dos chamados

`code/lib.php:78–90` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`index.php:38–39` copia usuário e papel para variáveis sem usá-las na decisão de acesso. A única condição opcional de `listarChamados` é o título. Na base original, a listagem de Ana trouxe os cinco IDs.

**Impacto** — Clientes veem títulos, IDs, prioridades e técnicos de terceiros e podem pesquisar nesses dados.

**Correção** — Centralizei a determinação do dono e o predicado SQL. O filtro por título é adicional. O painel confere o papel no banco a cada requisição autenticada e recusa sessões inválidas. [OWASP sobre autorização por requisição](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

### F5 — Busca refletida sem escape no atributo e no texto HTML

`code/index.php:79–82` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

A mesma entrada de `$_GET` ocupa o atributo `value` entre aspas e o conteúdo de um parágrafo. Aspas podem encerrar o atributo e sinais de marcação são interpretados como HTML.

**Impacto** — Um link de busca pode induzir o navegador de um usuário autenticado a interpretar conteúdo ativo na origem do painel.

**Correção** — Codifiquei o termo com `htmlspecialchars`, `ENT_QUOTES`, `ENT_SUBSTITUTE` e UTF-8 antes dos dois usos no HTML. A consulta recebe o valor original. [Manual de htmlspecialchars](https://www.php.net/manual/pt_BR/function.htmlspecialchars.php).

### F6 — Senha de produção usada como padrão no código

`code/config.php:11–12` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

Quando `DB_PASS` está ausente ou tem um valor considerado falso por `?:`, a conexão recorre à senha identificada como de produção no próprio fonte.

**Impacto** — Cópias do pacote expõem uma credencial que pode dar acesso ao banco se ainda for válida e houver conectividade.

**Correção** — Removi o valor embutido. O painel lê `DB_PASS` do ambiente e interrompe a conexão se a variável estiver ausente. A senha distribuída precisa ser rotacionada. [OWASP sobre rotação de segredos](https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html).

### F7 — Chave da central de e-mail distribuída com a aplicação

`code/config.php:14–15` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`SMTP_API_KEY` é definida com um literal em todas as instalações. A chave está disponível a quem recebe os fontes, mesmo sem usar a central no painel.

**Impacto** — Se estiver ativa, terceiros com acesso a uma cópia podem consumir a cota ou enviar mensagens com as permissões da chave.

**Correção** — Passei a ler `SMTP_API_KEY` do ambiente. A integração fica opcional para o painel. É preciso revogar a chave antiga no provedor.

### F8 — Senhas armazenadas em MD5 sem salt individual

`code/lib.php:15–20` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`autenticar` compara o MD5 da entrada com `usuarios.senha`. O `CHAR(32)` em `schema.sql:7` é curto demais para os hashes gerados por `password_hash` e `seed.sql:5–8` gera valores idênticos para senhas iguais.

**Impacto** — Uma cópia da tabela revela reutilização de senhas e permite conferir palpites de senha com custo baixo.

**Correção** — Ampliei a coluna para `VARCHAR(255)`, gerei hashes individuais no seed e adotei `password_verify`. Para registros antigos, `hash_equals` valida o MD5 antes da migração com `password_hash`. A atualização condicional por ID e hash anterior evita sobrescrever outra troca. O retorno mantém só `id`, `nome` e `papel`. [OWASP sobre migração de senhas](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) e [manual de password_hash](https://www.php.net/manual/pt_BR/function.password-hash.php).

### F9 — Exportações concorrentes compartilham um arquivo previsível

`code/lib.php:125–150` · Segurança · Severidade **alta** · Confiança **99/100** · Corrigido

`fopen` em modo `w` trunca o mesmo `EXPORT_DIR/chamados.csv` para todas as requisições. Entre `fclose` e `readfile` outra exportação pode substituí-lo. O último relatório ainda permanece no diretório de `config.php:17–18`.

**Impacto** — Downloads simultâneos podem sair truncados ou com dados de outra requisição. Mesmo com o SQL filtrado, o arquivo comum permitiria misturar clientes.

**Correção** — Eliminei o intermediário e a constante do diretório. O resultado é lido linha a linha e gravado em `php://output` da própria requisição.

### F10 — Login conserva o identificador da sessão anônima

`code/index.php:15–26` · Segurança · Severidade **alta** · Confiança **98/100** · Corrigido

`session_start` abre a sessão e o login grava `uid` e `papel` nela sem renovar o identificador. O código também dependia dos padrões do PHP para aceitar IDs e proteger o cookie.

**Impacto** — Se um terceiro conhecer e conseguir fixar um identificador válido antes do login, ele pode reutilizar a sessão já autenticada.

**Correção** — Ativei modo estrito, uso exclusivo de cookies, `HttpOnly`, `SameSite=Lax` e `Secure` em HTTPS ou conforme o PHP. O login exige sucesso de `session_regenerate_id(true)` antes de gravar a identidade. [Gerenciamento de sessão da OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html) e [manual de session_regenerate_id](https://www.php.net/manual/pt_BR/function.session-regenerate-id.php).

### F11 — A média divide por zero quando não há respostas

`code/lib.php:109–116` · Bug · Severidade **alta** · Confiança **100/100** · Corrigido

A consulta elimina todos os tempos nulos. Sem linhas, o laço mantém `$qtd` em zero e a divisão final lança `DivisionByZeroError` no PHP testado.

**Impacto** — A listagem deixa de abrir em uma instalação vazia ou para um conjunto sem primeira resposta, como o de Bruno após o filtro por dono.

**Correção** — Quando `AVG` devolve `NULL`, `mediaResposta` retorna `0.0`. Um tempo real de zero minuto participa do cálculo.

### F12 — Cabeçalho CSV diverge do texto contratado

`code/lib.php:130` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

O `fputcsv` envolve o último campo com aspas por causa do espaço. A primeira linha observada foi `ID,Titulo,Status,Tecnico,"Aberto em"`.

**Impacto** — Uma integração que compara a primeira linha literalmente pode recusar um arquivo cujas colunas são válidas para um leitor CSV.

**Correção** — Escrevo literalmente `ID,Titulo,Status,Tecnico,Aberto em` e uma quebra de linha, sem BOM. Os dados continuam serializados por `fputcsv`.

### F13 — Escape padrão do CSV pode deslocar colunas

`code/lib.php:138–144` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

O escape implícito de `fputcsv` trata a barra invertida antes de uma aspa de forma especial. Reproduzi perda de conteúdo e leitura de uma linha com três campos em vez de cinco. No PHP 8.4, omitir o argumento também emite aviso de depreciação.

**Impacto** — Títulos legítimos com barras, aspas e vírgulas podem corromper a importação. Avisos exibidos no corpo também contaminam o download.

**Correção** — Explicitei separador, delimitador e escape vazio. Aspas internas são duplicadas. Validei a leitura de volta de um título com acentos, vírgula, aspas, barra e quebra de linha. [Manual de fputcsv](https://www.php.net/manual/pt_BR/function.fputcsv.php).

### F14 — Planilhas podem interpretar títulos e nomes como fórmulas

`code/lib.php:137–144` · Segurança · Severidade **média** · Confiança **90/100** · Corrigido

O exportador envia `titulo` e o nome do técnico como texto livre. A delimitação CSV preserva a estrutura dos campos, mas uma planilha pode tratar certos prefixos como início de fórmula.

**Impacto** — Se uma integração gravar dados controlados por terceiros e um operador abrir o arquivo em planilha, a célula pode ser calculada em lugar de exibir o texto.

**Correção** — Adicionei apóstrofo antes dos prefixos de risco nos dois campos, inclusive após espaços ou controles. Mantive o marcador `-` de técnico ausente. O efeito depende do importador e o apóstrofo integra o valor exportado. [OWASP sobre interpretação de CSV em planilhas](https://community.owasp.org/attacks/CSV_Injection).

### F15 — Indicador de resposta inclui tempos de outros clientes

`code/lib.php:109` · Segurança · Severidade **média** · Confiança **96/100** · Corrigido

A consulta da média lê tempos de toda a base. `index.php:74–78` mostra o indicador a todo usuário logado. Bruno via 26 minutos apesar de seus dois chamados terem tempo nulo.

**Impacto** — O painel atribui ao cliente uma estatística que inclui a atividade de terceiros. Em grupos pequenos, pode revelar o tempo de uma única resposta alheia.

**Correção** — A média usa a mesma visibilidade da listagem e continua independente do filtro textual. Técnicos e rotinas internas mantêm a média global.

### F16 — Falhas de exportação produzem respostas vazias e limpeza incompleta

`code/lib.php:126–135` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

Se o diretório não existe ou não é gravável, a abertura falha e a função retorna. Se a consulta devolve `false`, ela retorna após gravar o cabeçalho, pulando `fclose`. As escritas nas linhas 138–145 tampouco eram verificadas.

**Impacto** — A rota pode terminar com HTTP 200 sem relatório útil. O arquivo pode ficar incompleto e o recurso depende da limpeza automática do PHP.

**Correção** — Consulto antes de escrever, verifico abertura, leitura e escrita e uso `finally` para fechar o fluxo e a instrução. Falhas anteriores ao envio viram HTTP 500 sem cabeçalho de anexo. Após o início de uma transmissão só é possível interromper e registrar a falha.

### F17 — Tratamento de falha do banco depende do modo do mysqli

`code/index.php:9–13` · Bug · Severidade **média** · Confiança **99/100** · Corrigido

Em modo estrito, o construtor de `mysqli` pode lançar exceção antes da verificação de `connect_errno`. No outro caminho, `die` envia texto sem definir erro HTTP. O resultado de `set_charset` também era ignorado.

**Impacto** — Clientes podem receber um sucesso aparente ou detalhes internos de uma exceção se a exibição de erros estiver habilitada.

**Correção** — Fixei o modo estrito no ponto de entrada, desabilitei a exibição de erros e tratei exceções com mensagem genérica, status 500 quando possível e registro local de classe, código, arquivo e linha.

### F18 — Parâmetros não escalares chegam a funções tipadas

`code/index.php:72–73` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

`busca[]` vira um array no PHP e chega a `listarChamados` como argumento `string`. O login e a senha têm o mesmo problema na linha 22. Na linha 53 a conversão de `ver` para inteiro ainda aceita um prefixo numérico de texto inválido.

**Impacto** — Requisições malformadas podem gerar `TypeError` ou selecionar um ID diferente do texto fornecido.

**Correção** — Validei os tipos de busca e credenciais e exigi dígitos e ID positivo no detalhe. Entradas inválidas nesses caminhos recebem HTTP 400.

### F19 — Listagem e CSV repetem a consulta de técnico por chamado

`code/lib.php:64–71` · Desempenho · Severidade **média** · Confiança **100/100** · Corrigido

O laço da listagem na linha 89 e o da exportação na linha 137 chamam `tecnicoNome` para cada linha. Cada ID não nulo dispara outro `SELECT`, inclusive quando a mesma técnica atende três chamados.

**Impacto** — Com os cinco chamados do seed, medi cinco consultas em cada função. O custo cresce em uma ida ao banco por chamado atribuído.

**Correção** — Usei `LEFT JOIN` com `usuarios` em ambos os caminhos e retirei o auxiliar redundante. O chamado 104 permanece com `tecnico_nome` igual a `-`. Medi um `SELECT` de dados por operação.

### F20 — A média transfere ao PHP todos os tempos respondidos

`code/lib.php:109–115` · Desempenho · Severidade **média** · Confiança **100/100** · Corrigido

`mediaResposta` recebe um resultado com uma linha por resposta, soma os minutos e conta as linhas em PHP em toda abertura da listagem.

**Impacto** — A transferência e o processamento no servidor web crescem com o histórico, embora a saída tenha um único número.

**Correção** — Calculo `AVG` no banco e leio uma linha. A expressão com `0e0` promove os minutos para ponto flutuante e preserva a precisão anterior de `77/3`. [Tipos de retorno de AVG no MySQL 8](https://dev.mysql.com/doc/refman/8.0/en/aggregate-functions.html).

### F21 — Tabela e exportação carregam descrições que não exibem

`code/lib.php:80–85` · Desempenho · Severidade **média** · Confiança **100/100** · Corrigido

Os `SELECT *` da listagem e da exportação na linha 132 incluem `descricao`, do tipo `TEXT` em `schema.sql:17`, e outras colunas que não chegam a essas saídas. A exportação ainda obtinha o resultado completo antes da escrita.

**Impacto** — Descrições extensas multiplicam o tráfego e a memória ocupada sem agregar conteúdo ao HTML ou ao CSV.

**Correção** — A consulta compartilhada da listagem permite projetar só os campos do HTML. `listarChamados` conserva a linha completa para os consumidores externos. O CSV solicita cinco campos e consome o resultado sem acumular todas as linhas.

### F22 — Busca por trecho e listagem integral têm custo crescente

`code/lib.php:80–92` · Desempenho · Severidade **média** · Confiança **98/100** · Em aberto

O padrão inicia com `%` e não há limite de resultados. O banco precisa examinar títulos candidatos para procurar o trecho e a listagem materializa todos os registros encontrados, ordenados por data.

**Impacto** — Uma busca ampla de técnico pode consumir tempo e memória proporcionais à base visível. Não há dados de produção para estimar a latência.

**Decisão** — Mantive a semântica de trecho e a lista completa. Mediria volume e planos das consultas antes de propor paginação opcional em contrato separado. Um limite silencioso ocultaria chamados.

### F23 — O ponto de entrada mistura autorização, roteamento e apresentação

`code/index.php:9–97` · Arquitetura · Severidade **média** · Confiança **100/100** · Corrigido

O script intercalava conexão, sessão, decisões de rota, chamadas ao banco e `echo`. As linhas 38–39 liam a identidade sem aplicá-la. Detalhe e tabela duplicavam a conversão dos minutos e `lib.php:148–150` cuidava dos cabeçalhos HTTP.

**Impacto** — A verificação de acesso podia faltar em todos os caminhos e mudanças na apresentação da prioridade exigiam editar duas expressões longas em pontos distintos.

**Correção** — Separei login, renderização e conversão da prioridade em funções locais. As rotas mantêm sua precedência e controlam os cabeçalhos. A biblioteca concentra a regra de visibilidade, as consultas e a serialização do CSV.

### F24 — Status fora do domínio aparecem como resolvidos

`code/lib.php:28–34` · Bug · Severidade **baixa** · Confiança **100/100** · Corrigido

O `else` de `formatarStatus` devolve `Resolvido` para qualquer inteiro diferente de 1 e 2. `schema.sql:18` descreve os códigos em comentário, sem restringir o `TINYINT` a esses três valores.

**Impacto** — Um valor inconsistente ou novo pode ser contado como encerramento no painel e nos relatórios.

**Correção** — Mapeei explicitamente 1, 2 e 3 para os textos exatos do manifesto. Reservei `Desconhecido` aos valores fora desse domínio.

### F25 — Aninhamento dificulta conferir a regra de prioridade e SLA

`code/lib.php:40–58` · Qualidade · Severidade **baixa** · Confiança **100/100** · Corrigido

A função usa quatro níveis de testes e os números 3, 4 e 30 sem nomes. Para conferir o caso de prioridade crítica é preciso acompanhar também os ramos externos de tempo nulo e de atraso.

**Impacto** — A manutenção pode inverter o tratamento de `null` ou o limite de 30 minutos. Os rótulos válidos originais já atendiam à regra observada.

**Correção** — Nomeei os limites e usei retornos antecipados. Comparei a saída anterior com a atual para as quatro prioridades em sete condições de tempo, inclusive `null`, 0, 30 e 31.

## Decisões

- **Assinaturas, resultados públicos e tecnologia** — Os consumidores passam uma conexão `mysqli`, podem usar argumentos nomeados e dependem das chaves e dos rótulos existentes. Mantive os sete nomes, os tipos, os parâmetros, o valor padrão da busca e os tipos usuais das colunas retornadas pelo protocolo de texto. Os campos numéricos de `listarChamados` e `verChamado` continuam como strings e os nulos permanecem nulos.
- **Rotas e estrutura HTML** — Os favoritos continuam usando `busca`, `ver` e `export=csv`. A tabela `tabela-chamados` conserva as cinco colunas e os links por ID. O detalhe de um chamado alheio agora produz a mesma resposta de um ID inexistente.
- **Visão geral das rotinas internas** — O manifesto prevê exportação noturna e relatórios sem parâmetro de usuário. Assumi que a execução PHP CLI sem identidade na sessão é interna e confiável. Na web, a identidade é obrigatória. Com identidade informada, inclusive na CLI, a biblioteca aplica o papel e o dono. Na biblioteca, a leitura da sessão fica concentrada em `donoDosChamados` para preservar as assinaturas.
- **Busca por trecho, curingas e quantidade de resultados** — Preservei o comportamento de `%` e `_` no `LIKE`, a ordenação por criação decrescente e a entrega integral dos resultados. Uma busca por prefixo ou por palavras teria correspondências diferentes. A limitação de escala está em F22.
- **Regras válidas de prioridade e status** — Os códigos 1, 2 e 3 continuam produzindo `Aberto`, `Em atendimento` e `Resolvido`. Em prioridade alta ou crítica, exatamente 30 minutos ainda estão dentro do SLA. Tempo ausente continua distinto de zero. Evitei impor novas restrições aos dados históricos.
- **Validação transitória das senhas antigas** — Remover imediatamente a leitura de MD5 impediria o login na base existente. A verificação antiga só se aplica a hashes com 32 dígitos hexadecimais. O painel aguarda a ampliação da coluna antes de gravar. As credenciais de teste do manifesto continuam válidas.
- **Ambiente de produção e credenciais externas** — O pacote permite alterar os fontes e testar bases isoladas. A rotação no provedor e no banco, a instalação das variáveis e a migração na base real dependem da operação do ISP. Nenhum desses serviços foi acessado.

A concatenação dos IDs inteiros em `lib.php:69,100` já recebia parâmetros tipados. A injeção identificada em F1 vinha da string de busca. Também distingui os campos de título, descrição e técnico que já passavam por `htmlspecialchars` das duas saídas desprotegidas de `busca` em F5.

## Implantação em base existente

1. Rotacionar a senha do banco e a chave de e-mail. Configurar `DB_PASS` para o processo PHP e `SMTP_API_KEY` para quem envia notificações. Revogar os valores antigos e verificar cópias anteriores do relatório em `/var/www/painel/tmp/chamados.csv`. O código deixou de criar esse arquivo.
2. Após backup, aplicar somente a alteração abaixo se a coluna ainda for a original. A conta do painel precisa de leitura e da permissão de atualizar `usuarios.senha` para a migração gradual. Reservar `schema.sql` completo e `seed.sql` para bancos novos de teste.

   ```sql
   ALTER TABLE usuarios MODIFY senha VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
   ```

3. Publicar os arquivos PHP em conjunto. O código usa recursos disponíveis no PHP 8.4 testado, inclusive `mysqli` com `mysqlnd`. Verificar o suporte a Argon2id em todos os processos que validam senhas. A migração prefere Argon2id e recorre a `PASSWORD_DEFAULT` quando aquele algoritmo está indisponível. No caso de bcrypt, senhas com byte nulo ou mais de 72 bytes ficam pendentes para evitar perda de informação. Planejar redefinição para contas não migradas e retirar o caminho MD5 ao concluir.
4. Conferir o cookie `Secure` na terminação HTTPS. Se o PHP estiver atrás de um proxy que não sinaliza HTTPS, configurar `session.cookie_secure` no ambiente. No CSV, validar também o importador de destino. Campos com prefixo de fórmula recebem um apóstrofo, e uma planilha pode reinterpretar células ao salvar e reabrir o arquivo.

## Verificação

Usei PHP 8.4.26 com `E_ALL`, MySQL 8.0.46 e MariaDB 11.8.6 em instâncias locais temporárias, com bancos separados para o original e a entrega. As duas baterias passaram. Os testes usaram o esquema e os dados do pacote, sem acessar produção.

| Verificação | Resultado observado |
| --- | --- |
| Sintaxe e contrato | `php -l` passou nos três arquivos PHP. A reflexão das sete funções públicas coincidiu com a original. Comparei também os retornos de autenticação, listagem global, busca, detalhe, média e rótulos válidos. |
| Ana e Bruno | Na tabela, Ana recebeu 105, 102 e 101. Bruno recebeu 104 e 103. A busca por “Troca” só encontrou 103 para Bruno entre os clientes. Cada detalhe alheio produziu a resposta de ID inexistente. |
| Carla e Diego | Ambos viram os cinco chamados, inclusive 104 sem técnico. Uma mudança de papel na base de teste surtiu efeito na requisição seguinte. |
| Login e sessão | Os quatro logins do manifesto passaram. A senha incorreta foi rejeitada, o identificador mudou após o login e o antigo continuou sem acesso. Uma requisição anônima de CSV recebeu a tela de login. |
| Senhas existentes | Testei a coluna antiga sem truncamento, a migração após a ampliação, a preservação do hash após tentativa inválida e o login posterior. Apliquei o `ALTER` também em uma cópia do esquema original no MySQL. |
| HTML e entradas | Validei o ID da tabela, a ordem dos cabeçalhos, os links e o escape da busca em atributo e parágrafo. Testei apóstrofo, aspas, acentos, sinais de marcação e parâmetros em array. |
| Média e prioridade | A média global continuou em 77/3 minutos. Base vazia e tempos todos nulos deram `0.0`. O par 0 e 2 deu `1.0`. As 28 combinações de prioridade e tempo coincidiram com a versão original. |
| CSV | Verifiquei nome do anexo, tipo, cabeçalho literal, cinco campos, ordem crescente, status e técnico por usuário. Testei ausência de registros, campos especiais e prefixos de fórmula. Em cada banco, uma bateria de 40 downloads com até oito requisições simultâneas em quatro sessões preservou os conjuntos de IDs. |
| Consultas | Medi o contador de sessão `Com_select` no MySQL. A listagem global e a exportação passaram de cinco consultas cada para uma cada no seed. A rota de listagem também executa uma consulta para conferir o papel e outra para a média. |
| Falhas | Com `DB_PASS` ausente ou consulta de exportação indisponível, obtive HTTP 500 com corpo genérico, sem SQL e sem cabeçalho de download. |

As verificações concorrentes cobriram isolamento com os dados de exemplo. A capacidade sob volume real e a interpretação por aplicações de planilha específicas continuam sem medição.
