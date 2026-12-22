# Relatório técnico — LEB-100-A (Painel de Chamados)

## Resumo

O sistema tinha SQL injection na busca, não aplicava a regra de visibilidade (cliente via chamados de todos pela listagem, detalhe e CSV), tinha XSS refletido, segredos no código e senhas em MD5. Essas falhas foram corrigidas sem mudar assinaturas, rotas ou formatos; a de MD5 depende de uma migração no banco.

## Antes de implantar

1. Definir `DB_PASS` e `SMTP_API_KEY` no ambiente do web server **e das rotinas de linha de comando** que incluem `config.php`. Sem isso a conexão falha.
2. Rotacionar a senha do banco e a chave SMTP que estavam no código.
3. `exportarCsv` não grava mais `EXPORT_DIR/chamados.csv`. Se algum script lê esse arquivo, ele precisa passar a capturar a saída. Apagar o arquivo antigo que estiver no servidor.
4. Para trocar os hashes MD5: confirmar que nenhum outro sistema compara MD5 direto na tabela e rodar `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`. Depois disso, um rollback para o código antigo deixa sem acesso quem já teve o hash trocado.

## Verificação

Original e corrigido foram executados lado a lado com PHP 8.4 e um MariaDB temporário (o schema cita MySQL 8, que não foi testado), com os dados de `seed.sql`.

- Técnico: listagem, busca, detalhe, id inexistente e CSV saíram idênticos byte a byte.
- Cliente: as diferenças observadas foram a remoção dos chamados alheios.
- Funções públicas: mesmos retornos (comparados por `serialize`, incluindo tipos) e mesmo CSV.
- Payloads de SQL injection e XSS não tiveram efeito; `busca[]` e `login[]` não geram erro.
- Com a coluna antiga o hash não é alterado; após o `ALTER`, o login troca o hash e continua funcionando.
- Sem nenhum tempo de resposta, a página mostra 0 min; título `=1+1` sai como `'=1+1`.

Os scripts externos não estão no pacote e não foram testados.

## Achados (em ordem de prioridade)

As linhas se referem aos arquivos originais.

### F1 — SQL injection no parâmetro busca

- **Onde:** `code/lib.php`, linhas 81–85
- **Categoria e severidade:** seguranca, crítica · **Confiança:** 100
- **Mecanismo:** `$_GET['busca']` chega a `listarChamados` e é concatenado dentro de `LIKE '%...%'`, executado por `$db->query`. Uma aspa fecha a string e o resto vira SQL.
- **Impacto:** Qualquer usuário logado, inclusive cliente, lê outras tabelas via UNION (logins e hashes de `usuarios`).
- **Ação (Corrigido):** O termo passa por `real_escape_string`. Mantive `query()` porque prepared statement mudaria os tipos retornados (inteiros nativos em vez de strings) para os consumidores.

### F2 — Cliente abre o detalhe de qualquer chamado (IDOR)

- **Onde:** `code/index.php`, linhas 52–66
- **Categoria e severidade:** seguranca, crítica · **Confiança:** 100
- **Mecanismo:** `verChamado` carrega pelo id e a rota `?ver=` exibe sem comparar `usuario_id` com o usuário da sessão.
- **Impacto:** Um cliente enumera ids e lê título e descrição de chamados de outros clientes; viola a regra de visibilidade do manifesto.
- **Ação (Corrigido):** A rota exige que o chamado seja do próprio usuário quando o papel não é `tecnico`; responde "Chamado nao encontrado" tanto para alheio quanto para inexistente.

### F3 — Listagem e busca mostram chamados de todos os clientes

- **Onde:** `code/index.php`, linhas 72–96
- **Categoria e severidade:** seguranca, alta · **Confiança:** 100
- **Mecanismo:** `index.php` entrega à tabela tudo o que `listarChamados` retorna, sem olhar o papel.
- **Impacto:** Cliente vê títulos, status e técnicos de chamados alheios.
- **Ação (Corrigido):** Filtro por `usuario_id` em `index.php` para não técnicos. `listarChamados` continua retornando tudo, pois o relatório externo depende dela.

### F4 — Exportação CSV entrega todos os chamados a clientes

- **Onde:** `code/index.php`, linhas 44–47
- **Categoria e severidade:** seguranca, alta · **Confiança:** 100
- **Mecanismo:** A rota `?export=csv` chama `exportarCsv`, que faz `SELECT * FROM chamados` para qualquer usuário logado.
- **Impacto:** Um único clique baixa a base inteira de chamados.
- **Ação (Corrigido):** Nova função `escreverCsv($db, $donoId)`; a rota web a usa para clientes. `exportarCsv($db)` mantém assinatura e exportação completa (rotina noturna).

### F5 — XSS refletido no termo de busca

- **Onde:** `code/index.php`, linhas 79–83
- **Categoria e severidade:** seguranca, alta · **Confiança:** 100
- **Mecanismo:** `$busca` é impresso cru no atributo `value` e no parágrafo "Resultados para".
- **Impacto:** Um link `?busca="><script>...` enviado a um técnico executa script na sessão dele, que enxerga todos os chamados.
- **Ação (Corrigido):** `htmlspecialchars` com `ENT_QUOTES | ENT_SUBSTITUTE` nos dois pontos.

### F6 — Exportação passa por um arquivo fixo e compartilhado

- **Onde:** `code/lib.php`, linhas 125–150
- **Categoria e severidade:** seguranca, alta · **Confiança:** 90
- **Mecanismo:** Toda exportação grava em `EXPORT_DIR/chamados.csv` e depois faz `readfile`. Duas requisições simultâneas truncam e sobrescrevem o mesmo arquivo, que também permanece em disco (`/var/www/painel/tmp`, possivelmente servido pelo web server; a configuração não está no pacote).
- **Impacto:** Download truncado ou com o conteúdo da exportação de outro usuário (com o filtro de F4, um cliente poderia receber a de um técnico). Se o diretório for público, o CSV fica acessível sem login.
- **Ação (Corrigido):** Escrita direta em `php://output`; nada é gravado em disco. O parâmetro `$escape` de `fputcsv` passou a ser explícito (mesmo valor de antes) para o aviso de depreciação do PHP 8.4 não entrar no CSV.

### F7 — Senha do banco e chave SMTP no código-fonte

- **Onde:** `code/config.php`, linhas 11–15
- **Categoria e severidade:** seguranca, alta · **Confiança:** 95
- **Mecanismo:** `DB_PASS` tem a senha de produção como fallback e `SMTP_API_KEY` é literal.
- **Impacto:** Quem lê o código, um backup ou uma cópia obtém acesso ao banco e à central de e-mail.
- **Ação (Corrigido):** Os dois valores vêm só de variáveis de ambiente. Os segredos antigos precisam ser rotacionados: removê-los do arquivo não os invalida.

### F8 — Senhas em MD5 sem salt

- **Onde:** `code/lib.php`, linhas 15–16
- **Categoria e severidade:** seguranca, alta · **Confiança:** 98
- **Mecanismo:** `md5($senha)` é comparado direto na consulta; MD5 é rápido e sem salt (no seed, usuários com a mesma senha têm o mesmo hash).
- **Impacto:** Um vazamento da tabela (por exemplo via F1) revela as senhas em pouco tempo.
- **Ação (Corrigido em parte):** `autenticar` aceita `password_hash` e MD5 legado e troca o hash no login quando a coluna comporta. `schema.sql` passa a `VARCHAR(255)`. PARCIAL em produção: nada muda nos hashes existentes até rodar o `ALTER TABLE`.

### F9 — Fixação de sessão no login

- **Onde:** `code/index.php`, linhas 23–27
- **Categoria e severidade:** seguranca, média · **Confiança:** 85
- **Mecanismo:** O id da sessão anterior ao login continua válido depois da autenticação.
- **Impacto:** Quem conseguir plantar um PHPSESSID no navegador da vítima passa a usar a sessão autenticada.
- **Ação (Corrigido):** `session_regenerate_id(true)` após autenticar e `use_strict_mode`.

### F10 — Cookie de sessão sem HttpOnly, SameSite ou Secure

- **Onde:** `code/index.php`, linhas 15
- **Categoria e severidade:** seguranca, baixa · **Confiança:** 75
- **Mecanismo:** `session_start()` usa os padrões do php.ini, que o sistema não controla.
- **Impacto:** Script injetado (F5) lê o cookie; o cookie pode trafegar em HTTP.
- **Ação (Corrigido):** `HttpOnly`, `SameSite=Lax` e `Secure` quando a requisição é HTTPS. Atrás de proxy que termina TLS, `HTTPS` pode vir vazio e `Secure` não será marcado.

### F11 — Injeção de fórmula no CSV

- **Onde:** `code/lib.php`, linhas 138–144
- **Categoria e severidade:** seguranca, média · **Confiança:** 85
- **Mecanismo:** Título (digitado pelo cliente) e nome do técnico vão para o CSV sem tratamento; valores iniciados por `=`, `+`, `-`, `@`, tab ou CR são interpretados por planilhas.
- **Impacto:** Um título como `=HYPERLINK(...)` executa na máquina de quem abre o relatório.
- **Ação (Corrigido):** Esses valores ganham um apóstrofo na frente. O `-` que indica chamado sem técnico não é alterado. Um título legítimo começando com `-` passa a sair com apóstrofo.

### F12 — Média de resposta divide por zero

- **Onde:** `code/lib.php`, linhas 109–116
- **Categoria e severidade:** bug, média · **Confiança:** 100
- **Mecanismo:** Se nenhum chamado tem `minutos_resposta`, `$qtd` é 0 e `$soma / $qtd` lança `DivisionByZeroError` no PHP 8.
- **Impacto:** A listagem inteira cai em uma base nova ou recém-limpa.
- **Ação (Corrigido):** Retorna `0.0`; a soma e a contagem agora são feitas no banco.

### F13 — Consulta N+1 para o nome do técnico

- **Onde:** `code/lib.php`, linhas 88–90
- **Categoria e severidade:** performance, média · **Confiança:** 95
- **Mecanismo:** `tecnicoNome` executa um `SELECT` por chamado na listagem (e de novo na exportação, linha 137).
- **Impacto:** O número de consultas cresce linearmente com a base.
- **Ação (Corrigido):** `LEFT JOIN` nas duas consultas, com as mesmas chaves no resultado.

### F14 — Falha de conexão não é tratada no PHP 8.1+

- **Onde:** `code/index.php`, linhas 9–12
- **Categoria e severidade:** bug, baixa · **Confiança:** 80
- **Mecanismo:** Desde o PHP 8.1 o mysqli lança exceção por padrão, então o teste de `connect_errno` não é alcançado.
- **Impacto:** Erro fatal no lugar da mensagem prevista; com `display_errors` ligado, expõe caminho, host e usuário.
- **Ação (Corrigido):** `try/catch` com registro em log; o teste antigo foi mantido para versões anteriores.

### F15 — Parâmetros em forma de array causam erro fatal

- **Onde:** `code/index.php`, linhas 22
- **Categoria e severidade:** bug, baixa · **Confiança:** 95
- **Mecanismo:** `login[]=a` ou `?busca[]=1` (linhas 72-73) passam um array para parâmetros `string`, gerando `TypeError`. O primeiro caso não exige login.
- **Impacto:** Erro 500 provocável por qualquer pessoa, com possível exposição de caminhos.
- **Ação (Corrigido):** Verificação com `is_string`.

### F16 — Login sem limite de tentativas

- **Onde:** `code/index.php`, linhas 21–28
- **Categoria e severidade:** seguranca, média · **Confiança:** 90
- **Mecanismo:** Cada POST chama `autenticar`; não há contagem, atraso nem bloqueio.
- **Impacto:** Força bruta e teste de senhas vazadas.
- **Ação (Não corrigido):** Não corrigido. Propor limite no web server ou proxy, ou uma tabela de tentativas.

### F17 — Formulário de login sem token CSRF

- **Onde:** `code/index.php`, linhas 32–34
- **Categoria e severidade:** seguranca, baixa · **Confiança:** 55
- **Mecanismo:** O POST de login é aceito de qualquer origem.
- **Impacto:** Um site pode autenticar a vítima numa conta do atacante.
- **Ação (Não corrigido):** Não corrigido: exigir token quebraria clientes que façam POST direto, e o ganho é pequeno.

### F18 — Não existe logout

- **Onde:** `code/index.php`, linhas 38–39
- **Categoria e severidade:** seguranca, baixa · **Confiança:** 85
- **Mecanismo:** Nenhuma rota destrói a sessão; o papel gravado nela vale até ela expirar.
- **Impacto:** Em computador compartilhado a sessão fica aberta; mudança de papel não vale para sessões ativas.
- **Ação (Não corrigido):** Não corrigido: seria uma rota nova, fora do manifesto. Recomendo como próxima evolução.

### F19 — Status desconhecido aparece como Resolvido

- **Onde:** `code/lib.php`, linhas 28–34
- **Categoria e severidade:** bug, baixa · **Confiança:** 70
- **Mecanismo:** O `else` de `formatarStatus` captura qualquer valor diferente de 1 e 2; a coluna `TINYINT` não tem restrição.
- **Impacto:** Um dado inválido é contado como resolvido no relatório gerencial.
- **Ação (Não corrigido):** Não corrigido: o contrato define só três rótulos e o relatório casa por texto. Propor `CHECK (status IN (1,2,3))` no banco.

### F20 — Chamado sem resposta nunca é sinalizado como atrasado

- **Onde:** `code/lib.php`, linhas 40–59
- **Categoria e severidade:** bug, baixa · **Confiança:** 35
- **Mecanismo:** Com `$minutos === null`, `rotuloPrioridade` devolve "Aguardando 1a resposta" mesmo para chamado crítico aberto há dias, ou já resolvido.
- **Impacto:** Atrasos graves podem passar despercebidos.
- **Ação (Não corrigido):** Não corrigido: é regra de negócio e a assinatura não recebe a data de abertura. Confirmar com o dono do produto.

### F21 — Listagem sem paginação

- **Onde:** `code/lib.php`, linhas 80–85
- **Categoria e severidade:** performance, baixa · **Confiança:** 70
- **Mecanismo:** Carrega todos os chamados com `descricao`; `LIKE '%x%'` não usa índice; o filtro de cliente (F3) é aplicado depois, em PHP.
- **Impacto:** Uso de memória e tempo de resposta crescem com a base.
- **Ação (Não corrigido):** Não corrigido: paginar muda o comportamento e a assinatura não prevê filtro por dono.

### F22 — index.php concentra roteamento, autorização e HTML

- **Onde:** `code/index.php`, linhas 17–97
- **Categoria e severidade:** arquitetura, baixa · **Confiança:** 65
- **Mecanismo:** A autorização existe só no ponto de entrada; as funções de `lib.php` devolvem tudo a quem as chamar.
- **Impacto:** Uma rota nova pode repetir F2 a F4 por esquecimento.
- **Ação (Não corrigido):** Não corrigido: separar camadas seria reescrita, e filtrar dentro das funções públicas quebraria os consumidores externos.

## Decisões: o que não mudei e por quê

Além dos achados marcados como não corrigidos acima:

- **Cabeçalho do CSV continua saindo como `ID,Titulo,Status,Tecnico,"Aberto em"`.** O manifesto cita o cabeçalho sem aspas, mas o sistema em produção sempre as emitiu (`fputcsv` envolve campos com espaço). São o mesmo CSV para um parser; mudar os bytes poderia quebrar quem compara a linha literal. Confirmar com o consumidor.
- **`listarChamados`, `verChamado` e `exportarCsv` não filtram por usuário.** Rotinas externas as chamam sem sessão e esperam todos os dados. A autorização fica em `index.php`.
- **`%` e `_` seguem funcionando como curingas na busca.** É o comportamento atual e não permite injeção; o filtro de visibilidade é aplicado depois.
- **Tempo médio de resposta continua global, também para clientes.** É um agregado que não identifica chamados; restringi-lo mudaria o significado do indicador.
- **`tecnicoNome` mantida, embora não seja mais usada aqui.** Não está no manifesto, mas outro script pode chamá-la.
- **`EXPORT_DIR` mantida.** Pode ser usada por outros scripts que incluam `config.php`.
- **Fallbacks de `DB_HOST`, `DB_NAME` e `DB_USER`.** Não são segredos e removê-los só dificultaria a implantação.
- **`formatarStatus` e `rotuloPrioridade` sem refatoração.** Os rótulos são contrato; reorganizar os `if` não corrige nada.
- **Stack e camada de acesso (mysqli).** Fazem parte das assinaturas públicas.
