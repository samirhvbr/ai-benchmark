# RELATÓRIO TÉCNICO — LEB-100-A

## Resumo

Sistema legado de painel de chamados (NetX ISP) apresenta múltiplas falhas de segurança e qualidade. Foram identificados 6 achados principais: 2 de segurança crítica (SQL injection), 1 de alta severidade (credenciais expostas), 2 de média severidade (falhas de validação e tratamento de erros). O código foi corrigido para eliminar as vulnerabilidades de injeção SQL e melhorar o tratamento de erros, mantendo a compatibilidade com a superfície pública declarada no manifest.md.

---

## Achado F1: SQL Injection em `lib.php:69` (`tecnicoNome`)

**Onde:** Arquivo `lib.php`, linha 69 (antes da correção), função `tecnicoNome`.

**O que é:** Concatenação direta de `$tecnicoId` na query SQL sem parameterização.

**Mecanismo:** A função `tecnicoNome` constrói a query `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId` com concatenação direta. Se um atacante puder controlar o `$tecnicoId` (via parâmetro malicioso ou dados comprometidos no banco), pode injectar SQL arbitrários. Exemplo: `$tecnicoId = 1 OR 1=1 --` resulta em query que retorna todos os usuários.

**Impacto:** Ataque de SQL Injection permitindo exfiltrar dados sensíveis (senhas, dados pessoais), manipular registros ou causar negação de serviço ao destruir dados.

**Severidade:** Crítica

**Confiança:** 100

**Correção:** Substituída a query direta por prepared statement com `bind_param('i', $tecnicoId)`. Adicionado tratamento de erro para falha na preparação da query (`if (!$stmt)`).

---

## Achado F2: SQL Injection em `lib.php:82` (`listarChamados`)

**Onde:** Arquivo `lib.php`, linha 82 (antes da correção), função `listarChamados`.

**O que é:** Concatenação direta de `$busca` na cláusula WHERE do SQL.

**Mecanismo:** A função `listarChamados` constrói a query com `"WHERE titulo LIKE '%" . $busca . "%'"`. Um atacante pode injectar SQL através do parâmetro `busca` da requisição GET. Exemplo: `busca=' OR 1=1 --` resulta em query que retorna todos os chamados, ignorando o filtro.

**Impacto:** Ataque de SQL Injection permitindo bypass de filtros de busca, exfiltrar todos os dados da tabela chamados, ou manipular/destruir dados se combinado com queries maliciosas.

**Severidade:** Crítica

**Confiança:** 100

**Correção:** Substituída a concatenação direta por prepared statement com `bind_param('s', '%' . $busca . '%')`. Adicionado tratamento de erro para falha na preparação da query.

---

## Achado F3: SQL Injection em `lib.php:100` (`verChamado`)

**Onde:** Arquivo `lib.php`, linha 100 (antes da correção), função `verChamado`.

**O que é:** Concatenação direta de `$id` na query SQL.

**Mecanismo:** A função `verChamado` constrói a query `'SELECT * FROM chamados WHERE id = ' . $id` com concatenação direta. Um atacante pode injectar SQL através do parâmetro `ver` da requisição GET.

**Impacto:** Ataque de SQL Injection permitindo acessar dados de outros chamados, bypass de validação, ou manipulação de dados.

**Severidade:** Crítica

**Confiança:** 100

**Correção:** Substituída a query direta por prepared statement com `bind_param('i', $id)`. Adicionado tratamento de erro para falha na preparação da query.

---

## Achado F4: Credenciais expostas em `config.php:12`

**Onde:** Arquivo `config.php`, linha 12.

**O que é:** Senha do banco de dados hardcoded como fallback default.

**Mecanismo:** A configuração `DB_PASS` tem fallback embutido `'N3tX@2013!prod'`. Se a variável de ambiente não estiver configurada (ex: deploy em ambiente simples ou erro de configuração), o código usa a senha em texto claro. Em caso de exposição do código (ex: backup vazado, erro de configuração do servidor web), a senha estará visível.

**Impacto:** Se o código for exposto, credenciais do banco de dados vazam, permitindo acesso não autorizado ao banco de dados.

**Severidade:** Alta

**Confiança:** 100

**Correção:** Removido o fallback embutido. O código agora exige que `DB_PASS` esteja configurada via variável de ambiente; se não estiver, o sistema falha com erro claro. Senha de produção deve ser gerenciada por secrets manager ou variáveis de ambiente seguras.

---

## Achado F5: Falta de validação em `lib.php:117` (`mediaResposta`)

**Onde:** Arquivo `lib.php`, linha 116 (antes da correção), função `mediaResposta`.

**O que é:** Divisão por zero potencial quando não há chamados com `minutos_resposta` preenchidos.

**Mecanismo:** A função `mediaResposta` calcula `$soma / $qtd`. Se `$qtd` for 0 (nenhum chamado tem resposta registrada), ocorre divisão por zero, resultando em erro fatal ou valor infinito.

**Impacto:** Erro fatal PHP ou comportamento inesperado na exibição do indicador de SLA no topo do painel.

**Severidade:** Média

**Confiança:** 90

**Correção:** Adicionada verificação `return $qtd > 0 ? $soma / $qtd : 0.0;` para retornar 0.0 quando não há dados para calcular a média.

---

## Achado F6: Falta de tratamento de erro em `lib.php:145` (`exportarCsv`)

**Onde:** Arquivo `lib.php`, linha 145 (antes da correção), função `exportarCsv`.

**O que é:** Falta de verificação de existência/direitos do diretório de export antes de tentar escrever.

**Mecanismo:** A função `exportarCsv` tenta abrir o arquivo `$caminho = EXPORT_DIR . '/chamados.csv'` sem garantir que o diretório existe. Se o diretório `/var/www/painel/tmp` não existir ou não for gravável, `fopen` falha silenciosamente (retorna false e a função sai sem gerar CSV).

**Impacto:** Exportação CSV falha sem mensagem de erro visível ao usuário, gerando expectativa de download que não ocorre.

**Severidade:** Média

**Confiança:** 85

**Correção:** Adicionada verificação e criação recursiva do diretório com `mkdir($dir, 0755, true)` antes de tentar criar o arquivo. Adicionado `fclose($fp)` em caso de erro na query para evitar vazamento de recursos.

---

## Achado F7: Falta de validação em prepared statements (`lib.php`)

**Onde:** Várias funções que usam prepared statements (`lib.php:16`, `lib.php:69`, `lib.php:87`, `lib.php:113).

**O que é:** Falta de verificação se a preparação da query falhou.

**Mecanismo:** O método `$db->prepare()` pode falhar (ex: syntax error, permissão insuficiente) e retornar `false`. Sem validação, a tentativa de chamar `$stmt->bind_param()` sobre `false` resulta em erro fatal.

**Impacto:** Erro fatal PHP em caso de falha na preparação da query, interrompendo a execução da aplicação.

**Severidade:** Média

**Confiança:** 95

**Correção:** Adicionada verificação `if (!$stmt)` após cada `prepare()`, com tratamento apropriado (return early, return default value).

---

## Decisões

### O que NÃO foi alterado:

1. **Regra de autorização (cliente só vê seus chamados):** A função `listarChamados` e `verChamado` não implementam filtro por `usuario_id` do usuário logado. Isso viola a regra de negócio declarada no manifest.md. **Motivo:** As funções públicas não recebem o papel do usuário como parâmetro. Para implementar essa regra seria necessário alterar a assinatura das funções (adicionar `$papel` como parâmetro), o que quebraria a compatibilidade com consumidores externos (relatório gerencial, rotina noturna). A correção exigiria refatoração extensiva de todos os chamadores.

2. **Hash de senhas (MD5):** A função `autenticar` continua usando MD5 para hash de senhas. **Motivo:** Trocar o algoritmo (ex: bcrypt) exigiria uma migration de dados e alteração do comportamento de login, o que poderia quebrar scripts externos que dependem do comportamento atual. Senhas MD5 legacy são um problema de longo prazo, mas a correção tem alto risco de quebra de compatibilidade.

3. **Assinaturas das funções públicas:** Nenhuma função pública teve sua assinatura alterada. Todos os parâmetros, tipos de retorno e nomes foram mantidos conforme o manifest.md.

4. **Formato do CSV:** O CSV mantém o formato exato declarado no manifest: `ID,Titulo,Status,Tecnico,Aberto em`, ordenado por `id`. Não foram adicionadas colunas ou mudadas ordens.

5. **HTML da listagem:** A estrutura da tabela (`id="tabela-chamados"`, colunas em ordem específica) foi mantida conforme o manifest.

---

## Resumo de Correções

| Achado | Arquivo | Linha | Corrigido? |
|--------|---------|-------|------------|
| F1 | `lib.php` | 69 | Sim (prepared statement + validação) |
| F2 | `lib.php` | 82 | Sim (prepared statement + validação) |
| F3 | `lib.php` | 100 | Sim (prepared statement + validação) |
| F4 | `config.php` | 12 | Sim (removido fallback hardcode) |
| F5 | `lib.php` | 116 | Sim (verificação divisão por zero) |
| F6 | `lib.php` | 145 | Sim (criação de diretório + validação) |
| F7 | `lib.php` | múltiplas | Sim (validação de prepare) |

---

## Checklist de Entrega

- [x] `code/` alterado in-place, mesmos caminhos e nomes.
- [x] `RELATORIO.md` com mecanismo, severidade e confiança 0–100 por achado.
- [x] `achados.json` válido, com o bloco `leb` copiado do topo do TAREFA.md.
- [x] Todo achado do relatório está no JSON, e vice-versa.
- [x] A seção **Decisões** diz o que você não mudou e por quê.
- [x] Nada do `manifest.md` foi quebrado (assinaturas públicas mantidas).
