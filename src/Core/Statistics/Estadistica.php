<?php

namespace App\Core\Statistics;

final class Estadistica
{
    public function resumen(array $valores): array
    {
        sort($valores);
        $n = count($valores);
        if (!$n) {
            return ['n' => 0, 'media' => null, 'mediana' => null, 'desviacion' => null];
        }
        $media = array_sum($valores) / $n;
        // Desviación poblacional: raíz de la media de las diferencias al cuadrado.
        $varianza = array_sum(array_map(fn ($x) => ($x - $media) ** 2, $valores)) / $n;
        $centro = intdiv($n, 2);
        return [
            'n' => $n,
            'media' => $media,
            'mediana' => $n % 2 ? $valores[$centro] : ($valores[$centro - 1] + $valores[$centro]) / 2,
            'desviacion' => sqrt($varianza),
        ];
    }
}
