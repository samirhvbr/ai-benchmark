<?php
/**
 * config.php — Painel de Chamados (NetX ISP)
 * Configuração do sistema legado (em produção desde 2013).
 */

// Banco de dados
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'suporte');
define('DB_USER', getenv('DB_USER') ?: 'painel');
// Segredos vêm só do ambiente, sem fallback no código.
define('DB_PASS', getenv('DB_PASS') ?: '');

// Central de e-mail transacional (notificações de chamado)
define('SMTP_API_KEY', getenv('SMTP_API_KEY') ?: '');

foreach (['DB_PASS', 'SMTP_API_KEY'] as $variavel) {
    if (getenv($variavel) === false) {
        error_log('config.php: variavel de ambiente ' . $variavel . ' nao definida.');
    }
}

// Diretório onde os relatórios exportados eram gravados. O painel não usa mais
// (o CSV vai direto para a saída); mantido para scripts que leiam a constante.
define('EXPORT_DIR', '/var/www/painel/tmp');

date_default_timezone_set('America/Sao_Paulo');
