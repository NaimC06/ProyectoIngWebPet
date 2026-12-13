<?php

namespace App\Core\Demo;

use Doctrine\DBAL\Connection;

final class RenovadorDemo
{
    public function __construct(private Connection $conexion, private OrigenDemo $origen)
    {
    }

    public function renovar(int $cantidad, bool $simulacion, ?\DateTimeImmutable $instante = null): array
    {
        if (getenv('CORE_DATA_MODE') !== 'demo' || $cantidad < 1 || $cantidad > 60) {
            throw new \InvalidArgumentException('Se requiere modo demo y una cantidad entre 1 y 60.');
        }
        $ruta = $this->conexion->getParams()['path'] ?? '';
        $ruta = realpath($ruta);
        $original = realpath(dirname(__DIR__, 3).'/var/data.db');
        if (!$ruta || $ruta === $original) {
            throw new \RuntimeException('La base original no está autorizada.');
        }
        if ($instante !== null && !$simulacion && $ruta === realpath(dirname(__DIR__, 3).'/var/core_demo.db')) {
            throw new \RuntimeException('No se permite inyectar el reloj para escribir en la demo principal.');
        }
        $meta = $this->origen->verificar();
        $zona = new \DateTimeZone('America/Guayaquil');
        $hoy = ($instante ?? new \DateTimeImmutable('now', $zona))->setTimezone($zona)->setTime(0, 0);
        $continuidadEnero = $meta && $meta['continuidadValida'] && $hoy->format('Y-m') === '2027-01';
        if (!$meta || (!$continuidadEnero && $meta['mes_hasta'] !== $hoy->modify('first day of previous month')->format('Y-m'))) {
            throw new \RuntimeException('La demo está obsoleta: su último mes cerrado no es el anterior al actual.');
        }
        $periodo = $hoy->format('Y-m');
        $tabla = (bool) $this->conexion->fetchOne("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='core_demo_renovaciones'");
        if ($simulacion) {
            return $this->planificar($cantidad, $hoy, $periodo, $tabla) + ['simulacion' => true];
        }
        if ($this->conexion->getTransactionNestingLevel() !== 0) {
            throw new \RuntimeException('No se puede renovar dentro de otra transacción.');
        }
        // Respaldo consistente antes de adquirir el bloqueo y realizar escrituras.
        $versionAntes = (int) $this->conexion->fetchOne('PRAGMA data_version');
        $respaldo = $this->respaldar($ruta);
        $this->conexion->executeStatement('PRAGMA foreign_keys = ON');
        $this->conexion->executeStatement('BEGIN IMMEDIATE');
        try {
            if ((int) $this->conexion->fetchOne('PRAGMA data_version') !== $versionAntes) {
                throw new \RuntimeException('La demo cambió durante el respaldo; vuelva a intentar.');
            }
            $metaBloqueada = $this->origen->verificar();
            $continuidadBloqueada = $metaBloqueada && $metaBloqueada['continuidadValida'] && $hoy->format('Y-m') === '2027-01';
            if (!$metaBloqueada || (!$continuidadBloqueada && $metaBloqueada['mes_hasta'] !== $hoy->modify('first day of previous month')->format('Y-m'))) {
                throw new \RuntimeException('La cobertura cambió durante el respaldo.');
            }
            $tabla = (bool) $this->conexion->fetchOne("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='core_demo_renovaciones'");
            $plan = $this->planificar($cantidad, $hoy, $periodo, $tabla);
            if ($plan['yaPreparada']) {
                $this->conexion->executeStatement('COMMIT');
                return $plan + ['simulacion' => false, 'respaldo' => $respaldo];
            }
            $this->conexion->executeStatement('CREATE TABLE IF NOT EXISTS core_demo_renovaciones (usuario_id INTEGER NOT NULL REFERENCES usuario(id), periodo TEXT NOT NULL, suscripcion_id INTEGER NOT NULL UNIQUE REFERENCES suscripcion(id), cantidad INTEGER NOT NULL, creado_en TEXT NOT NULL, PRIMARY KEY(usuario_id, periodo))');
            $momento = ($instante ?? new \DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d H:i:s');
            foreach ($plan['clientes'] as $cliente) {
                $this->conexion->insert('suscripcion', [
                    'usuario_id' => $cliente, 'plan_id' => $plan['plan']['id'],
                    'fecha_inicio' => $hoy->format('Y-m-d'), 'fecha_fin' => $hoy->modify('+29 days')->format('Y-m-d'),
                    'paseos_incluidos' => $plan['plan']['cantidad_paseos'], 'paseos_utilizados' => 0,
                    'estado' => 'activa', 'creado_en' => $momento,
                ]);
                $this->conexion->insert('core_demo_renovaciones', [
                    'usuario_id' => $cliente, 'periodo' => $periodo,
                    'suscripcion_id' => (int) $this->conexion->lastInsertId(),
                    'cantidad' => $cantidad, 'creado_en' => $momento,
                ]);
            }
            if ($this->conexion->fetchOne('PRAGMA integrity_check') !== 'ok' || $this->conexion->fetchAllAssociative('PRAGMA foreign_key_check')) {
                throw new \RuntimeException('La integridad de la demo no pasó la validación.');
            }
            $this->conexion->executeStatement('COMMIT');
            return $plan + ['simulacion' => false, 'respaldo' => $respaldo];
        } catch (\Throwable $error) {
            $this->conexion->executeStatement('ROLLBACK');
            throw $error;
        }
    }

    private function planificar(int $cantidad, \DateTimeImmutable $hoy, string $periodo, bool $tabla): array
    {
        if ($tabla) {
            $otros = (int) $this->conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones WHERE periodo <> ?', [$periodo]);
            $continuidad = $otros && ($this->origen->verificar()['continuidadValida'] ?? false) && in_array($periodo, ['2026-12', '2027-01'], true);
            if ($otros && !$continuidad) {
                throw new \RuntimeException('Hay renovaciones de otro mes; se requiere revisión controlada.');
            }
            $marcadores = $this->conexion->fetchAllAssociative('SELECT r.usuario_id, r.cantidad, s.id AS suscripcion_id, s.usuario_id AS titular, s.fecha_inicio, s.fecha_fin, s.estado, s.paseos_incluidos, s.paseos_utilizados, p.cantidad_paseos, p.duracion_dias FROM core_demo_renovaciones r LEFT JOIN suscripcion s ON s.id=r.suscripcion_id LEFT JOIN plan p ON p.id=s.plan_id WHERE r.periodo=?', [$periodo]);
            if ($marcadores) {
                if (count($marcadores) !== $cantidad) {
                    throw new \RuntimeException('Las renovaciones existentes no coinciden con la cantidad solicitada.');
                }
                foreach ($marcadores as $r) {
                    $inicio = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $r['fecha_inicio']);
                    if ((int) $r['cantidad'] !== $cantidad || $r['usuario_id'] !== $r['titular'] || !$inicio
                        || $inicio->format('Y-m') !== $periodo || $r['estado'] !== 'activa'
                        || $r['fecha_fin'] !== $inicio->modify('+29 days')->format('Y-m-d')
                        || (!$continuidad && $r['fecha_inicio'] > $hoy->format('Y-m-d')) || $r['fecha_fin'] < $hoy->format('Y-m-d')
                        || (int) $r['duracion_dias'] !== 30 || (int) $r['paseos_incluidos'] !== (int) $r['cantidad_paseos']
                        || (int) $r['paseos_utilizados'] < 0 || (int) $r['paseos_utilizados'] > (int) $r['paseos_incluidos']) {
                        throw new \RuntimeException('Una renovación existente es inválida; no se modifica.');
                    }
                    $solapadas = (int) $this->conexion->fetchOne('SELECT count(*) FROM suscripcion WHERE usuario_id=? AND id<>? AND fecha_inicio<=? AND fecha_fin>=?', [$r['usuario_id'], $r['suscripcion_id'], $r['fecha_fin'], $r['fecha_inicio']]);
                    if ($solapadas > 0) {
                        throw new \RuntimeException('Existe una suscripción solapada; no se modifica.');
                    }
                }
                return ['yaPreparada' => true, 'crear' => 0, 'periodo' => $periodo, 'clientes' => [], 'plan' => null];
            }
        }
        $plan = $this->conexion->fetchAssociative("SELECT id, cantidad_paseos FROM plan WHERE estado='activo' AND duracion_dias=30 AND cantidad_paseos>0 ORDER BY id LIMIT 1");
        if (!$plan) {
            throw new \RuntimeException('No existe un plan activo mensual válido.');
        }
        $clientes = $this->conexion->fetchFirstColumn("SELECT u.id FROM usuario u JOIN core_demo_altas a ON a.usuario_id=u.id WHERE u.roles LIKE '%ROLE_CLIENTE%' AND u.activo=1 AND EXISTS (SELECT 1 FROM perro d WHERE d.propietario_id=u.id) AND NOT EXISTS (SELECT 1 FROM suscripcion s WHERE s.usuario_id=u.id AND s.fecha_inicio<=? AND s.fecha_fin>=?) ORDER BY u.id LIMIT ".(int) $cantidad, [$hoy->modify('+29 days')->format('Y-m-d'), $hoy->format('Y-m-d')]);
        if (count($clientes) !== $cantidad) {
            throw new \RuntimeException('No hay suficientes clientes demo sin suscripciones solapadas.');
        }
        return ['yaPreparada' => false, 'crear' => $cantidad, 'periodo' => $periodo, 'clientes' => $clientes, 'plan' => $plan];
    }

    public function respaldar(string $origen): string
    {
        $directorio = realpath(dirname(__DIR__, 3).'/var/respaldos_core');
        if (!$directorio || !is_writable($directorio)) {
            throw new \RuntimeException('No se puede crear el respaldo SQLite obligatorio.');
        }
        $destino = $directorio.DIRECTORY_SEPARATOR.'demo_antes_renovacion_'.date('Ymd_His').'_'.bin2hex(random_bytes(6)).'.db';
        $archivo = @fopen($destino, 'x');
        if (!$archivo) {
            throw new \RuntimeException('No se pudo crear el respaldo SQLite.');
        }
        fclose($archivo);
        $fuente = new \SQLite3($origen, SQLITE3_OPEN_READONLY);
        $copia = new \SQLite3($destino, SQLITE3_OPEN_READWRITE);
        try {
            if (!$fuente->backup($copia) || $copia->querySingle('PRAGMA integrity_check') !== 'ok') {
                throw new \RuntimeException('El respaldo no pasó integrity_check.');
            }
            $fk = $copia->query('PRAGMA foreign_key_check');
            if ($fk->fetchArray(SQLITE3_ASSOC) !== false) {
                throw new \RuntimeException('El respaldo presenta claves foráneas inválidas.');
            }
        } finally {
            $copia->close();
            $fuente->close();
        }
        return $destino;
    }
}
