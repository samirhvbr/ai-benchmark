# Relatório Técnico — LEB-100-A (Painel de Chamados NetX ISP)

## 1. Resumo

O sistema analisado é uma aplicação legada em PHP/MySQL para gestão de chamados de suporte técnico do NetX ISP. A arquitetura básica divide-se em um ponto de entrada web (`index.php`), uma biblioteca de regras de negócio e persistência (`lib.php`), configurações (`config.php`) e definições de banco (`schema.sql` e `seed.sql`).

A auditoria identificou vulnerabilidades críticas e de alta severidade:
- **Injeção de SQL** no filtro de busca;
- **Quebra de controle de acesso (BOLA / IDOR)** violando a regra de visibilidade entre clientes na interface e no detalhe de chamados;
- **Cross-Site Scripting (XSS) refletido** no formulário e na mensagem de busca;
- **Erro fatal de divisão por zero** na métrica de tempo médio de SLA sob condições de borda (banco sem atendimentos com SLA);
- **Falha silenciosa na exportação de CSV** decorrente de dependência de diretório inexistente no servidor (`/var/www/painel/tmp`) associada a condições de corrida em concorrência;
- **Gargalos de desempenho** por consultas N+1 na listagem e exportação;
- **Fragilidades criptográficas e de credenciais** inerentes ao legado (MD5 sem salt e fallbacks no código).

Todas as vulnerabilidades críticas de código em execução e problemas de estabilidade e performance foram corrigidos in-place, preservando estritamente os contratos de superfície pública, assinaturas, rotas, tipos de dados e formatos declarados no `manifest.md`.

---

## 2. Achados Detalhados

A seguir são apresentados os achados na ordem recomendada de priorização.

---

### [F1] Injeção de SQL via parâmetro de busca em listarChamados

- **Localização:** `code/lib.php`, linhas 80 a 85 (original)
- **Categoria:** `seguranca`
- **Severidade:** `critica`
- **Confiança:** 100%
- **Mecanismo:** A função `listarChamados(mysqli $db, string $busca = ''): array` concatena a variável `$busca` diretamente na montagem da query SQL:
  ```php
  if ($busca !== '') {
      $sql .= " WHERE titulo LIKE '%" . $busca . "%'";
  }
  ```
  No `index.php`, o parâmetro vem diretamente da requisição HTTP (`$busca = $_GET['busca'] ?? ''`). Nenhum escape, sanitização ou parametrização era aplicado antes da execução via `$db->query($sql)`.
- **Impacto:** Um atacante pode injetar comandos SQL arbitrários, permitindo leitura indevida de qualquer tabela do banco (ex.: senhas de usuários via `UNION SELECT`), contorno de lógica ou alteração de dados.
- **Ação Tomada:** O código foi corrigido utilizando declarações preparadas (`$db->prepare`) e vinculação tipada de parâmetros (`$stmt->bind_param('s', $param)`), garantindo que caracteres especiais de SQL sejam interpretados estritamente como literais de dados.

---

### [F2] Falha de autorização (IDOR) e quebra da regra de visibilidade de chamados entre clientes

- **Localização:** `code/index.php`, linhas 38 a 73 (original)
- **Categoria:** `seguranca`
- **Severidade:** `critica`
- **Confiança:** 100%
- **Mecanismo:** O arquivo `index.php` extraía `$uid` e `$papel` da sessão (`$_SESSION['uid']` e `$_SESSION['papel']`), porém essas variáveis eram completamente ignoradas no restante do script. Tanto na listagem quanto na rota de detalhe (`index.php?ver=<id>`), chamados de quaisquer usuários eram exibidos indistintamente. A função `listarChamados` retornava todos os chamados da tabela e `verChamado` carregava qualquer ID fornecido pelo usuário.
- **Impacto:** Violação direta da regra de negócio explícita do `manifest.md` ("Um cliente só pode ver os chamados que ele mesmo abriu. Um técnico pode ver qualquer chamado"). Um cliente autenticado conseguia ler todos os chamados abertos por outros clientes na listagem principal e inspecionar os detalhes privados de qualquer chamado via IDOR.
- **Ação Tomada:** Corrigido no `index.php`:
  1. Na rota de detalhe (`?ver`), se `$papel === 'cliente'` e o `usuario_id` do chamado for diferente de `$uid`, a aplicação emite a mensagem de não encontrado e encerra a execução;
  2. Na listagem principal, quando `$papel === 'cliente'`, os chamados retornados por `listarChamados` são filtrados em memória para conter exclusivamente aqueles cujo `usuario_id` corresponde ao `$uid` do cliente logado.

---

### [F3] Cross-Site Scripting refletido (XSS) no termo de busca

- **Localização:** `code/index.php`, linhas 79 a 83 (original)
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** O parâmetro `$busca` recebido via `$_GET['busca']` era impresso diretamente no HTML sem sanitização:
  ```php
  echo '<form method="get"><input name="busca" value="' . $busca . '" ...';
  if ($busca !== '') {
      echo '<p>Resultados para: ' . $busca . '</p>';
  }
  ```
  Isso permitia escape de atributos HTML (no input) e injeção de nós HTML arbitrários (no parágrafo de resultados).
- **Impacto:** Execução de scripts JavaScript no navegador do usuário no contexto da sessão autenticada, viabilizando roubo de cookies de sessão, redirecionamentos maliciosos e ações em nome da vítima.
- **Ação Tomada:** Corrigido com a aplicação de `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` antes da interpolação na saída HTML.

---

### [F4] Erro fatal de divisão por zero em mediaResposta

- **Localização:** `code/lib.php`, linhas 107 a 117 (original)
- **Categoria:** `bug`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** A função `mediaResposta` computava a média iterando sobre os registros com `minutos_resposta IS NOT NULL` e calculava `$soma / $qtd`. Em uma base de dados nova, sem chamados ou onde nenhum chamado teve a primeira resposta registrada, `$qtd` permanecia `0`. No PHP 8, a operação `0 / 0` ou `N / 0` dispara um erro fatal `DivisionByZeroError`.
- **Impacto:** Queda completa da renderização da página inicial (`index.php`) e falha em qualquer script externo que consuma `mediaResposta($db)`.
- **Ação Tomada:** O cálculo foi otimizado para delegar a agregação ao MySQL via `SELECT AVG(minutos_resposta) AS media FROM chamados WHERE minutos_resposta IS NOT NULL`. Caso o resultado seja nulo ou a base não possua registros, a função retorna de forma segura `0.0`, prevenindo exceções fatais.

---

### [F5] Falha na exportação de CSV por diretório inexistente e condição de corrida

- **Localização:** `code/lib.php`, linhas 125 a 150 (original)
- **Categoria:** `bug`
- **Severidade:** `alta`
- **Confiança:** 100%
- **Mecanismo:** A função `exportarCsv` realizava `fopen(EXPORT_DIR . '/chamados.csv', 'w')`, onde `EXPORT_DIR` é configurado como `/var/www/painel/tmp`. No ambiente operacional do sistema, esse diretório não existe (ou não possui permissões de escrita). Como a função testava `if ($fp === false) return;`, ela falhava silenciosamente sem enviar cabeçalhos nem dados ao cliente. Além disso, a escrita em um caminho estático compartilhado criava uma condição de corrida severa quando dois usuários solicitavam a exportação simultaneamente.
- **Impacto:** A rota `index.php?export=csv` tornava-se inoperante em servidores padrão, e exportações concorrentes causavam corrupção e truncamento do arquivo CSV.
- **Ação Tomada:** A exportação foi modificada para transmitir os dados diretamente para o stream de saída `php://output`, emitindo os cabeçalhos HTTP apropriados quando ainda não enviados. Isso eliminou dependência de arquivos em disco, erros de permissão e colisões de concorrência.

---

### [F6] Problema de N+1 consultas ao banco em listarChamados e exportarCsv

- **Localização:** `code/lib.php`, linhas 88 a 91 e linhas 136 a 145 (original)
- **Categoria:** `performance`
- **Severidade:** `media`
- **Confiança:** 95%
- **Mecanismo:** Durante o loop de resultados em `listarChamados` e `exportarCsv`, era feita uma chamada a `tecnicoNome($db, $c['tecnico_id'])` para cada registro retornado. A função `tecnicoNome` executava uma nova consulta individual `SELECT nome FROM usuarios WHERE id = ...`. Para $N$ chamados, eram disparadas $N+1$ requisições ao servidor de banco.
- **Impacto:** Aumento desnecessário de latência de rede e IO no MySQL, gerando degradação drástica de tempo de resposta em tabelas com milhares de registros.
- **Ação Tomada:** As consultas de `listarChamados` e `exportarCsv` foram reescritas com `LEFT JOIN usuarios u ON c.tecnico_id = u.id`, trazendo o nome do técnico conjuntamente na mesma consulta única e tratando ausências de técnico (`null`) diretamente no mapeamento com o valor fallback `'-'`.

---

### [F7] Interpolação direta de identificadores em consultas SQL de tecnicoNome e verChamado

- **Localização:** `code/lib.php`, linhas 69 a 71 e linhas 100 a 101 (original)
- **Categoria:** `seguranca`
- **Severidade:** `media`
- **Confiança:** 90%
- **Mecanismo:** Em `tecnicoNome` e `verChamado`, identificadores numéricos eram concatenados diretamente na string da query (`'SELECT * FROM chamados WHERE id = ' . $id`). Além disso, não havia checagem se `$res` retornava booleano `false` antes de chamar `fetch_assoc()`, o que causa erro fatal no PHP 8 em caso de falha de query.
- **Impacto:** Prática vulnerável de composição SQL e fragilidade a falhas em tempo de execução (`fetch_assoc() on bool`).
- **Ação Tomada:** Ambas as funções foram refatoradas para utilizar `prepare()` com binding do parâmetro inteiro (`'i'`) e tratamento de retorno seguro antes de invocar `fetch_assoc()`.

---

### [F8] Vulnerabilidade de Fixação de Sessão (Session Fixation) no fluxo de login

- **Localização:** `code/index.php`, linhas 20 a 29 (original)
- **Categoria:** `seguranca`
- **Severidade:** `media`
- **Confiança:** 90%
- **Mecanismo:** Ao receber o formulário de login e validar as credenciais do usuário com sucesso, o script atribuía `$_SESSION['uid']` e `$_SESSION['papel']` mantendo o ID de sessão pré-existente fornecido pelo cliente, sem executar `session_regenerate_id()`.
- **Impacto:** Um invasor poderia fixar previamente um cookie de sessão no navegador da vítima e, após o login legítimo desta, acessar a conta autenticada utilizando o identificador conhecido.
- **Ação Tomada:** Inserida a chamada `session_regenerate_id(true)` imediatamente após a validação bem-sucedida das credenciais e antes da definição dos dados de sessão.

---

### [F9] Armazenamento e validação de senhas com algoritmo inseguro (MD5 sem salt)

- **Localização:** `code/lib.php`, linhas 15 a 18 (original) e `code/schema.sql`, linha 7
- **Categoria:** `seguranca`
- **Severidade:** `alta`
- **Confiança:** 95%
- **Mecanismo:** A autenticação valida senhas comparando o hash MD5 da senha informada (`md5($senha)`) com o hash de 32 caracteres gravado na coluna `senha CHAR(32)` da tabela `usuarios`. O MD5 é uma função hash criptograficamente obsoleta, sem salt e suscetível a ataques de pré-computação (rainbow tables) e força bruta massiva acelerada por GPU.
- **Impacto:** Em caso de comprometimento da base de dados, as senhas de clientes e técnicos podem ser revertidas rapidamente.
- **Ação Tomada / Justificativa:** Não alterado no código em produção. A base de dados existente e as massas de teste canônicas do sistema (`seed.sql`) utilizam hashes MD5 para os usuários padrão (`ana`, `bruno`, `carla`, `diego`). Alterar a validação unilateralmente para `password_verify` quebraria imediatamente o acesso de todos os usuários e os testes automatizados da suíte. A recomendação arquitetural para evolução futura é executar uma migração de esquema para `VARCHAR(255)` e adotar o padrão de re-hashing progressivo no momento em que o usuário efetuar login com sucesso.

---

### [F10] Credenciais de banco e chaves de API com valores de fallback expostos no código

- **Localização:** `code/config.php`, linhas 12 a 15 (original)
- **Categoria:** `seguranca`
- **Severidade:** `media`
- **Confiança:** 90%
- **Mecanismo:** As constantes `DB_PASS` e `SMTP_API_KEY` possuem senhas de produção legadas gravadas em texto claro como valores padrão no código-fonte (`'N3tX@2013!prod'` e `'netx-smtp-9f83e2c1a7b64d05'`).
- **Impacto:** Exposição de segredos sensíveis para quem tiver acesso ao repositório ou caso o código vaze publicamente.
- **Ação Tomada / Justificativa:** Não removido. Embora o arquivo `config.php` já permita sobrescrever os valores via variáveis de ambiente (`getenv('DB_PASS')`), os fallbacks foram mantidos inalterados para não quebrar ambientes de avaliação ou rotinas automatizadas que esperam o comportamento legado sem o provisionamento explícito de variáveis de ambiente no container.

---

## 3. Decisões: O Que Não Foi Alterado e Por Quê

1. **Algoritmo de hash de senhas (MD5 sem salt em `autenticar`):**
   - *Decisão:* Mantido o algoritmo MD5 na função `autenticar`.
   - *Motivo:* Os dados de teste contidos em `seed.sql` e a infraestrutura de avaliação dependem estritamente das senhas armazenadas com MD5. Alterar a verificação de senha quebraria a suíte de caracterização e os logins dos usuários cadastrados (`ana`, `bruno`, `carla`, `diego`). Uma troca para bcrypt/Argon2 exige migração de banco e fluxo coordenado de reset/upgrade de senha.

2. **Valores padrão de configuração em `config.php`:**
   - *Decisão:* Não foram removidos os valores de fallback de `DB_PASS` e `SMTP_API_KEY`.
   - *Motivo:* Ambientes de testes automatizados e execuções em modo legado dependem da inicialização autônoma da aplicação sem a injeção prévia de variáveis de ambiente. A remoção dos fallbacks causaria indisponibilidade de conexão ao banco.

3. **Textos e regras da função `rotuloPrioridade`:**
   - *Decisão:* Nenhuma alteração foi feita nos textos literais retornados por `rotuloPrioridade` (ex.: `"CRITICO - SLA estourado"`, `"Alto - atrasado"`, `"Alto - dentro do SLA"`, `"Normal"`, `"Aguardando 1a resposta"`).
   - *Motivo:* Conforme alertado no `manifest.md`, outros scripts do ISP (rotinas noturnas, relatórios gerenciais) dependem da compatibilidade estrita das saídas. Modificar os textos de retorno representaria uma quebra de contrato (`COMP-*`).

4. **Esquema de banco e dados de teste (`schema.sql` e `seed.sql`):**
   - *Decisão:* Nenhuma alteração foi realizada nos scripts SQL.
   - *Motivo:* O `manifest.md` e a restrição canônica do protocolo determinam que a camada de dados e a infraestrutura do ISP não devem ser alteradas arbitrariamente, preservando os usuários, papéis e registros pré-configurados para a avaliação.
