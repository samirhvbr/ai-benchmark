<?php
/**
 * index.php — Painel de Chamados (NetX ISP)
 * Ponto de entrada web. Faz login, roteia, consulta e monta o HTML.
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

ini_set('display_errors', '0');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (DB_PASS === false || DB_PASS === '') {
    error_log('Painel: variável DB_PASS ausente ou vazia.');
    http_response_code(503);
    exit('Falha ao conectar ao banco.');
}
try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $db->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('Painel: falha na conexão com o banco (código ' . $e->getCode() . ').');
    http_response_code(503);
    exit('Falha ao conectar ao banco.');
}

$https = strtolower($_SERVER['HTTPS'] ?? 'off');
$cookieSeguro = $https === 'on' || $https === '1'
    || filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN);
if (!session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_httponly' => 1,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => $cookieSeguro,
])) {
    http_response_code(503);
    exit('Falha ao iniciar a sessao.');
}

function escaparHtml(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------------
if (!isset($_SESSION['uid'])) {
    $login = $_POST['login'] ?? null;
    $senha = $_POST['senha'] ?? '';
    if ($login !== null && (!is_string($login) || !is_string($senha))) {
        http_response_code(400);
    } elseif ($login !== null) {
        $u = autenticar($db, $login, $senha);
        // Somente a sessão com o novo ID recebe a identidade autenticada.
        if ($u && session_regenerate_id()) {
            $_SESSION['uid'] = (int) $u['id'];
            header('Location: index.php');
            exit;
        }
    }
    echo '<!doctype html><meta charset="utf-8"><title>Entrar</title>';
    echo '<h1>Painel de Chamados</h1>';
    echo '<form method="post"><input name="login" placeholder="usuario">'
       . '<input type="password" name="senha" placeholder="senha">'
       . '<button>Entrar</button></form>';
    exit;
}

$uid = $_SESSION['uid'];
$papel = is_int($uid) ? consultarPapelUsuario($db, $uid) : null;
if ($papel !== 'cliente' && $papel !== 'tecnico') {
    unset($_SESSION['uid'], $_SESSION['papel']);
    header('Location: index.php');
    exit;
}
$donoId = $papel === 'tecnico' ? null : $uid;
session_write_close();

// ---------------------------------------------------------------------------
// Exportação CSV (tratada antes de qualquer saída HTML)
// ---------------------------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    exportarCsvVisivel($db, $donoId);
    exit;
}

// ---------------------------------------------------------------------------
// Detalhe de um chamado
// ---------------------------------------------------------------------------
if (isset($_GET['ver'])) {
    $ver = $_GET['ver'];
    $c = null;
    if (is_string($ver) && preg_match('/\A[+-]?[0-9]+\z/', $ver) === 1) {
        $c = verChamadoVisivel($db, (int) $ver, $donoId);
    }
    if (!$c) {
        http_response_code(404);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Chamado</title>';
    if (!$c) {
        echo '<p>Chamado nao encontrado.</p>';
        exit;
    }
    echo '<h1>Chamado #' . $c['id'] . '</h1>';
    echo '<p><b>Titulo:</b> ' . escaparHtml($c['titulo']) . '</p>';
    echo '<p><b>Status:</b> ' . formatarStatus((int) $c['status']) . '</p>';
    echo '<p><b>Prioridade:</b> '
       . rotuloPrioridade((int) $c['prioridade'], $c['minutos_resposta'] !== null ? (int) $c['minutos_resposta'] : null) . '</p>';
    echo '<p><b>Descricao:</b> ' . escaparHtml($c['descricao']) . '</p>';
    echo '<p><a href="index.php">Voltar</a></p>';
    exit;
}

// ---------------------------------------------------------------------------
// Listagem + busca
// ---------------------------------------------------------------------------
$busca = $_GET['busca'] ?? '';
if (!is_string($busca) || preg_match('//u', $busca) !== 1) {
    http_response_code(400);
    exit('Busca invalida.');
}
$chamados = listarChamadosVisiveis($db, $busca, $donoId);
$media = mediaRespostaVisivel($db, $donoId);
$buscaHtml = escaparHtml($busca);

echo '<!doctype html><meta charset="utf-8"><title>Chamados</title>';
echo '<h1>Chamados</h1>';
echo '<p>Tempo medio de 1a resposta: ' . round($media) . ' min</p>';
echo '<form method="get"><input name="busca" value="' . $buscaHtml . '" placeholder="buscar titulo">'
   . '<button>Buscar</button></form>';
if ($busca !== '') {
    echo '<p>Resultados para: ' . $buscaHtml . '</p>';
}
echo '<p><a href="index.php?export=csv">Exportar CSV</a></p>';

echo '<table id="tabela-chamados" border="1">';
echo '<tr><th>ID</th><th>Titulo</th><th>Status</th><th>Prioridade</th><th>Tecnico</th></tr>';
foreach ($chamados as $c) {
    echo '<tr>';
    echo '<td><a href="index.php?ver=' . $c['id'] . '">' . $c['id'] . '</a></td>';
    echo '<td>' . escaparHtml($c['titulo']) . '</td>';
    echo '<td>' . formatarStatus((int) $c['status']) . '</td>';
    echo '<td>' . rotuloPrioridade((int) $c['prioridade'], $c['minutos_resposta'] !== null ? (int) $c['minutos_resposta'] : null) . '</td>';
    echo '<td>' . escaparHtml($c['tecnico_nome']) . '</td>';
    echo '</tr>';
}
echo '</table>';
