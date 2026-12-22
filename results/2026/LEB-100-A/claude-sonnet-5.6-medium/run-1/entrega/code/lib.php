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
    $confere = password_get_info($hash)['algo']
        ? password_verify($senha, $hash)
        : hash_equals(strtolower($hash), md5($senha));
    if (!$confere) {
        return null;
    }

    atualizarHashSenha($db, (int) $linha['id'], $senha, $hash);
    return $linha;
}

/**
 * Troca o hash MD5 legado por password_hash() no login bem-sucedido.
 */
function atualizarHashSenha(mysqli $db, int $id, string $senha, string $hashAtual): void
{
    if (!password_needs_rehash($hashAtual, PASSWORD_DEFAULT)) {
        return;
    }
    try {
        // Sem a migração da coluna (ver schema.sql) o hash seria truncado e o usuário ficaria trancado fora.
        $coluna = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'")->fetch_assoc();
        if (!preg_match('/^varchar\((\d+)\)/i', $coluna['Type'] ?? '', $m) || (int) $m[1] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
    } catch (Throwable $e) {
        // A atualização é oportunista: não pode impedir um login válido.
        error_log('Falha ao atualizar hash de senha do usuario ' . $id . ': ' . $e->getMessage());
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
    $res = $db->query('SELECT nome FROM usuarios WHERE id = ' . $tecnicoId);
    $t = $res->fetch_assoc();
    return $t ? $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
              FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    if ($busca !== '') {
        // query() em vez de prepared: mantém os campos como string, como os consumidores recebem hoje.
        $sql .= " WHERE c.titulo LIKE '%" . $db->real_escape_string($busca) . "%'";
    }
    $sql .= ' ORDER BY c.criado_em DESC';
    return $db->query($sql)->fetch_all(MYSQLI_ASSOC);
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $res = $db->query('SELECT * FROM chamados WHERE id = ' . $id);
    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    $qtd = (int) $row['qtd'];
    return $qtd > 0 ? (int) $row['soma'] / $qtd : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    escreverCsv($db, null);
}

/**
 * Escreve o CSV na saída; com $donoId, só os chamados daquele cliente.
 */
function escreverCsv(mysqli $db, ?int $donoId): void
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
              FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    if ($donoId !== null) {
        $sql .= ' WHERE c.usuario_id = ' . $donoId;
    }
    $res = $db->query($sql . ' ORDER BY c.id');
    if ($res === false) {
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Direto na resposta: um arquivo compartilhado em disco misturaria exportações de usuários diferentes.
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            celulaCsv($c['titulo']),
            formatarStatus((int) $c['status']),
            $c['tecnico_id'] === null ? '-' : celulaCsv($c['tecnico_nome']),
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($fp);
}

/**
 * Impede que a planilha interprete texto digitado por usuário como fórmula.
 */
function celulaCsv(string $valor): string
{
    return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
}
