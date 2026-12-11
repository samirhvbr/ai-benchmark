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
    $incompativelComBcrypt = strlen($senha) > 72 || strpos($senha, "\0") !== false;
    if ($incompativelComBcrypt && password_get_info($hash)['algo'] === PASSWORD_BCRYPT) {
        return null;
    }
    $legado = strlen($hash) === 32 && ctype_xdigit($hash);
    $valida = $legado ? hash_equals(strtolower($hash), md5($senha)) : password_verify($senha, $hash);
    if (!$valida) {
        return null;
    }

    $algoritmo = PASSWORD_DEFAULT;
    if ($incompativelComBcrypt && $algoritmo === PASSWORD_BCRYPT) {
        if (!defined('PASSWORD_ARGON2ID')) {
            return $linha;
        }
        $algoritmo = PASSWORD_ARGON2ID;
    }
    if ($legado || password_needs_rehash($hash, $algoritmo)) {
        atualizarHashUsuario($db, $linha['id'], $hash, password_hash($senha, $algoritmo));
    }
    return $linha;
}

function atualizarHashUsuario(mysqli $db, int $id, string $anterior, string $novo): void
{
    $limite = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'")
                 ->fetch_row();
    if (!$limite || (int) $limite[0] < strlen($novo)) {
        return;
    }
    $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND CAST(senha AS BINARY) = ?');
    $stmt->bind_param('sis', $novo, $id, $anterior);
    $stmt->execute();
}

/**
 * Rótulo textual do status. Consumido também pelo relatório gerencial.
 */
function formatarStatus(int $status): string
{
    $rotulos = [1 => 'Aberto', 2 => 'Em atendimento', 3 => 'Resolvido'];
    return $rotulos[$status] ?? 'Desconhecido';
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
    return $prioridade === 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

function clienteDosChamados(): ?int
{
    if (PHP_SAPI === 'cli' && !isset($_SESSION)) {
        return null;
    }
    $uid = $_SESSION['uid'] ?? null;
    $papel = $_SESSION['papel'] ?? null;
    if (!is_int($uid) || $uid <= 0 || !in_array($papel, ['cliente', 'tecnico'], true)) {
        throw new RuntimeException('Sessao invalida.');
    }
    return $papel === 'cliente' ? $uid : null;
}

function consultarChamados(mysqli $db, string $select, string $sufixo = '', string $tipos = '', ...$valores): mysqli_stmt
{
    $cliente = clienteDosChamados();
    $stmt = $db->prepare($select . ' WHERE (c.usuario_id = ? OR ? IS NULL) ' . $sufixo);
    if (!$stmt || !$stmt->bind_param('ii' . $tipos, $cliente, $cliente, ...$valores) || !$stmt->execute()) {
        throw new RuntimeException('Falha na consulta de chamados.');
    }
    return $stmt;
}

function lerChamado(mysqli_result $resultado): ?array
{
    $linha = $resultado->fetch_assoc();
    if (!$linha) {
        return null;
    }
    foreach ($linha as $coluna => $valor) {
        if (is_int($valor)) {
            $linha[$coluna] = (string) $valor;
        }
    }
    return $linha;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
            FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    $ordem = 'ORDER BY c.criado_em DESC';
    $stmt = $busca === ''
        ? consultarChamados($db, $sql, $ordem)
        : consultarChamados($db, $sql, 'AND c.titulo LIKE ? ' . $ordem, 's', '%' . $busca . '%');
    $res = $stmt->get_result();

    $chamados = [];
    while ($chamado = lerChamado($res)) {
        $chamados[] = $chamado;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = consultarChamados($db, 'SELECT c.* FROM chamados c', 'AND c.id = ?', 'i', $id);
    return lerChamado($stmt->get_result());
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $stmt = consultarChamados($db, 'SELECT SUM(c.minutos_resposta) AS soma, COUNT(c.minutos_resposta) AS qtd
                                    FROM chamados c');
    $totais = $stmt->get_result()->fetch_assoc();
    $qtd = (int) $totais['qtd'];
    return $qtd > 0 ? (float) $totais['soma'] / $qtd : 0.0;
}

function textoCsv(string $valor): string
{
    if ($valor !== '-' && preg_match('/^(?:[\t\r\n]|\s*[=+@-])/', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Exporta os chamados visíveis para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $sql = "SELECT c.id, c.titulo, c.status, COALESCE(t.nome, '-'), c.criado_em
            FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    $stmt = consultarChamados($db, $sql, 'ORDER BY c.id ASC');
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);
    $fp = fopen('php://output', 'wb');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir a saida CSV.');
    }
    try {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($fp, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever o cabecalho CSV.');
        }
        while (($recebido = $stmt->fetch()) === true) {
            $linha = [$id, textoCsv($titulo), formatarStatus((int) $status), textoCsv($tecnico), $criadoEm];
            if (fputcsv($fp, $linha, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao escrever uma linha do CSV.');
            }
        }
        if ($recebido === false) {
            throw new RuntimeException('Falha ao ler os chamados para o CSV.');
        }
    } finally {
        fclose($fp);
    }
}
