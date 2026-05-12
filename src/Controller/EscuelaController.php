<?php


namespace App\Controller;

use App\Entity\CondicionDocenteEducativa;
use App\Entity\CondicionEducativaAlumnos;
use App\Entity\Escuela;
use App\Entity\Plantel;
use App\Entity\Proyecto;
use App\Form\EscuelaType;
use App\Form\FiltroType;
use Knp\Component\Pager\PaginatorInterface;
use Knp\Snappy\Pdf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;


/**
 * @Route("/escuela")
 */
class EscuelaController extends AbstractController
{
    /**
     * @Route("/", name="escuela_index", methods={"GET","POST"})
     */
    public function index(Request $request, PaginatorInterface $paginator): Response
    {
        $form = $this->createForm(FiltroType::class, [], ['action' => $this->generateUrl('escuela_index')]);
        $form->handleRequest($request);

        $dql = "SELECT e FROM App:Escuela e ";
        $data = $request->query->get('filtro');

        if ($form->isSubmitted() || $data != "") {
            if ($form->isSubmitted())
                $data = $form->getData()["filtro"];

            $dql = "SELECT e FROM App:Escuela e JOIN e.plantel p WHERE (e.nombre LIKE UPPER(:value) OR e.ccts LIKE :value OR p.nombre LIKE UPPER(:value))";
            $query = $this->getDoctrine()->getManager()->createQuery($dql);
            $query->setParameter('value', "%" . $data . "%");
        } else {
            $query = $this->getDoctrine()->getManager()->createQuery($dql);
        }

        $escuelas = $paginator->paginate(
            $query, /* query NOT result */
            $request->query->getInt('page', 1), /*page number*/
            $this->getParameter('knp_num_items_per_page') /*limit per page*/
        );

        return $this->render('escuela/index.html.twig', [
            'escuelas' => $escuelas,
            'filtro' => $data,
            'form' => $form->createView(),
        ]);
    }

    /**
     * @Route("/{id}/findbyplantel", name="escuela_findby_plantel", methods={"GET"})
     */
    public function findByPlantel(Plantel $plantel): Response
    {
        $escuelas = $this->getDoctrine()->getRepository(Escuela::class)->findByPlantel($plantel);

        return $this->render('escuela/findbyplantel.html.twig', [
            'escuelas' => $escuelas,
            'plantel' => $plantel,
        ]);
    }

    /**
     * @Route("/{id}/new", name="escuela_new", methods={"GET","POST"},options={"expose"=true})
     */
    public function new(Request $request,Plantel $plantel): Response
    {
        if (!$request->isXmlHttpRequest())
            throw $this->createAccessDeniedException();

        $escuela = new Escuela();
        $escuela->setPlantel($plantel);
        $form = $this->createForm(EscuelaType::class, $escuela, ['action' => $this->generateUrl('escuela_new',['id'=>$plantel->getId()])]);
        $form->handleRequest($request);

        if ($form->isSubmitted())
            if ($form->isValid()) {
                $entityManager = $this->getDoctrine()->getManager();
                $entityManager->persist($escuela);
                $entityManager->flush();
                return $this->json(['mensaje' => 'La escuela fue registrada satisfactoriamente',
                    'id' => $escuela->getId(),
                    'nombre' => $escuela->getNombre(),
                    'ccts' => $escuela->getCcts()
                ]);
            } else {
                $page = $this->renderView('escuela/_form.html.twig', [
                    'escuela' => $escuela,
                    'form' => $form->createView(),
                ]);
                return $this->json(['form' => $page, 'error' => true,]);
            }

        return $this->render('escuela/new.html.twig', [
            'escuela' => $escuela,
            'form' => $form->createView(),
        ]);
    }

    /**
     * @Route("/{id}/show", name="escuela_show", methods={"GET"},options={"expose"=true})
     */
    public function show(Escuela $escuela): Response
    {
        $em = $this->getDoctrine()->getManager();

        $qbDocentes = $em->createQuery(
            'SELECT c FROM App\Entity\CondicionDocenteEducativa c
             JOIN c.diagnostico d
             WHERE c.escuela = :escuela
             ORDER BY d.fecha DESC, d.id DESC, c.id ASC'
        );
        $qbDocentes->setParameter('escuela', $escuela);
        $condicion_docente_educativas = $qbDocentes->getResult();

        $qbAlumnos = $em->createQuery(
            'SELECT c FROM App\Entity\CondicionEducativaAlumnos c
             JOIN c.diagnostico d
             WHERE c.escuela = :escuela
             ORDER BY d.fecha DESC, d.id DESC, c.id ASC'
        );
        $qbAlumnos->setParameter('escuela', $escuela);
        $condicion_educativa_alumnos = $qbAlumnos->getResult();

        $gruposMap = [];
        foreach ($condicion_docente_educativas as $c) {
            $d = $c->getDiagnostico();
            $id = $d->getId();
            if (!isset($gruposMap[$id])) {
                $gruposMap[$id] = [
                    'diagnostico' => $d,
                    'docentes' => [],
                    'alumnos' => [],
                ];
            }
            $gruposMap[$id]['docentes'][] = $c;
        }
        foreach ($condicion_educativa_alumnos as $c) {
            $d = $c->getDiagnostico();
            $id = $d->getId();
            if (!isset($gruposMap[$id])) {
                $gruposMap[$id] = [
                    'diagnostico' => $d,
                    'docentes' => [],
                    'alumnos' => [],
                ];
            }
            $gruposMap[$id]['alumnos'][] = $c;
        }

        if ($gruposMap === []) {
            $ultimo = $em->createQuery(
                'SELECT d FROM App\Entity\DiagnosticoPlantel d WHERE d.plantel = :p ORDER BY d.fecha DESC, d.id DESC'
            )->setParameter('p', $escuela->getPlantel())->setMaxResults(1)->getOneOrNullResult();
            if ($ultimo !== null) {
                $gruposMap[$ultimo->getId()] = [
                    'diagnostico' => $ultimo,
                    'docentes' => [],
                    'alumnos' => [],
                ];
            }
        }

        $diagnosticos_escuela_grupos = array_values($gruposMap);
        usort($diagnosticos_escuela_grupos, static function (array $a, array $b): int {
            $fa = $a['diagnostico']->getFecha();
            $fb = $b['diagnostico']->getFecha();
            $ta = $fa ? $fa->getTimestamp() : 0;
            $tb = $fb ? $fb->getTimestamp() : 0;
            if ($ta === $tb) {
                return $b['diagnostico']->getId() <=> $a['diagnostico']->getId();
            }

            return $tb <=> $ta;
        });

        return $this->render('escuela/show.html.twig', [
            'escuela' => $escuela,
            'diagnosticos_escuela_grupos' => $diagnosticos_escuela_grupos,
        ]);
    }

    /**
     * @Route("/{id}/exportar", name="escuela_exportar", methods={"GET"})
     */
    public function exportar(Escuela $escuela, Pdf $snappy): Response
    {
        $proyectos = $this->getDoctrine()->getRepository(Proyecto::class)->findByEscuela($escuela);
        $html = $this->renderView('escuela/pdf.html.twig', [
            'escuela' => $escuela,
            'proyectos' => $proyectos
        ]);

        return new Response(
            $snappy->getOutputFromHtml($html),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => sprintf('attachment; filename="%s"', "detalles_escuela.pdf"),
            ]
        );
    }

    /**
     * @Route("/{id}/edit", name="escuela_edit", methods={"GET","POST"},options={"expose"=true})
     */
    public function edit(Request $request, Escuela $escuela): Response
    {
        if (!$request->isXmlHttpRequest())
            throw $this->createAccessDeniedException();

        $eliminable=$this->esEliminable($escuela);
        $form = $this->createForm(EscuelaType::class, $escuela, ['action' => $this->generateUrl('escuela_edit', ['id' => $escuela->getId()])]);
        $form->handleRequest($request);

        if ($form->isSubmitted())
            if ($form->isValid()) {
                $em = $this->getDoctrine()->getManager();
                $em->persist($escuela);
                $em->flush();
                return $this->json(['mensaje' => 'La escuela fue actualizada satisfactoriamente',
                    'nombre' => $escuela->getNombre(),
                    'ccts' => $escuela->getCcts()
                ]);
            } else {
                $page = $this->renderView('escuela/_form.html.twig', [
                    'escuela' => $escuela,
                    'eliminable' => $eliminable,
                    'form' => $form->createView(),
                    'form_id' => 'escuela_edit',
                    'action' => 'Actualizar',
                ]);
                return $this->json(['form' => $page, 'error' => true]);
            }

        return $this->render('escuela/new.html.twig', [
            'escuela' => $escuela,
            'title' => 'Editar escuela',
            'action' => 'Actualizar',
            'form_id' => 'escuela_edit',
            'eliminable' => $eliminable,
            'form' => $form->createView(),
        ]);
    }

    /**
     * @Route("/{id}/delete", name="escuela_delete")
     */
    public function delete(Request $request, Escuela $escuela): Response
    {
        if (!$request->isXmlHttpRequest() ||
            !$this->isCsrfTokenValid('delete' . $escuela->getId(), $request->query->get('_token'))
            || !$this->esEliminable($escuela))
            throw $this->createAccessDeniedException();

        $em = $this->getDoctrine()->getManager();
        $em->remove($escuela);
        $em->flush();
        return $this->json(['mensaje' => 'La escuela fue eliminada satisfactoriamente']);
    }

    private function esEliminable(Escuela $escuela)
    {
        $em = $this->getDoctrine()->getManager();
        $cde=$em->getRepository(CondicionDocenteEducativa::class)->findOneByEscuela($escuela);
        $cea=$em->getRepository(CondicionEducativaAlumnos::class)->findOneByEscuela($escuela);
        return $cde==null && $cea==null;
    }

}
