<?php

namespace App\Core\Risk;

use App\Entity\Suscripcion;

final class Riesgos
{
    public const VENCIMIENTO_DIAS = 7;
    public const PASEOS_MINIMOS = 1;
    public const CANCELACIONES_MINIMO = 5;
    public const CANCELACIONES_UMBRAL = 0.30;
    public const CARGA_UMBRAL = 20;

    public function suscripcion(Suscripcion $s, \DateTimeImmutable $hoy, bool $vigente, bool $cicloControlado = false): array
    {
        $alertas = [];
        $inicio = $s->getFechaInicio();
        $fin = $s->getFechaFin();
        $estado = $s->getEstado();
        $invalida = !$inicio || !$fin || !$s->getPlan() || !$s->getUsuario()
            || ($inicio && $fin && $inicio->format('Y-m-d') > $fin->format('Y-m-d'))
            || !in_array($estado, ['activa', 'vencida', 'cancelada'], true)
            || $s->getPaseosIncluidos() < 0 || $s->getPaseosUtilizados() < 0
            || $s->getPaseosUtilizados() > $s->getPaseosIncluidos()
            || (!$cicloControlado && $estado === 'activa' && $fin && $fin->format('Y-m-d') < $hoy->format('Y-m-d'))
            || (!$cicloControlado && $estado === 'activa' && $inicio && $inicio->format('Y-m-d') > $hoy->format('Y-m-d'));
        $identificador = 'Suscripción #'.($s->getId() ?? 'sin ID');
        if ($invalida) {
            $alertas[] = $this->alerta('DATOS_INCONSISTENTES', 'alto', $identificador, $hoy, 'fechas, relaciones, estado o uso', 'Registro inconsistente', 'Revisar el historial.');
        }
        if ($vigente && $fin) {
            if ($fin->format('Y-m-d') <= $hoy->modify('+'.self::VENCIMIENTO_DIAS.' days')->format('Y-m-d')) {
                $alertas[] = $this->alerta('VENCIMIENTO', 'medio', $identificador, $hoy, '7 días inclusive', 'Plan próximo a vencer', 'Revisar renovación.');
            }
            if ($s->getPaseosIncluidos() >= 0 && $s->getPaseosUtilizados() >= 0 && $s->getPaseosDisponibles() <= self::PASEOS_MINIMOS) {
                $alertas[] = $this->alerta('PASEOS_ESCASOS', 'medio', $identificador.': '.$s->getPaseosDisponibles().' disponibles', $hoy, '1 paseo', 'Disponibilidad baja', 'Consultar uso del plan.');
            }
        }
        return $alertas;
    }

    public function globales(int $sinPlan, int $cancelados, int $cerrados, array $carga, \DateTimeImmutable $hoy, string $periodo): array
    {
        $alertas = [];
        if ($sinPlan > 0) {
            $alertas[] = $this->alerta('SIN_PLAN', 'medio', "$sinPlan clientes", $hoy, 'al menos 1', 'Clientes sin plan vigente', 'Revisar suscripciones.');
        }
        if ($cerrados >= self::CANCELACIONES_MINIMO && $cancelados / $cerrados > self::CANCELACIONES_UMBRAL) {
            $alertas[] = $this->alerta('CANCELACIONES', 'alto', "$cancelados de $cerrados cerrados; $periodo", $hoy, '>30%, N≥5', 'Frecuencia histórica elevada; no predice cancelaciones futuras', 'Revisar causas.', (string) $cerrados);
        }
        foreach ($carga as $nombre => $cantidad) {
            if ($cantidad > self::CARGA_UMBRAL) {
                $alertas[] = $this->alerta('CARGA', 'medio', "Paseador asignado: $cantidad paseos; $periodo", $hoy, '>20 paseos', 'Carga elevada en el período', 'Revisar distribución.');
            }
        }
        return $alertas;
    }

    public function alerta(string $codigo, string $nivel, string $evidencia, \DateTimeInterface $fecha, string $umbral, string $explicacion, string $accion, string $denominador = 'No aplica'): array
    {
        return compact('codigo', 'nivel', 'evidencia', 'umbral', 'explicacion', 'accion', 'denominador') + ['fecha' => $fecha->format('Y-m-d')];
    }
}
