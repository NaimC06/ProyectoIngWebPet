<?php

namespace App\Controller;

use App\Core\CoreEngine;
use App\Core\Forecast\Demostracion;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminCoreController extends AbstractController
{
    #[Route('/admin/core', name: 'app_admin_core', methods: ['GET'])]
    public function index(Request $request, CoreEngine $core, Demostracion $demostracion): Response
    {
        $desde = $request->query->get('desde', '');
        $hasta = $request->query->get('hasta', '');
        $parsear = static function (string $valor, bool $fin = false): ?\DateTimeImmutable {
            if ($valor === '') {
                return null;
            }
            $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', $valor, new \DateTimeZone('America/Guayaquil'));
            if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
                throw new \InvalidArgumentException();
            }
            return $fin ? $fecha->setTime(23, 59, 59, 999999) : $fecha;
        };
        try {
            $inicio = $parsear($desde);
            $fin = $parsear($hasta, true);
            if ($inicio && $fin && $inicio > $fin) {
                throw new \InvalidArgumentException();
            }
        } catch (\InvalidArgumentException) {
            return new Response('Rango de fechas inválido.', 400);
        }
        return $this->render('admin/core.html.twig', [
            'core' => $core->calcular($inicio, $fin),
            'demo' => $demostracion->calcular(),
            'desde' => $desde,
            'hasta' => $hasta,
        ]);
    }
}
