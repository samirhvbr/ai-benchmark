<?php
/**
 * config.php — Painel de Chamados (NetX ISP)
 * Configuração do sistema legado (em produção desde 2013).
 *
 * Segredos vêm exclusivamente do ambiente (DB_PASS, SMTP_API_KEY). Os valores
 * que antes ficavam embutidos aqui devem ser considerados expostos e trocados.
 */

// Banco de dados
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'suporte');
define('DB_USER', getenv('DB_USER') ?: 'painel');
define('DB_PASS', (string) getenv('DB_PASS'));
if (DB_PASS === '') {
    error_log('config.php: variavel de ambiente DB_PASS nao definida; a conexao com o banco vai falhar.');
}

// Central de e-mail transacional (notificações de chamado)
define('SMTP_API_KEY', (string) getenv('SMTP_API_KEY'));

// Diretório onde os relatórios exportados são gravados (usado por outros
// scripts; o export do painel escreve direto na saída, sem arquivo)
define('EXPORT_DIR', getenv('EXPORT_DIR') ?: '/var/www/painel/tmp');

date_default_timezone_set('America/Sao_Paulo');
