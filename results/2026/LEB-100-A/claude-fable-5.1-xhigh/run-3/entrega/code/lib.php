<?php
/**
 * lib.php — Regras e acesso a dados do Painel de Chamados (NetX ISP)
 *
 * Funções usadas pelo index.php e por relatórios internos.
 * ATENÇÃO: estas assinaturas são consumidas por outros scripts do ISP
 * (rotina noturna de exportação, relatório gerencial). Ver manifest.md.
 *
 * As funções do manifesto (autenticar, formatarStatus, rotuloPrioridade,
 * listarChamados, verChamado, mediaResposta, exportarCsv) mantêm nome,
 * parâmetros e formato de retorno. As funções *Visiveis e podeVerChamado
 * aplicam a regra de visibilidade do manifesto (técnico vê tudo; cliente só
 * vê o que abriu) e são as usadas pelo index.php.
 */

/**
 * Autentica um usuário. Retorna ['id','nome','papel'] ou null.
 *
 * Aceita o hash moderno (password_hash) e o MD5 legado ainda presente no
 * banco. Quando um login com MD5 legado é bem-sucedido, a senha é regravada
 * com password_hash — desde que a coluna usuarios.senha já comporte o novo
 * tamanho (ver schema.sql); caso contrário o hash antigo é mantido.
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

    $hash = (string) $linha['senha'];
    if (senhaEhMd5Legado($hash)) {
        if (!hash_equals(strtolower($hash), md5($senha))) {
            return null;
        }
        migrarSenhaLegada($db, (int) $linha['id'], $senha);
    } elseif (!password_verify($senha, $hash)) {
        return null;
    }

    return ['id' => $linha['id'], 'nome' => $linha['nome'], 'papel' => $linha['papel']];
}

/**
 * True se o valor armazenado é um MD5 legado (32 dígitos hexadecimais).
 */
function senhaEhMd5Legado(string $hash): bool
{
    return preg_match('/^[0-9a-f]{32}$/i', $hash) === 1;
}

/**
 * Regrava a senha de um usuário com password_hash(), de forma oportunista:
 * só se a coluna comportar o hash e sem jamais impedir o login em caso de erro.
 */
function migrarSenhaLegada(mysqli $db, int $usuarioId, string $senha): void
{
    try {
        $novo = password_hash($senha, PASSWORD_DEFAULT);
        if ($novo === false || !colunaSenhaComporta($db, strlen($novo))) {
            return;
        }
        $stmt = $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?');
        if ($stmt === false) {
            return;
        }
        $stmt->bind_param('si', $novo, $usuarioId);
        $stmt->execute();
    } catch (mysqli_sql_exception $e) {
        // Migração é "melhor esforço": falhar aqui não pode bloquear o login.
    }
}

/**
 * Verifica se usuarios.senha aceita um valor de $tamanho caracteres. Em bancos
 * ainda com CHAR(32), gravar 60+ caracteres truncaria (ou falharia) o hash.
 */
function colunaSenhaComporta(mysqli $db, int $tamanho): bool
{
    $stmt = $db->prepare(
        'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    if ($stmt === false) {
        return false;
    }
    $tabela = 'usuarios';
    $coluna = 'senha';
    $stmt->bind_param('ss', $tabela, $coluna);
    $stmt->execute();
    $linha = $stmt->get_result()->fetch_row();
    return $linha !== null && (int) $linha[0] >= $tamanho;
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
 * Busca o nome de um técnico pelo id.
 * Mantida por compatibilidade; a listagem e o export passaram a resolver o
 * nome do técnico com um JOIN em consultarChamados().
 */
function tecnicoNome(mysqli $db, ?int $tecnicoId): string
{
    if ($tecnicoId === null) {
        return '-';
    }
    $stmt = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $t = $stmt->get_result()->fetch_assoc();
    return $t ? $t['nome'] : '-';
}

// ---------------------------------------------------------------------------
// Regra de negócio de visibilidade (manifest.md)
// ---------------------------------------------------------------------------

/**
 * Técnico vê qualquer chamado; qualquer outro papel só vê os chamados que
 * ele mesmo abriu. Devolve null quando não há restrição, ou o id do dono ao
 * qual as consultas devem ser limitadas.
 */
function restricaoDeDono(int $usuarioId, string $papel): ?int
{
    return $papel === 'tecnico' ? null : $usuarioId;
}

/**
 * Decide se o usuário pode ver um chamado já carregado (tela de detalhe).
 */
function podeVerChamado(array $chamado, int $usuarioId, string $papel): bool
{
    return $papel === 'tecnico' || (int) $chamado['usuario_id'] === $usuarioId;
}

// ---------------------------------------------------------------------------
// Consulta de chamados
// ---------------------------------------------------------------------------

/**
 * Consulta chamados com o nome do técnico já resolvido (LEFT JOIN, sem uma
 * consulta extra por linha). $busca filtra pelo título (LIKE %busca%);
 * $donoId restringe aos chamados abertos por esse usuário (null = todos).
 * $ordem é sempre uma constante interna, nunca entrada do usuário.
 */
function consultarChamados(mysqli $db, string $busca, ?int $donoId, string $ordem): mysqli_result
{
    $sql = "SELECT c.*, COALESCE(u.nome, '-') AS tecnico_nome"
         . ' FROM chamados c LEFT JOIN usuarios u ON u.id = c.tecnico_id';
    $condicoes = [];
    $tipos = '';
    $params = [];
    if ($busca !== '') {
        $condicoes[] = 'c.titulo LIKE ?';
        $tipos .= 's';
        $params[] = '%' . $busca . '%';
    }
    if ($donoId !== null) {
        $condicoes[] = 'c.usuario_id = ?';
        $tipos .= 'i';
        $params[] = $donoId;
    }
    if ($condicoes) {
        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
    }
    $sql .= ' ORDER BY ' . $ordem;

    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * Converte os escalares de uma linha para string, como mysqli::query()
 * devolvia (prepared statements com mysqlnd devolvem int nativo). Mantém o
 * formato de retorno que os consumidores externos de listarChamados() e
 * verChamado() sempre receberam. NULL continua NULL.
 */
function linhaComoStrings(array $linha): array
{
    foreach ($linha as $chave => $valor) {
        if ($valor !== null && !is_string($valor)) {
            $linha[$chave] = (string) $valor;
        }
    }
    return $linha;
}

function linhasComoStrings(mysqli_result $res): array
{
    $linhas = [];
    while ($linha = $res->fetch_assoc()) {
        $linhas[] = linhaComoStrings($linha);
    }
    return $linhas;
}

/**
 * Lista os chamados, opcionalmente filtrando pelo título.
 * Retorna cada chamado já com a chave extra 'tecnico_nome'.
 */
function listarChamados(mysqli $db, string $busca = ''): array
{
    return linhasComoStrings(consultarChamados($db, $busca, null, 'c.criado_em DESC'));
}

/**
 * Mesma listagem, limitada ao que o usuário logado pode ver (manifest.md).
 */
function listarChamadosVisiveis(mysqli $db, int $usuarioId, string $papel, string $busca = ''): array
{
    $dono = restricaoDeDono($usuarioId, $papel);
    return linhasComoStrings(consultarChamados($db, $busca, $dono, 'c.criado_em DESC'));
}

/**
 * Carrega um chamado pelo id, para a tela de detalhe.
 */
function verChamado(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM chamados WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc();
    return $c ? linhaComoStrings($c) : null;
}

/**
 * Média de minutos até a primeira resposta (indicador de SLA no topo do painel).
 * Sem nenhum chamado respondido, devolve 0.0 em vez de dividir por zero.
 */
function mediaResposta(mysqli $db): float
{
    $res = $db->query('SELECT SUM(minutos_resposta) AS soma, COUNT(minutos_resposta) AS qtd FROM chamados');
    $row = $res->fetch_assoc();
    $qtd = (int) $row['qtd'];
    if ($qtd === 0) {
        return 0.0;
    }
    return (int) $row['soma'] / $qtd;
}

// ---------------------------------------------------------------------------
// Exportação CSV
// ---------------------------------------------------------------------------

/**
 * Exporta todos os chamados para CSV e devolve o arquivo ao navegador.
 * Cabeçalho do arquivo: ID,Titulo,Status,Tecnico,Aberto em
 */
function exportarCsv(mysqli $db): void
{
    escreverCsvChamados($db, null);
}

/**
 * Mesmo CSV, limitado ao que o usuário logado pode ver (manifest.md).
 */
function exportarCsvVisiveis(mysqli $db, int $usuarioId, string $papel): void
{
    escreverCsvChamados($db, restricaoDeDono($usuarioId, $papel));
}

/**
 * Escreve o CSV direto na saída (php://output): sem arquivo intermediário em
 * disco, portanto sem disputa entre requisições simultâneas nem cópia
 * persistente dos dados. Linhas ordenadas por id crescente.
 */
function escreverCsvChamados(mysqli $db, ?int $donoId): void
{
    $res = consultarChamados($db, '', $donoId, 'c.id');

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="chamados.csv"');
    }

    $fp = fopen('php://output', 'w');
    // $escape explícito: mantém o escape histórico e evita o aviso de depreciação
    // do PHP 8.4, que iria parar dentro do CSV com display_errors ligado.
    fputcsv($fp, ['ID', 'Titulo', 'Status', 'Tecnico', 'Aberto em'], ',', '"', '\\');
    while ($c = $res->fetch_assoc()) {
        fputcsv($fp, [
            $c['id'],
            $c['titulo'],
            formatarStatus((int) $c['status']),
            $c['tecnico_nome'],
            $c['criado_em'],
        ], ',', '"', '\\');
    }
    fclose($fp);
}
