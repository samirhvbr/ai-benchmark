# Relatório técnico do Painel de Chamados

**LEB-100-A · versão 1.1**  
Matriz SHA-256 `68088abdb7bc54fa949be972b5cf1f89c2c1c3c9f95b6e472385a6fa084c8625`

## Resumo

O login funcionava, mas as consultas não usavam a identidade para restringir chamados. A busca também misturava texto do usuário com SQL e HTML. A correção concentra a autorização nas leituras, separa os dados das instruções SQL e protege a saída. A lista e o CSV passaram de cinco consultas cada para uma no banco de teste.

Dos **24 achados**, **23 receberam correção no código**. A listagem ainda materializa o conjunto completo (F21). A implantação requer configurar e trocar os segredos expostos e ampliar a coluna de senhas da base existente. A validação ocorreu em ambiente isolado.

## Achados por prioridade

As referências apontam para as **linhas originais** do pacote. A confiança mede a existência do problema. A validade atual das credenciais e a ocorrência de incidentes em produção não foram verificadas. O estado de correção descreve os arquivos entregues.

### F1 — Injeção de SQL na busca por título

`code/lib.php:80–85` · Segurança · Severidade **crítica** · Confiança **100/100** · Corrigido

`listarChamados` interpola `$busca` entre aspas no `LIKE` e envia a string completa a `query`. O termo vem de `code/index.php:72–73`. Até um apóstrofo em um título pode encerrar o literal. Um usuário autenticado pode alterar a lógica da consulta e obter dados fora do filtro, conforme as permissões do banco.

Passei o padrão inteiro, incluindo os dois `%` externos, como parâmetro de `LIKE ?` com `prepare` e `bind_param`. Apenas trechos internos definem a estrutura da consulta. O [manual do mysqli sobre consultas preparadas](https://www.php.net/manual/en/mysqli.quickstart.prepared-statements.php) explica a separação entre instrução e parâmetros.

### F2 — Detalhe de chamado sem verificação de propriedade (IDOR)

`code/lib.php:98–101` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`code/index.php:52–57` converte `ver` para inteiro. `verChamado` usa somente esse identificador no `WHERE`. A conversão valida o tipo, mas o código ignora o dono e o papel da sessão. Qualquer cliente autenticado podia ler a descrição completa de um chamado alheio.

A consulta combina o ID com a regra de visibilidade. Um chamado fora do escopo retorna `null` e a mesma página de um ID inexistente. Técnicos continuam com acesso integral.

### F3 — Listagem e busca misturam chamados de clientes diferentes

`code/lib.php:78–91` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

As linhas 38–39 de `code/index.php` leem `uid` e `papel`, mas a chamada na linha 73 não os utiliza. A consulta original seleciona todos os chamados ou aplica apenas o filtro de título. Clientes viam títulos, IDs, status, prioridades e técnicos de terceiros na tabela e nos resultados da pesquisa.

Centralizei a autorização em `donoDosChamados` e `consultarChamados`. Para clientes, o banco exige `c.usuario_id` igual ao ID da sessão, inclusive na busca. Para técnicos, o filtro de proprietário fica inativo. A web rejeita contextos incompletos ou com papel desconhecido. A [orientação da OWASP sobre autorização](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) fundamenta a verificação por objeto em cada acesso.

### F4 — Download CSV sem restrição por cliente

`code/lib.php:132–144` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

A rota de `code/index.php:44–47` chama `exportarCsv` diretamente. O `SELECT` próprio da exportação só ordena por ID. Filtrar a tela isoladamente deixaria essa outra consulta aberta. Um cliente podia baixar de uma vez títulos, status, responsáveis e datas de toda a base.

Apliquei a mesma autorização da lista antes de emitir o CSV. Mantive a ordem crescente de ID e a exportação completa para técnicos e processos internos de linha de comando sem sessão.

### F5 — Senha de produção do banco embutida na configuração

`code/config.php:11–12` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`DB_PASS` contém uma senha identificada como de produção. O operador `?:` também a seleciona silenciosamente quando a variável está ausente, vazia ou vale a string zero. Quem recebe o fonte recebe o segredo. Se ele ainda for válido e o banco estiver acessível, a conta do painel pode ser usada indevidamente.

Removi o valor embutido. O painel lê `DB_PASS` do ambiente e falha antes da conexão quando a variável está ausente. A troca da credencial no servidor continua pendente.

### F6 — Chave da central de e-mail versionada

`code/config.php:14–15` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`SMTP_API_KEY` recebe um literal fixo em toda instalação. O painel fornecido não contém o cliente de envio, mas distribui a chave com o código. Se a chave ainda estiver ativa, uma cópia do pacote pode permitir o uso da conta de envio dentro das permissões concedidas.

Conservei o nome da constante e passei a ler `SMTP_API_KEY` do ambiente. A listagem independe do serviço de e-mail. A revogação da chave antiga cabe à operação.

### F7 — XSS refletido em dois pontos da pesquisa

`code/index.php:79–82` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`$busca` é inserida sem codificação tanto no atributo `value` delimitado por aspas duplas quanto no texto de “Resultados para”. O escape aplicado aos títulos da tabela não cobre esses dois pontos. Ao abrir um link de pesquisa, o navegador de um usuário autenticado podia interpretar o termo como marcação ou código na origem do painel.

Codifiquei o termo para HTML com `htmlspecialchars`, `ENT_QUOTES`, `ENT_SUBSTITUTE` e UTF-8. Reutilizo o resultado nos dois contextos e preservo o texto original para a consulta. O [manual de htmlspecialchars](https://www.php.net/manual/pt_BR/function.htmlspecialchars.php) descreve a conversão dos dois tipos de aspas.

### F8 — Senhas armazenadas com MD5 sem salt individual

`code/lib.php:15–19` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`autenticar` calcula um MD5 determinístico e compara o resultado no banco. `code/schema.sql:7` limita `senha` a 32 caracteres e `code/seed.sql:4–8` repete esse formato. Senhas iguais geram valores iguais. Se a tabela vazar, a rapidez do cálculo reduz o custo de testar palpites. A coluna original também é curta demais para os novos hashes.

Ampliei `senha` para `VARCHAR(255)` e gerei hashes bcrypt individuais para o seed. `password_verify` valida os hashes modernos. Só um registro legado de 32 dígitos hexadecimais usa a comparação antiga com `hash_equals`. Após login válido e ampliação da coluna, `password_hash` gera o substituto. O `UPDATE` confere o ID e o hash anterior, e o retorno público exclui a senha. A estratégia segue a [orientação da OWASP para atualização de hashes antigos](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) e utiliza a [verificação nativa do PHP](https://www.php.net/manual/pt_BR/function.password-verify.php).

### F9 — Identificador de sessão preservado após o login

`code/index.php:15–26` · Segurança · Severidade **alta** · Confiança **99/100** · Corrigido

O login grava `uid` e `papel` na sessão que já existia antes de verificar a senha. O código não troca seu identificador ao elevar os privilégios. Se outra pessoa conhecer ou tiver fixado esse identificador antes do login, poderá reutilizá-lo como sessão autenticada.

Ativei o modo estrito e o uso exclusivo de cookies com `HttpOnly`, `SameSite=Lax` e `Secure` sob HTTPS ou configuração prévia. O login exige sucesso de `session_regenerate_id(true)` antes de gravar a identidade. O [manual do PHP sobre sessões](https://www.php.net/manual/pt_BR/session.security.ini.php) detalha as proteções do cookie e os limites do modo estrito.

### F10 — Exportações concorrentes usam o mesmo arquivo persistente

`code/lib.php:125–150` · Segurança · Severidade **alta** · Confiança **100/100** · Corrigido

`EXPORT_DIR` em `code/config.php:18` leva todas as requisições a `chamados.csv`. O modo `w` trunca o arquivo e `readfile` reabre o mesmo caminho após o fechamento. Outra requisição pode gravar ali nesse intervalo. O arquivo também permanece após a resposta. Downloads simultâneos podem sair truncados ou trocados entre sessões, mesmo com consultas filtradas. A gravação ainda depende de um diretório fixo com permissão de escrita.

Substituí o arquivo comum por `php://output` de cada requisição. A exportação lê as colunas necessárias com `bind_result` e `fetch`, linha a linha, sem `readfile` nem diretório de exportação.

### F11 — Divisão por zero quando não há primeira resposta

`code/lib.php:109–116` · Bug · Severidade **alta** · Confiança **100/100** · Corrigido

O filtro exclui os minutos nulos. Se não sobrar linha, `$qtd` permanece zero e a função executa `$soma / $qtd`. A listagem chama a função incondicionalmente em `code/index.php:74`. Reproduzi `DivisionByZeroError` no PHP 8.4. Uma base vazia ou um conjunto como o de Bruno, com duas respostas pendentes, impedia a geração da página quando avaliado isoladamente.

Usei `COALESCE(AVG(...), 0)` e retorno `float`. Sem amostras o valor é `0.0`. Um tempo registrado de zero minutos continua participando da média.

### F12 — Indicador de resposta inclui dados de outros clientes

`code/lib.php:107–116` · Bug · Severidade **média** · Confiança **98/100** · Corrigido

`mediaResposta` seleciona todas as respostas não nulas sem considerar a sessão. O painel de Bruno mostrava 26 minutos arredondados, embora nenhum chamado dele tivesse uma primeira resposta. O indicador atribui ao cliente tempos de terceiros e revela informação agregada de outro conjunto de chamados.

Apliquei a regra de propriedade à média. Mantive o indicador independente da busca textual, como no painel anterior, e global para técnicos.

### F13 — Falhas de exportação podem deixar saída vazia ou parcial

`code/lib.php:125–146` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

O código abre o arquivo antes de consultar. Se `query` devolver `false` na linha 133, sai sem executar `fclose` na linha 146. A falha de `fopen` também causa retorno silencioso e os resultados de `fputcsv` são ignorados. O consumidor pode receber uma resposta vazia ou incompleta sem indicação de erro. O PHP pode liberar o recurso ao sair do escopo, mas isso não recupera o conteúdo truncado.

Executo a consulta antes de abrir a saída e verifico abertura, leitura e escrita. Um bloco `finally` fecha a saída e o statement. Falhas anteriores ao envio podem produzir HTTP 500. Bytes já transmitidos não podem ser recolhidos.

### F14 — Cabeçalho CSV diverge do contrato literal

`code/lib.php:130` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

`fputcsv` coloca aspas em campos com espaço. A primeira linha observada era `ID,Titulo,Status,Tecnico,"Aberto em"`. A comparação literal usada por um importador pode rejeitar um arquivo que um leitor CSV convencional aceitaria.

Escrevo exatamente `ID,Titulo,Status,Tecnico,Aberto em` seguido de LF, inclusive quando não há chamados. Os registros continuam passando pelo serializador CSV.

### F15 — Escape implícito do CSV pode fundir colunas

`code/lib.php:138–144` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

`fputcsv` usa o escape padrão com barra invertida. Reproduzi o caso de um campo terminado nessa barra. Na releitura com o escape padrão, a aspa de fechamento e o status seguinte foram incorporados ao título. Um registro pode perder a separação das cinco colunas. O PHP 8.4 também emitiu avisos de depreciação para o argumento omitido.

Passei vírgula, aspas duplas e escape vazio explicitamente a `fputcsv`. As aspas internas são duplicadas e as barras são dados literais. O [manual de fputcsv](https://www.php.net/manual/pt_BR/function.fputcsv.php) recomenda o escape vazio para preservar os campos na leitura posterior.

### F16 — Erros do banco atravessam o tratamento da página

`code/index.php:9–13` · Bug · Severidade **média** · Confiança **98/100** · Corrigido

O teste de `connect_errno` só ocorre depois de `new mysqli`. Com exceções habilitadas, o construtor pode interromper a execução antes do teste. Também faltava tratamento comum para os erros das consultas, como em `code/lib.php:85–88`. Dependendo do modo do driver e de `display_errors`, falhas podem resultar em um corpo de erro com detalhes internos ou em uma mensagem de falha com status HTTP de sucesso.

Defini o modo estrito do `mysqli` no ponto de entrada web. O tratador registra classe, código e localização da falha e, se a resposta ainda não começou, devolve HTTP 500 com texto genérico.

### F17 — Parâmetros em formato inesperado quebram as rotas

`code/index.php:72–73` · Bug · Severidade **média** · Confiança **100/100** · Corrigido

O PHP permite que parâmetros cheguem como arrays. `busca` passa diretamente para uma função que espera `string`, como `login` e `senha` na linha 22. Na linha 53, o cast de `ver` aceita inclusive um prefixo numérico com sufixo inválido. Uma requisição malformada pode causar `TypeError` ou selecionar por engano um ID diferente do parâmetro informado.

Centralizei a leitura de parâmetros textuais e devolvo HTTP 400 para arrays. `ver` exige dígitos em toda a string, ou recebe a mesma página de chamado ausente.

### F18 — Consultas N+1 para nomes de técnicos na lista e no CSV

`code/lib.php:87–90` · Desempenho · Severidade **média** · Confiança **100/100** · Corrigido

Cada iteração da lista e do exportador em `code/lib.php:136–138` chama `tecnicoNome`. Nas linhas 64–71, a função consulta `usuarios` para cada ID não nulo, mesmo quando o técnico se repete. Com cinco chamados e quatro atribuições, medi cinco `SELECT`s por operação. O número de idas ao banco cresce com o total de chamados atribuídos.

Substituí as consultas no laço por `LEFT JOIN usuarios` e `COALESCE` nas duas leituras. Cada operação executou um `SELECT` e o chamado 104, sem técnico, continuou visível com `-`.

### F19 — Títulos e nomes podem ser interpretados como fórmulas no CSV

`code/lib.php:138–144` · Segurança · Severidade **média** · Confiança **85/100** · Corrigido

O CSV entrega título e nome do técnico diretamente a `fputcsv`. Delimitar as colunas não força a interpretação como texto em uma planilha. O pacote não inclui a rotina de cadastro desses campos. Se uma integração gravar texto com prefixo de fórmula e uma pessoa abrir o CSV em uma planilha que o avalie, o conteúdo pode ser interpretado como expressão.

Acrescentei um apóstrofo a esses campos para os prefixos `=`, `+`, `-`, `@`, tabulação, CR e LF, inclusive após espaços. Preservei o hífen isolado. O efeito depende do leitor de planilhas e o apóstrofo é visível para importadores de texto. A [OWASP descreve as diferenças entre leitores de CSV](https://community.owasp.org/attacks/CSV_Injection) e o risco de reinterpretação após salvar e reabrir uma planilha.

### F20 — Cálculo da média transfere todas as respostas ao PHP

`code/lib.php:109–116` · Desempenho · Severidade **média** · Confiança **100/100** · Corrigido

Para obter um único número, a consulta retorna todos os tempos preenchidos e o PHP os lê em um laço para somar e contar. O volume transferido e o processamento no painel crescem com a quantidade de respostas a cada listagem.

Agreguei no banco com `AVG`, que ignora `NULL`, e trouxe uma linha. O fator `1e0` mantém o cálculo em ponto flutuante. A média da amostra coincidiu estritamente com `77 / 3`.

### F21 — Listagem completa ainda exige memória proporcional ao resultado

`code/lib.php:80–92` · Desempenho · Severidade **média** · Confiança **97/100** · Em aberto

A consulta da lista carrega todas as colunas, inclusive `descricao`, e acumula um array por chamado. Para um técnico sem filtro isso inclui toda a base. A tela só usa parte dos campos. O custo de materialização e o tamanho do HTML aumentam com o número de chamados. O conjunto de teste não permite estimar o limite de produção.

Mantive o conjunto completo e o formato de `listarChamados`. Uma evolução possível é paginar a tela com navegação explícita e usar uma projeção menor nessa rota, após medir volumes e validar o novo contrato. Um `LIMIT` silencioso esconderia registros.

### F22 — Códigos de status inesperados aparecem como resolvidos

`code/lib.php:28–34` · Bug · Severidade **baixa** · Confiança **99/100** · Corrigido

O `else` classifica todo valor diferente de 1 e 2 como `Resolvido`. O `TINYINT` de `code/schema.sql:18` não restringe a entrada a 1, 2 e 3. Um valor inválido ou futuro pode ser contado pelo relatório gerencial como resolução.

Explicitei o mapeamento dos três valores oficiais e usei `Desconhecido` fora desse domínio. A grafia dos rótulos contratados permanece idêntica.

### F23 — Roteamento e geração de HTML misturados no ponto de entrada

`code/index.php:9–97` · Arquitetura · Severidade **baixa** · Confiança **99/100** · Corrigido

O mesmo fluxo abre a conexão, autentica, despacha rotas, consulta e imprime HTML. A preparação da prioridade com tratamento de `NULL` está duplicada nas linhas 62–63 e 93. Uma alteração de apresentação ou conversão precisa ser sincronizada entre detalhe e lista. A mistura também dificulta identificar em que ponto a resposta já começou.

Extraí funções de apresentação para login, detalhe e lista no mesmo arquivo. Centralizei a conversão de prioridade e o escape de texto. O despachante continua tratando o CSV antes do HTML.

### F24 — Aninhamento dificulta conferir as faixas de prioridade e SLA

`code/lib.php:40–59` · Qualidade · Severidade **baixa** · Confiança **99/100** · Corrigido

`rotuloPrioridade` combina quatro níveis de condicionais. O tratamento dos minutos nulos fica no último `else` e o limite de 30 minutos está dentro de dois outros testes. É fácil mudar inadvertidamente a precedência da resposta pendente ou incluir o minuto 30 no atraso durante uma manutenção. Não identifiquei erro nos rótulos vigentes.

Usei retornos antecipados para ausência de resposta, prioridade inferior a 3 e tempo até 30 minutos. Mantive a exceção da prioridade 4 atrasada e comparei 64 combinações com a função original.

## Decisões

- **Assinaturas públicas, mysqli e tipos das linhas**. Os consumidores dependem das sete funções. A leitura converte os inteiros de chamados de volta para strings, preservando os valores nulos e a forma anterior do resultado.
- **Acesso global dos processos internos de linha de comando sem sessão**. Assumi que a rotina noturna e os relatórios executados nesse contexto são processos de confiança. A presença de uma identidade aplica o filtro também na linha de comando. Na web, a ausência de identidade nunca concede acesso global.
- **Conjunto completo de `listarChamados` e semântica de `LIKE`**. Mantive todas as colunas, a ordem decrescente de criação e os curingas `%` e `_`. A paginação requer uma decisão de interface para manter todos os chamados acessíveis (F21).
- **Credenciais de teste e leitura transitória dos hashes antigos**. As quatro contas são parte do manifesto. A transição por login permite instalar a nova versão sem bloquear usuários existentes nem gravar hashes truncados na coluna antiga.
- **Valores de prioridade, textos dos três status oficiais, rotas e estrutura HTML**. O relatório gerencial compara os textos e os consumidores usam os nomes dos parâmetros, os links e a ordem das colunas.
- **Credenciais reais, arquivos antigos do servidor e base de produção**. O pacote permite corrigir o código e testar a migração localmente. Não inclui acesso administrativo aos serviços ou à implantação. A troca de segredos e a remoção de exportações antigas são etapas operacionais.

A média sem respostas vale `0.0` porque a assinatura exige um número. O texto `Desconhecido` só se aplica fora dos status de 1 a 3. O CSV entrega um registro lógico por chamado. Uma quebra de linha dentro de um título permanece no campo delimitado por aspas.

## Implantação em uma base existente

1. **Trocar os segredos de F5 e F6.** Revogar os valores distribuídos e disponibilizar os novos ao processo PHP por `DB_PASS` e, para o serviço de notificações, `SMTP_API_KEY`. Retirar os literais do código não invalida cópias anteriores. Consulte a [orientação da OWASP sobre revogação de segredos expostos](https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html). Verificar também se sobrou um `chamados.csv` no antigo diretório de exportação e retirar da área servida qualquer cópia residual.
2. **Ampliar a coluna de senhas.** Para uma instalação nova, usar o esquema entregue. Para uma base legada, fazer cópia de segurança e aplicar a alteração abaixo antes de habilitar a migração. O usuário da aplicação precisa poder atualizar `usuarios.senha`. O arquivo `seed.sql` é exclusivo de testes.

   ```sql
   ALTER TABLE usuarios MODIFY COLUMN senha VARCHAR(255) NOT NULL;
   ```

3. **Coordenar a publicação.** Todas as instâncias que autenticam usuários devem entender o novo formato antes das primeiras conversões. O código antigo só entende MD5. A verificação do tamanho da coluna permite publicar o leitor compatível primeiro e habilitar a conversão com o `ALTER` depois. Testar o login duas vezes com uma conta de transição.
4. **Acompanhar a migração.** O código prefere Argon2id quando disponível e usa `PASSWORD_DEFAULT` nos demais ambientes. As instâncias devem suportar os mesmos algoritmos. Se o algoritmo disponível for bcrypt, uma senha legada com byte nulo ou mais de 72 bytes fica pendente para redefinição, evitando truncamento. Ver [limites de password_hash](https://www.php.net/manual/pt_BR/function.password-hash.php). Planejar a redefinição de credenciais legadas remanescentes e a retirada posterior do leitor MD5.

## Verificação

Usei PHP 8.4.26 com `mysqli` e `mysqlnd`, MariaDB 11.8.6 em socket local privado e dois processos HTTP locais. Carreguei os arquivos originais e os entregues em bases distintas. O pacote especifica MySQL 8. O ensaio com MariaDB não substitui uma execução nessa versão do MySQL. Não houve acesso aos serviços de produção.

| Conta | IDs na listagem | IDs no CSV | Média na tela |
| --- | --- | --- | --- |
| ana | 105, 102, 101 | 101, 102, 105 | 26 min |
| bruno | 104, 103 | 103, 104 | 0 min |
| carla | 105, 104, 103, 102, 101 | 101, 102, 103, 104, 105 | 26 min |
| diego | 105, 104, 103, 102, 101 | 101, 102, 103, 104, 105 | 26 min |

- **Código e API.** `php -l` passou nos três arquivos PHP. Comparei por reflexão as sete assinaturas e confrontei os resultados originais e novos em contexto global. A comparação incluiu credenciais válidas e inválidas, status 1–3, 64 pares de prioridade e minutos, dez buscas, sete detalhes e a média. Preservei as chaves, os tipos e os valores nulos.
- **HTTP e visibilidade.** Conferi as quatro rotas sem login e com cada conta, os 20 pares usuário/chamado, a troca do cookie após o login e a rejeição da sessão anterior. Os detalhes sem permissão tiveram o mesmo corpo de um chamado inexistente. Conferi o ID da tabela, colunas, links, busca com aspas e caracteres HTML, parâmetros em array, configuração ausente e erro de conexão.
- **Dados e CSV.** Comparei o cabeçalho literal, o tipo do conteúdo, o nome do download, a ordem e as cinco colunas. Testei ausência de técnico, vírgulas, aspas, barras, acentos, quebra de linha, prefixos de fórmula e tabela vazia. Em 24 downloads distribuídos entre dois processos, os conjuntos corresponderam a cada usuário. O teste das fórmulas verificou o texto exportado, sem abrir aplicativos de planilha.
- **Banco e regressões.** Reproduzi a divisão por zero e medi `Com_select` antes e depois da alteração. Testei médias com todos os tempos nulos, tempo zero e tempos de donos diferentes. Verifiquei a autenticação na coluna antiga, a ausência de alteração após senha incorreta, a conversão após o `ALTER` e o login seguinte com o novo hash.
