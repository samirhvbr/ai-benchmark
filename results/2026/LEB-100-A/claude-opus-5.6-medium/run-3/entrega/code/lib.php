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
        // Hash md5 legado: aceita e aproveita a senha em claro para migrar.
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        migrarHashSenha($db, (int) $linha['id'], $hash, $senha);
        return $linha;
    }
    return password_verify($senha, $hash) ? $linha : null;
}

/**
 * Troca o md5 legado por password_hash(). Só age se a coluna já foi alargada
 * (ver schema.sql): em CHAR(32) o hash seria truncado e o usuário perderia o
 * acesso. Uma falha aqui nunca impede o login.
 */
function migrarHashSenha(mysqli $db, int $id, string $hashAtual, string $senha): void
{
    try {
        $res = $db->query(
            'SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'"
        );
        $coluna = $res->fetch_assoc();
        if (!$coluna || (int) $coluna['tamanho'] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        $stmt->bind_param('sis', $novo, $id, $hashAtual);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('Falha ao migrar hash de senha do usuario ' . $id . ': ' . $e->getMessage());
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
 * Busca o nome de um técnico pelo id. A listagem e o export já trazem o nome
 * via JOIN; mantida para os scripts externos que incluem este arquivo.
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
 * Consulta única de chamados + nome do técnico. $donoId null = sem restrição.
 * $ordem é sempre um literal deste arquivo, nunca entrada do usuário.
 */
function consultarChamados(mysqli $db, string $ordem, ?int $donoId = null, string $busca = ''): mysqli_result
{
    $filtros = [];
    $tipos = '';
    $valores = [];
    if ($donoId !== null) {
        $filtros[] = 'c.usuario_id = ?';
        $tipos .= 'i';
        $valores[] = $donoId;
    }
    if ($busca !== '') {
        $filtros[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $valores[] = '%' . $busca . '%';
    }

    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id'
         . ($filtros ? ' WHERE ' . implode(' AND ', $filtros) : '')
         . ' ORDER BY ' . $ordem;
    $stmt = $db->prepare($sql);
    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * Não aplica regra de visibilidade: para clientes, use listarChamadosVisiveis().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosVisiveis($db, null, $busca);
}

/**
 * Como listarChamados(), restrita aos chamados abertos por $donoId (null = todos).
 */
function listarChamadosVisiveis(mysqli $db, ?int $donoId, string $busca = ''): array
{
    $res = consultarChamados($db, 'c.criado_em DESC', $donoId, $busca);

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Prepared statement devolve int nativo; os consumidores sempre receberam string.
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
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    return (int) $row['qtd'] > 0 ? $row['soma'] / $row['qtd'] : 0.0;
}

/**
 * Exporta todos os chamados para CSV, direto na saída.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    enviarCsv($db, null, false);
}

/**
 * Escreve o CSV dos chamados de $donoId (null = todos).
 * $paraPlanilha neutraliza títulos que o Excel/LibreOffice executaria como fórmula.
 */
function enviarCsv(mysqli $db, ?int $donoId, bool $paraPlanilha): void
{
    // Consulta antes dos cabeçalhos: se falhar, não sai um download truncado.
    $res = consultarChamados($db, 'c.id', $donoId);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    $fp = fopen('php://output', 'w');
    // Separadores explícitos: o PHP 8.4 deprecia omitir o escape. Mesmos valores de sempre.
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        $titulo = $c['titulo'];
        if ($paraPlanilha && preg_match('/^[=+\-@\t\r\n]/', $titulo)) {
            $titulo = "'" . $titulo;
        }
        fputcsv($fp, [
            $c['id'],
            $titulo,
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($fp);
}
