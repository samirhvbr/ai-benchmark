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

    $hash = $linha['senha'];
    unset($linha['senha']);
    $legado = preg_match('/\A[0-9a-f]{32}\z/i', $hash) === 1;
    $valida = $legado ? hash_equals(strtolower($hash), md5($senha)) : password_verify($senha, $hash);
    if (!$valida) {
        return null;
    }

    if ($legado || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $novoHash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        $stmt->bind_param('sis', $novoHash, $linha['id'], $hash);
        $stmt->execute();
    }
    return $linha;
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

function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc()['nome'] ?? '-';
}

function consultarChamadosVisiveis(mysqli $db, string $consulta, string $complemento = '', string $tipos = '', ...$valores): mysqli_stmt
{
    $escopo = ' WHERE 1 = 1 ';
    if (PHP_SAPI !== 'cli' || isset($_SESSION)) {
        $uid = filter_var($_SESSION['uid'] ?? null, FILTER_VALIDATE_INT);
        $papel = $_SESSION['papel'] ?? null;
        if ($uid <= 0 || !in_array($papel, ['cliente', 'tecnico'], true)) {
            throw new RuntimeException('Sessao invalida.');
        }
        if ($papel === 'cliente') {
            $escopo = ' WHERE c.usuario_id = ? ';
            $tipos = 'i' . $tipos;
            array_unshift($valores, $uid);
        }
    }

    $stmt = $db->prepare($consulta . $escopo . $complemento);
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    return $stmt;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
            FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    $ordem = 'ORDER BY c.criado_em DESC';
    if ($busca !== '') {
        $stmt = consultarChamadosVisiveis($db, $sql, 'AND c.titulo LIKE ? ' . $ordem, 's', '%' . $busca . '%');
    } else {
        $stmt = consultarChamadosVisiveis($db, $sql, $ordem);
    }
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = consultarChamadosVisiveis($db, 'SELECT c.* FROM chamados c', 'AND c.id = ?', 'i', $id);
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $stmt = consultarChamadosVisiveis($db,
        'SELECT COALESCE(AVG(CAST(c.minutos_resposta AS DOUBLE)), 0) AS media FROM chamados c');
    return (float) $stmt->get_result()->fetch_assoc()['media'];
}

function textoCsvSeguro(string $valor): string
{
    return preg_match('/\A[\x00-\x20]*[-+=@\t\r\n]/', $valor) ? "'" . $valor : $valor;
}

/**
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $stmt = consultarChamadosVisiveis($db,
        'SELECT c.id, c.titulo, c.status, t.nome, c.criado_em
         FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id',
        'ORDER BY c.id ASC');
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);
    $saida = fopen('php://output', 'wb');
    if ($saida === false) {
        throw new RuntimeException('Falha ao abrir saida CSV.');
    }
    try {
        if (PHP_SAPI !== 'cli') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="chamados.csv"');
        }
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($saida, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever cabecalho CSV.');
        }
        while ($stmt->fetch()) {
            $linha = [
                $id,
                textoCsvSeguro($titulo),
                formatarStatus((int) $status),
                $tecnico === null ? '-' : textoCsvSeguro($tecnico),
                $criadoEm,
            ];
            if (fputcsv($saida, $linha, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao escrever linha CSV.');
            }
        }
    } finally {
        fclose($saida);
        $stmt->close();
    }
}
