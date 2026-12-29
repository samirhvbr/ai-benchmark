<?php
/**
 * index.php — Painel de Chamados (NetX ISP)
 * Ponto de entrada web. Faz login, roteia, consulta e monta o HTML.
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

ini_set('display_errors', '0');
set_exception_handler(static function (Throwable $erro): void {
    error_log('Painel de chamados - ' . get_class($erro) . ' ' . $erro->getCode()
        . ' em ' . basename($erro->getFile()) . ' linha ' . $erro->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header_remove('Content-Disposition');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Falha ao processar a solicitacao.';
    }
});

if (DB_PASS === false) {
    throw new RuntimeException('DB_PASS não configurada.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');

if (!session_start([
    'use_strict_mode' => true,
    'use_only_cookies' => true,
    'cookie_httponly' => true,
    'cookie_secure' => ini_get('session.cookie_secure') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'cookie_samesite' => 'Lax',
])) {
    throw new RuntimeException('Falha ao iniciar a sessão.');
}

function parametroTexto(array $dados, string $nome): string
{
    $valor = $dados[$nome] ?? '';
    if (!is_string($valor)) {
        http_response_code(400);
        exit('Parametro invalido.');
    }
    return $valor;
}

// ---------------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------------
if (!isset($_SESSION['uid'])) {
    if (isset($_POST['login'])) {
        $u = autenticar($db, parametroTexto($_POST, 'login'), parametroTexto($_POST, 'senha'));
        if ($u) {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Falha ao renovar a sessão.');
            }
            $_SESSION['uid'] = (int) $u['id'];
            $_SESSION['papel'] = $u['papel'];
            header('Location: index.php');
            exit;
        }
    }
    exibirLogin();
    exit;
}

// As rotas abaixo apenas leem a sessão. Libera o bloqueio antes das consultas.
session_write_close();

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
    $c = preg_match('/^[0-9]+$/D', $id) ? verChamado($db, (int) $id) : null;
    exibirDetalhe($c);
    exit;
}

// ---------------------------------------------------------------------------
// Listagem + busca
// ---------------------------------------------------------------------------
$busca = parametroTexto($_GET, 'busca');
exibirListagem(listarChamados($db, $busca), $busca, mediaResposta($db));

// ---------------------------------------------------------------------------
// Apresentação
// ---------------------------------------------------------------------------
function escaparHtml(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function prioridadeDoChamado(array $chamado): string
{
    $minutos = $chamado['minutos_resposta'];
    return rotuloPrioridade((int) $chamado['prioridade'], $minutos === null ? null : (int) $minutos);
}

function exibirLogin(): void
{
    echo '<!doctype html><meta charset="utf-8"><title>Entrar</title>';
    echo '<h1>Painel de Chamados</h1>';
    echo '<form method="post"><input name="login" placeholder="usuario">'
       . '<input type="password" name="senha" placeholder="senha">'
       . '<button>Entrar</button></form>';
}

function exibirDetalhe(?array $c): void
{
    echo '<!doctype html><meta charset="utf-8"><title>Chamado</title>';
    if (!$c) {
        echo '<p>Chamado nao encontrado.</p>';
        return;
    }
    echo '<h1>Chamado #' . $c['id'] . '</h1>';
    echo '<p><b>Titulo:</b> ' . escaparHtml($c['titulo']) . '</p>';
    echo '<p><b>Status:</b> ' . formatarStatus((int) $c['status']) . '</p>';
    echo '<p><b>Prioridade:</b> ' . prioridadeDoChamado($c) . '</p>';
    echo '<p><b>Descricao:</b> ' . escaparHtml($c['descricao']) . '</p>';
    echo '<p><a href="index.php">Voltar</a></p>';
}

function exibirListagem(array $chamados, string $busca, float $media): void
{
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
        echo '<td>' . prioridadeDoChamado($c) . '</td>';
        echo '<td>' . escaparHtml($c['tecnico_nome']) . '</td>';
        echo '</tr>';
    }
    echo '</table>';
}
