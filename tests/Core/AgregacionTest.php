<?php

namespace App\Tests\Core;

use App\Core\CoreEngine;
use App\Core\Forecast\Pronostico;
use App\Core\Forecast\SeriesTemporales;
use App\Core\Probability\Probabilidad;
use App\Core\Risk\Riesgos;
use App\Core\Simulation\Simulacion;
use App\Core\Statistics\Estadistica;
use App\Entity\Plan;
use App\Entity\Paseo;
use App\Entity\Suscripcion;
use App\Entity\Usuario;
use App\Repository\PaseoRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\UsuarioRepository;
use PHPUnit\Framework\TestCase;

final class AgregacionTest extends TestCase
{
    private function motor(array $usuarios, array $suscripciones, array $paseos = []): CoreEngine
    {
        $u = $this->createStub(UsuarioRepository::class);
        $s = $this->createStub(SuscripcionRepository::class);
        $p = $this->createStub(PaseoRepository::class);
        $u->method('findAll')->willReturn($usuarios);
        $s->method('paraAnalisis')->willReturn($suscripciones);
        $p->method('paraAnalisis')->willReturn($paseos);
        return new CoreEngine($u, $s, $p, new Estadistica(), new Probabilidad(), new Riesgos(), new SeriesTemporales(new Pronostico()));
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
    public function testFiltroPorDiaLocalYEstados(): void
    {
        $zona = new \DateTimeZone('America/Guayaquil');
        $desde = new \DateTimeImmutable('2026-12-12 00:00:00', $zona);
        $hasta = new \DateTimeImmutable('2026-12-12 23:59:59', $zona);
        $paseos = [
            (new Paseo())->setEstado('programado')->setFechaHora(new \DateTimeImmutable('2026-12-12 04:59:59 UTC')),
            (new Paseo())->setEstado('en_curso')->setFechaHora(new \DateTimeImmutable('2026-12-12 05:00:00 UTC')),
            (new Paseo())->setEstado('completado')->setFechaHora(new \DateTimeImmutable('2026-12-13 04:59:59 UTC')),
            (new Paseo())->setEstado('cancelado')->setFechaHora(new \DateTimeImmutable('2026-12-13 05:00:00 UTC')),
        ];
        $datos = $this->motor([], [], $paseos)->calcular($desde, $hasta);
        self::assertSame(['programado' => 0, 'en_curso' => 1, 'completado' => 1, 'cancelado' => 0], $datos['estados']);
        self::assertSame(2, $datos['totalPaseos']);
        self::assertSame(['2026-12' => 1], $datos['seriesReales']['paseos']['meses']);
        self::assertFalse($datos['seriesReales']['paseos']['pronostico']['disponible']);
    }

}
