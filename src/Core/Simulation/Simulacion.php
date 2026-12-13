<?php

namespace App\Core\Simulation;

final class Simulacion
{
    public function ejecutar(float $media, int $capacidad, int $iteraciones = 1000, int $semilla = 42): array
    {
        if (!is_finite($media) || $media < 0 || $media > 100 || $capacidad < 0 || $iteraciones < 100 || $iteraciones > 10000) {
            throw new \InvalidArgumentException('Parámetros fuera de rango.');
        }
        $rng = new \Random\Randomizer(new \Random\Engine\Mt19937($semilla));
        $resultados = [];
        $excesos = 0;
        $limite = exp(-$media);
        for ($i = 0; $i < $iteraciones; $i++) {
            // Poisson por producto de uniformes; λ ≤ 100 mantiene exp(-λ) representable.
            $producto = 1.0;
            $k = 0;
            do {
                $k++;
                $producto *= $rng->getInt(1, 1000000) / 1000001;
            } while ($producto > $limite);
            $x = $k - 1;
            $resultados[] = $x;
            if ($x > $capacidad) {
                $excesos++;
            }
        }
        sort($resultados);
        return [
            'media' => array_sum($resultados) / $iteraciones,
            'p05' => $resultados[(int) floor(($iteraciones - 1) * .05)],
            'p95' => $resultados[(int) floor(($iteraciones - 1) * .95)],
            'probabilidadExceso' => $excesos / $iteraciones,
            'iteraciones' => $iteraciones,
            'semilla' => $semilla,
        ];
    }
}
