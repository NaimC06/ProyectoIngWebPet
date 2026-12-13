<?php

namespace App\Core;

use App\Core\Forecast\Pronostico;
use App\Core\Probability\Probabilidad;
use App\Core\Risk\Riesgos;
use App\Core\Simulation\Simulacion;
use App\Core\Statistics\Estadistica;
use App\Entity\Suscripcion;
use App\Repository\PaseoRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\UsuarioRepository;

final class CoreEngine
{
    public function __construct(
        private UsuarioRepository $usuarios,
        private SuscripcionRepository $suscripciones,
        private PaseoRepository $paseos,
        private Estadistica $estadistica,
        private Probabilidad $probabilidad,
        private Pronostico $pronostico,
        private Simulacion $simulacion,
        private Riesgos $riesgos,
    ) {
    }

    public static function vigente(Suscripcion $suscripcion, \DateTimeInterface $fecha): bool
    {
        $inicio = $suscripcion->getFechaInicio();
        $fin = $suscripcion->getFechaFin();
        $dia = $fecha->format('Y-m-d');
        return $suscripcion->getEstado() === 'activa' && $inicio && $fin
            && $inicio->format('Y-m-d') <= $dia && $fin->format('Y-m-d') >= $dia;
    }

    public function calcular(?\DateTimeImmutable $desde = null, ?\DateTimeImmutable $hasta = null): array
    {
        $hoy = new \DateTimeImmutable('today', new \DateTimeZone('America/Guayaquil'));
        $usuarios = $this->usuarios->findAll();
        $suscripciones = $this->suscripciones->findAll();
        $paseos = $this->paseos->findAll();
        $roles = ['clientes' => 0, 'paseadores' => 0, 'administradores' => 0];
        foreach ($usuarios as $usuario) {
            foreach (['ROLE_CLIENTE' => 'clientes', 'ROLE_PASEADOR' => 'paseadores', 'ROLE_ADMIN' => 'administradores'] as $rol => $clave) {
                if (in_array($rol, $usuario->getRoles(), true)) {
                    $roles[$clave]++;
                }
            }
        }
        $clientes = [];
        $activos = 0;
        $planes = [];
        $planesVigentes = [];
        $nominal = 0.0;
        $nominalVigente = 0.0;
        $alertas = [];
        foreach ($suscripciones as $s) {
            $plan = $s->getPlan();
            $usuario = $s->getUsuario();
            $vigente = self::vigente($s, $hoy);
            $alertas = array_merge($alertas, $this->riesgos->suscripcion($s, $hoy, $vigente));
            if ($plan) {
                $nombre = $plan->getNombre();
                $nominal += (float) $plan->getPrecio();
                $planes[$nombre] = ($planes[$nombre] ?? 0) + 1;
            }
            if ($vigente && $plan && $usuario) {
                $activos++;
                $planesVigentes[$nombre] = ($planesVigentes[$nombre] ?? 0) + 1;
                $nominalVigente += (float) $plan->getPrecio();
                if (in_array('ROLE_CLIENTE', $usuario->getRoles(), true)) {
                    $clientes[$usuario->getId() ?? spl_object_id($usuario)] = true;
                }
            }
        }
        ksort($planes);
        ksort($planesVigentes);
        $sinPlan = max(0, $roles['clientes'] - count($clientes));
        $estados = ['programado' => 0, 'en_curso' => 0, 'completado' => 0, 'cancelado' => 0];
        $carga = [];
        $mensual = [];
        foreach ($paseos as $paseo) {
            $fecha = $paseo->getFechaHora();
            $estado = $paseo->getEstado();
            if (!$fecha || !array_key_exists($estado, $estados)) {
                $alertas[] = $this->riesgos->alerta('PASEO_INVALIDO', 'alto', 'Paseo #'.($paseo->getId() ?? 'sin ID'), $hoy, 'fecha y estado válidos', 'Registro incompleto o estado desconocido', 'Revisar el paseo.');
                continue;
            }
            if (($desde && $fecha < $desde) || ($hasta && $fecha > $hasta)) {
                continue;
            }
            $estados[$estado]++;
            if ($paseo->getPaseador()) {
                $nombre = $paseo->getPaseador()->getNombreCompleto();
                $carga[$nombre] = ($carga[$nombre] ?? 0) + 1;
            }
            $mes = $fecha->format('Y-m');
            $mensual[$mes] = ($mensual[$mes] ?? 0) + 1;
        }
        ksort($mensual);
        $n = array_sum($estados);
        $cerrados = $estados['cancelado'] + $estados['completado'];
        $periodo = ($desde ? $desde->format('Y-m-d') : 'sin fecha inicial').' a '.($hasta ? $hasta->format('Y-m-d') : 'sin fecha final');
        $alertas = array_merge($alertas, $this->riesgos->globales($sinPlan, $estados['cancelado'], $cerrados, $carga, $hoy, $periodo));
        $serie = [];
        $actual = $hoy->modify('first day of this month');
        $periodoCompleto = (!$desde || $desde <= $actual->modify('-6 months')) && (!$hasta || $hasta >= $actual->modify('-1 second'));
        for ($i = 6; $i >= 1; $i--) {
            $clave = $actual->modify("-$i months")->format('Y-m');
            if (!$periodoCompleto || !array_key_exists($clave, $mensual)) {
                $serie = [];
                break;
            }
            $serie[$clave] = $mensual[$clave];
        }
        $pronostico = $this->pronostico->calcular($serie);
        $simulacion = $pronostico['disponible'] && $pronostico['horizontes'][30] <= 100
            ? $this->simulacion->ejecutar($pronostico['horizontes'][30], 20) : null;
        return [
            'fecha' => $hoy->format('Y-m-d'), 'roles' => $roles, 'totalUsuarios' => count($usuarios),
            'clientesVigentes' => count($clientes), 'porcentajeClientes' => $roles['clientes'] > 0 ? 100 * count($clientes) / $roles['clientes'] : null, 'suscripcionesVigentes' => $activos, 'sinPlan' => $sinPlan,
            'planes' => $planes, 'planesVigentes' => $planesVigentes, 'valorNominal' => $nominal,
            'valorNominalVigente' => $nominalVigente, 'estados' => $estados, 'totalPaseos' => $n,
            'carga' => $carga, 'estadisticaCarga' => $this->estadistica->resumen(array_values($carga)),
            'cancelacion' => $this->probabilidad->frecuencia($estados['cancelado'], $cerrados),
            'completado' => $this->probabilidad->frecuencia($estados['completado'], $cerrados),
            'cerrados' => $cerrados, 'mensual' => $mensual, 'pronostico' => $pronostico,
            'simulacion' => $simulacion, 'alertas' => $alertas,
        ];
    }
}
