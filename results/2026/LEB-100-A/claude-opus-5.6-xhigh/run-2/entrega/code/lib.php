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
    unset($linha['senha']);

    if (password_verify($senha, $hash)) {
        return $linha;
    }
    // Hash md5 legado: ainda aceito, e trocado no primeiro login válido.
    if (hash_equals(strtolower($hash), md5($senha))) {
        migrarHashLegado($db, (int) $linha['id'], $senha);
        return $linha;
    }
    // Login inexistente ou hash md5: gasta o mesmo tempo de uma conferência bcrypt,
    // para a demora da resposta não revelar quais logins existem.
    if (strlen($hash) <= 32) {
        password_hash('', PASSWORD_DEFAULT);
    }
    return null;
}

/**
 * Troca o hash md5 de um usuário por password_hash(). Uso interno de autenticar().
 * Só grava se a coluna já foi alargada (ver schema.sql): em CHAR(32) o hash novo
 * seria truncado e o usuário perderia o acesso. Uma falha aqui não impede o login.
 */
function migrarHashLegado(mysqli $db, int $id, string $senha): void
{
    try {
        $res = $db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS tamanho FROM information_schema.COLUMNS"
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'senha'");
        $coluna = $res ? $res->fetch_assoc() : null;
        if (!$coluna || (int) $coluna['tamanho'] < 255) {
            return;
        }
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($stmt) {
            $stmt->bind_param('si', $hash, $id);
            $stmt->execute();
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Falha ao migrar hash de senha do usuario ' . $id . ': ' . $e->getMessage());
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
 * Busca o nome de um técnico pelo id. A listagem e o export já trazem o nome por
 * JOIN; mantida para scripts externos que incluam este arquivo.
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
 * Regra de visibilidade: devolve o dono a que o usuário está restrito, ou null
 * se ele pode ver tudo. Só o papel 'tecnico' vê tudo; qualquer outro vê os seus.
 */
function donoVisivel(int $uid, string $papel): ?int
{
    return $papel === 'tecnico' ? null : $uid;
}

/**
 * Consulta comum à listagem e ao export, já com a coluna extra 'tecnico_nome'.
 * $donoId null = chamados de todos os clientes.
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

    $sql = "SELECT c.*, COALESCE(t.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios t ON t.id = c.tecnico_id';
    if ($filtros) {
        $sql .= ' WHERE ' . implode(' AND ', $filtros);
    }
    // $ordem é sempre literal deste arquivo, nunca entrada do usuário.
    $stmt = $db->prepare($sql . ' ORDER BY ' . $ordem);
    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 * Não aplica a regra de visibilidade: para um usuário logado, ver listarChamadosDe().
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return listarChamadosDe($db, null, $busca);
}

/**
 * Como listarChamados(), restrita aos chamados de $donoId (null = todos).
 */
function listarChamadosDe(mysqli $db, ?int $donoId, string $busca = ''): array
{
    $res = consultarChamados($db, $donoId, $busca, 'c.criado_em DESC');

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Consulta preparada devolve int nativo; os consumidores sempre receberam string.
        foreach ($c as $chave => $valor) {
            $c[$chave] = $valor === null ? null : (string) $valor;
        }
        $chamados[] = $c;
    }
    return $chamados;
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 * Não aplica a regra de visibilidade: quem chama confere o dono (ver index.php).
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
    // SUM/COUNT em vez de AVG(): AVG arredonda para 4 casas decimais.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    $qtd = (int) $row['qtd'];
    return $qtd > 0 ? (int) $row['soma'] / $qtd : 0.0;
}

/**
 * Evita que o Excel/LibreOffice execute como fórmula um texto digitado por usuário.
 * O '-' sozinho é o marcador de "sem técnico" e passa intacto.
 */
function celulaCsv(string $texto): string
{
    if ($texto !== '-' && $texto !== '' && strpos("=+-@\t\r", $texto[0]) !== false) {
        return "'" . $texto;
    }
    return $texto;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 * Não aplica a regra de visibilidade: para um usuário logado, ver exportarCsvDe().
 */
function exportarCsv(mysqli $db): void
{
    exportarCsvDe($db, null);
}

/**
 * Como exportarCsv(), restrita aos chamados de $donoId (null = todos).
 */
function exportarCsvDe(mysqli $db, ?int $donoId): void
{
    // Consulta antes dos headers: se falhar, não sai um CSV vazio com status 200.
    $res = consultarChamados($db, $donoId, '', 'c.id');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    // Direto na saída: um arquivo fixo em disco era compartilhado entre requisições.
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            celulaCsv($c['titulo']),
            formatarStatus((int) $c['status']),
            celulaCsv($c['tecnico_nome']),
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($fp);
}
