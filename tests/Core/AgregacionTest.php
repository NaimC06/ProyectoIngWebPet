<?php

namespace App\Tests\Core;

use App\Core\CoreEngine;
use App\Core\Forecast\Pronostico;
use App\Core\Probability\Probabilidad;
use App\Core\Risk\Riesgos;
use App\Core\Simulation\Simulacion;
use App\Core\Statistics\Estadistica;
use App\Entity\Plan;
use App\Entity\Suscripcion;
use App\Entity\Usuario;
use App\Repository\PaseoRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\UsuarioRepository;
use PHPUnit\Framework\TestCase;

final class AgregacionTest extends TestCase
{
    private function motor(array $usuarios, array $suscripciones): CoreEngine
    {
        $u = $this->createStub(UsuarioRepository::class);
        $s = $this->createStub(SuscripcionRepository::class);
        $p = $this->createStub(PaseoRepository::class);
        $u->method('findAll')->willReturn($usuarios);
        $s->method('findAll')->willReturn($suscripciones);
        $p->method('findAll')->willReturn([]);
        return new CoreEngine($u, $s, $p, new Estadistica(), new Probabilidad(), new Pronostico(), new Simulacion(), new Riesgos());
    }

    public function testVacio(): void
    {
        $r = $this->motor([], [])->calcular();
        self::assertSame(0, $r['roles']['clientes']);
        self::assertSame(0, $r['clientesVigentes']);
        self::assertSame(0, $r['totalPaseos']);
        self::assertNull($r['cancelacion']);
        self::assertSame([], $r['alertas']);
    }

    public function testClienteUnicoConDosPlanes(): void
    {
        $usuario = (new Usuario())->setRoles(['ROLE_CLIENTE']);
        $plan = (new Plan())->setNombre('Plan')->setPrecio('25.00')->setCantidadPaseos(5);
        $inicio = new \DateTimeImmutable('2000-01-01');
        $fin = new \DateTimeImmutable('2100-01-01');
        $s1 = (new Suscripcion())->setUsuario($usuario)->setPlan($plan)->setFechaInicio($inicio)->setFechaFin($fin);
        $s2 = (new Suscripcion())->setUsuario($usuario)->setPlan($plan)->setFechaInicio($inicio)->setFechaFin($fin);
        $r = $this->motor([$usuario], [$s1, $s2, new Suscripcion()])->calcular();
        self::assertSame(1, $r['clientesVigentes']);
        self::assertSame(2, $r['suscripcionesVigentes']);
        self::assertSame(['Plan' => 2], $r['planesVigentes']);
        self::assertEquals(50, $r['valorNominalVigente']);
        self::assertContains('DATOS_INCONSISTENTES', array_column($r['alertas'], 'codigo'));
    }
}
