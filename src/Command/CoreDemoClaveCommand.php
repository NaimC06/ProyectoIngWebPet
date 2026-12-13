<?php

namespace App\Command;

use App\Core\Demo\OrigenDemo;
use App\Repository\UsuarioRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:core:demo:clave', description: 'Cambia la clave exclusivamente del administrador de la base demo.')]
final class CoreDemoClaveCommand extends Command
{
    public function __construct(private OrigenDemo $origen, private EntityManagerInterface $em, private UsuarioRepository $usuarios, private UserPasswordHasherInterface $hasher)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $clave = getenv('CORE_DEMO_PASSWORD');
        $ruta = $this->em->getConnection()->getParams()['path'] ?? '';
        $esperada = realpath(dirname(__DIR__, 2).'/var/core_demo.db');
        if (!$clave || strlen($clave) < 12 || !$esperada || realpath($ruta) !== $esperada) {
            $output->writeln('<error>Se requiere la base demo y CORE_DEMO_PASSWORD de al menos 12 caracteres.</error>');
            return Command::FAILURE;
        }
        try {
            if (!$this->origen->verificar()) {
                throw new \RuntimeException('Active CORE_DATA_MODE=demo.');
            }
            $admin = $this->usuarios->findOneBy(['email' => 'admin@core-demo.test']);
            if (!$admin) {
                throw new \RuntimeException('No existe el administrador demo.');
            }
            $admin->setPassword($this->hasher->hashPassword($admin, $clave));
            $this->em->flush();
        } catch (\Throwable $error) {
            $output->writeln('<error>No se cambió la clave demo: '.$error->getMessage().'</error>');
            return Command::FAILURE;
        }
        $output->writeln('Clave del administrador demo actualizada.');
        return Command::SUCCESS;
    }
}
