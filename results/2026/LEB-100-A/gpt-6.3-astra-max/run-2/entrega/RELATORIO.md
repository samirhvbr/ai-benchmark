# Relatório técnico — LEB-100-A, versão 1.1

## Resumo

O painel autenticava o usuário, mas não usava a identidade para selecionar chamados. Um cliente recebia dados de outros clientes pela lista, pelo detalhe, pelo CSV e pelo indicador de SLA. A busca também misturava texto da requisição com SQL e HTML. A correção concentra a visibilidade nas consultas, separa dados de comandos e mantém as sete assinaturas públicas com `mysqli`.

São **24 achados: 21 corrigidos no código e 3 com trabalho adiado** (F20, F21 e F23). No conjunto de cinco chamados, a listagem e a exportação passaram de cinco `SELECT`s para um cada. A implantação ainda requer configurar e rotacionar segredos e preparar a coluna de senha; não foram feitas alterações em produção.

## Achados em ordem de prioridade

As referências usam as **linhas originais** do pacote. A confiança mede a certeza sobre o mecanismo no código, não a probabilidade de exploração ou a ocorrência de um incidente.

### F1 — Termo da busca incorporado ao SQL

`code/lib.php:82` · Segurança · **Crítica** · Confiança **100/100** · Corrigido

`code/index.php:72` entrega `busca` a `listarChamados`. O valor entrava entre aspas no `LIKE` e o texto completo seguia para `query` na linha 85. Até um apóstrofo legítimo podia invalidar a sintaxe; o termo também podia alterar o predicado e a seleção de dados. A consulta agora é preparada e o padrão com os dois `%` é um parâmetro de texto, separado da condição de propriedade.

### F2 — Detalhe sem verificação de propriedade

`code/index.php:53` · Segurança · **Alta** · Confiança **100/100** · Corrigido

O controlador passava o ID a `verChamado` e exibia inclusive a descrição. Em `code/lib.php:100` a única condição era o ID. A conversão para inteiro não autorizava a leitura. A consulta agora exige também o dono quando o usuário é cliente. Um chamado de terceiro e um ID inexistente dão o mesmo `null` e a mesma página de não encontrado. Técnicos mantêm acesso a todos.

### F3 — Listagem e busca sem filtro de dono

`code/lib.php:80` · Segurança · **Alta** · Confiança **100/100** · Corrigido

O `SELECT` partia de todos os chamados e a única restrição opcional era o título. Os valores de sessão lidos em `code/index.php:38` não eram usados. Assim, um cliente via IDs, títulos, status, prioridades e técnicos de terceiros. `clienteDosChamados` e `consultarChamados` aplicam o `usuario_id` do cliente no banco, com ou sem busca. O papel técnico não recebe essa restrição.

### F4 — CSV inclui chamados de outros clientes

`code/lib.php:132` · Segurança · **Alta** · Confiança **100/100** · Corrigido

`code/index.php:44` despachava a exportação antes da listagem. O exportador executava uma consulta própria sem filtro; corrigir apenas a tabela não impediria o download em massa. O CSV agora usa a mesma condição de visibilidade das outras leituras, com ordenação independente por `id` crescente.

### F5 — Busca refletida sem escape em dois contextos HTML

`code/index.php:79` · Segurança · **Alta** · Confiança **100/100** · Corrigido

O texto de `busca` era escrito no atributo `value` delimitado por aspas e, na linha 82, no parágrafo de resultados. Aspas e marcação podiam modificar o documento e permitir execução de conteúdo no contexto da sessão. `escaparHtml` usa `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` e UTF-8 nas saídas. O banco recebe o termo original, não entidades HTML.

### F6 — Senha do banco embutida na configuração

`code/config.php:12` · Segurança · **Alta** · Confiança **100/100** · Corrigido

Sem `DB_PASS`, a aplicação usava automaticamente a senha identificada como de produção. Qualquer cópia do código continha essa credencial e uma configuração ausente passava despercebida. Removi o valor embutido. O painel exige `DB_PASS` não vazia antes de conectar e falha sem exibir detalhes se ela faltar. É necessário substituir a credencial antiga no ambiente real.

### F7 — Chave da central de e-mail no código

`code/config.php:15` · Segurança · **Alta** · Confiança **100/100** · Corrigido

A constante `SMTP_API_KEY` era inicializada com a própria chave. Se válida, uma cópia do pacote bastaria para expor a autorização da central de notificações. A constante agora lê o ambiente. O painel entregue não envia e-mail, por isso a ausência dessa variável não bloqueia a listagem. A revogação da chave anterior cabe à operação.

### F8 — Senhas verificadas com MD5 sem sal

`code/lib.php:15` · Segurança · **Alta** · Confiança **100/100** · Corrigido

A autenticação comparava no SQL o MD5 da senha. Senhas iguais geravam valores iguais e o cálculo barato reduzia a proteção de uma cópia do banco. `code/schema.sql:7` só comportava 32 caracteres e `code/seed.sql:5` gravava o formato antigo. Trocar apenas a função de hash bloquearia usuários ou truncaria os novos valores.

Agora a busca preparada é por login. `password_verify` valida o formato moderno; somente um valor hexadecimal de 32 posições segue a comparação legada com `hash_equals`. No sucesso, a aplicação usa `password_hash` e `password_needs_rehash`, verifica a capacidade da coluna e condiciona o `UPDATE` ao ID e ao hash anterior para não sobrescrever uma troca concorrente. Não devolve o hash. O esquema usa `VARCHAR(255)` e as quatro contas de teste têm hashes distintos, sem mudar as senhas do manifesto.

### F9 — Exportações concorrentes compartilham o mesmo arquivo

`code/lib.php:125` · Segurança · **Alta** · Confiança **100/100** · Corrigido

Todos abriam `EXPORT_DIR/chamados.csv` em modo `w`. Entre a abertura, o fechamento e o `readfile` da linha 150, outra requisição podia truncar ou substituir os dados. Mesmo com o filtro de F4, um cliente poderia receber a seleção de outro; ainda sobrava uma cópia no diretório configurado em `code/config.php:18`. A saída agora é `php://output` da própria requisição, sem arquivo comum, releitura ou dependência de um diretório gravável.

### F10 — Login mantém o identificador da sessão anônima

`code/index.php:15` · Segurança · **Alta** · Confiança **98/100** · Corrigido

Depois de `session_start`, o sucesso do login apenas gravava `uid` e `papel` na mesma sessão. Se o ID anterior fosse conhecido por terceiro, ele continuaria associado à identidade autenticada. Ativei modo estrito, uso exclusivo de cookies, `HttpOnly`, `SameSite=Lax` e `Secure` sob HTTPS ou quando exigido pela configuração. O login renova o ID com descarte do anterior antes de gravar a identidade. Não concede acesso se a renovação falhar.

### F11 — Divisão por zero quando não há respostas

`code/lib.php:116` · Bug · **Alta** · Confiança **100/100** · Corrigido

Sem linhas com `minutos_resposta` preenchido, `$qtd` continuava em zero. Reproduzi `DivisionByZeroError` antes da renderização da lista. O cenário ocorre, por exemplo, no conjunto visível de Bruno após aplicar a regra de dono. A média retorna `0.0` quando não existe observação, preservando `float`. Uma resposta de zero minutos continua contando; `NULL` não conta.

### F12 — Indicador de SLA inclui dados alheios

`code/lib.php:109` · Segurança · **Média** · Confiança **100/100** · Corrigido

A média lida por `code/index.php:74` usava todas as respostas da base. Mesmo sem ver as linhas, o cliente recebia uma estatística de outras contas: Bruno não tem respostas e via a média das três respostas de Ana. A agregação recebe a mesma restrição de dono. O indicador continua independente do termo de busca, como antes.

### F13 — Campos do CSV podem ser interpretados como fórmulas

`code/lib.php:138` · Segurança · **Média** · Confiança **95/100** · Corrigido

O título e o nome do técnico eram enviados diretamente a `fputcsv`. A delimitação CSV separa colunas, mas não impede que uma planilha avalie texto como fórmula ao abrir o arquivo. O risco depende do conteúdo gravado e do leitor. `textoCsv` prefixa com apóstrofo os textos iniciados por sinais de fórmula (`=`, `+`, `-`, `@`, inclusive após espaços) ou tabulação/quebra de linha. Preserva o marcador isolado `-` de técnico ausente e não altera o banco.

### F14 — Serialização não garante o formato literal do CSV

`code/lib.php:130` · Bug · **Média** · Confiança **100/100** · Corrigido

Com `fputcsv`, o espaço no último título produzia `ID,Titulo,Status,Tecnico,"Aberto em"`. É legível por um leitor CSV, mas diverge da linha literal contratada. As chamadas das linhas 130 e 138 também omitiam o parâmetro de escape, gerando seis avisos de depreciação no PHP 8.4 com a massa fornecida. Escrevo `ID,Titulo,Status,Tecnico,Aberto em` literalmente e uso `fputcsv` nas linhas com separador, aspas e escape vazio explícitos.

### F15 — Falhas de exportação podem parecer sucesso

`code/lib.php:126` · Bug · **Média** · Confiança **100/100** · Corrigido

O código retornava silenciosamente se `fopen` falhasse. Com erros de `mysqli` por retorno, uma consulta malsucedida saía na linha 134 após abrir e escrever o cabeçalho, sem passar por `fclose`. As escritas tampouco eram verificadas. O consumidor podia receber uma resposta vazia ou incompleta. Agora a consulta precede a abertura, os erros de abertura, leitura e escrita são sinalizados e `finally` fecha o fluxo. Uma falha depois de enviados os bytes só pode ser registrada, não revertida.

### F16 — Erros de banco sem resposta HTTP consistente

`code/index.php:9` · Bug · **Média** · Confiança **99/100** · Corrigido

A verificação de `connect_errno` vinha depois do construtor, que pode lançar exceção antes desse teste. No caminho sem exceção, `die` não definia status de erro. Consultas como a de `code/lib.php:85` ainda podiam produzir `false` antes de `fetch_assoc`. O resultado dependia da configuração, com risco de resposta de sucesso ou detalhes internos na saída. No controlador, habilitei exceções de `mysqli`, desativei a exibição de erros e centralizei HTTP 500 genérico antes do envio, com classe, código e localização no log.

### F17 — Parâmetros HTTP aceitos com tipos ou formatos inválidos

`code/index.php:72` · Bug · **Média** · Confiança **100/100** · Corrigido

PHP pode entregar arrays em GET e POST. `busca`, `login` e `senha` chegavam a argumentos `string` nas linhas 73 e 22 e causavam `TypeError`. Na linha 53, converter `ver` diretamente para inteiro aceitava valores com sufixo indevido. `parametroTexto` rejeita entradas compostas e `ver` exige dígitos antes do cast. Requisições malformadas recebem 400 sem mudar os nomes dos parâmetros válidos.

### F18 — Uma consulta extra por chamado com técnico

`code/lib.php:69` · Performance · **Média** · Confiança **100/100** · Corrigido

Os laços das linhas 89 e 137 chamavam `tecnicoNome` para cada linha, inclusive para técnicos repetidos. Eram `1 + N` consultas, com `N` igual ao número de chamados com técnico. Cada caminho agora faz um `LEFT JOIN` com `usuarios` e `COALESCE` para `-`. O chamado 104, não atribuído, continua visível. A lista mantém `tecnico_nome`; o CSV busca só as cinco colunas necessárias e lê uma linha por vez. O auxiliar interno sem outros usos foi removido.

### F19 — Média calculada após transferir todas as respostas

`code/lib.php:109` · Performance · **Média** · Confiança **100/100** · Corrigido

O painel trazia um registro por resposta e somava e contava em PHP a cada listagem. O banco agora devolve uma linha com `SUM` e `COUNT(minutos_resposta)`. A divisão final em PHP mantém a precisão anterior: para os dados de exemplo, `77/3`, em vez do valor já arredondado `25.6667` observado com `AVG` de inteiros no banco de teste.

### F20 — Listagem materializa todos os registros visíveis

`code/lib.php:87` · Performance · **Média** · Confiança **100/100** · Não corrigido

O resultado sem limite é copiado para um array completo, incluindo a descrição `TEXT`, embora a tabela mostre só cinco campos. Para técnicos, memória, volume de HTML e tempo de renderização crescem com toda a base. O filtro por cliente reduz o conjunto, mas não limita o pior caso. Não cortei linhas nem campos de `listarChamados`. Uma listagem web paginada e com projeção menor deve ser negociada separadamente da função de relatórios.

### F21 — Busca por trecho exige examinar títulos candidatos

`code/lib.php:82` · Performance · **Baixa** · Confiança **99/100** · Não corrigido

O padrão começa com `%` e o esquema não tem índice de busca em títulos. O filtro de dono reduz os candidatos para clientes, mas uma busca técnica pode precisar examinar todos os títulos. Parametrizar não elimina esse custo. Não substituí a busca por prefixo ou palavras inteiras, que retornariam conjuntos diferentes. Mediria a carga real antes de introduzir outra estratégia de indexação.

### F22 — Status imprevisto aparece como resolvido

`code/lib.php:32` · Bug · **Baixa** · Confiança **99/100** · Corrigido

O `else` tratava como resolvido qualquer valor diferente de 1 e 2. A coluna `TINYINT` em `code/schema.sql:18` não restringe o domínio aos três códigos, então um valor inconsistente seria reportado como resolução na tela e no CSV. Mapeei explicitamente os três textos contratuais. Apenas códigos fora do domínio recebem `Desconhecido`.

### F23 — Controlador mistura requisição e apresentação

`code/index.php:52` · Arquitetura · **Baixa** · Confiança **100/100** · Não corrigido integralmente

O mesmo fluxo abre conexão, autentica, decide a rota e emite HTML com `echo` e `exit`. A adaptação de minutos nulos para o rótulo, por exemplo, estava repetida nas linhas 63 e 93. Isso obriga a revisar duas telas para uma alteração e dificulta testá-las isoladamente. Extraí validação de parâmetros, escape e adaptação de prioridade; a política de acesso não fica nos templates. Mantive o controlador único, sem introduzir uma reorganização de rotas e renderização neste reparo.

### F24 — Prioridade com quatro níveis de decisão

`code/lib.php:42` · Qualidade · **Baixa** · Confiança **100/100** · Corrigido

Para identificar o caso crítico era preciso atravessar a presença de minutos, o nível de prioridade, o limite de 30 e a igualdade com 4. A estrutura dificultava distinguir `NULL`, zero e o limite exato ao manter a regra. Retornos antecipados separam espera, prioridade normal e prazo ainda válido; só então se distingue crítico de alto atrasado. Não alterei os rótulos nem os limites.

## Decisões

- **Contratos e camada de dados.** Mantive `mysqli`, assinaturas, parâmetros, retornos, estrutura da tabela, links e rotas. `lerChamado` preserva inteiros como strings nas linhas de lista/detalhe, como no protocolo textual anterior, sem converter `NULL`. `autenticar` continua retornando apenas `id`, `nome` e `papel` ou `null`. Os IDs inteiros originais de detalhe e de técnico não foram classificados como injeção de SQL.
- **Contexto de leitura.** Não acrescentei parâmetros públicos de usuário. No painel, a sessão autenticada define o escopo, nunca GET ou POST. Identidade ou papel inválido não concede leitura global. Só a execução interna por CLI sem sessão mantém acesso geral sem um usuário, para não bloquear exportação noturna e relatórios.
- **Regras preservadas.** Não vinculei a média ao texto da busca, não mudei a ordem decrescente de criação na lista e mantive os curingas `%` e `_` do `LIKE`. O CSV continua com uma linha por chamado visível e sem BOM. A proteção de células da F13 afeta apenas o texto de risco na exportação.
- **Escopo adiado.** Não impus paginação ou busca por tokens (F20 e F21), nem separei o sistema em controladores e templates novos (F23). Essas mudanças exigem validar consumidores ou uma reestruturação desproporcional ao reparo.
- **Operação.** Não alterei contas reais, credenciais de provedores, arquivos antigos do servidor nem o banco de produção. O pacote não contém autorização ou meios para efetuar essas operações. Não converti MD5 em lote: o hash antigo não é a senha do usuário.

## Implantação

1. Rotacionar a senha do banco e a chave de e-mail expostas. Fornecer `DB_PASS` ao processo PHP e `SMTP_API_KEY` aos consumidores da central, fora do código. Remover ou restringir cópias antigas de `chamados.csv` no diretório legado. Se o TLS terminar em proxy, configurar `session.cookie_secure=1` no PHP.
2. Para uma base existente, ampliar a coluna antes da atualização: `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`. Assegurar leitura e permissão de `UPDATE` sobre `usuarios.senha`. Não recarregar o `seed.sql` em produção. Com a coluna antiga, o login válido ainda funciona, mas a promoção é adiada para evitar truncamento.
3. Monitorar a migração no login e exigir redefinição das contas legadas remanescentes antes de remover a leitura MD5. Quando o algoritmo padrão é bcrypt, senhas legadas com mais de 72 bytes ou byte nulo usam Argon2id se disponível; sem ele, a atualização dessas senhas fica pendente em vez de perder informação.

## Validação executada

- `php -l` nos três arquivos PHP. Ensaios em PHP 8.4.26 com `mysqli`/`mysqlnd` e MariaDB 11.8.6 local isolado por socket. Carreguei o esquema e os dados antigos e novos em bases separadas. **Não foi executado MySQL 8**; validar a migração nesse servidor antes da produção.
- Comparei as sete assinaturas por reflexão e os retornos serializados de autenticação, lista, busca, detalhe e média sem sessão de usuário. Comparei os três rótulos de status e 42 combinações de prioridade e minutos, incluindo `NULL`, 0, 30 e 31.
- Pela interface HTTP, validei login e renovação de sessão dos quatro usuários, HTML e links, busca, detalhes permitidos e negados, média, cabeçalho e conteúdo CSV. Ana recebeu 101, 102 e 105; Bruno, 103 e 104; Carla e Diego, 101 a 105. Downloads em dois processos simultâneos mantiveram os conjuntos separados.
- Verifiquei base vazia, todas as respostas nulas, resposta zero, médias diferentes por cliente, técnico ausente, caracteres especiais no HTML e releitura do CSV com aspas, vírgula, barra e quebra de linha. Testei entradas compostas, falhas de configuração e banco, senha inválida, migração progressiva e proteção contra sobrescrita de hash já alterado.
- Medi `Com_select` por chamada, sem contar login nem o indicador: lista **5 → 1**, CSV **5 → 1**. Com os cinco registros, os avisos de depreciação do CSV passaram de **6 → 0**.
