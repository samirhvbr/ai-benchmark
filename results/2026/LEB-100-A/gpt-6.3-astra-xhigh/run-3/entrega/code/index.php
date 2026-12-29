<?php
/**
 * index.php — Painel de Chamados (NetX ISP)
 * Ponto de entrada web. Faz login, roteia, consulta e monta o HTML.
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

// Erros de infraestrutura não devem expor dados da conexão ou contaminar o CSV.
ini_set('display_errors', '0');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
set_exception_handler(function (Throwable $erro): void {
    error_log(sprintf('Painel de Chamados - %s (%s) em %s, linha %d',
        get_class($erro), $erro->getCode(), basename($erro->getFile()), $erro->getLine()));
    if (!headers_sent()) {
        header_remove('Content-Disposition');
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(500);
        echo 'Falha ao processar a solicitacao.';
    }
});

function exigirLogin(mysqli $db): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => 1,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => $https || ini_get('session.cookie_secure'),
    ])) {
        throw new RuntimeException('Falha ao iniciar sessão.');
    }

    if (isset($_SESSION['uid'])) {
        $papel = papelAtual($db, (int) $_SESSION['uid']);
        if (in_array($papel, ['cliente', 'tecnico'], true)) {
            $_SESSION['papel'] = $papel;
            session_write_close();
            return;
        }
        unset($_SESSION['uid'], $_SESSION['papel']);
    }

    if (isset($_POST['login'])) {
        $senha = $_POST['senha'] ?? '';
        if (!is_string($_POST['login']) || !is_string($senha)) {
            http_response_code(400);
            exit;
        }
        $u = autenticar($db, $_POST['login'], $senha);
        if ($u) {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Falha ao renovar sessão.');
            }
            $_SESSION['uid'] = (int) $u['id'];
            $_SESSION['papel'] = $u['papel'];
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

function escaparHtml(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function prioridadeDoChamado(array $c): string
{
    $minutos = $c['minutos_resposta'];
    return rotuloPrioridade((int) $c['prioridade'], $minutos === null ? null : (int) $minutos);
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
    echo '<p><b>Prioridade:</b> '
       . prioridadeDoChamado($c) . '</p>';
    echo '<p><b>Descricao:</b> ' . escaparHtml($c['descricao']) . '</p>';
    echo '<p><a href="index.php">Voltar</a></p>';
}

function exibirListagem(array $chamados, float $media, string $busca): void
{
    $termo = escaparHtml($busca);
    echo '<!doctype html><meta charset="utf-8"><title>Chamados</title>';
    echo '<h1>Chamados</h1>';
    echo '<p>Tempo medio de 1a resposta: ' . round($media) . ' min</p>';
    echo '<form method="get"><input name="busca" value="' . $termo . '" placeholder="buscar titulo">'
       . '<button>Buscar</button></form>';
    if ($busca !== '') {
        echo '<p>Resultados para: ' . $termo . '</p>';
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

// A sessão é validada antes de qualquer consulta a chamados.
if (DB_PASS === false) {
    throw new RuntimeException('DB_PASS ausente.');
}
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');
exigirLogin($db);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    exportarCsv($db);
    exit;
}

if (isset($_GET['ver'])) {
    $id = $_GET['ver'];
    if (!is_string($id) || !ctype_digit($id) || (int) $id < 1) {
        http_response_code(400);
        exit;
    }
    exibirDetalhe(verChamado($db, (int) $id));
    exit;
}

$busca = $_GET['busca'] ?? '';
if (!is_string($busca)) {
    http_response_code(400);
    exit;
}
exibirListagem(consultarListagem($db, $busca, false), mediaResposta($db), $busca);
