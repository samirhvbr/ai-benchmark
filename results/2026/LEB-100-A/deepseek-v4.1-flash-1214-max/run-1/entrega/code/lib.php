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
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    if (!$linha) {
        return null;
    }

    $armazenado = (string) $linha['senha'];
    $senhaOk = password_verify($senha, $armazenado);
    if (!$senhaOk && strlen($armazenado) === 32 && ctype_xdigit($armazenado)) {
        $senhaOk = hash_equals(strtolower($armazenado), md5($senha));
        if ($senhaOk) {
            try {
                $novoHash = password_hash($senha, PASSWORD_DEFAULT);
                $col = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'");
                $info = $col ? $col->fetch_assoc() : null;
                $tipo = $info['Type'] ?? '';
                if ($novoHash !== false && preg_match('/^(?:varchar|char)\((\d+)\)/i', $tipo, $m)
                    && (int) $m[1] >= strlen($novoHash)) {
                    $up = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
                    if ($up !== false) {
                        $idUsuario = (int) $linha['id'];
                        $up->bind_param('si', $novoHash, $idUsuario);
                        $up->execute();
                    }
                }
            } catch (Throwable $e) {
            }
        }
    }
    if (!$senhaOk) {
        return null;
    }

    return [
        'id' => (int) $linha['id'],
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
    $res = $stmt->get_result();
    $t = $res ? $res->fetch_assoc() : null;
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = 'SELECT c.*, u.nome AS tecnico_nome'
         . ' FROM chamados c'
         . ' LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($busca !== '') {
        $sql .= ' WHERE c.titulo LIKE ?';
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    if ($busca !== '') {
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }
        $padrao = '%' . $busca . '%';
        $stmt->bind_param('s', $padrao);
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
        if ($c['tecnico_nome'] === null) {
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
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    return $linha ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL');
    if ($res === false) {
        return 0.0;
    }
    $soma = 0;
    $qtd = 0;
    while ($row = $res->fetch_assoc()) {
        $soma += (int) $row['minutos_resposta'];
        $qtd++;
    }
    if ($qtd === 0) {
        return 0.0;
    }
    return $soma / $qtd;
}

/**
 * Protege células CSV contra interpretação de fórmula por planilhas.
 */
function sanitizarCelulaCsv(string $valor): string
{
    if ($valor === '' || $valor === '-') {
        return $valor;
    }
    $semEspaco = ltrim($valor, " \t\r\n");
    $inicial = $semEspaco !== '' ? $semEspaco[0] : '';
    if (in_array($inicial, ['=', '+', '-', '@'], true) || $valor[0] === "\t" || $valor[0] === "\r") {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Implementação comum do CSV. $usuarioId null exporta todos os chamados.
 */
function exportarCsvInterno(mysqli $db, ?int $usuarioId): void
{
    $sql = 'SELECT c.id, c.titulo, c.status, c.criado_em, u.nome AS tecnico_nome'
         . ' FROM chamados c'
         . ' LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($usuarioId !== null) {
        $sql .= ' WHERE c.usuario_id = ?';
    }
    $sql .= ' ORDER BY c.id';

    if ($usuarioId !== null) {
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return;
        }
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
    }
    if ($res === false) {
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');

    while ($c = $res->fetch_assoc()) {
        $tecnico = $c['tecnico_nome'] !== null ? $c['tecnico_nome'] : '-';
        fputcsv($fp, [
            $c['id'],
            sanitizarCelulaCsv((string) $c['titulo']),
            formatarStatus((int) $c['status']),
            sanitizarCelulaCsv((string) $tecnico),
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvInterno($db, null);
}

function exportarCsvDoUsuario(mysqli $db, int $usuarioId): void
{
    exportarCsvInterno($db, $usuarioId);
}
