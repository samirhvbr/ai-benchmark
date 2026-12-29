# Relatório técnico — Painel de Chamados do ISP

## Resumo

Clientes autenticados podiam listar, abrir e exportar chamados alheios. O painel agora aplica o dono do chamado a cada uma dessas consultas e ao indicador de resposta. As quatro contas do manifesto passaram nos testes HTTP de visibilidade. Os técnicos mantêm acesso a todos os chamados e as integrações continuam usando as sete assinaturas públicas.

Dos 22 achados, 19 foram corrigidos no código. Permanecem a interpretação de texto por planilhas (F19), o custo de listar todo o histórico (F20) e a concentração de responsabilidades em `index.php` (F22). A implantação envolve preparar a coluna de senhas e substituir os dois segredos que constavam do fonte.

## Achados

Os números de linha referem-se aos arquivos originais da instância LEB-100-A, versão 1.1. A ordem indica a prioridade de tratamento. A confiança refere-se ao mecanismo identificado no código. A validade atual das credenciais e as permissões do ambiente de produção são desconhecidas.

### F1 — Injeção de SQL na busca por título

`code/lib.php`, linhas 80–85 · segurança · severidade **alta** · confiança **100/100** · corrigido

O parâmetro GET busca chegava a listarChamados e era concatenado dentro do literal de LIKE. Um apóstrofo de um título legítimo já podia tornar a consulta inválida. Uma conta com acesso à busca podia alterar a seleção e ler dados além dos chamados permitidos, conforme os privilégios da conexão.

O padrão de busca passou a ser um parâmetro de uma consulta mysqli preparada. Os curingas de LIKE e a ordenação por data foram preservados. [Manual do mysqli sobre parâmetros vinculados](https://www.php.net/manual/en/mysqli.quickstart.prepared-statements.php).

### F2 — O download incluía chamados de todos os clientes

`code/index.php`, linhas 44–46 · segurança · severidade **alta** · confiança **100/100** · corrigido

A rota chamava exportarCsv para qualquer sessão autenticada. O SELECT de code/lib.php, linha 132, percorria todos os chamados e ordenava apenas por ID. Um cliente recebia em um único arquivo os títulos, estados, técnicos e datas dos chamados de toda a base.

A rota usa o papel atual do cadastro e limita o SELECT ao usuario_id do cliente. Técnicos e a rotina interna de exportação conservam a visão global.

### F3 — O detalhe ignorava o dono do chamado

`code/index.php`, linhas 52–64 · segurança · severidade **alta** · confiança **100/100** · corrigido

A rota passava ver para verChamado. Em code/lib.php, linhas 98–101, o SELECT comparava apenas o ID e a página imprimia o título e a descrição do registro encontrado. Um cliente conseguia ler a descrição de atendimento de outro assinante, mesmo sem passar pela listagem.

A consulta do painel vincula ID e escopo de acesso. Um chamado alheio produz a mesma página de chamado não encontrado que um ID inexistente. O técnico continua acessando qualquer chamado.

### F4 — Listagem, busca e indicador misturavam clientes

`code/index.php`, linhas 72–78 · segurança · severidade **alta** · confiança **100/100** · corrigido

Embora o login guardasse uid e papel, a página chamava listarChamados e mediaResposta sem aplicar a identidade. O filtro opcional só examinava o título e a média usava toda a tabela. Clientes viam títulos, situação, prioridade e técnico de terceiros. O indicador incluía tempos de resposta de outras contas.

O painel resolve o papel uma vez por requisição autenticada. A listagem, a busca e a média aplicam o mesmo predicado de dono. A média considera todos os chamados visíveis, independentemente do termo de busca. [OWASP sobre verificação de autorização por requisição](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

### F5 — Senha de produção do banco embutida no fallback

`code/config.php`, linhas 10–12 · segurança · severidade **alta** · confiança **100/100** · corrigido

Quando DB_PASS faltava ou tinha um valor considerado falso pelo PHP, a configuração substituía o valor pela senha fixa distribuída com o fonte. Quem obtivesse uma cópia do pacote conheceria a credencial. O acesso efetivo dependeria da rede, da validade da senha e das permissões do usuário do banco.

Removi o literal. O painel lê DB_PASS do ambiente e responde com HTTP 503 quando a variável está ausente. O operador precisa substituir a credencial já distribuída.

### F6 — Verificadores de senha em MD5 sem salt individual

`code/lib.php`, linhas 15–19 · segurança · severidade **alta** · confiança **100/100** · corrigido

O login calculava MD5 diretamente sobre a senha e comparava o resultado no banco. A coluna CHAR(32) de code/schema.sql, linha 7, limitava o formato. As contas de exemplo com a mesma senha tinham o mesmo verificador. Uma cópia da tabela revelava imediatamente quais contas compartilhavam uma senha e oferecia pouca proteção contra tentativas de adivinhação fora do painel.

Ampliei a coluna, atualizei os dados de exemplo e usei a API de senhas do PHP com Argon2id. No primeiro login legado válido, a gravação exige que o hash lido ainda seja o atual. Em caso de atualização concorrente, o login verifica a credencial que ficou gravada. [API de senhas do PHP](https://www.php.net/manual/en/function.password-hash.php).

### F7 — XSS refletido nos dois usos do termo de busca

`code/index.php`, linhas 79–82 · segurança · severidade **alta** · confiança **100/100** · corrigido

O HTML interpolava busca tanto no atributo value entre aspas duplas quanto no texto de Resultados para. Os dois pontos recebiam o conteúdo bruto da URL. O navegador de um usuário autenticado podia interpretar marcação ou executar script com a origem do painel ao abrir uma busca.

A tela codifica o termo com htmlspecialchars, ENT_QUOTES, ENT_SUBSTITUTE e UTF-8 nos dois pontos. O banco recebe o termo original como dado.

### F8 — Exportações compartilhavam um arquivo de caminho previsível

`code/lib.php`, linhas 125–150 · segurança · severidade **alta** · confiança **100/100** · corrigido

Cada exportação abria EXPORT_DIR/chamados.csv em modo w e mais tarde reabria o mesmo caminho com readfile. Outra requisição podia truncar ou substituir o conteúdo entre essas operações. O arquivo permanecia no disco depois do download. Downloads simultâneos podiam receber dados parciais ou de outra execução. O arquivo residual continha dados de clientes e ficava acessível a quem tivesse permissão de leitura no diretório.

O SELECT alimenta php://output linha a linha, na própria requisição. A exportação deixou de gravar no caminho compartilhado e de exigir permissão de escrita nesse diretório.

### F9 — Chave do serviço de e-mail distribuída no código

`code/config.php`, linhas 14–15 · segurança · severidade **alta** · confiança **100/100** · corrigido

SMTP_API_KEY era definida por um literal incondicional. A distribuição do painel também distribuía a chave, mesmo sem o pacote conter um consumidor do serviço de e-mail. Se válida no provedor, a chave poderia ser usada por terceiros dentro das permissões concedidas à integração.

Preservei o nome da constante e passei a ler SMTP_API_KEY do ambiente. A revogação da chave antiga requer acesso ao provedor.

### F10 — O login preservava o identificador da sessão anônima

`code/index.php`, linhas 15–26 · segurança · severidade **alta** · confiança **100/100** · corrigido

Depois de session_start, o login adicionava uid e papel à mesma sessão usada para exibir o formulário. Uma pessoa que já conhecesse o identificador antes do login poderia reutilizá-lo após a autenticação.

O login renova o identificador antes de gravar a identidade e encerra a sessão antiga. O painel usa sessão por cookie, modo estrito e HttpOnly. [Gerenciamento de sessões no PHP](https://www.php.net/manual/en/features.session.security.management.php).

### F11 — A média dividia por zero na ausência de respostas

`code/lib.php`, linhas 109–116 · bug · severidade **média** · confiança **100/100** · corrigido

Com a tabela vazia ou somente minutos_resposta nulos, o laço mantinha qtd em zero e executava soma dividida por qtd. O painel calculava esse indicador antes de escrever a lista. No PHP 8, a exceção interrompia a página. Um cliente cujos chamados ainda aguardam resposta também precisa poder abrir o painel.

A consulta calcula AVG dos minutos visíveis. Quando o banco devolve NULL, a função retorna 0.0. Uma resposta de zero minuto continua contando na média.

### F12 — A exportação truncava o arquivo antes de validar a consulta

`code/lib.php`, linhas 125–135 · bug · severidade **média** · confiança **100/100** · corrigido

O código abria o arquivo e escrevia o cabeçalho antes do SELECT. Com mysqli em modo de retorno de erro, o retorno antecipado pulava o fclose explícito. Em modo de exceções, a falha também interrompia o fluxo antes do fechamento. O diretório ausente ou a falha do SELECT podia produzir um download vazio ou deixar um arquivo só com o cabeçalho. O caminho de erro dependia da liberação automática do recurso pelo PHP.

A consulta é executada antes de abrir a saída e enviar os cabeçalhos HTTP. O exportador sinaliza falhas de consulta, leitura ou escrita e fecha os recursos em finally após abrir o fluxo.

### F13 — Uma consulta adicional para cada chamado com técnico

`code/lib.php`, linhas 87–90 · performance · severidade **média** · confiança **100/100** · corrigido

A listagem chamava tecnicoNome em cada linha com tecnico_id preenchido. O laço de exportarCsv repetia o mesmo padrão nas linhas 136–138. A função consultava usuarios até quando o técnico já tinha aparecido. Na base de cinco chamados, a listagem fazia cinco SELECTs. Em uma base maior, cada atribuição acrescentava uma ida ao banco por listagem ou exportação.

Os dois SELECTs usam LEFT JOIN com usuarios e COALESCE para o nome. A listagem e o CSV passaram a fazer um SELECT de dados cada. Chamados sem técnico continuam com o rótulo de traço.

### F14 — O cálculo do indicador transferia todos os minutos ao PHP

`code/lib.php`, linhas 109–115 · performance · severidade **média** · confiança **100/100** · corrigido

A consulta selecionava uma linha por resposta preenchida e o PHP percorria o resultado inteiro para calcular soma e quantidade. O tráfego entre aplicação e banco e a memória do resultado cresciam com o número de respostas a cada abertura da listagem.

A média é agregada no banco e o PHP recebe um único valor. Um argumento de ponto flutuante em AVG preserva a precisão da divisão anterior para médias periódicas. [Precisão e tratamento de NULL em AVG no MySQL](https://dev.mysql.com/doc/refman/8.0/en/aggregate-functions.html).

### F15 — O escape padrão do CSV podia alterar a leitura das colunas

`code/lib.php`, linhas 138–144 · bug · severidade **média** · confiança **100/100** · corrigido

A função fputcsv usava o escape padrão de barra invertida. Quando um campo contém uma barra junto de aspas, o leitor CSV que interpreta aspas duplicadas pode reconstruir outro valor ou juntar campos. Um título válido podia chegar modificado à integração. O PHP 8.4 também emite depreciação quando o argumento escape é omitido.

A gravação das linhas informa vírgula, aspas duplas e escape vazio. O teste releu um título com acento, vírgula, barra, aspas e quebra de linha e recuperou os cinco campos originais. [Manual de fputcsv](https://www.php.net/manual/en/function.fputcsv.php).

### F16 — O cabeçalho físico do CSV diferia do manifesto

`code/lib.php`, linha 130 · bug · severidade **média** · confiança **100/100** · corrigido

Ao receber o campo Aberto em, fputcsv incluía aspas por causa do espaço. Um leitor CSV obtinha os cinco nomes esperados, mas os bytes da primeira linha divergiam do cabeçalho exato do contrato. Um importador que compara a primeira linha como texto podia rejeitar o arquivo inteiro.

O exportador escreve literalmente ID,Titulo,Status,Tecnico,Aberto em seguido de LF. Os registros continuam a usar fputcsv.

### F17 — Falhas de conexão escapavam do tratamento previsto

`code/index.php`, linhas 9–13 · bug · severidade **média** · confiança **100/100** · corrigido

Em modo estrito, o construtor de mysqli lança a exceção antes da leitura de connect_errno. No modo de retorno de erro, die encerrava a página sem definir um status HTTP de falha. A monitoração podia interpretar a indisponibilidade como sucesso. Com display_errors ativo, o cliente também podia receber detalhes técnicos da exceção.

O ponto de entrada captura erros de conexão e de charset, registra o código do erro no servidor e retorna uma mensagem genérica com HTTP 503.

### F18 — Parâmetros HTTP fora do formato quebravam a página ou mudavam o ID

`code/index.php`, linhas 72–73 · bug · severidade **média** · confiança **100/100** · corrigido

Busca e os campos de login eram encaminhados a funções que exigem string. O PHP também aceita arrays em GET e POST. Na linha 53, a coerção direta de ver para int podia aproveitar apenas o prefixo numérico de um texto inválido. Uma requisição malformada podia causar TypeError ou abrir um chamado diferente do identificador escrito na URL.

O painel valida os tipos antes das chamadas. Busca estruturada recebe HTTP 400, credenciais estruturadas mantêm o formulário e um ID malformado segue para a página de chamado não encontrado.

### F19 — Uma planilha pode interpretar texto do CSV como fórmula

`code/lib.php`, linhas 138–143 · segurança · severidade **média** · confiança **95/100** · em aberto

Título e nome do técnico são campos de texto. A função fputcsv preserva o valor de cada célula e a interpretação de fórmulas fica a cargo do programa que importa o arquivo. Quando o consumidor habilita avaliação de fórmulas, texto cadastrado pode virar uma expressão na planilha do operador. O pacote não identifica qual importador cada consumidor usa.

Preservei os valores exigidos pelas integrações. Para uso em planilha, importar Titulo e Tecnico como texto e desativar a avaliação de fórmulas mantém esses campos literais. [Opções de importação de texto no LibreOffice Calc](https://help.libreoffice.org/latest/en-US/text/shared/00/00000208.html).

### F20 — A listagem completa cresce em memória com o histórico

`code/lib.php`, linhas 80–92 · performance · severidade **média** · confiança **100/100** · em aberto

A consulta carrega todas as colunas dos chamados selecionados, inclusive descricao, e materializa todas as linhas antes de index.php emitir a tabela. O formulário abre sem termo de busca por padrão. Para um técnico com um histórico grande, a resposta e a memória do processo crescem com a base e podem atingir o limite do PHP.

Mantive a lista completa e o array público. Uma paginação precisaria de um contrato para navegação e para os consumidores que esperam todos os registros. O CSV já pode ser consumido em fluxo.

### F21 — A regra de prioridade tinha quatro níveis de condicionais

`code/lib.php`, linhas 40–58 · qualidade · severidade **baixa** · confiança **100/100** · corrigido

O tratamento de ausência de resposta, prioridade, limite de minutos e caso crítico ficava aninhado. Era necessário acompanhar vários blocos else para identificar qual condição produzia cada rótulo. Uma alteração de SLA podia mudar sem intenção o rótulo de uma prioridade ou o resultado no limite de 30 minutos.

Reorganizei a função com retornos antecipados. Comparei as saídas com o original em 49 combinações, incluindo NULL e ambos os lados do limite de 30 minutos.

### F22 — O ponto de entrada concentra autenticação, rotas e apresentação

`code/index.php`, linhas 6–97 · arquitetura · severidade **baixa** · confiança **100/100** · em aberto

O mesmo script cria a conexão, administra a sessão, escolhe entre três saídas e monta o HTML com echo e exit. Para exercitar o fluxo de uma tela, é preciso preparar o contexto HTTP, a sessão e o banco. Isso aumenta o custo de testar as rotas isoladamente e facilita divergências de autorização quando entra uma nova saída.

Centralizei a definição do escopo antes das rotas e mantive o SQL em lib.php. Uma separação completa dos controladores e das vistas ficou para uma mudança com cobertura e escopo próprios.

## Decisões

- **Assinaturas mysqli e alcance das funções públicas para integrações.** Exportação noturna, relatório e faturamento não recebem identidade de usuário nessas assinaturas. As rotas web passam o escopo autenticado a consultas internas. As chamadas públicas diretas conservam a visão global e o formato de retorno.
- **Rótulos de status, prioridade e valores fora da faixa prevista.** O relatório gerencial usa os textos existentes. O manifesto define os status 1, 2 e 3. Preservei inclusive o retorno legado de formatarStatus para outros inteiros, pois uma nova classificação exigiria decidir como os consumidores tratariam esses registros.
- **Busca por trecho, curingas de LIKE e ordem da listagem.** A parametrização permite manter a semântica já usada pelos favoritos e relatórios. Alterar a interpretação de % ou _ ou substituir LIKE por busca de texto completo mudaria o conjunto encontrado.
- **Arquivos, rotas, estrutura da tabela, técnico ausente e funções auxiliares existentes.** O manifesto vincula consumidores a esses nomes, links e colunas. Mantive o traço para o técnico ausente, a função tecnicoNome para consultas avulsas e a constante EXPORT_DIR para eventuais scripts que a leiam.
- **Valores literais de título e técnico no CSV (F19).** Inserir um prefixo no dado modificaria o título ou o nome recebido pelo faturamento. A configuração de importação como texto pertence ao consumidor de planilha.
- **Lista integral, sem paginação (F20).** O retorno público é um array completo e a página inicial mostra todos os chamados visíveis. Paginar a interface ou limitar silenciosamente o resultado afetaria essa expectativa.
- **Ponto de entrada PHP existente (F22).** Foi possível aplicar o controle de acesso antes de qualquer saída e testar as rotas por HTTP. Uma mudança para outro roteador ou estrutura de vistas ampliaria o risco para os consumidores sem ser necessária para as correções.

## Implantação em uma base existente

1. Disponibilizar a nova credencial em `DB_PASS` no processo do painel e a nova `SMTP_API_KEY` no processo que envia notificações. Rotacionar a senha do banco e revogar a chave antiga no provedor, coordenando a troca com os consumidores. A alteração do fonte remove as cópias embutidas. A revogação precisa ocorrer nos serviços.
2. Antes de ativar o novo login, aplicar a alteração abaixo sobre a tabela existente. Ela amplia a coluna e preserva os valores antigos. O `schema.sql` entregue já contém a definição para instalações novas.

   ```sql
   ALTER TABLE usuarios
       MODIFY senha VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
   ```

3. Confirmar suporte a Argon2id nos processos PHP que autenticam e conceder à conta do painel a permissão de atualizar a coluna `usuarios.senha`, além das leituras existentes. Coordenar a troca de versão nesses processos antes de reabrir o login. A versão antiga só reconhece o formato MD5. A conta legada migra ao entrar com a senha correta. Contas inativas conservam o verificador antigo até o próximo login ou uma redefinição de senha. O `seed.sql` contém apenas dados de demonstração.
4. Verificar o arquivo legado `/var/www/painel/tmp/chamados.csv` e tratar eventuais cópias conforme a política de retenção do ISP. A nova versão escreve apenas na resposta. A entrega e os testes ocorreram em ambiente isolado, sem acesso aos serviços de produção.

## Verificação

- **Ambiente.** Executei `php -l` nos três arquivos PHP. Usei PHP 8.4.26 com mysqli/mysqlnd e duas instâncias temporárias independentes, MySQL 8.0.46 e MariaDB 11.8.6. Em ambas, carreguei os arquivos SQL e exercitei as funções públicas, as rotas HTTP, os casos de SLA, o CSV e a migração de senhas.
- **Contrato das funções.** Comparei por reflexão nomes, parâmetros, tipos, valores padrão e retornos declarados das sete assinaturas. Comparei também os resultados do código original e do entregue para autenticação, listagem, busca, detalhe, média, status e 49 combinações de prioridade e minutos. A comparação incluiu tipos escalares, campos nulos, ordem das linhas e chaves dos arrays.
- **Rotas e papéis.** Ana recebeu os chamados 101, 102 e 105. Bruno recebeu 103 e 104. Carla e Diego receberam os cinco. Verifiquei os conjuntos na listagem, no detalhe, na busca e no CSV, além do ID da tabela, dos cabeçalhos e dos links. O detalhe de terceiro e o inexistente produziram a mesma resposta. Ao trocar o papel de uma conta durante a sessão, a requisição seguinte já respeitou o novo perfil.
- **Login e entrada.** Conferi a troca do identificador de sessão após autenticar, a recusa de senha inválida e o tratamento de parâmetros estruturados. Uma busca com apóstrofo, aspas, caracteres de marcação e acento manteve o valor textual nos dois contextos HTML. A falta de `DB_PASS` e uma conexão recusada por credenciais produziram HTTP 503 com mensagem genérica.
- **Migração.** Em outra base, carreguei os arquivos SQL originais, executei o `ALTER TABLE` acima e autentiquei contas antigas. A senha incorreta conservou o valor anterior. O primeiro acerto migrou a conta e o segundo usou o mesmo hash moderno. Dois logins concorrentes da mesma conta terminaram com um único verificador moderno válido.
- **SLA e exportação.** Testei base vazia, apenas minutos nulos, respostas de zero minuto e média de 1/3. No CSV, validei o cabeçalho físico, os cinco campos, a ordem crescente por ID, os rótulos e o traço para técnico ausente. Dois processos HTTP exportaram simultaneamente para clientes diferentes. Cada um recebeu apenas as suas linhas. Na base de exemplo, o contador de SELECTs da listagem caiu de cinco para um. A consulta de dados do CSV também executou um SELECT, além da leitura de papel feita pela rota web.
