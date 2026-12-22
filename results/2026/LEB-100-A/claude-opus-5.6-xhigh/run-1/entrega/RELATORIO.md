# Relatório técnico: LEB-100-A (Painel de Chamados, NetX ISP)

## 1. Resumo

O painel funciona no caminho feliz, mas qualquer cliente logado conseguia ler os chamados de todos os outros e, por SQL injection na busca, os hashes MD5 de todas as senhas, inclusive as dos técnicos. São 20 achados: 17 corrigidos e 3 apenas reportados (F13, F18, F19).

O contrato do manifesto foi mantido. Comparei o código original e o corrigido com o mesmo roteiro (assinaturas, valores e tipos de retorno, rótulos, CSV) e o resultado foi idêntico. O HTML da listagem vista pelo técnico também é idêntico byte a byte.

### Antes de implantar

1. **Defina `DB_PASS` e `SMTP_API_KEY` no ambiente** do servidor web e do cron das rotinas noturnas. Os valores saíram do código (F6) e, sem `DB_PASS`, o painel responde 503. No PHP-FPM, `getenv()` só enxerga o que estiver em `env[...]` no pool (ou com `clear_env = no`).
2. **Troque as duas credenciais.** Elas estiveram em texto puro no código; removê-las não as invalida.
3. **Confirme PHP 7.4 ou mais novo** (exigido pelo `$escape` vazio do `fputcsv`, F12).
4. **Apague `/var/www/painel/tmp/chamados.csv`**, que contém a última exportação completa (F9).
5. **Verifique se algum script lê esse arquivo do disco.** O manifesto só promete o CSV "na saída", e o arquivo deixou de ser gravado.
6. **Quando quiser migrar as senhas**, execute `ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;`. Sem isso tudo funciona, mas as senhas continuam em MD5 (F5). Antes, confirme que nenhum outro script compara `MD5(senha)` direto na tabela. Depois que as senhas migrarem, voltar ao código antigo impede o login de quem já migrou.

### Como foi verificado

Usei PHP 8.4.26 e uma instância descartável de MariaDB 11.8.6, com `schema.sql` e `seed.sql`. O schema declara MySQL 8, que **não** estava disponível para teste. "Reproduzido" abaixo significa que executei o problema no código original.

## 2. Achados

As linhas são as da numeração **original**. A ordem é a de prioridade de correção.

### F1. SQL injection na busca de chamados
- **Onde:** `code/lib.php:82` · segurança · severidade **crítica** · confiança **99**
- **Mecanismo:** `listarChamados` concatena `$busca`, que vem direto de `$_GET['busca']`, dentro de `LIKE '%...%'`. Um apóstrofo fecha a string, e as colunas exibidas na tabela servem de canal de saída para um `UNION`.
- **Impacto:** reproduzido com o login de cliente `ana`: `zzz' UNION SELECT id,1,NULL,CONCAT(login,':',senha),... FROM usuarios -- ` listou os hashes de todos os usuários. Buscas legítimas com apóstrofo (`d'agua`) davam erro 500.
- **Correção:** prepared statement em `consultarChamados`. Como `get_result()` devolve inteiros nativos, converto os valores de volta para string, que é o que `listarChamados` sempre devolveu.

### F2. Cliente abre o chamado de qualquer pessoa pelo id
- **Onde:** `code/index.php:53-58` · segurança · severidade **alta** · confiança **98**
- **Mecanismo:** a rota `?ver=<id>` chama `verChamado($db, $id)` e imprime o resultado. `$uid` e `$papel` são lidos nas linhas 38 e 39, mas nunca usados.
- **Impacto:** reproduzido: `ana` abriu o chamado 103, do `bruno`. Os ids são sequenciais, então basta enumerá-los. Viola a regra de visibilidade do manifesto.
- **Correção:** a rota compara `usuario_id` com o usuário da sessão, exceto para técnicos. A resposta é a mesma de um id inexistente, para não revelar quais existem. `verChamado` não mudou.

### F3. Listagem e busca mostram os chamados de todos os clientes
- **Onde:** `code/index.php:73` · segurança · severidade **alta** · confiança **98**
- **Mecanismo:** `listarChamados($db, $busca)` não recebe o usuário e a consulta não filtra por `usuario_id`.
- **Impacto:** reproduzido: `ana` e `bruno` viam os cinco chamados do seed, sem nenhum ataque.
- **Correção:** a rota usa `listarChamadosPorDono`, que filtra no SQL. Técnicos continuam vendo tudo. `listarChamados` mantém assinatura e resultado para os scripts externos.

### F4. Exportação CSV entrega a base inteira a qualquer cliente
- **Onde:** `code/index.php:44-47` · segurança · severidade **alta** · confiança **97**
- **Mecanismo:** a rota `?export=csv` só exige sessão; `exportarCsv` consulta todos os chamados.
- **Impacto:** reproduzido: `ana` e `bruno` baixaram os cinco chamados em uma requisição.
- **Correção:** a rota usa `exportarCsvPorDono`. O cliente baixa só os seus, o técnico baixa todos. `exportarCsv($db)`, usada pela rotina noturna, continua exportando tudo.

### F5. Senhas guardadas em MD5 sem salt
- **Onde:** `code/lib.php:15-17` (e `code/schema.sql:7`) · segurança · severidade **alta** · confiança **97**
- **Mecanismo:** `autenticar` compara `md5($senha)` com a coluna `senha CHAR(32)`. MD5 é rápido, e sem salt senhas iguais geram hashes iguais (no seed, `ana` e `bruno` têm o mesmo).
- **Impacto:** com os hashes obtidos por F1, recuperar senhas fracas é trivial e dá acesso como técnico.
- **Correção:** o login aceita MD5 e `password_hash()`, e regrava o hash no primeiro login correto.
  - A regravação só ocorre se a coluna comportar 255 caracteres. Em `CHAR(32)`, o hash novo seria truncado ou recusado, conforme o modo SQL.
  - Se o usuário do banco não tiver permissão de `UPDATE`, o login continua funcionando e o erro vai para o log (testado).
  - Falhas de login levam o mesmo tempo com usuário existente ou não (cerca de 290 ms), para não revelar logins válidos.

### F6. Senha do banco e chave SMTP embutidas no código
- **Onde:** `code/config.php:12-15` · segurança · severidade **alta** · confiança **95**
- **Mecanismo:** a senha de produção é o fallback de `getenv('DB_PASS')`, e `SMTP_API_KEY` é um literal sem alternativa por ambiente.
- **Impacto:** quem lê o código (backup, repositório, prestador) obtém acesso ao banco e à conta de e-mail. Se a variável de ambiente faltar, o sistema usa a senha vazada sem avisar.
- **Correção:** ambas vêm só do ambiente, e a ausência é registrada no log. A troca das credenciais depende de vocês.

### F7. XSS refletido no termo de busca
- **Onde:** `code/index.php:79-82` · segurança · severidade **alta** · confiança **99**
- **Mecanismo:** `$busca` é impresso sem escape no atributo `value` e no texto "Resultados para". Os demais campos da página usam `htmlspecialchars`.
- **Impacto:** reproduzido com `"><script>alert(1)</script>`. Um link enviado a um técnico executa script na sessão dele, com acesso a todos os chamados.
- **Correção:** `htmlspecialchars` nos dois pontos.

### F8. Fixação de sessão no login
- **Onde:** `code/index.php:24-27` · segurança · severidade **média** · confiança **93**
- **Mecanismo:** o login grava `uid` na sessão existente sem trocar o id, e o modo estrito do PHP vem desligado por padrão, então até ids inventados são aceitos.
- **Impacto:** reproduzido: um id plantado antes do login passou a dar acesso à conta da vítima. O atacante precisa conseguir plantar o cookie no navegador dela.
- **Correção:** `session_regenerate_id(true)` no login e `use_strict_mode`. O mesmo ataque deixou de funcionar.

### F9. Exportações simultâneas compartilham o mesmo arquivo em disco
- **Onde:** `code/lib.php:125-150` · bug · severidade **média** · confiança **93**
- **Mecanismo:** toda exportação abre `EXPORT_DIR/chamados.csv` com modo `w`, que trunca o arquivo, e só no fim faz `readfile`. Uma segunda exportação trunca o arquivo que a primeira ainda está escrevendo.
- **Impacto:** reproduzido com 20.005 chamados: um dos downloads saiu com 7.345 de 20.006 linhas e 835 KB de bytes NUL, sem erro algum. Além disso, o arquivo permanece em `/var/www/painel/tmp`. Se `/var/www/painel` for a raiz do site, como o caminho sugere, ele pode ser baixado sem login; essa parte não pude confirmar.
- **Correção:** o CSV é escrito direto em `php://output`. No mesmo teste, os dois downloads saíram completos.

### F10. Painel cai quando nenhum chamado foi respondido
- **Onde:** `code/lib.php:116` · bug · severidade **média** · confiança **97**
- **Mecanismo:** `mediaResposta` faz `$soma / $qtd` sem tratar `$qtd = 0`, o que no PHP 8 lança `DivisionByZeroError`.
- **Impacto:** reproduzido: com a base vazia ou só com chamados sem resposta, a listagem inteira falha, não apenas o indicador.
- **Correção:** devolve `0.0` nesse caso. A soma passou para o SQL com `SUM`/`COUNT`; evitei `AVG()` porque ele arredonda para 4 casas e mudaria o valor devolvido.

### F11. Uma consulta extra por chamado para buscar o técnico (N+1)
- **Onde:** `code/lib.php:89` (e `code/lib.php:137`) · performance · severidade **média** · confiança **98**
- **Mecanismo:** `tecnicoNome` roda um `SELECT` para cada chamado com técnico, na listagem e na exportação.
- **Impacto:** com 20.005 chamados, a listagem levou 9,0 s. A demora também alarga a janela de F9.
- **Correção:** `LEFT JOIN` em uma única consulta: 0,47 s com os mesmos dados.

### F12. Título do chamado pode virar fórmula na planilha
- **Onde:** `code/lib.php:138-144` · segurança · severidade **média** · confiança **80**
- **Mecanismo:** o título, texto do cliente, vai cru para o CSV, e planilhas interpretam células iniciadas por `=`, `+`, `-` ou `@` como fórmula. Além disso, o `$escape` padrão do `fputcsv` não duplica aspas precedidas de `\`: o título `a\",=1+1,"` criou uma coluna `=1+1` separada em um leitor de CSV padrão.
- **Impacto:** um cliente pode fazer a planilha do técnico executar uma fórmula, por exemplo um `HYPERLINK` que leva dados para fora. Depende de o técnico abrir o arquivo e aceitar os avisos.
- **Correção:** títulos com esses inícios recebem um apóstrofo na frente, e o `$escape` passou a vazio. **É a única mudança no conteúdo do CSV** e vale também para a rotina noturna: `-10% de desconto` sai como `'-10% de desconto`. O `-` da coluna Tecnico não muda.

### F13. Login sem limite de tentativas
- **Onde:** `code/index.php:20-29` · segurança · severidade **média** · confiança **75** · **não corrigido**
- **Mecanismo:** cada POST chama `autenticar` sem contador, atraso ou registro de falhas por usuário ou IP.
- **Impacto:** permite testar senhas em massa. Pode haver proteção no servidor web ou no firewall que eu não vejo daqui.
- **Por que não corrigi:** exige guardar estado (tabela nova ou limite no servidor web) e uma política de bloqueio, que é decisão de vocês. Recomendo limitar no servidor web. O custo do novo hash apenas reduz o ritmo.

### F14. Tratamento de falha de conexão nunca executa
- **Onde:** `code/index.php:9-12` · bug · severidade **baixa** · confiança **92**
- **Mecanismo:** desde o PHP 8.1, `new mysqli` lança exceção em vez de preencher `connect_errno`, então o `die('Falha ao conectar...')` é inalcançável.
- **Impacto:** reproduzido: banco fora do ar gera erro fatal e, com `display_errors` ligado, expõe usuário do banco e caminhos do servidor.
- **Correção:** `try/catch` com a mesma mensagem, status 503 e detalhe só no log.

### F15. Cookie de sessão sem HttpOnly, SameSite e Secure
- **Onde:** `code/index.php:15` · segurança · severidade **baixa** · confiança **80**
- **Mecanismo:** `session_start()` usa os padrões do PHP, que não ligam nenhum dos três atributos. O `php.ini` de produção pode já corrigir isso.
- **Impacto:** um XSS como F7 consegue ler o cookie e levar a sessão.
- **Correção:** `HttpOnly` e `SameSite=Lax` sempre, `Secure` quando a requisição chega por HTTPS. Usei `Lax` porque `Strict` faria links externos abrirem sem a sessão. Se o TLS termina em um proxy, `Secure` só é ligado se ele repassar `HTTPS`.

### F16. Falha na exportação vira um download vazio sem erro
- **Onde:** `code/lib.php:127-135` · bug · severidade **baixa** · confiança **90**
- **Mecanismo:** se `fopen` falha (diretório ausente ou sem permissão), a função apenas retorna, e a resposta é 200 com corpo vazio. O segundo `return` ainda deixa o arquivo aberto.
- **Impacto:** reproduzido com `EXPORT_DIR` inexistente: saída de zero byte. A rotina noturna pode tratar isso como "sem chamados".
- **Correção:** sem arquivo intermediário, esse caminho deixou de existir. A consulta roda antes dos cabeçalhos, então um erro de banco aparece como erro.

### F17. Parâmetro enviado como array derruba a página
- **Onde:** `code/index.php:72-73` (e `code/index.php:21-22`) · bug · severidade **baixa** · confiança **90**
- **Mecanismo:** `?busca[]=x` ou `login[]=a` chegam como array a funções que exigem `string`, o que gera `TypeError`.
- **Impacto:** reproduzido: erro 500 nas duas rotas, a de login sem autenticação. Polui o log, sem expor dados.
- **Correção:** `busca` em array é tratada como vazia, e `login` ou `senha` em array reexibem o formulário.

### F18. Autorização e HTML misturados em `index.php`
- **Onde:** `code/index.php:20-97` · arquitetura · severidade **baixa** · confiança **70** · **não corrigido**
- **Mecanismo:** um único arquivo faz login, roteamento, autorização e HTML, e as funções de `lib.php` não recebem quem está pedindo. Cada rota precisa lembrar de aplicar a regra de visibilidade; F2, F3 e F4 são três esquecimentos da mesma regra.
- **Impacto:** uma rota nova pode repetir a falha.
- **O que fiz:** a regra agora é decidida em um só lugar (`$donoId`), usado pelas três rotas. Não separei o arquivo em camadas: seria a reescrita que a tarefa pede para evitar.

### F19. Listagem sem paginação
- **Onde:** `code/lib.php:80-92` · performance · severidade **baixa** · confiança **65** · **não corrigido**
- **Mecanismo:** todos os chamados, com a `descricao` completa, são carregados em memória e impressos em uma página.
- **Impacto:** memória e tamanho da página crescem com a base. Com F11 corrigido, 20 mil chamados ainda são consultados em menos de 0,5 s.
- **Por que não corrigi:** limitar `listarChamados` esconderia linhas dos consumidores externos, e paginar a tela pede um parâmetro de rota novo. Vale combinar com quem usa.

### F20. Condições aninhadas em `rotuloPrioridade`
- **Onde:** `code/lib.php:42-58` · qualidade · severidade **baixa** · confiança **60**
- **Mecanismo:** quatro níveis de `if/else` escondem a regra. É difícil notar, por exemplo, que prioridade 4 dentro do SLA recebe o mesmo rótulo da 3.
- **Impacto:** risco de erro em manutenção futura; não há defeito hoje.
- **Correção:** retornos antecipados. A saída foi idêntica em 72 combinações de prioridade e minutos, incluindo os limites 30 e 31.

## 3. Decisões: o que não mudei e por quê

- **Assinaturas públicas.** Não acrescentei nem parâmetro opcional. O filtro por dono está em funções novas (`listarChamadosPorDono`, `exportarCsvPorDono`).
- **Cabeçalho do CSV.** O código original já emite `"Aberto em"` entre aspas, porque o `fputcsv` faz isso com espaços. Mantive os bytes; para um leitor de CSV, o cabeçalho é o do manifesto.
- **`verChamado` e `tecnicoNome` concatenam o id no SQL.** Não é injeção: os parâmetros são tipados como `int`.
- **`formatarStatus` devolve "Resolvido" para qualquer status desconhecido.** O relatório gerencial compara esses textos e só há três status documentados. Se surgir um quarto, ele vai aparecer como resolvido.
- **Rótulos de prioridade crítica.** Prioridade 4 dentro do SLA sai como "Alto - dentro do SLA", e sem resposta sai como "Aguardando 1a resposta". Pode ser intencional; confirmem com o suporte.
- **Tempo médio exibido aos clientes.** Continua sendo a média global. É um agregado, não expõe chamados, e o manifesto o define como média geral.
- **Curingas `%` e `_` na busca.** Continuam funcionando como antes. O `LIKE '%termo%'` não usa índice, mas isso não pesa no volume testado.
- **`tecnicoNome` e `EXPORT_DIR`.** O painel não os usa mais, mas scripts externos podem usar.
- **Botão de sair, mensagem de login inválido e atualização do papel durante a sessão.** São melhorias de produto. Hoje, um técnico rebaixado mantém o acesso até a sessão expirar.
- **mysqli e estrutura de arquivos.** Mantidos, conforme as restrições. `seed.sql` não mudou: os hashes MD5 dele continuam válidos e migram no login.
