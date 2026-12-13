<?php

namespace App\Core\Forecast;

final class Pronostico
{
    public function calcular(array $meses): array
    {
        $insuficiente = ['disponible' => false, 'motivo' => 'No disponible por falta de historial: se requieren seis meses completos consecutivos con datos conocidos.'];
        if (count($meses) < 6) {
            return $insuficiente;
        }
        $anterior = null;
        foreach ($meses as $mes => $valor) {
            if (!is_string($mes) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $mes)
                || !is_numeric($valor) || !is_finite((float) $valor) || $valor < 0) {
                return $insuficiente;
            }
            $fecha = \DateTimeImmutable::createFromFormat('!Y-m', $mes);
            if (!$fecha || ($anterior && $fecha->format('Y-m') !== $anterior->modify('+1 month')->format('Y-m'))) {
                return $insuficiente;
            }
            $anterior = $fecha;
        }
        $valores = array_values($meses);
        $entrenamiento = array_slice($valores, 0, -1);
        // El último mes se reserva para validar sin incorporarlo al entrenamiento.
        $error = abs(end($valores) - array_sum($entrenamiento) / count($entrenamiento));
        $base = array_sum($valores) / count($valores);
        $ultimoEntrenamiento = end($entrenamiento);
        $errorReferencia = abs(end($valores) - $ultimoEntrenamiento);
        $primero = reset($valores);
        $ultimo = end($valores);
        $variacion = $primero > 0 ? ($ultimo - $primero) / $primero : null;
        if (!is_finite($base) || !is_finite($error) || !is_finite($errorReferencia)
            || !is_finite($base * 3) || ($variacion !== null && !is_finite($variacion))) {
            return $insuficiente;
        }
        return [
            'disponible' => true,
            'metodo' => 'Media mensual; error absoluto contra el último mes',
            'error' => $error,
            'errorReferencia' => $errorReferencia,
            'variacion' => $variacion,
            'n' => count($valores),
            'horizontes' => [30 => $base, 60 => $base * 2, 90 => $base * 3],
            'escenario' => [$base * 0.8, $base * 1.2],
        ];
    }
}
