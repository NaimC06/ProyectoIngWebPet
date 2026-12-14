<?php

namespace App\Tests\Core;

use App\Core\Demo\OrigenDemo;
use App\Core\CoreEngine;
use App\Core\Forecast\Pronostico;
use App\Core\Forecast\SeriesTemporales;
use App\Repository\UsuarioRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DemoPersistenteTest extends WebTestCase
{
    public function testArchivoOrigenEsPHPAutocargable(): void
    {
        $archivo = dirname(__DIR__, 2).'/src/Core/Demo/OrigenDemo.php';
        self::assertStringStartsWith('<?php', file_get_contents($archivo));
        self::assertTrue(class_exists(OrigenDemo::class));
    }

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
        $bases = $conexion->fetchAllAssociative('PRAGMA database_list');
        self::assertSame(realpath($ruta), realpath($bases[0]['file']));
        $origen = static::getContainer()->get(OrigenDemo::class);
        $meta = $origen->verificar();
        self::assertSame('synthetic', $meta['tipo']);
        self::assertSame(15, count($meta['lista_meses']));
        $series = $origen->series($meta);
        self::assertSame($meta['clientes'], array_sum($series['clientes']));
        self::assertSame($meta['historicas'], array_sum($series['suscripciones']));
        self::assertSame($meta['historicas'] + $meta['ciclosIniciales'] + $meta['ciclosContinuidad'], $meta['suscripciones']);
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
        $motor = static::getContainer()->get(CoreEngine::class);
        $foto = $motor->calcular();
        $zona = new \DateTimeZone('America/Guayaquil');
        $inicio = new \DateTimeImmutable('2026-07-18 00:00:00', $zona);
        $fin = new \DateTimeImmutable('2026-11-18 23:59:59.999999', $zona);
        $filtrado = $motor->calcular($inicio, $fin);
        $resultadoSql = $conexion->fetchAssociative("SELECT count(*) AS total, sum(estado = 'cancelado') AS cancelados FROM paseo WHERE date(datetime(fecha_hora, '-5 hours')) BETWEEN ? AND ?", ['2026-07-18', '2026-11-18']);
        self::assertSame((int) $resultadoSql['total'], $filtrado['totalPaseos']);
        self::assertSame((int) $resultadoSql['cancelados'], $filtrado['estados']['cancelado']);
        $client->request('GET', '/admin/core');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('ESCENARIO SINTÉTICO. DATOS PRECARGADOS PARA DOCENCIA', $client->getResponse()->getContent());
        self::assertStringContainsString('Clientes '.$meta['clientes'].', suscripciones '.$meta['suscripciones'].', paseos '.$meta['paseos'], $client->getResponse()->getContent());
        self::assertStringContainsString('meses cerrados, '.$meta['historicas'].' inicios sintéticos', $client->getResponse()->getContent());
        self::assertStringContainsString($foto['estados']['cancelado'].' cancelados / '.$foto['cerrados'].' cerrados', $client->getResponse()->getContent());
        self::assertStringContainsString('Sin fechas se incluyen todos los paseos válidos', $client->getResponse()->getContent());
        self::assertStringContainsString('no son clientes ni ventas reales', $client->getResponse()->getContent());
        self::assertStringContainsString('no un intervalo de confianza', $client->getResponse()->getContent());
        self::assertStringContainsString('de cada 100 meses hipotéticos', $client->getResponse()->getContent());
        foreach ($series as $magnitud => $datos) {
            self::assertCount(count($datos), $client->getCrawler()->filter('svg[aria-label^="Serie sintética mensual de '.$magnitud.'"] circle'));
            self::assertStringContainsString('se registraron '.array_sum($datos), $client->getResponse()->getContent());
        }
        $client->request('GET', '/admin/core?desde=2026-07-18&hasta=2026-11-18');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('18/07/2026 a 18/11/2026', $client->getResponse()->getContent());
        self::assertSelectorTextContains('.core-analytics__kpi:nth-child(5) strong', (string) $filtrado['totalPaseos']);
        self::assertStringContainsString($filtrado['estados']['cancelado'].' cancelados / '.$filtrado['cerrados'].' cerrados', $client->getResponse()->getContent());
        $client->request('GET', '/admin/core?desde=2100-01-01&hasta=2100-01-31');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.core-analytics__kpi:nth-child(6) strong', 'Sin datos suficientes');
        $client->request('GET', '/admin/core');
        self::assertResponseIsSuccessful();
        $dia = (new \DateTimeImmutable('now', new \DateTimeZone('America/Guayaquil')))->format('Y-m-d');
        $vigentes = (int) $conexion->fetchOne("SELECT count(*) FROM suscripcion WHERE estado='activa' AND fecha_inicio<=? AND fecha_fin>=?", [$dia, $dia]);
        $unicos = (int) $conexion->fetchOne("SELECT count(DISTINCT usuario_id) FROM suscripcion WHERE estado='activa' AND fecha_inicio<=? AND fecha_fin>=?", [$dia, $dia]);
        self::assertStringContainsString('Suscripciones vigentes: '.$vigentes, $client->getResponse()->getContent());
        self::assertStringContainsString('Renovaciones sintéticas del mes actual: '.$meta['renovacionesActuales'], $client->getResponse()->getContent());
        if ($meta['continuidadValida']) {
            self::assertStringContainsString('Cobertura de la demostración:', $client->getResponse()->getContent());
            self::assertStringContainsString('09/02/2027', $client->getResponse()->getContent());
        }
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $tarjetas = $client->getCrawler()->filter('.admin-stat')->each(fn ($n) => trim($n->text()));
        self::assertTrue((bool) array_filter($tarjetas, fn ($t) => str_contains($t, 'Clientes con plan activo '.$unicos.' ')));
        self::assertTrue((bool) array_filter($tarjetas, fn ($t) => str_contains($t, 'Suscripciones activas '.$vigentes.' ')));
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
