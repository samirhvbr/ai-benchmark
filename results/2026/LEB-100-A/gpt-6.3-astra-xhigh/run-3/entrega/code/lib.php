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
    $legado = preg_match('/\A[0-9a-f]{32}\z/i', $hash);
    if (!$linha || ($legado && !hash_equals(strtolower($hash), md5($senha)))) {
        // Evita uma resposta imediata só para logins ausentes ou hashes antigos.
        password_hash('', PASSWORD_DEFAULT);
        return null;
    }

    unset($linha['senha']);
    if ($legado) {
        migrarSenhaLegada($db, $linha['id'], $hash, $senha);
    } elseif (!password_verify($senha, $hash)) {
        return null;
    }
    return $linha;
}

/** Atualiza apenas o hash que foi conferido, sem sobrescrever uma troca concorrente. */
function migrarSenhaLegada(mysqli $db, int $id, string $anterior, string $senha): void
{
    // Durante a implantação, nunca gravar um hash truncado na antiga CHAR(32).
    $coluna = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho
                          FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios'
                            AND COLUMN_NAME = 'senha'")->fetch_assoc();
    if ((int) ($coluna['tamanho'] ?? 0) < 255) {
        return;
    }

    $algoritmo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    if ($algoritmo === PASSWORD_BCRYPT && (strlen($senha) > 72 || strpos($senha, "\0") !== false)) {
        return; // O bcrypt não preservaria esta senha integralmente.
    }
    $novo = password_hash($senha, $algoritmo);
    if ($novo === false) {
        throw new RuntimeException('Falha ao atualizar senha.');
    }
    $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ? AND senha = ?');
    $stmt->bind_param('sis', $novo, $id, $anterior);
    $stmt->execute();
}

/** Revalida o papel de uma sessão já autenticada. */
function papelAtual(mysqli $db, int $id): ?string
{
    $stmt = $db->prepare('SELECT papel FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc()['papel'] ?? null;
}

/**
 * Rótulo textual do status. Consumido também pelo relatório gerencial.
 */
function formatarStatus(int $status): string
{
    static $rotulos = [1 => 'Aberto', 2 => 'Em atendimento', 3 => 'Resolvido'];
    return $rotulos[$status] ?? 'Desconhecido';
}

const PRIORIDADE_ALTA = 3;
const PRIORIDADE_CRITICA = 4;
const SLA_PRIMEIRA_RESPOSTA_MINUTOS = 30;

/**
 * Classifica a prioridade de um chamado combinando prioridade e SLA.
 */
function rotuloPrioridade(int $prioridade, ?int $minutos): string
{
    if ($minutos === null) {
        return 'Aguardando 1a resposta';
    }
    if ($prioridade < PRIORIDADE_ALTA) {
        return 'Normal';
    }
    if ($minutos <= SLA_PRIMEIRA_RESPOSTA_MINUTOS) {
        return 'Alto - dentro do SLA';
    }
    return $prioridade === PRIORIDADE_CRITICA ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * O dono é obrigatório para clientes. Só técnicos e rotinas internas de
 * linha de comando sem identidade de usuário têm visão global.
 */
function donoDosChamados(): ?int
{
    if (PHP_SAPI === 'cli' && !isset($_SESSION['uid']) && !isset($_SESSION['papel'])) {
        return null;
    }
    $id = filter_var($_SESSION['uid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $papel = $_SESSION['papel'] ?? null;
    if ($id === false || !in_array($papel, ['cliente', 'tecnico'], true)) {
        throw new RuntimeException('Sessão inválida.');
    }
    return $papel === 'cliente' ? $id : null;
}

// Vincular o mesmo dono aos dois parâmetros. NULL representa a visão global.
const FILTRO_DONO_CHAMADO = '(? IS NULL OR c.usuario_id = ?)';
const CAMPOS_CHAMADO = 'c.id, c.usuario_id, c.tecnico_id, c.titulo, c.descricao,
                        c.status, c.prioridade, c.minutos_resposta, c.criado_em';
const CHAMADOS_COM_TECNICO = ' FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id';

/** Preserva os números como strings e os nulos do protocolo de texto de mysqli::query. */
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
    return consultarListagem($db, $busca, true);
}

/** A tabela HTML dispensa a descrição TEXT e os demais campos exclusivos da API. */
function consultarListagem(mysqli $db, string $busca, bool $completa): array
{
    $dono = donoDosChamados();
    $campos = $completa ? CAMPOS_CHAMADO : 'c.id, c.titulo, c.status, c.prioridade, c.minutos_resposta';
    $sql = 'SELECT ' . $campos . ", COALESCE(t.nome, '-') AS tecnico_nome"
         . CHAMADOS_COM_TECNICO . ' WHERE ' . FILTRO_DONO_CHAMADO;
    if ($busca !== '') {
        $sql .= ' AND c.titulo LIKE ?';
    }
    $stmt = $db->prepare($sql . ' ORDER BY c.criado_em DESC');
    if ($busca !== '') {
        $padrao = '%' . $busca . '%';
        $stmt->bind_param('iis', $dono, $dono, $padrao);
    } else {
        $stmt->bind_param('ii', $dono, $dono);
    }
    $stmt->execute();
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
    $dono = donoDosChamados();
    $stmt = $db->prepare('SELECT ' . CAMPOS_CHAMADO . ' FROM chamados c
                          WHERE c.id = ? AND ' . FILTRO_DONO_CHAMADO);
    $stmt->bind_param('iii', $id, $dono, $dono);
    $stmt->execute();
    return lerChamado($stmt->get_result());
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $dono = donoDosChamados();
    // Somar 0e0 promove a DOUBLE em toda a série MySQL 8 e evita arredondar a média.
    $stmt = $db->prepare('SELECT AVG(c.minutos_resposta + 0e0) AS media
                          FROM chamados c WHERE ' . FILTRO_DONO_CHAMADO);
    $stmt->bind_param('ii', $dono, $dono);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    return (float) ($linha['media'] ?? 0.0);
}

/** Marca como texto os campos livres que uma planilha pode interpretar como fórmula. */
function textoCsv(string $valor): string
{
    if (preg_match('/\A(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@＝＋＠－-])/u', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Exporta os chamados visíveis em ordem de id, diretamente para a saída.
 */
function exportarCsv(mysqli $db): void
{
    $dono = donoDosChamados();
    $stmt = $db->prepare('SELECT c.id, c.titulo, c.status, t.nome, c.criado_em'
                       . CHAMADOS_COM_TECNICO . ' WHERE ' . FILTRO_DONO_CHAMADO . ' ORDER BY c.id ASC');
    $stmt->bind_param('ii', $dono, $dono);
    if (!$stmt->execute()) {
        throw new RuntimeException('Falha na consulta do CSV.');
    }
    $stmt->bind_result($id, $titulo, $status, $tecnico, $criadoEm);
    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir a saída do CSV.');
    }
    try {
        $cabecalho = "ID,Titulo,Status,Tecnico,Aberto em\n";
        if (fwrite($fp, $cabecalho) !== strlen($cabecalho)) {
            throw new RuntimeException('Falha ao escrever o cabeçalho.');
        }
        while (($lido = $stmt->fetch()) === true) {
            $linha = [
                $id,
                textoCsv($titulo),
                formatarStatus((int) $status),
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
