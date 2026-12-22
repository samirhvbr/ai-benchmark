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
    if (!$linha || !senhaConfere($senha, $linha['senha'])) {
        return null;
    }
    atualizarHashLegado($db, (int) $linha['id'], $senha, $linha['senha']);
    unset($linha['senha']);
    return $linha;
}

/**
 * Aceita hashes de password_hash() e os MD5 legados ainda não migrados.
 */
function senhaConfere(string $senha, string $armazenado): bool
{
    if (str_starts_with($armazenado, '$')) {
        return password_verify($senha, $armazenado);
    }
    // strtolower: a comparação antiga em SQL ignorava a caixa do hexadecimal.
    return hash_equals(strtolower($armazenado), md5($senha));
}

/**
 * Troca o MD5 por password_hash() após um login válido. Só grava se a coluna
 * já tiver sido alargada (ver schema.sql): em CHAR(32) o hash seria truncado.
 */
function atualizarHashLegado(mysqli $db, int $id, string $senha, string $atual): void
{
    if (str_starts_with($atual, '$')) {
        return;
    }
    try {
        $res = $db->query(
            "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'"
        );
        $largura = $res ? (int) ($res->fetch_row()[0] ?? 0) : 0;
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        if ($largura < strlen($novo)) {
            return;
        }
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
    } catch (mysqli_sql_exception | ValueError $e) {
        // A migração nunca pode impedir um login válido.
        error_log('Painel: falha ao migrar hash do usuario ' . $id . ': ' . $e->getMessage());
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
 * Busca o nome de um técnico pelo id (usado na listagem e no export).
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
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
              FROM chamados c
              LEFT JOIN usuarios u ON u.id = c.tecnico_id";
    if ($busca !== '') {
        $sql .= ' WHERE c.titulo LIKE ?';
    }
    $sql .= ' ORDER BY c.criado_em DESC';
    $stmt = $db->prepare($sql);
    if ($busca !== '') {
        $padrao = '%' . $busca . '%';
        $stmt->bind_param('s', $padrao);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Statements preparados devolvem int nativo; consumidores recebiam strings.
        $chamados[] = array_map(static fn($v) => $v === null ? null : (string) $v, $c);
    }
    return $chamados;
}

/**
 * Regra de visibilidade: técnico vê qualquer chamado; cliente, só os que abriu.
 */
function podeVerChamado(array $chamado, int $usuarioId, string $papel): bool
{
    return $papel === 'tecnico' || (int) $chamado['usuario_id'] === $usuarioId;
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
    // SUM e COUNT em vez de AVG: o AVG do MySQL arredonda para 4 casas.
    $res = $db->query('SELECT SUM(minutos_resposta), COUNT(minutos_resposta) FROM chamados');
    [$soma, $qtd] = $res->fetch_row();
    return $qtd > 0 ? $soma / $qtd : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    enviarCsv($db);
}

/**
 * Mesmo CSV do exportarCsv(), restrito aos chamados que $visivel aceitar.
 * Escreve direto na saída: um arquivo compartilhado misturaria requisições.
 */
function enviarCsv(mysqli $db, ?callable $visivel = null): void
{
    $res = $db->query(
        "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome
           FROM chamados c
           LEFT JOIN usuarios u ON u.id = c.tecnico_id
          ORDER BY c.id"
    );
    if ($res === false) {
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Escape '' (RFC 4180): com o padrão '\', um título com \" abre outra célula.
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    while ($c = $res->fetch_assoc()) {
        if ($visivel !== null && !$visivel($c)) {
            continue;
        }
        fputcsv($fp, [
            $c['id'],
            celulaCsv($c['titulo']),
            formatarStatus((int) $c['status']),
            celulaCsv($c['tecnico_nome']),
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);
}

/**
 * Impede que a planilha execute o texto como fórmula. Um '-' sozinho
 * (chamado sem técnico) não é fórmula e fica como está.
 */
function celulaCsv(string $valor): string
{
    return preg_match('/^[=+\-@\t\r\n]./s', $valor) ? "'" . $valor : $valor;
}
