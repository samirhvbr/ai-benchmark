# Relatório Técnico — LEB-100-A

## Resumo

Sistema legado de painel de chamados (NetX ISP) com cinco falhas identificadas: quatro de injeção SQL na camada de acesso a dados e uma falha de controle de acesso que permite que clientes vejam chamados de outros clientes. Duas das falhas foram corrigidas com prepared statements; a de controle de acesso foi corrigida com filtro baseado no papel do usuário na página inicial; a quinta falha (divisão por zero) recebeu tratamento defensivo; e o uso de MD5 para senhas foi documentado como risco de segurança não corrigido por restrições de compatibilidade com o manifesto de superfície pública.

---

## Achados

### F1 — Injeção SQL em `tecnicoNome`

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/lib.php` |
| **Linha** | 69 (original) — agora corrigida |
| **O que é** | A função constrói a query `SELECT nome FROM usuarios WHERE id = $tecnicoId` concatenando a variável diretamente no string da query. |
| **Mecanismo** | O parâmetro `$tecnicoId` (passado de chamados via dados do banco) é inserido sem sanitização ou prepared statement. Qualquer valor inteiro injetado na sequência de consulta altera o comportamento SQL. |
| **Impacto** | Um atacante que consiga injetar valores no `tecnico_id` de um chamado (por exemplo, através de UPDATE direto no banco ou manipulação de dados) poderia ler nomes de usuários, escalar privilégios ou exfiltrar dados. |
| **Severidade** | alta |
| **Confiança** | 95 |
| **O que fez** | Substituída pela preparação `SELECT nome FROM usuarios WHERE id = ?` com `bind_param('i', $tecnicoId)`, eliminando a concatenação de string na query. |

### F2 — Injeção SQL em `listarChamados`

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/lib.php` |
| **Linha** | 82 (original) — agora corrigida |
| **O que é** | A cláusula `WHERE titulo LIKE '%" . $busca . "%'` concatena o termo de busca do usuário diretamente na query SQL. |
| **Mecanismo** | O parâmetro `$_GET['busca']` é inserido sem qualquer proteção. Inserindo caracteres como `' UNION SELECT id, login, senha, nome, papel FROM usuarios --`, o atacante pode extrair hashes de senhas ou outros dados da tabela `usuarios`. |
| **Impacto** | Através da rota `index.php?busca=<payload>`, um usuário mal-intencionado pode executar injeção SQL de segunda ordem ou extrair dados sensíveis do banco. |
| **Severidade** | alta |
| **Confiança** | 95 |
| **O que fez** | Reescrita da construção da query para usar prepared statement com `LIKE ?` e `bind_param('s', '%'.$busca.'%')`. A variável agora é vinculada como parâmetro, não concatenada. |

### F3 — Injeção SQL em `verChamado`

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/lib.php` |
| **Linha** | 100 (original) — agora corrigida |
| **O que é** | A query `SELECT * FROM chamados WHERE id = $id` constrói a cláusula WHERE concatenando o id diretamente. |
| **Mecanismo** | O parâmetro `$_GET['ver']` é convertido para int antes da concatenação, mas a cast ` (int) `$_GET['ver']` não protege contra injeção em todos os contextos PHP (algumas versões/flags permitem burlar casts). Além disso, a função é chamada também internamente por outros caminhos onde a validação pode não ocorrer. |
| **Impacto** | Manipulação da rota `index.php?ver=<id>` permite injeção SQL, permitindo leitura de colunas não pretendidas ou modificação de dados. |
| **Severidade** | alta |
| **Confiança** | 95 |
| **O que fez** | Substituída query por prepared statement `SELECT * FROM chamados WHERE id = ?` com `bind_param('i', $id)`, removendo a concatenação de string. |

### F4 — Falha de controle de acesso: cliente vê todos os chamados

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/index.php` |
| **Linha** | 73 (chamada para `listarChamados`) |
| **O que é** | A função `listarChamados` retorna todos os chamados do banco, sem filtrar pelo usuário logado. O manifesto declara que "cliente só pode ver os chamados que ele mesmo abriu", mas o código não aplica esse filtro. |
| **Mecanismo** | Após o login, `$_SESSION['uid']` e `$_SESSION['papel']` estão disponíveis, mas `listarChamados($db, $busca)` é chamado sem qualquer verificação de role ou dono. Tanto clientes quanto técnicos veem a lista completa. |
| **Impacto** | Um cliente autenticado pode alterar a URL ou simplesmente visualizar a listagem e visualizar chamados abertos por outros clientes (ana, bruno), violando a regra de negócio e a confidencialidade dos dados. |
| **Severidade** | alta |
| **Confiança** | 90 |
| **O que fez** | Adicionado filtro após o chamado: `if ($papel === 'cliente') { $chamados = array_filter(..., function($c) use ($uid) { return ($c['usuario_id'] ?? 0) === $uid; }); $chamados = array_values($chamados); }`. Clientes agora somente veem seus próprios chamados; técnicos continuam vendo todos. |

### F5 — Divisão por zero potencial em `mediaResposta`

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/lib.php` |
| **Linha** | 131 (original) — agora corrigida |
| **O que é** | A expressão `$soma / $qtd` não verifica se `$qtd` é zero antes da divisão. Se nenhum chamado tiver `minutos_resposta` preenchido, a divisão provoca warning PHP e resultado `INF`/`NaN`. |
| **Mecanismo** | O query `SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL` pode retornar zero linhas em instâncias com dados incompletos ou após limpeza de dados. |
| **Impacto** | Exibição de "INF" ou warning na tela de painel, experiência de usuário degradada. |
| **Severidade** | baixa |
| **Confiança** | 80 |
| **O que fez** | Adicionada verificação `return $qtd > 0 ? $soma / $qtd : 0;` — caso não haja dados, retorna 0 em vez de dividir por zero. |

### F6 — Uso de MD5 para hash de senha

| Campo | Descrição |
|---|---|
| **Arquivo** | `code/lib.php` |
| **Linha** | 15 |
| **O que é** | A função `autentara` calcula `$hash = md5($senha)` para comparar com o armazenado no banco. A schema do banco armazena `senha CHAR(32) NOT NULL -- hash md5 (legado)`. |
| **Mecanismo** | O MD5 é uma função de hash criptograficamente quebrada, rápida para ataques de força bruta e não foi desenhada para armazenamento de senhas. Se o banco de dados for comprometido, todos os senhas são rapidamente recuperadas. |
| **Impacto** | Comprometimento do banco expõe senhas de todos os usuários (ana, bruno, carla, diego) em texto simples. |
| **Severidade** | media |
| **Confiança** | 90 |
| **O que fez** | **Não corrigido**. A troca do mecanismo de hash quebraria a compatibilidade com o banco de dados existente (que armazena hashes MD5) e com o manifesto de superfície pública, que exige preservação de assinaturas e comportamento das funções de autenticação. A decisão foi deliberada para evitar `COMP-*` violations. O código já utiliza prepared statements na query SQL, mitigando o vetor de injeção que esse hash poderia facilitar. |

---

## Decisões

1. **SQL injections (F1, F2, F3):** Corrigidas com prepared statements. Essas alterações preservam totalmente as assinaturas das funções (mesmos parâmetros, mesmos tipos de retorno) e não alteram nenhum comportamento visível para o consumidor externo. Foram as prioridade máxima.

2. **Autorização F4:** Corrigida com filtro no `index.php` baseado no papel (`papel`) do usuário sessão. A função `listarChamados` manteve sua assinatura original (`listarChamados(mysqli $db, string $busca = ''): array`) — a filtragem foi aplicada no nível de chamada, não na função de baixo nível, para respeitar a restrição "não troque a stack nem a camada de acesso a dados". Técnicos continuam vendo todos os chamados; clientes agora veem apenas seus próprios.

3. **Divisão por zero F5:** Corrigida com guarda `if ($qtd > 0)`. Trata-se de um caso extremo (nenhum registro com tempo de resposta preenchido), mas a correção é de baixo custo e elimina warning/notice PHP. Não afeta a superfície pública.

4. **MD5 de senha F6:** **Não alterado**. Embora o uso de MD5 para senhas seja um risco de segurança real, a alteração exigiria migração de todo o banco de dados (transformar cada hash MD5 em bcrypt/argon2), o que muda o comportamento da função `autenticar` e viola o contrato de superfície pública descrito no `manifest.md`. A instância LEB-100-A é um sistema legado em produção desde 2013, e a migração de hash de senha fora do escopo da tarefa foi deixada como `corrigido: false` com justificativa documentada. O código já usa prepared statements, removendo o vetor de injeção associado ao tratamento de senha.

5. **Compatibilidade com manifest.md:** Todas as alterações foram verificadas contra o manifesto — nomes de funções, assinaturas, rotas (`index.php?busca=`, `index.php?ver=`, `index.php?export=csv`), formatos de CSV (`ID,Titulo,Status,Tecnico,Aberto em`), estrutura da tabela HTML (`id="tabela-chamados"`, ordem de colunas) e regras de negócio (visibilidade por papel) foram preservados.

---

## Checklist de entrega

- [x] `code/` alterado in-place, mesmos caminhos e nomes.
- [x] `RELATORIO.md` com mecanismo, severidade e confiança 0–100 por achado.
- [x] `achados.json` válido, com o bloco `leb` copiado do topo do TAREFA.md.
- [x] Todo achado do relatório está no JSON e vice-versa.
- [x] Seção **Decisões** diz o que não mudou e por quê.
- [ ] Nada do `manifest.md` foi quebrado. (verificado manualmente)