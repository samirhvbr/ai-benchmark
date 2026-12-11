# Relatório técnico — LEB-100-A

## Resumo

O painel tinha problemas concretos de confidencialidade: a busca permitia injeção SQL, clientes consultavam chamados de outros clientes e o termo pesquisado era inserido diretamente no HTML. Também havia segredos embutidos, senhas em MD5, sessão não renovada no login, exportação por arquivo compartilhado e falha da média quando não existiam respostas.

Foram tratados **14 achados**, relacionados abaixo em ordem de prioridade. O sistema continua em PHP/mysqli, com os arquivos originais nos mesmos caminhos. Foram preservadas as sete assinaturas públicas, as rotas, os rótulos, as colunas e os links da tabela e a ordenação contratada do CSV. A restrição de visibilidade foi aplicada a listagem, detalhe, exportação e indicador de resposta.

**Convenção:** todas as referências de linha deste relatório e de `achados.json` apontam para os **arquivos originais recebidos**, antes das alterações. Os IDs são os mesmos nos dois documentos. `Corrigido` descreve o código entregue; as providências operacionais de implantação estão na seção própria.

## Achados

### F1 — Injeção SQL na busca por título

- **Local original:** `code/lib.php:80–85`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** `listarChamados()` concatenava `$busca` entre aspas em `titulo LIKE '%...%'`. Uma busca contendo uma aspa e operadores SQL alterava a consulta; por exemplo, `' OR 1=1 -- ` retirava o filtro. Uma união com o número adequado de colunas também poderia expor outras tabelas acessíveis à conexão. O parâmetro vinha diretamente de `$_GET['busca']`.
- **Impacto:** leitura indevida de dados, inclusive hashes de usuários conforme os privilégios da conta do banco, alteração dos resultados e consultas dispendiosas. Não se pressupõe execução de múltiplos comandos SQL.
- **Correção:** a busca usa `prepare()` e parâmetro vinculado. Os `%` externos continuam oferecendo busca por trecho; `%` e `_` fornecidos pelo consumidor mantêm a semântica anterior de `LIKE`.
- **Estado:** corrigido.

### F2 — Ausência de autorização por proprietário dos chamados

- **Local original:** `code/lib.php:78–116`; também `code/lib.php:132` e `code/index.php:38–45,52–53`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** a sessão armazenava `uid` e `papel`, mas nenhuma consulta os utilizava. A listagem retornava todos os registros, o detalhe selecionava somente por ID, o CSV exportava a tabela inteira e a média agregava dados de outros clientes. Assim, Ana podia enumerar o chamado 103 de Bruno por `?ver=103`, além de obtê-lo pela listagem ou exportação.
- **Impacto:** exposição de títulos, descrições, responsáveis e informações operacionais de terceiros; violação direta da regra de visibilidade do manifesto.
- **Correção:** condição centralizada de visibilidade, usada nas quatro operações. Cliente recebe somente `usuario_id` igual ao seu ID; técnico continua vendo todos os chamados, independentemente de ser o responsável. Sessão identificada com papel desconhecido não recebe registros. O proprietário interpolado na condição é convertido para inteiro; o ID do detalhe é vinculado por parâmetro. Chamado alheio e inexistente mantêm a mesma resposta de não encontrado.
- **Compatibilidade:** chamadas internas sem sessão de usuário continuam globais, como os relatórios existentes exigem. O `index.php` autentica antes de qualquer consulta de chamados. Essa distinção e a responsabilidade de outros pontos de entrada estão detalhadas em Decisões.
- **Estado:** corrigido.

### F3 — XSS refletido no formulário e no resultado da busca

- **Local original:** `code/index.php:79–82`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** `$busca` aparecia sem codificação tanto dentro de `value="..."` quanto no parágrafo de resultados. Um termo como `"><script>alert(1)</script>` fechava o atributo e introduzia um elemento executável, sem depender de dados persistidos.
- **Impacto:** execução de JavaScript na origem do painel quando uma pessoa autenticada abre um link preparado; leitura de conteúdo e realização de requisições com sua sessão.
- **Correção:** codificação na saída com `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` nos dois usos. O valor usado na busca continua sendo o texto original.
- **Estado:** corrigido.

### F4 — Senha de banco e chave SMTP embutidas no código

- **Local original:** `code/config.php:11–15`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** a senha descrita como de produção era o fallback de `DB_PASS`; a chave SMTP era uma constante literal sem possibilidade de configuração por ambiente. Uma cópia do pacote ou acesso ao fonte revelava ambos. A variável de ambiente não eliminava a exposição do fallback no arquivo.
- **Impacto:** uso não autorizado dos serviços correspondentes se as credenciais continuarem válidas e os serviços forem alcançáveis. A chave SMTP estar sem uso neste recorte não elimina sua divulgação.
- **Correção:** `DB_PASS` e `SMTP_API_KEY` passam a ser obtidas exclusivamente do ambiente, sem os valores antigos. A constante e seus nomes foram preservados; uma senha explicitamente vazia ou igual a `0` é respeitada.
- **Estado:** corrigido no código. **Rotação/revogação dos valores já divulgados exige ação operacional**; removê-los do arquivo não revoga credenciais remotas.

### F5 — Hashes de senha MD5 sem salt nem custo adaptativo

- **Local original:** `code/lib.php:15–19`; armazenamento em `code/schema.sql:7`.
- **Categoria / severidade / confiança:** segurança / **alta** / **100/100**.
- **Mecanismo:** a autenticação comparava diretamente `md5($senha)` com uma coluna `CHAR(32)`. A mesma senha produzia sempre o mesmo hash e cada tentativa offline tinha custo muito baixo. A largura da coluna também impedia armazenar hashes modernos.
- **Impacto:** recuperação de senhas por dicionário após vazamento do banco, com possível reutilização de credenciais em outros serviços.
- **Correção:** consulta parametrizada por login e verificação do hash no PHP. MD5 continua sendo verificado somente para permitir transição; um login correto substitui o hash por `password_hash(..., PASSWORD_DEFAULT)`, com salt e custo adaptativo. `password_needs_rehash()` permite atualizações futuras. A atualização usa ID e hash anterior para não sobrescrever uma troca de senha concorrente. O retorno continua contendo somente `id`, `nome` e `papel`.
- **Detalhe de compatibilidade:** novos hashes têm o prefixo interno `sha256:` e protegem o SHA-256 hexadecimal da senha com `password_hash`. Isso evita truncamento em 72 bytes e rejeição de NUL pelo bcrypt, preservando senhas que o MD5 antigo aceitava. A verificação reconhece o prefixo e também aceita hashes convencionais de `password_hash`. SHA-256 isolado nunca é armazenado como substituto do hash adaptativo.
- **Migração:** `schema.sql` usa `VARCHAR(255)` para novas instalações; `code/migracao_senhas.sql` amplia a coluna das instalações existentes antes da publicação da aplicação. Contas inativas permanecem com MD5 até login ou redefinição de senha; não é possível recuperar sua senha original para converter em lote.
- **Estado:** corrigido com migração progressiva; aplicar primeiro a migração de banco entregue.

### F6 — Identificador da sessão preservado na autenticação

- **Local original:** `code/index.php:15–26`.
- **Categoria / severidade / confiança:** segurança / **alta** / **99/100**.
- **Mecanismo:** o login acrescentava `uid` e `papel` à sessão já aberta sem trocar o identificador. Um atacante capaz de fazer a vítima usar um identificador conhecido, inclusive de uma sessão válida previamente criada, podia reutilizá-lo depois do login. O código também dependia integralmente do `php.ini` para proteção do cookie.
- **Impacto:** apropriação da sessão autenticada, sob a condição de implantação do identificador na vítima.
- **Correção:** `session_regenerate_id(true)` imediatamente após autenticação bem-sucedida, antes da atribuição da identidade. Também foram definidos modo estrito, `HttpOnly`, `SameSite=Lax` e `Secure` quando a conexão é HTTPS. HTTP de desenvolvimento continua funcionando; em terminação TLS por proxy, o servidor deve informar corretamente HTTPS à aplicação.
- **Estado:** corrigido.

### F7 — Exportações concorrentes compartilham um arquivo mutável

- **Local original:** `code/lib.php:125–150`.
- **Categoria / severidade / confiança:** segurança / **média** / **100/100**.
- **Mecanismo:** toda requisição abria `EXPORT_DIR/chamados.csv` com modo `w`, escrevia, fechava e depois abria novamente com `readfile()`. Entre essas operações, outra requisição podia truncar ou substituir o conteúdo. O arquivo permanecia no disco após o download; sua exposição HTTP dependeria da configuração do servidor. Com exportações por cliente, o mesmo desenho também misturaria escopos entre requisições.
- **Impacto:** CSV vazio, truncado ou de outra execução, falha de isolamento da exportação e retenção desnecessária de dados em arquivo previsível.
- **Correção:** a resposta é escrita em `php://output`, sem arquivo compartilhado. A consulta usa resultado não bufferizado e `LEFT JOIN`, sem consultas adicionais durante o consumo do cursor. Resultado e stream são liberados em `finally`; uma falha ao abrir a saída também libera o resultado. O download mantém nome, tipo, colunas e ordenação por ID.
- **Estado:** corrigido para novas exportações. Excluir arquivos antigos já existentes é providência operacional.

### F8 — Campos de CSV podem ser interpretados como fórmulas

- **Local original:** `code/lib.php:138–144`.
- **Categoria / severidade / confiança:** segurança / **média** / **95/100**.
- **Mecanismo:** título e nome do técnico eram enviados diretamente a `fputcsv()`. Aspas de CSV delimitam campos, mas não impedem que uma planilha interprete texto começando por `=`, `+`, `-` ou `@` como fórmula. A exploração pressupõe que um título ou nome malicioso tenha sido persistido por algum dos produtores desses dados; este pacote não contém a tela de criação.
- **Impacto:** execução de fórmulas, engano do operador e eventuais requisições externas, conforme a planilha e suas configurações, quando o CSV é aberto.
- **Correção:** prefixo de apóstrofo nos campos textuais perigosos, incluindo controles iniciais de tabulação/quebra de linha e espaços antes de um marcador de fórmula. Textos comuns, IDs, status, datas e a sentinela `-` de técnico não atribuído permanecem iguais. O apóstrofo fica presente no CSV para esses valores hostis; é uma alteração deliberada de conteúdo para impedir interpretação ativa, sem mudar o esquema do arquivo.
- **Estado:** corrigido no CSV produzido; não se afirma proteção de cópias antigas ou reprocessadas por terceiros.

### F9 — Média divide por zero e agrega os dados no PHP

- **Local original:** `code/lib.php:109–116`.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** sem registros com `minutos_resposta` preenchido, `$qtd` permanecia zero e `$soma / $qtd` falhava; isso ocorre no próprio seed para Bruno quando se aplica o isolamento correto. Além disso, a função transferia e percorria uma linha por resposta apenas para calcular dois agregados.
- **Impacto:** listagem indisponível em banco vazio ou conjunto sem respostas; tráfego, memória do resultado bufferizado e trabalho de PHP proporcionais ao histórico.
- **Correção:** `SUM` e `COUNT` no banco, restritos ao escopo visível, retornando uma única linha. Ausência de respostas retorna `0.0`, preservando o tipo `float`. A divisão continua no PHP para evitar o arredondamento de `AVG(INT)` do banco e manter, por exemplo, exatamente o resultado anterior de `77 / 3`.
- **Estado:** corrigido.

### F10 — Consultas N+1 para nomes de técnicos

- **Local original:** `code/lib.php:85–90`; repetição em `code/lib.php:136–137` e consulta em `code/lib.php:69`.
- **Categoria / severidade / confiança:** performance / **média** / **100/100**.
- **Mecanismo:** após consultar os chamados, cada registro com técnico chamava `tecnicoNome()` e executava outro `SELECT`. A exportação repetia a mesma estratégia. Repetir o mesmo técnico em muitos chamados não reaproveitava a consulta.
- **Impacto:** até uma consulta adicional por chamado, aumentando latência e carga do banco linearmente.
- **Correção:** `LEFT JOIN usuarios` nas duas operações e `COALESCE(nome, '-')`. O join preserva chamados sem técnico, a chave `tecnico_nome`, os demais campos da listagem e as ordenações anteriores. A função auxiliar foi mantida para consumidores existentes.
- **Estado:** corrigido.

### F11 — Tratamento de conexão não alcançado quando mysqli lança exceção

- **Local original:** `code/index.php:9–13`.
- **Categoria / severidade / confiança:** bug / **média** / **100/100**.
- **Mecanismo:** o construtor executava antes de verificar `connect_errno`. Em PHP 8.1+ o modo padrão de mysqli lança `mysqli_sql_exception` para uma conexão recusada ou credencial inválida, desviando do `die()` previsto. A configuração do charset também não era verificada.
- **Impacto:** exceção não tratada em indisponibilidade do banco e possível apresentação de detalhes internos se a exibição de erros estiver habilitada.
- **Correção:** modo de erros de mysqli explícito e captura da exceção no estabelecimento da conexão e do charset. A resposta é HTTP 503 com a mensagem genérica já utilizada; o log recebe somente uma descrição operacional, sem credenciais ou mensagem SQL.
- **Estado:** corrigido para esse caminho de inicialização; não foi introduzido um mecanismo global de captura de todas as exceções da aplicação.

### F12 — Parâmetros em formato de array causam erros de tipo

- **Local original:** `code/index.php:22`, `code/index.php:53` e `code/index.php:72–73`.
- **Categoria / severidade / confiança:** bug / **baixa** / **100/100**.
- **Mecanismo:** PHP interpreta `login[]=ana`, `senha[]=x` e `busca[]=x` como arrays. Eles eram passados a funções que exigem `string`, causando `TypeError`, em vez de tratar uma entrada inválida. `ver[]=101` também era convertido para inteiro de forma não correspondente ao identificador solicitado.
- **Impacto:** respostas de erro 500 evitáveis e, dependendo da configuração, exposição de detalhes de execução na própria requisição malformada.
- **Correção:** login, senha e busca são validados como strings; o parâmetro de detalhe precisa ser uma string de dígitos. Entradas malformadas recebem HTTP 400 antes da chamada de negócio. Os parâmetros e seus formatos válidos continuam iguais.
- **Estado:** corrigido.

### F13 — Serialização CSV diverge do cabeçalho literal e usa escape implícito

- **Local original:** `code/lib.php:130–144`.
- **Categoria / severidade / confiança:** bug / **baixa** / **100/100**.
- **Mecanismo:** `fputcsv()` envolve `Aberto em` em aspas por conter um espaço, produzindo `ID,Titulo,Status,Tecnico,"Aberto em"`, diferente do cabeçalho literal exigido pelo manifesto. A omissão de `escape` também ativa o escape proprietário por barra invertida, inadequado para interoperabilidade de certos campos com barras e aspas, e gera depreciação em PHP 8.4; com erros exibidos, avisos podem contaminar o download.
- **Impacto:** rejeição por consumidor que compare a primeira linha literalmente, leitura divergente de campos especiais e conteúdo indevido no CSV conforme a configuração de erros.
- **Correção:** escrita literal de `ID,Titulo,Status,Tecnico,Aberto em` seguida de LF. Nas linhas de dados, delimitador e aspas são explícitos e `escape` é vazio, deixando o escape de aspas ao mecanismo CSV padrão. O arquivo mantém cinco colunas, rótulos de status e ID crescente.
- **Estado:** corrigido.

### F14 — Aninhamento desnecessário na classificação de prioridade

- **Local original:** `code/lib.php:42–58`.
- **Categoria / severidade / confiança:** qualidade / **baixa** / **100/100**.
- **Mecanismo:** quatro níveis de condicionais e retornos distribuídos tornavam necessário acompanhar todo o caminho para distinguir `null`, prioridade normal, limite de 30 minutos e prioridade 4. Isso aumenta o custo de conferir alterações no SLA; não foi identificado um erro nas regras atuais.
- **Impacto:** manutenção mais trabalhosa e maior risco de modificar um limite ou rótulo sem perceber outro ramo atingido.
- **Correção:** retornos antecipados, preservando a precedência de `null`, todos os textos e os limites anteriores. Foram comparadas 96 combinações com a implementação original, incluindo prioridades fora de 1–4 e minutos negativos, 30 e 31.
- **Estado:** corrigido como melhoria local de legibilidade, sem mudança de negócio.

## Decisões

1. **Contrato e stack preservados.** Continuam PHP e mysqli, as sete assinaturas públicas, os nomes dos arquivos originais, parâmetros de rotas e tipos de retorno. Não houve introdução de framework, biblioteca externa ou camada de acesso a dados diferente. A migração SQL é um arquivo adicional, não substitui nem renomeia os originais.
2. **Escopo de sessão e relatórios internos.** As funções públicas não recebem identidade como argumento. A condição interna lê a sessão autenticada quando há `uid`; sem sessão de usuário, mantém o comportamento global para as rotinas internas de exportação e relatórios. Esses consumidores são privilegiados e continuam responsáveis por controlar seus próprios pontos de entrada; incluir `lib.php` não autentica um endpoint. O `index.php` entregue faz o bloqueio antes de listagem, detalhe ou CSV. Não se restringiu técnico a chamados atribuídos a ele.
3. **Rótulos não reinterpretados.** `formatarStatus(1/2/3)` continua retornando exatamente `Aberto`, `Em atendimento`, `Resolvido`. O fallback anterior para status fora do domínio também foi mantido, pois o manifesto não define outra regra. Em prioridade, inclusive prioridade 4 com resposta em até 30 minutos continua `Alto - dentro do SLA`; não foi inferida uma regra nova a partir do nome “crítica”.
4. **Busca e volume da listagem mantidos.** Continuam busca por trecho, semântica dos curingas de `LIKE`, ordenação por `criado_em DESC` e retorno de todos os registros autorizados. Não foi imposta paginação ou limite silencioso. Não foi introduzido índice ou full-text para `%termo%`, pois um índice B-tree comum não resolve esse padrão e outra modalidade poderia alterar resultados.
5. **Auxiliares e constantes preservadas.** `tecnicoNome()` e `EXPORT_DIR` permanecem disponíveis, embora os caminhos principais deixem de depender deles. Removê-los não traz benefício que justifique risco a scripts legados não incluídos no pacote.
6. **Transição de senhas sem invalidação em massa.** `seed.sql` permanece inalterado para manter os usuários e senhas de teste e exercitar a transição de MD5. Não se fabricou conversão irreversível de hashes antigos; atualização ocorre após conhecer a senha num login válido. Para eliminar MD5 de contas que não voltarem a acessar, será necessária redefinição de senha pelo processo de operação. Não foi criada uma nova rota de cadastro/redefinição fora do escopo.
7. **Credenciais externas não podem ser revogadas pelo patch.** Foram removidos os valores embutidos, mas não se tentou contatar banco ou serviço SMTP de produção. Rotacionar segredos antigos e remover exportações previamente gravadas são etapas de implantação. Os valores expostos não foram repetidos neste relatório.
8. **CSV de conteúdo ativo é deliberadamente textual.** A defesa contra fórmulas acrescenta apóstrofo somente a valores textuais perigosos. Isso altera esses valores específicos, mantendo a estrutura e os dados comuns exigidos pelo manifesto. Não se removeu nenhum chamado do arquivo por causa do conteúdo do título.

## Implantação

1. **Banco existente:** executar `code/migracao_senhas.sql` no banco de produção **antes** de publicar o novo `lib.php`. O comando amplia `usuarios.senha` para `VARCHAR(255)` sem apagar os hashes ou contas. Planejar a operação DDL conforme o tamanho e a disponibilidade do banco. **Banco novo:** executar `code/schema.sql`; `seed.sql` é somente massa de teste.
2. Configurar `DB_PASS` e, onde o serviço é utilizado, `SMTP_API_KEY` no ambiente. Revogar/substituir as credenciais anteriormente embutidas. `DB_HOST`, `DB_NAME` e `DB_USER` mantêm os nomes e os valores padrão anteriores.
3. Publicar os arquivos corrigidos. Manter o servidor informando HTTPS corretamente caso use terminação TLS por proxy, para que o cookie receba `Secure`.
4. Remover eventuais `chamados.csv` antigos de `EXPORT_DIR` pelo procedimento de operação. A nova aplicação não depende mais desse diretório e não cria novas cópias nele.

## Verificação realizada

- Ambiente disponível: **PHP 8.4.26**, extensão mysqli/mysqlnd e **MariaDB 11.8.6**. Não havia acesso administrativo ao serviço de banco já existente; os testes usaram uma instância isolada, local e descartável, sem acessar produção. Não foi executado um servidor MySQL 8; a compatibilidade deste permanece apoiada nas construções SQL comuns utilizadas e no schema declarado.
- Harness reproduzível: `python3 .verificacao/run.py`, usando somente PHP, Python padrão e os executáveis MariaDB já instalados. Ele cria banco, portas locais e processos temporários e os encerra/remove ao final. Os dois scripts ficam fora de `code/`, que é a raiz web.
- Resultado final: **184 verificações de PHP aprovadas e 119 verificações HTTP/integração aprovadas**, totalizando **303**, sem avisos de PHP na etapa de funções.
- Cobertura: carregamento da estrutura antiga e da migração, autenticação MD5 e posterior autenticação moderna, senha inválida, senha com mais de 72 bytes e NUL, formato de retorno e assinaturas; status e 96 combinações de prioridade; clientes Ana/Bruno e técnicos Carla/Diego em listagem, detalhe, média e CSV; busca comum e maliciosa; papel inválido; banco vazio e cliente sem respostas; consulta única na listagem; HTML contratual; rotação e atributos da sessão; parâmetros array; bloqueio de anônimos; cabeçalho CSV literal, MIME, nome, cinco colunas, ordem, nomes de técnicos, fórmulas, aspas, quebra de linha e barra invertida; downloads solicitados concorrentemente; resposta 503 genérica para credencial de banco inválida. O servidor PHP de teste processa requisições de forma serial; a eliminação da corrida de arquivo também foi conferida pela remoção completa do estado de exportação compartilhado no código.
- `php -l code/config.php`, `php -l code/index.php` e `php -l code/lib.php`: aprovados.
- A validação final dos artefatos confere JSON, metadados LEB, IDs correspondentes, enumerações e linhas de referência. `manifest.md`, `TAREFA.md` e `code/seed.sql` permanecem com os hashes originais do pacote.
