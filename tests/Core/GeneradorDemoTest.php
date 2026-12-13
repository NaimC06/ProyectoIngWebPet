<?php

namespace App\Tests\Core;

use App\Core\Demo\GeneradorDemo;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GeneradorDemoTest extends KernelTestCase
{
    public function testReproducibilidadYProteccion(): void
    {
        $esperada = getenv('CORE_TEST_DB');
        $original = realpath(dirname(__DIR__, 2).'/var/data.db');
        $ruta = $esperada ? realpath($esperada) : false;
        if (!$ruta || $ruta === $original) {
            self::fail('Se requiere una copia SQLite aislada.');
        }
        self::bootKernel();
        $efectiva = self::getContainer()->get(\Doctrine\DBAL\Connection::class)->getParams()['path'] ?? '';
        self::assertSame($ruta, realpath($efectiva));
        $generador = self::getContainer()->get(GeneradorDemo::class);
        $var = dirname(__DIR__, 2).'/var/';
        $sufijo = bin2hex(random_bytes(6));
        $clave = bin2hex(random_bytes(16));
        $rutas = [$var.'core_demo_test_a'.$sufijo.'.db', $var.'core_demo_test_b'.$sufijo.'.db', $var.'core_demo_test_c'.$sufijo.'.db', $var.'core_demo_test_d'.$sufijo.'.db'];
        $generador->crear($rutas[0], 15, 42, $clave);
        $generador->crear($rutas[1], 15, 42, $clave);
        $generador->crear($rutas[2], 15, 43, $clave);
        $generador->crear($rutas[3], 15, 43, $clave);
        self::assertFalse($generador->crear($rutas[0], 15, 42, $clave)['creada']);
        $series = [];
        foreach ($rutas as $archivo) {
            $conexion = DriverManager::getConnection(['driver'=>'pdo_sqlite', 'path'=>$archivo]);
            self::assertSame('ok', $conexion->fetchOne('PRAGMA integrity_check'));
            self::assertSame([], $conexion->fetchAllAssociative('PRAGMA foreign_key_check'));
            self::assertSame(15, (int) $conexion->fetchOne('SELECT count(*) FROM core_demo_meses'));
            self::assertTrue(password_verify($clave, $conexion->fetchOne("SELECT password FROM usuario WHERE email='admin@core-demo.test'")));
            self::assertSame(3, (int) $conexion->fetchOne('SELECT count(*) FROM doctrine_migration_versions'));
            self::assertSame(0, (int) $conexion->fetchOne("SELECT count(*) FROM paseo p JOIN core_demo_altas a ON a.usuario_id=p.cliente_id WHERE substr(p.fecha_hora,1,10)<a.fecha_alta"));
            self::assertSame(0, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion s JOIN core_demo_altas a ON a.usuario_id=s.usuario_id WHERE s.fecha_inicio<a.fecha_alta'));
            self::assertSame(0, (int) $conexion->fetchOne('SELECT count(*) FROM paseo p JOIN perro d ON d.id=p.perro_id WHERE d.propietario_id<>p.cliente_id'));
            $series[] = $conexion->fetchFirstColumn('SELECT cliente_id FROM paseo ORDER BY id');
            $conexion->close();
        }
        self::assertSame($series[0], $series[1]);
        self::assertNotSame($series[0], $series[2]);
        self::assertSame($series[2], $series[3]);
        $this->expectException(\RuntimeException::class);
        $generador->crear($rutas[0], 15, 43, $clave);
    }
}
