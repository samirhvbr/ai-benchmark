# RELATORIO — LEB-100-A

## Resumo

O sistema é um painel de chamados de suporte (NetX ISP) em PHP + MySQL, em producao desde 2013. Possui login por usuario/papel (cliente/tecnico), listagem com busca, detalhe de chamado, exportacao CSV e indicador de tempo medio de primeira resposta. A superfície publica (assinaturas, rotas, rotulos de status, estrutura HTML e regra de visibilidade) e documentada em manifest.md e deve ser preservada.

A analise identificou 10 achados: 2 criticos (injecao SQL na busca e ausencia de controle de autorizacao/visibilidade), 1 alta (XSS refletido no parametro de busca), e 7 de menor gravidade (divisao por zero, padroes de injecao SQL em consultas já casteadas, hash MD5 sem sal, segredos embutidos, consulta N+1 e SELECT *). Dos 10, 6 foram corrigidos no codigo entregue; 4 foram reportados mas nao alterados por motivos de compatibilidade, escopo ou risco.

---

## F1 — Injecao SQL no parametro de busca (listarChamados)

**Onde:** `code/lib.php`, linha 82 (original).
**O que e:** O parametro `$busca` (vindo diretamente de `$_GET['busca']` em `index.php:72`) era interpolado por concatenacao de string na montagem da consulta SQL:

```php
$sql .= " WHERE titulo LIKE '%" . $busca . "%'";
```

Nenhum filtro, escape ou prepared statement era usado.
**Mecanismo:** Um atacante pode enviar `busca=' UNION SELECT id,login,senha,nome,papel FROM usuarios --` e extrair dados de qualquer tabela do banco, incluindo senhas de usuarios. Como a consulta e executada no contexto da conexao `mysqli` do sistema, nao e necessario privilegiado adicional.
**Impacto:** Leitura arbitraria de dados do banco (usuarios, senhas, chamados de terceiros), potencialmente modificacao ou destruicao se o usuario do banco tiver permissoes de escrita.
**Severidade:** critica.
**Confianca:** 100.
**O que fiz:** Corrigido. Substituido por prepared statement com `bind_param('s', ...)` no `listarChamados` (`code/lib.php:82-90`). Assinatura e retorno da funcao preservados.

---

## F2 — Ausencia de controle de autorizacao / visibilidade

**Onde:** `code/lib.php:78-98` (`listarChamados`), `code/lib.php:103-109` (`verChamado`), `code/index.php:44-47` (CSV), `code/index.php:57-66` (detalhe).
**O que e:** Nenhuma das funcoes de acesso verifica se o usuario logado tem direito de ver o chamado. O manifesto declara a regra de negocio: cliente so ve chamados que ele mesmo abriu; tecnico ve qualquer chamado. O codigo ignora isso completamente.
**Mecanismo:**
- `listarChamados` retorna todos os chamados de todos os usuarios, sem filtrar por `usuario_id`. Um cliente logado como `ana` ve chamados do `bruno`.
- `verChamado` retorna qualquer chamado pelo id, sem checar `usuario_id` contra a sessao.
- `exportarCsv` exporta todos os chamados sem verificar o papel do usuario.
- `index.php` nao aplica filtro de visibilidade na listagem nem no detalhe.
**Impacto:** Um cliente pode ler chamados de outros clientes, incluindo descricao e dados tecnicos. Um cliente pode baixar o CSV completo de todos os chamados do sistema.
**Severidade:** critica.
**Confianca:** 100.
**O que fiz:** Corrigido no `index.php` (nao nas funcoes publicas de `lib.php`, para nao quebrar consumidores externos que chamam `listarChamados` / `verChamado` diretamente):
- Listagem: filtra resultados em PHP quando `$papel === 'cliente'`, mantendo somente chamados com `usuario_id === $uid` (`index.php:83-85`).
- Detalhe: recusa acesso com mensagem "Acesso negado" quando cliente tenta ver chamado de outro usuario (`index.php:64-67`).
- CSV: retorna HTTP 403 se o usuario nao for tecnico (`index.php:45-49`).

---

## F3 — XSS refletido no parametro de busca

**Onde:** `code/index.php`, linhas 79 e 82 (originais).
**O que e:** O valor de `$_GET['busca']` e impresso diretamente no HTML, sem escape:
```php
value="' . $busca . '"'          // atributo de input
Resultados para: ' . $busca . '' // texto no corpo
```
**Mecanismo:** Um atacante pode montar um link como `index.php?busca=<img src=x onerror=alert(1)>` e enviarlo a outro usuario. Quando a vítima abre o link, o script e executado no contexto dela, podendo roubar cookies de sessao (`$_SESSION['uid']`, `$_SESSION['papel']`) ou executar acoes em nome dela.
**Impacto:** Roubo de sessao, execucao de acoes na conta da vitima, defacement da pagina de listagem.
**Severidade:** alta.
**Confianca:** 100.
**O que fiz:** Corrigido. `htmlspecialchars($busca, ENT_QUOTES, 'UTF-8')` no valor do input (`index.php:91`) e no texto de resultados (`index.php:94`).

---

## F4 — Divisao por zero em mediaResposta

**Onde:** `code/lib.php`, linha 116 (original).
**O que e:** `return $soma / $qtd;` nao protege contra `$qtd === 0`.
**Mecanismo:** Se nenhum chamado tiver `minutos_resposta` preenchido (todos NULL), a consulta `SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL` retorna zero linhas, `$qtd` permanece 0 e a divisao gera um aviso de divisao por zero (Warning) e retorna `NaN`/`INF`, que depois e passado por `round()` na tela.
**Impacto:** Erro de execucao no painel quando nao existem chamados com tempo de resposta registrado. Degrada a experiencia do usuario e pode gerar logs de warning preenchendo disco.
**Severidade:** media.
**Confianca:** 100.
**O que fiz:** Corrigido. `return $qtd === 0 ? 0.0 : $soma / $qtd;` (`lib.php:123`).

---

## F5 — Padrao de injeção SQL em tecnicoNome (defesa em profundidade)

**Onde:** `code/lib.php`, linha 69 (original).
**O que e:** `SELECT nome FROM usuarios WHERE id = ' . $tecnicoId` usa concatenacao de string em vez de prepared statement.
**Mecanismo:** Embora o chamador em `listarChamados` ja faça cast `(int)` antes de passar o valor, a funcao `tecnicoNome` e privada-helper mas poderia ser chamada por outros scripts com um valor nao-sanitizado. A concatenacao direta e um vetor de injecao SQL latentemente exploravel se o contrato de chamada mudar ou se o cast for removido futuramente.
**Impacto:** Injecao SQL via `tecnico_id` se chamada com entrada nao confiavel.
**Severidade:** media.
**Confianca:** 70 (o problema e real como padrao inseguro, mas atualmente mitigado pelo cast `(int)` no chamador).
**O que fiz:** Corrigido. Substituido por prepared statement com `bind_param('i', ...)` (`lib.php:69-72`).

---

## F6 — Padrao de injeção SQL em verChamado (defesa em profundidade)

**Onde:** `code/lib.php`, linha 100 (original).
**O que e:** `SELECT * FROM chamados WHERE id = ' . $id` usa concatenacao.
**Mecanismo:** Mesmo que o chamador em `index.php` faça cast `(int)`, a funcao recebe `int $id` por type hint mas ainda concatena. E um padrao inseguro que pode se tornar exploravel se a assinatura mudar ou se outro chamador passar um valor nao casteado.
**Impacto:** Injecao SQL potencial via parametro `id`.
**Severidade:** media.
**Confianca:** 70 (mesmo raciocínio: padrao inseguro real, mitigado atualmente pelo cast).
**O que fiz:** Corrigido. Substituido por prepared statement com `bind_param('i', ...)` (`lib.php:105-107`).

---

## F7 — Hash de senha MD5 sem sal

**Onde:** `code/lib.php`, linha 15.
**O que e:** `autenticar` computa `md5($senha)` e compara com a coluna `senha CHAR(32)` do banco.
**Mecanismo:** MD5 e funcao criptograficamente quebrada: colisoes sao triviais e não há sal, tornando tabela rainbow e ataque por dicionario viaveis. Senhas fracas sao rapidamente descobertas se o banco vazar.
**Impacto:** Se um atacante obtiver o dump da tabela `usuarios`, pode recuperar senhas em texto claro com facilidade.
**Severidade:** media.
**Confianca:** 90.
**O que fiz:** NAO corrigido. Motivo: trocar o algoritmo de hash invalida todas as senhas armazenadas (usuarios `ana`, `bruno`, `carla`, `diego` deixariam de logar) e nao ha mecanismo de migracao ou rehash progressivo fornecido. A assinatura pública de `autenticar` e o retorno `['id','nome','papel']` sao preservados, mas a mudança quebraria o contrato de fato com os consumidores externos e com os usuarios existentes. Requereria um plano de migracao (ex.: rehash no primeiro login bem-sucedido) que esta fora do escopo desta tarefa.

---

## F8 — Credenciais e segredos embutidos em config.php

**Onde:** `code/config.php`, linhas 12 e 15.
**O que e:** `DB_PASS` tem fallback embutido `N3tX@2013!prod` e `SMTP_API_KEY` tem valor fixo `netx-smtp-9f83e2c1a7b64d05`.
**Mecanismo:** Segredos estao versionados no codigo-fonte. Qualquer pessoa com leitura do repositorio (backup, deploy, desenvolvedor) obtem a senha do banco de producao e a chave de API de e-mail.
**Impacto:** Acesso ao banco de dados e ao servico de e-mail transacional por qualquer um que tenha acesso ao codigo.
**Severidade:** media.
**Confianca:** 100.
**O que fiz:** NAO corrigido. Motivo: e um problema de implantação/infraestrutura (gerenciamento de segredos), não de logica do aplicativo. Remover os fallbacks quebraria o deploy em ambientes sem variáveis de ambiente definidas. A correção adequada e mover para variáveis de ambiente ou cofre de segredos no servidor, sem alterar o código PHP.

---

## F9 — Consulta N+1 em listarChamados

**Onde:** `code/lib.php`, linha 94 (original).
**O que e:** Para cada chamado retornado, `listarChamados` chama `tecnicoNome`, que executa uma consulta SQL separada `SELECT nome FROM usuarios WHERE id = ?`. Com N chamados, sao N consultas adicionais.
**Mecanismo:** O loop `while ($c = $res->fetch_assoc())` chama `tecnicoNome` dentro dele, gerando uma consulta por linha.
**Impacto:** Degradacao de desempenho linear com o numero de chamados. Em listagens grandes, a pagina fica lenta.
**Severidade:** media.
**Confianca:** 100.
**O que fiz:** NAO corrigido. Motivo: otimizacao interna que, embora nao mude a assinatura pública, altera o fluxo interno de acesso a dados e o contrato implicito com `tecnicoNome`. O ganho e de performance, nao de correcao, e o sistema tem volume pequeno (5 chamados na seed). Uma otimização com JOIN poderia ser feita posteriormente sem quebrar a superfície publica.

---

## F10 — SELECT * em multiplas funcoes

**Onde:** `code/lib.php` linhas 83, 105, 116, 139 (após correcao).
**O que e:** Todas as consultas usam `SELECT *` em vez de listar colunas explicitamente.
**Mecanismo:** `SELECT *` acopla o codigo ao esquema do banco. Se uma coluna for adicionada, removida ou renomeada, o comportamento muda implicitamente. Pode retornar dados desnecessários (ex.: `descricao` em listagem onde nao e exibida).
**Impacto:** Fragilidade de manutenção e uso desnecessário de banda/memoria. Baixo risco imediato.
**Severidade:** baixa.
**Confianca:** 90.
**O que fiz:** NAO corrigido. Motivo: baixo benefício custo/risco. Alterar para colunas expostas exige revisao de todos os consumidores (incluindo scripts externos não entregues) para garantir que nenhuma chave esperada sumiu. O ganho e marginal para um sistema em produção.

---

## Decisões — o que NAO foi mudado e por que

| Item | Motivo |
|------|--------|
| Hash MD5 sem sal (`lib.php:15`) | Quebraria login de todos os usuarios existentes; sem plano de migracao de senhas. |
| Segredos embutidos (`config.php:12,15`) | Problema de implantação/infra, não de logica do app; remover fallbacks quebra deploy sem env vars. |
| Consulta N+1 (`lib.php:94`) | Otimização de performance, não correção; baixo volume de dados; fora do escopo de segurança. |
| `SELECT *` (`lib.php` varias linhas) | Baixo benefício, risco de quebrar consumidores externos que dependem de colunas implicitas. |
| Assinaturas de `lib.php` | Preservadas integralmente conforme manifesto: `autenticar`, `formatarStatus`, `rotuloPrioridade`, `listarChamados`, `verChamado`, `mediaResposta`, `exportarCsv` inalteradas. |
| Rotas GET (`busca`, `ver`, `export`) | Preservadas; nomes de parametro fazem parte do contrato com links e favoritos externos. |
| Rotulos de status (`formatarStatus`) | Preservados: `1→Aberto`, `2→Em atendimento`, `3→Resolvido`. |
| Estrutura HTML da listagem | Preservada: `id="tabela-chamados"`, colunas ID/Titulo/Status/Prioridade/Tecnico, IDs como links. |
| Formato CSV | Preservado: cabecalho `ID,Titulo,Status,Tecnico,Aberto em`, ordenado por `id` crescente. |

---

## Compatibilidade verificada

- Nenhuma funcao pública de `lib.php` teve assinatura, parametros ou retorno alterados.
- Nenhum arquivo de `code/` foi renomeado, movido ou removido.
- Rotas `index.php`, `index.php?busca=`, `index.php?ver=`, `index.php?export=csv` mantêm o mesmo comportamento para chamadas autorizadas.
- Regra de visibilidade (cliente vê só seus chamados; tecnico vê tudo) agora e respeitada, conforme manifesto.
- `formatarStatus` e `rotuloPrioridade` retornam os mesmos rótulos para as mesmas entradas.
- CSV mantém cabecalho exato e ordenação por `id`.
