<?php
/**
 * Bootstrap Utama Aplikasi (Backend saja: REST API + Telegram Webhook)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Env.php';
$envFile = getenv('ENV_FILE');
Env::load($envFile !== false && $envFile !== '' ? $envFile : dirname(__DIR__) . '/.env');

require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/core/Database.php';
require_once ROOT_PATH . '/core/Logger.php';
require_once ROOT_PATH . '/core/Helper.php';
require_once ROOT_PATH . '/core/Auth.php';

// Autoload sederhana untuk class di folder modules/
spl_autoload_register(function (string $className): void {
    $moduleFile = ROOT_PATH . '/modules/' . $className . '.php';
    if (is_file($moduleFile)) {
        require_once $moduleFile;
    }
});
