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
    $legado = strlen($hash) === 32 && ctype_xdigit($hash);
    if ($legado) {
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        $coluna = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'");
        if ($coluna->fetch_row()[0] < 255) {
            return $linha;
        }
    } elseif (!password_verify($senha, $hash)) {
        return null;
    }

    $algoritmo = PASSWORD_DEFAULT;
    if ($algoritmo === PASSWORD_BCRYPT && (strlen($senha) > 72 || strpos($senha, "\0") !== false)) {
        if (password_get_info($hash)['algoName'] === 'bcrypt') {
            return null;
        }
        if (!defined('PASSWORD_ARGON2ID')) {
            return $linha;
        }
        $algoritmo = PASSWORD_ARGON2ID;
    }
    if ($legado || password_needs_rehash($hash, $algoritmo)) {
        $novoHash = password_hash($senha, $algoritmo);
        $atualizar = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        $atualizar->bind_param('sis', $novoHash, $linha['id'], $hash);
        $atualizar->execute();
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

function filtroVisibilidadeChamados(): string
{
    if (PHP_SAPI === 'cli' && session_status() === PHP_SESSION_NONE && empty($_SESSION)) {
        return '1 = 1';
    }

    $usuarioId = filter_var($_SESSION['uid'] ?? null, FILTER_VALIDATE_INT);
    if ($usuarioId === false || $usuarioId <= 0) {
        return '1 = 0';
    }
    $papel = $_SESSION['papel'] ?? null;
    if ($papel === 'tecnico') {
        return '1 = 1';
    }
    return $papel === 'cliente' ? 'chamados.usuario_id = ' . $usuarioId : '1 = 0';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = "SELECT chamados.*, COALESCE(tecnico.nome, '-') AS tecnico_nome
            FROM chamados LEFT JOIN usuarios AS tecnico ON tecnico.id = chamados.tecnico_id
            WHERE " . filtroVisibilidadeChamados();
    if ($busca !== '') {
        $sql .= ' AND chamados.titulo LIKE ?';
    }
    $stmt = $db->prepare($sql . ' ORDER BY chamados.criado_em DESC');
    if ($busca !== '') {
        $padrao = '%' . $busca . '%';
        $stmt->bind_param('s', $padrao);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ? AND ' . filtroVisibilidadeChamados());
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta), COUNT(minutos_resposta)
                       FROM chamados WHERE ' . filtroVisibilidadeChamados());
    [$soma, $quantidade] = $res->fetch_row();
    return $quantidade > 0 ? (float) $soma / $quantidade : 0.0;
}

function textoCsv(string $valor): string
{
    $valor = str_replace(["\r\n", "\r", "\n"], ' ', $valor);
    if ($valor !== '-' && preg_match('/^(?:\t|\s*[=+@-])/u', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $sql = "SELECT chamados.id, chamados.titulo, chamados.status, chamados.criado_em,
                   COALESCE(tecnico.nome, '-') AS tecnico_nome
            FROM chamados LEFT JOIN usuarios AS tecnico ON tecnico.id = chamados.tecnico_id
            WHERE " . filtroVisibilidadeChamados() . ' ORDER BY chamados.id ASC';
    $res = $db->query($sql, MYSQLI_USE_RESULT);
    if ($res === false) {
        throw new RuntimeException('Falha na consulta do CSV.');
    }
    $saida = fopen('php://output', 'wb');
    if ($saida === false) {
        $res->free();
        throw new RuntimeException('Falha ao abrir a saída CSV.');
    }
    try {
        if (PHP_SAPI !== 'cli') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="chamados.csv"');
        }
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($saida, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever o cabeçalho CSV.');
        }
        while ($chamado = $res->fetch_assoc()) {
            $campos = [
                $chamado['id'],
                textoCsv($chamado['titulo']),
                formatarStatus((int) $chamado['status']),
                textoCsv($chamado['tecnico_nome']),
                $chamado['criado_em'],
            ];
            if (fputcsv($saida, $campos, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao escrever o CSV.');
            }
        }
    } finally {
        fclose($saida);
        $res->free();
    }
}
