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
    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ? LIMIT 1');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$linha) {
        return null;
    }

    $hash = (string) $linha['senha'];
    $legado = strlen($hash) === 32 && ctype_xdigit($hash);
    if ($legado) {
        $valida = hash_equals(strtolower($hash), md5($senha));
    } else {
        $valida = password_verify($senha, $hash);
    }
    if (!$valida) {
        return null;
    }

    // Migra hashes md5 antigos no primeiro login, quando a coluna comporta
    // o tamanho de um hash moderno (schema novo: VARCHAR(255)).
    if ($legado && senhaAceitaHashModerno($db)) {
        $novoHash = password_hash($senha, PASSWORD_DEFAULT);
        $up = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($up !== false) {
            $id = (int) $linha['id'];
            $up->bind_param('si', $novoHash, $id);
            $up->execute();
            $up->close();
        }
    }

    unset($linha['senha']);
    return $linha;
}

/**
 * Verifica se a coluna senha tem espaço para um hash moderno.
 * Mantém compatibilidade com bancos legados que ainda usam CHAR(32).
 */
function senhaAceitaHashModerno(mysqli $db): bool
{
    $res = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'");
    $col = $res ? $res->fetch_assoc() : null;
    if (!isset($col['Type'])) {
        return false;
    }
    $tipo = strtolower((string) $col['Type']);
    if (preg_match('/^(?:var)?char\((\d+)\)/', $tipo, $m)) {
        return (int) $m[1] >= 60;
    }
    return true;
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
 * Converte inteiros/floats nativos de prepared statements para string,
 * preservando os tipos que o mysqli devolvia nas consultas legadas.
 */
function normalizarTiposLegados(array $linha): array
{
    foreach ($linha as $campo => $valor) {
        if (is_int($valor) || is_float($valor)) {
            $linha[$campo] = (string) $valor;
        }
    }
    return $linha;
}

/**
 * Busca o nome de um técnico pelo id (usado na listagem e no export).
 */
function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        return '-';
    }
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $res = $stmt->get_result();
    $t = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosFiltrado($db, $busca, null);
}

/**
 * Lista somente os chamados de um cliente (regra de visibilidade).
 */
function listarChamadosDoUsuario(mysqli $db, int $usuarioId, string $busca = ''): array
{
    return listarChamadosFiltrado($db, $busca, $usuarioId);
}

/**
 * Implementação comum da listagem, com escopo opcional por dono.
 */
function listarChamadosFiltrado(mysqli $db, string $busca, ?int $usuarioId): array
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    $condicoes = [];
    if ($busca !== '') {
        $condicoes[] = 'c.titulo LIKE ?';
    }
    if ($usuarioId !== null) {
        $condicoes[] = 'c.usuario_id = ?';
    }
    if ($condicoes) {
        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return [];
    }
    if ($busca !== '' && $usuarioId !== null) {
        $like = '%' . $busca . '%';
        $stmt->bind_param('si', $like, $usuarioId);
    } elseif ($busca !== '') {
        $like = '%' . $busca . '%';
        $stmt->bind_param('s', $like);
    } elseif ($usuarioId !== null) {
        $stmt->bind_param('i', $usuarioId);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($res && ($c = $res->fetch_assoc())) {
        $chamados[] = normalizarTiposLegados($c);
    }
    $stmt->close();
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $linha ? normalizarTiposLegados($linha) : null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(*) AS qtd FROM chamados WHERE minutos_resposta IS NOT NULL');
    if ($res === false) {
        return 0.0;
    }
    $row = $res->fetch_assoc();
    $qtd = $row ? (int) $row['qtd'] : 0;
    if ($qtd === 0) {
        return 0.0;
    }
    return ((int) $row['soma']) / $qtd;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvFiltrado($db, null);
}

/**
 * Exporta somente os chamados de um cliente (regra de visibilidade).
 */
function exportarCsvDoUsuario(mysqli $db, int $usuarioId): void
{
    exportarCsvFiltrado($db, $usuarioId);
}

/**
 * Implementação comum do export, com escopo opcional por dono.
 */
function exportarCsvFiltrado(mysqli $db, ?int $usuarioId): void
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
            FROM chamados c
            LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    if ($usuarioId !== null) {
        $sql .= ' WHERE c.usuario_id = ?';
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return;
    }
    if ($usuarioId !== null) {
        $stmt->bind_param('i', $usuarioId);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        return;
    }
    $res = $stmt->get_result();

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
    }

    $saida = fopen('php://output', 'w');
    if ($saida === false) {
        $stmt->close();
        return;
    }
    fwrite($saida, "ID,Titulo,Status,Tecnico,Aberto em\n");
    while ($res && ($c = $res->fetch_assoc())) {
        fputcsv($saida, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ]);
    }
    fclose($saida);
    $stmt->close();
}
