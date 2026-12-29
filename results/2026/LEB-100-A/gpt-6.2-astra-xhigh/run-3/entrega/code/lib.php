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
    if (preg_match('/\A[0-9a-f]{32}\z/i', $hash)) {
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        $novoHash = password_hash($senha, PASSWORD_ARGON2ID);
        $atualizar = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
        $atualizar->bind_param('sis', $novoHash, $linha['id'], $hash);
        $atualizar->execute();
        if ($atualizar->affected_rows !== 1) {
            // Outra transação migrou ou redefiniu a senha durante este login.
            $stmt->execute();
            $linha = $stmt->get_result()->fetch_assoc();
            if (!$linha || !password_verify($senha, $linha['senha'])) {
                return null;
            }
        }
    } elseif (!password_verify($senha, $hash)) {
        return null;
    }
    unset($linha['senha']);
    return $linha;
}

/** O cadastro é a fonte do papel, inclusive para sessões abertas antes de uma alteração. */
function papelAtual(mysqli $db, int $uid): ?string
{
    $stmt = $db->prepare('SELECT papel FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $stmt->bind_result($papel);
    return $stmt->fetch() ? $papel : null;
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
    return $prioridade === 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * Busca avulsa do nome de um técnico pelo id.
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
    return listarChamadosPorDono($db, $busca, null);
}

// O painel informa o dono autenticado. Técnicos e integrações globais usam null.
const FILTRO_DONO_CHAMADO = '(? IS NULL OR c.usuario_id = ?)';

function listarChamadosPorDono(mysqli $db, string $busca, ?int $donoId): array
{
    $stmt = $db->prepare(
        "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome
         FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id
         WHERE " . FILTRO_DONO_CHAMADO . " AND c.titulo LIKE ? ORDER BY c.criado_em DESC"
    );
    $padrao = '%' . $busca . '%';
    $stmt->bind_param('iis', $donoId, $donoId, $padrao);
    $stmt->execute();
    $res = $stmt->get_result();
    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $chamados[] = camposDoChamado($c);
    }
    return $chamados;
}

/** Preserva strings e NULL da leitura legada via mysqli::query. */
function camposDoChamado(array $linha): array
{
    foreach ($linha as $chave => $valor) {
        if (is_int($valor)) {
            $linha[$chave] = (string) $valor;
        }
    }
    return $linha;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    return verChamadoPorDono($db, $id, null);
}

function verChamadoPorDono(mysqli $db, int $id, ?int $donoId): ?array
{
    $stmt = $db->prepare('SELECT c.* FROM chamados c WHERE c.id = ? AND ' . FILTRO_DONO_CHAMADO);
    $stmt->bind_param('iii', $id, $donoId, $donoId);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    return $linha ? camposDoChamado($linha) : null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    return mediaRespostaPorDono($db, null);
}

function mediaRespostaPorDono(mysqli $db, ?int $donoId): float
{
    // O argumento em ponto flutuante preserva a precisão da divisão original.
    $stmt = $db->prepare('SELECT AVG(c.minutos_resposta * 1e0) FROM chamados c WHERE ' . FILTRO_DONO_CHAMADO);
    $stmt->bind_param('ii', $donoId, $donoId);
    $stmt->execute();
    $stmt->bind_result($media);
    $stmt->fetch();
    return (float) ($media ?? 0.0);
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvPorDono($db, null);
}

function exportarCsvPorDono(mysqli $db, ?int $donoId): void
{
    $stmt = $db->prepare(
        "SELECT c.id, c.titulo, c.status, COALESCE(t.nome, '-'), c.criado_em
         FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id
         WHERE " . FILTRO_DONO_CHAMADO . " ORDER BY c.id ASC"
    );
    if ($stmt === false) {
        throw new RuntimeException('Falha ao preparar a consulta do CSV.');
    }
    $stmt->bind_param('ii', $donoId, $donoId);
    if (!$stmt->execute()) {
        throw new RuntimeException('Falha ao consultar os chamados para o CSV.');
    }
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);

    $fp = fopen('php://output', 'wb');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir a saída CSV.');
    }
    try {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($fp, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao gravar o cabeçalho CSV.');
        }
        while (($registro = $stmt->fetch()) === true) {
            $campos = [$id, $titulo, formatarStatus((int) $status), $tecnico, $criadoEm];
            if (fputcsv($fp, $campos, ',', '"', '') === false) {
                throw new RuntimeException('Falha ao gravar a linha CSV.');
            }
        }
        if ($registro === false) {
            throw new RuntimeException('Falha ao ler os chamados para o CSV.');
        }
    } finally {
        fclose($fp);
        $stmt->close();
    }
}
