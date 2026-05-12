<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Alias de URLs habituales (plural / guiones) hacia las rutas definidas en los CRUD.
 */
class LegacyPathRedirectController extends AbstractController
{
    /**
     * @Route("/escuelas", name="alias_escuelas")
     * @Route("/escuelas/", name="alias_escuelas_slash")
     */
    public function escuelas(): RedirectResponse
    {
        return $this->redirectToRoute('escuela_index', [], 301);
    }

    /**
     * @Route("/tipo_comprobante", name="alias_tipo_comprobante_snake")
     * @Route("/tipo_comprobante/", name="alias_tipo_comprobante_snake_slash")
     * @Route("/tipos_comprobantes", name="alias_tipos_comprobantes")
     * @Route("/tipos_comprobantes/", name="alias_tipos_comprobantes_slash")
     * @Route("/tipos/comprobantes", name="alias_tipos_comprobantes_segment")
     * @Route("/tipos/comprobantes/", name="alias_tipos_comprobantes_segment_slash")
     */
    public function tiposComprobante(): RedirectResponse
    {
        return $this->redirectToRoute('tipo_comprobante_index', [], 301);
    }
}
