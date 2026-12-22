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

    if (preg_match('/^[0-9a-f]{32}$/i', $hash)) {
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        migrarSenha($db, (int) $linha['id'], $senha);
        return $linha;
    }
    return password_verify($senha, $hash) ? $linha : null;
}

/**
 * Troca o md5 legado por password_hash(). Nunca impede o login: se falhar, o md5 continua valendo.
 */
function migrarSenha(mysqli $db, int $id, string $senha): void
{
    try {
        // Em CHAR(32) o hash novo seria truncado (sql_mode não estrito) e trancaria o usuário.
        $res = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'");
        $coluna = $res ? $res->fetch_assoc() : null;
        if (!$coluna || (int) $coluna['tamanho'] < 255) {
            return;
        }
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $id);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('Painel: senha do usuario ' . $id . ' nao migrada: ' . $e->getMessage());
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
    if ($minutos === null) {
        return 'Aguardando 1a resposta';
    }
    if ($prioridade < 3) {
        return 'Normal';
    }
    if ($minutos <= 30) {
        return 'Alto - dentro do SLA';
    }
    return $prioridade == 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * Busca o nome de um técnico pelo id (mantida para scripts externos).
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
 * Consulta chamados já com 'tecnico_nome'. $donoId restringe aos abertos por aquele
 * usuário (null = todos). $ordem é SQL: só passar constantes do código.
 */
function consultarChamados(mysqli $db, string $busca, ?int $donoId, string $ordem): mysqli_result
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
            FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id
            WHERE c.titulo LIKE ? AND (? IS NULL OR c.usuario_id = ?)
            ORDER BY " . $ordem;
    $filtro = '%' . $busca . '%';
    $stmt = $db->prepare($sql);
    $stmt->bind_param('sii', $filtro, $donoId, $donoId);
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * Lista os chamados visíveis para $donoId (null = todos), filtrando pelo título.
 */
function buscarChamados(mysqli $db, string $busca, ?int $donoId): array
{
    $res = consultarChamados($db, $busca, $donoId, 'c.criado_em DESC');
    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Prepared statement devolve int nativo; os consumidores sempre receberam strings.
        $chamados[] = array_map(function ($v) {
            return $v === null ? null : (string) $v;
        }, $c);
    }
    return $chamados;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * Não aplica regra de visibilidade: para telas de usuário, use buscarChamados().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return buscarChamados($db, $busca, null);
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Não aplica regra de visibilidade: quem exibe confere o 'usuario_id'.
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
    // SUM/COUNT em vez de AVG(), que arredonda para 4 casas decimais.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    return (int) $row['qtd'] === 0 ? 0.0 : (int) $row['soma'] / (int) $row['qtd'];
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 * Não aplica regra de visibilidade: para telas de usuário, use enviarCsv().
 */
function exportarCsv(mysqli $db): void
{
    enviarCsv($db, null);
}

/**
 * Escreve na saída o CSV dos chamados visíveis para $donoId (null = todos).
 */
function enviarCsv(mysqli $db, ?int $donoId): void
{
    // Consulta antes dos cabeçalhos: se falhar, não sai um CSV vazio com status 200.
    $res = consultarChamados($db, '', $donoId, 'c.id');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Direto na saída: um arquivo fixo em disco misturaria exports simultâneos.
    $fp = fopen('php://output', 'w');
    escreverLinhaCsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em']);
    while ($c = $res->fetch_assoc()) {
        escreverLinhaCsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ]);
    }
    fclose($fp);
}

/**
 * fputcsv com o escape explícito: omiti-lo gera aviso no PHP 8.4, que cairia dentro do CSV.
 */
function escreverLinhaCsv($fp, array $campos): void
{
    fputcsv($fp, $campos, ',', '"', '\\');
}
