<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
$esperada = getenv('CORE_TEST_DB');
$original = realpath(dirname(__DIR__, 2).'/var/data.db');
$kernel = new Kernel('test', true);
$kernel->boot();
$conexion = $kernel->getContainer()->get('doctrine')->getConnection();
$parametros = $conexion->getParams();
$ruta = isset($parametros['path']) ? realpath($parametros['path']) : false;
if (!$esperada || !$ruta || $ruta !== realpath($esperada) || $ruta === $original) {
    fwrite(STDERR, "La conexión no apunta a la copia SQLite aislada esperada.\n");
    exit(1);
}
$base = $conexion->fetchAllAssociative('PRAGMA database_list');
if (!isset($base[0]['file']) || realpath($base[0]['file']) !== $ruta) {
    fwrite(STDERR, "La ruta SQLite efectiva no coincide con la copia.\n");
    exit(1);
}
echo "Conexión SQLite aislada verificada.\n";
$kernel->shutdown();
