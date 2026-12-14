<?php

use App\Kernel;

// En cli-server de Windows las variables heredadas pueden existir en getenv()
// sin aparecer en $_ENV/$_SERVER, que son las fuentes usadas por Dotenv.
foreach (['DATABASE_URL', 'CORE_DATA_MODE'] as $variable) {
    $valor = getenv($variable);
    if ($valor !== false) {
        $_ENV[$variable] = $_SERVER[$variable] = $valor;
    }
}

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
