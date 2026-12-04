<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 */

/**
 * Usuário autenticado na sessão, quando houver sessão ativa.
 * Scripts internos (CLI, sem sessão) recebem null e continuam vendo
 * o conjunto completo de chamados, como antes.
 */
function usuarioSessao(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    if (!isset($_SESSION['uid'], $_SESSION['papel'])) {
        return null;
    }
    return ['uid' => (int) $_SESSION['uid'], 'papel' => (string) $_SESSION['papel']];
}

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 * Aceita hashes legados md5 (comparação em tempo constante) e promove
 * a senha para password_hash() no primeiro login bem-sucedido.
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

    $hash = (string) $linha['senha'];
    $valida = password_verify($senha, $hash);
    if (!$valida && strlen($hash) === 32 && hash_equals(md5($senha), $hash)) {
        $valida = true;
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $up = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $up->bind_param('si', $novo, $linha['id']);
        $up->execute();
    }
    if (!$valida) {
        return null;
    }
    return ['id' => (int) $linha['id'], 'nome' => $linha['nome'], 'papel' => $linha['papel']];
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
    } else if ($status == 3) {
        return 'Resolvido';
    } else {
        return 'Desconhecido';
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
 * Busca o nome de um técnico pelo id (usado por scripts internos).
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
 * Quando há sessão de cliente, limita aos chamados que ele abriu.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = 'SELECT c.*, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $cond = [];
    $params = [];
    $tipos = '';
    if ($busca !== '') {
        $cond[] = 'c.titulo LIKE ?';
        $params[] = '%' . $busca . '%';
        $tipos .= 's';
    }
    $sess = usuarioSessao();
    if ($sess !== null && $sess['papel'] === 'cliente') {
        $cond[] = 'c.usuario_id = ?';
        $params[] = $sess['uid'];
        $tipos .= 'i';
    }
    if ($cond) {
        $sql .= ' WHERE ' . implode(' AND ', $cond);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $chamados[] = $c;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Quando há sessão de cliente, só devolve chamados do próprio cliente.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc();
    if (!$c) {
        return null;
    }
    $sess = usuarioSessao();
    if ($sess !== null && $sess['papel'] === 'cliente' && (int) $c['usuario_id'] !== $sess['uid']) {
        return null;
    }
    return $c;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT COALESCE(AVG(minutos_resposta), 0) AS media FROM chamados WHERE minutos_resposta IS NOT NULL');
    $row = $res->fetch_assoc();
    return (float) $row['media'];
}

/**
 * Exporta os chamados para CSV direto na saída (download ao navegador).
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 * Quando há sessão de cliente, exporta apenas os chamados dele.
 */
function exportarCsv(mysqli $db): void
{
    $sql = 'SELECT c.*, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $cond = [];
    $params = [];
    $tipos = '';
    $sess = usuarioSessao();
    if ($sess !== null && $sess['papel'] === 'cliente') {
        $cond[] = 'c.usuario_id = ?';
        $params[] = $sess['uid'];
        $tipos .= 'i';
    }
    if ($cond) {
        $sql .= ' WHERE ' . implode(' AND ', $cond);
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return;
    }
    if ($params) {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    $out = fopen('php://output', 'w');
    if ($out === false) {
        return;
    }
    fputcsv($out, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);
    while ($c = $res->fetch_assoc()) {
        fputcsv($out, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ]);
    }
}
