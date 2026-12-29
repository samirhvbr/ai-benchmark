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
    $resultado = $stmt->get_result();
    $linha = $resultado->fetch_assoc();
    if (!$linha) {
        return null;
    }

    $hash = $linha['senha'];
    unset($linha['senha']);
    if (!preg_match('/^[a-f0-9]{32}$/iD', $hash)) {
        return password_verify($senha, $hash) ? $linha : null;
    }

    // Só registros legados. Nunca grave um hash longo no antigo CHAR(32).
    if (!hash_equals(strtolower($hash), md5($senha))) {
        return null;
    }
    // O tamanho do campo vem em bytes. CHAR(32) ocupa no máximo 128 em utf8mb4.
    if ($resultado->fetch_field_direct(3)->length < 255) {
        return $linha;
    }
    $algoritmo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    // Bcrypt não preserva senhas com NUL ou mais de 72 bytes.
    if ($algoritmo === PASSWORD_BCRYPT && (strlen($senha) > 72 || strpos($senha, "\0") !== false)) {
        return $linha;
    }
    $novo = password_hash($senha, $algoritmo);
    if ($novo === false) {
        throw new RuntimeException('Falha ao atualizar a senha.');
    }
    // Não sobrescrever uma troca de senha concorrente.
    $troca = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND CAST(senha AS BINARY) = ?');
    $troca->bind_param('sis', $novo, $linha['id'], $hash);
    $troca->execute();
    return $linha;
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
 * As rotinas internas de linha de comando sem sessão operam sobre o conjunto
 * completo. Na web, apenas um técnico autenticado tem esse mesmo alcance.
 */
function donoDosChamados(): ?int
{
    if (PHP_SAPI === 'cli' && session_status() !== PHP_SESSION_ACTIVE && empty($_SESSION)) {
        return null;
    }
    $uid = $_SESSION['uid'] ?? null;
    $papel = $_SESSION['papel'] ?? null;
    if (!is_int($uid) || $uid <= 0 || !in_array($papel, ['cliente', 'tecnico'], true)) {
        throw new RuntimeException('Sessão inválida.');
    }
    return $papel === 'tecnico' ? null : $uid;
}

/**
 * Aplica a mesma regra de visibilidade a todas as leituras de chamados.
 * Os dois trechos SQL são internos. Dados externos vão só nos parâmetros.
 */
function consultarChamados(mysqli $db, string $select, string $sufixo = '', string $tipos = '', ...$valores): mysqli_stmt
{
    $dono = donoDosChamados();
    $stmt = $db->prepare($select . ' WHERE (? IS NULL OR c.usuario_id = ?) ' . $sufixo);
    if (!$stmt || !$stmt->bind_param('ii' . $tipos, $dono, $dono, ...$valores) || !$stmt->execute()) {
        throw new RuntimeException('Falha ao consultar chamados.');
    }
    return $stmt;
}

/** Preserva os campos numéricos como strings, como em mysqli::query(). */
function lerChamado(mysqli_result $resultado): ?array
{
    $linha = $resultado->fetch_assoc();
    if (!$linha) {
        return null;
    }
    foreach ($linha as $chave => $valor) {
        if (is_int($valor)) {
            $linha[$chave] = (string) $valor;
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
    $select = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
               FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    $ordem = 'ORDER BY c.criado_em DESC';
    $stmt = $busca === ''
        ? consultarChamados($db, $select, $ordem)
        : consultarChamados($db, $select, 'AND c.titulo LIKE ? ' . $ordem, 's', '%' . $busca . '%');
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = lerChamado($res)) {
        $chamados[] = $c;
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
    // AVG ignora NULL. O fator 1e0 evita arredondar a média para DECIMAL de quatro casas.
    $stmt = consultarChamados($db, 'SELECT COALESCE(AVG(c.minutos_resposta * 1e0), 0) FROM chamados c');
    return (float) $stmt->get_result()->fetch_row()[0];
}

/** Evita que uma planilha interprete texto como fórmula. O hífen isolado indica ausência de técnico. */
function textoCsv(string $texto): string
{
    if ($texto !== '-' && preg_match('/^[ ]*[=+@\-\t\r\n]/', $texto)) {
        return "'" . $texto;
    }
    return $texto;
}

/**
 * Exporta os chamados visíveis diretamente para a saída desta requisição.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $stmt = consultarChamados(
        $db,
        "SELECT c.id, c.titulo, c.status, COALESCE(t.nome, '-'), c.criado_em
         FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id",
        'ORDER BY c.id ASC'
    );
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);
    $fp = fopen('php://output', 'wb');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir a saída CSV.');
    }
    try {
        if (PHP_SAPI !== 'cli') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="chamados.csv"');
        }
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($fp, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever o cabeçalho CSV.');
        }
        while (($lido = $stmt->fetch()) !== null) {
            if (!$lido) {
                throw new RuntimeException('Falha ao ler os chamados.');
            }
            $linha = [$id, textoCsv($titulo), formatarStatus($status), textoCsv($tecnico), $criadoEm];
            if (fputcsv($fp, $linha, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao escrever o CSV.');
            }
        }
    } finally {
        fclose($fp);
        $stmt->close();
    }
}
