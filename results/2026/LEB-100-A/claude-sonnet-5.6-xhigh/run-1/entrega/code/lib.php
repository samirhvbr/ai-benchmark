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
    $legado = preg_match('/^[a-f0-9]{32}$/i', $hash) === 1;
    $confere = $legado ? hash_equals(strtolower($hash), md5($senha)) : password_verify($senha, $hash);
    if (!$confere) {
        return null;
    }
    if ($legado) {
        atualizarHashSenha($db, (int) $linha['id'], $senha);
    }
    return $linha;
}

/**
 * Troca um hash MD5 por password_hash(). Só age depois que a coluna 'senha' for
 * ampliada para VARCHAR(255): numa coluna menor o hash seria truncado.
 */
function atualizarHashSenha(mysqli $db, int $id, string $senha): void
{
    // bcrypt ignora o que passa de 72 bytes e recusa NUL; essas senhas ficam como estão.
    if (strlen($senha) > 72 || strpos($senha, "\0") !== false) {
        return;
    }
    try {
        $coluna = $db->query("SHOW COLUMNS FROM usuarios LIKE 'senha'")->fetch_assoc();
        if (!preg_match('/^varchar\((\d+)\)/i', $coluna['Type'] ?? '', $m) || (int) $m[1] < 255) {
            return;
        }
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        $stmt->bind_param('si', $novo, $id);
        $stmt->execute();
    } catch (mysqli_sql_exception $e) {
        // A troca do hash é oportunista; falhar nela não pode impedir o login.
        error_log('Painel: falha ao atualizar hash de senha: ' . $e->getMessage());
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
 * Busca o nome de um técnico pelo id.
 * A listagem e o export usam JOIN; mantida para scripts externos que a chamem.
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
    return consultarChamados($db, $busca, null);
}

/**
 * Consulta comum à listagem e ao CSV. $donoId null traz todos os chamados (uso
 * interno e técnicos); com um id, só os abertos por esse usuário.
 * Não verifica quem está logado: quem atende requisições web deve passar $donoId.
 */
function consultarChamados(mysqli $db, string $busca, ?int $donoId, bool $porId = false): array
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

    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id'
         . ($filtros ? ' WHERE ' . implode(' AND ', $filtros) : '')
         . ($porId ? ' ORDER BY c.id' : ' ORDER BY c.criado_em DESC');
    $stmt = $db->prepare($sql);
    if ($valores) {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $chamados = [];
    while ($c = $res->fetch_assoc()) {
        // Prepared statement devolve int nativo; o contrato atual entrega strings.
        $chamados[] = array_map(static function ($v) {
            return $v === null ? null : (string) $v;
        }, $c);
    }
    return $chamados;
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
    // SUM/COUNT em vez de AVG: AVG arredonda em 4 casas e mudaria o float retornado.
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    $qtd = (int) $row['qtd'];
    return $qtd > 0 ? (int) $row['soma'] / $qtd : 0.0;
}

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    escreverCsv(consultarChamados($db, '', null, true));
}

/**
 * Escreve os chamados (formato de consultarChamados) como CSV direto na saída.
 */
function escreverCsv(array $chamados): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');

    $fp = fopen('php://output', 'w');
    // Escape '' = aspas sempre duplicadas (RFC 4180), sem o caso especial da barra invertida.
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '');
    foreach ($chamados as $c) {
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
 * Impede que planilhas interpretem um texto livre como fórmula.
 */
function celulaCsv(string $valor): string
{
    // '-' sozinho é o marcador de "sem técnico" e deve sair intacto.
    if ($valor !== '' && $valor !== '-' && strpos("=+-@\t\r\n", $valor[0]) !== false) {
        return "'" . $valor;
    }
    return $valor;
}
