<?php

namespace App\Controller;

use App\Core\CoreEngine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminReporteController extends AbstractController
{
    #[Route('/admin/reportes', name: 'app_admin_reportes', methods: ['GET'])]
    public function index(Request $request, CoreEngine $engine): Response
    {
        $hoy = new \DateTimeImmutable('now', new \DateTimeZone('America/Guayaquil'));
        $mes = $request->query->all()['mes'] ?? $hoy->format('m');
        $anio = $request->query->all()['anio'] ?? $hoy->format('Y');
        if (!is_string($mes) || !is_string($anio) || !preg_match('/^(?:0?[1-9]|1[0-2])$/D', $mes)
            || !preg_match('/^(?:19|20|21)\d{2}$/D', $anio)) {
            return new Response('Mes o año inválido.', 400);
        }
        $mes = sprintf('%02d', (int) $mes);
        $inicio = new \DateTimeImmutable("$anio-$mes-01 00:00:00", new \DateTimeZone('America/Guayaquil'));
        $fin = $inicio->modify('first day of next month')->modify('-1 microsecond');
        return $this->render('admin/reportes.html.twig', [
            'core' => $engine->calcular($inicio, $fin),
            'mes_actual' => $mes,
            'anio_actual' => $anio,
        ]);
    }
}
