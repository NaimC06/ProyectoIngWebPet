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
use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase
{
    public function testEstadisticaYVacio(): void
    {
        $s = new Estadistica();
        self::assertNull($s->resumen([])['media']);
        $r = $s->resumen([1, 2, 3, 4]);
        self::assertSame(2.5, $r['media']);
        self::assertSame(2.5, $r['mediana']);
        self::assertEqualsWithDelta(sqrt(1.25), $r['desviacion'], 1e-9);
        self::assertSame(2, $s->resumen([3, 1, 2])['mediana']);
    }

    public function testVigencia(): void
    {
        $s = (new Suscripcion())->setFechaInicio(new \DateTimeImmutable('2026-12-01'))->setFechaFin(new \DateTimeImmutable('2026-12-12'))->setPaseosIncluidos(0);
        self::assertTrue(CoreEngine::vigente($s, new \DateTimeImmutable('2026-12-12 23:59')));
        self::assertFalse(CoreEngine::vigente($s, new \DateTimeImmutable('2026-12-13 12:00:00 UTC')));
        $s->setEstado('vencida');
        self::assertFalse(CoreEngine::vigente($s, new \DateTimeImmutable('2026-12-12')));
        self::assertFalse(CoreEngine::vigente(new Suscripcion(), new \DateTimeImmutable()));
    }

    public function testZonaYSaldos(): void
    {
        $suscripcion = (new Suscripcion())
            ->setFechaInicio(new \DateTimeImmutable('2026-12-12'))
            ->setFechaFin(new \DateTimeImmutable('2026-12-12'))
            ->setPaseosIncluidos(1);
        $inicio = new \DateTimeImmutable('2026-12-12 05:00:00 UTC');
        $final = new \DateTimeImmutable('2026-12-13 04:59:59 UTC');
        self::assertTrue($suscripcion->estaVigente($inicio));
        self::assertTrue($suscripcion->estaVigente($final));
        self::assertTrue($suscripcion->puedeUtilizarPaseos($final));
        self::assertFalse($suscripcion->estaVigente(new \DateTimeImmutable('2026-12-13 05:00:00 UTC')));
        self::assertFalse($suscripcion->estaVigente(new \DateTimeImmutable('2026-12-12 04:59:59 UTC')));
        $suscripcion->setPaseosUtilizados(1);
        self::assertTrue($suscripcion->estaVigente($final));
        self::assertFalse($suscripcion->puedeUtilizarPaseos($final));
        $suscripcion->setFechaInicio(new \DateTimeImmutable('2026-12-13'));
        self::assertFalse($suscripcion->estaVigente($final));
    }

    public function testSeriesSinteticasYConvergencia(): void
    {
        $pronostico = new Pronostico();
        $series = new \App\Core\Forecast\SeriesTemporales($pronostico);
        $cero = array_fill_keys(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], 0);
        $resultado = $series->evaluar($cero, true)['pronostico'];
        self::assertTrue($resultado['disponible']);
        self::assertNull($resultado['variacion']);
        self::assertEquals(0, $resultado['error']);
        self::assertFalse($series->evaluar($cero, false)['pronostico']['disponible']);
        $creciente = array_combine(array_keys($cero), [1, 2, 3, 4, 5, 6]);
        $decreciente = array_combine(array_keys($cero), [6, 5, 4, 3, 2, 1]);
        self::assertEqualsWithDelta(5, $pronostico->calcular($creciente)['variacion'], 1e-9);
        self::assertLessThan(0, $pronostico->calcular($decreciente)['variacion']);
        self::assertEqualsWithDelta(3, $pronostico->calcular($creciente)['error'], 1e-9);
        self::assertEqualsWithDelta(1, $pronostico->calcular($creciente)['errorReferencia'], 1e-9);
        $teorica = (new Probabilidad())->excederPoisson(5, 6);
        $simulada = (new Simulacion())->ejecutar(5, 6, 10000, 42)['probabilidadExceso'];
        self::assertEqualsWithDelta($teorica, $simulada, 0.025);
    }

    public function testProbabilidades(): void
    {
        $p = new Probabilidad();
        self::assertNull($p->frecuencia(0, 0));
        self::assertEqualsWithDelta(0.5, $p->frecuencia(1, 2), 1e-10);
        self::assertEqualsWithDelta(0.0, $p->excederPoisson(0, 0), 1e-10);
        self::assertEqualsWithDelta(1 - exp(-2) * 3, $p->excederPoisson(2, 1), 1e-10);
        self::assertEqualsWithDelta(1 - exp(-1), $p->excederPoisson(1, 0), 1e-10);
    }

    public function testFrecuenciaInvalida(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Probabilidad())->frecuencia(2, 1);
    }

    public function testPoissonConUmbralNegativo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Probabilidad())->excederPoisson(1, -1);
    }

    public function testFrecuenciaConDenominadorNegativo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Probabilidad())->frecuencia(0, -1);
    }

    public function testPoissonNoFinita(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Probabilidad())->excederPoisson(NAN, 1);
    }

    public function testPronosticoExigeMesesConsecutivos(): void
    {
        $p = new Pronostico();
        self::assertFalse($p->calcular([1, 2, 3])['disponible']);
        $serie = ['2026-01' => 10, '2026-02' => 10, '2026-03' => 10, '2026-04' => 10, '2026-05' => 10, '2026-06' => 20];
        $r = $p->calcular($serie);
        self::assertEquals(10, $r['error']);
        self::assertEquals(35, $r['horizontes'][90]);
        unset($serie['2026-03']);
        $serie['2026-07'] = 0;
        self::assertFalse($p->calcular($serie)['disponible']);
        self::assertFalse($p->calcular(array_reverse($serie, true))['disponible']);
    }

    public function testSimulacionDeterminista(): void
    {
        $s = new Simulacion();
        $r = $s->ejecutar(5, 6, 2000, 42);
        self::assertSame($r, $s->ejecutar(5, 6, 2000, 42));
        self::assertEqualsWithDelta(5, $r['media'], 0.3);
        self::assertLessThanOrEqual($r['p95'], $r['p05']);
        self::assertEquals(0, $s->ejecutar(0, 0, 100)['p95']);
    }

    public function testSimulacionMediaNoFinita(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Simulacion())->ejecutar(INF, 3);
    }

    public function testPronosticoNoAceptaInfinitoNiSerieDesordenada(): void
    {
        $modelo = new Pronostico();
        $serie = ['2026-01' => 1, '2026-02' => 1, '2026-03' => 1, '2026-04' => 1, '2026-05' => 1, '2026-06' => INF];
        self::assertFalse($modelo->calcular($serie)['disponible']);
        $serie['2026-06'] = 1;
        self::assertFalse($modelo->calcular(array_reverse($serie, true))['disponible']);
    }

    public function testLimiteSimulacion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Simulacion())->ejecutar(4, 2, 10001);
    }

    public function testAlertasFechasFuturasYDenominador(): void
    {
        $hoy = new \DateTimeImmutable('2026-12-12');
        $futura = (new Suscripcion())->setUsuario(new Usuario())->setPlan(new Plan())
            ->setFechaInicio($hoy->modify('+1 day'))->setFechaFin($hoy->modify('+5 days'));
        $riesgos = new Riesgos();
        self::assertContains('DATOS_INCONSISTENTES', array_column($riesgos->suscripcion($futura, $hoy, false), 'codigo'));
        $alertas = $riesgos->globales(0, 2, 5, [], $hoy, 'período');
        self::assertSame('5', $alertas[0]['denominador']);
    }

    public function testRiesgosYUmbrales(): void
    {
        $riesgos = new Riesgos();
        $hoy = new \DateTimeImmutable('2026-12-12');
        $s = (new Suscripcion())->setUsuario(new Usuario())->setPlan((new Plan())->setCantidadPaseos(1))
            ->setFechaInicio($hoy)->setFechaFin($hoy->modify('+7 days'));
        $codigos = array_column($riesgos->suscripcion($s, $hoy, true), 'codigo');
        self::assertContains('VENCIMIENTO', $codigos);
        self::assertContains('PASEOS_ESCASOS', $codigos);
        self::assertContains('DATOS_INCONSISTENTES', array_column($riesgos->suscripcion(new Suscripcion(), $hoy, false), 'codigo'));
        $s->setFechaFin($hoy->modify('-1 day'))->setPaseosUtilizados(-1);
        self::assertContains('DATOS_INCONSISTENTES', array_column($riesgos->suscripcion($s, $hoy, false), 'codigo'));
        self::assertSame([], $riesgos->globales(0, 2, 4, [], $hoy, 'período'));
        self::assertSame([], $riesgos->globales(0, 3, 10, [], $hoy, 'período'));
        $s->setFechaFin($hoy->modify('+8 days'))->setPaseosUtilizados(0);
        self::assertNotContains('VENCIMIENTO', array_column($riesgos->suscripcion($s, $hoy, true), 'codigo'));
        $s->setPaseosIncluidos(-1);
        self::assertContains('DATOS_INCONSISTENTES', array_column($riesgos->suscripcion($s, $hoy, true), 'codigo'));
        self::assertContains('CANCELACIONES', array_column($riesgos->globales(1, 2, 5, [], $hoy, 'período'), 'codigo'));
        self::assertContains('SIN_PLAN', array_column($riesgos->globales(1, 2, 5, [], $hoy, 'período'), 'codigo'));
    }
}
