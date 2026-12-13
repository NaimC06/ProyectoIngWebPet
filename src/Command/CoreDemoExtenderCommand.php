<?php

namespace App\Command;

use App\Core\Demo\ExtensorDemo;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:core:demo:extender', description: 'Prepara la continuidad mensual sintética autorizada.')]
final class CoreDemoExtenderCommand extends Command
{
    public function __construct(private ExtensorDemo $extensor, private Connection $conexion)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('hasta', null, InputOption::VALUE_REQUIRED, 'Fecha objetivo', '2027-02-01');
        $this->addOption('cantidad', null, InputOption::VALUE_REQUIRED, 'Clientes', '8');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validar sin escribir');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ruta = $this->conexion->getParams()['path'] ?? '';
        $esperada = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        if (getenv('CORE_DATA_MODE') !== 'demo' || !$esperada || realpath($ruta) !== $esperada || $input->getOption('cantidad') !== '8') {
            $output->writeln('<error>Se requiere modo demo y la ruta exacta var/core_demo.db.</error>');
            return Command::FAILURE;
        }
        try {
            $resultado = $this->extensor->extender((string) $input->getOption('hasta'), 8, (bool) $input->getOption('dry-run'));
            $output->writeln($resultado['yaPreparada'] ? 'Continuidad ya preparada; no se agregan registros.' : 'Continuidades sintéticas '.($resultado['simulacion'] ? 'previstas' : 'creadas').': '.$resultado['crear'].'.');
            if (isset($resultado['respaldo'])) {
                $output->writeln('Respaldo verificado: '.basename($resultado['respaldo']));
            }
            return Command::SUCCESS;
        } catch (\Throwable $error) {
            $output->writeln('<error>No se extendió la demo: '.$error->getMessage().'</error>');
            return Command::FAILURE;
        }
    }
}
