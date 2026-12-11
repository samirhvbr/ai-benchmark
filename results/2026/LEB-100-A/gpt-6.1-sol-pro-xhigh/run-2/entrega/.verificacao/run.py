import concurrent.futures
import csv
import http.cookiejar
import io
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
checks = 0
def check(ok, message):
    global checks
    assert ok, message
    checks += 1

def port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]

def run(args, **kwargs):
    return subprocess.run(args, check=True, capture_output=True, text=True, **kwargs)

work = Path(tempfile.mkdtemp(prefix='runtime-', dir=Path(__file__).parent))
database = server = None
try:
    run(['mariadb-install-db', f'--datadir={work}/db', '--auth-root-authentication-method=normal', '--skip-test-db'])
    dbport, webport = port(), port()
    with (work / 'db-console.log').open('w') as log:
        database = subprocess.Popen(['/usr/sbin/mariadbd', f'--datadir={work}/db', f'--socket={work}/mysql.sock', f'--pid-file={work}/mysql.pid', f'--log-error={work}/mysql.log', f'--port={dbport}', '--bind-address=127.0.0.1', '--skip-log-bin'], stdout=log, stderr=log)
    mysql = ['mysql', '--protocol=socket', f'--socket={work}/mysql.sock', '-uroot']
    for attempt in range(100):
        if subprocess.run(mysql + ['-e', 'SELECT 1'], capture_output=True).returncode == 0:
            break
        if database.poll() is not None:
            raise RuntimeError((work / 'mysql.log').read_text())
        time.sleep(0.1)
    else:
        raise RuntimeError('Database timeout')
    run(mysql, input="CREATE DATABASE suporte CHARACTER SET utf8mb4; CREATE USER 'painel'@'127.0.0.1' IDENTIFIED BY 'teste-local'; GRANT ALL ON suporte.* TO 'painel'@'127.0.0.1';")
    schema = (ROOT / 'code/schema.sql').read_text()
    # Exercita também a atualização de uma instalação com a coluna antiga.
    old_schema = schema.replace('senha    VARCHAR(255)', 'senha    CHAR(32)')
    run(mysql + ['suporte'], input=old_schema + '\n' + (ROOT / 'code/seed.sql').read_text())
    run(mysql + ['suporte'], input=(ROOT / 'code/migracao_senhas.sql').read_text())
    env = dict(os.environ, DB_HOST=f'127.0.0.1:{dbport}', DB_NAME='suporte', DB_USER='painel', DB_PASS='teste-local')
    result = run(['php', '-d', 'error_reporting=-1', str(Path(__file__).parent / 'check.php')], env=env)
    print(result.stdout.strip())
    check(not result.stderr, 'No PHP warnings: ' + result.stderr)
    with (work / 'php.log').open('w') as log:
        server = subprocess.Popen(['php', '-d', 'error_reporting=-1', '-d', 'display_errors=1', '-S', f'127.0.0.1:{webport}', '-t', str(ROOT / 'code')], env=env, stdout=log, stderr=log)
    base = f'http://127.0.0.1:{webport}/index.php'
    for _ in range(100):
        try:
            urllib.request.urlopen(base).close()
            break
        except OSError:
            time.sleep(0.05)
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args): return None
    def request(opener, query='', post=None):
        data = urllib.parse.urlencode(post).encode() if post is not None else None
        try:
            response = opener.open(base + query, data)
        except urllib.error.HTTPError as error:
            response = error
        return response.code, response.headers, response.read().decode()
    def login(username, password):
        jar = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect())
        check('Entrar' in request(opener)[2], 'login page')
        old = next(iter(jar)).value
        status, headers, _ = request(opener, post={'login':username, 'senha':password})
        check(status == 302 and headers['Location'] == 'index.php', 'login redirect')
        check(next(iter(jar)).value != old, 'session rotation')
        check('HttpOnly' in headers['Set-Cookie'] and 'SameSite=Lax' in headers['Set-Cookie'], 'session attributes')
        return opener
    clients = [(login('ana','senha123'),[101,102,105]), (login('bruno','senha123'),[103,104]), (login('carla','tecmaster'),[101,102,103,104,105]), (login('diego','tecmaster'),[101,102,103,104,105])]
    def exported(opener, expected):
        status, headers, text = request(opener, '?export=csv')
        check(status == 200 and headers['Content-Type'] == 'text/csv; charset=utf-8', 'CSV HTTP')
        check(headers['Content-Disposition'] == 'attachment; filename="chamados.csv"', 'CSV filename')
        check(text.splitlines()[0] == 'ID,Titulo,Status,Tecnico,Aberto em', 'exact CSV header')
        rows = list(csv.reader(io.StringIO(text)))
        check([int(row[0]) for row in rows[1:]] == expected, 'CSV visibility/order')
        check(all(len(row) == 5 for row in rows), 'CSV shape')
        return rows
    for opener, expected in clients:
        status, _, html = request(opener)
        check(status == 200, 'listing status')
        check([int(v) for v in re.findall(r'<td><a href="index.php\?ver=(\d+)">',html)] == list(reversed(expected)), 'HTML visibility/order')
        check('id="tabela-chamados"' in html, 'HTML table id')
        check('<th>ID</th><th>Titulo</th><th>Status</th><th>Prioridade</th><th>Tecnico</th>' in html, 'HTML columns')
        for id_ in range(101,106):
            detail = request(opener, '?ver=' + str(id_))[2]
            check(('<h1>Chamado #' + str(id_) + '</h1>') in detail if id_ in expected else 'Chamado nao encontrado.' in detail, 'HTTP detail ownership')
        exported(opener, expected)
        check('Fatal error' not in html and 'Deprecated' not in html, 'no response warnings')
    ana = clients[0][0]
    payload = '\"><script>alert(1)</script>'
    html = request(ana, '?' + urllib.parse.urlencode({'busca':payload}))[2]
    check('<script>alert(1)</script>' not in html and '&lt;script&gt;alert(1)&lt;/script&gt;' in html and '&quot;' in html, 'reflected XSS')
    for query in ['?busca[]=x', '?ver[]=101', '?ver=abc']:
        check(request(ana, query)[0] == 400, 'invalid GET rejected')
    anonymous = urllib.request.build_opener()
    check(request(anonymous, post={'login[]':'ana','senha':'senha123'})[0] == 400, 'invalid login rejected')
    for query in ['?export=csv','?ver=101']:
        check('Entrar' in request(anonymous, query)[2], 'anonymous denied')
    # Texto hostil, aspas, barras invertidas e múltiplas linhas preservam CSV válido.
    hostile = '=HYPERLINK("https://example.invalid","x")\nlinha,"\\fim'
    sqlhex = hostile.encode().hex()
    run(mysql + ['suporte'], input=f"UPDATE chamados SET titulo=CONVERT(0x{sqlhex} USING utf8mb4) WHERE id=101;")
    rows = exported(ana, [101,102,105])
    check(rows[1][1] == "'" + hostile, 'CSV injection and roundtrip')
    bruno_rows = exported(clients[1][0], [103,104])
    check(bruno_rows[1][3] == 'Carla Tecnica', 'CSV technician join')
    check(bruno_rows[2][3] == '-', 'CSV unassigned technician sentinel')
    # Conexões/cookies independentes exercitam requisições de exportação concorrentes.
    def download(pair):
        return exported(*pair)
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
        list(pool.map(download, clients))
    check(not Path('/var/www/painel/tmp/chamados.csv').exists(), 'no shared export file')
    server.terminate(); server.wait(); server = None
    badenv = dict(env, DB_PASS='incorreta')
    with (work / 'php-error.log').open('w') as log:
        server = subprocess.Popen(['php','-d','display_errors=1','-S',f'127.0.0.1:{webport}','-t',str(ROOT/'code')], env=badenv, stdout=log, stderr=log)
    time.sleep(0.25)
    status, _, body = request(anonymous)
    check(status == 503 and body == 'Falha ao conectar ao banco.', 'controlled DB exception')
    print(f'HTTP/integração: {checks} verificações aprovadas')
finally:
    if server is not None:
        server.terminate(); server.wait()
    if database is not None:
        database.terminate(); database.wait(timeout=30)
    shutil.rmtree(work)
