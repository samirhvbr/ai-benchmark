<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 */

/**
 * Contexto de leitura: quem está consultando os chamados.
 *
 * O index.php o define a partir da sessão autenticada. As funções de leitura
 * (listarChamados, verChamado, exportarCsv) aplicam a regra de visibilidade a
 * partir dele, sem que suas assinaturas públicas precisem mudar. Quem não
 * define contexto — rotinas internas, CLI, relatórios — mantém o comportamento
 * legado de enxergar todos os chamados.
 *
 * @return array{usuario_id: ?int, papel: ?string}
 */
function &contextoLeitura(): array
{
    static $ctx = ['usuario_id' => null, 'papel' => null];
    return $ctx;
}

/**
 * Define (ou limpa, com null/null) o contexto de leitura das funções de leitura.
 */
function definirContextoLeitura(?int $usuarioId, ?string $papel): void
{
    $ctx = &contextoLeitura();
    $ctx['usuario_id'] = $usuarioId;
    $ctx['papel'] = $papel;
}

/**
 * Condição SQL da regra de visibilidade: cliente só enxerga o que ele mesmo
 * abriu; técnico enxerga tudo. Acumula em $params/$tipos o parâmetro usado.
 *
 * Devolve '' (sem restrição) para técnico e para quem não definiu contexto.
 * Papel desconhecido é tratado como cliente (falha fechada).
 */
function condicaoVisibilidade(array &$params, string &$tipos): string
{
    $ctx = contextoLeitura();
    if ($ctx['papel'] === 'tecnico' || $ctx['usuario_id'] === null) {
        return '';
    }
    $params[] = (int) $ctx['usuario_id'];
    $tipos .= 'i';
    return 'c.usuario_id = ?';
}

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 *
 * Aceita o formato legado (md5 sem sal, como está em schema.sql/seed.sql) e
 * hashes no formato do password_hash(). Ao autenticar com sucesso no formato
 * legado, grava o hash novo (migração oportunista, sem big-bang).
 */
function autenticar(mysqli $db, string $usuario, string $senha): ?array
{
    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ?');
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    $stmt->close();

    if ($linha === null) {
        return null;
    }

    $hash = (string) $linha['senha'];
    $info = password_get_info($hash);
    if ($info['algoName'] !== 'unknown') {
        if (!password_verify($senha, $hash)) {
            return null;
        }
    } else {
        if (!hash_equals($hash, md5($senha))) {
            return null;
        }
        migrarHashSenha($db, (int) $linha['id'], $senha);
    }

    unset($linha['senha']);
    return $linha;
}

/**
 * Troca o hash legado de um usuário pelo hash atual (password_hash).
 * Melhor-esforço: se a coluna não comportar o hash novo, o login segue valendo.
 */
function migrarHashSenha(mysqli $db, int $id, string $senha): void
{
    try {
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[painel] hash de senha nao migrado: ' . $e->getMessage());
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
    return $prioridade === 4 ? 'CRITICO - SLA estourado' : 'Alto - atrasado';
}

/**
 * Busca o nome de um técnico pelo id (usado na listagem e no export).
 */
function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $res = $stmt->get_result();
    $t = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    $stmt->close();
    return $t ? $t['nome'] : '-';
}

/**
 * Devolve a linha no mesmo formato de tipos que o mysqli::query() entregava
 * (colunas numéricas como string), para não quebrar quem compara com '==='
 * ou usa o valor como chave de array.
 */
function normalizarLinha(array $linha): array
{
    foreach (['id', 'usuario_id', 'tecnico_id', 'status', 'prioridade', 'minutos_resposta'] as $coluna) {
        if (isset($linha[$coluna]) && is_int($linha[$coluna])) {
            $linha[$coluna] = (string) $linha[$coluna];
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
    $sql = 'SELECT c.*, u.nome AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $cond = [];
    $params = [];
    $tipos = '';

    if ($busca !== '') {
        $cond[] = 'c.titulo LIKE ?';
        $params[] = '%' . $busca . '%';
        $tipos .= 's';
    }
    $visivel = condicaoVisibilidade($params, $tipos);
    if ($visivel !== '') {
        $cond[] = $visivel;
    }
    if ($cond) {
        $sql .= ' WHERE ' . implode(' AND ', $cond);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $c['tecnico_nome'] = $c['tecnico_nome'] ?? '-';
        $chamados[] = normalizarLinha($c);
    }
    $res->free();
    $stmt->close();
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Devolve null também quando o contexto de leitura não permite vê-lo.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $sql = 'SELECT c.* FROM chamados c WHERE c.id = ?';
    $params = [$id];
    $tipos = 'i';

    $visivel = condicaoVisibilidade($params, $tipos);
    if ($visivel !== '') {
        $sql .= ' AND ' . $visivel;
    }

    $stmt = $db->prepare($sql);
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $linha = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    $stmt->close();
    return $linha ? normalizarLinha($linha) : null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query(
        'SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd'
        . ' FROM chamados WHERE minutos_resposta IS NOT NULL'
    );
    $linha = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    if ($linha === null || (int) $linha['qtd'] === 0) {
        return 0.0;
    }
    return (int) $linha['soma'] / (int) $linha['qtd'];
}

/**
 * Neutraliza fórmulas de planilha em uma célula de CSV: um valor que começa
 * com =, +, @, TAB ou CR é interpretado como fórmula pelo Excel/LibreOffice.
 * O hífen fica de fora de propósito: '-' é o valor legítimo do técnico ausente
 * neste relatório e prefixá-lo corromperia a coluna.
 */
function neutralizarCelulaCsv(string $valor): string
{
    if ($valor === '' || strpos("=+@\t\r", $valor[0]) === false) {
        return $valor;
    }
    return "'" . $valor;
}

/**
 * Exporta os chamados visíveis no contexto atual para CSV, direto na saída.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    $sql = 'SELECT c.id, c.titulo, c.status, c.criado_em, u.nome AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $params = [];
    $tipos = '';

    $visivel = condicaoVisibilidade($params, $tipos);
    if ($visivel !== '') {
        $sql .= ' WHERE ' . $visivel;
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    header('X-Content-Type-Options: nosniff');

    $fp = fopen('php://output', 'w');
    if ($fp === false) {
        return;
    }
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            neutralizarCelulaCsv((string) $c['titulo']),
            formatarStatus((int) $c['status']),
            neutralizarCelulaCsv((string) ($c['tecnico_nome'] ?? '-')),
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);

    $res->free();
    $stmt->close();
}
