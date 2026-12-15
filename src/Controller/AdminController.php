<?php

namespace App\Controller;

use App\Service\AnalisisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted("ROLE_ADMIN")]
final class AdminController extends AbstractController
{
    #[Route(
        "/admin",
        name: "app_admin_dashboard",
        methods: ["GET"]
    )]
    public function index(
        AnalisisService $analisis
    ): Response {
        $carpeta = dirname(__DIR__, 2)
            . "/public/resources/images/";

        $imagen = null;

        foreach (
            ["png", "webp", "jpg", "jpeg"] as $extension
        ) {
            $archivo = "BlueyEstadisticas." . $extension;

            if (is_file($carpeta . $archivo)) {
                $imagen = "resources/images/" . $archivo;
                break;
            }
        }

        return $this->render(
            "admin/estadisticas.html.twig",
            [
                "dashboard" => $analisis->obtenerEstadisticasDashboard(),
                "imagen_estadisticas" => $imagen,
            ]
        );
    }

    #[Route(
        "/admin/estadisticas",
        name: "app_admin_estadisticas",
        methods: ["GET"]
    )]
    public function estadisticas(): Response
    {
        return $this->redirectToRoute(
            "app_admin_dashboard"
        );
    }
    #[Route(
        '/admin/api/resumen',
        name: 'app_admin_api_resumen_general',
        methods: ['GET']
    )]
    public function resumenGeneral(
        AnalisisService $analisis
    ): JsonResponse {
        $dashboard = $analisis->obtenerEstadisticasDashboard();

        $analisis = [
            [
                'id' => 'usuarios',
                'titulo' => 'Usuarios totales',
                'valor' => $dashboard['usuarios']['total'],
                'detalle' => 'Cuentas registradas',
            ],
            [
                'id' => 'clientes',
                'titulo' => 'Clientes',
                'valor' => $dashboard['usuarios']['clientes'],
                'detalle' => $dashboard['usuarios']['porcentajeClientes'].' % del total',
            ],
            [
                'id' => 'paseadores',
                'titulo' => 'Paseadores',
                'valor' => $dashboard['usuarios']['paseadores'],
                'detalle' => $dashboard['usuarios']['porcentajePaseadores'].' % del total',
            ],
            [
                'id' => 'perros',
                'titulo' => 'Perros registrados',
                'valor' => $dashboard['general']['totalPerros'],
                'detalle' => 'Mascotas en el sistema',
            ],
            [
                'id' => 'clientes_con_plan',
                'titulo' => 'Clientes con plan activo',
                'valor' => $dashboard['financiero']['clientesSuscritos'],
                'detalle' => $dashboard['financiero']['porcentajeSuscritos'].' % de clientes',
            ],
            [
                'id' => 'suscripciones',
                'titulo' => 'Suscripciones activas',
                'valor' => $dashboard['general']['suscripcionesActivas'],
                'detalle' => 'Planes vigentes',
            ],
            [
                'id' => 'programados',
                'titulo' => 'Paseos programados',
                'valor' => $dashboard['operativo']['programados'],
                'detalle' => 'Pendientes de realizar',
            ],
            [
                'id' => 'completados',
                'titulo' => 'Paseos completados',
                'valor' => $dashboard['operativo']['completados'],
                'detalle' => 'Finalizados correctamente',
            ],
        ];

        return new JsonResponse($analisis);
    }
}
