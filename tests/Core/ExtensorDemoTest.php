<?php

namespace App\Tests\Core;

use App\Command\CoreDemoExtenderCommand;
use App\Core\CoreEngine;
use App\Core\Demo\ExtensorDemo;
use App\Core\Demo\OrigenDemo;
use App\Core\Demo\RenovadorDemo;
use App\Core\Forecast\Pronostico;
use App\Core\Forecast\SeriesTemporales;
use App\Core\Probability\Probabilidad;
use App\Core\Risk\Riesgos;
use App\Core\Statistics\Estadistica;
use App\Entity\Paseo;
use App\Entity\Suscripcion;
use App\Entity\Usuario;
use App\Repository\PaseoRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\UsuarioRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ExtensorDemoTest extends KernelTestCase
{
    private function demo(): array
    {
        $fuente = getenv('CORE_TEST_PREEXT_DB') ?: getenv('CORE_TEST_DEMO_DB');
        $real = realpath(dirname(__DIR__, 2).'/var/data.db');
        $principal = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        if (!$fuente || !realpath($fuente) || in_array(realpath($fuente), [$real, $principal], true)) {
            self::fail('Se requiere una copia demo aislada anterior a la extensión.');
        }
        self::bootKernel();
        $esperada = realpath(getenv('CORE_TEST_DB') ?: '');
        $efectiva = realpath(self::getContainer()->get(Connection::class)->getParams()['path'] ?? '');
        if (!$esperada || $esperada !== $efectiva || $esperada === $real || $esperada === $principal) {
            self::fail('La conexión del kernel no es una copia aislada.');
        }
        $ruta = dirname(__DIR__, 2).'/var/core_demo_test_'.bin2hex(random_bytes(8)).'.db';
        $entrada = new \SQLite3($fuente, SQLITE3_OPEN_READONLY);
        $salida = new \SQLite3($ruta, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        self::assertTrue($entrada->backup($salida));
        self::assertSame('ok', $salida->querySingle('PRAGMA integrity_check'));
        $entrada->close();
        $salida->close();
        $conexion = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $ruta]);
        $origen = new OrigenDemo($conexion);
        return [$conexion, $origen, new ExtensorDemo($conexion, $origen, new RenovadorDemo($conexion, $origen)), $ruta];
    }

    public function testContinuidadFechasYRepeticion(): void
    {
        [$conexion, $origen, $servicio, $ruta] = $this->demo();
        $anterior = getenv('CORE_DATA_MODE');
        putenv('CORE_DATA_MODE=demo');
        try {
            self::assertSame(128, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            $meta = $origen->verificar();
            $series = $origen->series($meta);
            $historico = $conexion->fetchAllAssociative('SELECT * FROM suscripcion ORDER BY id');
            $hash = hash_file('sha256', $ruta);
            self::assertSame(8, $servicio->extender('2027-02-01', 8, true, new \DateTimeImmutable('2026-12-12 12:00:00', new \DateTimeZone('America/Guayaquil')))['crear']);
            self::assertSame($hash, hash_file('sha256', $ruta));
            $resultado = $servicio->extender('2027-02-01', 8, false, new \DateTimeImmutable('2026-12-12 12:00:00', new \DateTimeZone('America/Guayaquil')));
            self::assertSame(8, $resultado['crear']);
            self::assertFileExists($resultado['respaldo']);
            self::assertSame(136, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            self::assertSame(16, (int) $conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones'));
            self::assertSame(8, (int) $conexion->fetchOne("SELECT count(*) FROM core_demo_renovaciones a JOIN core_demo_renovaciones b ON b.usuario_id=a.usuario_id WHERE a.periodo='2026-12' AND b.periodo='2027-01'"));
            self::assertSame(0, (int) $conexion->fetchOne("SELECT count(*) FROM core_demo_renovaciones r JOIN suscripcion s ON s.id=r.suscripcion_id WHERE r.periodo='2027-01' AND (s.fecha_inicio<>'2027-01-11' OR s.fecha_fin<>'2027-02-09' OR s.paseos_utilizados<>0)"));
            self::assertSame($historico, $conexion->fetchAllAssociative('SELECT * FROM suscripcion WHERE id<=128 ORDER BY id'));
            self::assertSame(375, (int) $conexion->fetchOne('SELECT count(*) FROM paseo'));
            self::assertSame(15, (int) $conexion->fetchOne('SELECT count(*) FROM core_demo_meses'));
            self::assertSame($series, $origen->series($origen->verificar()));
            $modelo = new Pronostico();
            foreach ($series as $tipo => $meses) {
                self::assertSame($modelo->calcular($meses), $modelo->calcular($origen->series($origen->verificar())[$tipo]));
            }
            self::assertTrue($servicio->extender('2027-02-01', 8, false, new \DateTimeImmutable('2026-12-12 12:00:00', new \DateTimeZone('America/Guayaquil')))['yaPreparada']);
            self::assertSame([], $conexion->fetchAllAssociative('PRAGMA foreign_key_check'));
            $em = new EntityManager($conexion, self::getContainer()->get(EntityManagerInterface::class)->getConfiguration());
            $u = $this->createStub(UsuarioRepository::class);
            $s = $this->createStub(SuscripcionRepository::class);
            $p = $this->createStub(PaseoRepository::class);
            $u->method('findAll')->willReturn($em->getRepository(Usuario::class)->findAll());
            $s->method('paraAnalisis')->willReturn($em->getRepository(Suscripcion::class)->findAll());
            $p->method('paraAnalisis')->willReturn($em->getRepository(Paseo::class)->findAll());
            $core = new CoreEngine($u, $s, $p, new Estadistica(), new Probabilidad(), new Riesgos(), new SeriesTemporales($modelo), $origen);
            $zona = new \DateTimeZone('America/Guayaquil');
            foreach (['2026-12-12', '2027-01-10', '2027-01-11', '2027-02-01', '2027-02-09', '2027-02-10'] as $dia) {
                $datos = $core->calcular(null, null, new \DateTimeImmutable($dia.' 23:59:59', $zona));
                $esperado = $dia === '2027-02-10' ? 0 : 8;
                self::assertSame($esperado, $datos['clientesVigentes'], $dia);
                self::assertSame($esperado, $datos['suscripcionesVigentes'], $dia);
                self::assertSame($esperado, $datos['clientesConSaldo'], $dia);
                self::assertNotContains('DATOS_INCONSISTENTES', array_column($datos['alertas'], 'codigo'), $dia);
            }
            $comando = new CommandTester(new CoreDemoExtenderCommand($servicio, $conexion));
            self::assertSame(1, $comando->execute(['--hasta'=>'2027-02-01', '--cantidad'=>'8', '--dry-run'=>true]));
            putenv('CORE_DATA_MODE=real');
            try {
                $servicio->extender('2027-02-01', 8, true, new \DateTimeImmutable('2026-12-12 12:00:00', new \DateTimeZone('America/Guayaquil')));
                self::fail('El modo real no debe permitirse.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('modo demo', $error->getMessage());
            }
        } finally {
            $conexion->close();
            $anterior === false ? putenv('CORE_DATA_MODE') : putenv('CORE_DATA_MODE='.$anterior);
        }
    }

    public function testErrorRevierteInserciones(): void
    {
        [$conexion, $origen, $servicio] = $this->demo();
        $anterior = getenv('CORE_DATA_MODE');
        putenv('CORE_DATA_MODE=demo');
        try {
            $conexion->executeStatement("CREATE TRIGGER fallo_extension BEFORE INSERT ON core_demo_renovaciones WHEN NEW.periodo='2027-01' AND (SELECT count(*) FROM core_demo_renovaciones WHERE periodo='2027-01')>=1 BEGIN SELECT RAISE(ABORT, 'fallo simulado'); END");
            try {
                $servicio->extender('2027-02-01', 8, false, new \DateTimeImmutable('2026-12-12 12:00:00', new \DateTimeZone('America/Guayaquil')));
                self::fail('El error debe revertir la transacción.');
            } catch (\Throwable $error) {
                self::assertStringContainsString('fallo simulado', $error->getMessage());
            }
            self::assertSame(128, (int) $conexion->fetchOne('SELECT count(*) FROM suscripcion'));
            self::assertSame(8, (int) $conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones'));
            self::assertSame([], $conexion->fetchAllAssociative('PRAGMA foreign_key_check'));
        } finally {
            $conexion->close();
            $anterior === false ? putenv('CORE_DATA_MODE') : putenv('CORE_DATA_MODE='.$anterior);
        }
    }
}
