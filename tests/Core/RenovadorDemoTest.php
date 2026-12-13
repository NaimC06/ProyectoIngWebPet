<?php

namespace App\Tests\Core;

use App\Command\CoreDemoRenovarCommand;
use App\Core\Demo\GeneradorDemo;
use App\Core\Demo\OrigenDemo;
use App\Core\Demo\RenovadorDemo;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class RenovadorDemoTest extends KernelTestCase
{
    private function demo(): array
    {
        $esperada = getenv('CORE_TEST_DB');
        if (!$esperada || !realpath($esperada) || realpath($esperada) === realpath(dirname(__DIR__, 2).'/var/data.db')) {
            self::fail('Se requiere una base de pruebas aislada.');
        }
        self::bootKernel();
        $efectiva = self::getContainer()->get(Connection::class)->getParams()['path'] ?? '';
        self::assertSame(realpath($esperada), realpath($efectiva));
        $ruta = dirname(__DIR__, 2).'/var/core_demo_test_'.bin2hex(random_bytes(6)).'.db';
        self::getContainer()->get(GeneradorDemo::class)->crear($ruta, 15, 42, bin2hex(random_bytes(16)));
        $conexion = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $ruta]);
        $origen = new OrigenDemo($conexion);
        return [$conexion, $origen, new RenovadorDemo($conexion, $origen), $ruta];
    }

    public function testSimulacionRenovacionEIdempotencia(): void
    {
        [$conexion, $origen, $servicio, $ruta] = $this->demo();
        $anterior = getenv('CORE_DATA_MODE');
        putenv('CORE_DATA_MODE=demo');
        try {
            $meta = $origen->verificar();
            $series = $origen->series($meta);
            $historicas = $conexion->fetchAllAssociative('SELECT * FROM suscripcion ORDER BY id');
            $hash = hash_file('sha256', $ruta);
            $previsto = $servicio->renovar(8, true);
            self::assertSame(8, $previsto['crear']);
            self::assertSame($hash, hash_file('sha256', $ruta));
            self::assertSame(0, (int) $conexion->fetchOne("SELECT count(*) FROM sqlite_master WHERE name='core_demo_renovaciones'"));
            $resultado = $servicio->renovar(8, false);
            self::assertSame(8, $resultado['crear']);
            self::assertFileExists($resultado['respaldo']);
            self::assertSame(128, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            self::assertSame(8, (int) $conexion->fetchOne('SELECT count(DISTINCT usuario_id) FROM core_demo_renovaciones'));
            self::assertSame(0, (int) $conexion->fetchOne("SELECT count(*) FROM core_demo_renovaciones r JOIN suscripcion s ON s.id=r.suscripcion_id JOIN suscripcion h ON h.usuario_id=s.usuario_id AND h.id<>s.id AND h.fecha_inicio<=s.fecha_fin AND h.fecha_fin>=s.fecha_inicio"));
            self::assertSame(0, (int) $conexion->fetchOne("SELECT count(*) FROM core_demo_renovaciones r JOIN suscripcion s ON s.id=r.suscripcion_id WHERE s.fecha_fin<>date(s.fecha_inicio, '+29 days') OR s.paseos_utilizados<>0 OR s.estado<>'activa'"));
            self::assertSame($historicas, $conexion->fetchAllAssociative('SELECT * FROM suscripcion WHERE id <= 120 ORDER BY id'));
            self::assertSame(375, (int) $conexion->fetchOne('SELECT count(*) FROM paseo'));
            self::assertSame($series, $origen->series($origen->verificar()));
            self::assertTrue($servicio->renovar(8, true)['yaPreparada']);
            self::assertTrue($servicio->renovar(8, false)['yaPreparada']);
            self::assertSame(128, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            try {
                $servicio->renovar(7, false);
                self::fail('Una cantidad distinta no debe aceptarse.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('cantidad', $error->getMessage());
            }
            try {
                $servicio->renovar(8, true, new \DateTimeImmutable('first day of next month', new \DateTimeZone('America/Guayaquil')));
                self::fail('No se debe renovar una demo obsoleta.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('obsoleta', $error->getMessage());
            }
            $comando = new CommandTester(new CoreDemoRenovarCommand($servicio, $conexion));
            self::assertSame(1, $comando->execute(['--cantidad' => '8', '--dry-run' => true]));
            putenv('CORE_DATA_MODE=real');
            try {
                $servicio->renovar(8, true);
                self::fail('El modo real no debe permitirse.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('modo demo', $error->getMessage());
            }
        } finally {
            $conexion->close();
            $anterior === false ? putenv('CORE_DATA_MODE') : putenv('CORE_DATA_MODE='.$anterior);
        }
    }

    public function testFalloRevierteTodasLasInserciones(): void
    {
        [$conexion, $origen, $servicio] = $this->demo();
        $anterior = getenv('CORE_DATA_MODE');
        putenv('CORE_DATA_MODE=demo');
        try {
            $conexion->executeStatement('CREATE TABLE core_demo_renovaciones (usuario_id INTEGER NOT NULL REFERENCES usuario(id), periodo TEXT NOT NULL, suscripcion_id INTEGER NOT NULL UNIQUE REFERENCES suscripcion(id), cantidad INTEGER NOT NULL, creado_en TEXT NOT NULL, PRIMARY KEY(usuario_id, periodo))');
            $conexion->executeStatement("CREATE TRIGGER core_prueba_fallo BEFORE INSERT ON core_demo_renovaciones WHEN (SELECT count(*) FROM core_demo_renovaciones)>=1 BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
            try {
                $servicio->renovar(8, false);
                self::fail('El disparador debe provocar un error.');
            } catch (\Throwable $error) {
                self::assertStringContainsString('fallo de prueba', $error->getMessage());
            }
            self::assertSame(120, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            self::assertSame(0, (int) $conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones'));
            self::assertSame([], $conexion->fetchAllAssociative('PRAGMA foreign_key_check'));
        } finally {
            $conexion->close();
            $anterior === false ? putenv('CORE_DATA_MODE') : putenv('CORE_DATA_MODE='.$anterior);
        }
    }
}
