<?php
namespace App\Command;
use App\Repository\UsuarioRepository;
use App\Validator\CedulaEcuatoriana;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
#[AsCommand(name: 'app:core:identificadores-demo', description: 'Completa identificadores sintéticos de cuentas demo conocidas.')]
final class CoreIdentificadoresDemoCommand extends Command
{
    public function __construct(private UsuarioRepository $usuarios, private EntityManagerInterface $em) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $correos = ['admin@petconcierge.test'];
        for ($i=1; $i<=5; $i++) $correos[] = "cliente$i@petconcierge.test";
        for ($i=1; $i<=2; $i++) $correos[] = "paseador$i@petconcierge.test";
        $usados = []; foreach ($this->usuarios->findAll() as $u) if ($u->getCedula()) $usados[$u->getCedula()] = true;
        $n = 0; $candidato = 0;
        foreach ($correos as $correo) {
            $usuario = $this->usuarios->findOneBy(['email'=>$correo]);
            if (!$usuario) { $output->writeln('<error>Falta una cuenta demo esperada; no se guardaron cambios.</error>'); return Command::FAILURE; }
            if ($usuario->getCedula()) continue;
            do {
                $base = '01'.sprintf('%07d', $candidato++);
                $valor = null;
                for ($digito=0; $digito<=9; $digito++) if (CedulaEcuatoriana::esValida($base.$digito)) { $valor=$base.$digito; break; }
            } while (!$valor || isset($usados[$valor]));
            $usuario->setCedula($valor); $usados[$valor] = true; $n++;
        }
        $this->em->flush();
        $output->writeln("Identificadores sintéticos completados: $n; no son identidades certificadas.");
        return Command::SUCCESS;
    }
}
