<?php

namespace App\Service;

use App\Core\CoreEngine;
use App\Repository\UsuarioRepository;
use App\Repository\PlanRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\PaseoRepository;
use App\Repository\PerroRepository;

final class AnalisisService
{
    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly PlanRepository $planes,
        private readonly SuscripcionRepository $suscripciones,
        private readonly PaseoRepository $paseos,
        private readonly PerroRepository $perros,
        private readonly CoreEngine $core
    ) {
    }

    public function obtenerResumenInicial(): array
    {
        $usuarios = $this->usuarios->findBy(
            [],
            ['id' => 'DESC']
        );

        $total = count($usuarios);
        $clientes = 0;
        $paseadores = 0;
        $administradores = 0;
        $activos = 0;

        foreach ($usuarios as $usuario) {
            $roles = $usuario->getRoles();

            if (in_array('ROLE_ADMIN', $roles, true)) {
                $administradores++;
            } elseif (in_array('ROLE_PASEADOR', $roles, true)) {
                $paseadores++;
            } elseif (in_array('ROLE_CLIENTE', $roles, true)) {
                $clientes++;
            }

            if ($usuario->isActivo()) {
                $activos++;
            }
        }

        return [
            'total' => $total,
            'clientes' => $clientes,
            'paseadores' => $paseadores,
            'administradores' => $administradores,
            'activos' => $activos,

            'porcentajeClientes' => $total > 0
                ? round($clientes * 100 / $total, 1)
                : 0,

            'porcentajePaseadores' => $total > 0
                ? round($paseadores * 100 / $total, 1)
                : 0,

            'porcentajeAdministradores' => $total > 0
                ? round($administradores * 100 / $total, 1)
                : 0,

            'ultimosUsuarios' => array_slice(
                $usuarios,
                0,
                5
            ),
        ];
    }

    public function obtenerEstadisticasDashboard(): array
    {
        $resumen = $this->obtenerResumenInicial();
        $datos = $this->core->calcular();
        $planes = $datos['planesVigentes'];
        return [
            'usuarios' => $resumen,
            'financiero' => [
                'valorTotal' => $datos['valorNominal'],
                'valorVigente' => $datos['valorNominalVigente'],
                'clientesSuscritos' => $datos['clientesVigentes'],
                'planesDistribucion' => $planes,
                'planMasUtilizado' => $planes ? array_search(max($planes), $planes, true) : 'N/A',
                'porcentajeSuscritos' => $resumen['clientes'] > 0
                    ? round($datos['clientesVigentes'] * 100 / $resumen['clientes'], 1) : 0,
            ],
            'operativo' => [
                'totalPaseos' => $datos['totalPaseos'],
                'completados' => $datos['estados']['completado'],
                'programados' => $datos['estados']['programado'],
                'enCurso' => $datos['estados']['en_curso'],
                'cancelados' => $datos['estados']['cancelado'],
                'cargaPaseadores' => $datos['carga'],
            ],
            'general' => [
                'totalPerros' => count($this->perros->findAll()),
                'suscripcionesActivas' => $datos['suscripcionesVigentes'],
            ],
        ];
    }

    public function obtenerReporteCompleto(?string $mes, ?string $anio): array
    {
        $todosPaseos = $this->paseos->findAll();
        $filtrados = $todosPaseos;

        if ($mes && $anio) {
            $filtrados = array_filter($todosPaseos, function($p) use ($mes, $anio) {
                return $p->getFechaHora() && $p->getFechaHora()->format('m') === $mes
                    && $p->getFechaHora()->format('Y') === $anio;
            });
        }

        $stats = ['completado' => 0, 'programado' => 0, 'en_curso' => 0, 'cancelado' => 0];
        foreach ($filtrados as $p) {
            $stats[$p->getEstado()] = ($stats[$p->getEstado()] ?? 0) + 1;
        }

        $datos = $this->core->calcular();
        return [
            'periodo' => ['mes' => $mes, 'anio' => $anio],
            'total' => count($filtrados),
            'porEstados' => $stats,
            'usuariosConPlan' => $datos['clientesVigentes'],
            'usuariosSinPlan' => $datos['sinPlan'],
        ];
    }

    public function obtenerAnalisisRiesgos(): array
    {
        $datos = $this->core->calcular();
        $vencimientos = count(array_filter($datos['alertas'], fn ($a) => $a['codigo'] === 'VENCIMIENTO'));
        $sinPlan = $datos['sinPlan'];
        return [
            'vencimientos' => [
                'valor' => $vencimientos,
                'nivel' => $vencimientos > 3 ? 'alto' : 'medio',
                'descripcion' => 'Suscripciones vigentes que vencen en siete días o menos',
            ],
            'sinPlan' => [
                'valor' => $sinPlan,
                'nivel' => $sinPlan > 2 ? 'medio' : 'bajo',
                'descripcion' => 'Clientes registrados sin suscripción vigente',
            ],
        ];
    }
}
