<?php

namespace App\Core\Demo;

use App\Entity\Usuario;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use App\Migrations\Version20261103203749;
use App\Migrations\Version20261103212805;
use App\Migrations\Version20261104034108;
use Psr\Log\NullLogger;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class GeneradorDemo
{
    public const VERSION = 1;

    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function crear(string $ruta, int $meses, int $semilla, string $clave): array
    {
        if ($meses < 12 || $meses > 18 || $semilla < 0 || $clave === '') {
            throw new \InvalidArgumentException('Meses, semilla o clave fuera de rango.');
        }
        $directorio = realpath(dirname($ruta));
        $var = realpath(dirname(__DIR__, 3).'/var');
        $nombre = basename($ruta);
        if (!$directorio || $directorio !== $var || !preg_match('/^core_demo(?:_test_[a-z0-9]+)?\.db$/D', $nombre)) {
            throw new \InvalidArgumentException('Destino demo no permitido.');
        }
        $ruta = $directorio.DIRECTORY_SEPARATOR.$nombre;
        $zona = new \DateTimeZone('America/Guayaquil');
        $actual = new \DateTimeImmutable('first day of this month midnight', $zona);
        $hasta = $actual->modify('-1 month');
        $desde = $actual->modify('-'.$meses.' months');
        if (file_exists($ruta)) {
            $verificacion = new \PDO('sqlite:file:'.$ruta.'?mode=ro');
            $meta = $verificacion->query('SELECT * FROM core_demo_meta LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
            if (!$meta || $meta['tipo'] !== 'synthetic' || (int) $meta['version'] !== self::VERSION
                || (int) $meta['seed'] !== $semilla || (int) $meta['meses'] !== $meses
                || $meta['mes_desde'] !== $desde->format('Y-m') || $meta['mes_hasta'] !== $hasta->format('Y-m')) {
                throw new \RuntimeException('Ya existe una base diferente; no se reemplaza.');
            }
            return ['creada' => false] + $meta;
        }
        $archivo = @fopen($ruta, 'x');
        if (!$archivo) {
            throw new \RuntimeException('No se pudo crear un archivo demo nuevo de forma exclusiva.');
        }
        fclose($archivo);
        $conexion = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $ruta]);
        $conexion->executeStatement('PRAGMA foreign_keys = ON');
        $conexion->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) NOT NULL PRIMARY KEY, executed_at DATETIME DEFAULT NULL, execution_time INTEGER DEFAULT NULL)');
        foreach ([Version20261103203749::class, Version20261103212805::class, Version20261104034108::class] as $clase) {
            $migracion = new $clase($conexion, new NullLogger());
            $migracion->up(new Schema());
            foreach ($migracion->getSql() as $sql) {
                $sentencia = $sql->getStatement();
                if (preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $sentencia)) {
                    throw new \RuntimeException('La migración demo contiene operaciones destructivas.');
                }
                $conexion->executeStatement($sentencia, $sql->getParameters(), $sql->getTypes());
            }
            $conexion->insert('doctrine_migration_versions', ['version' => $clase]);
        }
        $conexion->executeStatement('CREATE TABLE core_demo_meta (tipo TEXT NOT NULL, version INTEGER NOT NULL, seed INTEGER NOT NULL, meses INTEGER NOT NULL, mes_desde TEXT NOT NULL, mes_hasta TEXT NOT NULL, creado_en TEXT NOT NULL, cobertura TEXT NOT NULL)');
        $conexion->executeStatement('CREATE TABLE core_demo_meses (mes TEXT PRIMARY KEY)');
        $conexion->executeStatement('CREATE TABLE core_demo_altas (usuario_id INTEGER PRIMARY KEY REFERENCES usuario(id), fecha_alta DATE NOT NULL)');
        $rng = new \Random\Randomizer(new \Random\Engine\Mt19937($semilla));
        $fechaCreacion = $actual->format('Y-m-d H:i:s');
        $admin = (new Usuario())->setEmail('admin@core-demo.test');
        $hash = $this->hasher->hashPassword($admin, $clave);
        $conexion->beginTransaction();
        try {
            $insertarUsuario = function (string $nombre, string $email, string $rol, string $password) use ($conexion): int {
                $conexion->insert('usuario', ['nombre'=>$nombre, 'apellido'=>'Sintético', 'email'=>$email, 'roles'=>json_encode([$rol], JSON_THROW_ON_ERROR), 'password'=>$password, 'activo'=>1]);
                return (int) $conexion->lastInsertId();
            };
            $insertarUsuario('Admin demo', 'admin@core-demo.test', 'ROLE_ADMIN', $hash);
            $paseadores = [];
            for ($i = 1; $i <= 4; $i++) {
                $paseadores[] = $insertarUsuario("Paseador $i", "paseador$i@core-demo.test", 'ROLE_PASEADOR', '!');
            }
            $planes = [];
            foreach ([['Básico', 25, 8], ['Medio', 45, 12], ['Amplio', 70, 20]] as [$nombrePlan, $precio, $cantidad]) {
                $conexion->insert('plan', ['nombre'=>$nombrePlan, 'precio'=>$precio, 'cantidad_paseos'=>$cantidad, 'duracion_dias'=>30, 'estado'=>'activo', 'creado_en'=>$fechaCreacion]);
                $planes[] = [(int) $conexion->lastInsertId(), $cantidad];
            }
            $clientes = [];
            for ($m = 0; $m < $meses; $m++) {
                $mes = $desde->modify("+$m months");
                $conexion->insert('core_demo_meses', ['mes'=>$mes->format('Y-m')]);
                for ($j = 0; $j < 4; $j++) {
                    $numero = count($clientes) + 1;
                    $id = $insertarUsuario("Cliente $numero", "cliente$numero@core-demo.test", 'ROLE_CLIENTE', '!');
                    $alta = $mes->modify('+'.($j + 1).' days')->format('Y-m-d');
                    $conexion->insert('core_demo_altas', ['usuario_id'=>$id, 'fecha_alta'=>$alta]);
                    $conexion->insert('perro', ['propietario_id'=>$id, 'nombre'=>"Mascota $numero", 'raza'=>'Mestizo', 'edad'=>2, 'tamano'=>'mediano']);
                    $clientes[] = ['id'=>$id, 'perro'=>(int) $conexion->lastInsertId()];
                }
                $diaPlan = $mes->modify('+10 days');
                for ($j = 0; $j < 8; $j++) {
                    $cliente = $clientes[$rng->getInt(0, count($clientes) - 1)];
                    [$plan, $incluidos] = $planes[$rng->getInt(0, count($planes) - 1)];
                    $fin = $diaPlan->modify('+29 days');
                    $conexion->insert('suscripcion', ['usuario_id'=>$cliente['id'], 'plan_id'=>$plan, 'fecha_inicio'=>$diaPlan->format('Y-m-d'), 'fecha_fin'=>$fin->format('Y-m-d'), 'paseos_incluidos'=>$incluidos, 'paseos_utilizados'=>$rng->getInt(0, $incluidos), 'estado'=>$fin < new \DateTimeImmutable('today', $zona) ? 'vencida' : 'activa', 'creado_en'=>$diaPlan->format('Y-m-d H:i:s')]);
                }
                for ($j = 0; $j < 18 + $m; $j++) {
                    $cliente = $clientes[$rng->getInt(0, count($clientes) - 1)];
                    $fecha = $mes->modify('+'.(12 + $j % 12).' days')->setTime(12, 0);
                    $conexion->insert('paseo', ['cliente_id'=>$cliente['id'], 'perro_id'=>$cliente['perro'], 'paseador_id'=>$paseadores[$rng->getInt(0, 3)], 'fecha_hora'=>$fecha->format('Y-m-d H:i:s'), 'precio'=>null, 'estado'=>$rng->getInt(0, 9) === 0 ? 'cancelado' : 'completado', 'observaciones'=>null, 'creado_en'=>$fecha->format('Y-m-d H:i:s')]);
                }
            }
            $meta = ['tipo'=>'synthetic', 'version'=>self::VERSION, 'seed'=>$semilla, 'meses'=>$meses, 'mes_desde'=>$desde->format('Y-m'), 'mes_hasta'=>$hasta->format('Y-m'), 'creado_en'=>(new \DateTimeImmutable('now', $zona))->format(DATE_ATOM), 'cobertura'=>'meses_completos'];
            $conexion->insert('core_demo_meta', $meta);
            if ($conexion->fetchOne('PRAGMA integrity_check') !== 'ok' || $conexion->fetchAllAssociative('PRAGMA foreign_key_check')) {
                throw new \RuntimeException('La validación de SQLite falló.');
            }
            $conexion->commit();
            return ['creada'=>true] + $meta;
        } catch (\Throwable $e) {
            $conexion->rollBack();
            throw $e;
        } finally {
            $conexion->close();
        }
    }
}
