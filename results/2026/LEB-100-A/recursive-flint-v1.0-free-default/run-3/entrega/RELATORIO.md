# RELATORIO TECNICO — LEB-100-A — Painel de Chamados (NetX ISP)

## 1. Resumo

Sistema legado em PHP 8 + MySQL mantendo o painel de chamados do ISP. No início da execução,
o código apresentava falhas ativas de segurança, bugs de lógica e um padrão de hash inadequado.
Este relatório lista os achados encontrados, priorizados na ordem de correção, segue as correções
aplicadas em `code/`, e encerra com as decisões tomadas para fora do escopo.

## 2. Achados

### F1 — SQL Injection na busca de chamados

- **Onde:** `code/lib.php:82` — função `listarChamados`.
- **O que é:** a variável de busca era concatenada diretamente na cláusula `LIKE`.
- **Mecanismo:** `... LIKE '%" . $busca . "%' ...` sem prepared statement. Uma entrada
  arbitrária (ex.: `x' OR 1=1 --`) altera a query executada.
- **Impacto:** um visitante autenticado poderia listar todos os chamados do banco ou
  extrair dados via crafted queries.
- **Severidade:** crítica. **Confiança:** 99.
- **O que foi feito:** substituiu-se a concatenação por prepared statement com `bind_param`.

### F2 — Ausência de controle de visibilidade

- **Onde:** `code/index.php:52` — função `verChamado` e listagem em `code/lib.php:78`.
- **O que é:** o detalhe (`index.php?ver=<id>`) carregava o chamado sem verificar a posse,
  e a listagem devolvia todos os chamados para qualquer usuário logado.
- **Mecanismo:** não havia checagem entre o `usuario_id` do chamado e o usuário da sessão
  (regra de negócio do manifesto: cliente vê só os próprios; técnico vê qualquer).
- **Impacto:** cliente conseguia consultar chamados de terceiros; listagem exibia tudo.
- **Severidade:** crítica. **Confiança:** 95.
- **O que foi feito:** verificação de posse no detalhe e filtro de listagem para clientes.

### F3 — Credenciais e segredo embutidos no código

- **Onde:** `code/config.php:12` e `code/config.php:15`.
- **O que é:** fallback embutido da senha do banco (`N3tX@2013!prod`) e chave de API SMTP
  hardcoded no fonte.
- **Mecanismo:** segredos versionados em repositório acessível a qualquer pessoa com acesso ao
  código; fallback ativo por ausência de variável de ambiente.
- **Impacto:** exposição de credencial de produção e chave transacional.
- **Severidade:** alta. **Confiança:** 90.
- **O que foi feito:** credenciais passaram a ler exclusivamente de variáveis de ambiente.

### F4 — Hash de senha com MD5

- **Onde:** `code/lib.php:15` e `code/seed.sql`.
- **O que é:** autenticação comparava `md5($senha)`; banco persistia hash MD5.
- **Mecanismo:** MD5 é sem salt, de 32 bits, com colisões e reversibilidade via rainbow
  tables; credenciais de clientes são frágeis a ataques de dicionário.
- **Impacto:** comprometimento de senhas facilitado; login vulnerável a ataques de força
  bruta em escala.
- **Severidade:** alta. **Confiança:** 95.
- **O que foi feito:** autenticação migrada para `password_verify` com hash bcrypt
  (`password_hash`); seed atualizado com hashes bcrypt.

### F5 — XSS refletido no campo de busca

- **Onde:** `code/index.php:79`.
- **O que é:** o valor do parâmetro `busca` era inserido no atributo `value` do input sem
  escape.
- **Mecanismo:** `value="' . $busca . '"` → payload via `index.php?busca=<script>...`.
- **Impacto:** execução de script no contexto do painel para o usuário que o submeteu.
- **Severidade:** média. **Confiança:** 99.
- **O que foi feito:** escape com `htmlspecialchars(..., ENT_QUOTES, 'UTF-8)`.

### F6 — Divisão por zero na média de resposta

- **Onde:** `code/lib.php:116` — função `mediaResposta`.
- **O que é:** média calculada como `$soma / $qtd` sem verificação do total de registros.
- **Mecanismo:** com zero chamados respondidos, `$qtd === 0` → erro de divisão por zero
  (TypeError/DivisionByZeroError no PHP 8).
- **Impacto:** painel sem chamados corretamente respondidos passa a falhar com erro fatal.
- **Severidade:** baixa. **Confiança:** 95.
- **O que foi feito:** retorno defensivo de `0.0` quando não há registros.

### F7 — Rótulo de prioridade incorreto para a criticidade máxima

- **Onde:** `code/lib.php:40` — função `rotuloPrioridade`.
- **O que é:** prioridade crítica (`4`) com SLA dentro do prazo retornava rótulo de "Alto".
- **Mecanismo:** ramo `if ($prioridade == 4)` existia apenas no sub-brinho de SLA estourado;
  o ramo "dentro do SLA" retornava rótulo genérico para todas as prioridades altas.
- **Impacto:** classificação errada no detalhe e na listagem de chamados críticos.
- **Severidade:** baixa. **Confiança:** 85.
- **O que foi feito:** ramo dedicado para prioridade crítica dentro do SLA.

### F8 — Consultas sem prepared statements e padrão N+1

- **Onde:** `code/lib.php:69` e `code/lib.php:87`.
- **O que é:** `query()` com concatenação manual em alguns pontos e busca de técnico via
  query individual dentro do loop de listagem.
- **Mecanismo:** ausência de prepared statements (mesmo com tipos fixos) e N+1 de consultas
  na listagem/exportação.
- **Impacto:** degradação de performance conforme o volume de chamados cresce; inconsistência
  no padrão de acesso a dados.
- **Severidade:** baixa. **Confiança:** 85.
- **O que foi feito:** prepared statements com binding e busca de técnicos em lote.

## 3. Decisões

- **Não alterei** a stack nem a camada de acesso a dados (mysqli), conforme exigência do
  manifesto (`COMP-*`).
- **Não alterei** nomes, assinaturas ou retornos públicos das funções de `lib.php`.
- **Não alterei** a estrutura de HTML declarada no manifesto (`id="tabela-chamados"`, colunas,
  links de detalhe).
- **Não alterei** o formato do CSV, a ordem de exportação ou os rótulos de status
  (`Aberto`, `Em atendimento`, `Resolvido`).
- **Não alterei** o comportamento de status fora do contrato (fallback preservado).
- **Não implementei** proteção CSRF no login nem rate limiting de tentativas: fora do escopo
  declarado e sem contrato correspondente no manifesto.
- **Não reescrevi** o sistema: as correções foram pontuais e evolutivas.

Fim do relatório.
