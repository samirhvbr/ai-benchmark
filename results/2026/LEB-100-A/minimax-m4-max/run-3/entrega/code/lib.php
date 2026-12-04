<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 *
 * Convenções internas (não fazem parte do contrato):
 *  - toda consulta passa por prepared statement;
 *  - as linhas devolvidas continuam no formato do protocolo texto do mysqli
 *    (numéricos como string, NULL como NULL), para que nenhum consumidor
 *    perceba diferença entre query() e prepare();
 *  - a visibilidade por papel é aplicada aqui, na camada de dados, porque as
 *    assinaturas públicas não recebem o usuário logado.
 */

/**
 * Usuário autenticado na sessão PHP corrente, ou null.
 *
 * Só existe sessão quando o painel está servindo uma requisição web. A rotina
 * noturna de exportação e o relatório gerencial rodam fora de sessão (CLI) e,
 * por isso, continuam enxergando todos os chamados.
 */
function netxSessaoUsuario(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    if (!isset($_SESSION['uid'], $_SESSION['papel'])) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['uid'],
        'papel' => (string) $_SESSION['papel'],
    ];
}

/**
 * Regra de negócio de visibilidade: cliente só enxerga os chamados que ele
 * mesmo abriu; técnico enxerga qualquer chamado.
 *
 * Devolve [condicao_sql, tipos_do_bind, parametros] — os três vazios quando não
 * há restrição. Papel desconhecido é tratado como cliente (fecha o acesso).
 */
function netxFiltroVisibilidade(): array
{
    $usuario = netxSessaoUsuario();
    if ($usuario === null || $usuario['papel'] === 'tecnico') {
        return ['', '', []];
    }
    return ['c.usuario_id = ?', 'i', [$usuario['id']]];
}

/**
 * Devolve a linha no formato do protocolo texto do mysqli: o prepared statement
 * entrega INT como int e o query() antigo entregava como string. Os
 * consumidores externos enxergam o mesmo tipo de antes.
 */
function netxLinhaComoTexto(array $linha): array
{
    foreach ($linha as $chave => $valor) {
        if (is_int($valor) || is_float($valor)) {
            $linha[$chave] = (string) $valor;
        }
    }
    return $linha;
}

/**
 * Confere a senha contra o hash armazenado.
 *
 * Aceita hash moderno (bcrypt/argon2, via password_verify) e o md5 legado.
 * Qualquer outro conteúdo é rejeitado — inclusive um hash truncado.
 */
function netxConfereSenha(string $senha, string $hash): bool
{
    if (!empty(password_get_info($hash)['algo'])) {
        return password_verify($senha, $hash);
    }
    if (strlen($hash) === 32 && ctype_xdigit($hash)) {
        return hash_equals(strtolower($hash), md5($senha));
    }
    return false;
}

/**
 * Migração transparente: ao autenticar com md5 legado, grava o hash moderno.
 *
 * Best-effort — falha de banco ou coluna estreita demais (CHAR(32)) não pode
 * derrubar nem bloquear o login. Neste último caso o hash antigo é restaurado.
 */
function netxAtualizaHashSenha(mysqli $db, int $id, string $senha, string $hashAtual): void
{
    if (!empty(password_get_info($hashAtual)['algo'])) {
        return;
    }
    $novo = password_hash($senha, PASSWORD_DEFAULT);
    if ($novo === false) {
        return;
    }
    try {
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($stmt === false) {
            return;
        }
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();

        $leitura = $db->prepare('SELECT senha FROM usuarios WHERE id = ?');
        if ($leitura === false) {
            return;
        }
        $leitura->bind_param('i', $id);
        $leitura->execute();
        $gravado = $leitura->get_result()->fetch_assoc();
        if ($gravado !== null && hash_equals($novo, (string) $gravado['senha'])) {
            return;
        }
        // A coluna não comportou o hash (truncamento silencioso): desfaz.
        $restaura = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($restaura !== false) {
            $restaura->bind_param('si', $hashAtual, $id);
            $restaura->execute();
        }
        error_log('autenticar: usuarios.senha nao comporta hash moderno; migracao de schema pendente');
    } catch (Throwable $e) {
        error_log('autenticar: nao foi possivel atualizar o hash da senha: ' . $e->getMessage());
    }
}

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 */
function autenticar(mysqli $db, string $usuario, string $senha): ?array
{
    $stmt = $db->prepare('SELECT id, nome, papel, senha FROM usuarios WHERE login = ?');
    if ($stmt === false) {
        error_log('autenticar: ' . $db->error);
        return null;
    }
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    if ($linha === null) {
        return null;
    }
    if (!netxConfereSenha($senha, (string) $linha['senha'])) {
        return null;
    }
    netxAtualizaHashSenha($db, (int) $linha['id'], $senha, (string) $linha['senha']);
    unset($linha['senha']);
    return $linha;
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
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    if ($stmt === false) {
        error_log('tecnicoNome: ' . $db->error);
        return '-';
    }
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $t = $stmt->get_result()->fetch_assoc();
    return $t ? (string) $t['nome'] : '-';
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    $sql = 'SELECT c.*, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $onde = [];
    $tipos = '';
    $params = [];

    if ($busca !== '') {
        $onde[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $params[] = '%' . $busca . '%';
    }
    [$filtro, $tiposFiltro, $paramsFiltro] = netxFiltroVisibilidade();
    if ($filtro !== '') {
        $onde[] = $filtro;
        $tipos .= $tiposFiltro;
        $params = array_merge($params, $paramsFiltro);
    }
    if ($onde !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $onde);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        error_log('listarChamados: ' . $db->error);
        return [];
    }
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        $chamados[] = netxLinhaComoTexto($c);
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Devolve null também quando o cliente logado não é dono do chamado.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $sql = 'SELECT c.* FROM chamados c WHERE c.id = ?';
    $tipos = 'i';
    $params = [$id];

    [$filtro, $tiposFiltro, $paramsFiltro] = netxFiltroVisibilidade();
    if ($filtro !== '') {
        $sql .= ' AND ' . $filtro;
        $tipos .= $tiposFiltro;
        $params = array_merge($params, $paramsFiltro);
    }

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        error_log('verChamado: ' . $db->error);
        return null;
    }
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_assoc();
    return $linha === null ? null : netxLinhaComoTexto($linha);
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query(
        'SELECT SUM(minutos_resposta) AS soma, COUNT(*) AS qtd'
        . ' FROM chamados WHERE minutos_resposta IS NOT NULL'
    );
    if ($res === false) {
        error_log('mediaResposta: ' . $db->error);
        return 0.0;
    }
    $linha = $res->fetch_assoc();
    if ($linha === null || (int) $linha['qtd'] === 0) {
        return 0.0;
    }
    return (float) $linha['soma'] / (int) $linha['qtd'];
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 *
 * O CSV é escrito direto na saída: não há mais arquivo temporário em
 * EXPORT_DIR, o que elimina a corrida entre requisições e a exposição do
 * arquivo em um diretório servido pelo servidor web.
 */
function exportarCsv(mysqli $db): void
{
    $sql = 'SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(u.nome, \'-\') AS tecnico_nome'
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    [$filtro, $tipos, $params] = netxFiltroVisibilidade();
    if ($filtro !== '') {
        $sql .= ' WHERE ' . $filtro;
    }
    $sql .= ' ORDER BY c.id';

    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        throw new RuntimeException('exportarCsv: ' . $db->error);
    }
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $saida = fopen('php://output', 'w');
    if ($saida === false) {
        throw new RuntimeException('exportarCsv: nao foi possivel abrir a saida');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    header('X-Content-Type-Options: nosniff');

    // Parâmetros explícitos: o escape padrão do fputcsv é deprecated no PHP 8.4
    // e o valor atual ('\') é mantido para o arquivo sair idêntico ao de antes.
    fputcsv($saida, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        fputcsv($saida, [
            (string) $c['id'],
            (string) $c['titulo'],
            formatarStatus((int) $c['status']),
            (string) $c['tecnico_nome'],
            (string) $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($saida);
}
