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
    $stmt->bind_param('ss', $usuario, $hash);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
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

/**
 * Busca o nome de um técnico pelo id.
 * A listagem e o export usam JOIN; mantida para scripts externos que a chamem.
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
 * Consulta chamados já com o nome do técnico. Uso interno.
 * $donoId restringe aos chamados abertos por esse usuário (null = todos).
 * $ordem vai direto para o SQL: passar somente literais.
 */
function consultarChamados(mysqli $db, string $busca, ?int $donoId, string $ordem)
{
    $filtros = [];
    if ($busca !== '') {
        // Escape em vez de prepare(): o protocolo binário devolveria int onde os consumidores recebem string.
        $filtros[] = "c.titulo LIKE '%" . $db->real_escape_string($busca) . "%'";
    }
    if ($donoId !== null) {
        $filtros[] = 'c.usuario_id = ' . $donoId;
    }

    $sql = 'SELECT c.*, u.nome AS tecnico_nome FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    if ($filtros) {
        $sql .= ' WHERE ' . implode(' AND ', $filtros);
    }
    return $db->query($sql . ' ORDER BY ' . $ordem);
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * Não filtra por usuário; para telas, use listarChamadosVisiveis().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosVisiveis($db, null, $busca);
}

/**
 * Como listarChamados(), restrita aos chamados de $donoId (null = todos).
 */
function listarChamadosVisiveis(mysqli $db, ?int $donoId, string $busca = ''): array
{
    $res = consultarChamados($db, $busca, $donoId, 'c.criado_em DESC');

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
    $res = $db->query('SELECT * FROM chamados WHERE id = ' . $id);
    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $t = $res->fetch_assoc();
    // Sem nenhum chamado respondido não há média; a assinatura exige float.
    return $t['qtd'] > 0 ? (int) $t['soma'] / (int) $t['qtd'] : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvVisiveis($db, null);
}

/**
 * Como exportarCsv(), restrita aos chamados de $donoId (null = todos).
 */
function exportarCsvVisiveis(mysqli $db, ?int $donoId): void
{
    $res = consultarChamados($db, '', $donoId, 'c.id');
    if ($res === false) {
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Escape "\0" desliga o escape próprio do PHP: aspas são sempre duplicadas (RFC 4180).
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', "\0");
    while ($c = $res->fetch_assoc()) {
        $titulo = $c['titulo'];
        // O apóstrofo impede que a planilha execute o título como fórmula.
        if ($titulo !== '' && strpbrk($titulo[0], "=+-@\t\r") !== false) {
            $titulo = "'" . $titulo;
        }
        fputcsv($fp, [
            $c['id'],
            $titulo,
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'] ?? '-',
            $c['criado_em'],
        ], ',', '"', "\0");
    }
    fclose($fp);
}
