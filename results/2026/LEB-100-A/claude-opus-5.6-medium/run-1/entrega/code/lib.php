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

    $gravada = $linha['senha'];
    unset($linha['senha']);

    if (preg_match('/^[0-9a-f]{32}$/i', $gravada)) {
        if (!hash_equals(strtolower($gravada), md5($senha))) {
            return null;
        }
        migrarSenha($db, (int) $linha['id'], $senha, $gravada);
        return $linha;
    }
    return password_verify($senha, $gravada) ? $linha : null;
}

/**
 * Troca o md5 legado por password_hash() após um login válido.
 * Só grava se a coluna já foi ampliada (ver schema.sql): em CHAR(32) o hash seria
 * truncado e o usuário perderia o acesso. Uma falha aqui nunca impede o login.
 */
function migrarSenha(mysqli $db, int $id, string $senha, string $md5Atual): void
{
    try {
        $res = $db->query(
            "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'"
        );
        $coluna = $res ? $res->fetch_row() : null;
        if (!$coluna || (int) $coluna[0] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        if (!$stmt) {
            error_log('Painel de Chamados: falha ao migrar senha: ' . $db->error);
            return;
        }
        $stmt->bind_param('sis', $novo, $id, $md5Atual);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('Painel de Chamados: falha ao migrar senha: ' . $e->getMessage());
    }
}

/**
 * Lê um parâmetro de requisição como texto; ausente ou em forma de array vira ''.
 */
function textoParam(array $origem, string $nome): string
{
    $valor = $origem[$nome] ?? '';
    return is_string($valor) ? $valor : '';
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
 * Busca o nome de um técnico pelo id.
 * O painel resolve o nome por JOIN; mantida para scripts que incluam este arquivo.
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
    return buscarChamados($db, $busca, null);
}

/**
 * Consulta da listagem. $donoId restringe aos chamados abertos por esse usuário;
 * null não restringe (técnicos e rotinas internas).
 */
function buscarChamados(mysqli $db, string $busca, ?int $donoId): array
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
              FROM chamados c
              LEFT JOIN usuarios t ON t.id = c.tecnico_id
             WHERE c.titulo LIKE ?";
    $filtro = '%' . $busca . '%';
    if ($donoId !== null) {
        $sql .= ' AND c.usuario_id = ?';
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($donoId !== null) {
        $stmt->bind_param('si', $filtro, $donoId);
    } else {
        $stmt->bind_param('s', $filtro);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Prepared statement devolve inteiros nativos; os consumidores recebem texto.
        $chamados[] = array_map(function ($v) {
            return $v === null ? null : (string) $v;
        }, $c);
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
    // COUNT(coluna) ignora NULL; sem nenhuma resposta ainda, a média é 0.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $r = $res->fetch_assoc();
    return (int) $r['qtd'] > 0 ? (int) $r['soma'] / (int) $r['qtd'] : 0.0;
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
 * Escreve o CSV direto na saída, sem arquivo intermediário.
 * $donoId tem o mesmo significado que em buscarChamados().
 */
function escreverCsv(mysqli $db, ?int $donoId): void
{
    $sql = "SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(t.nome, '-') AS tecnico_nome
              FROM chamados c
              LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    if ($donoId !== null) {
        $sql .= ' WHERE c.usuario_id = ' . $donoId;
    }
    $res = $db->query($sql . ' ORDER BY c.id');
    if ($res === false) {
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Separador, aspas e escape explícitos: são os padrões de sempre, mas o PHP 8.4
    // emite aviso de depreciação quando o escape é omitido.
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            neutralizarFormula($c['titulo']),
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($fp);
}

/**
 * Evita que um título digitado pelo cliente seja executado como fórmula na planilha.
 */
function neutralizarFormula(string $texto): string
{
    return preg_match('/^[=+\-@\t\r]/', $texto) ? "'" . $texto : $texto;
}
