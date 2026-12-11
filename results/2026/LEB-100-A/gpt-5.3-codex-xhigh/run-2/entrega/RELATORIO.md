# RELATORIO Tecnico - LEB-100-A

## Resumo

O sistema mantem o fluxo principal, mas tinha falhas relevantes em seguranca e confiabilidade.
As duas mais graves eram (1) controle de acesso incompleto para clientes e (2) injecao SQL na busca.
Tambem havia XSS refletido, risco de session fixation, bug de divisao por zero e custo N+1 de consultas.

As correcoes aplicadas preservam o contrato publico do manifesto:
- assinaturas publicas em `code/lib.php` foram mantidas;
- rotas e parametros GET (`busca`, `ver`, `export`) foram mantidos;
- tabela HTML (`id="tabela-chamados"`) e ordem de colunas foram mantidas;
- CSV segue com cabecalho exato `ID,Titulo,Status,Tecnico,Aberto em` e ordem por `id` crescente.

Validacao executada: `php -l code/lib.php`, `php -l code/index.php`, `php -l code/config.php`.

## Achados (prioridade de correcao)

### F2 - Regra de visibilidade quebrada para cliente (controle de acesso)
- Onde esta: `code/lib.php` linhas originais 80-85, 100-101 e 132-137.
- Mecanismo: as consultas de listagem, detalhe e exportacao nao aplicavam filtro por `usuario_id` para usuario com papel `cliente`; qualquer cliente autenticado conseguia ver chamados de outros clientes por listagem, `?ver=<id>` ou CSV.
- Impacto e severidade: exposicao indevida de dados de suporte entre clientes (severidade **critica**).
- Confianca: **96/100**.
- O que foi feito: adicionei filtro de visibilidade baseado em sessao (`cliente` ve apenas `usuario_id = uid`) em `listarChamados`, `verChamado` e `exportarCsv`.

### F1 - Injecao SQL na busca de chamados
- Onde esta: `code/lib.php` linhas originais 82-83.
- Mecanismo: o termo `busca` era concatenado diretamente no SQL `LIKE '%...%'`; payload com aspas permitia alterar a clausula e executar consulta diferente da esperada.
- Impacto e severidade: leitura indevida de dados e bypass de filtros (severidade **alta**).
- Confianca: **99/100**.
- O que foi feito: reescrevi a busca com `prepare` + `bind_param`, mantendo a assinatura publica de `listarChamados`.

### F3 - XSS refletido no termo de busca
- Onde esta: `code/index.php` linhas originais 79-83.
- Mecanismo: `busca` era renderizado sem escape no atributo `value` do input e no texto de resultado.
- Impacto e severidade: execucao de JavaScript no navegador da vitima ao abrir URL maliciosa (severidade **media**).
- Confianca: **95/100**.
- O que foi feito: apliquei `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` antes de renderizar o termo de busca.

### F4 - Session fixation apos login
- Onde esta: `code/index.php` linhas originais 24-26.
- Mecanismo: o codigo autenticava e populava `$_SESSION` sem regenerar o ID de sessao; um atacante que fixasse um ID previamente podia reaproveitar a sessao autenticada.
- Impacto e severidade: risco de sequestro de sessao (severidade **media**).
- Confianca: **88/100**.
- O que foi feito: inseri `session_regenerate_id(true)` imediatamente apos autenticacao bem-sucedida.

### F5 - Divisao por zero na media de resposta
- Onde esta: `code/lib.php` linhas originais 109-117.
- Mecanismo: quando nao existiam linhas com `minutos_resposta`, a variavel `qtd` permanecia 0 e o retorno fazia `soma / qtd`.
- Impacto e severidade: warning em runtime e metrica invalida no topo do painel (severidade **media**).
- Confianca: **98/100**.
- O que foi feito: troquei o calculo manual por `AVG(minutos_resposta)` com fallback para `0.0` quando nao ha dados.

### F6 - N+1 queries para nome de tecnico
- Onde esta: `code/lib.php` linhas originais 88-90 e 137.
- Mecanismo: para cada chamado retornado, o sistema executava uma nova query em `tecnicoNome`, multiplicando round-trips ao banco.
- Impacto e severidade: degradacao progressiva da listagem/exportacao com aumento do volume (severidade **media**).
- Confianca: **93/100**.
- O que foi feito: substitui por `LEFT JOIN usuarios` em `listarChamados` e `exportarCsv`, retornando `tecnico_nome` na mesma consulta.

### F7 - Segredos sensiveis embutidos no codigo
- Onde esta: `code/config.php` linhas originais 12 e 15.
- Mecanismo: senha de banco e chave de SMTP estao hardcoded no repositorio.
- Impacto e severidade: vazamento de credenciais em caso de exposicao do codigo (severidade **alta**).
- Confianca: **99/100**.
- O que foi feito: **nao corrigido nesta entrega**; mantido por risco operacional imediato de indisponibilidade sem rotacao coordenada de segredo e ajuste de ambiente.

### F8 - Hash de senha legado com MD5
- Onde esta: `code/lib.php` linha original 15.
- Mecanismo: autenticao compara `md5($senha)` diretamente; MD5 e rapido e inadequado para armazenamento de senha.
- Impacto e severidade: maior chance de quebra de senhas em caso de vazamento de base (severidade **media**).
- Confianca: **97/100**.
- O que foi feito: **nao corrigido nesta entrega**; migracao exige plano de compatibilidade de dados (schema atual e `CHAR(32)`), rollout gradual e expiracao de hash legado.

## Decisoes (o que nao mudei e por que)

1. Nao removi imediatamente os segredos hardcoded em `code/config.php`.
   - Motivo: mudanca direta sem coordenacao de ambiente e rotacao de credenciais pode derrubar conexao de banco/notificacao em producao.
   - Direcao recomendada: rotacionar credenciais e trocar para secret manager/env obrigatorio em deploy controlado.

2. Nao migrei o mecanismo de senha de MD5 para algoritmo forte nesta iteracao.
   - Motivo: o legado persiste hashes em `CHAR(32)` e consumidores externos dependem do fluxo atual de autenticacao.
   - Direcao recomendada: estrategia de migracao progressiva (dual-check com rehash no login e posterior limpeza).
