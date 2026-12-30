<?php
if (!defined('APP_NAME')) define('APP_NAME', 'PENCATAT METER AIR');
if (!defined('APP_VERSION')) define('APP_VERSION', '1.0.0');
if (!defined('SESSION_TIMEOUT')) define('SESSION_TIMEOUT', 1800);
if (is_file(__DIR__.'/config.local.php')) { require __DIR__.'/config.local.php'; return; }
define('DB_DSN', getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=catatmeter;charset=utf8mb4');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
