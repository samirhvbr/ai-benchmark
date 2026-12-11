<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/../code/config.php';
require __DIR__ . '/../code/lib.php';
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');
$checks = 0;
function check($ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
function ids(array $rows): array { return array_map('intval', array_column($rows, 'id')); }
function oldPriority(int $p, ?int $m): string {
    if ($m !== null) {
        if ($p >= 3) {
            if ($m > 30) {
                if ($p == 4) { return 'CRITICO - SLA estourado'; }
                else { return 'Alto - atrasado'; }
            } else { return 'Alto - dentro do SLA'; }
        } else { return 'Normal'; }
    } else { return 'Aguardando 1a resposta'; }
}
check(formatarStatus(1) === 'Aberto' && formatarStatus(2) === 'Em atendimento' && formatarStatus(3) === 'Resolvido', 'status');
foreach (range(-3, 8) as $p) {
    foreach ([null, -1, 0, 1, 29, 30, 31, 100] as $m) {
        check(rotuloPrioridade($p, $m) === oldPriority($p, $m), 'priority equivalence');
    }
}
$signatures = ['autenticar' => [3, '?array'], 'formatarStatus' => [1, 'string'], 'rotuloPrioridade' => [2, 'string'], 'listarChamados' => [2, 'array'], 'verChamado' => [2, '?array'], 'mediaResposta' => [1, 'float'], 'exportarCsv' => [1, 'void']];
foreach ($signatures as $name => [$count, $return]) {
    $r = new ReflectionFunction($name);
    check($r->getNumberOfParameters() === $count && (string) $r->getReturnType() === $return, 'signature ' . $name);
}
check(autenticar($db, 'ana', 'errada') === null && autenticar($db, 'inexistente', 'senha123') === null, 'invalid login');
$user = autenticar($db, 'ana', 'senha123');
check(array_keys($user) === ['id', 'nome', 'papel'] && (int) $user['id'] === 1, 'auth return');
$hash = $db->query('SELECT senha FROM usuarios WHERE id=1')->fetch_assoc()['senha'];
check(strncmp($hash, 'sha256:', 7) === 0 && password_verify(hash('sha256', 'senha123'), substr($hash, 7)), 'legacy upgrade');
check(autenticar($db, 'ana', 'senha123') !== null && autenticar($db, 'ana', 'errada') === null, 'modern login');
foreach ([str_repeat('a', 80), "abc\0def"] as $password) {
    $md5 = md5($password);
    $db->query("UPDATE usuarios SET senha='$md5' WHERE id=1");
    check(autenticar($db, 'ana', $password) !== null, 'unrestricted legacy password');
    check(autenticar($db, 'ana', $password) !== null && autenticar($db, 'ana', $password . 'x') === null, 'untruncated modern password');
}
$db->query("UPDATE usuarios SET senha=MD5('senha123') WHERE id=1");
unset($_SESSION);
check(ids(listarChamados($db)) === [105,104,103,102,101], 'internal listing');
check(mediaResposta($db) === 77 / 3, 'internal average without SQL rounding');
foreach ([[1,'cliente',[105,102,101],77/3], [2,'cliente',[104,103],0], [3,'tecnico',[105,104,103,102,101],77/3], [4,'tecnico',[105,104,103,102,101],77/3]] as [$uid,$role,$expected,$avg]) {
    $_SESSION = ['uid'=>$uid, 'papel'=>$role];
    $before = (int) $db->query("SHOW SESSION STATUS LIKE 'Com_stmt_execute'")->fetch_row()[1];
    $queries = (int) $db->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch_row()[1];
    $rows = listarChamados($db);
    $afterQueries = (int) $db->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch_row()[1];
    check($afterQueries - $queries === 1, 'single SELECT listing');
    check(ids($rows) === $expected, 'visibility listing ' . $uid);
    check(abs(mediaResposta($db) - $avg) < 0.0001, 'visibility average ' . $uid);
    foreach (range(101,105) as $id) {
        check((verChamado($db, $id) !== null) === in_array($id, $expected, true), 'visibility detail');
    }
    check(listarChamados($db, "' OR 1=1 -- ") === [], 'SQL injection bound');
    check(listarChamados($db, 'no-match') === [], 'empty search');
    foreach ($rows as $row) { check(isset($row['tecnico_nome']), 'technician key'); }
}
$_SESSION = ['uid'=>1, 'papel'=>'cliente'];
check(ids(listarChamados($db, 'Lentidao')) === [102], 'title search');
check(ids(listarChamados($db, '%')) === [105,102,101], 'LIKE wildcard compatibility');
$_SESSION = ['uid'=>999, 'papel'=>'cliente'];
check(listarChamados($db) === [] && mediaResposta($db) === 0.0, 'no records');
$_SESSION = ['uid'=>1, 'papel'=>'invalido'];
check(listarChamados($db) === [] && verChamado($db,101) === null, 'unknown role denied');
foreach (['=1+1','+SUM(A1:A2)','-1+2','@SUM(A1)',"\tformula", "\rformula", "\nformula", '  =1+1'] as $v) {
    check(textoSeguroCsv($v) === "'".$v, 'formula guard');
}
check(textoSeguroCsv('Titulo normal') === 'Titulo normal', 'ordinary CSV');
check(textoSeguroCsv('-') === '-', 'unassigned technician sentinel');
$db->begin_transaction();
$db->query('DELETE FROM chamados');
unset($_SESSION);
check(mediaResposta($db) === 0.0 && listarChamados($db) === [] && verChamado($db,101) === null, 'empty database');
$db->rollback();
print "PHP: $checks verificações aprovadas\n";
