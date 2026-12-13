<?php

namespace App\Tests\Core;

use App\Core\Demo\OrigenDemo;
use App\Core\Forecast\Pronostico;
use App\Core\Forecast\SeriesTemporales;
use App\Repository\UsuarioRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DemoPersistenteTest extends WebTestCase
{
    #[RunInSeparateProcess]
    public function testDemoPersistenteYAcceso(): void
    {
        $ruta = getenv('CORE_TEST_DEMO_DB');
        $original = realpath(dirname(__DIR__, 2).'/var/data.db');
        $demoPrincipal = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        if (!$ruta || !realpath($ruta) || realpath($ruta) === $original || realpath($ruta) === $demoPrincipal) {
            self::fail('Se requiere una copia aislada de la demo mediante CORE_TEST_DEMO_DB.');
        }
        $url = 'sqlite:///'.str_replace('\\', '/', realpath($ruta));
        putenv('DATABASE_URL='.$url);
        putenv('CORE_DATA_MODE=demo');
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = $url;
        $_SERVER['CORE_DATA_MODE'] = $_ENV['CORE_DATA_MODE'] = 'demo';
        $client = static::createClient();
        $conexion = static::getContainer()->get(Connection::class);
        self::assertSame(realpath($ruta), realpath($conexion->getParams()['path']));
        $origen = static::getContainer()->get(OrigenDemo::class);
        $meta = $origen->verificar();
        self::assertSame('synthetic', $meta['tipo']);
        self::assertSame(15, count($meta['lista_meses']));
        $series = $origen->series($meta);
        self::assertSame($meta['clientes'], array_sum($series['clientes']));
        self::assertSame($meta['suscripciones'], array_sum($series['suscripciones']));
        self::assertSame((int) $conexion->fetchOne("SELECT count(*) FROM paseo WHERE estado = 'completado'"), array_sum($series['paseos']));
        foreach ($series as $datos) {
            self::assertTrue((new SeriesTemporales(new Pronostico()))->evaluar($datos, true)['pronostico']['disponible']);
        }
        $client->request('GET', '/admin/core');
        self::assertResponseRedirects();
        $repo = static::getContainer()->get(UsuarioRepository::class);
        $admin = $repo->findOneBy(['email' => 'admin@core-demo.test']);
        self::assertNotNull($admin);
        $client->loginUser($admin);
        $client->request('GET', '/admin/core');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('ESCENARIO SINTÉTICO. DATOS PRECARGADOS PARA DOCENCIA', $client->getResponse()->getContent());
        self::assertStringContainsString('Clientes 60, suscripciones 120, paseos 375', $client->getResponse()->getContent());
        $cliente = static::getContainer()->get(UsuarioRepository::class)->findOneBy(['email' => 'cliente1@core-demo.test']);
        $client->loginUser($cliente);
        $client->request('GET', '/admin/core');
        self::assertResponseStatusCodeSame(403);
        $conexion = static::getContainer()->get(Connection::class);
        $origen = static::getContainer()->get(OrigenDemo::class);
        $antes = $origen->series($meta)['paseos'];
        $conexion->beginTransaction();
        try {
            $conexion->executeStatement("INSERT INTO paseo (cliente_id, perro_id, paseador_id, fecha_hora, precio, estado, observaciones, creado_en) SELECT cliente_id, perro_id, paseador_id, fecha_hora, precio, estado, observaciones, creado_en FROM paseo WHERE estado='completado' LIMIT 1");
            $despues = $origen->series($meta)['paseos'];
            self::assertSame(array_sum($antes) + 1, array_sum($despues));
            self::assertSame(1, count(array_diff_assoc($despues, $antes)));
            $modelo = new Pronostico();
            self::assertEqualsWithDelta(1 / 15, $modelo->calcular($despues)['horizontes'][30] - $modelo->calcular($antes)['horizontes'][30], 1e-9);
        } finally {
            $conexion->rollBack();
        }
    }
}
