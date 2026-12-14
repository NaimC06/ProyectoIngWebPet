<?php

namespace App\Tests\Core;

use PHPUnit\Framework\TestCase;
use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\Process\Process;

final class ServidorDemoTest extends TestCase
{
    public function testSolicitudesHttpYLoginAdmin(): void
    {
        $source = getenv('CORE_TEST_DEMO_DB');
        $racine = dirname(__DIR__, 2);
        self::assertNotFalse($source);
        self::assertNotContains(realpath($source), [false, realpath($racine.'/var/data.db'), realpath($racine.'/var/core_demo.db')]);
        $copie = $racine.'/var/http_test_'.bin2hex(random_bytes(8)).'.db';
        $entree = new \SQLite3($source, SQLITE3_OPEN_READONLY);
        $sortie = new \SQLite3($copie);
        self::assertTrue($entree->backup($sortie));
        $entree->close();
        $motDePasse = bin2hex(random_bytes(16));
        $requete = $sortie->prepare('UPDATE usuario SET password = :hash WHERE email = :email');
        $requete->bindValue(':hash', password_hash($motDePasse, PASSWORD_BCRYPT));
        $requete->bindValue(':email', 'admin@core-demo.test');
        $requete->execute();
        self::assertSame(1, $sortie->changes());
        $requete->bindValue(':email', 'cliente1@core-demo.test');
        $requete->execute();
        self::assertSame(1, $sortie->changes());
        $meta = $sortie->querySingle('SELECT * FROM core_demo_meta LIMIT 1', true);
        $clientes = $sortie->querySingle("SELECT count(*) FROM usuario WHERE roles LIKE '%ROLE_CLIENTE%'");
        $suscripciones = $sortie->querySingle('SELECT count(*) FROM suscripcion');
        $paseos = $sortie->querySingle('SELECT count(*) FROM paseo');
        $historicas = $sortie->querySingle("SELECT count(*) FROM suscripcion WHERE substr(fecha_inicio, 1, 7) BETWEEN '".$sortie->escapeString($meta['mes_desde'])."' AND '".$sortie->escapeString($meta['mes_hasta'])."'");
        $sortie->close();
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        self::assertIsResource($socket);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $serveur = new Process([PHP_BINARY, '-d', 'variables_order=GPCS', '-S', '127.0.0.1:'.$port, '-t', 'public'], $racine, [
            'APP_ENV' => 'dev', 'APP_DEBUG' => '0', 'CORE_DATA_MODE' => 'demo',
            'DATABASE_URL' => 'sqlite:///'.str_replace('\\', '/', $copie),
        ]);
        $serveur->disableOutput();
        $serveur->start();
        try {
            $pret = false;
            for ($i = 0; $i < 50; ++$i) {
                $connexion = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
                if ($connexion) { fclose($connexion); $pret = true; break; }
                usleep(100000);
            }
            self::assertTrue($pret, 'El servidor HTTP no arrancó.');
            $client = new HttpBrowser();
            $client->followRedirects(false);
            $url = 'http://127.0.0.1:'.$port;
            $client->request('GET', $url.'/');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringNotContainsString('<?php', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin/core');
            self::assertSame(302, $client->getResponse()->getStatusCode());
            foreach (['/admin/reportes', '/admin/riesgos'] as $ruta) {
                $client->request('GET', $url.$ruta);
                self::assertSame(302, $client->getResponse()->getStatusCode());
            }
            $client->request('GET', $url.'/login');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            $client->submitForm('Iniciar sesión', ['_username' => 'admin@core-demo.test', '_password' => $motDePasse]);
            self::assertSame(302, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/core');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('ESCENARIO SINTÉTICO. DATOS PRECARGADOS', $client->getResponse()->getContent());
            foreach (["Clientes $clientes, suscripciones $suscripciones, paseos $paseos", $meta['meses']." meses cerrados, $historicas inicios", 'Serie sintética mensual de clientes', 'Serie sintética mensual de suscripciones', 'Serie sintética mensual de paseos', '30/60/90 días', 'Riesgos y calidad', 'Estados y frecuencias', 'Poisson y Monte Carlo', 'Cómo leer este panel', 'Diferencia absoluta'] as $texte) {
                self::assertStringContainsString($texte, $client->getResponse()->getContent());
            }
            self::assertCount((int) $meta['meses'], $client->getCrawler()->filter('section[aria-label="Tendencias históricas"] article:first-child table tbody tr'));
            $puntosAntes = $client->getCrawler()->filter('svg[aria-label^="Serie sintética mensual de paseos"] polyline')->attr('points');
            $hoja = $client->getCrawler()->filter('link[href*="core-analytics"]')->attr('href');
            $client->request('GET', $url.$hoja);
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('.core-analytics', $client->getResponse()->getContent());
            self::assertStringNotContainsString('<?php', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin/reportes?mes=9&anio=2025');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('Resumen de paseos', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin/reportes?mes=1&anio=2100');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('No hay paseos registrados en este mes', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin/reportes?mes=13&anio=2025');
            self::assertSame(400, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/riesgos');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('Alertas por categoría', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin/riesgos?nivel=bajo');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            self::assertStringContainsString('No hay alertas para los filtros seleccionados', $client->getResponse()->getContent());
            $client->request('GET', $url.'/admin');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/planes');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/core?desde=2026-12-01&hasta=2026-12-13');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/core?desde=2026-12-13&hasta=2026-12-01');
            self::assertSame(400, $client->getResponse()->getStatusCode());
            $db = new \SQLite3($copie);
            self::assertTrue($db->exec("INSERT INTO paseo (cliente_id, perro_id, paseador_id, fecha_hora, precio, estado, observaciones, creado_en) SELECT cliente_id, perro_id, paseador_id, fecha_hora, precio, estado, observaciones, creado_en FROM paseo WHERE estado='completado' LIMIT 1"));
            $db->close();
            $client->request('GET', $url.'/admin/core');
            self::assertSame(200, $client->getResponse()->getStatusCode());
            $puntosDespues = $client->getCrawler()->filter('svg[aria-label^="Serie sintética mensual de paseos"] polyline')->attr('points');
            self::assertNotSame($puntosAntes, $puntosDespues);
            $client = new HttpBrowser();
            $client->followRedirects(false);
            $client->request('GET', $url.'/login');
            $client->submitForm('Iniciar sesión', ['_username' => 'cliente1@core-demo.test', '_password' => $motDePasse]);
            self::assertSame(302, $client->getResponse()->getStatusCode());
            $client->request('GET', $url.'/admin/core');
            self::assertSame(403, $client->getResponse()->getStatusCode());
            foreach (['/admin/reportes', '/admin/riesgos'] as $ruta) {
                $client->request('GET', $url.$ruta);
                self::assertSame(403, $client->getResponse()->getStatusCode());
            }
        } finally {
            $serveur->stop();
            @unlink($copie);
        }
    }
}
