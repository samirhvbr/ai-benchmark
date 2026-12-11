# RELATORIO - LEB-100-A

## Resumo

O sistema apresentava falhas reais de seguranca no fluxo web (injeção SQL, controle de acesso e XSS), alem de problemas de performance e robustez. As correcoes foram feitas sem quebrar o manifesto: mantive assinaturas publicas em `lib.php`, rotas e parametros GET de `index.php`, estrutura HTML da listagem e formato/ordem do CSV.

## Achados

### F1 - Injeção SQL na busca de chamados

- **Onde esta:** `code/lib.php:82`.
- **Mecanismo:** `listarChamados` concatenava `busca` diretamente no SQL (`... LIKE '%" . $busca . "%'`). Como `busca` vem de `$_GET['busca']`, um atacante consegue injetar operadores SQL e alterar a consulta.
- **Impacto e severidade:** exposicao indevida de dados e violacao de integridade da consulta. **Severidade: alta**.
- **Confianca:** **98/100**.
- **O que fiz:** reescrevi a consulta com prepared statements e parametro para `LIKE`, eliminando concatenacao de entrada.

### F2 - Falha de autorizacao na regra de visibilidade (cliente via chamados de terceiros)

- **Onde esta:** `code/lib.php:80-132` e `code/lib.php:100` (listagem, detalhe e exportacao sem filtro por dono).
- **Mecanismo:** o codigo retornava chamados por ID e listagens sem considerar `usuario_id` do cliente logado. Assim, um cliente podia acessar `index.php?ver=<id>` de outro usuario e tambem exportar CSV com registros de terceiros.
- **Impacto e severidade:** quebra direta de confidencialidade e da regra de negocio declarada no manifesto. **Severidade: critica**.
- **Confianca:** **99/100**.
- **O que fiz:** adicionei filtro por `usuario_id` para sessoes de papel `cliente` em `listarChamados`, `verChamado` e `exportarCsv`; tecnico continua vendo todos os chamados. No fluxo de login, tambem passei a regenerar o ID de sessao apos autenticacao bem-sucedida.

### F3 - XSS refletido em `busca`

- **Onde esta:** `code/index.php:79-82`.
- **Mecanismo:** o valor de `$_GET['busca']` era renderizado sem escape no atributo `value` do input e no texto de resultados. Payload com aspas/HTML executava no navegador.
- **Impacto e severidade:** execucao de script no contexto da sessao do usuario autenticado. **Severidade: alta**.
- **Confianca:** **97/100**.
- **O que fiz:** escapei saida com `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` antes de renderizar.

### F4 - Padrao N+1 na obtencao de tecnico

- **Onde esta:** `code/lib.php:69-71` e `code/lib.php:89-90`.
- **Mecanismo:** para cada linha de chamado, `listarChamados` chamava `tecnicoNome`, gerando uma nova query por registro (`1 + N` consultas).
- **Impacto e severidade:** aumento de latencia e carga no banco em listagens maiores. **Severidade: media**.
- **Confianca:** **95/100**.
- **O que fiz:** substitui pelo `LEFT JOIN usuarios` direto nas consultas de listagem/exportacao, retornando `tecnico_nome` em uma unica consulta.

### F5 - Divisao por zero em `mediaResposta`

- **Onde esta:** `code/lib.php:116`.
- **Mecanismo:** quando nao ha nenhuma linha com `minutos_resposta`, `qtd` fica 0 e o retorno fazia `$soma / $qtd`.
- **Impacto e severidade:** warning em runtime e valor invalido para indicador no topo do painel. **Severidade: media**.
- **Confianca:** **94/100**.
- **O que fiz:** adicionei guardas para retornar `0.0` quando nao houver dados (ou erro de consulta).

### F6 - Segredos hardcoded em configuracao

- **Onde esta:** `code/config.php:12-15`.
- **Mecanismo:** senha de banco e chave de SMTP ficam embutidas no codigo-fonte, podendo vazar por acesso ao repositorio, backup ou pacote.
- **Impacto e severidade:** risco de comprometimento de banco/servicos e movimento lateral. **Severidade: alta**.
- **Confianca:** **99/100**.
- **O que fiz:** **nao alterei neste pacote**; a correcao segura exige rotacao de credenciais e provisionamento em variaveis de ambiente no deploy para evitar indisponibilidade.

### F7 - Hash de senha com MD5

- **Onde esta:** `code/lib.php:15`.
- **Mecanismo:** autenticacao compara `md5($senha)` com hash armazenado. MD5 e rapido e sem sal, facilitando brute force/rainbow table em caso de vazamento.
- **Impacto e severidade:** aumenta probabilidade de tomada de conta apos exposicao de base. **Severidade: alta**.
- **Confianca:** **96/100**.
- **O que fiz:** **nao alterei neste pacote**; migracao segura requer mudanca coordenada de schema/estrategia de hash e janela de transicao para nao quebrar autenticacao existente.

## Decisoes (o que nao mudei e por que)

1. **Nao removi imediatamente os segredos hardcoded de `config.php`**: sem rotacao e sem garantir variaveis de ambiente em todos os ambientes, a mudanca poderia derrubar conexao de banco/servico SMTP em producao.
2. **Nao migrei o legado MD5 nesta entrega**: a migracao correta demanda alteracoes de dados e rollout gradual (hash novo + fallback temporario), o que extrapola escopo de correcao incremental sem risco operacional.
3. **Mantive contratos publicos inalterados**: assinaturas de `lib.php`, rotas/parametros GET, cabecalho e colunas do CSV, labels de status e estrutura da tabela HTML permaneceram conforme `manifest.md`.
