<?php
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'suporte');
define('DB_USER', getenv('DB_USER') ?: 'painel');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('SMTP_API_KEY', getenv('SMTP_API_KEY') ?: '');
define('EXPORT_DIR', '/var/www/painel/tmp');
date_default_timezone_set('America/Sao_Paulo');