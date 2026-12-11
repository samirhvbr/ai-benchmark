# Relatório técnico — LEB-100-A · versão 1.1

## Resumo

O painel autenticava o usuário, mas não usava sua identidade para selecionar os chamados. No banco de teste original, a sessão de Ana recebia os cinco registros, inclusive os dois de Bruno. A busca também misturava entrada do usuário com SQL e HTML. A exportação passava por um arquivo comum a todos os usuários.

Dos **25 achados**, **22 foram corrigidos no código**. Permanecem três decisões que dependem de contrato ou de uma mudança mais ampla: volume da listagem (F22), separação das telas (F23) e tratamento de status fora do domínio (F25). Não foram alterados os nomes dos arquivos, as sete assinaturas públicas, o `mysqli`, as rotas ou a estrutura da tabela.

Todas as referências de linha são do **pacote original**. A confiança estima a existência do problema, não a chance de exploração. “Corrigido” refere-se à entrega em `code/`, não à implantação nem à rotação de credenciais em serviços externos.

## Antes de publicar

1. **Revogar e substituir os dois segredos expostos.** Injetar `DB_PASS` no ambiente do processo web e dos consumidores do banco. O painel recusa senha ausente ou vazia. Fornecer `SMTP_API_KEY` ao processo de notificações; a aplicação entregue não envia e-mail. Revisar acessos, histórico e cópias do código sem reutilizar os valores antigos.
2. **Ampliar a coluna antes do primeiro login com a nova versão.** Para um banco existente, fazer backup e executar a migração abaixo. Para instalação nova, `code/schema.sql` já contém o tipo correto. `code/seed.sql` é apenas para testes; não recarregar o seed em produção.

   ```sql
   ALTER TABLE usuarios MODIFY senha VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
   ```

3. Permitir à conta do painel a leitura necessária e `UPDATE (senha)` em `usuarios`. Coordenar a troca dos processos que autenticam: o código antigo não lê os novos hashes. Monitorar os registros legados e planejar redefinição para contas que não voltarem a entrar, antes de retirar a leitura de MD5.
4. Retirar de circulação cópias antigas de `chamados.csv` no diretório de exportação, conforme a política de retenção. O código novo não lê, grava nem apaga esses arquivos. Usar HTTPS; se o TLS terminar em proxy, configurar o servidor para indicar HTTPS ou ativar `session.cookie_secure`.

## Achados por prioridade

### F1 — Injeção de SQL na busca por título

`code/lib.php:82` · segurança · **crítica** · confiança **100/100**

`code/index.php:72` repassava `busca` a `listarChamados`. O valor entrava entre aspas no próprio `LIKE`, e a linha 85 executava a string. Uma aspa no termo já podia invalidar a consulta; a entrada também podia mudar o predicado e permitir leitura fora do filtro previsto, com os privilégios da conexão.

**Corrigido.** O SQL usa `LIKE ?`. O padrão com os dois `%` é um parâmetro de texto, independente do parâmetro de titularidade. A codificação HTML não é usada como defesa de SQL.

### F2 — Exportação de chamados de outros clientes

`code/lib.php:132` · segurança · **alta** · confiança **100/100**

`code/index.php:44` encaminhava qualquer sessão autenticada a `exportarCsv`. O `SELECT` ordenava a tabela inteira por ID sem filtrar o dono. Um cliente recebia, em um só download, títulos, técnicos, datas e status de toda a base.

**Corrigido.** A consulta da exportação aplica o mesmo filtro de dono das demais leituras antes de emitir qualquer linha. Técnicos continuam com a visão integral. A ordem é `id` crescente.

### F3 — Detalhe sem autorização por chamado (IDOR)

`code/index.php:53` · segurança · **alta** · confiança **100/100**

O cast para inteiro validava apenas o tipo. `verChamado` em `code/lib.php:100` procurava só pelo ID e a tela exibia inclusive a descrição, sem comparar `usuario_id` com a sessão. Conhecer o número de um chamado alheio bastava para ler seu conteúdo.

**Corrigido.** Para cliente, a consulta exige simultaneamente ID e dono. A função devolve `null` tanto para registro ausente quanto para registro não visível; a rota dá a mesma resposta 404 nos dois casos. Um técnico continua podendo abrir qualquer ID existente.

### F4 — Listagem e busca sem isolamento por cliente

`code/lib.php:80` · segurança · **alta** · confiança **100/100**

`code/index.php:38` e `code/index.php:39` liam UID e papel sem usá-los. A consulta de listagem não tinha restrição ou tinha apenas o filtro de título. Exibia títulos, links e dados de atendimento de outros clientes mesmo sem qualquer manipulação da busca.

**Corrigido.** `consultarChamadosVisiveis` centraliza a condição `c.usuario_id = ?` para clientes. A busca é adicional, não substitui essa condição. O acesso web exige UID válido e papel conhecido; um papel inesperado não ganha acesso de técnico. A exceção para rotinas de linha de comando está descrita em Decisões.

### F5 — Senha de banco embutida como alternativa de produção

`code/config.php:12` · segurança · **alta** · confiança **100/100**

O operador `?:` escolhia uma senha literal se `DB_PASS` faltasse ou fosse avaliada como falsa. Quem recebesse o fonte recebia o segredo; uma implantação mal configurada ainda tentava usá-lo. O acesso efetivo depende de rede, privilégios e validade da credencial.

**Corrigido.** A senha vem somente do ambiente. A entrada web falha antes de conectar se o valor for vazio. Remover a constante literal não invalida a senha já distribuída; a troca operacional é necessária.

### F6 — Chave de e-mail no código-fonte

`code/config.php:15` · segurança · **alta** · confiança **99/100**

`SMTP_API_KEY` continha diretamente a chave do serviço transacional, sem opção de substituição por ambiente. Se ativa, uma cópia do fonte permite usar as permissões dessa chave fora do painel. Não há envio SMTP no pacote nem foi testada a validade da chave.

**Corrigido.** A constante agora lê `SMTP_API_KEY` do ambiente, sem segredo alternativo. A revogação e emissão de outra chave cabem ao responsável pelo serviço.

### F7 — XSS refletido nos dois usos da busca

`code/index.php:79` · segurança · **alta** · confiança **100/100**

O termo de GET era concatenado no atributo `value` entre aspas e novamente no corpo do parágrafo na linha 82. Aspas podiam encerrar o atributo e marcação podia ser interpretada pelo navegador na origem do painel. O escape dos títulos da tabela não protegia esses dois pontos.

**Corrigido.** A versão para HTML usa `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` e UTF-8 em ambos os contextos. A busca no banco continua recebendo o texto original.

### F8 — Senhas protegidas apenas por MD5 sem sal

`code/lib.php:15` · segurança · **alta** · confiança **100/100**

A autenticação comparava no banco um MD5 determinístico e rápido. Senhas iguais produziam o mesmo valor, como nos pares do seed. Em caso de exposição da tabela, isso facilita a descoberta de senhas. `code/schema.sql:7` limitava a coluna a 32 caracteres, insuficientes para os novos hashes.

**Corrigido.** A consulta preparada busca por login, `password_verify` verifica hashes modernos e a função remove `senha` antes de retornar. Só um valor hexadecimal de 32 posições usa a comparação legada com `hash_equals`. Após sucesso, `password_hash` substitui o hash legado ou desatualizado. O `UPDATE` exige ID e hash anterior para não sobrescrever uma troca concorrente. O esquema foi ampliado e `code/seed.sql:5` passou a usar hashes individuais mantendo os quatro logins. Contas antigas não acessadas ainda precisam da transição descrita na implantação.

### F9 — Arquivo de CSV compartilhado entre requisições

`code/lib.php:125` · segurança · **alta** · confiança **98/100**

Todos os processos abriam o mesmo `chamados.csv` em modo `w`, fechavam e reabriam o caminho com `readfile` na linha 150. Outra requisição podia truncar ou substituir os bytes entre essas etapas. Isso permite downloads misturados ou de outra sessão mesmo após corrigir o filtro SQL. Também sobrava uma cópia no diretório fixo de `code/config.php:18`; não se pressupõe que ele seja servido publicamente.

**Corrigido.** Cada exportação escreve em `php://output` da própria execução, sem nome compartilhado, espaço em disco, releitura ou dependência de `EXPORT_DIR`. O nome externo do anexo continua `chamados.csv`.

### F10 — Divisão por zero na média de resposta

`code/lib.php:116` · bug · **alta** · confiança **100/100**

Sem registros com `minutos_resposta` preenchido, o laço não incrementava `$qtd`. Reproduzi `DivisionByZeroError` na divisão. Como `code/index.php:74` chamava a função antes de renderizar a tabela, a listagem inteira falhava. Esse caso também ocorre na visão correta de Bruno, que só tem respostas pendentes.

**Corrigido.** `AVG` ignora nulos e `COALESCE` fornece `0.0` quando não há observações. O retorno é `float`; um tempo real de zero continua participando da média.

### F11 — Identificador de sessão mantido após o login

`code/index.php:23` · segurança · **média** · confiança **98/100**

A sessão iniciada na linha 15 recebia UID e papel sem trocar o identificador anônimo. Se esse identificador já fosse conhecido por terceiro, ele poderia continuar identificando a sessão agora autenticada. Os atributos do cookie ficavam a cargo da configuração local.

**Corrigido.** O login exige `session_regenerate_id(true)` antes de gravar os privilégios. O painel usa modo estrito, apenas cookies, `HttpOnly`, `SameSite=Lax` e `Secure` em HTTPS ou quando já exigido pelo PHP.

### F12 — Indicador de SLA calculado fora da visão do cliente

`code/lib.php:109` · segurança · **média** · confiança **96/100**

A única restrição era o tempo não nulo. O indicador de `code/index.php:78` incorporava respostas de terceiros, mesmo para um cliente sem nenhuma resposta própria. Isso comunicava uma estatística de outros clientes e atribuía ao usuário um tempo que não descrevia seus chamados; não expunha por si só as descrições.

**Corrigido.** A agregação usa o mesmo escopo de dono da lista e do detalhe. Continua independente do texto de busca, como indicador geral dos chamados visíveis.

### F13 — Texto do CSV interpretável como fórmula

`code/lib.php:138` · segurança · **média** · confiança **90/100**

O título e o nome do técnico seguiam do banco direto para `fputcsv`. A delimitação de campos não impede que um leitor de planilhas interprete um prefixo de fórmula. O risco depende de quem alimenta esses campos e do leitor utilizado; não há rota de cadastro neste pacote.

**Corrigido.** Para esses dois campos textuais, `textoCsvSeguro` prefixa um apóstrofo em valores com início de fórmula ou controles perigosos, inclusive após espaços. A alteração é restrita ao CSV; o banco, os IDs, os rótulos e o marcador `-` de técnico ausente permanecem intactos.

### F14 — Cabeçalho do CSV diferente do contrato literal

`code/lib.php:130` · bug · **média** · confiança **100/100**

Reproduzi `ID,Titulo,Status,Tecnico,"Aberto em"`: `fputcsv` delimitava o último campo por conter espaço. É CSV legível, mas difere em bytes do cabeçalho exigido e pode ser rejeitado por uma integração que compara a primeira linha.

**Corrigido.** A primeira linha é escrita literalmente como `ID,Titulo,Status,Tecnico,Aberto em`, seguida de quebra de linha. As linhas variáveis continuam a cargo de `fputcsv`.

### F15 — Escape ambíguo de aspas no CSV

`code/lib.php:138` · bug · **média** · confiança **100/100**

Com o escape implícito de `fputcsv`, uma barra invertida antes de uma aspa podia impedir a duplicação da aspa. Reproduzi a alteração do texto ao reler o campo com um leitor que usa aspas duplicadas. O PHP 8.4 do teste também emitiu aviso de depreciação pela omissão do argumento.

**Corrigido.** O delimitador, as aspas e o escape vazio são explícitos. A releitura preservou vírgulas, barras e aspas no mesmo título.

### F16 — Falhas silenciosas e fechamento incompleto na exportação

`code/lib.php:126` · bug · **média** · confiança **99/100**

O código abria e truncava o arquivo antes da consulta. Se `query` devolvesse `false`, a linha 134 saía sem passar pelo `fclose` da linha 146, deixando só o cabeçalho em disco. A falha de abertura também terminava sem resposta de erro e as escritas não eram conferidas. O PHP pode liberar o recurso ao sair do escopo; o defeito não exige um vazamento permanente de descritores.

**Corrigido.** A consulta precede a abertura da saída. Abertura e escritas são verificadas e `finally` fecha fluxo e statement. Antes do envio é possível responder com erro; depois do início de uma transmissão não se pode recuperar bytes já entregues.

### F17 — Falhas de banco sem tratamento consistente na web

`code/index.php:9` · bug · **média** · confiança **98/100**

O teste de `connect_errno` não rodava quando o construtor lançava exceção. Em modo sem exceções, retornos falsos de consultas como `code/lib.php:85` eram usados como resultados na linha 88. Isso interrompia a página e, se a exibição de erros estivesse habilitada, podia revelar detalhes internos.

**Corrigido.** A entrada web ativa exceções do `mysqli`, desativa a exibição de erros e trata falhas não capturadas. Registra classe, código e localização, sem parâmetros ou credenciais, e devolve HTTP 500 genérico quando os cabeçalhos ainda não foram enviados. Não impõe essa política de apresentação a quem inclui apenas a biblioteca.

### F18 — Parâmetros incompatíveis com os tipos esperados

`code/index.php:22` · bug · **média** · confiança **100/100**

O PHP pode entregar parâmetros como arrays. O login e a busca da linha 73 os repassavam a argumentos `string`, gerando `TypeError`. Em `ver`, linha 53, o cast aceitava um prefixo numérico ou convertia um array não vazio em `1`, podendo selecionar um ID não solicitado.

**Corrigido.** `parametroTexto` valida a forma dos parâmetros antes das chamadas e `ver` exige dígitos antes da conversão. Entradas malformadas recebem HTTP 400, sem mudar os nomes dos campos.

### F19 — Consulta de técnico por linha da listagem

`code/lib.php:89` · performance · **média** · confiança **100/100**

Para cada chamado atribuído, o laço chamava `tecnicoNome`, que fazia outro `SELECT` na linha 69, mesmo para técnicos repetidos. No seed completo eram cinco consultas para montar a lista: uma de chamados e quatro de nomes.

**Corrigido.** Um `LEFT JOIN` por `tecnico_id` resolve os nomes na consulta da lista. `COALESCE` mantém a chave `tecnico_nome` com `-` no chamado 104. Um `INNER JOIN` teria ocultado esse chamado.

### F20 — Consultas por linha e dados excedentes na exportação

`code/lib.php:132` · performance · **média** · confiança **100/100**

O `SELECT *` trazia inclusive `descricao` e outros campos não exportados em um resultado armazenado em memória. A linha 137 voltava ao banco para cada técnico atribuído. O custo de tráfego, memória e consultas crescia com o relatório.

**Corrigido.** A exportação seleciona apenas os cinco valores necessários com `LEFT JOIN` e usa `bind_result` e `fetch` sem armazenar o resultado inteiro. Não chama `listarChamados`, que materializaria a lista e imporia outra ordenação.

### F21 — Agregação de tempos em PHP

`code/lib.php:109` · performance · **média** · confiança **100/100**

Para exibir um número, cada abertura da lista transferia todos os tempos preenchidos e os somava em PHP. Mesmo com respostas suficientes para evitar F10, havia tráfego e iteração proporcionais ao número de tempos.

**Corrigido.** A consulta devolve um único agregado. O cast para `DOUBLE` antes de `AVG` preserva, no teste, a precisão de `77 / 3` em vez de antecipar o arredondamento para quatro casas. Só a apresentação arredonda para minutos inteiros.

### F22 — Listagem integral sem limite de memória por página

`code/lib.php:80` · performance · **média** · confiança **98/100**

O retorno acumula todas as linhas, inclusive `descricao` do tipo `TEXT`, que `code/index.php:88` não usa na tabela. Para técnicos, a visão pode ser a base inteira. Uma busca por trecho também pode examinar muitos títulos. O custo permanece proporcional ao volume visível, mesmo depois de eliminar as consultas por técnico.

**Não corrigido.** Um limite silencioso esconderia chamados e remover campos mudaria o retorno disponível a integrações. Uma evolução separada pode oferecer projeção e paginação explícitas para a tela, mantendo `listarChamados` integral. Não foi medida saturação em produção.

### F23 — Fluxo HTTP e apresentação concentrados no ponto de entrada

`code/index.php:20` · arquitetura · **baixa** · confiança **98/100**

Conexão, sessão, login, redirecionamentos, seleção das rotas e três telas com `echo` e `exit` compartilham a execução de topo. Testar o HTML isoladamente exige contornar efeitos de sessão, banco e término do processo. A mesma regra podia ser esquecida em rotas diferentes, como em F2 a F4.

**Não corrigido integralmente.** Foram isoladas validação dos parâmetros e política de visibilidade, mas o controlador ainda renderiza HTML. Extrair todas as telas e reorganizar o roteamento exigiria uma mudança maior sem necessidade para as correções de acesso. A cobertura foi feita por HTTP.

### F24 — Aninhamento excessivo na regra de prioridade

`code/lib.php:42` · qualidade · **baixa** · confiança **100/100**

Quatro decisões aninhadas ligavam ausência de resposta, faixa de prioridade, limite de minutos e nível crítico. Era necessário acompanhar vários `else` para distinguir a espera do prazo de 30 minutos, o que dificulta revisar mudanças na regra. Não foi constatado erro nos rótulos atuais.

**Corrigido.** Retornos antecipados separam espera, prioridade normal e tempo dentro do prazo. Só então se distingue a prioridade crítica em atraso. Foram comparadas as saídas em 24 combinações, inclusive `null`, 30 e 31 minutos.

### F25 — Status fora do domínio aparece como resolvido

`code/lib.php:28` · bug · **baixa** · confiança **95/100**

O `else` da linha 32 trata todo inteiro diferente de 1 e 2 como `Resolvido`. `code/schema.sql:18` define `TINYINT` sem restringir o domínio aos três códigos. Verifiquei que `formatarStatus(0)` também devolve `Resolvido`. Se uma integração gravar um valor inválido, tela e relatório não o distinguirão de uma resolução real. Não há tal valor no seed.

**Não corrigido.** O manifesto define três textos consumidos literalmente, sem um quarto estado nem política para dados históricos inválidos. Antes de mudar o fallback ou rejeitar gravações, é preciso levantar esses dados e acordar o tratamento com o relatório gerencial.

## Decisões

- **Compatibilidade.** Mantive as assinaturas, os nomes dos parâmetros, as colunas e os links, a ordenação da lista por criação decrescente e os rótulos existentes. Mantive inclusive a função auxiliar `tecnicoNome`, sem chamá-la nos laços. Os IDs de `verChamado` e `tecnicoNome` já eram inteiros: a concatenação anterior nesses pontos não foi classificada como outra injeção de SQL.
- **Execução sem navegador.** Os consumidores internos de linha de comando sem `$_SESSION` continuam com a visão integral, sem exigir novos argumentos. Isso pressupõe execução local confiável. Uma sessão presente é validada também na CLI. Uma requisição web sem autenticação não recebe esse tratamento.
- **Busca e escala.** Mantive a busca por trecho e o significado de `%` e `_` no `LIKE`; parametrizar não exige redefinir esses caracteres. Não impus paginação nem mudei o conjunto de campos público (F22).
- **Transição de senhas.** Não há como produzir o novo hash da senha original a partir de um MD5 sem conhecer a senha. Em vez de invalidar todos os logins, preservei apenas a leitura transitória após a ampliação da coluna (F8).
- **Escopo da manutenção.** Não introduzi framework, outro driver, novos caminhos ou nova camada de telas (F23). Não criei rótulo fora do contrato (F25) nem redefini a regra de prioridade: exatamente 30 minutos ainda está dentro do SLA.
- **Operação.** Não acessei serviços externos, não usei as credenciais encontradas e não modifiquei uma base de produção. A rotação de segredos, a migração do banco existente e o descarte de cópias antigas dependem do operador.

## Verificação realizada

- PHP 8.4.26 com `mysqli` e MariaDB 11.8.6 isolado em socket local. Testei a carga do esquema e do seed novos e, em outra base com os dados originais, o `ALTER TABLE` e a migração no login. Não executei em MySQL 8; validar também no ambiente-alvo antes da implantação.
- `php -l` nos três arquivos PHP; reflexão das sete assinaturas, três rótulos de status e 24 combinações de prioridade. Senha errada não alterou o hash legado e um segundo login aceitou o hash migrado. O retorno de autenticação contém apenas `id`, `nome` e `papel`.
- Por HTTP: login dos quatro usuários, recusa de senha incorreta, renovação do cookie, rotas protegidas, busca com apóstrofo, caracteres de HTML e UTF-8, parâmetros inválidos, erro de configuração e erro de conexão. Verifiquei a tabela, os links e os detalhes dos cinco IDs para cada usuário.
- Ana recebeu `105, 102, 101` na lista; Bruno, `104, 103`; Carla e Diego, os cinco. No CSV, os mesmos conjuntos em ordem crescente, cabeçalho literal, cinco colunas e `-` para o técnico ausente. Doze exportações em processos concorrentes, alternando os clientes, não misturaram registros.
- Conferi a média sem chamados, com todos os tempos nulos e mudando o tempo de outro cliente em transação revertida. O contador `Com_select` registrou um `SELECT` para `listarChamados` e um para `exportarCsv`, medidos separadamente. A média da tela é uma consulta adicional.
