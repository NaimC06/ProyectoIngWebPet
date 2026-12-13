<?php

namespace App\Core\Probability;

final class Probabilidad
{
    public function frecuencia(int $eventos, int $n): ?float
    {
        if ($n < 0 || $eventos < 0 || $eventos > $n) {
            throw new \InvalidArgumentException('Frecuencia fuera de rango.');
        }
        return $n > 0 ? $eventos / $n : null;
    }

    public function excederPoisson(float $lambda, int $umbral): float
    {
        if (!is_finite($lambda) || $lambda < 0 || $lambda > 100 || $umbral < 0) {
            throw new \InvalidArgumentException('Parámetros fuera de rango.');
        }
        // P(X > k) = 1 - suma de las probabilidades de 0 a k.
        $termino = exp(-$lambda);
        $suma = $termino;
        for ($i = 1; $i <= $umbral; $i++) {
            $termino *= $lambda / $i;
            $suma += $termino;
            if ($i > $lambda && $termino < 1e-16) {
                break;
            }
        }
        return max(0.0, min(1.0, 1 - $suma));
    }
}
