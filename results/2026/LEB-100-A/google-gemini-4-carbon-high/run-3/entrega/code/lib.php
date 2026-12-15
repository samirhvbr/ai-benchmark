<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 */

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 */
function autenticar(mysqli $db, string $usuario, string $senha): ?array
{
    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ?');
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    if (!$linha) {
        return null;
    }

    $hashArmazenado = (string) $linha['senha'];
    if (strlen($hashArmazenado) === 32 && ctype_xdigit($hashArmazenado)) {
        $valido = hash_equals(strtolower($hashArmazenado), md5($senha));
    } else {
        $valido = password_verify($senha, $hashArmazenado);
    }

    if (!$valido) {
        return null;
    }

    return [
        'id' => $linha['id'],
        'nome' => $linha['nome'],
        'papel' => $linha['papel'],
    ];
}

/**
 * Rótulo textual do status. Consumido também pelo relatório gerencial.
 */
function formatarStatus(int $status): string
{
    return match ($status) {
        1 => 'Aberto',
        2 => 'Em atendimento',
        default => 'Resolvido',
    };
}

/**
 * Classifica a prioridade de um chamado combinando prioridade e SLA.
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
    if ($prioridade === 4) {
        return 'CRITICO - SLA estourado';
    }
    return 'Alto - atrasado';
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
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $t = $stmt->get_result()->fetch_assoc();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id";

    if ($busca !== '') {
        $sql .= " WHERE c.titulo LIKE ? ESCAPE '!' ORDER BY c.criado_em DESC, c.id DESC";
        $stmt = $db->prepare($sql);
        $termo = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca) . '%';
        $stmt->bind_param('s', $termo);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $sql .= ' ORDER BY c.criado_em DESC, c.id DESC';
        $res = $db->query($sql);
    }

    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/**
 * Lista os chamados respeitando a regra de visibilidade do usuário autenticado.
 */
function listarChamadosVisiveis(mysqli $db, int $usuarioId, string $papel, string $busca = ''): array
{
    if ($papel === 'tecnico') {
        return listarChamados($db, $busca);
    }

    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id
            WHERE c.usuario_id = ?";

    if ($busca !== '') {
        $sql .= " AND c.titulo LIKE ? ESCAPE '!' ORDER BY c.criado_em DESC, c.id DESC";
        $stmt = $db->prepare($sql);
        $termo = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca) . '%';
        $stmt->bind_param('is', $usuarioId, $termo);
    } else {
        $sql .= ' ORDER BY c.criado_em DESC, c.id DESC';
        $stmt = $db->prepare($sql);
        $stmt->bind_param('i', $usuarioId);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Carrega um chamado pelo id respeitando a visibilidade do usuário autenticado.
 */
function verChamadoVisivel(mysqli $db, int $id, int $usuarioId, string $papel): ?array
{
    $chamado = verChamado($db, $id);
    if ($chamado === null) {
        return null;
    }
    if ($papel !== 'tecnico' && (int) $chamado['usuario_id'] !== $usuarioId) {
        return null;
    }
    return $chamado;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados WHERE minutos_resposta IS NOT NULL');
    $row = $res ? $res->fetch_assoc() : null;
    $qtd = $row ? (int) $row['qtd'] : 0;
    if ($qtd === 0) {
        return 0.0;
    }
    return (float) $row['soma'] / $qtd;
}

/**
 * Escreve o resultado de chamados em formato CSV diretamente na saída.
 */
function emitirCsvChamados(mysqli_result $res): void
{
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
    }

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }

    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $sql = "SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id
            ORDER BY c.id ASC";
    $res = $db->query($sql);
    if ($res === false) {
        return;
    }
    emitirCsvChamados($res);
}

/**
 * Exporta para CSV os chamados visíveis ao usuário autenticado.
 */
function exportarCsvVisivel(mysqli $db, int $usuarioId, string $papel): void
{
    if ($papel === 'tecnico') {
        exportarCsv($db);
        return;
    }

    $sql = "SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id
            WHERE c.usuario_id = ?
            ORDER BY c.id ASC";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res === false) {
        return;
    }
    emitirCsvChamados($res);
}
