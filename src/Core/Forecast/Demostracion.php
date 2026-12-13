<?php

namespace App\Core\Forecast;

use App\Core\Probability\Probabilidad;
use App\Core\Simulation\Simulacion;

final class Demostracion
{
    public function __construct(
        private Pronostico $pronostico,
        private Simulacion $simulacion,
        private Probabilidad $probabilidad,
    ) {
    }

    public function calcular(): array
    {
        // Serie ficticia fija, no asociada con usuarios ni paseos reales.
        $serie = ['2026-01' => 18, '2026-02' => 21, '2026-03' => 19, '2026-04' => 23, '2026-05' => 22, '2026-06' => 25];
        $pronostico = $this->pronostico->calcular($serie);
        $media = $pronostico['horizontes'][30];
        $capacidad = 25;
        return [
            'serie' => $serie,
            'pronostico' => $pronostico,
            'capacidad' => $capacidad,
            'exceso' => $this->probabilidad->excederPoisson($media, $capacidad),
            'simulacion' => $this->simulacion->ejecutar($media, $capacidad, 1000, 42),
        ];
    }
}
