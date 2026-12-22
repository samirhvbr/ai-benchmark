# Relatório técnico — LEB-100-A (Painel de Chamados)

## 1. Resumo

O painel funciona, mas não protegia os dados: qualquer cliente logado via, abria e exportava os chamados de todos os outros, e podia ler o banco inteiro por injeção de SQL na busca. Encontrei 20 problemas; 16 estão corrigidos e 4 ficaram apenas reportados (F13, F14, F19, F20). O contrato do manifesto foi mantido.

### Antes de publicar

1. **Defina `DB_PASS` no ambiente** do servidor web e também do cron. A senha embutida saiu do código; sem a variável, o painel não conecta. Se algum script usa `SMTP_API_KEY`, defina-a também.
2. **Troque a senha do banco e a chave SMTP.** As antigas estavam no código e devem ser consideradas vazadas.
3. **Verifique se algum script lê `/var/www/painel/tmp/chamados.csv`.** O export não grava mais esse arquivo. O manifesto só promete a saída, mas a rotina noturna não está no pacote. Se ninguém o usa, apague o arquivo residual.
4. **Rode `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`** para ativar a migração das senhas. Antes disso, confirme que nenhum outro sistema compara o MD5 direto na tabela. Depois que um usuário migra, a versão antiga do código não consegue mais autenticá-lo: um rollback exigiria redefinir essas senhas.

### Verificação

Comparei o código original e o alterado no PHP 8.4 com MariaDB 11.8, em um banco descartável. Não testei no MySQL 8, que é o banco indicado no schema, nem com HTTPS ou exports simultâneos.

- **Funções públicas:** saída idêntica, inclusive tipos, com o seed e um conjunto de entradas; testado com a coluna `senha` antiga e a nova.
- **Técnico:** HTML da listagem idêntico byte a byte; CSV com o mesmo conteúdo.
- **Cliente (ana):** vê 101, 102 e 105 na listagem e no CSV; o 103 responde "Chamado nao encontrado".
- **Ataques e erros:** injeção, XSS, fixação de sessão, parâmetros em array e tabela vazia falhavam no original e não falham mais.

## 2. Achados

As linhas seguem a numeração original dos arquivos.

### F1 — Injeção de SQL no parâmetro busca

- **Onde:** `code/lib.php:82-85`
- **Categoria:** segurança · **Severidade:** crítica · **Confiança:** 100
- **Mecanismo:** index.php:72 passa $_GET['busca'] sem tratamento a listarChamados(), que o concatena em "titulo LIKE '%...%'" e executa com query(). Uma aspa simples fecha o literal e o resto vira SQL. Como a consulta é SELECT * de 9 colunas, um UNION de 9 colunas aparece na própria tabela HTML.
- **Impacto:** Qualquer cliente autenticado lê o banco inteiro. Reproduzido: um UNION sobre usuarios listou os logins na tela e a coluna senha é acessível pelo mesmo caminho. Buscas legítimas com apóstrofo (d'agua) também davam erro 500.
- **Correção:** Consulta preparada com bind_param. Os valores continuam saindo como string, como antes (get_result() devolveria int nativo).

### F2 — Cliente abre chamado de outro cliente trocando o id (IDOR)

- **Onde:** `code/index.php:53-58`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** A rota ver=<id> chama verChamado(), que filtra só por id, e imprime o resultado sem comparar usuario_id com o $uid da sessão. $uid e $papel são lidos nas linhas 38-39 e nunca usados.
- **Impacto:** Um cliente percorre ids sequenciais e lê título e descrição de todos os chamados. Reproduzido: ana abriu o 103, de bruno. Viola a regra de visibilidade do manifesto.
- **Correção:** index.php confere o dono quando o papel não é 'tecnico'. Chamado alheio e inexistente dão a mesma resposta. verChamado() não mudou.

### F3 — Listagem e busca mostram chamados de todos os clientes

- **Onde:** `code/index.php:73`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** listarChamados($db, $busca) não recebe o usuário nem o papel, e o SQL (lib.php:80-84) não filtra usuario_id. O index.php imprime tudo o que volta.
- **Impacto:** Todo cliente vê os chamados dos demais já na tela inicial, sem nenhum ataque. Viola a regra de visibilidade do manifesto.
- **Correção:** index.php usa a nova função interna buscarChamados(), com filtro de dono no SQL. listarChamados() mantém assinatura e comportamento (todos os chamados) para os scripts externos.

### F4 — Exportação CSV entrega a base inteira a qualquer cliente

- **Onde:** `code/index.php:44-47`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** A rota export=csv só exige sessão e chama exportarCsv($db), que faz SELECT * FROM chamados sem filtro de dono.
- **Impacto:** Um único GET autenticado baixa os chamados de todos os clientes. Reproduzido com a conta ana.
- **Correção:** A rota chama enviarCsv($db, $donoId): cliente recebe só os seus, técnico recebe todos. exportarCsv($db) segue exportando tudo para a rotina noturna.

### F5 — Senha do banco de produção e chave SMTP no código-fonte

- **Onde:** `code/config.php:12-15`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 98
- **Mecanismo:** DB_PASS cai para a senha real de produção quando a variável de ambiente falta, e SMTP_API_KEY é um literal sem opção de ambiente. Ambos vão para todo clone, backup ou cópia do código.
- **Impacto:** Quem lê o fonte obtém acesso ao banco e pode enviar e-mail em nome do ISP.
- **Correção:** Os dois valores vêm só do ambiente; a falta de DB_PASS é registrada no log. Os valores antigos já vazaram e PRECISAM ser trocados: removê-los do arquivo não os invalida.

### F6 — XSS refletido no termo de busca

- **Onde:** `code/index.php:79-83`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** $busca é concatenado sem escape em dois pontos: no atributo value do input (linha 79) e no parágrafo 'Resultados para' (linha 82). '"><script>' fecha o atributo e insere a tag.
- **Impacto:** Um link index.php?busca=... executa script na sessão de um técnico logado, que enxerga todos os chamados. O cookie não tinha HttpOnly, então podia ser roubado.
- **Correção:** htmlspecialchars(ENT_QUOTES, UTF-8) nos dois pontos.

### F7 — Senhas guardadas em MD5 sem sal

- **Onde:** `code/lib.php:15-17`
- **Categoria:** segurança · **Severidade:** alta · **Confiança:** 100
- **Mecanismo:** autenticar() compara md5($senha) com a coluna, que é CHAR(32) (schema.sql:7). MD5 é rápido e, sem sal, senhas iguais geram hashes iguais: no seed, ana e bruno têm o mesmo valor.
- **Impacto:** Um vazamento da tabela (viável pela F1) revela as senhas comuns quase de imediato.
- **Correção:** autenticar() aceita md5 legado e password_hash(), e regrava o hash no primeiro login bem-sucedido. A regravação só ocorre se a coluna comportar 255 caracteres; schema.sql foi alargado e traz o ALTER para bases existentes. Até o ALTER, o login funciona, mas as senhas seguem em MD5.

### F8 — Export grava em arquivo fixo compartilhado

- **Onde:** `code/lib.php:125-150`
- **Categoria:** bug · **Severidade:** alta · **Confiança:** 92
- **Mecanismo:** Toda requisição abre o mesmo EXPORT_DIR/chamados.csv com 'w' (trunca), escreve e depois faz readfile(), sem trava nem nome único. Um segundo export trunca ou reescreve o arquivo entre a escrita e a leitura do primeiro. Com o filtro por dono da F4, isso passaria a misturar dados de clientes.
- **Impacto:** CSV vazio, truncado ou de outra requisição. O arquivo também fica em disco após o download, em /var/www/painel/tmp, possivelmente dentro da raiz web.
- **Correção:** O CSV é escrito direto em php://output, sem arquivo intermediário. Apague o chamados.csv residual no servidor.

### F9 — Fixação de sessão no login e cookie sem proteção

- **Onde:** `code/index.php:15-27`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 95
- **Mecanismo:** Após autenticar, uid e papel são gravados na mesma sessão anônima, sem session_regenerate_id(). session_start() não define HttpOnly, SameSite nem modo estrito, portanto dependia do php.ini. No teste, o id era o mesmo antes e depois do login.
- **Impacto:** Quem consegue plantar um PHPSESSID no navegador da vítima passa a usar a sessão dela depois do login.
- **Correção:** session_regenerate_id(true) no login; modo estrito, HttpOnly, SameSite=Lax e Secure quando a requisição chega por HTTPS.

### F10 — Painel cai com divisão por zero quando não há chamado respondido

- **Onde:** `code/lib.php:116`
- **Categoria:** bug · **Severidade:** média · **Confiança:** 100
- **Mecanismo:** mediaResposta() faz $soma / $qtd, e $qtd é 0 se nenhum chamado tem minutos_resposta. No PHP 8 isso lança DivisionByZeroError; no PHP 7, a divisão gera aviso e NAN.
- **Impacto:** Em base nova ou logo após limpeza, a listagem inteira responde 500. Reproduzido com a tabela vazia.
- **Correção:** Devolve 0.0 quando não há amostra.

### F11 — Consulta N+1 para o nome do técnico

- **Onde:** `code/lib.php:88-91`
- **Categoria:** performance · **Severidade:** média · **Confiança:** 100
- **Mecanismo:** listarChamados() chama tecnicoNome() a cada linha, e cada chamada executa um SELECT em usuarios. exportarCsv() repete o padrão (linhas 136-137).
- **Impacto:** Uma listagem de N chamados com técnico faz N+1 idas ao banco; o custo cresce com o histórico.
- **Correção:** LEFT JOIN único, com COALESCE(nome, '-') para manter o traço quando não há técnico.

### F12 — Falhas do export e da conexão são silenciosas ou não tratadas

- **Onde:** `code/lib.php:127-135`
- **Categoria:** bug · **Severidade:** média · **Confiança:** 88
- **Mecanismo:** exportarCsv() apenas retorna se fopen() ou query() falha, e o index.php encerra com resposta 200 vazia (no segundo caso, sem fechar $fp). Já index.php:9-12 testa connect_errno, mas desde o PHP 8.1 o mysqli lança exceção no construtor e o teste nunca é alcançado.
- **Impacto:** O usuário ou a integração trata um export vazio como válido. Queda do banco vira exceção não capturada em vez da mensagem prevista.
- **Correção:** A consulta ocorre antes dos cabeçalhos e os erros do mysqli viram exceção (500). A falha de conexão é capturada, registrada e responde 503 com a mesma mensagem.

### F13 — Login sem limite de tentativas

- **Onde:** `code/index.php:20-29`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 90
- **Mecanismo:** O bloco de login chama autenticar() a cada POST, sem contador, atraso ou registro de falhas por conta ou IP.
- **Impacto:** Permite testar senhas por força bruta ou reutilizar listas vazadas.
- **Decisão:** Não corrigido. Exige armazenamento compartilhado (tabela nova ou regra no proxy) e uma política de bloqueio. Proposta: limitar POST em index.php por IP no proxy e, depois, por conta.

### F14 — Injeção de fórmula no CSV

- **Onde:** `code/lib.php:138-144`
- **Categoria:** segurança · **Severidade:** média · **Confiança:** 65
- **Mecanismo:** titulo e nome do técnico vão ao CSV sem tratamento. Um título iniciado por =, +, - ou @ é interpretado como fórmula ao abrir no Excel ou LibreOffice.
- **Impacto:** Quem controla o título pode plantar um =HYPERLINK(...) na planilha de um técnico. Depende de como o título é cadastrado, código que não está no pacote, e de o arquivo ser aberto em planilha.
- **Decisão:** Não corrigido. Prefixar com apóstrofo altera dados lidos pela integração de faturamento e atinge títulos legítimos como '-20dB no sinal'. Proposta: prefixar em enviarCsv() se os consumidores confirmarem que aceitam.

### F15 — Parâmetro em forma de array derruba a página

- **Onde:** `code/index.php:72-73`
- **Categoria:** bug · **Severidade:** baixa · **Confiança:** 100
- **Mecanismo:** busca[]=x faz $_GET['busca'] ser array, e listarChamados() exige string: TypeError. O mesmo vale para login[] e senha[] na linha 22, sem precisar de sessão.
- **Impacto:** Erro 500 e ruído no log; com display_errors ligado, expõe caminhos do servidor.
- **Correção:** Verificação com is_string(): busca inválida vira vazia e login inválido volta ao formulário.

### F16 — fputcsv sem o parâmetro escape gera aviso no PHP 8.4

- **Onde:** `code/lib.php:130-144`
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 95
- **Mecanismo:** O PHP 8.4 emite Deprecated se $escape é omitido em fputcsv(). Ocorre no cabeçalho e em cada linha.
- **Impacto:** Log inundado a cada export; com display_errors ligado, o aviso contamina a resposta.
- **Correção:** Escape passado explicitamente com o valor padrão atual, o que mantém os bytes do arquivo.

### F17 — Média de SLA calculada linha a linha no PHP

- **Onde:** `code/lib.php:109-115`
- **Categoria:** performance · **Severidade:** baixa · **Confiança:** 97
- **Mecanismo:** mediaResposta() transfere todos os minutos_resposta para somar em PHP, a cada abertura da listagem.
- **Impacto:** Tráfego e tempo crescem com a tabela para produzir um único número.
- **Correção:** SUM e COUNT no banco. AVG() foi evitado porque arredonda para 4 casas e mudaria o valor devolvido.

### F18 — Regra de prioridade em condicionais aninhadas

- **Onde:** `code/lib.php:42-58`
- **Categoria:** qualidade · **Severidade:** baixa · **Confiança:** 85
- **Mecanismo:** rotuloPrioridade() tem quatro níveis de if/else, com o caso nulo no fim e a distinção entre prioridade 3 e 4 no nível mais interno.
- **Impacto:** Difícil de ler e fácil de quebrar ao mexer no SLA.
- **Correção:** Retornos antecipados. Os 56 pares de prioridade e minutos testados dão o mesmo texto do original.

### F19 — Listagem sem paginação e busca sem índice utilizável

- **Onde:** `code/lib.php:80-85`
- **Categoria:** performance · **Severidade:** baixa · **Confiança:** 85
- **Mecanismo:** Não há LIMIT: cada acesso carrega todos os chamados, inclusive a coluna TEXT descricao, que a tabela não exibe. LIKE '%termo%' começa com curinga e não usa índice.
- **Impacto:** Página e memória crescem com o histórico, sobretudo para técnicos.
- **Decisão:** Não corrigido. Um LIMIT esconderia chamados de quem tem direito a vê-los e mudaria a rota. Proposta: paginação com parâmetro novo e opcional.

### F20 — Controle, regra e HTML misturados, sem ponto de autorização

- **Onde:** `code/index.php:20-97`
- **Categoria:** arquitetura · **Severidade:** baixa · **Confiança:** 80
- **Mecanismo:** index.php faz login, roteamento, consulta e HTML em sequência, e a lib.php não oferece noção de usuário. Cada rota precisaria lembrar de aplicar a visibilidade, e nenhuma aplicava (F2, F3, F4).
- **Impacto:** Uma rota nova tende a repetir a mesma falha de acesso.
- **Decisão:** Parcial, por isso marcado como não corrigido: a regra agora é decidida uma vez ($donoId) e usada pelas três rotas. A separação de HTML e rotas ficou de fora para não reescrever o sistema.

## 3. Decisões

### O que não mudei

- **Assinaturas e alcance de listarChamados(), verChamado() e exportarCsv().** São consumidas por scripts sem sessão, que precisam de todos os registros. A visibilidade é aplicada na camada web.
- **formatarStatus() devolver 'Resolvido' para valores fora de 1 a 3.** O contrato só define três rótulos. Um quarto texto poderia quebrar o relatório gerencial, que compara por texto.
- **Prioridade 4 dentro do SLA aparecer como 'Alto - dentro do SLA'.** Pode ser intencional; é regra de negócio e o texto é visível a consumidores. Vale confirmar com o produto.
- **Média de resposta global exibida também a clientes.** É um indicador agregado, não expõe chamado individual, e o manifesto define mediaResposta() como a média geral.
- **Curingas % e _ na busca.** Já funcionavam como curingas e alguém pode depender disso. Com a consulta preparada, não trazem risco de injeção.
- **Aspas em "Aberto em" no cabeçalho do CSV e o escape com barra invertida.** É o que fputcsv() já produzia em produção. Mantive os bytes, embora um título contendo \" possa confundir leitores estritos.
- **tecnicoNome() e EXPORT_DIR, sem uso após as correções.** Não constam do manifesto, mas scripts externos que incluem estes arquivos podem usá-los. Remover traz risco sem ganho relevante.
- **seed.sql com MD5.** Representa a base legada e serve para exercitar a migração de senhas no login.
- **Diferença de tempo entre login inexistente e existente.** Verificar password_hash() é lento e só ocorre para usuário existente, o que permite inferir logins. É consequência da F7 e deve ser tratada com o limite de tentativas (F13).
- **F13, F14, F19 e F20.** Os motivos estão em cada achado.

### Escolhas nas correções

- **Funções internas novas em vez de parâmetros novos.** `buscarChamados()` e `enviarCsv()` recebem o dono; as públicas delegam a elas sem mudar de assinatura.
- **Acesso negado por padrão.** Só o papel `tecnico` vê tudo; qualquer outro valor fica restrito aos próprios chamados.
- **Remover a senha embutida, apesar do risco na publicação.** Manter um valor alternativo preservaria o vazamento e esconderia erro de configuração.
