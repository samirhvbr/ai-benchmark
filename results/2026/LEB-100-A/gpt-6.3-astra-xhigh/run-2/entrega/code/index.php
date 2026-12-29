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

if (DB_PASS === false || DB_PASS === '') {
    throw new RuntimeException('DB_PASS ausente.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');

if (!session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_httponly' => 1,
    'cookie_secure' => ini_get('session.cookie_secure') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'cookie_samesite' => ini_get('session.cookie_samesite') === 'Strict' ? 'Strict' : 'Lax',
])) {
    throw new RuntimeException('Falha ao iniciar a sessão.');
}

function htmlPainel(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function prioridadeDoChamado(array $chamado): string
{
    $minutos = $chamado['minutos_resposta'];
    return rotuloPrioridade((int) $chamado['prioridade'], $minutos === null ? null : (int) $minutos);
}

function parametroInvalido(): void
{
    http_response_code(400);
    exit('Parametro invalido.');
}

function exigirLogin(mysqli $db): void
{
    if (isset($_SESSION['uid'])) {
        // Revogação e mudanças de papel valem também para sessões já abertas.
        $papel = papelAtual($db, (int) $_SESSION['uid']);
        if ($papel === null) {
            $_SESSION = [];
            session_destroy();
            header('Location: index.php');
            exit;
        }
        $_SESSION['papel'] = $papel;
        session_write_close();
        return;
    }

    if (isset($_POST['login'])) {
        $senha = $_POST['senha'] ?? '';
        if (!is_string($_POST['login']) || !is_string($senha)) {
            parametroInvalido();
        }
        $u = autenticar($db, $_POST['login'], $senha);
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
    echo '<!doctype html><meta charset="utf-8"><title>Entrar</title>';
    echo '<h1>Painel de Chamados</h1>';
    echo '<form method="post"><input name="login" placeholder="usuario">'
       . '<input type="password" name="senha" placeholder="senha">'
       . '<button>Entrar</button></form>';
    exit;
}

exigirLogin($db);

// ---------------------------------------------------------------------------
// Exportação CSV (tratada antes de qualquer saída HTML)
// ---------------------------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chamados.csv"');
    exportarCsv($db);
    exit;
}

// ---------------------------------------------------------------------------
// Detalhe de um chamado
// ---------------------------------------------------------------------------
if (isset($_GET['ver'])) {
    $id = filter_var($_GET['ver'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        parametroInvalido();
    }
    exibirDetalhe(verChamado($db, $id));
    exit;
}

// ---------------------------------------------------------------------------
// Listagem + busca
// ---------------------------------------------------------------------------
$busca = $_GET['busca'] ?? '';
if (!is_string($busca)) {
    parametroInvalido();
}
exibirLista($busca, listarChamados($db, $busca), mediaResposta($db));

// A apresentação recebe os dados já autorizados e não faz consultas.
function exibirDetalhe(?array $c): void
{
    echo '<!doctype html><meta charset="utf-8"><title>Chamado</title>';
    if (!$c) {
        echo '<p>Chamado nao encontrado.</p>';
        return;
    }
    echo '<h1>Chamado #' . $c['id'] . '</h1>';
    echo '<p><b>Titulo:</b> ' . htmlPainel($c['titulo']) . '</p>';
    echo '<p><b>Status:</b> ' . formatarStatus((int) $c['status']) . '</p>';
    echo '<p><b>Prioridade:</b> ' . prioridadeDoChamado($c) . '</p>';
    echo '<p><b>Descricao:</b> ' . htmlPainel($c['descricao']) . '</p>';
    echo '<p><a href="index.php">Voltar</a></p>';
}

function exibirLista(string $busca, array $chamados, float $media): void
{
    $buscaHtml = htmlPainel($busca);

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
        echo '<td>' . htmlPainel($c['titulo']) . '</td>';
        echo '<td>' . formatarStatus((int) $c['status']) . '</td>';
        echo '<td>' . prioridadeDoChamado($c) . '</td>';
        echo '<td>' . htmlPainel($c['tecnico_nome']) . '</td>';
        echo '</tr>';
    }
    echo '</table>';
}
