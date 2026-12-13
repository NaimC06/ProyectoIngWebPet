<?php

namespace App\Core\Forecast;

final class SeriesTemporales
{
    public function __construct(private Pronostico $pronostico)
    {
    }

    public function contar(array $fechas): array
    {
        $meses = [];
        foreach ($fechas as $fecha) {
            if ($fecha instanceof \DateTimeInterface) {
                $mes = $fecha->format('Y-m');
                $meses[$mes] = ($meses[$mes] ?? 0) + 1;
            }
        }
        ksort($meses);
        return $meses;
    }

    public function evaluar(array $meses, bool $historialCompleto): array
    {
        // Sin evidencia de cobertura no se convierten meses ausentes en ceros.
        $proyeccion = $historialCompleto ? $this->pronostico->calcular($meses) : [
            'disponible' => false,
            'motivo' => 'Historial insuficiente o cobertura no verificable; no se imputan meses sin registros.',
        ];
        return ['meses' => $meses, 'pronostico' => $proyeccion];
    }
}
