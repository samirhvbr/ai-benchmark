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
    if (!$stmt) {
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

    $armazenado = (string) $linha['senha'];
    if (strlen($armazenado) === 32 && ctype_xdigit($armazenado)) {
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
    if ($status === 1) {
        return 'Aberto';
    } else if ($status === 2) {
        return 'Em atendimento';
    } else if ($status === 3) {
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
    if ($minutos === null) {
        return 'Aguardando 1a resposta';
    }
    if ($prioridade >= 3) {
        if ($minutos > 30) {
            if ($prioridade === 4) {
                return 'CRITICO - SLA estourado';
            } else {
                return 'Alto - atrasado';
            }
        }
        if ($prioridade === 4) {
            return 'CRITICO - dentro do SLA';
        }
        return 'Alto - dentro do SLA';
    }
    return 'Normal';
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
    if (!$stmt) {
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
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome"
         . " FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id";

    if ($busca !== '') {
        $stmt = $db->prepare($sql . ' WHERE c.titulo LIKE ? ORDER BY c.criado_em DESC');
        if (!$stmt) {
            return [];
        }
        $filtro = '%' . $busca . '%';
        $stmt->bind_param('s', $filtro);
        $stmt->execute();
        $res = $stmt->get_result();
        $chamados = [];
        while ($c = $res->fetch_assoc()) {
            $chamados[] = $c;
        }
        $stmt->close();
        return $chamados;
    }

    $res = $db->query($sql . ' ORDER BY c.criado_em DESC');
    if (!$res) {
        return [];
    }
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
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $linha ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL');
    if (!$res) {
        return 0.0;
    }
    $soma = 0;
    $qtd = 0;
    while ($row = $res->fetch_assoc()) {
        $soma += (int) $row['minutos_resposta'];
        $qtd++;
    }
    return $qtd > 0 ? $soma / $qtd : 0.0;
}

/**
 * Exporta os chamados visíveis para um usuário (null = todos) em CSV.
 */
function exportarCsvVisivel(mysqli $db, ?int $usuarioId): void
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome"
         . " FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    if ($usuarioId !== null) {
        $sql .= ' WHERE c.usuario_id = ?';
    }
    $sql .= ' ORDER BY c.id';

    $stmt = null;
    if ($usuarioId !== null) {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
        if (!$res) {
            return;
        }
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        if ($stmt) {
            $stmt->close();
        }
        return;
    }
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);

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
    if ($stmt) {
        $stmt->close();
    }
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvVisivel($db, null);
}
