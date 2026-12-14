<?php

namespace App\Controller;

use App\Core\CoreEngine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminRiesgoController extends AbstractController
{
    #[Route('/admin/riesgos', name: 'app_admin_riesgos', methods: ['GET'])]
    public function index(Request $request, CoreEngine $engine): Response
    {
        $core = $engine->calcular();
        $niveles = ['alto' => 0, 'medio' => 0, 'bajo' => 0];
        $categorias = [];
        foreach ($core['alertas'] as $alerta) {
            $niveles[$alerta['nivel']] = ($niveles[$alerta['nivel']] ?? 0) + 1;
            $categorias[$alerta['codigo']] = ($categorias[$alerta['codigo']] ?? 0) + 1;
        }
        ksort($categorias);
        $parametros = $request->query->all();
        $nivel = $parametros['nivel'] ?? '';
        $tipo = $parametros['tipo'] ?? '';
        if (!is_string($nivel) || !is_string($tipo) || ($nivel !== '' && !isset($niveles[$nivel])) || ($tipo !== '' && !isset($categorias[$tipo]))) {
            return new Response('Filtro de riesgos inválido.', 400);
        }
        $alertas = array_values(array_filter($core['alertas'], static fn ($a) => ($nivel === '' || $a['nivel'] === $nivel) && ($tipo === '' || $a['codigo'] === $tipo)));
        $orden = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
        usort($alertas, static fn ($a, $b) => ($orden[$a['nivel']] ?? 3) <=> ($orden[$b['nivel']] ?? 3));
        return $this->render('admin/riesgos.html.twig', compact('core', 'niveles', 'categorias', 'alertas', 'nivel', 'tipo'));
    }
}
