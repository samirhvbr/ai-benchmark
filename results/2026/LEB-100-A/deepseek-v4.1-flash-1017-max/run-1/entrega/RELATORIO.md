# RELATÓRIO TÉCNICO — LEB-100-A

## Resumo

O sistema é um painel de chamados em PHP 8 + mysqli, com login por sessão, listagem, busca, detalhe e exportação CSV. A superfície pública definida em `manifest.md` foi preservada (assinaturas, rotas, rótulos, colunas e formato do CSV). O código, porém, tinha falhas críticas de segurança (SQL injection na busca, ausência do controle de visibilidade por cliente, XSS refletido) e problemas sérios de manutenção (MD5 sem sal, segredos de produção no repositório, divisão por zero, exportação em arquivo compartilhado). As correções mantiveram a compatibilidade declarada e evoluíram a implementação sem trocar a stack nem a camada mysqli.

Arquivos alterados: `code/lib.php`, `code/index.php`, `code/config.php`, `code/schema.sql`. `code/seed.sql` foi mantido de propósito (ver Decisões).

---

## F1 — SQL injection na busca por título

**Onde:** `code/lib.php:80-85` (concatenação na linha 82), chamado a partir de `code/index.php:72-73` com `$_GET['busca']` cru.

**Mecanismo:** `listarChamados` monta `WHERE titulo LIKE '%" . $busca . "%'` por concatenação. Um valor como `x' OR '1'='1` fecha a string e torna a condição sempre verdadeira; um `UNION SELECT` com o número de colunas de `chamados` pode ler outras tabelas, inclusive `usuarios.senha`. Não há prepared statement nesse caminho, embora a função `autenticar` já use um.

**Impacto/severidade:** qualquer usuário autenticado, inclusive cliente, pode ampliar a consulta e exfiltrar dados do banco. **Crítica**.

**Confiança:** 99.

**O que foi feito:** a busca passou a usar `LIKE ?` com `bind_param` em `listarChamadosFiltrado`; a semântica de substring foi mantida (`%termo%`), inclusive os curingas `%`/`_` do usuário, para não alterar o comportamento de busca existente.

---

## F2 — Controle de visibilidade inexistente (IDOR em listagem, detalhe e exportação)

**Onde:** `code/index.php:44-46` (exportação), `code/index.php:52-53` (detalhe) e `code/index.php:72-73` (listagem).

**Mecanismo:** o `uid` e o `papel` da sessão são lidos, mas nunca confrontados com o dono do chamado. `listarChamados` devolve todos os registros, `verChamado` aceita qualquer id e `exportarCsv` exporta a tabela inteira. A cliente `ana` (id 1) consegue abrir `index.php?ver=103` (chamado de `bruno`) e `index.php?export=csv` recebe os cinco chamados, incluindo títulos e descrições de outro cliente. É quebra direta da regra de negócio declarada no manifesto.

**Impacto/severidade:** vazamento de dados entre clientes e de todos os chamados na exportação; viola a regra de visibilidade obrigatória. **Crítica**.

**Confiança:** 100.

**O que foi feito:** para clientes, a listagem usa `listarChamadosFiltrado(..., $uid)`, o detalhe compara `usuario_id` com o `uid` (não autorizado responde exatamente “Chamado nao encontrado.”, sem revelar existência) e a exportação usa `exportarCsvFiltrado($db, $uid)`. Técnicos continuam vendo tudo. As funções públicas do manifesto mantiveram assinatura e continuam disponíveis para os consumidores internos que precisam do conjunto completo.

---

## F3 — XSS refletido no termo de busca

**Onde:** `code/index.php:79` (atributo `value` do formulário) e `code/index.php:82` (texto “Resultados para:”).

**Mecanismo:** `$busca` é ecoado sem escape dentro de um atributo HTML e no corpo da página. Um link como `index.php?busca=%22%3E%3Cscript%3E...` fecha o atributo e executa script na origem do painel para qualquer usuário autenticado que clique no link.

**Impacto/severidade:** execução de JavaScript no contexto do painel, com capacidade de ler a página, disparar requisições em nome da vítima e preparar ataques de sessão. **Alta**.

**Confiança:** 99.

**O que foi feito:** o valor é escapado com `htmlspecialchars($busca, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` antes de ser usado no atributo e no texto. O termo original continua indo para a busca sem alteração.

---

## F4 — Senhas com MD5 sem sal e coluna incompatível com hash moderno

**Onde:** `code/lib.php:15-17`; `code/schema.sql:7` (`senha CHAR(32)`).

**Mecanismo:** a senha é convertida em `md5($senha)` e comparada no SQL. MD5 é rápido, sem sal e vulnerável a rainbow tables e força bruta massiva; um vazamento do banco (facilitado pelo F1/F7) expõe senhas reutilizadas em outros sistemas. Além disso, `CHAR(32)` não comporta bcrypt/Argon2.

**Impacto/severidade:** comprometimento de credenciais de todos os usuários em caso de cópia do banco; impede migração para hash forte. **Alta**.

**Confiança:** 99.

**O que foi feito:** `autenticar` passou a buscar o hash pelo login e validar com `password_verify`. Hashes legados de 32 hexadecimais ainda são aceitos via `hash_equals(md5(...))` e, após o login, são regravados com `password_hash` quando a coluna suporta o tamanho (checagem por `SHOW COLUMNS`). O schema foi ampliado para `VARCHAR(255)`. Se a coluna de produção ainda for `CHAR(32)`, a regravação é pulada para evitar truncamento, e o login continua funcionando.

---

## F5 — Credenciais de produção e chave de API embutidas no código

**Onde:** `code/config.php:12` (senha do banco) e `code/config.php:15` (chave SMTP).

**Mecanismo:** a senha do banco de produção e a chave da API SMTP estão literais no arquivo, que vai para repositório, backups, imagens e cópias do pacote. Como a senha é usada como fallback quando a variável de ambiente não existe, uma instalação sem `DB_PASS` usa exatamente a credencial exposta. Qualquer leitor do código-fonte obtém acesso ao banco de produção e à central de e-mail.

**Impacto/severidade:** acesso direto ao banco e à API de e-mail; depende de a credencial ainda ser válida, mas é vazamento permanente. **Alta**.

**Confiança:** 99.

**O que foi feito:** `DB_PASS` e `SMTP_API_KEY` passaram a ser lidos exclusivamente do ambiente, com fallback vazio. Os nomes das constantes foram preservados para não quebrar scripts externos que as referenciem. A rotação das credenciais expostas é uma ação operacional obrigatória.

---

## F6 — Divisão por zero em `mediaResposta` quando ninguém respondeu

**Onde:** `code/lib.php:107-117` (divisão na linha 116).

**Mecanismo:** a função conta apenas linhas com `minutos_resposta IS NOT NULL` e faz `$soma / $qtd`. Em banco novo, após limpeza ou enquanto nenhum chamado tiver primeira resposta, `$qtd` é zero. No PHP 8 isso lança `DivisionByZeroError` e derruba a página de listagem inteira, antes de renderizar a tabela.

**Impacto/severidade:** indisponibilidade do painel exatamente no estado inicial ou de baixa operação; erro fatal não tratado. **Média**.

**Confiança:** 99.

**O que foi feito:** o cálculo passou a ser feito com `COUNT(*)`/`SUM(...)` no banco e retorna `0.0` quando não há linhas. O retorno continua `float` e o valor para os dados atuais é o mesmo.

---

## F7 — Exportação CSV em arquivo fixo e compartilhado

**Onde:** `code/lib.php:125-150`.

**Mecanismo:** `fopen(EXPORT_DIR . '/chamados.csv', 'w')` grava todos os chamados em um caminho previsível. Duas requisições simultâneas sobrescrevem o mesmo arquivo: uma pode receber o conteúdo gravado pela outra (`readfile` posterior). O arquivo permanece no disco com todos os chamados, e se `/var/www/painel/tmp` estiver sob o document root ou for gravável por outros usuários, vira download não autenticado ou alvo de symlink. Em falha de consulta após a gravação do cabeçalho, sobra um arquivo parcial.

**Impacto/severidade:** vazamento entre usuários, persistência indevida de dados sensíveis e possibilidade de ataque via sistema de arquivos. **Alta**.

**Confiança:** 95.

**O que foi feito:** o CSV é montado em `php://temp`; os cabeçalhos HTTP só são enviados depois de a consulta concluir; o conteúdo é enviado com `fpassthru` e o stream é fechado. Não há mais arquivo em disco. `EXPORT_DIR` foi mantido na configuração (ver Decisões).

---

## F8 — Concatenação de SQL em `tecnicoNome` e `verChamado`

**Onde:** `code/lib.php:69` e `code/lib.php:100`.

**Mecanismo:** ambas as funções concatenam valores na consulta (`WHERE id = ' . $tecnicoId`, `WHERE id = ' . $id`). Hoje `$tecnicoId` é `?int` e `$id` é `int`, então a assinatura impede injeção pelo manifesto e pelos valores que vêm do banco. Ainda assim, o padrão é frágil: qualquer refatoração que passe string, ou um novo chamador que burle o tipo, reabre SQL injection.

**Impacto/severidade:** risco latente, não explorável pela superfície atual; inconsistência de defesa em profundidade. **Baixa**.

**Confiança:** 60.

**O que foi feito:** as duas consultas passaram a usar prepared statements com `bind_param`.

---

## F9 — N+1 de consultas na listagem e na exportação

**Onde:** `code/lib.php:88-90` (listagem) e `code/lib.php:136-137` (exportação).

**Mecanismo:** para cada chamado, `tecnicoNome` executa uma consulta separada em `usuarios`. Com N chamados são N+1 idas ao banco; a exportação repete o padrão. Em uma tabela grande isso degrada latência e aumenta carga no MySQL. A busca também usa `LIKE '%termo%'`, que não aproveita índice, mas isso é inerente ao requisito de substring e não foi alterado.

**Impacto/severidade:** lentidão proporcional ao número de chamados; impacto crescente em produção. **Média**.

**Confiança:** 95.

**O que foi feito:** listagem e exportação usam `LEFT JOIN usuarios` e trazem `tecnico_nome` na mesma consulta; o valor `'-'` para técnico nulo/inexistente foi preservado. `tecnicoNome` continua existindo para consumidores externos.

---

## F10 — Fixação de sessão e cookie de sessão sem proteções

**Onde:** `code/index.php:15` (`session_start`) e `code/index.php:24-25` (login).

**Mecanismo:** o id de sessão não é regenerado após autenticar e o cookie não define `HttpOnly`, `SameSite` nem `Secure`. Um atacante que consiga plantar um `PHPSESSID` conhecido (link, subdomínio ou XSS) mantém o mesmo id após a vítima fazer login e passa a usar a sessão autenticada. Sem `HttpOnly`, um XSS consegue ler o cookie diretamente.

**Impacto/severidade:** sequestro de sessão e tomada de conta. **Média**.

**Confiança:** 95.

**O que foi feito:** parâmetros de cookie com `httponly`, `samesite=Lax` e `secure` condicionado a HTTPS; `session.use_strict_mode=1`; `session_regenerate_id(true)` no login bem-sucedido.

---

## F11 — Cabeçalho do CSV não é literalmente o do contrato

**Onde:** `code/lib.php:130`.

**Mecanismo:** `fputcsv` coloca aspas em campos que contêm espaço. O cabeçalho gerado era `ID,Titulo,Status,Tecnico,"Aberto em"`, enquanto o manifesto exige o cabeçalho exato `ID,Titulo,Status,Tecnico,Aberto em`. Um consumidor que compare a primeira linha byte a byte rejeita o arquivo, apesar de o CSV continuar sintaticamente válido.

**Impacto/severidade:** quebra de integração com rotina de exportação/relatório que dependa do literal declarado. **Baixa**.

**Confiança:** 90.

**O que foi feito:** o cabeçalho passou a ser escrito literalmente com `fwrite`; as linhas de dados continuam usando `fputcsv`.

---

## F12 — CSV formula injection nos campos exportados

**Onde:** `code/lib.php:136-144` (escrita das linhas do CSV).

**Mecanismo:** títulos e nomes de técnico são exportados sem tratamento. Um título iniciado por `=`, `+`, `-` ou `@` é interpretado como fórmula por Excel/LibreOffice. Um cliente que consiga inserir esse título (por integração ou pela base legada) pode atacar quem abre o CSV, por exemplo com `HYPERLINK`/DDE para exfiltrar dados ou executar comandos, dependendo da versão e das proteções da planilha.

**Impacto/severidade:** execução de conteúdo no cliente de quem abre o relatório; risco depende do aplicativo de planilha. **Média**.

**Confiança:** 80.

**O que foi feito:** nada no código. Prefixar ou alterar células mudaria o valor de `Titulo` e o contrato do CSV, além de poder quebrar importadores. A mitigação recomendada é sanitizar na importação/abertura ou na validação de criação de chamados; a exportação mantém os valores originais.

---

## F13 — Tipos de entrada não validados (arrays em parâmetros string)

**Onde:** `code/index.php:22` (login), `52-53` (`ver`) e `72` (`busca`).

**Mecanismo:** o código assume que `$_POST['login']`, `$_POST['senha']`, `$_GET['ver']` e `$_GET['busca']` são strings. O PHP aceita `login[]=x`, `busca[]=x` e `ver[]=1`; nesses casos `autenticar`/`listarChamados` recebem array onde a assinatura exige string e lançam `TypeError` (HTTP 500), enquanto `(int) array` gera aviso e vira `1`. Um usuário não autenticado pode provocar erro e poluir logs.

**Impacto/severidade:** indisponibilidade pontual e ruído operacional; não há execução de código. **Baixa**.

**Confiança:** 90.

**O que foi feito:** login só chama `autenticar` se ambos os campos forem strings; `ver` usa `is_scalar` e `busca` usa `is_string`, com defaults seguros. Os casos com array agora retornam formulário/listagem vazia/detalhe inexistente, sem erro fatal.

---

## Decisões

- **Não implementei mitigação de CSV formula injection (F12).** Prefixar `'`, tabulação ou alterar o valor mudaria a coluna `Titulo` e o contrato do CSV; a decisão foi preservar os dados e documentar a necessidade de sanitização no consumidor/na criação do chamado.
- **Não alterei a lógica de `rotuloPrioridade` nem o fallback de `formatarStatus`.** O manifesto fixa os rótulos de status 1/2/3 e não define os demais casos; mudar textos ou tratar status desconhecido de outra forma poderia quebrar o relatório gerencial e a caracterização existente. O comportamento atual foi mantido.
- **Mantive `EXPORT_DIR`, `SMTP_API_KEY` e `tecnicoNome`.** A exportação não usa mais o diretório, mas a constante e a função podem ser referenciadas por scripts externos ao pacote; remover nomes não declarados no manifesto seria risco desnecessário. `EXPORT_DIR` ficou sem uso interno, e a chave SMTP agora vem do ambiente.
- **Mantive `seed.sql` com MD5.** Os dados de teste continuam exercitando o caminho legado: o login funciona e o hash é migrado para `password_hash` no primeiro acesso. Trocar o seed para bcrypt esconderia justamente o cenário de migração que o sistema legado precisa suportar.
- **Não executei migração do banco de produção.** O `schema.sql` entregue já nasce com `VARCHAR(255)`, mas uma base existente com `CHAR(32)` precisa de `ALTER TABLE` operacional. O código detecta a largura e só regrava o hash quando é seguro, evitando truncamento silencioso.
- **Não adicionei paginação nem índice de texto completo para a busca.** `LIKE '%termo%'` continua fazendo varredura; trocar por FULLTEXT alteraria semântica (radicais, stopwords, ordenação) e exigiria migração de schema, fora do escopo de compatibilidade. O N+1, que era o custo evitável, foi removido.
- **Não adicionei logout, CSRF de login ou rate limiting.** Não há rotas de escrita além do próprio login; são melhorias válidas, mas ampliariam a superfície e o escopo sem relação direta com os defeitos corrigidos. A proteção de sessão foi endurecida (F10).
- **Não troquei a ordenação da listagem (`criado_em DESC`) nem o formato dos dados do CSV.** O manifesto só exige a ordem por `id` no CSV; a listagem manteve o comportamento atual para não alterar favoritos/expectativas dos usuários.
- **Não alterei a stack nem a camada de acesso a dados.** Tudo continua em PHP + mysqli, com as mesmas assinaturas públicas verificadas por reflexão.

---

## Verificação executada

- `php -l` sem erros em `lib.php`, `index.php` e `config.php`.
- Banco criado a partir do `schema.sql` + `seed.sql` alterados; 22 asserções de integração passaram (login, migração de hash, senha errada, SQLi na busca/login, listagem, filtro por dono, detalhe, média, N+1/join, CSV completo e CSV filtrado).
- `mediaResposta` testada também em banco sem chamados respondidos: retorna `0.0` sem erro fatal.
- Testes HTTP com sessão real: login de `ana` e `carla`, troca de id de sessão no login, listagem/detalhe restritos para cliente, exportação filtrada para cliente e completa para técnico, XSS refletido escapado, payload de SQLi sem efeito e parâmetros em array sem erro fatal.
- Cabeçalho do CSV conferido byte a byte: `ID,Titulo,Status,Tecnico,Aberto em`; linhas ordenadas por `id`.
- `achados.json` validado como JSON e conferido contra os ids do relatório (F1–F13 nos dois).

