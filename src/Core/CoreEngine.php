<?php

namespace App\Core;

use App\Core\Forecast\SeriesTemporales;
use App\Core\Demo\OrigenDemo;
use App\Core\Simulation\Simulacion;
use App\Core\Probability\Probabilidad;
use App\Core\Risk\Riesgos;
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
        private Riesgos $riesgos,
        private SeriesTemporales $series,
        private ?OrigenDemo $origen = null,
    ) {
    }

    public static function vigente(Suscripcion $suscripcion, \DateTimeInterface $fecha): bool
    {
        return $suscripcion->estaVigente($fecha);
    }

    public function calcular(?\DateTimeImmutable $desde = null, ?\DateTimeImmutable $hasta = null, ?\DateTimeImmutable $corte = null): array
    {
        $meta = $this->origen?->verificar();
        $hoy = ($corte ?? new \DateTimeImmutable('now', new \DateTimeZone('America/Guayaquil')))->setTimezone(new \DateTimeZone('America/Guayaquil'))->setTime(0, 0);
        $usuarios = $this->usuarios->findAll();
        $suscripciones = $this->suscripciones->paraAnalisis();
        $paseos = $this->paseos->paraAnalisis();
        $roles = ['clientes' => 0, 'paseadores' => 0, 'administradores' => 0];
        foreach ($usuarios as $usuario) {
            foreach (['ROLE_CLIENTE' => 'clientes', 'ROLE_PASEADOR' => 'paseadores', 'ROLE_ADMIN' => 'administradores'] as $rol => $clave) {
                if (in_array($rol, $usuario->getRoles(), true)) {
                    $roles[$clave]++;
                }
            }
        }
        $clientes = [];
        $clientesConSaldo = [];
        $activos = 0;
        $planes = [];
        $planesVigentes = [];
        $nominal = 0.0;
        $nominalVigente = 0.0;
        $alertas = [];
        $inicios = [];
        foreach ($suscripciones as $s) {
            if ($s->getFechaInicio()) {
                $inicios[] = $s->getFechaInicio();
            }
            $plan = $s->getPlan();
            $usuario = $s->getUsuario();
            $vigente = self::vigente($s, $hoy);
            $alertas = array_merge($alertas, $this->riesgos->suscripcion($s, $hoy, $vigente, isset($meta['idsControlados'][$s->getId()])));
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
                    $claveCliente = $usuario->getId() ?? spl_object_id($usuario);
                    $clientes[$claveCliente] = true;
                    if ($s->puedeUtilizarPaseos($hoy)) {
                        $clientesConSaldo[$claveCliente] = true;
                    }
                }
            }
        }
        ksort($planes);
        ksort($planesVigentes);
        $sinPlan = max(0, $roles['clientes'] - count($clientes));
        $estados = ['programado' => 0, 'en_curso' => 0, 'completado' => 0, 'cancelado' => 0];
        $carga = [];
        $mensual = [];
        $fechasCompletados = [];
        $zona = new \DateTimeZone('America/Guayaquil');
        foreach ($paseos as $paseo) {
            $fecha = $paseo->getFechaHora();
            $estado = $paseo->getEstado();
            if (!$fecha || !array_key_exists($estado, $estados)) {
                $alertas[] = $this->riesgos->alerta('PASEO_INVALIDO', 'alto', 'Paseo #'.($paseo->getId() ?? 'sin ID'), $hoy, 'fecha y estado válidos', 'Registro incompleto o estado desconocido', 'Revisar el paseo.');
                continue;
            }
            $fecha = \DateTimeImmutable::createFromInterface($fecha)->setTimezone($zona);
            if (($desde && $fecha < $desde) || ($hasta && $fecha > $hasta)) {
                continue;
            }
            $estados[$estado]++;
            if ($estado === 'completado') {
                $fechasCompletados[] = $fecha;
            }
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
        $seriesReales = [
            'clientes' => $this->series->evaluar([], false),
            'suscripciones' => $this->series->evaluar($this->series->contar($inicios), false),
            'paseos' => $this->series->evaluar($this->series->contar($fechasCompletados), false),
        ];
        $demo = null;
        if ($meta) {
            $seriesDemo = [];
            foreach ($this->origen->series($meta) as $magnitud => $meses) {
                $seriesDemo[$magnitud] = $this->series->evaluar($meses, true);
            }
            $pronosticoDemo = $seriesDemo['paseos']['pronostico'];
            $mediaDemo = $pronosticoDemo['disponible'] ? $pronosticoDemo['horizontes'][30] : null;
            $demo = ['meta' => $meta, 'series' => $seriesDemo, 'capacidad' => 25, 'exceso' => null, 'simulacion' => null];
            if ($mediaDemo !== null && $mediaDemo <= 100) {
                $demo['exceso'] = $this->probabilidad->excederPoisson($mediaDemo, 25);
                $demo['simulacion'] = (new Simulacion())->ejecutar($mediaDemo, 25, 1000, 42);
            }
        }
        $pronostico = $seriesReales['paseos']['pronostico'];
        $simulacion = null;
        return [
            'fecha' => $hoy->format('Y-m-d'),
            'roles' => $roles,
            'totalUsuarios' => count($usuarios),
            'clientesVigentes' => count($clientes),
            'clientesConSaldo' => count($clientesConSaldo),
            'porcentajeClientes' => $roles['clientes'] > 0 ? 100 * count($clientes) / $roles['clientes'] : null,
            'suscripcionesVigentes' => $activos,
            'sinPlan' => $sinPlan,
            'planes' => $planes,
            'planesVigentes' => $planesVigentes,
            'valorNominal' => $nominal,
            'valorNominalVigente' => $nominalVigente,
            'estados' => $estados,
            'totalPaseos' => $n,
            'carga' => $carga,
            'estadisticaCarga' => $this->estadistica->resumen(array_values($carga)),
            'cancelacion' => $this->probabilidad->frecuencia($estados['cancelado'], $cerrados),
            'completado' => $this->probabilidad->frecuencia($estados['completado'], $cerrados),
            'cerrados' => $cerrados,
            'mensual' => $mensual,
            'pronostico' => $pronostico,
            'simulacion' => $simulacion,
            'seriesReales' => $seriesReales,
            'modo' => $meta ? 'demo' : 'real',
            'demo' => $demo,
            'alertas' => array_values(array_unique($alertas, SORT_REGULAR)),
        ];
    }
}
