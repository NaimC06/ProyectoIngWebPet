<?php

namespace App\Core\Demo;

use Doctrine\DBAL\Connection;

final class OrigenDemo
{
    public function __construct(private Connection $conexion)
    {
    }

    public function verificar(): ?array
    {
        $modo = getenv('CORE_DATA_MODE') ?: 'real';

        if (!in_array($modo, ['real', 'demo'], true)) {
            throw new \RuntimeException(
                'CORE_DATA_MODE debe ser real o demo.'
            );
        }

        $params = $this->conexion->getParams();
        $driver = strtolower((string) ($params['driver'] ?? ''));

        if ($driver !== '' && !str_contains($driver, 'sqlite')) {
            if ($modo === 'demo') {
                throw new \RuntimeException(
                    'La demostracion requiere una conexion SQLite.'
                );
            }

            return null;
        }

        // Comprobar el archivo realmente abierto por SQLite.
        // No depender solamente de getParams()['path'].

        $bases = $this->conexion->fetchAllAssociative(
            'PRAGMA database_list'
        );

        $archivoAbierto = '';

        foreach ($bases as $base) {
            if (($base['name'] ?? '') === 'main') {
                $archivoAbierto = (string) ($base['file'] ?? '');
                break;
            }
        }

        $ruta = $archivoAbierto !== ''
            ? realpath($archivoAbierto)
            : false;

        $original = realpath(
            dirname(__DIR__, 3) . '/var/data.db'
        );

        // Proteger la base REAL.

        if (
            $modo === 'demo'
            && (
                !$ruta
                || ($original !== false && (PHP_OS_FAMILY === 'Windows'
                    ? strcasecmp($ruta, $original) === 0 : $ruta === $original))
            )
        ) {
            throw new \RuntimeException(
                'El modo demo requiere una SQLite diferente de la base real.'
            );
        }

        if (!$ruta) {
            return null;
        }

        // Comprobar si la base contiene el manifiesto DEMO.

        $marcada = (bool) $this->conexion->fetchOne(
            "SELECT count(*)
             FROM sqlite_master
             WHERE type='table'
             AND name='core_demo_meta'"
        );

        if ($modo === 'real' && $marcada) {
            throw new \RuntimeException(
                'La base sintetica requiere CORE_DATA_MODE=demo.'
            );
        }

        if ($modo === 'real') {
            return null;
        }

        if (!$marcada) {
            throw new \RuntimeException(
                'La base DEMO conectada no tiene manifiesto sintetico.'
            );
        }

        // Recuperar y validar el manifiesto.

        $meta = $this->conexion->fetchAssociative(
            'SELECT * FROM core_demo_meta LIMIT 1'
        );

        if (
            !$meta
            || $meta['tipo'] !== 'synthetic'
            || (int) $meta['version'] !== GeneradorDemo::VERSION
            || $meta['cobertura'] !== 'meses_completos'
        ) {
            throw new \RuntimeException(
                'Manifiesto demo invalido.'
            );
        }

        // Verificar cobertura temporal.

        $meses = $this->conexion->fetchFirstColumn(
            'SELECT mes FROM core_demo_meses ORDER BY mes'
        );

        $cantidad = (int) $meta['meses'];

        if (
            $cantidad < 12
            || $cantidad > 18
            || count($meses) !== $cantidad
            || $meses[0] !== $meta['mes_desde']
            || end($meses) !== $meta['mes_hasta']
        ) {
            throw new \RuntimeException(
                'Cobertura demo incompleta.'
            );
        }

        $mes = \DateTimeImmutable::createFromFormat(
            '!Y-m',
            $meta['mes_desde']
        );

        $actual = new \DateTimeImmutable(
            'first day of this month',
            new \DateTimeZone('America/Guayaquil')
        );

        foreach ($meses as $valor) {
            if (
                !$mes
                || $mes->format('Y-m') !== $valor
                || $mes->format('Y-m') >= $actual->format('Y-m')
            ) {
                throw new \RuntimeException(
                    'La cobertura debe contener meses cerrados consecutivos.'
                );
            }

            $mes = $mes->modify('+1 month');
        }

        // Verificar los clientes sinteticos.

        $altas = (int) $this->conexion->fetchOne(
            'SELECT count(*) FROM core_demo_altas'
        );

        $clientes = (int) $this->conexion->fetchOne(
            "SELECT count(*)
             FROM usuario
             WHERE roles LIKE '%ROLE_CLIENTE%'"
        );

        $invalidas = (int) $this->conexion->fetchOne(
            "SELECT count(*)
             FROM usuario u
             LEFT JOIN core_demo_altas a
                ON a.usuario_id = u.id
             WHERE u.roles LIKE '%ROLE_CLIENTE%'
             AND (
                a.fecha_alta IS NULL
                OR substr(a.fecha_alta, 1, 7) < ?
                OR substr(a.fecha_alta, 1, 7) > ?
             )",
            [
                $meta['mes_desde'],
                $meta['mes_hasta']
            ]
        );

        if ($altas !== $clientes || $invalidas !== 0) {
            throw new \RuntimeException(
                'La cobertura de altas demo no coincide con los clientes.'
            );
        }

        // Indicadores de la base de datos.

        $meta['clientes'] = $clientes;

        $meta['suscripciones'] = (int) $this->conexion->fetchOne(
            'SELECT count(*) FROM suscripcion'
        );

        $meta['paseos'] = (int) $this->conexion->fetchOne(
            'SELECT count(*) FROM paseo'
        );

        $meta['usuarios'] = (int) $this->conexion->fetchOne(
            'SELECT count(*) FROM usuario'
        );

        $meta['historicas'] = (int) $this->conexion->fetchOne(
            "SELECT count(*)
             FROM suscripcion
             WHERE substr(fecha_inicio, 1, 7) BETWEEN ? AND ?",
            [
                $meta['mes_desde'],
                $meta['mes_hasta']
            ]
        );

        // Verificar renovaciones.

        $tablaRenovaciones = (bool) $this->conexion->fetchOne(
            "SELECT count(*)
             FROM sqlite_master
             WHERE type='table'
             AND name='core_demo_renovaciones'"
        );

        $periodoActual = (
            new \DateTimeImmutable(
                'now',
                new \DateTimeZone('America/Guayaquil')
            )
        )->format('Y-m');

        $meta['renovacionesActuales'] = $tablaRenovaciones
            ? (int) $this->conexion->fetchOne(
                'SELECT count(*)
                 FROM core_demo_renovaciones
                 WHERE periodo = ?',
                [$periodoActual]
            )
            : 0;

        $meta['ciclosIniciales'] = $tablaRenovaciones
            ? (int) $this->conexion->fetchOne(
                "SELECT count(*)
                 FROM core_demo_renovaciones
                 WHERE periodo='2026-12'"
            )
            : 0;

        $meta['ciclosContinuidad'] = $tablaRenovaciones
            ? (int) $this->conexion->fetchOne(
                "SELECT count(*)
                 FROM core_demo_renovaciones
                 WHERE periodo='2027-01'"
            )
            : 0;

        $meta['idsControlados'] = [];

        // Verificar los dos ciclos de ocho renovaciones.

        if (
            $tablaRenovaciones
            && $meta['ciclosIniciales'] === 8
            && $meta['ciclosContinuidad'] === 8
            && (int) $this->conexion->fetchOne(
                'SELECT count(*) FROM core_demo_renovaciones'
            ) === 16
        ) {
            $filas = $this->conexion->fetchAllAssociative(
                "SELECT
                    a.usuario_id,
                    s.id AS primero,
                    t.id AS segundo

                 FROM core_demo_renovaciones a

                 JOIN core_demo_renovaciones b
                    ON b.usuario_id = a.usuario_id
                    AND b.periodo = '2027-01'

                 JOIN suscripcion s
                    ON s.id = a.suscripcion_id

                 JOIN suscripcion t
                    ON t.id = b.suscripcion_id

                 JOIN plan p
                    ON p.id = s.plan_id

                 WHERE a.periodo = '2026-12'
                    AND a.cantidad = 8
                    AND b.cantidad = 8

                    AND s.usuario_id = a.usuario_id
                    AND t.usuario_id = a.usuario_id

                    AND t.plan_id = s.plan_id
                    AND p.duracion_dias = 30

                    AND s.fecha_inicio = '2026-12-12'
                    AND s.fecha_fin = '2027-01-10'

                    AND t.fecha_inicio = '2027-01-11'
                    AND t.fecha_fin = '2027-02-09'

                    AND s.estado = 'activa'
                    AND t.estado = 'activa'

                    AND s.paseos_incluidos = p.cantidad_paseos
                    AND t.paseos_incluidos = p.cantidad_paseos

                    AND s.paseos_utilizados
                        BETWEEN 0 AND s.paseos_incluidos

                    AND t.paseos_utilizados
                        BETWEEN 0 AND t.paseos_incluidos

                    AND NOT EXISTS (
                        SELECT 1
                        FROM suscripcion x
                        WHERE x.usuario_id = a.usuario_id
                        AND x.id NOT IN (s.id, t.id)
                        AND x.fecha_inicio <= t.fecha_fin
                        AND x.fecha_fin >= s.fecha_inicio
                    )"
            );

            if (count($filas) === 8) {
                foreach ($filas as $fila) {
                    $meta['idsControlados'][
                        (int) $fila['primero']
                    ] = true;

                    $meta['idsControlados'][
                        (int) $fila['segundo']
                    ] = true;
                }
            }
        }

        $meta['continuidadValida'] =
            count($meta['idsControlados']) === 16;

        $meta['lista_meses'] = $meses;

        return $meta;
    }

    public function series(array $meta): array
    {
        $consultas = [
            'clientes' =>
                'SELECT substr(fecha_alta, 1, 7) AS mes,
                        count(*) AS total
                 FROM core_demo_altas
                 GROUP BY mes',

            'suscripciones' =>
                'SELECT substr(fecha_inicio, 1, 7) AS mes,
                        count(*) AS total
                 FROM suscripcion
                 GROUP BY mes',

            'paseos' =>
                "SELECT substr(fecha_hora, 1, 7) AS mes,
                        count(*) AS total
                 FROM paseo
                 WHERE estado = 'completado'
                 GROUP BY mes",
        ];

        $resultado = [];

        foreach ($consultas as $magnitud => $consulta) {
            $serie = array_fill_keys(
                $meta['lista_meses'],
                0
            );

            foreach (
                $this->conexion->fetchAllAssociative($consulta)
                as $fila
            ) {
                if (array_key_exists($fila['mes'], $serie)) {
                    $serie[$fila['mes']] = (int) $fila['total'];
                }
            }

            $resultado[$magnitud] = $serie;
        }

        return $resultado;
    }
}
