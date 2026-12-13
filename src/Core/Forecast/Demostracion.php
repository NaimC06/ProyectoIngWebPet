<?php

namespace App\Core\Forecast;

use App\Core\Probability\Probabilidad;
use App\Core\Simulation\Simulacion;

final class Demostracion
{
    public function __construct(
        private SeriesTemporales $series,
        private Simulacion $simulacion,
        private Probabilidad $probabilidad,
    ) {
    }

    public function calcular(): array
    {
        // Valores ficticios fijos, sin relación con registros operativos.
        $datos = [
            'clientes' => ['2026-01' => 5, '2026-02' => 6, '2026-03' => 7, '2026-04' => 6, '2026-05' => 8, '2026-06' => 9],
            'suscripciones' => ['2026-01' => 8, '2026-02' => 9, '2026-03' => 8, '2026-04' => 10, '2026-05' => 11, '2026-06' => 12],
            'paseos' => ['2026-01' => 18, '2026-02' => 21, '2026-03' => 19, '2026-04' => 23, '2026-05' => 22, '2026-06' => 25],
        ];
        $analisis = [];
        foreach ($datos as $magnitud => $serie) {
            $analisis[$magnitud] = $this->series->evaluar($serie, true);
        }
        $media = $analisis['paseos']['pronostico']['horizontes'][30];
        $capacidad = 25;
        return [
            'series' => $analisis,
            'capacidad' => $capacidad,
            'exceso' => $this->probabilidad->excederPoisson($media, $capacidad),
            'simulacion' => $this->simulacion->ejecutar($media, $capacidad, 1000, 42),
        ];
    }
}
