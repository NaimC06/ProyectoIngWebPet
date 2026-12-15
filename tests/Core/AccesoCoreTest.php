<?php

namespace App\Tests\Core;

use App\Entity\Plan;
use App\Entity\Usuario;
use App\Entity\Perro;
use App\Entity\Paseo;
use App\Form\PlanType;
use App\Repository\UsuarioRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Form\FormFactoryInterface;

final class AccesoCoreTest extends WebTestCase
{
    private function comprobarBaseAislada(): void
    {
        $esperada = getenv('CORE_TEST_DB');
        $original = realpath(dirname(__DIR__, 2).'/var/data.db');
        $demo = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        $parametros = static::getContainer()->get(EntityManagerInterface::class)->getConnection()->getParams();
        $efectiva = isset($parametros['path']) ? realpath($parametros['path']) : false;
        if (!$esperada || !realpath($esperada) || !$efectiva || $efectiva !== realpath($esperada) || in_array($efectiva, [$original, $demo], true)) {
            self::fail('La prueba requiere CORE_TEST_DB y una copia SQLite aislada coincidente con DATABASE_URL.');
        }
        $bases = static::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllAssociative('PRAGMA database_list');
        self::assertSame($efectiva, realpath($bases[0]['file']));
    }

    public function testAccesoYDashboard(): void
    {
        $client = static::createClient();
        $this->comprobarBaseAislada();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('<?php', $client->getResponse()->getContent());
        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/admin/core');
        self::assertResponseRedirects('/login');
        $client->request('GET', '/admin/api/resumen');
        self::assertResponseRedirects('/login');
        foreach (['/admin/reportes', '/admin/riesgos'] as $ruta) {
            $client->request('GET', $ruta);
            self::assertResponseRedirects('/login');
        }
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $sufijo = bin2hex(random_bytes(8));
        $admin = (new Usuario())->setNombre('Admin test')->setEmail("admin-$sufijo@example.test")
            ->setRoles(['ROLE_ADMIN'])->setPassword(hash('sha256', $sufijo));
        $cliente = (new Usuario())->setNombre('Cliente test')->setEmail("cliente-$sufijo@example.test")
            ->setRoles(['ROLE_CLIENTE'])->setPassword(hash('sha256', $sufijo));
        $perro = (new Perro())->setNombre('Prueba')->setPropietario($cliente);
        $paseo = (new Paseo())->setCliente($cliente)->setPerro($perro)
            ->setEstado('en_curso')->setFechaHora(new \DateTimeImmutable('2200-01-15 12:00:00 UTC'));
        $plan = (new Plan())->setNombre("Plan test $sufijo")->setPrecio('25.00')->setCantidadPaseos(4)->setDuracionDias(30);
        foreach ([$admin, $cliente, $perro, $paseo, $plan] as $entidad) {
            $em->persist($entidad);
        }
        $em->flush();
        $enCurso = (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM paseo WHERE estado = 'en_curso'");
        $client->loginUser($admin);
        $client->request('GET', '/admin/core');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Core analítico');
        self::assertSelectorTextContains('#resumen h2', 'Indicadores observados');
        self::assertStringNotContainsString('ESCENARIO SINTÉTICO. DATOS PRECARGADOS', $client->getResponse()->getContent());
        self::assertStringContainsString('Inicios de suscripciones', $client->getResponse()->getContent());
        self::assertStringContainsString('las proyecciones reales se mantienen indisponibles', $client->getResponse()->getContent());
        foreach (['/admin/reportes', '/admin/riesgos'] as $ruta) {
            $client->request('GET', $ruta);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('REAL', $client->getResponse()->getContent());
        }
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $tarjetas = $client->getCrawler()->filter('.admin-dashboard__stats .admin-stat')->each(static fn ($tarjeta) => [
            'id' => $tarjeta->attr('data-indicador'),
            'titulo' => trim($tarjeta->filter('.admin-stat__label')->text()),
            'valor' => (int) trim($tarjeta->filter('.admin-stat__value')->text()),
            'detalle' => preg_replace('/\s+/u', ' ', trim($tarjeta->filter('.admin-stat__detail')->text())),
        ]);
        $client->request('GET', '/admin/api/resumen');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $indicadores = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(8, $indicadores);
        self::assertSame($tarjetas, $indicadores);
        $client->request('GET', '/admin');
        $filas = $client->getCrawler()->filter('.admin-pending__row')->each(fn ($n) => trim($n->text()));
        self::assertContains('En curso '.$enCurso, $filas);
        $client->request('GET', '/admin/planes');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('$25.00', $client->getResponse()->getContent());
        $client->request('GET', '/admin/core?desde=2026-12-13&hasta=2026-12-01');
        self::assertResponseStatusCodeSame(400);
        $client->loginUser($cliente);
        $client->request('GET', '/admin/api/resumen');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/core');
        self::assertResponseStatusCodeSame(403);
        foreach (['/admin/reportes', '/admin/riesgos'] as $ruta) {
            $client->request('GET', $ruta);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testFormularioDineroUsaDolares(): void
    {
        static::bootKernel();
        $this->comprobarBaseAislada();
        $plan = new Plan();
        $form = static::getContainer()->get(FormFactoryInterface::class)->create(PlanType::class, $plan, ['csrf_protection' => false]);
        $form->submit(['nombre' => 'Prueba', 'precio' => '25.00', 'cantidadPaseos' => '4', 'duracionDias' => '30', 'estado' => 'activo']);
        self::assertTrue($form->isValid());
        self::assertSame('25', $plan->getPrecio());
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->beginTransaction();
        try {
            $em->persist($plan);
            $em->flush();
            $id = $plan->getId();
            $em->clear();
            self::assertEquals(25.00, (float) $em->find(Plan::class, $id)->getPrecio());
        } finally {
            $em->getConnection()->rollBack();
        }
    }
}
