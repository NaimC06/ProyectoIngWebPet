<?php

namespace App\Command;

use App\Entity\Suscripcion;
use App\Repository\UsuarioRepository;
use App\Repository\PlanRepository;
use App\Repository\SuscripcionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:core:preparar-suscripciones',
    description: 'Prepara suscripciones demo para el Core analítico.'
)]
final class CorePrepararSuscripcionesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UsuarioRepository $usuarios,
        private readonly PlanRepository $planes,
        private readonly SuscripcionRepository $suscripciones
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        // Clientes de demostración que renovarán sus planes.
        $correos = [
            'cliente1@petconcierge.test',
            'cliente2@petconcierge.test',
            'cliente3@petconcierge.test',
            'cliente4@petconcierge.test',
        ];

        $hoy = new \DateTimeImmutable('today', new \DateTimeZone('America/Guayaquil'));

        // Utilizamos un plan mensual cuando el anterior dura menos de 30 días.
        $planMensual = $this->planes->findOneBy([
            'nombre' => 'Plan 2X',
            'estado' => 'activo',
        ]);

        if (!$planMensual || $planMensual->getDuracionDias() < 30) {
            $output->writeln('<error>No existe un Plan 2X mensual activo.</error>');
            return Command::FAILURE;
        }

        // Comprobamos los datos antes de realizar cualquier cambio.
        $datos = [];

        foreach ($correos as $correo) {
            $cliente = $this->usuarios->findOneBy(['email' => $correo]);

            if (!$cliente || !in_array('ROLE_CLIENTE', $cliente->getRoles(), true)) {
                $output->writeln("<error>Cliente no válido: $correo</error>");
                return Command::FAILURE;
            }

            $historial = $this->suscripciones->findBy(
                ['usuario' => $cliente],
                ['fechaFin' => 'DESC']
            );

            if (!$historial || !$historial[0]->getPlan()) {
                $output->writeln("<error>Falta el historial de: $correo</error>");
                return Command::FAILURE;
            }

            foreach ($historial as $registro) {
                if (!$registro->getFechaInicio() || !$registro->getFechaFin() || !$registro->getPlan()
                    || $registro->getFechaInicio()->format('Y-m-d') > $registro->getFechaFin()->format('Y-m-d')) {
                    $output->writeln('<error>Historial incompleto o incoherente; no se realizaron cambios.</error>');
                    return Command::FAILURE;
                }
            }
            $datos[] = [$cliente, $historial];
        }

        $conexion = $this->em->getConnection();
        $conexion->beginTransaction();
        try {
            $creadas = 0;
            $vencidas = 0;

            foreach ($datos as [$cliente, $historial]) {

                $yaTienePlan = false;

                foreach ($historial as $anterior) {

                    // Una suscripción vigente necesita estado y fechas válidas.
                    if (
                        $anterior->getEstado() === 'activa'
                        && $anterior->getFechaInicio()->format('Y-m-d') <= $hoy->format('Y-m-d')
                        && $anterior->getFechaFin()->format('Y-m-d') >= $hoy->format('Y-m-d')
                    ) {
                        $yaTienePlan = true;
                    }

                    // Conservamos el registro histórico, pero corregimos su estado.
                    if (
                        $anterior->getEstado() === 'activa'
                        && $anterior->getFechaFin()->format('Y-m-d') < $hoy->format('Y-m-d')
                    ) {
                        $anterior->setEstado('vencida');
                        $vencidas++;
                    }
                }

                // Evita crear duplicados si ejecutamos el comando nuevamente.
                if ($yaTienePlan) {
                    continue;
                }

                $plan = $historial[0]->getPlan();

                if ($plan->getDuracionDias() < 30) {
                    $plan = $planMensual;
                }

                // Creamos una nueva suscripción de demostración.
                $nueva = new Suscripcion();

                $nueva->setUsuario($cliente);
                $nueva->setPlan($plan);
                $nueva->setFechaInicio($hoy);
                $nueva->setFechaFin(
                    $hoy->modify('+' . $plan->getDuracionDias() . ' days')
                );

                $nueva->setPaseosUtilizados(0);
                $nueva->setEstado('activa');

                $this->em->persist($nueva);
                $creadas++;
            }

            // Guardamos todas las modificaciones mediante Doctrine.
            $this->em->flush();
            $conexion->commit();
        } catch (\Throwable $error) {
            $conexion->rollBack();
            $output->writeln('<error>No se guardaron cambios: revise el historial y la conexión.</error>');
            return Command::FAILURE;
        }

        $output->writeln('');
        $output->writeln('<info>CORE - SUSCRIPCIONES PREPARADAS</info>');
        $output->writeln("Suscripciones creadas: $creadas");
        $output->writeln("Suscripciones antiguas vencidas: $vencidas");

        return Command::SUCCESS;
    }
}