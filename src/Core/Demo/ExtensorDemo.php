<?php

namespace App\Core\Demo;

use Doctrine\DBAL\Connection;

final class ExtensorDemo
{
    private const INICIO = '2027-01-11';
    private const FIN = '2027-02-09';
    private const OBJETIVO = '2027-02-01';

    public function __construct(private Connection $conexion, private OrigenDemo $origen, private RenovadorDemo $respaldo)
    {
    }

    public function extender(string $hasta, int $cantidad, bool $simulacion, ?\DateTimeImmutable $relojPrueba = null): array
    {
        $ruta = realpath($this->conexion->getParams()['path'] ?? '');
        $original = realpath(dirname(__DIR__, 3).'/var/data.db');
        if (getenv('CORE_DATA_MODE') !== 'demo' || !$ruta || $ruta === $original || $hasta !== self::OBJETIVO || $cantidad !== 8) {
            throw new \InvalidArgumentException('Se requiere modo demo, ocho clientes y objetivo 2027-02-01.');
        }
        if ($relojPrueba !== null && (!preg_match('/^core_demo_test_[a-z0-9]+\.db$/D', basename($ruta))
            || realpath(dirname($ruta)) !== realpath(dirname(__DIR__, 3).'/var'))) {
            throw new \RuntimeException('El reloj de prueba solo se permite en copias demo aisladas.');
        }
        $meta = $this->origen->verificar();
        if (!$meta || (int) $meta['seed'] !== 42 || (int) $meta['meses'] !== 15 || $meta['mes_desde'] !== '2025-09' || $meta['mes_hasta'] !== '2026-11'
            || $this->conexion->fetchOne('PRAGMA integrity_check') !== 'ok' || $this->conexion->fetchAllAssociative('PRAGMA foreign_key_check')) {
            throw new \RuntimeException('La procedencia, cobertura o integridad no coincide con la demo autorizada.');
        }
        $plan = $this->planificar();
        if ($simulacion || $plan['yaPreparada']) {
            return $plan + ['simulacion' => $simulacion];
        }
        // No se autoriza insertar un ciclo retroactivo tras su fecha de inicio.
        $zona = new \DateTimeZone('America/Guayaquil');
        $hoy = ($relojPrueba ?? new \DateTimeImmutable('now', $zona))->setTimezone($zona)->setTime(0, 0);
        if ($hoy->format('Y-m-d') < '2026-12-12' || $hoy->format('Y-m-d') > self::INICIO) {
            throw new \RuntimeException('Fuera del período autorizado para preparar la continuidad.');
        }
        if ($this->conexion->getTransactionNestingLevel() !== 0) {
            throw new \RuntimeException('No se permite una transacción anidada.');
        }
        $version = (int) $this->conexion->fetchOne('PRAGMA data_version');
        $respaldo = $this->respaldo->respaldar($ruta);
        $this->conexion->executeStatement('PRAGMA foreign_keys = ON');
        $this->conexion->executeStatement('BEGIN IMMEDIATE');
        try {
            if ((int) $this->conexion->fetchOne('PRAGMA data_version') !== $version) {
                throw new \RuntimeException('La demo cambió durante el respaldo.');
            }
            $metaBloqueada = $this->origen->verificar();
            if (!$metaBloqueada || $metaBloqueada['mes_hasta'] !== '2026-11'
                || ($relojPrueba ?? new \DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d') > self::INICIO) {
                throw new \RuntimeException('Cambió la cobertura o la fecha de autorización.');
            }
            $plan = $this->planificar();
            if ($plan['yaPreparada']) {
                $this->conexion->executeStatement('COMMIT');
                return $plan + ['simulacion' => false, 'respaldo' => $respaldo];
            }
            $ahora = ($relojPrueba ?? new \DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d H:i:s');
            foreach ($plan['clientes'] as $cliente) {
                $this->conexion->insert('suscripcion', [
                    'usuario_id' => $cliente['usuario_id'], 'plan_id' => $cliente['plan_id'],
                    'fecha_inicio' => self::INICIO, 'fecha_fin' => self::FIN,
                    'paseos_incluidos' => $cliente['paseos_incluidos'], 'paseos_utilizados' => 0,
                    'estado' => 'activa', 'creado_en' => $ahora,
                ]);
                $this->conexion->insert('core_demo_renovaciones', [
                    'usuario_id' => $cliente['usuario_id'], 'periodo' => '2027-01',
                    'suscripcion_id' => (int) $this->conexion->lastInsertId(), 'cantidad' => 8, 'creado_en' => $ahora,
                ]);
            }
            if (!$this->planificar()['yaPreparada'] || $this->conexion->fetchOne('PRAGMA integrity_check') !== 'ok' || $this->conexion->fetchAllAssociative('PRAGMA foreign_key_check')) {
                throw new \RuntimeException('La continuidad no pasó la validación.');
            }
            $this->conexion->executeStatement('COMMIT');
            return ['yaPreparada' => false, 'crear' => 8, 'simulacion' => false, 'respaldo' => $respaldo];
        } catch (\Throwable $error) {
            $this->conexion->executeStatement('ROLLBACK');
            throw $error;
        }
    }

    private function planificar(): array
    {
        if ((int) $this->conexion->fetchOne('SELECT count(*) FROM core_demo_altas') !== 60
            || (int) $this->conexion->fetchOne('SELECT count(*) FROM paseo') !== 375
            || (int) $this->conexion->fetchOne("SELECT count(*) FROM suscripcion WHERE fecha_inicio BETWEEN '2025-09-01' AND '2026-11-30'") !== 120) {
            throw new \RuntimeException('Los conteos históricos no coinciden con el conjunto autorizado.');
        }
        $primero = $this->conexion->fetchAllAssociative("SELECT r.usuario_id, r.cantidad, s.id, s.usuario_id AS titular, s.plan_id, s.fecha_inicio, s.fecha_fin, s.estado, s.paseos_incluidos, s.paseos_utilizados, p.cantidad_paseos, p.duracion_dias, u.roles FROM core_demo_renovaciones r JOIN suscripcion s ON s.id=r.suscripcion_id JOIN plan p ON p.id=s.plan_id JOIN usuario u ON u.id=r.usuario_id JOIN core_demo_altas a ON a.usuario_id=u.id WHERE r.periodo='2026-12' ORDER BY r.usuario_id");
        if (count($primero) !== 8 || (int) $this->conexion->fetchOne("SELECT count(*) FROM core_demo_renovaciones WHERE periodo NOT IN ('2026-12','2027-01')") !== 0) {
            throw new \RuntimeException('El primer ciclo no contiene exactamente ocho clientes autorizados.');
        }
        $segundo = $this->conexion->fetchAllAssociative("SELECT r.usuario_id, r.cantidad, s.id, s.usuario_id AS titular, s.plan_id, s.fecha_inicio, s.fecha_fin, s.estado, s.paseos_incluidos, s.paseos_utilizados FROM core_demo_renovaciones r JOIN suscripcion s ON s.id=r.suscripcion_id WHERE r.periodo='2027-01' ORDER BY r.usuario_id");
        if ($segundo && count($segundo) !== 8) {
            throw new \RuntimeException('La continuidad existente está incompleta.');
        }
        if ((int) $this->conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones') !== 8 + count($segundo)
            || (int) $this->conexion->fetchOne('SELECT count(*) FROM suscripcion') !== 128 + count($segundo)) {
            throw new \RuntimeException('Hay registros inesperados en la demo.');
        }
        foreach ($primero as $i => $p) {
            if ((int) $p['cantidad'] !== 8 || $p['usuario_id'] !== $p['titular'] || $p['fecha_inicio'] !== '2026-12-12' || $p['fecha_fin'] !== '2027-01-10'
                || $p['estado'] !== 'activa' || (int) $p['duracion_dias'] !== 30 || (int) $p['paseos_incluidos'] !== (int) $p['cantidad_paseos']
                || (int) $p['paseos_utilizados'] < 0 || (int) $p['paseos_utilizados'] > (int) $p['paseos_incluidos']
                || !str_contains($p['roles'], 'ROLE_CLIENTE') || !(int) $this->conexion->fetchOne('SELECT count(*) FROM perro WHERE propietario_id=?', [$p['usuario_id']])) {
                throw new \RuntimeException('El primer ciclo contiene datos inconsistentes.');
            }
            if ($segundo) {
                $s = $segundo[$i];
                if ($s['usuario_id'] !== $p['usuario_id'] || $s['titular'] !== $p['usuario_id'] || $s['plan_id'] !== $p['plan_id']
                    || (int) $s['cantidad'] !== 8 || $s['fecha_inicio'] !== self::INICIO || $s['fecha_fin'] !== self::FIN
                    || $s['estado'] !== 'activa' || (int) $s['paseos_incluidos'] !== (int) $p['paseos_incluidos'] || (int) $s['paseos_utilizados'] !== 0) {
                    throw new \RuntimeException('La continuidad existente difiere del contrato autorizado.');
                }
            }
            if ((int) $this->conexion->fetchOne('SELECT count(*) FROM suscripcion WHERE usuario_id=? AND id<>? AND fecha_inicio<=? AND fecha_fin>=?', [$p['usuario_id'], $p['id'], $p['fecha_fin'], $p['fecha_inicio']])) {
                throw new \RuntimeException('Existe un contrato solapado con el primer ciclo; no se modifica la demo.');
            }
            $excluir = $segundo ? $segundo[$i]['id'] : 0;
            $solapamientos = (int) $this->conexion->fetchOne('SELECT count(*) FROM suscripcion WHERE usuario_id=? AND id<>? AND fecha_inicio<=? AND fecha_fin>=?', [$p['usuario_id'], $excluir, self::FIN, self::INICIO]);
            if ($solapamientos) {
                throw new \RuntimeException('Existe un contrato solapado; no se modifica la demo.');
            }
        }
        return ['yaPreparada' => (bool) $segundo, 'crear' => $segundo ? 0 : 8, 'clientes' => $primero];
    }
}
