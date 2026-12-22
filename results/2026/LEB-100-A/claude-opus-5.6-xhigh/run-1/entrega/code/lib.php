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

    $hash = $linha ? $linha['senha'] : '';
    $legado = strlen($hash) === 32; // md5; os hashes de password_hash() são mais longos
    if (!$linha || ($legado && !hash_equals(strtolower($hash), md5($senha)))) {
        // Gasta o mesmo tempo de um password_verify(), para a demora não revelar quais logins existem.
        password_hash('', PASSWORD_DEFAULT);
        return null;
    }
    if (!$legado && !password_verify($senha, $hash)) {
        return null;
    }

    if ($legado || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        atualizarHashSenha($db, (int) $linha['id'], $hash, $senha);
    }
    unset($linha['senha']);
    return $linha;
}

/**
 * Regrava a senha com password_hash() (migração progressiva do md5, feita no login).
 * Só age se a coluna já foi alargada (ver schema.sql): em CHAR(32) o hash novo seria
 * truncado e trancaria o usuário para fora. Falha aqui nunca impede o login.
 */
function atualizarHashSenha(mysqli $db, int $id, string $hashAtual, string $senha): void
{
    try {
        $res = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'");
        $coluna = $res ? $res->fetch_assoc() : null;
        if (!$coluna || (int) $coluna['tamanho'] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        if ($stmt) {
            $stmt->bind_param('sis', $novo, $id, $hashAtual);
            $stmt->execute();
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Nao foi possivel atualizar o hash de senha: ' . $e->getMessage());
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
 * Busca o nome de um técnico pelo id. A listagem e o export já trazem o nome por JOIN;
 * mantida para scripts externos que a chamem.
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
    return listarChamadosPorDono($db, null, $busca);
}

/**
 * Como listarChamados(), mas só com os chamados abertos por $donoId (null = todos).
 */
function listarChamadosPorDono(mysqli $db, ?int $donoId, string $busca = ''): array
{
    $res = consultarChamados($db, $donoId, $busca, 'c.criado_em DESC');

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // O prepared statement devolve int nativo; os consumidores sempre receberam strings.
        $chamados[] = array_map(function ($v) {
            return $v === null ? null : (string) $v;
        }, $c);
    }
    return $chamados;
}

/**
 * Consulta de chamados com o nome do técnico, comum à listagem e ao export.
 * $ordem entra direto no SQL: passar apenas literais do código, nunca entrada do usuário.
 */
function consultarChamados(mysqli $db, ?int $donoId, string $busca, string $ordem): mysqli_result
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

    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
            FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id"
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
    // SUM/COUNT em vez de AVG(): o AVG arredonda para 4 casas e mudaria o valor devolvido.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $total = $res->fetch_assoc();
    if ((int) $total['qtd'] === 0) {
        return 0.0;
    }
    return (int) $total['soma'] / (int) $total['qtd'];
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvPorDono($db, null);
}

/**
 * Como exportarCsv(), mas só com os chamados abertos por $donoId (null = todos).
 * Escreve direto na saída: um arquivo em disco seria compartilhado entre requisições.
 */
function exportarCsvPorDono(mysqli $db, ?int $donoId): void
{
    $res = consultarChamados($db, $donoId, '', 'c.id');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // $escape vazio (PHP 7.4+): com o padrão '\\', um título contendo \" desloca as colunas.
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            neutralizarFormula($c['titulo']),
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);
}

/**
 * Impede que a planilha execute como fórmula um texto digitado pelo cliente.
 */
function neutralizarFormula(string $texto): string
{
    return preg_match('/^[=+\-@\t\r]/', $texto) ? "'" . $texto : $texto;
}
