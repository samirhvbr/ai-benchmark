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
    $legado = password_get_info($armazenado)['algo'] === null;

    if ($legado) {
        // Compatibilidade com as senhas md5 já existentes no banco.
        $ok = hash_equals(strtolower($armazenado), md5($senha));
    } else {
        $ok = password_verify($senha, $armazenado);
    }

    if (!$ok) {
        return null;
    }

    if ($legado) {
        // Rehash transparente, somente se a coluna comportar o novo hash.
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        try {
            $resCol = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'");
            $col = $resCol ? $resCol->fetch_assoc() : null;
            $capacidade = $col ? (int) filter_var($col['Type'], FILTER_SANITIZE_NUMBER_INT) : 0;
            if ($novo !== false && strlen($novo) <= $capacidade) {
                $up = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
                $up->bind_param('si', $novo, $linha['id']);
                $up->execute();
            }
        } catch (mysqli_sql_exception $e) {
            // Migração falhou; a credencial legada continua válida.
        }
    }

    unset($linha['senha']);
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
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $res = $stmt->get_result();
    $t = $res ? $res->fetch_assoc() : null;
    return $t ? $t['nome'] : '-';
}

/**
 * Id do cliente autenticado na sessão atual, ou null.
 * Usado para aplicar a regra de visibilidade sem alterar as assinaturas públicas.
 */
function clienteSessaoId(): ?int
{
    if (!isset($_SESSION['uid'], $_SESSION['papel'])) {
        return null;
    }
    if ((string) $_SESSION['papel'] !== 'cliente') {
        return null;
    }
    return (int) $_SESSION['uid'];
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * Clientes veem apenas os próprios chamados; técnicos veem todos.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $clienteId = clienteSessaoId();
    $where = [];
    $like = null;

    if ($clienteId !== null) {
        $where[] = 'c.usuario_id = ' . $clienteId;
    }
    if ($busca !== '') {
        $where[] = 'c.titulo LIKE ?';
        $like = '%' . $busca . '%';
    }

    $sql = 'SELECT c.*, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($like !== null) {
        $stmt->bind_param('s', $like);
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
 */
function verChamado(mysqli $db, int $id): ?array
{
    $clienteId = clienteSessaoId();
    if ($clienteId !== null) {
        $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ? AND usuario_id = ?');
        $stmt->bind_param('ii', $id, $clienteId);
    } else {
        $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
        $stmt->bind_param('i', $id);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    return ($res ? $res->fetch_assoc() : null) ?: null;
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
    return ($row && $row['media'] !== null) ? (float) $row['media'] : 0.0;
}

/**
 * Exporta os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 * Clientes exportam apenas os próprios chamados; técnicos exportam todos.
 */
function exportarCsv(mysqli $db): void
{
    $clienteId = clienteSessaoId();

    $sql = 'SELECT c.*, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($clienteId !== null) {
        $sql .= ' WHERE c.usuario_id = ' . $clienteId;
    }
    $sql .= ' ORDER BY c.id';

    $res = $db->query($sql);
    if ($res === false) {
        return;
    }

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
    }

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }
    // Cabeçalho literal: o contrato exige exatamente ID,Titulo,Status,Tecnico,Aberto em
    fwrite($fp, "ID,Titulo,Status,Tecnico,Aberto em\n");

    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ]);
    }
    fclose($fp);
}
