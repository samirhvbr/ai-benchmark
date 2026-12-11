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
    $hash = md5($senha);
    $stmt = $db->prepare('SELECT id, nome, papel FROM usuarios WHERE login = ? AND senha = ?');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('ss', $usuario, $hash);
    if (!$stmt->execute()) {
        return null;
    }
    $res = $stmt->get_result();
    if ($res === false) {
        return null;
    }
    $linha = $res->fetch_assoc();
    return $linha ?: null;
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
    if ($minutos !== null) {
        if ($prioridade >= 3) {
            if ($minutos > 30) {
                if ($prioridade == 4) {
                    return 'CRITICO - SLA estourado';
                } else {
                    return 'Alto - atrasado';
                }
            } else {
                return 'Alto - dentro do SLA';
            }
        } else {
            return 'Normal';
        }
    } else {
        return 'Aguardando 1a resposta';
    }
}

function contextoUsuarioSessao(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    if (!isset($_SESSION['uid'], $_SESSION['papel'])) {
        return null;
    }

    $uid = (int) $_SESSION['uid'];
    $papel = (string) $_SESSION['papel'];
    if ($uid <= 0 || ($papel !== 'cliente' && $papel !== 'tecnico')) {
        return null;
    }

    return ['uid' => $uid, 'papel' => $papel];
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
    if (!$stmt->execute()) {
        return '-';
    }
    $res = $stmt->get_result();
    if ($res === false) {
        return '-';
    }
    $t = $res->fetch_assoc();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sqlBase = 'SELECT c.*, COALESCE(t.nome, "-") AS tecnico_nome FROM chamados c '
             . 'LEFT JOIN usuarios t ON t.id = c.tecnico_id';
    $ctx = contextoUsuarioSessao();
    $filtrarCliente = $ctx !== null && $ctx['papel'] === 'cliente';

    if ($busca !== '' && $filtrarCliente) {
        $sql = $sqlBase . ' WHERE c.titulo LIKE ? AND c.usuario_id = ? ORDER BY c.criado_em DESC';
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }
        $termo = '%' . $busca . '%';
        $uid = $ctx['uid'];
        $stmt->bind_param('si', $termo, $uid);
        if (!$stmt->execute()) {
            return [];
        }
        $res = $stmt->get_result();
    } elseif ($busca !== '') {
        $sql = $sqlBase . ' WHERE c.titulo LIKE ? ORDER BY c.criado_em DESC';
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }
        $termo = '%' . $busca . '%';
        $stmt->bind_param('s', $termo);
        if (!$stmt->execute()) {
            return [];
        }
        $res = $stmt->get_result();
    } elseif ($filtrarCliente) {
        $sql = $sqlBase . ' WHERE c.usuario_id = ? ORDER BY c.criado_em DESC';
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }
        $uid = $ctx['uid'];
        $stmt->bind_param('i', $uid);
        if (!$stmt->execute()) {
            return [];
        }
        $res = $stmt->get_result();
    } else {
        $sql = $sqlBase . ' ORDER BY c.criado_em DESC';
        $res = $db->query($sql);
    }

    if ($res === false) {
        return [];
    }

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        if (!isset($c['tecnico_nome']) || $c['tecnico_nome'] === null || $c['tecnico_nome'] === '') {
            $c['tecnico_nome'] = '-';
        }
        $chamados[] = $c;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $ctx = contextoUsuarioSessao();
    if ($ctx !== null && $ctx['papel'] === 'cliente') {
        $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ? AND usuario_id = ?');
        if ($stmt === false) {
            return null;
        }
        $uid = $ctx['uid'];
        $stmt->bind_param('ii', $id, $uid);
    } else {
        $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
        if ($stmt === false) {
            return null;
        }
        $stmt->bind_param('i', $id);
    }

    if (!$stmt->execute()) {
        return null;
    }
    $res = $stmt->get_result();
    if ($res === false) {
        return null;
    }

    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT AVG(minutos_resposta) AS media FROM chamados WHERE minutos_resposta IS NOT NULL');
    if ($res === false) {
        return 0.0;
    }
    $row = $res->fetch_assoc();
    if (!$row || $row['media'] === null) {
        return 0.0;
    }
    return (float) $row['media'];
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);

    $ctx = contextoUsuarioSessao();
    if ($ctx !== null && $ctx['papel'] === 'cliente') {
        $stmt = $db->prepare(
            'SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(t.nome, "-") AS tecnico_nome '
            . 'FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id '
            . 'WHERE c.usuario_id = ? ORDER BY c.id'
        );
        if ($stmt === false) {
            fclose($fp);
            return;
        }
        $uid = $ctx['uid'];
        $stmt->bind_param('i', $uid);
        if (!$stmt->execute()) {
            fclose($fp);
            return;
        }
        $res = $stmt->get_result();
    } else {
        $res = $db->query(
            'SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(t.nome, "-") AS tecnico_nome '
            . 'FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id ORDER BY c.id'
        );
    }

    if ($res === false) {
        fclose($fp);
        return;
    }

    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'] ?? '-',
            $c['criado_em'],
        ]);
    }
    fclose($fp);
}
