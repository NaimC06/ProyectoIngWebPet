<?php

namespace App\Command;

use App\Core\Demo\GeneradorDemo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:core:demo:crear', description: 'Crea una base sintética separada para docencia.')]
final class CoreDemoCrearCommand extends Command
{
    public function __construct(private GeneradorDemo $generador)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('meses', null, InputOption::VALUE_REQUIRED, 'Meses completos (12–18)', '15');
        $this->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Semilla no negativa', '42');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $meses = $input->getOption('meses');
        $seed = $input->getOption('seed');
        if (!ctype_digit((string) $meses) || !ctype_digit((string) $seed)) {
            $output->writeln('<error>Meses y semilla deben ser enteros no negativos.</error>');
            return Command::FAILURE;
        }
        $clave = getenv('CORE_DEMO_PASSWORD') ?: bin2hex(random_bytes(16));
        try {
            $resultado = $this->generador->crear(dirname(__DIR__, 2).'/var/core_demo.db', (int) $meses, (int) $seed, $clave);
        } catch (\Throwable $error) {
            $output->writeln('<error>No se completó la operación; si existe un archivo demo incompleto, consérvelo para revisión: '.$error->getMessage().'</error>');
            return Command::FAILURE;
        }
        $output->writeln('Base sintética: var/core_demo.db. Cobertura '.$resultado['mes_desde'].' a '.$resultado['mes_hasta'].'.');
        if ($resultado['creada'] && !getenv('CORE_DEMO_PASSWORD')) {
            $output->writeln('Admin demo: admin@core-demo.test. Clave generada (se muestra una sola vez): '.$clave);
        } elseif (!$resultado['creada']) {
            $output->writeln('Ya existe la misma demo; no se duplicaron registros.');
        } else {
            $output->writeln('Admin demo: admin@core-demo.test. Se usó CORE_DEMO_PASSWORD.');
        }
        return Command::SUCCESS;
    }
}
