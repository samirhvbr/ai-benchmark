# Painel de chamados do NetX ISP

**LEB-100-A · versão 1.1 · relatório de manutenção**

## Resumo

O painel autenticava os usuários, mas entregava a qualquer cliente os chamados de toda a base. A busca permitia alterar o SQL e inseria o termo sem escape em dois pontos do HTML. A exportação usava um arquivo compartilhado e havia credenciais no pacote.

A revisão identificou **27 achados**. Os cinco arquivos foram alterados no lugar para tratar **26** deles. A listagem continua integral por compatibilidade (F23). A rotação dos segredos e a ampliação da coluna de senhas na base existente são passos de implantação. Os testes foram executados em banco local isolado.

## Achados em ordem de prioridade

Os intervalos referem-se às **linhas originais** do pacote, conferido por SHA-256 antes da edição. A confiança indica a probabilidade de o problema existir. O estado de correção se refere aos arquivos entregues.

### F1 — Busca por título permite injeção de SQL

`code/lib.php` · linhas 82–85 · Segurança · Severidade **crítica** · Confiança **100/100** · corrigido no código

`index.php` (72–73) passa `busca` a `listarChamados`. A concatenação do termo entre aspas no `LIKE` permite que caracteres do título alterem a estrutura do comando que `query` executa. Até um apóstrofo legítimo pode interromper a consulta. Um cliente autenticado pode alterar a seleção de linhas e obter dados além da busca permitida, conforme os privilégios da conexão.

Preparei a consulta e vinculei o padrão completo, incluindo os dois `%`, como parâmetro textual. A condição de propriedade usa parâmetros independentes.

### F2 — O detalhe ignora o dono do chamado

`code/lib.php` · linhas 100–101 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`index.php` (52–64) converte `ver` para inteiro. A consulta em `verChamado` comparava apenas o ID, sem usar `usuario_id` nem o papel autenticado. Ana conseguia ler o título e a descrição de 104, aberto por Bruno. A conversão para inteiro só limitava a forma do identificador.

A consulta preparada combina ID e visibilidade. Para um cliente, um chamado alheio produz `null` e a mesma página de um inexistente. Técnicos preservam o acesso completo.

### F3 — Listagem e busca mostram chamados de outros clientes

`code/lib.php` · linhas 80–85 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`listarChamados` selecionava toda a tabela ou acrescentava apenas `titulo LIKE ...`. O ID e o papel lidos em `index.php` (38–39) nunca restringiam o resultado entregue à tabela. Os dois clientes recebiam os mesmos cinco registros da carga inicial. A busca também revelava títulos, situação e técnico de terceiros.

Centralizei o escopo em `donoDosChamados` e `VISIBILIDADE_CHAMADOS`. O SQL exige `c.usuario_id` igual ao ID do cliente, com ou sem busca. Técnicos mantêm a visão global e o filtro usa a sessão, sem aceitar o dono pela URL.

### F4 — A exportação fornece a base inteira a qualquer cliente

`code/lib.php` · linhas 132–144 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

A rota `export=csv` em `index.php` (44–46) chamava uma consulta própria, sem condição de proprietário. Ela era independente da listagem HTML. Um único download revelava de uma vez os títulos, técnicos, status e datas de todos os clientes.

Apliquei à consulta de exportação o mesmo escopo do detalhe e da lista antes da ordenação crescente por ID. O CSV continua disponível aos dois perfis.

### F5 — Senha de produção incorporada ao código

`code/config.php` · linhas 11–12 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

A expressão de `DB_PASS` usava uma senha literal de produção sempre que o valor do ambiente era falso ou ausente. Mesmo com uma substituição válida no servidor, o literal acompanhava cada cópia do pacote. Quem recebeu o código recebeu uma credencial que pode dar acesso ao banco se estiver ativa e o servidor for alcançável.

Removi o segredo e o valor de reserva. O painel exige `DB_PASS` não vazia e recusa a conexão sem ela. A rotação da senha exposta é uma ação operacional pendente.

### F6 — Chave da central de e-mail distribuída com o painel

`code/config.php` · linhas 14–15 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`SMTP_API_KEY` era definida com um literal, sem uma fonte de configuração por ambiente. A exposição ocorre na cópia do arquivo, mesmo sem uma chamada de e-mail nestas rotas. Uma chave ainda válida pode permitir uso da conta transacional por terceiros, dentro das permissões do provedor.

Passei a ler `SMTP_API_KEY` do ambiente. A exibição de chamados independe do SMTP. O responsável pela conta precisa revogar a chave antiga e provisionar outra para os processos que enviam mensagens.

### F7 — Senhas armazenadas como MD5 sem salt

`code/lib.php` · linhas 15–19 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`autenticar` calculava diretamente `md5($senha)` e procurava o resultado na tabela. `schema.sql` (7) limitava a coluna a 32 caracteres e `seed.sql` (5–8) reproduzia o formato. Contas com a mesma senha tinham o mesmo valor armazenado. Uma cópia da tabela expõe a coincidência de senhas e permite verificar palpites a baixo custo. Substituir apenas a função de hash impediria os logins existentes ou truncaria os novos valores.

Ampliei a coluna, gerei hashes bcrypt individuais para a carga de teste e uso `password_verify` para valores modernos. Só aceito o formato antigo de 32 dígitos hexadecimais na transição, com `hash_equals`. Após login válido e ampliação da coluna, `password_hash` substitui o valor se ele ainda for o mesmo. O hash nunca integra o retorno público. A escolha da coluna de 255 caracteres, a disponibilidade de Argon2id e o limite do bcrypt seguem o [manual de `password_hash` do PHP](https://www.php.net/manual/pt_BR/function.password-hash.php).

### F8 — A busca é refletida em dois contextos HTML sem escape

`code/index.php` · linhas 79–82 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`$busca` era inserida tanto no atributo `value` delimitado por aspas quanto no parágrafo de resultados. Aspas podiam encerrar o atributo e marcação do termo era interpretada pelo navegador. Um link de busca podia induzir o navegador de um usuário autenticado a interpretar HTML ou executar código na origem do painel.

Uso `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` e UTF-8 nas duas saídas, por meio de `htmlPainel`. A consulta recebe o texto original. Títulos, descrições e nomes passam pelo mesmo escape ao renderizar.

### F9 — O identificador anônimo sobrevive à autenticação

`code/index.php` · linhas 20–26 · Segurança · Severidade **alta** · Confiança **99/100** · corrigido no código

Depois de `session_start` (15), o sucesso do login gravava `uid` e `papel` na mesma sessão, sem renovar seu identificador. O painel também dependia dos padrões de cookie do servidor. Se outra pessoa já conhecesse ou tivesse fixado esse identificador antes da entrada, poderia reutilizar a sessão autenticada.

Renovo o ID e descarto o anterior antes de atribuir a identidade. Ativei modo estrito, uso exclusivo de cookies, `HttpOnly`, `SameSite` pelo menos `Lax` e `Secure` quando o servidor indica HTTPS ou a configuração já o exige. O [manual de segurança de sessões do PHP](https://www.php.net/manual/pt_BR/features.session.security.management.php) descreve o papel do modo estrito na rejeição de identificadores não inicializados.

### F10 — Exportações simultâneas compartilham o mesmo arquivo

`code/lib.php` · linhas 125–150 · Segurança · Severidade **alta** · Confiança **100/100** · corrigido no código

`fopen` com modo `w` truncava sempre `EXPORT_DIR/chamados.csv`. Entre fechar o arquivo e reabri-lo por nome com `readfile`, outra requisição podia substituí-lo. O conteúdo permanecia no disco depois do envio. Downloads concorrentes podiam sair incompletos ou misturados. Mesmo com o filtro de proprietário, um cliente poderia receber o arquivo gerado para outro perfil.

Retirei o caminho compartilhado e `EXPORT_DIR`. Cada execução lê as linhas com `bind_result` e escreve em seu `php://output`, sem arquivo persistente nem segunda leitura.

### F11 — Média sem respostas divide por zero

`code/lib.php` · linhas 109–116 · Bug · Severidade **alta** · Confiança **100/100** · corrigido no código

O filtro descartava todas as linhas com `minutos_resposta` nulo. Na ausência de respostas, o laço não incrementava `$qtd` e a função executava `0 / 0`. Em PHP 8 a exceção interrompia a página inteira. Após aplicar a regra de visibilidade, a situação já ocorre com os dois chamados de Bruno.

Passei a usar `COALESCE(AVG(...), 0)` e retorno `0.0` quando não há valores. Mantive a exclusão de nulos e a inclusão de respostas de zero minuto.

### F12 — Uma sessão podia continuar válida após a remoção da conta

`code/index.php` · linhas 20–39 · Segurança · Severidade **média** · Confiança **98/100** · corrigido no código

O único requisito para ignorar o login era existir `$_SESSION['uid']`. Até o fim da sessão, nenhuma consulta confirmava que a conta ainda existia ou que o papel gravado permanecia atual. Uma conta removida podia continuar a consultar o painel. Confiar apenas no papel antigo ao corrigir a visibilidade também prolongaria privilégios após uma mudança de função.

`exigirLogin` consulta o papel atual por ID a cada requisição autenticada e encerra a sessão se a conta sumiu. Depois da verificação, libera a sessão antes das consultas e do download.

### F13 — O indicador de resposta inclui dados de outros clientes

`code/lib.php` · linhas 109–115 · Segurança · Severidade **média** · Confiança **94/100** · corrigido no código

`mediaResposta` usava todos os chamados respondidos e `index.php` (74–78) publicava o agregado no topo da página. Mesmo sem resposta própria, Bruno via 26 minutos, calculados só com dados de Ana. O cliente recebia informação agregada de terceiros e um indicador que não descrevia seus chamados. A exposição é indireta, sem acesso ao texto de um chamado pelo indicador.

Apliquei a visibilidade também à média. Ela considera todos os chamados visíveis, independentemente do termo de busca, preservando o indicador global para técnicos e rotinas internas.

### F14 — O cabeçalho literal do CSV diverge do manifesto

`code/lib.php` · linha 130 · Bug · Severidade **média** · Confiança **100/100** · corrigido no código

`fputcsv` colocava aspas ao redor do último nome por conter espaço. Conferi a primeira linha produzida no ambiente, que terminava em `Tecnico,"Aberto em"`. Um consumidor que compara a linha inicial byte a byte pode rejeitar o arquivo mesmo que um leitor CSV consiga interpretar os cinco campos.

Escrevo literalmente `ID,Titulo,Status,Tecnico,Aberto em` seguido de uma quebra de linha, sem BOM. As linhas de dados continuam serializadas com `fputcsv`.

### F15 — Falhas de exportação podiam resultar em sucesso aparente

`code/lib.php` · linhas 125–146 · Bug · Severidade **média** · Confiança **100/100** · corrigido no código

Falha no `fopen` levava a `return` sem resposta de erro. Se `query` retornasse `false` (133–135), a rotina saía antes de `fclose` e deixava o arquivo já truncado com o cabeçalho. O retorno de `fputcsv` também era ignorado. Uma integração podia receber um download vazio ou parcial como se estivesse completo. A liberação do recurso no retorno antecipado ficava a cargo do PHP.

Executo a consulta antes de começar a escrever, verifico leitura e escrita e fecho fluxo e instrução em `finally`. O painel registra falhas e responde com erro quando os cabeçalhos ainda não foram enviados. Uma conexão interrompida após o início do envio continua podendo deixar um download parcial.

### F16 — Campos de texto do CSV podem ser interpretados como fórmulas

`code/lib.php` · linhas 138–144 · Segurança · Severidade **média** · Confiança **88/100** · corrigido no código

O título armazenado e o nome do técnico seguiam diretamente para `fputcsv`. A delimitação de campos não impede uma planilha de interpretar certos prefixos como início de fórmula. Se um texto com esse prefixo chegar à base por outro sistema e o arquivo for aberto em uma planilha que o interprete, o conteúdo pode ser avaliado como fórmula. O pacote não contém a rotina de cadastro desses textos.

`textoCsv` prefixa com apóstrofo os campos textuais de risco, inclusive após espaços, e preserva o marcador `-` quando falta técnico. É uma mitigação para abertura inicial, com limitações por leitor e após regravação. A [OWASP descreve as diferenças entre leitores de planilha](https://owasp.org/www-community/attacks/CSV_Injection) e os riscos ao salvar e reabrir o arquivo.

### F17 — Escape padrão do CSV pode alterar campos com barra e aspas

`code/lib.php` · linhas 138–144 · Bug · Severidade **média** · Confiança **100/100** · corrigido no código

O escape implícito de `fputcsv` trata a barra invertida antes de aspas de modo especial. Reproduzi a mudança de valor ao reler um campo assim com um leitor que usa duplicação de aspas. O PHP 8.4 também sinaliza a omissão do argumento. Títulos ou nomes válidos podiam chegar alterados ao consumidor e avisos exibidos na resposta podiam contaminar a saída.

Especifiquei vírgula, aspas duplas e escape vazio. Verifiquei a leitura de volta com um leitor CSV independente, inclusive com quebra de linha dentro do campo. O [manual de `fputcsv` do PHP](https://www.php.net/manual/pt_BR/function.fputcsv.php) explica o escape vazio e a descontinuação do valor implícito.

### F18 — A listagem executa uma consulta adicional por técnico atribuído

`code/lib.php` · linhas 88–90 · Desempenho · Severidade **média** · Confiança **100/100** · corrigido no código

Cada iteração chamava `tecnicoNome`, que consultava `usuarios` na linha 69 sempre que o ID era preenchido. A mesma Carla era buscada três vezes na carga inicial. Para os cinco chamados eram cinco consultas de dados na lista, uma principal e quatro adicionais. A quantidade crescia com as linhas atribuídas.

Substituí as buscas por `LEFT JOIN` e `COALESCE` com o alias `tecnico_nome`. A lista continua incluindo 104 com `-` e todas as chaves originais.

### F19 — O CSV repete a consulta de técnico por linha

`code/lib.php` · linhas 132–138 · Desempenho · Severidade **média** · Confiança **100/100** · corrigido no código

A exportação tinha um segundo laço que também chamava `tecnicoNome` para cada chamado. Além das consultas repetidas, `SELECT *` carregava a descrição e outros campos ausentes do CSV. A rotina noturna acumulava viagens ao banco e mantinha um resultado completo em memória antes de terminar o arquivo.

Uma consulta ordenada com `LEFT JOIN` seleciona os cinco campos necessários. A leitura por `fetch` dispensa armazenar o conjunto inteiro no PHP e mantém chamados sem técnico.

### F20 — O cálculo da média transfere todas as respostas para o PHP

`code/lib.php` · linhas 109–115 · Desempenho · Severidade **média** · Confiança **100/100** · corrigido no código

A consulta retornava uma linha por chamado respondido. O PHP percorria o resultado, somava e contava apenas para produzir um único valor. O custo de transferência e processamento no painel crescia com o histórico de respostas em toda abertura da lista.

Deixei a agregação no banco, que agora devolve uma linha. A conversão para `DOUBLE` antes de `AVG` preservou no teste o resultado original de `77 / 3`, sem arredondamento decimal antecipado.

### F21 — Parâmetros não escalares e identificadores inválidos quebram o fluxo

`code/index.php` · linhas 72–73 · Bug · Severidade **média** · Confiança **100/100** · corrigido no código

`busca` podia ser um array, incompatível com `listarChamados(..., string)`. O mesmo valia para os dois campos do login (22). No detalhe (53), a coerção direta para inteiro aceitava prefixos numéricos seguidos de lixo ou convertia um array não vazio em 1. Uma requisição malformada podia gerar `TypeError` ou selecionar um identificador diferente do solicitado.

Valido as strings de entrada e exijo um inteiro positivo em `ver`. Valores inválidos recebem HTTP 400 antes da consulta correspondente.

### F22 — O tratamento da conexão depende do modo de erros do mysqli

`code/index.php` · linhas 9–13 · Bug · Severidade **média** · Confiança **98/100** · corrigido no código

No modo estrito, o construtor pode lançar uma exceção antes do teste de `connect_errno`. No caminho sem exceção, `die` com texto não definia o status de erro. Consultas subsequentes também podiam falhar sem tratamento uniforme. Uma indisponibilidade do banco podia parecer uma resposta normal ou mostrar detalhes internos se a exibição de erros estivesse ativa.

Configurei o modo estrito no ponto de entrada, desabilitei a exibição de erros e tratei exceções com HTTP 500 e texto genérico antes do envio. O registro interno contém classe, código, arquivo e linha, sem parâmetros de conexão.

### F23 — A listagem ainda materializa todo o resultado

`code/lib.php` · linhas 80–92 · Desempenho · Severidade **média** · Confiança **100/100** · não corrigido

`listarChamados` carrega todas as colunas, incluindo `descricao` do tipo `TEXT`, e acumula cada linha em um array. A tabela HTML de `index.php` (86–97) utiliza apenas parte dos dados. Com muitos chamados visíveis, em especial para técnicos, tempo, memória e tamanho da página continuam crescendo com o total de registros mesmo após eliminar as consultas repetidas.

Preservei o retorno integral. Uma evolução possível é oferecer paginação explícita e projeção menor na interface web, com validação dos consumidores antes de mudar a lista padrão.

### F24 — Controle de acesso, roteamento e apresentação estão acoplados

`code/index.php` · linhas 38–97 · Arquitetura · Severidade **média** · Confiança **98/100** · corrigido no código

O arquivo lia a identidade, bifurcava para exportação, detalhe e busca e produzia HTML em sequência. As rotas com saída antecipada podiam contornar uma regra aplicada apenas no fim da lista. `lib.php` (148–150) também emitia cabeçalhos HTTP para chamadas internas. Alterar a autorização ou o formato de uma rota exigia acompanhar fluxos independentes e facilitava correções incompletas nas outras rotas.

Separei `exigirLogin`, `exibirDetalhe` e `exibirLista` no mesmo arquivo e concentrei a visibilidade na biblioteca. Os cabeçalhos HTTP pertencem agora à rota web. `exportarCsv` continua escrevendo na saída para a rotina interna.

### F25 — Status fora do domínio aparece como resolvido

`code/lib.php` · linhas 26–34 · Bug · Severidade **baixa** · Confiança **100/100** · corrigido no código

O último `else` de `formatarStatus` atendia qualquer número diferente de 1 e 2. `schema.sql` (18) usa `TINYINT` sem restrição que limite os valores aos três códigos documentados. Um valor inválido ou novo seria contado como resolução pela interface, pelo CSV e por relatórios que comparam o rótulo.

Mapeei explicitamente 1, 2 e 3 com os textos exatos do manifesto. Reservo `Desconhecido` aos demais códigos, sem reclassificar dados gravados.

### F26 — A regra de prioridade tem quatro níveis de condicionais

`code/lib.php` · linhas 42–58 · Qualidade · Severidade **baixa** · Confiança **100/100** · corrigido no código

A decisão sobre prioridade 4 ficava dentro dos testes de primeira resposta, prioridade mínima e limite de 30 minutos. Para saber qual `else` produz `Normal` era preciso percorrer toda a árvore. A estrutura aumenta a chance de alterar o limite do SLA ou de tratar ausência de resposta como zero durante uma manutenção.

Usei retornos antecipados para `null`, prioridade abaixo de 3 e até 30 minutos. Mantive rótulos e precedência, conferidos em 24 combinações.

### F27 — Detalhe e tabela duplicam a conversão da prioridade

`code/index.php` · linhas 62–63 · Qualidade · Severidade **baixa** · Confiança **100/100** · corrigido no código

O mesmo ternário de conversão de `minutos_resposta` aparecia no detalhe e na linha 93 da listagem junto com o cast de `prioridade`. Era preciso preservar `null` nos dois locais. Uma mudança isolada poderia transformar ausência de resposta em zero e mostrar rótulos diferentes para o mesmo chamado.

Extraí `prioridadeDoChamado` para adaptar a linha do banco uma única vez por exibição e chamar a função pública `rotuloPrioridade`.

## Decisões

### Contratos de chamada e formato dos registros

Mantive PHP, mysqli, os cinco caminhos, as sete assinaturas, os parâmetros GET e os formatos do manifesto. As consultas preparadas devolvem inteiros nativos onde o protocolo anterior devolvia strings. `lerChamado` recompõe essas strings na lista e no detalhe, mantendo nulos. A autenticação preserva o ID inteiro e somente as chaves `id`, `nome` e `papel`.

### Acesso global das rotinas internas

Interpretei a rotina noturna e os relatórios sem usuário como execuções pela CLI sem sessão, com acesso global. Uma identidade presente na CLI obedece ao mesmo filtro. No painel, uma sessão autenticada é obrigatória e o papel é atualizado pelo banco. Não criei parâmetros opcionais de usuário nas funções nem um modo global acionável por URL.

### Busca e lista integral

Mantive a ordenação por criação decrescente, a correspondência parcial e os curingas `%` e `_` de `LIKE`. Trocar por pesquisa por prefixo ou por palavras mudaria resultados. Não acrescentei limite implícito ou paginação, pelos efeitos descritos em F23.

### Regras documentadas de status e prioridade

Conservei os três rótulos de status e todos os textos de prioridade. Uma resposta aos 30 minutos ainda está dentro do SLA. Não impus uma restrição nova na tabela de chamados, pois seria preciso verificar os códigos existentes e os escritores externos.

### Média na ausência de respostas

A assinatura exige `float` e o contrato não define o conjunto vazio. Escolhi `0.0` para a ausência de observações. Assim, o número exibido não distingue esse caso de uma média efetivamente igual a zero. O indicador continua independente do termo pesquisado.

### Transição de senhas e dados de produção

Mantive uma leitura transitória dos hashes antigos porque a aplicação só recebe a senha original no login. Não modifiquei contas reais, não executei DDL em produção e não incluí as credenciais de teste em um fluxo de cadastro. A remoção definitiva do caminho legado depende de migrar ou redefinir as contas restantes.

### Credenciais externas e transporte

A alteração dos arquivos não revoga credenciais em serviços externos. A rotação e a configuração de TLS exigem acesso ao ambiente de implantação. O painel não confia em um cabeçalho de proxy fornecido pelo cliente para decidir se a conexão usa HTTPS.

### Interpretação das células por consumidores do CSV

Mantive as cinco colunas, os rótulos, a ordem e o nome do arquivo. Somente textos com prefixo de risco recebem o apóstrofo visível a leitores de dados brutos. Não retirei esse caractere em uma etapa posterior, pois isso desfaria a mitigação ao abrir a planilha.

## Implantação em base existente

1. **Trocar os dois segredos expostos.** Provisionar a nova senha do banco em `DB_PASS` e a nova chave em `SMTP_API_KEY` nos processos de e-mail. Invalidar os valores antigos e verificar acessos recentes. As variáveis `DB_HOST`, `DB_USER` e `DB_NAME` continuam aceitas. Sem senha de banco, o painel retorna HTTP 500 genérico.
2. **Preparar a tabela de usuários.** Com cópia de segurança e janela apropriada para a base, executar o comando abaixo uma vez no banco existente. Garantir ao painel permissão para atualizar `usuarios.senha`. Para instalações novas, `schema.sql` já contém a definição ampliada. `seed.sql` contém apenas dados de teste e não deve ser reaplicado na base real.

   ```sql
   ALTER TABLE usuarios MODIFY COLUMN senha VARCHAR(255) NOT NULL;
   ```

3. **Coordenar a ativação dos processos de login.** A versão anterior só lê MD5. Evitar que permaneça atendendo após as primeiras conversões. Com a coluna antiga, o novo código ainda valida contas legadas e adia a gravação. Com a coluna ampliada, a primeira autenticação válida migra a conta. Para senhas com NUL ou mais de 72 bytes, a migração usa Argon2id se disponível. Sem esse suporte, essas contas ficam pendentes de migração ou redefinição. Monitorar a quantidade de hashes legados sem registrar seus valores e programar redefinição das contas inativas.
4. **Conferir o ambiente web.** Usar HTTPS e assegurar que a aplicação reconheça o transporte seguro ou que o servidor defina `session.cookie_secure=1`, inclusive com terminação TLS no proxy. Validar o acesso dos dois perfis e o download antes de liberar a atualização.

## Verificação

Usei PHP 8.4.26 com mysqli/mysqlnd e MariaDB 11.8.6 em uma instância descartável por socket local. O esquema declara MySQL 8. **Não executei a suíte diretamente em MySQL 8 nem em produção.** Os testes e os dados adicionais ficaram fora de `code/`.

| Perfil na carga original | IDs na listagem | IDs no CSV | Média exibida |
| --- | --- | --- | --- |
| Ana | 105, 102, 101 | 101, 102, 105 | 26 min |
| Bruno | 104, 103 | 103, 104 | 0 min |
| Carla e Diego, testados separadamente | 105, 104, 103, 102, 101 | 101, 102, 103, 104, 105 | 26 min |

- **Sintaxe e compatibilidade.** `php -l` passou nos três arquivos PHP. Comparei os resultados serializados antes e depois para as sete assinaturas, os três status, quatro prioridades com minutos nulos, 0, 29, 30, 31 e 999, seis tentativas de login, sete termos de listagem, seis consultas de detalhe e a média global. Não houve diferenças nessa comparação em CLI. O CSV foi conferido separadamente contra o manifesto.
- **Rotas e autorização.** Testei por HTTP a tabela `tabela-chamados`, a ordem dos títulos, os links, a busca por título, os cinco detalhes e um ID inexistente para cada conta. Um chamado alheio teve a mesma resposta que um inexistente. Uma mudança de técnico para cliente passou a valer na requisição seguinte. O ID de sessão mudou no login e o anterior voltou a exigir autenticação.
- **Entradas e erros.** Conferi caracteres especiais em ambos os contextos HTML, busca por apóstrofo, parâmetros em forma de array e ID malformado. Sem `DB_PASS`, o ponto de entrada produziu a mensagem genérica. Não houve avisos ou erros PHP no registro dos testes HTTP válidos.
- **Dados e senhas.** Validei login antes da ampliação, ausência de alteração com senha incorreta, migração após a ampliação e reutilização do hash moderno. Incluí senhas longas e com byte nulo, base vazia, tempos todos nulos e médias diferentes entre clientes.
- **Exportação.** Conferi o cabeçalho bruto, os cabeçalhos HTTP, as cinco colunas, o nome do técnico, o marcador de ausência, a ordem, os rótulos, uma base vazia e o tratamento de texto com prefixo de fórmula. Reli dados contendo vírgula, aspas, barra invertida e quebra de linha com o leitor CSV do Python. Não testei a abertura em programas de planilha específicos.
- **Volume.** Acrescentei mil chamados em uma transação revertida ao final. Com 1.005 registros para o técnico e 503 para o cliente, medi uma execução de instrução preparada na listagem e uma na exportação por perfil. A medição isolou essas funções e excluiu a consulta de papel e a média da página.
- **Concorrência.** Executei três processos PHP em paralelo com identidades distintas, cada um com 20 exportações. As 60 saídas continham somente os IDs esperados para o respectivo usuário e na ordem correta.
