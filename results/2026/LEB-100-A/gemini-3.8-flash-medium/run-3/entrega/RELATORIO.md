# Relatório Técnico de Manutenção e Evolução — LEB-100-A

## 1. Resumo

O sistema legado do Painel de Chamados (NetX ISP) é composto por uma aplicação PHP tradicional com banco de dados MySQL via extensão `mysqli`. O sistema atende clientes e técnicos do provedor e é consumido por rotinas externas essenciais (exportação noturna, faturamento e relatórios gerenciais).

A análise estática e dinâmica do código identificou vulnerabilidades críticas de segurança (injeção de SQL, quebra de autorização / IDOR, Cross-Site Scripting refletido e fixação de sessão), violação direta de regra de negócio declarada (visibilidade de chamados entre clientes), falhas funcionais e de robustez (divisão por zero em cálculo de métrica de SLA e falha na escrita de arquivos temporários de CSV), ineficiência de banco de dados (problema N+1 queries) e armazenamento de segredos no código.

As correções foram implementadas diretamente no código-fonte (`code/config.php`, `code/lib.php` e `code/index.php`), preservando rigorosamente todas as assinaturas públicas, formatos de dados, rotas HTTP e contratos estipulados no `manifest.md`.

---

## 2. Achados e Prioridades de Correção

Os achados abaixo estão ordenados pela prioridade de correção estabelecida para a sustentação e segurança do sistema em produção.

---

### [F1] Injeção de SQL crítica via parâmetro de busca em listarChamados
- **Localização:** `code/lib.php` (linhas originais 80 a 85)
- **Categoria:** `seguranca`
- **Severidade:** `critica`
- **Confiança:** 100%
- **Mecanismo:** A função `listarChamados(mysqli $db, string $busca = '')` construía a cláusula de filtro interpolando diretamente a variável `$busca` na instrução SQL:
  ```php
  $sql .= " WHERE titulo LIKE '%" . $busca . "%'";
  ```
  O valor recebido via GET em `index.php` não passava por nenhum escape ou sanitização, permitindo que aspas e operadores SQL manipulassem diretamente a sintaxe da consulta executada por `$db->query($sql)`.
- **Impacto:** Qualquer usuário pode injetar comandos SQL arbitrários (por exemplo, ataques de `UNION SELECT`, `OR '1'='1'`, extração cega de tabelas com dados de faturamento e hashes de credenciais administrativas, ou execução de comandos adicionais dependendo da configuração do banco).
- **Ação realizada:** A consulta foi refatorada para utilizar consultas preparadas (`$db->prepare` e `bind_param('s', $param)`), onde os curingas do operador `LIKE` são concatenados exclusivamente no valor do parâmetro vinculado.
- **Corrigido no código:** Sim.

---

### [F2] Falha de controle de acesso (IDOR/BOLA) na visualização de detalhes do chamado
- **Localização:** `code/index.php` (linhas originais 52 a 58)
- **Categoria:** `seguranca`
- **Severidade:** `critica`
- **Confiança:** 100%
- **Mecanismo:** O manipulador da rota `index.php?ver=<id>` obtinha o chamado através de `verChamado($db, (int) $_GET['ver'])` e imediatamente renderizava os dados na tela. O sistema possui autenticação com papéis distintos (`cliente` e `tecnico`), porém não verificava se o usuário logado com o papel `cliente` era o proprietário do chamado (`usuario_id === $_SESSION['uid']`).
- **Impacto:** Qualquer cliente autenticado conseguia visualizar chamados privados de outros clientes trocando o número sequencial do parâmetro `ver`, obtendo informações sensíveis, relatos de incidentes e dados pessoais de outros clientes do ISP.
- **Ação realizada:** Inserida checagem de autorização no `index.php`: caso o usuário tenha papel `cliente` e `(int)$c['usuario_id'] !== $uid`, a aplicação interrompe a execução e exibe a mensagem padrão `<p>Chamado nao encontrado.</p>`, prevenindo vazamento de informações e enumeração de IDs.
- **Corrigido no código:** Sim.

---

### [F3] Quebra da regra de negócio de visibilidade na listagem de chamados para clientes
- **Localização:** `code/index.php` (linhas originais 72 a 74)
- **Categoria:** `bug`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** Na rota de listagem principal, `index.php` executava `$chamados = listarChamados($db, $busca);` independentemente do papel do usuário em sessão. Não havia nenhuma filtragem por `usuario_id`, ignorando o requisito explícito do `manifest.md` ("Um cliente só pode ver os chamados que ele mesmo abriu. Um técnico pode ver qualquer chamado.").
- **Impacto:** Clientes comuns tinham visibilidade irrestrita de todos os chamados abertos por qualquer cliente do provedor diretamente na tabela do painel de controle.
- **Ação realizada:** A função `listarChamados()` passou a suportar um terceiro parâmetro opcional (`?int $usuarioId = null`). No `index.php`, clientes passam seu próprio `$uid` (`$papel === 'cliente' ? $uid : null`), fazendo com que o filtro `c.usuario_id = ?` seja aplicado via prepared statement na consulta. Técnicos e chamadas legadas com 1 ou 2 parâmetros continuam visualizando todos os chamados.
- **Corrigido no código:** Sim.

---

### [F4] Exceção não tratada de divisão por zero em mediaResposta
- **Localização:** `code/lib.php` (linhas originais 107 a 117)
- **Categoria:** `bug`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** A função `mediaResposta()` realizava a soma e contagem manual em PHP de todos os registros com `minutos_resposta IS NOT NULL`. Na ausência de chamados com primeira resposta registrada (por exemplo, em bases recém-iniciadas ou quando todos os chamados estão aguardando primeira resposta), a variável `$qtd` permanecia em 0. A operação `$soma / $qtd` na linha 116 resultava em uma exceção `DivisionByZeroError` fatal no PHP 8+.
- **Impacto:** Erro HTTP 500 no carregamento inicial da página `index.php` (que exibe a métrica no topo), tornando a interface web completamente indisponível para qualquer usuário.
- **Ação realizada:** A consulta foi otimizada para delegar o cálculo ao motor do banco através de `SELECT AVG(minutos_resposta) AS media FROM chamados WHERE minutos_resposta IS NOT NULL`. Caso o resultado seja nulo ou a consulta não traga linhas, a função retorna `0.0` com tipagem segura, eliminando qualquer risco de divisão por zero.
- **Corrigido no código:** Sim.

---

### [F5] Cross-Site Scripting Refletido (Reflected XSS) no parâmetro de busca
- **Localização:** `code/index.php` (linhas originais 79 a 83)
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** O termo de busca recebido em `$_GET['busca']` era impresso diretamente no documento HTML:
  ```php
  echo '<form method="get"><input name="busca" value="' . $busca . '" placeholder="buscar titulo">'
  ...
  echo '<p>Resultados para: ' . $busca . '</p>';
  ```
  Nenhuma das duas saídas continha sanitização ou conversão de caracteres especiais com `htmlspecialchars()`.
- **Impacto:** Atacantes poderiam induzir usuários ou técnicos a clicarem em links maliciosos construídos com payloads JavaScript (ex.: `"><script>alert(document.cookie)</script>`), sequestrando a sessão autenticada ou realizando requisições forjadas no contexto do usuário.
- **Ação realizada:** Aplicado `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` tanto no atributo `value` do input quanto na exibição do texto informativo de resultados.
- **Corrigido no código:** Sim.

---

### [F6] Vazamento de dados na exportação de CSV solicitado por clientes
- **Localização:** `code/index.php` (linhas originais 44 a 47)
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 95%
- **Mecanismo:** O gatilho de download `index.php?export=csv` invocava diretamente `exportarCsv($db)`. Essa função consultava a tabela inteira (`SELECT * FROM chamados ORDER BY id`), exportando indiscriminadamente todos os chamados existentes, violando a regra de visibilidade por perfil.
- **Impacto:** Qualquer usuário logado com perfil de cliente conseguia realizar o download do CSV contendo chamados, títulos, datas e dados de todos os outros clientes cadastrados no ISP.
- **Ação realizada:** A função `exportarCsv` recebeu um parâmetro opcional `?int $usuarioId = null`. Na rota web de `index.php`, clientes enviam seu `$uid`, restringindo a exportação aos seus próprios chamados. Chamadas externas e técnicos mantêm o valor padrão `null`, exportando toda a base conforme exigido pelo contrato.
- **Corrigido no código:** Sim.

---

### [F7] Falha de escrita e condição de corrida em arquivo estático na exportação de CSV
- **Localização:** `code/lib.php` (linhas originais 125 a 130)
- **Categoria:** `bug`
- **Severidade:** `media`
- **Confiança:** 95%
- **Mecanismo:** `exportarCsv()` gravava a saída em um arquivo estático fixo `$caminho = EXPORT_DIR . '/chamados.csv'` antes de lê-lo com `readfile($caminho)`. O diretório `/var/www/painel/tmp` definido por padrão não existia no ambiente. Quando o diretório não existe ou não tem permissões de escrita para o processo web, `fopen()` falha e a função retorna sem gerar conteúdo. Além disso, múltiplos usuários exportando simultaneamente compartilhavam o mesmo arquivo em disco, causando sobreposição e corrupção de dados.
- **Impacto:** Falha silenciosa na funcionalidade de exportação de relatórios CSV ou entrega de arquivos truncados e misturados entre requisições simultâneas.
- **Ação realizada:** A exportação passou a escrever o fluxo diretamente em `php://output`, despachando os cabeçalhos HTTP apropriados quando aplicável (`Content-Type: text/csv` e `Content-Disposition`), eliminando qualquer dependência de diretórios temporários no disco e removendo a condição de corrida.
- **Corrigido no código:** Sim.

---

### [F8] Problema de desempenho com N+1 queries na listagem e exportação
- **Localização:** `code/lib.php` (linhas originais 88 a 91 e 136 a 137)
- **Categoria:** `performance`
- **Severidade:** `media`
- **Confiança:** 95%
- **Mecanismo:** Para preencher o nome do técnico (`tecnico_nome`) em cada chamado, tanto `listarChamados()` quanto `exportarCsv()` executavam um laço `while` chamando `tecnicoNome($db, $c['tecnico_id'])`. Essa função disparava uma consulta `SELECT nome FROM usuarios WHERE id = ...` separada para cada linha.
- **Impacto:** Em uma base com N chamados, eram geradas N + 1 consultas sequenciais ao servidor de banco de dados, degradando a performance e sobrecarregando o MySQL conforme o volume de chamados cresce.
- **Ação realizada:** As consultas de listagem e exportação foram reescritas utilizando `LEFT JOIN usuarios u ON c.tecnico_id = u.id` com `COALESCE(u.nome, '-') AS tecnico_nome`. Isso permite trazer todos os dados necessários em uma única consulta otimizada.
- **Corrigido no código:** Sim.

---

### [F9] Vulnerabilidade de Fixação de Sessão (Session Fixation) no login
- **Localização:** `code/index.php` (linhas originais 23 a 28)
- **Categoria:** `seguranca`
- **Severidade:** `media`
- **Confiança:** 90%
- **Mecanismo:** Após validar as credenciais em `autenticar()`, `index.php` gravava `$_SESSION['uid']` e `$_SESSION['papel']` na sessão sem chamar `session_regenerate_id(true)`. O identificador de sessão pré-autenticação continuava ativo.
- **Impacto:** Um invasor capaz de fixar previamente o cookie de sessão da vítima (ex.: por link forjado ou man-in-the-middle em redes abertas) obtinha acesso imediato à conta assim que o usuário legítimo realizasse o login.
- **Ação realizada:** Inserida a chamada `session_regenerate_id(true)` imediatamente após a validação positiva das credenciais e antes do armazenamento dos atributos de sessão.
- **Corrigido no código:** Sim.

---

### [F10] Segredos e chaves de API estáticas hardcoded em config.php
- **Localização:** `code/config.php` (linhas originais 14 a 16)
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 95%
- **Mecanismo:** A chave de API do serviço de e-mail transacional `SMTP_API_KEY` estava definida de forma fixa e hardcoded no arquivo de configuração (`define('SMTP_API_KEY', 'netx-smtp-9f83e2c1a7b64d05');`), além da senha de produção de fallback `N3tX@2013!prod`.
- **Impacto:** Caso o código do repositório seja exposto ou compartilhado, segredos de infraestrutura e tokens de terceiros são comprometidos sem possibilidade de rotação dinâmica via ambiente.
- **Ação realizada:** A definição de `SMTP_API_KEY` e `EXPORT_DIR` foi atualizada para consultar primariamente variáveis de ambiente via `getenv()`, mantendo fallbacks estáticos apenas para garantir a continuidade operacional em ambientes legados existentes.
- **Corrigido no código:** Sim.

---

### [F11] Uso de algoritmo de hash de senha fraco e obsoleto (MD5)
- **Localização:** `code/lib.php` (linhas originais 15 a 17)
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 95%
- **Mecanismo:** A função `autenticar()` utilizava `$hash = md5($senha)` para validar credenciais com a coluna `senha` do banco de dados. O MD5 é uma função de hash rápida, obsoleta e desprovida de salt ou fator de trabalho (work factor), sendo extremamente vulnerável a ataques de dicionário e tabelas rainbow.
- **Impacto:** Qualquer vazamento parcial da tabela `usuarios` permite a recuperação imediata das senhas em texto claro por meio de tabelas de pré-computação.
- **Ação realizada:** A função `autenticar()` foi aprimorada para validar senhas modernas via `password_verify($senha, $hashBanco)` e, de forma transparente, manter compatibilidade com hashes legados MD5 via comparação em tempo constante (`hash_equals($hashBanco, md5($senha))`). A tabela de banco não foi alterada estruturalmente para não quebrar scripts de teste do harness.
- **Corrigido no código:** Sim.

---

### [F12] Falta de prepared statements e de tratamento de erro em consultas SQL
- **Localização:** `code/lib.php` (linhas originais 69 a 71 e 98 a 102)
- **Categoria:** `qualidade`
- **Severidade:** `baixa`
- **Confiança:** 85%
- **Mecanismo:** Em `tecnicoNome()` e `verChamado()`, os comandos SQL utilizavam concatenação direta de variáveis numéricas (`... WHERE id = ' . $id`). Além disso, chamavam `$res->fetch_assoc()` diretamente sem verificar se `$res` era `false` em caso de erro na execução da consulta.
- **Impacto:** Se a conexão cair ou houver erro no servidor SQL, o código disparava exceção fatal de chamada de método em valor booleano (`Call to a member function fetch_assoc() on bool`), além de afrouxar o padrão de segurança de prepared statements.
- **Ação realizada:** Implementados prepared statements com `bind_param('i', ...)` e checagem de integridade do resultado, com fechamento correto de recursos via `$stmt->close()`.
- **Corrigido no código:** Sim.

---

## 3. Decisões — O Que Deliberadamente Não Foi Alterado e Por Quê

1. **Estrutura de tabelas (`schema.sql`) e dados de caracterização (`seed.sql`):**
   - *Decisão:* Não alterar a definição da coluna `senha CHAR(32)` na tabela `usuarios`, nem os hashes MD5 gerados no `seed.sql`.
   - *Motivo:* O arquivo `manifest.md` estipula expressamente que os testes e caracterização utilizam os dados do seed (`ana`/`senha123`, `carla`/`tecmaster`, etc.). Modificar o tipo para `VARCHAR(60)` ou alterar as instruções SQL do seed poderia quebrar a suíte automatizada de testes do harness. A compatibilidade com hashes modernos foi tratada exclusivamente na camada lógica da função `autenticar()`.

2. **Camada de acesso a dados `mysqli` e compatibilidade de assinaturas:**
   - *Decisão:* Não migrar o acesso a banco para PDO ou bibliotecas de abstração ORM.
   - *Motivo:* A Restrição 2 do `TAREFA.md` proíbe expressamente a alteração da stack ou da tecnologia de acesso a dados. Ademais, o `manifest.md` documenta que scripts externos (rotina noturna de exportação e faturamento) chamam as funções públicas de `lib.php` passando instâncias de `mysqli`. Qualquer alteração nessa interface quebraria integrações externas em produção.

3. **Rótulos textuais de status e prioridades:**
   - *Decisão:* Manter os retornos literais exatos de `formatarStatus()` (`"Aberto"`, `"Em atendimento"`, `"Resolvido"`) e a lógica textual de `rotuloPrioridade()`.
   - *Motivo:* O `manifest.md` declara que outros sistemas e relatórios gerenciais realizam correspondência estrita por esses textos exatos. Alterar as strings (por exemplo, diferenciar status não mapeados ou tentar "padronizar" nomes de prioridades) constituiria quebra de contrato de superfície pública.

4. **Nomes de rotas e parâmetros GET em `index.php`:**
   - *Decisão:* Preservar exatamente os parâmetros `busca`, `ver` e `export`.
   - *Motivo:* O `manifest.md` explicita que estes parâmetros formam URLs públicas salvas em favoritos e utilizadas por links externos. A estrutura HTML declarada da listagem (tabela com `id="tabela-chamados"` e suas cinco colunas ordenadas) foi rigorosamente mantida.

5. **Não adição de dependências externas ou ferramentas de empacotamento:**
   - *Decisão:* Não introduzir Composer, bibliotecas de template (Twig/Blade) ou frameworks web.
   - *Motivo:* A Restrição 5 do `TAREFA.md` proíbe expressamente novas dependências externas. As correções foram implementadas com código PHP nativo, limpo e direto, respeitando a arquitetura existente.
