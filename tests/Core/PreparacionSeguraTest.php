<?php

namespace App\Tests\Core;

use App\Command\CorePrepararSuscripcionesCommand;
use App\Entity\Plan;
use App\Entity\Suscripcion;
use App\Entity\Usuario;
use App\Repository\PlanRepository;
use App\Repository\SuscripcionRepository;
use App\Repository\UsuarioRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PreparacionSeguraTest extends TestCase
{
    public function testHistorialSinFechaNoEscribe(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $em->expects(self::never())->method('getConnection');
        $usuarios = $this->createStub(UsuarioRepository::class);
        $planes = $this->createStub(PlanRepository::class);
        $suscripciones = $this->createStub(SuscripcionRepository::class);
        $plan = (new Plan())->setDuracionDias(30);
        $usuarios->method('findOneBy')->willReturn((new Usuario())->setRoles(['ROLE_CLIENTE']));
        $planes->method('findOneBy')->willReturn($plan);
        $suscripciones->method('findBy')->willReturn([(new Suscripcion())->setPlan($plan)]);
        $comando = new CorePrepararSuscripcionesCommand($em, $usuarios, $planes, $suscripciones);
        $tester = new CommandTester($comando);
        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('Historial incompleto', $tester->getDisplay());
    }
}
