<?php
/**
 * PawNest & CozyPaws - PHPUnit Test Bootstrap
 */

declare(strict_types=1);

if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/validator.php';
require_once __DIR__ . '/../includes/auth.php';

foreach (glob(__DIR__ . '/../models/*.php') ?: [] as $modelFile) {
    require_once $modelFile;
}

foreach (glob(__DIR__ . '/../repository/*.php') ?: [] as $repoFile) {
    require_once $repoFile;
}

if (ob_get_level() > 0) {
    ob_end_clean();
}
