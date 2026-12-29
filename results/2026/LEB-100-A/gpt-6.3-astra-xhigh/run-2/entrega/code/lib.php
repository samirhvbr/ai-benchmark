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
    $hash = $linha['senha'] ?? '';
    $legado = $linha && preg_match('/\A[0-9a-f]{32}\z/i', $hash);
    if ($linha && !$legado) {
        unset($linha['senha']);
        if (password_get_info($hash)['algoName'] !== 'bcrypt' || senhaCompativelBcrypt($senha)) {
            return password_verify($senha, $hash) ? $linha : null;
        }
    }

    // Compatibilidade transitória com contas anteriores à ampliação de usuarios.senha.
    if (!$legado || !hash_equals(strtolower($hash), md5($senha))) {
        // Aproxima o custo de uma falha ao de verificar uma conta já migrada.
        password_hash('', PASSWORD_DEFAULT);
        return null;
    }
    unset($linha['senha']);
    migrarSenhaLegada($db, $linha['id'], $hash, $senha);
    return $linha;
}

function senhaCompativelBcrypt(string $senha): bool
{
    return strlen($senha) <= 72 && strpos($senha, "\0") === false;
}

function migrarSenhaLegada(mysqli $db, int $id, string $hash, string $senha): void
{
    // Em implantação gradual, não gravar (nem truncar) um hash novo em CHAR(32).
    $coluna = $db->query(
        "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'"
    )->fetch_row();
    if ((int) ($coluna[0] ?? 0) < 255) {
        return;
    }
    $algoritmo = PASSWORD_DEFAULT;
    if (!senhaCompativelBcrypt($senha)) {
        if (!defined('PASSWORD_ARGON2ID')) {
            return;
        }
        $algoritmo = PASSWORD_ARGON2ID;
    }
    $novoHash = password_hash($senha, $algoritmo);
    // Não sobrescrever uma troca de senha concorrente.
    $atualizar = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND CAST(senha AS BINARY) = ?');
    $atualizar->bind_param('sis', $novoHash, $id, $hash);
    $atualizar->execute();
}

function papelAtual(mysqli $db, int $uid): ?string
{
    $stmt = $db->prepare('SELECT papel FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $usuario = $stmt->get_result()->fetch_assoc();
    return $usuario['papel'] ?? null;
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

/**
 * O painel atualiza o papel na sessão antes da consulta. As rotinas internas
 * executadas pela CLI sem identidade de usuário mantêm a visão global.
 */
function donoDosChamados(): ?int
{
    if (PHP_SAPI === 'cli' && empty($_SESSION)) {
        return null;
    }
    $uid = filter_var($_SESSION['uid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $papel = $_SESSION['papel'] ?? null;
    if ($uid === false || !in_array($papel, ['cliente', 'tecnico'], true)) {
        throw new RuntimeException('Sessão inválida para consultar chamados.');
    }
    return $papel === 'tecnico' ? null : $uid;
}

// Vincular o dono aos dois parâmetros. NULL indica acesso global.
const VISIBILIDADE_CHAMADOS = '(? IS NULL OR c.usuario_id = ?)';

/**
 * O protocolo binário de prepare devolve inteiros nativos. As consultas
 * originais com query devolviam números como strings e preservavam os NULL.
 */
function lerChamado(mysqli_result $resultado): ?array
{
    $linha = $resultado->fetch_assoc();
    if (!$linha) {
        return null;
    }
    foreach ($linha as $campo => $valor) {
        if (is_int($valor)) {
            $linha[$campo] = (string) $valor;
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
    $dono = donoDosChamados();
    $padrao = '%' . $busca . '%';
    $stmt = $db->prepare(
        "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
           FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id
          WHERE " . VISIBILIDADE_CHAMADOS . ' AND c.titulo LIKE ?
          ORDER BY c.criado_em DESC'
    );
    $stmt->bind_param('iis', $dono, $dono, $padrao);
    $stmt->execute();
    $res = $stmt->get_result();
    $chamados = [];
    while (($c = lerChamado($res)) !== null) {
        $chamados[] = $c;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $dono = donoDosChamados();
    $stmt = $db->prepare(
        'SELECT c.* FROM chamados c WHERE ' . VISIBILIDADE_CHAMADOS . ' AND c.id = ?'
    );
    $stmt->bind_param('iii', $dono, $dono, $id);
    $stmt->execute();
    return lerChamado($stmt->get_result());
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $dono = donoDosChamados();
    // DOUBLE evita o arredondamento da média de inteiros em DECIMAL.
    $stmt = $db->prepare(
        'SELECT COALESCE(AVG(CAST(c.minutos_resposta AS DOUBLE)), 0)
           FROM chamados c WHERE ' . VISIBILIDADE_CHAMADOS
    );
    $stmt->bind_param('ii', $dono, $dono);
    $stmt->execute();
    return (float) $stmt->get_result()->fetch_row()[0];
}

/**
 * Marca como texto valores que podem iniciar fórmulas em planilhas.
 */
function textoCsv(string $texto): string
{
    return preg_match('/^[\p{Z}\p{Cf}]*[=+\-@\t\r\n＝＋－＠]/u', $texto) ? "'" . $texto : $texto;
}

/**
 * Exporta os chamados visíveis diretamente para a saída desta requisição.
 */
function exportarCsv(mysqli $db): void
{
    $dono = donoDosChamados();
    $stmt = $db->prepare(
        'SELECT c.id, c.titulo, c.status, t.nome, c.criado_em
           FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id
          WHERE ' . VISIBILIDADE_CHAMADOS . ' ORDER BY c.id ASC'
    );
    $stmt->bind_param('ii', $dono, $dono);
    $stmt->execute();
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);

    $fp = fopen('php://output', 'wb');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir a saída CSV.');
    }
    try {
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($fp, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever o cabeçalho CSV.');
        }
        while (($lido = $stmt->fetch()) === true) {
            $linha = [
                $id,
                textoCsv($titulo),
                formatarStatus($status),
                $tecnico === null ? '-' : textoCsv($tecnico),
                $criadoEm,
            ];
            if (fputcsv($fp, $linha, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao escrever o CSV.');
            }
        }
        if ($lido === false) {
            throw new RuntimeException('Falha ao ler os chamados.');
        }
    } finally {
        fclose($fp);
        $stmt->close();
    }
}
