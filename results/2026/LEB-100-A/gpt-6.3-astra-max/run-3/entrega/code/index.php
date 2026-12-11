<?php
/**
 * index.php — Painel de Chamados (NetX ISP)
 * Ponto de entrada web. Faz login, roteia, consulta e monta o HTML.
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

ini_set('display_errors', '0');
set_exception_handler(static function (Throwable $erro): void {
    error_log(sprintf('Painel: %s (%d) em %s:%d', get_class($erro), $erro->getCode(),
        basename($erro->getFile()), $erro->getLine()));
    if (!headers_sent()) {
        http_response_code(500);
        header_remove('Content-Disposition');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Falha ao processar a solicitacao.';
    }
});

function parametroTexto(array $origem, string $nome): string
{
    $valor = $origem[$nome] ?? '';
    if (!is_string($valor)) {
        http_response_code(400);
        exit('Parametro invalido.');
    }
    return $valor;
}

if (DB_PASS === '') {
    throw new RuntimeException('DB_PASS ausente.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!session_start([
    'use_strict_mode' => true,
    'use_only_cookies' => true,
    'cookie_httponly' => true,
    'cookie_secure' => $https || (bool) ini_get('session.cookie_secure'),
    'cookie_samesite' => 'Lax',
])) {
    throw new RuntimeException('Falha ao iniciar sessao.');
}

// ---------------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------------
if (!isset($_SESSION['uid'])) {
    if (isset($_POST['login'])) {
        $usuario = autenticar($db, parametroTexto($_POST, 'login'), parametroTexto($_POST, 'senha'));
        if ($usuario) {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Falha ao renovar sessao.');
            }
            $_SESSION['uid'] = (int) $usuario['id'];
            $_SESSION['papel'] = $usuario['papel'];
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

// ---------------------------------------------------------------------------
// Exportação CSV (tratada antes de qualquer saída HTML)
// ---------------------------------------------------------------------------
if (parametroTexto($_GET, 'export') === 'csv') {
    exportarCsv($db);
    exit;
}

// ---------------------------------------------------------------------------
// Detalhe de um chamado
// ---------------------------------------------------------------------------
if (isset($_GET['ver'])) {
    $id = parametroTexto($_GET, 'ver');
    if (!ctype_digit($id)) {
        http_response_code(400);
        exit('ID invalido.');
    }
    $chamado = verChamado($db, (int) $id);
    if (!$chamado) {
        http_response_code(404);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Chamado</title>';
    if (!$chamado) {
        echo '<p>Chamado nao encontrado.</p>';
        exit;
    }
    echo '<h1>Chamado #' . $chamado['id'] . '</h1>';
    echo '<p><b>Titulo:</b> ' . htmlspecialchars($chamado['titulo']) . '</p>';
    echo '<p><b>Status:</b> ' . formatarStatus((int) $chamado['status']) . '</p>';
    echo '<p><b>Prioridade:</b> '
       . rotuloPrioridade($chamado['prioridade'], $chamado['minutos_resposta']) . '</p>';
    echo '<p><b>Descricao:</b> ' . htmlspecialchars($chamado['descricao']) . '</p>';
    echo '<p><a href="index.php">Voltar</a></p>';
    exit;
}

// ---------------------------------------------------------------------------
// Listagem + busca
// ---------------------------------------------------------------------------
$busca = parametroTexto($_GET, 'busca');
$chamados = listarChamados($db, $busca);
$media = mediaResposta($db);
$buscaHtml = htmlspecialchars($busca, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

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
foreach ($chamados as $chamado) {
    echo '<tr>';
    echo '<td><a href="index.php?ver=' . $chamado['id'] . '">' . $chamado['id'] . '</a></td>';
    echo '<td>' . htmlspecialchars($chamado['titulo']) . '</td>';
    echo '<td>' . formatarStatus((int) $chamado['status']) . '</td>';
    echo '<td>' . rotuloPrioridade($chamado['prioridade'], $chamado['minutos_resposta']) . '</td>';
    echo '<td>' . htmlspecialchars($chamado['tecnico_nome']) . '</td>';
    echo '</tr>';
}
echo '</table>';
