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
    $stmt->close();
    if (!$linha) {
        return null;
    }

    $hash = $linha['senha'];
    if (preg_match('/\A[0-9a-f]{32}\z/i', $hash) === 1) {
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        atualizarSenhaLegada($db, (int) $linha['id'], $hash, $senha);
    } elseif (!password_verify($senha, $hash)) {
        return null;
    }

    unset($linha['senha']);
    return $linha;
}

/** @internal Migra no login e preserva conexões de autenticação somente leitura. */
function atualizarSenhaLegada(mysqli $db, int $id, string $hashAnterior, string $senha): void
{
    if (!in_array('argon2id', password_algos(), true)) {
        error_log('Painel: Argon2id indisponível para migração de senha.');
        return;
    }

    try {
        $novoHash = password_hash($senha, PASSWORD_ARGON2ID);
    } catch (Error $e) {
        $novoHash = false;
    }
    if ($novoHash === false) {
        error_log('Painel: falha ao gerar o novo hash de senha.');
        return;
    }
    $tamanho = strlen($novoHash);

    // Compara com o valor lido e verifica o tamanho em caracteres antes de gravar.
    try {
        $stmt = $db->prepare(
            'UPDATE usuarios SET senha = ? WHERE id = ? AND CAST(senha AS BINARY) = ?
             AND EXISTS (SELECT 1 FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'usuarios\'
                         AND COLUMN_NAME = \'senha\' AND CHARACTER_MAXIMUM_LENGTH >= ?)'
        );
        if ($stmt === false) {
            error_log('Painel: não foi possível preparar a migração de senha.');
            return;
        }
        $stmt->bind_param('sisi', $novoHash, $id, $hashAnterior, $tamanho);
        if (!$stmt->execute()) {
            error_log('Painel: não foi possível gravar a migração de senha.');
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        error_log('Painel: falha na migração de senha (código ' . $e->getCode() . ').');
    }
}

/** @internal Consulta o papel atual antes de atender uma sessão web. */
function consultarPapelUsuario(mysqli $db, int $id): ?string
{
    $res = $db->query('SELECT papel FROM usuarios WHERE id = ' . $id);
    return $res->fetch_assoc()['papel'] ?? null;
}

/**
 * Rótulo textual do status. Consumido também pelo relatório gerencial.
 */
function formatarStatus(int $status): string
{
    if ($status == 1) {
        return 'Aberto';
    } else if ($status == 2) {
        return 'Em atendimento';
    } else {
        return 'Resolvido';
    }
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
    return $prioridade === 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * Busca o nome de um técnico pelo id.
 */
function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $res = $db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId);
    $t = $res->fetch_assoc();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosVisiveis($db, $busca, null);
}

/** @internal Use null para acesso global já autorizado. */
function listarChamadosVisiveis(mysqli $db, string $busca, ?int $donoId): array
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
            FROM chamados AS c LEFT JOIN usuarios AS t ON t.id = c.tecnico_id";
    $filtros = [];
    if ($donoId !== null) {
        $filtros[] = 'c.usuario_id = ' . $donoId;
    }
    if ($busca !== '') {
        // O literal hexadecimal isola os dados e mantém os tipos de retorno do protocolo textual.
        $padrao = bin2hex('%' . $busca . '%');
        $charset = $db->character_set_name();
        $filtros[] = "c.titulo LIKE _{$charset} X'{$padrao}'";
    }
    if ($filtros !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $filtros);
    }
    $res = $db->query($sql . ' ORDER BY c.criado_em DESC');
    return $res->fetch_all(MYSQLI_ASSOC);
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    return verChamadoVisivel($db, $id, null);
}

/** @internal Use null para acesso global já autorizado. */
function verChamadoVisivel(mysqli $db, int $id, ?int $donoId): ?array
{
    $sql = 'SELECT * FROM chamados WHERE id = ' . $id;
    if ($donoId !== null) {
        $sql .= ' AND usuario_id = ' . $donoId;
    }
    $res = $db->query($sql);
    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    return mediaRespostaVisivel($db, null);
}

/** @internal Use null para acesso global já autorizado. */
function mediaRespostaVisivel(mysqli $db, ?int $donoId): float
{
    $sql = 'SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS quantidade FROM chamados';
    if ($donoId !== null) {
        $sql .= ' WHERE usuario_id = ' . $donoId;
    }
    $res = $db->query($sql);
    $row = $res->fetch_assoc();
    return $row['quantidade'] > 0 ? $row['soma'] / $row['quantidade'] : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvVisivel($db, null);
}

/** @internal Use null para acesso global já autorizado. */
function exportarCsvVisivel(mysqli $db, ?int $donoId): void
{
    $sql = "SELECT c.id, c.titulo, c.status, COALESCE(t.nome, '-') AS tecnico_nome, c.criado_em
            FROM chamados AS c LEFT JOIN usuarios AS t ON t.id = c.tecnico_id";
    if ($donoId !== null) {
        $sql .= ' WHERE c.usuario_id = ' . $donoId;
    }

    $res = $db->query($sql . ' ORDER BY c.id', MYSQLI_USE_RESULT);
    if ($res === false) {
        return;
    }
    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        $res->free();
        throw new RuntimeException('Falha ao abrir a saída do CSV.');
    }

    try {
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="chamados.csv"');
        }
        fwrite($fp, "ID,Titulo,Status,Tecnico,Aberto em\n");

        while ($c = $res->fetch_assoc()) {
            fputcsv($fp, [
                $c['id'],
                $c['titulo'],
                formatarStatus((int) $c['status']),
                $c['tecnico_nome'],
                $c['criado_em'],
            ], ',', '"', '');
        }
    } finally {
        fclose($fp);
        $res->free();
    }
}
