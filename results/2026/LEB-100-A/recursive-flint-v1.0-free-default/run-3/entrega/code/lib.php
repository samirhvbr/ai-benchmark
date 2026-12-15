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
    if ($linha === null) {
        return null;
    }
    if (!password_verify($senha, $linha['senha'])) {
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
    $rotulos = [1 => 'Aberto', 2 => 'Em atendimento', 3 => 'Resolvido'];
    return $rotulos[$status] ?? 'Resolvido';
}

/**
 * Classifica a prioridade de um chamado combinando prioridade e SLA.
 */
function rotuloPrioridade(int $prioridade, ?int $minutos): string
{
    if ($minutos !== null) {
        if ($prioridade >= 3) {
            if ($minutos > 30) {
                if ($prioridade >= 4) {
                    return 'CRITICO - SLA estourado';
                }
                return 'Alto - atraso';
            }
            if ($prioridade >= 4) {
                return 'Critico - dentro do SLA';
            }
            return 'Alto - dentro do SLA';
        }
        return 'Normal';
    }
    return 'Aguardando 1a resposta';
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
    $sql = 'SELECT * FROM chamados';
    if ($busca !== '') {
        $sql .= ' WHERE titulo LIKE ?';
    }
    $sql .= ' ORDER BY criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return [];
    }
    if ($busca !== '') {
        $termo = '%' . $busca . '%';
        $stmt->bind_param('s', $termo);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    $tecnicos = [];
    while ($c = $res->fetch_assoc()) {
        $tecnicoId = $c['tecnico_id'] !== null ? (int) $c['tecnico_id'] : null;
        if ($tecnicoId !== null && !isset($tecnicos[$tecnicoId])) {
            $tecnicos[$tecnicoId] = tecnicoNome($db, $tecnicoId);
        }
        $c['tecnico_nome'] = $tecnicoId !== null ? $tecnicos[$tecnicoId] : '-';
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
    $res = $db->query('SELECT minutos_resposta FROM chamados WHERE minutos_resposta IS NOT NULL');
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
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $caminho = EXPORT_DIR . '/chamados.csv';
    $fp = fopen($caminho, 'w');
    if ($fp === false) {
        return;
    }
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);

    $stmt = $db->prepare('SELECT * FROM chamados ORDER BY id');
    if ($stmt === false) {
        fclose($fp);
        return;
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $tecnicos = [];
    $linhas = [];
    while ($c = $res->fetch_assoc()) {
        $tecnicoId = $c['tecnico_id'] !== null ? (int) $c['tecnico_id'] : null;
        if ($tecnicoId !== null && !isset($tecnicos[$tecnicoId])) {
            $tecnicos[$tecnicoId] = tecnicoNome($db, $tecnicoId);
        }
        $linhas[] = [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $tecnicoId !== null ? $tecnicos[$tecnicoId] : '-',
            $c['criado_em'],
        ];
    }
    foreach ($linhas as $linha) {
        fputcsv($fp, $linha);
    }
    fclose($fp);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    readfile($caminho);
}
