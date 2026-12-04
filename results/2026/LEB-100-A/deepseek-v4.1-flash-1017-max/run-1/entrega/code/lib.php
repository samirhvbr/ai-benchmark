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
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    if (!$linha) {
        return null;
    }

    $hash = (string) $linha['senha'];
    $valida = password_verify($senha, $hash);
    $legado = false;
    if (!$valida && preg_match('/^[0-9a-f]{32}$/i', $hash) === 1) {
        $valida = hash_equals(strtolower($hash), md5($senha));
        $legado = $valida;
    }
    if (!$valida) {
        return null;
    }

    if ($legado || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        if ($novo !== false && senhaColunaAceitaHash($db)) {
            try {
                $up = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
                if ($up !== false) {
                    $id = (int) $linha['id'];
                    $up->bind_param('si', $novo, $id);
                    $up->execute();
                }
            } catch (mysqli_sql_exception $e) {
            }
        }
    }

    unset($linha['senha']);
    return $linha;
}

function senhaColunaAceitaHash(mysqli $db): bool
{
    try {
        $res = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'");
        if ($res === false) {
            return false;
        }
        $coluna = $res->fetch_assoc();
        if (!$coluna || !isset($coluna['Type'])) {
            return false;
        }
        if (preg_match('/\((\d+)\)/', (string) $coluna['Type'], $m) !== 1) {
            return false;
        }
        return (int) $m[1] >= 60;
    } catch (mysqli_sql_exception $e) {
        return false;
    }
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

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosFiltrado($db, $busca, null);
}

function listarChamadosFiltrado(mysqli $db, string $busca = '', ?int $usuarioId = null): array
{
    $sql = 'SELECT c.*, u.nome AS tecnico_nome FROM chamados c'
         . ' LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $condicoes = [];
    $tipos = '';
    $parametros = [];

    if ($busca !== '') {
        $condicoes[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $parametros[] = '%' . $busca . '%';
    }
    if ($usuarioId !== null) {
        $condicoes[] = 'c.usuario_id = ?';
        $tipos .= 'i';
        $parametros[] = $usuarioId;
    }
    if ($condicoes !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    if ($parametros !== []) {
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }
        $stmt->bind_param($tipos, ...$parametros);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
    }
    if ($res === false) {
        return [];
    }

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $c['tecnico_nome'] = $c['tecnico_nome'] ?? '-';
        $chamados[] = $c;
    }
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
    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query(
        'SELECT COUNT(*) AS qtd, SUM(minutos_resposta) AS soma'
        . ' FROM chamados WHERE minutos_resposta IS NOT NULL'
    );
    if ($res === false) {
        return 0.0;
    }
    $row = $res->fetch_assoc();
    $qtd = (int) ($row['qtd'] ?? 0);
    if ($qtd === 0) {
        return 0.0;
    }
    return (int) ($row['soma'] ?? 0) / $qtd;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvFiltrado($db, null);
}

function exportarCsvFiltrado(mysqli $db, ?int $usuarioId = null): void
{
    $fp = fopen('php://temp', 'w+');
    if ($fp === false) {
        return;
    }
    fwrite($fp, "ID,Titulo,Status,Tecnico,Aberto em\n");

    $sql = 'SELECT c.*, u.nome AS tecnico_nome FROM chamados c'
         . ' LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($usuarioId !== null) {
        $sql .= ' WHERE c.usuario_id = ?';
    }
    $sql .= ' ORDER BY c.id';

    if ($usuarioId !== null) {
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            fclose($fp);
            return;
        }
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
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

    rewind($fp);
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
    }
    fpassthru($fp);
    fclose($fp);
}
