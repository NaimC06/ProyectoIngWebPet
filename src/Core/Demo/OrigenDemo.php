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
            throw new \RuntimeException('CORE_DATA_MODE debe ser real o demo.');
        }
        $params = $this->conexion->getParams();
        $ruta = isset($params['path']) ? realpath($params['path']) : false;
        $original = realpath(dirname(__DIR__, 3).'/var/data.db');
        if ($modo === 'demo' && (!$ruta || $ruta === $original)) {
            throw new \RuntimeException('El modo demo requiere una base SQLite distinta de la original.');
        }
        if (!$ruta) {
            if ($modo === 'demo') {
                throw new \RuntimeException('No se pudo verificar la base demo.');
            }
            return null;
        }
        $marcada = (bool) $this->conexion->fetchOne("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='core_demo_meta'");
        if ($modo === 'real' && $marcada) {
            throw new \RuntimeException('La base sintética requiere CORE_DATA_MODE=demo.');
        }
        if ($modo === 'real') {
            return null;
        }
        if (!$marcada) {
            throw new \RuntimeException('La base demo no tiene manifiesto sintético.');
        }
        $meta = $this->conexion->fetchAssociative('SELECT * FROM core_demo_meta LIMIT 1');
        if (!$meta || $meta['tipo'] !== 'synthetic' || (int) $meta['version'] !== GeneradorDemo::VERSION || $meta['cobertura'] !== 'meses_completos') {
            throw new \RuntimeException('Manifiesto demo inválido.');
        }
        $meses = $this->conexion->fetchFirstColumn('SELECT mes FROM core_demo_meses ORDER BY mes');
        $cantidad = (int) $meta['meses'];
        if ($cantidad < 12 || $cantidad > 18 || count($meses) !== $cantidad || $meses[0] !== $meta['mes_desde'] || end($meses) !== $meta['mes_hasta']) {
            throw new \RuntimeException('Cobertura demo incompleta.');
        }
        $mes = \DateTimeImmutable::createFromFormat('!Y-m', $meta['mes_desde']);
        $actual = new \DateTimeImmutable('first day of this month', new \DateTimeZone('America/Guayaquil'));
        foreach ($meses as $valor) {
            if (!$mes || $mes->format('Y-m') !== $valor || $mes->format('Y-m') >= $actual->format('Y-m')) {
                throw new \RuntimeException('La cobertura debe contener meses cerrados consecutivos.');
            }
            $mes = $mes->modify('+1 month');
        }
        $altas = (int) $this->conexion->fetchOne('SELECT count(*) FROM core_demo_altas');
        $clientes = (int) $this->conexion->fetchOne("SELECT count(*) FROM usuario WHERE roles LIKE '%ROLE_CLIENTE%'");
        $invalidas = (int) $this->conexion->fetchOne("SELECT count(*) FROM usuario u LEFT JOIN core_demo_altas a ON a.usuario_id = u.id WHERE u.roles LIKE '%ROLE_CLIENTE%' AND (a.fecha_alta IS NULL OR substr(a.fecha_alta, 1, 7) < ? OR substr(a.fecha_alta, 1, 7) > ?)", [$meta['mes_desde'], $meta['mes_hasta']]);
        if ($altas !== $clientes || $invalidas !== 0) {
            throw new \RuntimeException('La cobertura de altas demo no coincide con los clientes.');
        }
        $meta['clientes'] = $clientes;
        $meta['suscripciones'] = (int) $this->conexion->fetchOne('SELECT count(*) FROM suscripcion');
        $meta['paseos'] = (int) $this->conexion->fetchOne('SELECT count(*) FROM paseo');
        $meta['usuarios'] = (int) $this->conexion->fetchOne('SELECT count(*) FROM usuario');
        $meta['historicas'] = (int) $this->conexion->fetchOne("SELECT count(*) FROM suscripcion WHERE substr(fecha_inicio, 1, 7) BETWEEN ? AND ?", [$meta['mes_desde'], $meta['mes_hasta']]);
        $tablaRenovaciones = (bool) $this->conexion->fetchOne("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='core_demo_renovaciones'");
        $periodoActual = (new \DateTimeImmutable('now', new \DateTimeZone('America/Guayaquil')))->format('Y-m');
        $meta['renovacionesActuales'] = $tablaRenovaciones
            ? (int) $this->conexion->fetchOne('SELECT count(*) FROM core_demo_renovaciones WHERE periodo=?', [$periodoActual]) : 0;
        $meta['lista_meses'] = $meses;
        return $meta;
    }

    public function series(array $meta): array
    {
        $consultas = [
            'clientes' => 'SELECT substr(fecha_alta, 1, 7) AS mes, count(*) AS total FROM core_demo_altas GROUP BY mes',
            'suscripciones' => 'SELECT substr(fecha_inicio, 1, 7) AS mes, count(*) AS total FROM suscripcion GROUP BY mes',
            'paseos' => "SELECT substr(fecha_hora, 1, 7) AS mes, count(*) AS total FROM paseo WHERE estado = 'completado' GROUP BY mes",
        ];
        $resultado = [];
        foreach ($consultas as $magnitud => $consulta) {
            $serie = array_fill_keys($meta['lista_meses'], 0);
            foreach ($this->conexion->fetchAllAssociative($consulta) as $fila) {
                if (array_key_exists($fila['mes'], $serie)) {
                    $serie[$fila['mes']] = (int) $fila['total'];
                }
            }
            $resultado[$magnitud] = $serie;
        }
        return $resultado;
    }
}
