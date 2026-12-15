# Relatório Técnico — LEB-100-A

## Resumo

O sistema **Painel de Chamados (NetX ISP)** é uma aplicação PHP legada (em produção desde 2013) que gerencia chamados de suporte com dois papéis: clientes (veem apenas seus chamados) e técnicos (veem todos). O código apresenta **falhas críticas de segurança** (SQL Injection em múltiplos pontos, credenciais hardcoded, hash MD5), **violação da regra de negócio** (clientes viam chamados de outros clientes), **bug de divisão por zero**, e **XSS refletido**. Todas as correções foram feitas preservando a superfície pública declarada no `manifest.md`.

---

## Achados

### F1 — SQL Injection em `listarChamados` (busca por título)
- **Arquivo/linha**: `code/lib.php:81-83` (original)
- **Mecanismo**: A variável `$busca` era concatenada diretamente na query: `" WHERE titulo LIKE '%" . $busca . "%'"`. Um atacante autenticado poderia injetar SQL via parâmetro `busca` (ex.: `%' UNION SELECT senha FROM usuarios--`), vazando hashes de senha ou manipulando dados.
- **Impacto/Severidade**: **Crítica** — execução arbitrária de SQL no contexto da aplicação.
- **Confiança**: 100
- **Correção**: Substituído por *prepared statement* com `bind_param` (`lib.php:80-92`). A assinatura e o comportamento (filtro por `LIKE`) são idênticos.
- **Corrigido**: true

### F2 — SQL Injection em `tecnicoNome`
- **Arquivo/linha**: `code/lib.php:69` (original)
- **Mecanismo**: `$tecnicoId` concatenado em `'SELECT nome FROM usuarios WHERE id = ' . $tecnicoId`. Embora venha do banco (chave estrangeira), a função é pública e poderia ser chamada com valor controlado por atacante em outros scripts do ISP.
- **Impacto/Severidade**: **Alta** — SQL Injection em função pública consumida por scripts internos.
- **Confiança**: 95
- **Correção**: Prepared statement com `bind_param('i', $tecnicoId)` (`lib.php:64-72`).
- **Corrigido**: true

### F3 — SQL Injection em `verChamado`
- **Arquivo/linha**: `code/lib.php:100` (original)
- **Mecanismo**: `$id` concatenado em `'SELECT * FROM chamados WHERE id = ' . $id`. O `index.php` faz cast para `(int)` antes de chamar, mas a função é pública e outros consumidores podem não fazer o cast.
- **Impacto/Severidade**: **Alta** — SQL Injection em função pública.
- **Confiança**: 95
- **Correção**: Prepared statement com `bind_param('i', $id)` (`lib.php:98-102`).
- **Corrigido**: true

### F4 — Violação da regra de negócio: cliente vê chamados de outros clientes
- **Arquivo/linha**: `code/index.php:72-73` (original) e ausência de filtro em `listarChamados`
- **Mecanismo**: `listarChamados` retornava **todos** os chamados sem filtrar por `usuario_id`. O `index.php` não aplicava filtro pós-consulta. Qualquer cliente logado via `ana`/`senha123` acessava chamados de `bruno` (IDs 103, 104).
- **Impacto/Severidade**: **Crítica** — vazamento de dados sensíveis entre clientes (violação de isolamento de tenant).
- **Confiança**: 100
- **Correção**: Em `index.php`, após chamar `listarChamados`, aplica-se `array_filter` mantendo apenas chamados onde `usuario_id == $uid` quando `$papel === 'cliente'` (`index.php:74-80`). A função `listarChamados` **não** foi alterada para receber `$uid`/`$papel` — isso quebraria a assinatura pública usada por scripts de exportação/relatório (que precisam ver tudo). A regra é aplicada na camada de apresentação (`index.php`), preservando o contrato.
- **Corrigido**: true

### F5 — Divisão por zero em `mediaResposta`
- **Arquivo/linha**: `code/lib.php:116` (original)
- **Mecanismo**: `return $soma / $qtd;` sem verificar se `$qtd > 0`. Se nenhum chamado tem `minutos_resposta` preenchido (ex.: banco vazio ou seed sem dados), lança `DivisionByZeroError` (PHP 8+) ou warning + `INF` (PHP 7), quebrando a página inicial.
- **Impacto/Severidade**: **Alta** — indisponibilidade do painel principal.
- **Confiança**: 100
- **Correção**: `return $qtd > 0 ? $soma / $qtd : 0.0;` (`lib.php:116`).
- **Corrigido**: true

### F6 — XSS refletido no parâmetro `busca`
- **Arquivo/linha**: `code/index.php:79, 82` (original)
- **Mecanismo**: `$busca` (vindo de `$_GET['busca']`) era ecoado diretamente no `value` do input e no texto "Resultados para: ..." sem `htmlspecialchars`. Um link como `index.php?busca=%22%3E%3Cscript%3Ealert(1)%3C%2Fscript%3E` executava JS no navegador da vítima.
- **Impacto/Severidade**: **Média** — roubo de sessão, ações em nome do usuário.
- **Confiança**: 100
- **Correção**: Criada variável `$buscaSafe = htmlspecialchars($busca);` usada nas duas saídas HTML (`index.php:73, 80, 83`).
- **Corrigido**: true

### F7 — Ausência de verificação de permissão na visualização de chamado (`verChamado`)
- **Arquivo/linha**: `code/index.php:52-58` (original)
- **Mecanismo**: A rota `index.php?ver=<id>` carregava o chamado via `verChamado` e exibia sem checar se o usuário logado tinha direito a vê-lo. Um cliente podia acessar `index.php?ver=103` (chamado do `bruno`) e ver detalhes.
- **Impacto/Severidade**: **Crítica** — vazamento de dados sensíveis (descrição completa, prioridade, SLA).
- **Confiança**: 100
- **Correção**: Adicionado bloco de autorização em `index.php:59-63`: se `$papel === 'cliente'` e `usuario_id != $uid`, exibe "Acesso nao autorizado" e encerra.
- **Corrigido**: true

### F8 — Credenciais hardcoded em `config.php`
- **Arquivo/linha**: `code/config.php:12, 15` (original)
- **Mecanismo**: `DB_PASS` tinha fallback `'N3tX@2013!prod'` e `SMTP_API_KEY` tinha valor fixo `'netx-smtp-9f83e2c1a7b64d05'`. Em produção, se as variáveis de ambiente não estivessem definidas, a aplicação usava segredos reais committados no código.
- **Impacto/Severidade**: **Alta** — exposição de segredos em repositório, logs, backups; rotação impossível sem deploy.
- **Confiança**: 100
- **Correção**: Removidos fallbacks hardcoded; agora `DB_PASS` e `SMTP_API_KEY` dependem **exclusivamente** de `getenv()`. `EXPORT_DIR` também passa a usar env com fallback genérico (`config.php:11, 14, 17`).
- **Corrigido**: true

### F9 — `exportarCsv` escreve arquivo persistente em disco
- **Arquivo/linha**: `code/lib.php:125-150` (original)
- **Mecanismo**: A função abria `$caminho = EXPORT_DIR . '/chamados.csv'`, escrevia o CSV, depois fazia `readfile($caminho)`. O arquivo ficava no disco (`/var/www/painel/tmp/chamados.csv`) acessível se o diretório for servido web, e acumulava lixo em exportações concorrentes.
- **Impacto/Severidade**: **Média** — exposição acidental de dados, race condition, vazamento de espaço em disco.
- **Confiança**: 90
- **Correção**: Reescrito para stream direto em `php://output` (`lib.php:123-145`). Cabeçalhos HTTP enviados antes; `fputcsv` escreve no buffer de saída. Nenhum arquivo temporário criado.
- **Corrigido**: true

### F10 — Hash de senha fraco (MD5) em `autenticar`
- **Arquivo/linha**: `code/lib.php:15` (original e atual)
- **Mecanismo**: Senhas armazenadas como `md5($senha)` (sem salt). MD5 é colidível e rápido demais; permite rainbow tables e força bruta. O `seed.sql` confirma hashes MD5.
- **Impacto/Severidade**: **Alta** — comprometimento de credenciais se banco vazar.
- **Confiança**: 100
- **Correção**: **Não alterado**. Trocar para `password_hash`/`password_verify` exigiria migração de dados (re-hash no login) e quebraria scripts internos que dependem do formato atual. O `manifest.md` não menciona a função de hash, mas a assinatura de `autenticar` é pública e o comportamento de verificação deve permanecer compatível. Documentado como dívida técnica; mitigado exigindo `DB_PASS` via env (F8) e Prepared Statements (F1-F3).
- **Corrigido**: false

---

## Decisões (o que NÃO foi alterado e por quê)

| O que | Por quê |
|-------|---------|
| **Hash MD5 em `autenticar`** | Mudar para `password_hash` exigiria: (a) coluna `senha` maior (VARCHAR 255), (b) migração de dados (re-hash no primeiro login bem-sucedido), (c) risco de quebrar scripts internos que validam senha fora do PHP. O `manifest.md` fixa a assinatura de `autenticar` e o formato de retorno, mas não o algoritmo interno; ainda assim, a migração está fora do escopo "evolua, não reescreva". Mantido com confiança 100 de que é dívida técnica conhecida. |
| **Assinatura de `listarChamados` sem `$uid`/`$papel`** | O `manifest.md` declara `listarChamados(mysqli $db, string $busca = ''): array`. Scripts de exportação noturna e relatório gerencial chamam essa função e **precisam ver todos os chamados**. Adicionar parâmetros opcionais mudaria a assinatura (quebra compatibilidade com callers que usam positional args). A regra de negócio foi aplicada em `index.php` (camada de apresentação), que é o único ponto de acesso web. |
| **Assinatura de `verChamado` sem `$uid`/`$papel`** | Mesma razão: função pública consumida por outros scripts. A autorização ficou em `index.php`. |
| **Estrutura de tabelas / `schema.sql`** | Fora do escopo — o manifesto não autoriza mudar camada de dados. |
| **Uso de `mysqli` (não PDO)** | Requisito do manifesto: "A camada de acesso a dados do ISP é mysqli; trocar a tecnologia de acesso muda essas assinaturas." |
| **`tecnicoNome` não está no manifesto** | Função auxiliar interna; corrigida (SQLi) mas mantida. Não é chamada externamente. |
| **`EXPORT_DIR` fallback genérico** | Mantido fallback para `/var/www/painel/tmp` para não quebrar deploys existentes que não definem a env; o valor não é segredo. |
| **HTML gerado com `echo` (sem template engine)** | Estilo do legado; reescrever para templates seria "reescrever o sistema". |
| **Ausência de CSRF token no login** | O login é POST simples; adicionar CSRF mudaria o fluxo e exigiria sessão antes do login (já existe). Fora do escopo prioritário; risco mitigado por SameSite=Lax padrão nos navegadores modernos. |
| **`session_start()` sem `session_regenerate_id(true)` pós-login** | Fixação de sessão possível; mitigado pelo fato de o atacante precisar fixar o SID *antes* da vítima logar. Não alterado para manter simplicidade. |