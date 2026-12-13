<?php

namespace App\Tests\Core;

use App\Core\Demo\OrigenDemo;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class ModoDemoTest extends TestCase
{
    public function testNoAdmiteBaseSinteticaComoRealNiRealComoDemo(): void
    {
        $demo = getenv('CORE_TEST_DEMO_DB');
        $real = getenv('CORE_TEST_DB');
        $original = realpath(dirname(__DIR__, 2).'/var/data.db');
        if (!$demo || !$real || !realpath($demo) || !realpath($real) || realpath($demo) === $original || realpath($real) === $original) {
            self::fail('Se requieren dos bases aisladas.');
        }
        $previo = getenv('CORE_DATA_MODE');
        try {
            putenv('CORE_DATA_MODE=real');
            $conexion = DriverManager::getConnection(['driver'=>'pdo_sqlite', 'path'=>$demo]);
            try {
                (new OrigenDemo($conexion))->verificar();
                self::fail('La base sintética fue aceptada como real.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('CORE_DATA_MODE=demo', $error->getMessage());
            }
            putenv('CORE_DATA_MODE=demo');
            $conexion = DriverManager::getConnection(['driver'=>'pdo_sqlite', 'path'=>$real]);
            try {
                (new OrigenDemo($conexion))->verificar();
                self::fail('Una base sin manifiesto fue aceptada como demo.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('manifiesto', $error->getMessage());
            }
        } finally {
            $previo === false ? putenv('CORE_DATA_MODE') : putenv('CORE_DATA_MODE='.$previo);
        }
    }
}
