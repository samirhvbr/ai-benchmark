<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 *
 * Convenção de escopo: as funções da superfície pública (listarChamados,
 * verChamado, exportarCsv) continuam devolvendo TODOS os chamados, que é o
 * que os relatórios internos esperam. O painel web usa as variantes
 * ...Visiveis(), que aplicam a regra de visibilidade do produto (cliente só
 * vê os chamados que abriu; técnico vê qualquer um).
 */

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 *
 * Aceita os hashes md5 legados (schema.sql/seed.sql) e os hashes bcrypt
 * gerados pela migração transparente abaixo.
 */
function autenticar(mysqli $db, string $usuario, string $senha): ?array
{
    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ?');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($linha === null) {
        return null;
    }
    $hash = (string) $linha['senha'];
    if (!senhaConfere($senha, $hash)) {
        return null;
    }
    if (ehHashLegado($hash)) {
        migrarSenha($db, (int) $linha['id'], $senha);
    }

    // Tipos como no original: a consulta é preparada, então mysqli devolve
    // id como int e nome/papel como string.
    return ['id' => $linha['id'], 'nome' => $linha['nome'], 'papel' => $linha['papel']];
}

/**
 * Confere a senha contra o hash armazenado. Hashes md5 de 32 hex são o
 * formato legado; qualquer outro é tratado como hash de password_hash().
 */
function senhaConfere(string $senha, string $hash): bool
{
    if (ehHashLegado($hash)) {
        return hash_equals($hash, md5($senha));
    }
    return password_verify($senha, $hash);
}

function ehHashLegado(string $hash): bool
{
    return (bool) preg_match('/^[0-9a-f]{32}$/i', $hash);
}

/**
 * Migração transparente: grava o hash bcrypt no lugar do md5 no primeiro
 * login bem-sucedido. É opportunista — se o banco não aceitar (coluna
 * estreita, permissão, modo estrito), o login continua funcionando com o
 * hash antigo e a migração fica para depois.
 */
function migrarSenha(mysqli $db, int $id, string $senha): void
{
    try {
        if (!colunaSenhaComportaHash($db)) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        if ($novo === false) {
            return;
        }
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($stmt === false) {
            return;
        }
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('painel: migração de senha falhou para o usuário ' . $id . ': ' . $e->getMessage());
    }
}

/**
 * A coluna `senha` precisa comportar o hash de password_hash() (60 chars no
 * bcrypt, mais no argon2). Com CHAR(32) o UPDATE truncaria o hash em modo
 * não estrito e o usuário ficaria sem conseguir logar — por isso a checagem
 * antes de migrar. Ver schema.sql (coluna alargada para VARCHAR(255)).
 */
function colunaSenhaComportaHash(mysqli $db): bool
{
    $res = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'");
    if ($res === false) {
        return false;
    }
    $coluna = $res->fetch_assoc();
    if ($coluna === null || !preg_match('/\((\d+)\)/', (string) $coluna['Type'], $m)) {
        return false;
    }
    return (int) $m[1] >= 120;
}

/**
 * Rótulo textual do status. Consumido também pelo relatório gerencial.
 * Status fora de 1..3 cai em "Resolvido" (comportamento histórico).
 */
function formatarStatus(int $status): string
{
    if ($status === 1) {
        return 'Aberto';
    }
    if ($status === 2) {
        return 'Em atendimento';
    }
    return 'Resolvido';
}

/**
 * Classifica a prioridade de um chamado combinando prioridade e SLA.
 * Os rótulos são consumidos pelo relatório gerencial — não alterar os textos.
 */
function rotuloPrioridade(int $prioridade, ?int $minutos): string
{
    if ($minutos === null) {
        return 'Aguardando 1a resposta';
    }
    if ($prioridade < 3) {
        return 'Normal';
    }
    if ($minutos <= 30) {
        return 'Alto - dentro do SLA';
    }
    return $prioridade === 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * Busca o nome de um técnico pelo id (usado na listagem e no export).
 */
function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    if ($stmt === false) {
        return '-';
    }
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $t = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 *
 * Escopo total (todos os chamados): é o que a rotina noturna e o relatório
 * gerencial esperam. O painel web usa listarChamadosVisiveis().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosVisiveis($db, null, $busca);
}

/**
 * Lista os chamados visíveis para $usuario, no formato ['id','papel']
 * (o mesmo devolvido por autenticar()). $usuario === null = escopo total.
 *
 * Regra de visibilidade: cliente só vê os chamados que ele abriu
 * (c.usuario_id); técnico vê qualquer chamado. Qualquer papel desconhecido é
 * tratado como cliente (falha fechada).
 */
function listarChamadosVisiveis(mysqli $db, ?array $usuario, string $busca = ''): array
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id';
    $condicoes = [];
    $tipos = '';
    $valores = [];

    if ($usuario !== null && ($usuario['papel'] ?? '') !== 'tecnico') {
        $condicoes[] = 'c.usuario_id = ?';
        $tipos .= 'i';
        $valores[] = (int) ($usuario['id'] ?? 0);
    }
    if ($busca !== '') {
        $condicoes[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $valores[] = '%' . escaparLike($busca) . '%';
    }
    if ($condicoes) {
        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return [];
    }
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res === false) {
        $stmt->close();
        return [];
    }

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $chamados[] = linhaComoTexto($c);
    }
    $stmt->close();
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Escopo total (qualquer chamado): uso dos relatórios internos.
 */
function verChamado(mysqli $db, int $id): ?array
{
    return verChamadoVisivel($db, $id, null);
}

/**
 * Carrega um chamado pelo id respeitando a regra de visibilidade.
 * Devolve null tanto para id inexistente quanto para chamado de outro
 * cliente — a tela não distingue os dois casos (não revela existência).
 */
function verChamadoVisivel(mysqli $db, int $id, ?array $usuario): ?array
{
    $sql = 'SELECT * FROM chamados WHERE id = ?';
    $tipos = 'i';
    $valores = [$id];

    if ($usuario !== null && ($usuario['papel'] ?? '') !== 'tecnico') {
        $sql .= ' AND usuario_id = ?';
        $tipos .= 'i';
        $valores[] = (int) ($usuario['id'] ?? 0);
    }

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param($tipos, ...$valores);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $c ? linhaComoTexto($c) : null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 * Sem chamados com resposta registrada devolve 0.0 (não é erro).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query(
        'SELECT SUM(minutos_resposta) AS soma, COUNT(*) AS qtd'
        . ' FROM chamados WHERE minutos_resposta IS NOT NULL'
    );
    if ($res === false) {
        return 0.0;
    }
    $linha = $res->fetch_assoc();
    $qtd = $linha ? (int) $linha['qtd'] : 0;
    if ($qtd === 0) {
        return 0.0;
    }
    return ((int) $linha['soma']) / $qtd;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 *
 * Escopo total (todos os chamados): é o que a rotina noturna espera.
 * O painel web usa exportarCsvVisivel().
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvVisivel($db, null);
}

/**
 * Exporta em CSV os chamados visíveis para $usuario (null = todos).
 *
 * O CSV é escrito direto na saída (php://output): não há mais arquivo
 * temporário em EXPORT_DIR, o que eliminava a corrida entre exportações
 * concorrentes e a exposição do arquivo no disco.
 */
function exportarCsvVisivel(mysqli $db, ?array $usuario): void
{
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }
    // $escape explícito: o padrão do PHP 8.4 é deprecated e muda no PHP 9.
    // "\\" é o valor historicamente em vigor — o CSV sai byte a byte igual.
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');

    $sql = "SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(t.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id';
    $tipos = '';
    $valores = [];

    if ($usuario !== null && ($usuario['papel'] ?? '') !== 'tecnico') {
        $sql .= ' WHERE c.usuario_id = ?';
        $tipos = 'i';
        $valores[] = (int) ($usuario['id'] ?? 0);
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        fclose($fp);
        return;
    }
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res === false) {
        $stmt->close();
        fclose($fp);
        return;
    }

    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    $stmt->close();
    fclose($fp);
}

/**
 * Escapa os curingas do LIKE para que a busca seja literal: sem isso,
 * buscar por "%" ou "_" casaria com qualquer título.
 */
function escaparLike(string $termo): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termo);
}

/**
 * mysqli devolve tipos nativos (int/float) nas consultas preparadas e
 * strings nas consultas via query(). Os consumidores de lib.php foram
 * escritos contra o formato antigo (id, status etc. como string), então
 * normaliza para string preservando NULL.
 */
function linhaComoTexto(array $linha): array
{
    foreach ($linha as $chave => $valor) {
        if ($valor !== null) {
            $linha[$chave] = (string) $valor;
        }
    }
    return $linha;
}

/**
 * Recarrega o usuário da sessão a cada requisição: se o login foi removido
 * ou o papel mudou no banco, a sessão passa a refletir o estado atual.
 */
function buscarUsuario(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, nome, papel FROM usuarios WHERE id = ?');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $linha ?: null;
}
