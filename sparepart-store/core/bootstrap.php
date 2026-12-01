<?php
/**
 * Bootstrap Utama Aplikasi
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/core/Database.php';
require_once ROOT_PATH . '/core/Logger.php';
require_once ROOT_PATH . '/core/Helper.php';
require_once ROOT_PATH . '/core/Csrf.php';
require_once ROOT_PATH . '/core/Auth.php';

// Autoload sederhana untuk class di folder modules/
spl_autoload_register(function (string $className): void {
    $moduleFile = ROOT_PATH . '/modules/' . $className . '.php';
    if (is_file($moduleFile)) {
        require_once $moduleFile;
    }
});
