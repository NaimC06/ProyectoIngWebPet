<?php

namespace App\Tests\Core;

use App\Entity\Plan;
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
        $parametros = static::getContainer()->get(EntityManagerInterface::class)->getConnection()->getParams();
        $efectiva = isset($parametros['path']) ? realpath($parametros['path']) : false;
        if (!$esperada || !realpath($esperada) || !$efectiva || $efectiva !== realpath($esperada) || $efectiva === $original) {
            self::fail('La prueba requiere CORE_TEST_DB y una copia SQLite aislada coincidente con DATABASE_URL.');
        }
    }

    public function testAccesoYDashboard(): void
    {
        $client = static::createClient();
        $this->comprobarBaseAislada();
        $client->request('GET', '/admin/core');
        self::assertResponseRedirects();
        $repo = static::getContainer()->get(UsuarioRepository::class);
        $admin = $repo->findOneBy(['email' => 'admin@petconcierge.test']);
        self::assertNotNull($admin);
        $client->loginUser($admin);
        $client->request('GET', '/admin/core');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Core analítico');
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $filas = $client->getCrawler()->filter('.admin-pending__row')->each(fn ($n) => trim($n->text()));
        self::assertContains('En curso 3', $filas);
        self::assertSelectorTextNotContains('.admin-bars', 'Sin datos de distribución');
        $client->request('GET', '/admin/planes');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('$25.00', $client->getResponse()->getContent());
        $client->request('GET', '/admin/core?desde=2026-12-13&hasta=2026-12-01');
        self::assertResponseStatusCodeSame(400);
        $cliente = $repo->findOneBy(['email' => 'cliente1@petconcierge.test']);
        self::assertNotNull($cliente);
        $client->loginUser($cliente);
        $client->request('GET', '/admin/core');
        self::assertResponseStatusCodeSame(403);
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
