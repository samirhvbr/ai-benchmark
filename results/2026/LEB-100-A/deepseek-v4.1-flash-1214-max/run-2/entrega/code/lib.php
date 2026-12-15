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

    $armazenado = (string) $linha['senha'];
    if (preg_match('/^[0-9a-f]{32}$/i', $armazenado) === 1) {
        $valido = hash_equals(strtolower($armazenado), md5($senha));
    } else {
        $valido = password_verify($senha, $armazenado);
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
    return $t ? $t['nome'] : '-';
}

function contextoVisibilidade(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return ['restringir' => false, 'uid' => null];
    }
    if (!isset($_SESSION['uid'])) {
        return ['restringir' => true, 'uid' => null];
    }
    if (($_SESSION['papel'] ?? null) === 'tecnico') {
        return ['restringir' => false, 'uid' => null];
    }
    return ['restringir' => true, 'uid' => (int) $_SESSION['uid']];
}

function neutralizarCelulaCsv(string $valor): string
{
    if ($valor !== '' && in_array($valor[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $vis = contextoVisibilidade();
    if ($vis['restringir'] && $vis['uid'] === null) {
        return [];
    }

    $sql = 'SELECT c.*, u.nome AS tecnico_nome FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $where = [];
    $tipos = '';
    $valores = [];
    if ($vis['restringir']) {
        $where[] = 'c.usuario_id = ?';
        $tipos .= 'i';
        $valores[] = $vis['uid'];
    }
    if ($busca !== '') {
        $where[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $valores[] = '%' . addcslashes($busca, '\\%_') . '%';
    }
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return [];
    }
    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $c['tecnico_nome'] = ($c['tecnico_nome'] !== null && $c['tecnico_nome'] !== '') ? $c['tecnico_nome'] : '-';
        $chamados[] = $c;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $vis = contextoVisibilidade();
    if ($vis['restringir'] && $vis['uid'] === null) {
        return null;
    }

    $sql = 'SELECT * FROM chamados WHERE id = ?';
    if ($vis['restringir']) {
        $sql .= ' AND usuario_id = ?';
    }
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    if ($vis['restringir']) {
        $stmt->bind_param('ii', $id, $vis['uid']);
    } else {
        $stmt->bind_param('i', $id);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL');
    $soma = 0;
    $qtd = 0;
    if ($res !== false) {
        while ($row = $res->fetch_assoc()) {
            $soma += (int) $row['minutos_resposta'];
            $qtd++;
        }
    }
    if ($qtd === 0) {
        return 0.0;
    }
    return $soma / $qtd;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $vis = contextoVisibilidade();
    $sql = 'SELECT c.*, u.nome AS tecnico_nome FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($vis['restringir']) {
        if ($vis['uid'] === null) {
            $sql .= ' WHERE 1 = 0';
        } else {
            $sql .= ' WHERE c.usuario_id = ?';
        }
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return;
    }
    if ($vis['restringir'] && $vis['uid'] !== null) {
        $stmt->bind_param('i', $vis['uid']);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    $out = fopen('php://output', 'w');
    if ($out === false) {
        return;
    }
    fputcsv($out, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        $tecnico = ($c['tecnico_nome'] !== null && $c['tecnico_nome'] !== '') ? $c['tecnico_nome'] : '-';
        fputcsv($out, [
            (int) $c['id'],
            neutralizarCelulaCsv((string) $c['titulo']),
            formatarStatus((int) $c['status']),
            neutralizarCelulaCsv((string) $tecnico),
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($out);
}
