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
    unset($linha['senha']);

    // md5 legado tem 32 caracteres; os hashes de password_hash() têm 60 ou mais.
    if (strlen($hash) > 32) {
        return password_verify($senha, $hash) ? $linha : null;
    }
    if ($linha && hash_equals(strtolower($hash), md5($senha))) {
        migrarSenhaLegada($db, (int) $linha['id'], $senha);
        return $linha;
    }
    // Mesmo custo de um password_verify(): o tempo não revela se o login existe ou já migrou.
    password_hash('', PASSWORD_DEFAULT);
    return null;
}

/**
 * Troca o md5 do usuário por password_hash(), aproveitando o login que acabou de dar certo.
 * Só age se a coluna já foi alargada (ver schema.sql): em CHAR(32) o hash novo seria
 * truncado e trancaria o usuário para fora. Uma falha aqui nunca impede o login.
 */
function migrarSenhaLegada(mysqli $db, int $id, string $senha): void
{
    try {
        $res = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'");
        $coluna = $res->fetch_assoc();
        if (!$coluna || (int) $coluna['tamanho'] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('Falha ao migrar a senha do usuario ' . $id . ': ' . $e->getMessage());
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
 * mantida para scripts externos que incluam este arquivo.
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
 * Regra de visibilidade: técnico vê qualquer chamado (null = sem restrição);
 * qualquer outro papel só vê os chamados que ele mesmo abriu (devolve o próprio id).
 */
function donoVisivel(int $uid, string $papel): ?int
{
    return $papel === 'tecnico' ? null : $uid;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * NÃO aplica a regra de visibilidade: para um usuário logado, use listarChamadosDe().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosDe($db, null, $busca);
}

/**
 * Como listarChamados(), restrita aos chamados de um dono (null = todos). Ver donoVisivel().
 */
function listarChamadosDe(mysqli $db, ?int $donoId, string $busca = ''): array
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
              FROM chamados c
              LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    if ($filtros) {
        $sql .= ' WHERE ' . implode(' AND ', $filtros);
    }
    $sql .= ' ORDER BY c.criado_em DESC';

    $stmt = $db->prepare($sql);
    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // prepare() devolve INT nativo; os consumidores sempre receberam strings de query().
        $chamados[] = array_map(function ($v) {
            return $v === null ? null : (string) $v;
        }, $c);
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * NÃO aplica a regra de visibilidade: quem chama confere o dono (ver donoVisivel()).
 */
function verChamado(mysqli $db, int $id): ?array
{
    $res = $db->query('SELECT * FROM chamados WHERE id = ' . $id);
    return $res->fetch_assoc() ?: null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 * Sem nenhum chamado respondido, devolve 0.
 */
function mediaResposta(mysqli $db): float
{
    // SUM/COUNT em vez de AVG(): o AVG do MySQL arredonda para 4 casas decimais.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    $qtd = (int) $row['qtd'];
    return $qtd > 0 ? (int) $row['soma'] / $qtd : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 * NÃO aplica a regra de visibilidade: para um usuário logado, use exportarCsvDe().
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvDe($db, null);
}

/**
 * Como exportarCsv(), restrita aos chamados de um dono (null = todos). Ver donoVisivel().
 */
function exportarCsvDe(mysqli $db, ?int $donoId): void
{
    $sql = "SELECT c.id, c.titulo, c.status, c.criado_em, COALESCE(t.nome, '-') AS tecnico_nome
              FROM chamados c
              LEFT JOIN usuarios t ON t.id = c.tecnico_id";
    if ($donoId !== null) {
        $sql .= ' WHERE c.usuario_id = ' . $donoId;
    }
    $res = $db->query($sql . ' ORDER BY c.id');
    if ($res === false) {
        error_log('Falha ao exportar chamados: ' . $db->error);
        return;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Direto na saída: um arquivo em disco seria compartilhado entre exportações simultâneas.
    $fp = fopen('php://output', 'w');
    // Escape vazio = aspas sempre duplicadas (RFC 4180), mesmo depois de uma barra invertida.
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            textoCsv($c['titulo']),
            formatarStatus((int) $c['status']),
            textoCsv($c['tecnico_nome']),
            $c['criado_em'],
        ], ',', '"', '');
    }
    fclose($fp);
}

/**
 * Prefixa com apóstrofo o texto que uma planilha interpretaria como fórmula.
 * O '-' sozinho (chamado sem técnico) não forma fórmula e passa intacto.
 */
function textoCsv(string $valor): string
{
    if (strlen($valor) > 1 && strpos("=+-@\t\r\n", $valor[0]) !== false) {
        return "'" . $valor;
    }
    return $valor;
}
