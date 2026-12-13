<?php

namespace App\Command;

use App\Core\Demo\RenovadorDemo;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:core:demo:renovar', description: 'Prepara renovaciones sintéticas actuales en la demo.')]
final class CoreDemoRenovarCommand extends Command
{
    public function __construct(private RenovadorDemo $renovador, private Connection $conexion)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('cantidad', null, InputOption::VALUE_REQUIRED, 'Clientes a renovar', '8');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validar sin escribir');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ruta = $this->conexion->getParams()['path'] ?? '';
        $esperada = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        $cantidad = (string) $input->getOption('cantidad');
        if (getenv('CORE_DATA_MODE') !== 'demo' || !$esperada || realpath($ruta) !== $esperada || !ctype_digit($cantidad)) {
            $output->writeln('<error>Se requiere CORE_DATA_MODE=demo y la ruta exacta var/core_demo.db.</error>');
            return Command::FAILURE;
        }
        try {
            $resultado = $this->renovador->renovar((int) $cantidad, (bool) $input->getOption('dry-run'));
            $output->writeln($resultado['yaPreparada'] ? 'Demo ya preparada; no se agregan renovaciones.' : 'Renovaciones sintéticas '.($resultado['simulacion'] ? 'previstas' : 'creadas').': '.$resultado['crear'].'.');
            if (isset($resultado['respaldo'])) {
                $output->writeln('Respaldo verificado: '.basename($resultado['respaldo']));
            }
            return Command::SUCCESS;
        } catch (\Throwable $error) {
            $output->writeln('<error>No se renovó la demo: '.$error->getMessage().'</error>');
            return Command::FAILURE;
        }
    }
}
