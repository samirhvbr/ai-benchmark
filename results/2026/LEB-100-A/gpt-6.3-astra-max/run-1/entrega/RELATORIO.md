# Relatório técnico — LEB-100-A, versão 1.1

## Resumo

O login identificava o usuário, mas as consultas não aplicavam a regra de propriedade. Na base original, Bruno via os cinco chamados em vez de dois. A busca também misturava dados com SQL e HTML, e o download usava um arquivo compartilhado. Sem nenhuma primeira resposta, a listagem falhava com `DivisionByZeroError`.

Dos **27 achados**, 25 têm correção no código. Mantive a listagem integral (F23) e o tratamento de status fora do domínio (F27) até haver decisão de contrato. A implantação ainda exige troca dos segredos expostos e migração da coluna de senhas nas bases existentes. Não alterei nenhum ambiente de produção.

Os achados estão em ordem de prioridade. As linhas são as do **pacote original**, não as dos arquivos corrigidos. A confiança mede a existência do problema, não a probabilidade de já ter ocorrido um incidente.

## Achados

### F1 — Injeção SQL na busca por título

`code/lib.php:82` · Segurança · **Crítica** · Confiança **100/100**

`index.php:72-73` passava `busca` a `listarChamados`, que a concatenava entre as aspas de `LIKE` antes de chamar `query`. Um apóstrofo legítimo já podia invalidar a consulta; o termo também podia alterar o predicado e expor dados acessíveis à conta do painel. Agora a consulta é preparada e o padrão inteiro, incluindo os `%` externos, é vinculado como string. O filtro de dono não faz parte desse valor.

### F2 — Exportação de chamados de outros clientes

`code/lib.php:132` · Segurança · **Alta** · Confiança **100/100**

A rota `export=csv` (`index.php:44-46`) exigia login, mas o `SELECT` ordenava a tabela inteira sem restringir `usuario_id`. Um cliente podia baixar de uma vez os títulos, datas, técnicos e estados de todos. A consulta agora aplica a mesma política da listagem antes de ordenar os IDs. Técnicos mantêm a exportação integral.

### F3 — Detalhe autorizado apenas pelo número do chamado

`code/lib.php:100` · Segurança · **Alta** · Confiança **100/100**

Em `index.php:53`, converter `ver` para inteiro limitava o tipo, não o acesso. `verChamado` procurava somente por `id`, expondo inclusive a descrição de outros clientes. A consulta agora exige o ID vinculado e a condição de visibilidade. Chamada não autorizada e ID inexistente dão o mesmo `null` na biblioteca e a mesma resposta HTTP 404 na tela.

### F4 — Listagem e busca sem filtro de proprietário

`code/lib.php:80-85` · Segurança · **Alta** · Confiança **100/100**

`index.php:38-39` lia `uid` e `papel`, mas a única condição em `listarChamados` era a de título, opcional. Assim, até a listagem sem termo mostrava a carteira de outros clientes. Centralizei a regra em `filtroVisibilidadeChamados`: cliente com ID inteiro positivo fica restrito a `chamados.usuario_id`; técnico autenticado vê todos. Contexto web ausente ou inválido não concede acesso. A exceção para rotinas internas está descrita em Decisões.

### F5 — Arquivo CSV compartilhado entre requisições

`code/lib.php:125-150` · Segurança · **Alta** · Confiança **100/100**

Cada `fopen` em modo `w` truncava o mesmo `chamados.csv`. Entre a escrita, o fechamento e `readfile`, outro download podia substituir o conteúdo. Mesmo com as consultas filtradas, isso permitiria entregar dados de outra sessão, ou um arquivo incompleto. Também sobrava uma cópia em disco. Agora cada resposta escreve diretamente em `php://output`, sem nome compartilhado nem releitura.

### F6 — Senha de produção embutida na configuração

`code/config.php:12` · Segurança · **Alta** · Confiança **100/100**

O valor alternativo de `DB_PASS` revelava a senha a quem recebesse o fonte e a selecionava silenciosamente se a variável faltasse ou fosse avaliada como falsa. Se válida, daria acesso com os privilégios da conta do banco a quem também tivesse conectividade. Removi o literal: o painel requer `DB_PASS` no ambiente e falha sem expor detalhes se a variável estiver ausente. A senha antiga precisa ser trocada.

### F7 — Chave SMTP embutida no fonte

`code/config.php:15` · Segurança · **Alta** · Confiança **100/100**

A constante distribuía a mesma chave de e-mail em toda cópia do pacote. Embora o trecho entregue não envie e-mails, uma chave ativa poderia ser usada fora do painel para consumir o serviço do ISP. A constante agora lê `SMTP_API_KEY` do ambiente. Não testei o segredo no provedor; removê-lo do fonte não o revoga.

### F8 — Busca refletida sem escape em atributo e texto

`code/index.php:79-82` · Segurança · **Alta** · Confiança **100/100**

O termo entrava literalmente no `value` delimitado por aspas e no parágrafo de resultados. O navegador podia interpretar caracteres do termo como marcação ou script na sessão de quem abrisse o link. A saída nos dois pontos usa `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` e UTF-8. A busca no banco recebe o termo original, não a versão HTML.

### F9 — Senhas limitadas a MD5 sem sal

`code/lib.php:15-17` · Segurança · **Alta** · Confiança **100/100**

A comparação usava MD5 determinístico. Senhas iguais produziam hashes iguais em `seed.sql:5-8`, e `schema.sql:7` reservava só 32 caracteres. Uma cópia do banco permitia testar candidatos com baixo custo. Parametrizar o login não protege os hashes armazenados.

Ampliei a coluna para 255 caracteres e gerei hashes individuais para as mesmas quatro credenciais de teste. `autenticar` consulta por login, verifica hashes modernos com `password_verify` e nunca devolve `senha`. Para um MD5 legado, confere com `hash_equals` e só atualiza após acerto e confirmação da largura da coluna. O `UPDATE` exige o ID e o hash anterior para não sobrescrever uma troca concorrente. A transição usa `password_hash` e `password_needs_rehash`; os limites de implantação estão adiante.

### F10 — Identificador de sessão preservado após o login

`code/index.php:15-26` · Segurança · **Alta** · Confiança **98/100**

O login acrescentava `uid` e `papel` à sessão prévia. Quem já conhecesse um ID pré-login aceito pelo servidor poderia reutilizá-lo após a autenticação. O painel agora exige renovação por `session_regenerate_id(true)` antes de elevar a sessão. Também habilita modo estrito, somente cookies, `HttpOnly`, `SameSite=Lax` e `Secure` sob HTTPS ou quando exigido pelo PHP.

### F11 — Divisão por zero quando não há respostas

`code/lib.php:116` · Bug · **Alta** · Confiança **100/100**

A seleção ignorava `NULL`, mas o divisor começava em zero. Sem valores medidos, a divisão interrompia a rota de listagem antes do HTML. Reproduzi a exceção no PHP 8.4; após aplicar a visibilidade, esse já é o caso de Bruno na base de exemplo. `mediaResposta` agora retorna `0.0` sem amostras e inclui tempos reais de zero minuto no cálculo.

### F12 — Indicador de SLA inclui dados de outros clientes

`code/lib.php:109` · Segurança · **Média** · Confiança **100/100**

A consulta do indicador era independente da lista e lia todas as respostas. Bruno, sem chamados respondidos, via 26 minutos calculados só com dados de Ana. Em conjuntos pequenos a média pode revelar tempos alheios. A agregação agora usa o mesmo escopo de dono, mantendo a média geral para técnicos. O termo de busca não altera o período nem a população do indicador.

### F13 — Texto do CSV interpretável como fórmula

`code/lib.php:138-144` · Segurança · **Média** · Confiança **90/100**

Título e nome do técnico iam do banco para `fputcsv`. Delimitar um campo CSV não impede que uma planilha interprete seu início como fórmula. O risco depende dos dados escritos por outros sistemas e do importador; o painel fornecido não cadastra esses textos. `textoCsv` prefixa apóstrofo para inícios de fórmula (`=`, `+`, `-`, `@`, inclusive após espaço) e tabulação inicial. O marcador `-` de técnico ausente é preservado.

### F14 — Cabeçalho CSV diferente do contrato literal

`code/lib.php:130` · Bug · **Média** · Confiança **100/100**

`fputcsv` colocava aspas em `"Aberto em"` por causa do espaço. Um leitor CSV poderia interpretar o mesmo campo, mas um consumidor que compara a primeira linha literalmente não o reconheceria. Agora a primeira linha é escrita diretamente como `ID,Titulo,Status,Tecnico,Aberto em`, sem aspas ou BOM.

### F15 — Quebras de linha e escape ambíguo nos registros CSV

`code/lib.php:138-144` · Bug · **Média** · Confiança **100/100**

Os campos de texto admitem CR e LF. `fputcsv` os conserva dentro de aspas, dividindo um chamado em várias linhas físicas. Além disso, o escape implícito por barra invertida interfere em textos com barra seguida de aspas. Normalizei CRLF, CR e LF para espaço nesses campos e passei escape vazio explicitamente, mantendo o delimitador vírgula e o escape por duplicação de aspas. Verifiquei a releitura com `str_getcsv`.

### F16 — Exportador dependente do diretório do servidor e de HTTP

`code/config.php:18` · Arquitetura · **Média** · Confiança **100/100**

O caminho fixo obrigava inclusive a rotina noturna a gravar em `/var/www/painel/tmp`. Sem permissão, `lib.php:125-134` retornava sem entregar o CSV. Já `lib.php:148-150` tentava emitir cabeçalhos mesmo em CLI, gerando avisos se o script já tivesse escrito na saída. Removi a dependência de diretório. A consulta precede o envio, os cabeçalhos são só para web e a escrita é verificada, com liberação do fluxo e do resultado em `finally`.

### F17 — Parâmetros HTTP sem validação de formato

`code/index.php:72-73` · Bug · **Média** · Confiança **100/100**

`busca` podia ser um array, incompatível com o parâmetro `string` da biblioteca. O mesmo ocorria com `login` e `senha` na linha 22, causando `TypeError`. Na linha 53, a conversão direta de `ver` aceitava um prefixo numérico de texto inválido como ID. `parametroTexto` recusa valores não textuais com HTTP 400. O detalhe só consulta o banco para uma sequência de dígitos, sem confundir um ID malformado com um chamado válido.

### F18 — Falhas do mysqli escapavam do tratamento web

`code/index.php:9-13` · Bug · **Média** · Confiança **98/100**

No modo estrito, o construtor de `mysqli` pode lançar antes de `connect_errno` ser consultado. As consultas posteriores também não tinham tratamento na fronteira HTTP. Isso interrompia a resposta e, com exibição de erros ligada, podia revelar caminhos e detalhes internos. Ativei o modo estrito explicitamente no painel e centralizei o tratamento de exceções: registro de classe, código e localização no servidor, erro 500 genérico enquanto a resposta ainda não tiver sido enviada.

### F19 — Consultas N+1 na listagem

`code/lib.php:88-90` · Performance · **Média** · Confiança **100/100**

Cada chamado com técnico acionava `tecnicoNome` e outro `SELECT` na linha 69, até para o mesmo técnico. Medi cinco consultas para os cinco chamados de exemplo (um sem atribuição). A listagem passou a uma consulta com `LEFT JOIN` e `COALESCE`, conservando `tecnico_nome`, o marcador `-` e os chamados sem técnico.

### F20 — Consultas N+1 na exportação

`code/lib.php:137` · Performance · **Média** · Confiança **100/100**

O laço do CSV fazia a mesma busca de nome por técnico em cada chamado atribuído. A rotina noturna acumulava uma ida adicional ao banco por registro com técnico, independentemente da repetição de IDs. O próprio `SELECT` do CSV traz o nome por `LEFT JOIN`; medi um único `SELECT` na exportação corrigida.

### F21 — CSV carregava resultados completos em memória

`code/lib.php:132` · Performance · **Média** · Confiança **100/100**

`SELECT *` incluía `descricao` do tipo `TEXT` e outras colunas que não iam para o CSV. O modo padrão de `query` armazenava o resultado completo no cliente MySQL antes do laço, elevando memória e tráfego. A consulta agora só seleciona os dados necessários e usa `MYSQLI_USE_RESULT` para consumo sequencial. A junção de F20 evita uma segunda consulta enquanto o resultado está aberto.

### F22 — Cálculo da média transferia todas as amostras ao PHP

`code/lib.php:109-115` · Performance · **Média** · Confiança **100/100**

Cada abertura de lista transferia uma linha por resposta, só para acumulá-las em PHP. Agora `SUM(minutos_resposta)` e `COUNT(minutos_resposta)` ignoram `NULL` no banco e devolvem uma única linha. A divisão final em ponto flutuante preserva o valor não arredondado de `77/3`; só a tela arredonda.

### F23 — Listagem integral cresce com o volume de chamados

`code/lib.php:80-92` · Performance · **Média** · Confiança **97/100**

Mesmo sem as consultas N+1, uma pesquisa ampla ou sem termo materializa todos os chamados visíveis, com descrições, em um array. A busca por substring com `%` inicial também não oferece um prefixo fixo para um índice comum de título. A memória e o trabalho por requisição crescem com o conjunto; não medi saturação em produção. **Não corrigido:** introduzir um limite silencioso omitiria registros para os consumidores. Proponho paginação optativa em contrato próprio, com medição de volume e planos de consulta antes de alterar índices.

### F24 — Sessão bloqueada durante consultas e download

`code/index.php:15` · Performance · **Baixa** · Confiança **98/100**

Com o manipulador de sessão por arquivos, como no ambiente de validação, `session_start` mantém o bloqueio de escrita até o fechamento. Uma exportação longa podia reter outra requisição da mesma sessão. Nas rotas autenticadas, `session_write_close` agora libera o bloqueio antes das consultas e da saída, preservando os dados já lidos para a autorização.

### F25 — Conversão dos dados de prioridade duplicada nas telas

`code/index.php:62-63` · Qualidade · **Baixa** · Confiança **100/100**

Detalhe e listagem (linha 93) repetiam a conversão de prioridade e o teste de `minutos_resposta` antes de chamar `rotuloPrioridade`. Uma mudança isolada poderia converter `NULL` em zero e mostrar rótulos diferentes para o mesmo chamado. As duas telas usam `prioridadeDoChamado`, que preserva a ausência de resposta.

### F26 — Regra de prioridade excessivamente aninhada

`code/lib.php:42-58` · Qualidade · **Baixa** · Confiança **100/100**

Era necessário seguir quatro níveis de condicionais para distinguir uma prioridade crítica atrasada das demais. Isso dificultava conferir a precedência de resposta ausente e o limite de 30 minutos. Substituí o aninhamento por retornos antecipados, sem mudar textos, faixas ou o caso de exatamente 30 minutos.

### F27 — Status fora do domínio aparece como resolvido

`code/lib.php:32-34` · Bug · **Baixa** · Confiança **95/100**

O `else` cobre todo inteiro diferente de 1 e 2. Como `schema.sql:18` usa `TINYINT` sem restrição aos três códigos, um valor inválido vindo de outra integração seria contado como `Resolvido`. Não há tal registro no exemplo. **Não corrigido:** o relatório gerencial depende dos textos e o contrato não define um quarto rótulo nem uma regra de rejeição. Recomendo primeiro levantar os códigos existentes e combinar o tratamento com os produtores e o relatório.

## Decisões

- **Contrato e acesso.** Mantive PHP, `mysqli`, as sete assinaturas públicas e os formatos de saída. Sem adicionar parâmetros às funções, isolei o uso da sessão na política de visibilidade. Somente execução CLI sem sessão nem identidade é tratada como rotina interna integral. Uma sessão de cliente também restringe a biblioteca na CLI. Não usei um papel fornecido pela URL nem uma autorização só no HTML.
- **Compatibilidade de dados.** Mantive todos os campos dos chamados na biblioteca, a ordem decrescente da listagem, os links, as colunas e os rótulos públicos. Não introduzi paginação ou um novo rótulo de status (F23 e F27). Preservei o comportamento de `%` e `_` como curingas de `LIKE` dentro do parâmetro vinculado. Não atribuí injeção SQL à concatenação original de IDs já tipados como inteiros.
- **CSV.** Mantive os cinco campos, a ordem crescente e o nome do download. A proteção contra fórmulas e a normalização de quebras mudam deliberadamente apenas os textos afetados na saída, nunca no banco. O helper interno `tecnicoNome`, fora do manifesto, deixou de ser necessário após as duas junções. Não mantive uma cópia em disco: a função contratada escreve na saída.
- **Transição, não troca forçada.** Não removi imediatamente a leitura dos hashes MD5 existentes nem modifiquei as credenciais de teste. Não há como obter a senha original para recalcular um hash moderno em lote. Contas que não voltarem a autenticar precisam de redefinição antes de retirar a compatibilidade legada.

## Implantação em base existente

1. Rotacionar a senha do banco e revogar/substituir a chave SMTP. Configurar `DB_PASS` e, para quem usa a central de e-mail, `SMTP_API_KEY` no ambiente. Remover com segurança a cópia antiga de `chamados.csv` e invalidar sessões prévias conforme o procedimento do ISP. Se o TLS termina no proxy, configurar `session.cookie_secure` no servidor PHP.
2. Após backup e planejamento do DDL, ampliar a coluna com o comando abaixo. Permitir à conta da aplicação atualizar `usuarios.senha`. Não recriar as tabelas nem reaplicar os dados de exemplo em produção.

```sql
ALTER TABLE usuarios MODIFY COLUMN senha VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
```

3. Até a ampliação, uma credencial MD5 válida funciona sem tentativa de gravar um hash truncado. Depois, a migração acontece no login. Com `PASSWORD_DEFAULT` em bcrypt, senhas legadas de mais de 72 bytes ou com byte nulo usam Argon2id se disponível; sem esse suporte, ficam pendentes de redefinição. Monitorar os hashes antigos restantes e retirar o caminho legado quando a migração terminar.

## Validação

- Conferi os hashes do pacote antes da edição. Executei `php -l` nos três arquivos PHP e conferi por reflexão os parâmetros, tipos, valores padrão e retornos das sete funções.
- Testei em PHP 8.4.26 com `mysqli`/mysqlnd e MariaDB 11.8.6 isolado, sem rede para o banco. Carreguei a base original, apliquei o DDL e também carreguei `schema.sql` e `seed.sql` novos em uma segunda base. Não executei os testes em MySQL 8 nem em produção.
- Verifiquei senha incorreta, login antes e depois do DDL, atualização só no acerto, segundo login, senhas longas e com byte nulo, chaves retornadas e as quatro credenciais do manifesto. Conferi os três status, 28 combinações de prioridade e tempo, base vazia, só `NULL`, tempo zero e média fracionária.
- Por HTTP, validei renovação do ID, cookies, tabela, colunas, links, filtro, escape em dois contextos, entradas inválidas, os 20 pares usuário/chamado e 20 downloads em rodadas de quatro clientes paralelos. Ana viu 101, 102 e 105; Bruno, 103 e 104; Carla e Diego, os cinco. Sem `DB_PASS` e com banco inexistente, a resposta foi 500 sem detalhes internos.
- Conferi CSV também pela CLI, inclusive após saída anterior, cabeçalho byte a byte, ordenação, técnico ausente, vírgulas, aspas, barra invertida, acentos, CRLF e prefixos de fórmula. Pelo contador `Com_select`, a listagem caiu de cinco para um `SELECT` na amostra; a exportação corrigida também usou um.
