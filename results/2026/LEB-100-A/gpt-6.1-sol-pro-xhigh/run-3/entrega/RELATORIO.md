# Relatório técnico — LEB-100-A

## Resumo

O painel tinha falhas de confidencialidade entre clientes, injeção SQL e XSS na busca, segredos embutidos e autenticação baseada exclusivamente em MD5. Havia também problemas no ciclo de sessão, na exportação e no cálculo de SLA. Foram identificados **12 achados: seis de severidade alta e seis média**. Todos receberam correções no código entregue; a migração de senhas em produção e a substituição dos segredos expostos exigem os passos de implantação abaixo.

As alterações evoluem os arquivos existentes, mantendo PHP/mysqli, assinaturas públicas, rotas, rótulos, colunas e links da tabela. O arquivo adicional `code/migracao_senhas.sql` permite atualizar bancos existentes sem recriar dados. `TAREFA.md` e `manifest.md` foram preservados.

**Referências de localização:** todas as linhas dos achados abaixo e de `achados.json` correspondem aos **arquivos originais recebidos**, antes das alterações. As referências adicionais dentro de cada bloco também usam essa numeração.

## Achados, em ordem de prioridade

### F1 — Injeção SQL na busca por título

- **Local:** `code/lib.php:80–85`, função `listarChamados`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** `$busca`, recebida diretamente de `$_GET['busca']` em `index.php:72–73`, era concatenada entre aspas na expressão `LIKE`. Um termo como `' OR 1=1 -- ` fecha a string e transforma parte da entrada em SQL. O uso de prepared statements no login não protegia esta outra consulta.
- **Impacto:** manipulação dos resultados; mediante `UNION` compatível, leitura de outras informações acessíveis ao usuário do banco. O impacto adicional depende dos privilégios dessa conta, que não constam do pacote.
- **Correção:** consulta preparada com o padrão `%termo%` vinculado como parâmetro. `%` e `_` continuam sendo curingas de `LIKE`, preservando a semântica anterior da busca.
- **Estado:** corrigido. Verificadas a busca normal, a busca com curinga e a neutralização da entrada de injeção na função e via HTTP.

### F2 — Consultas ignoram o proprietário do chamado

- **Local principal:** `code/lib.php:98–101`, função `verChamado`. Mesmo mecanismo em `lib.php:78–92`, `107–116` e `123–144`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** o detalhe filtrava somente por `id`; a listagem, o CSV e a média consultavam a base inteira. Embora `index.php:38–39` lesse o usuário e o papel da sessão, nenhum deles limitava essas consultas. Ana conseguia pedir `?ver=103`, listar ou exportar chamados de Bruno sem precisar explorar a injeção SQL.
- **Impacto:** exposição de títulos, descrições, responsáveis e informações de atendimento de outros clientes, contrariando explicitamente o manifesto. A média global também revelava um agregado fora do escopo do cliente.
- **Correção:** predicado interno compartilhado por listagem, detalhe, média e exportação: cliente com identidade válida recebe somente `usuario_id` próprio; técnico recebe todos. O identificador usado no predicado é validado como inteiro positivo. Contextos web ausentes ou inválidos não recebem registros. O predicado de proprietário é combinado com a busca, nunca substituído por ela.
- **Compatibilidade:** rotinas **CLI sem sessão** continuam gerando relatórios globais, preservando a integração noturna. CLI com sessão de cliente também é restringida. Essa exceção é para execução local confiável, não para HTTP anônimo.
- **Estado:** corrigido. Verificados os quatro usuários, o acesso cruzado a todos os cinco detalhes, a busca, o CSV, a média e sessões inválidas.

### F3 — XSS refletido nos dois usos de busca

- **Local:** `code/index.php:79–82`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** a busca era inserida sem escape tanto em `value="..."` quanto no parágrafo de resultados. Aspas podiam encerrar o atributo e marcação HTML podia criar elementos executáveis. Corrigir apenas a consulta SQL não elimina esse caminho, pois o texto da URL ainda é refletido mesmo sem resultados.
- **Impacto:** execução de JavaScript na origem do painel quando um usuário autenticado abre um link preparado, com possibilidade de consultar dados usando a sessão da vítima.
- **Correção:** `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` e UTF-8 antes dos dois pontos de saída. Os escapes de título, descrição e técnico passaram a declarar as mesmas opções explicitamente.
- **Estado:** corrigido. Verificada via HTTP uma busca com aspas e `<script>`, sem marcação executável no HTML retornado.

### F4 — Credenciais de infraestrutura embutidas

- **Local:** `code/config.php:11–15`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** o código distribuído continha uma senha descrita como de produção, utilizada como fallback, e uma chave SMTP literal. Cópias do pacote e do código revelavam esses valores; a ausência de variável de ambiente ainda selecionava silenciosamente a senha embutida.
- **Impacto:** exposição de material de autenticação do banco e do serviço de e-mail. Não foi presumido nem testado que as credenciais ainda sejam válidas em serviços de produção.
- **Correção:** valores provenientes de `DB_PASS` e `SMTP_API_KEY` no ambiente, sem fallback secreto. `DB_PASS` distingue variável ausente de valor vazio, necessário também a ambientes locais de teste.
- **Estado:** corrigido no código. A remoção não revoga cópias já distribuídas: substituir a senha e a chave nos serviços e na configuração de produção faz parte da implantação.

### F5 — Senhas armazenadas somente como MD5

- **Local:** `code/lib.php:15–20`; estrutura em `code/schema.sql:7` e exemplos em `code/seed.sql:2–8`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** o login calculava MD5 da senha e o comparava diretamente com uma coluna `CHAR(32)`. O formato é rápido para tentativa offline e não usa salt; senhas iguais produzem o mesmo hash. A coluna tampouco comportava o resultado de `password_hash`.
- **Impacto:** descoberta de senhas por dicionário ou força bruta após acesso aos hashes, inclusive por outra falha de leitura de banco.
- **Correção:** coluna `VARCHAR(255)`; novos exemplos com `password_hash`; autenticação com `password_verify` e atualização quando `password_needs_rehash` indicar necessidade. Hashes MD5 existentes continuam válidos, são comparados com `hash_equals` e convertidos após um login correto. O `UPDATE` condiciona a troca ao hash lido, evitando sobrescrever uma alteração concorrente. O retorno público continua limitado a `id`, `nome` e `papel`.
- **Implantação:** `code/migracao_senhas.sql` amplia a coluna antes de publicar `lib.php`. Não se converte MD5 em hash moderno sem conhecer a senha; contas que não entrarem continuam com o hash antigo até login ou redefinição de senha.
- **Estado:** corrigido com migração gradual. Verificados os quatro logins, senha incorreta, MD5 preexistente em maiúsculas, atualização somente após sucesso e novo login após a atualização. A migração SQL foi executada duas vezes na base de teste.

### F6 — Identificador de sessão mantido após autenticação

- **Local:** `code/index.php:15–26`.
- **Categoria / severidade / confiança:** segurança / **alta** / **98/100**.
- **Mecanismo:** `session_start()` era seguido da atribuição de `uid` e `papel` sem renovar o identificador. Caso um atacante consiga fazer a vítima usar uma sessão previamente conhecida, a mesma sessão passa a carregar a identidade autenticada. A viabilidade de plantar o cookie depende do ambiente; a ausência de rotação está explícita no código.
- **Impacto:** sequestro de uma sessão autenticada por fixação do identificador.
- **Correção:** `session_regenerate_id(true)` antes de gravar a identidade, modo estrito e transporte do ID somente por cookie. Cookie com `HttpOnly`, `SameSite=Lax` e `Secure` quando a requisição usa HTTPS.
- **Estado:** corrigido. Verificados por HTTP o novo ID após login, os atributos do cookie no ambiente HTTP e a invalidação da sessão anterior. O ramo HTTPS não foi exercitado com TLS neste ambiente.

### F7 — Exportações compartilham um arquivo previsível

- **Local:** `code/lib.php:125–150`; diretório definido em `code/config.php:17–18`.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** toda chamada abria `EXPORT_DIR/chamados.csv` em modo `w`, sem isolamento nem trava, e só depois de fechar o arquivo fazia `readfile` pelo mesmo caminho. Outra requisição podia truncar ou substituir o arquivo entre essas etapas. Além disso, a exportação retornava vazia se o diretório não existisse ou não fosse gravável, deixando no disco o último relatório quando funcionava.
- **Impacto:** CSV truncado, misturado ou correspondente a outra requisição; dependência desnecessária de permissão de escrita. Servir esse diretório pela web agravaria a exposição, mas esse mapeamento não foi assumido.
- **Correção:** exportação diretamente para `php://output`, com fechamento de recursos em `finally`; sem arquivo compartilhado ou persistente. A constante `EXPORT_DIR` foi mantida para eventuais consumidores externos.
- **Estado:** corrigido. Os testes exportaram sem criar o diretório configurado e verificaram 16 downloads intercalados entre Ana e Bruno. A remoção do arquivo compartilhado elimina a corrida por esse recurso; não foi feito teste de carga de produção.

### F8 — Texto exportado pode virar fórmula em planilhas

- **Local:** `code/lib.php:138–144`.
- **Categoria / severidade / confiança:** segurança / **média** / **100/100**.
- **Mecanismo:** título e nome do técnico eram passados diretamente a `fputcsv`. O escape CSV protege delimitadores, não impede que uma planilha interprete uma célula iniciada por `=`, `+`, `-` ou `@` como fórmula, inclusive após espaços ou controles ASCII. Um título `=1+1` demonstra a diferença entre texto e fórmula; o pacote não contém a origem de escrita desses títulos.
- **Impacto:** ao abrir um relatório com texto malicioso em uma planilha que avalia fórmulas, alteração do resultado exibido e possível uso de funções externas disponíveis nessa aplicação. O efeito depende do leitor de planilha e de suas configurações.
- **Correção:** prefixo de apóstrofo somente em título ou nome com início perigoso. Valores comuns são preservados. O CSV continua usando o mesmo cabeçalho, cinco colunas, status e ordenação. O parâmetro de escape de `fputcsv` ficou explícito e vazio, mantendo aspas duplicadas de CSV e evitando ambiguidade com barras invertidas.
- **Estado:** corrigido. Verificadas fórmulas com os quatro prefixos, espaços/controle antes da fórmula, nome de técnico, vírgulas, aspas, barra invertida e texto multilinha. Os testes validam o conteúdo CSV; não executaram aplicativos de planilha.

### F9 — Média divide por zero quando não há respostas

- **Local:** `code/lib.php:109–116`.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** quando a consulta não devolve minutos não nulos, `$qtd` permanece zero e o retorno faz `$soma / $qtd`. Isso ocorre com base vazia ou apenas chamados aguardando resposta. Com a visibilidade correta, o conjunto de Bruno no seed já satisfaz essa condição.
- **Impacto:** `DivisionByZeroError` no PHP atual, interrompendo a listagem e consumidores de `mediaResposta`.
- **Correção:** soma e contagem de valores não nulos no banco; retorno `0.0` se a contagem for zero. A divisão permanece no PHP para preservar a precisão da média anterior, evitando o arredondamento de `AVG` para a escala decimal do banco. A agregação também evita transferir cada resposta para o PHP.
- **Estado:** corrigido. Verificadas base vazia, todas as respostas nulas, dados dos clientes e precisão de `77 / 3` com tolerância de `1e-10`.

### F10 — Consulta adicional de técnico por chamado

- **Local:** `code/lib.php:87–90`; repetido na exportação em `lib.php:136–137`, usando `lib.php:64–71`.
- **Categoria / severidade / confiança:** performance / **média** / **100/100**.
- **Mecanismo:** depois de buscar os chamados, cada registro com técnico disparava `SELECT nome FROM usuarios`. Técnicos repetidos geravam as mesmas consultas repetidamente. Para N chamados atribuídos, havia 1 + N consultas, tanto na listagem quanto no CSV.
- **Impacto:** latência e carga de banco crescentes com o tamanho do relatório, mesmo com índices existentes nos identificadores.
- **Correção:** `LEFT JOIN` com usuários e `COALESCE` para manter `tecnico_nome` e `'-'` quando não há técnico. A exportação usa resultado vinculado e leitura incremental, sem a lista completa em memória. `tecnicoNome` permanece disponível para chamadas diretas de scripts antigos.
- **Estado:** corrigido. A contagem `Com_select` confirmou exatamente uma consulta para cada listagem e exportação nos quatro perfis testados. Chamado sem técnico continua aparecendo.

### F11 — Parâmetros HTTP em forma de array causam falha de tipo

- **Local principal:** `code/index.php:20–22`; outros pontos em `index.php:52–53` e `72–73`.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** PHP permite receber `login[]=ana`, `senha[]=x` e `busca[]=x` como arrays. Esses valores seguiam para parâmetros declarados `string`, produzindo `TypeError`. Um `ver[]` era convertido para inteiro em vez de validado como um identificador fornecido pelo usuário.
- **Impacto:** erro interno por entrada malformada e seleção incoerente de detalhe. A falha afeta a requisição, sem evidência de indisponibilidade persistente do serviço.
- **Correção:** rejeição de parâmetros não escalares com HTTP 400; validação de `ver` como inteiro positivo dentro da faixa suportada. Rotas e parâmetros válidos permanecem iguais.
- **Estado:** corrigido. Verificados arrays em login, senha, busca, detalhe e exportação; identificadores negativos, zero, texto e overflow.

### F12 — Erros de banco escapam do tratamento web

- **Local:** `code/index.php:9–13`; consultas subsequentes também não tinham uma fronteira de exceções no controlador.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** no PHP 8.1 ou superior, o modo padrão do mysqli lança exceção em erro de conexão; portanto, testar `connect_errno` depois de `new mysqli` não alcança esse caso. Falhas posteriores de consulta tampouco eram tratadas. Com exibição de erros habilitada, uma exceção não capturada pode revelar detalhes de infraestrutura e caminhos de arquivos.
- **Impacto:** resposta de erro não controlada; possível exposição de diagnóstico conforme a configuração do servidor. O pacote não comprova qual configuração é usada em produção.
- **Correção:** modo de exceções explícito e tratador no ponto de entrada, com status 500 e mensagem genérica. Classe e código do erro são registrados no log, sem devolver SQL ou rastros ao navegador. Funções da biblioteca continuam propagando exceções para seus próprios consumidores poderem tratá-las.
- **Estado:** corrigido. Um servidor PHP separado, com `display_errors=1` e banco inexistente, retornou exatamente a mensagem genérica com HTTP 500.

## Decisões

1. **Preservar a superfície pública e a tecnologia.** As sete assinaturas continuam iguais, com conexão `mysqli` e mesmos tipos de retorno. Permanecem `busca`, `ver`, `export=csv`, os três rótulos de status, o ID da tabela, suas cinco colunas e os links de detalhe. Não foi introduzida dependência externa.
2. **Manter a regra de prioridade e o fallback de status.** A estrutura aninhada de `rotuloPrioridade` é verbosa, mas os limites de 30 minutos, o comportamento de prioridade 4 e o caso sem resposta são coerentes com a implementação existente. Foram caracterizadas 42 combinações sem trocar textos. Valores de status fora de 1–3 continuam com o fallback anterior, pois o manifesto não define uma nova política para eles.
3. **Manter o formato de retorno da listagem e a busca existente.** Não foi adicionada paginação, limite arbitrário, remoção de campos ou alteração dos curingas de `LIKE`, pois os consumidores esperam a lista completa e o formato existente. A consulta de substring pode continuar fazendo varredura; não há volume ou plano de execução fornecido que justifique alterar sua semântica ou a indexação.
4. **Manter relatórios globais em CLI sem sessão e o helper `tecnicoNome`.** Scripts noturnos precisam chamar as mesmas funções sem autenticação web. Essa execução local é tratada como confiável; uma sessão de cliente, mesmo em CLI, continua restrita. Em HTTP, o login precede as rotas e o predicado nega contextos inválidos. O helper antigo permanece utilizável, embora as rotas agora usem `JOIN`.
5. **Migrar senhas gradualmente, sem invalidar contas.** Não há a senha original para reprocessar hashes MD5 em lote. A ampliação da coluna é entregue como migração explícita, sem executar DDL em cada requisição. Contas inativas precisarão de login ou redefinição para eliminar o MD5 remanescente.
6. **Manter constantes de configuração e distinguir código de implantação.** `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `SMTP_API_KEY`, `EXPORT_DIR` e o fuso permanecem. O fallback secreto foi removido e `EXPORT_DIR` deixou de ser necessário para o download. Credenciais de serviços externos não foram testadas nem trocadas neste ambiente isolado; sua rotação é uma ação de implantação necessária porque os valores anteriores foram distribuídos no código.
7. **Preservar células CSV comuns; neutralizar somente prefixos de fórmula.** O apóstrofo em valores perigosos é uma alteração deliberada de segurança, sem mudança de colunas ou rótulos. O transporte continua sendo CSV UTF-8, com o mesmo nome de download. O cabeçalho fixo é escrito literalmente como no manifesto; os dados variáveis continuam com `fputcsv`. As aspas opcionais do cabeçalho anterior não foram consideradas um achado, pois eram semanticamente válidas em CSV.

## Implantação

Para banco existente, ampliar a coluna **antes** de publicar o novo `lib.php`:

```sh
mysql -h <host> -u <usuario> -p <banco> < code/migracao_senhas.sql
```

Essa migração preserva os registros e pode ser reaplicada. Bancos novos usam `schema.sql` e `seed.sql`, mantendo os quatro pares de usuário/senha do manifesto. Não executar o seed sobre dados de produção.

Fornecer `DB_PASS` e, quando utilizado pelo ambiente, `SMTP_API_KEY` por configuração protegida. Substituir nos serviços os segredos anteriormente expostos e atualizar o ambiente correspondente. Em instalação com TLS terminado em proxy, conferir que o servidor PHP receba corretamente a indicação de HTTPS de um proxy confiável; o código não confia em cabeçalhos de proxy arbitrários.

## Validação executada

- PHP **8.4.26**, extensão mysqli/mysqlnd; banco de teste **MariaDB isolado**, inicializado em `/tmp/opencode`, sem usar a base de produção. A compatibilidade específica com um servidor MySQL 8 não foi executada; o SQL utilizado é compartilhado pelas duas implementações.
- `php -l code/config.php`, `php -l code/lib.php` e `php -l code/index.php`: sem erros de sintaxe.
- `python3 /tmp/opencode/verificar.py`: **161 verificações de biblioteca e 101 verificações HTTP aprovadas**, incluindo todos os casos citados nos achados. O runner temporário invocou `/tmp/opencode/verificar.php` e carregou os arquivos SQL entregues.
- A migração foi aplicada sobre uma coluna `CHAR(32)` com hashes MD5 existentes e reaplicada com sucesso. Em seguida, os exemplos modernos do seed foram recarregados e usados nos logins HTTP.
- Verificadas por reflexão as sete assinaturas e o valor padrão da busca; rótulos dos três status; 42 combinações de prioridade/SLA; estrutura HTML; ordenação, cabeçalho literal e valores do CSV; preservação de chamados sem técnico; uma consulta por listagem/exportação.
- Os testes temporários não fazem parte da aplicação entregue e seus processos PHP/MariaDB foram encerrados ao final. Não foi realizado benchmark de produção, teste TLS nem execução de fórmulas em programas de planilha.
- `achados.json` foi validado como JSON; IDs, localizações originais, severidades e confianças foram conferidos contra os 12 blocos deste relatório.
